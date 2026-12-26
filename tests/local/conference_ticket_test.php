<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_confcheckin\local;

use advanced_testcase;
use mod_confcheckin\payment\service_provider;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for one conference ticket per person (owner, 2026-12-26), on every way to get a ticket.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(conference_ticket::class)]
#[CoversClass(ticket_service::class)]
#[CoversClass(scan_service::class)]
#[CoversClass(sponsor_grant::class)]
final class conference_ticket_test extends advanced_testcase {
    /**
     * An activity with Member and Student conference types and a Banquet, and one person with a
     * free Member ticket.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        $generator = $this->getDataGenerator();
        $f = new \stdClass();
        $f->plugin = $generator->get_plugin_generator('mod_confcheckin');
        $f->course = $generator->create_course(['summary' => '']);
        $f->confcheckin = $generator->create_module('confcheckin', ['course' => $f->course->id]);
        $f->cm = get_coursemodule_from_instance('confcheckin', $f->confcheckin->id);
        $f->id = (int) $f->confcheckin->id;
        foreach (['member' => 1, 'student' => 1, 'banquet' => 0] as $name => $conference) {
            $f->$name = $f->plugin->create_tickettype([
                'confcheckin' => $f->id, 'name' => ucfirst($name), 'isconference' => $conference,
            ]);
        }
        $f->ann = $generator->create_and_enrol($f->course, 'student');
        $f->ticket = ticket_service::issue_free_ticket($f->id, (int) $f->member->id, (int) $f->ann->id);
        return $f;
    }

    /**
     * Expects the refusal of a second conference ticket.
     *
     * @param callable $issue What should be refused
     * @return void
     */
    private function assert_refused(callable $issue): void {
        try {
            $issue();
            $this->fail('A second conference ticket was issued');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:hasconferenceticket', $e->errorcode);
            $this->assertStringContainsString('Member', $e->getMessage());
        }
    }

    /**
     * Claiming: no second conference ticket of any type; a banquet before or after is fine, and so
     * is another activity's conference ticket.
     */
    public function test_claiming(): void {
        $this->resetAfterTest();
        // A refusal rolls its transaction back, which must not be the test's own.
        $this->preventResetByRollback();
        $f = $this->create_fixture();
        $annid = (int) $f->ann->id;
        $this->assert_refused(fn() => ticket_service::issue_free_ticket($f->id, (int) $f->student->id, $annid));
        $this->assert_refused(fn() => ticket_service::issue_free_ticket($f->id, (int) $f->member->id, $annid));
        ticket_service::issue_free_ticket($f->id, (int) $f->banquet->id, $annid);

        $bob = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($f->id, (int) $f->banquet->id, (int) $bob->id);
        ticket_service::issue_free_ticket($f->id, (int) $f->student->id, (int) $bob->id);

        $other = $this->create_fixture();
        ticket_service::issue_free_ticket($other->id, (int) $other->student->id, $annid);
        $this->assertCount(1, conference_ticket::held($f->id, $annid)[$annid]);
    }

    /**
     * A refused promo code keeps its use, and still works for the banquet.
     */
    public function test_refused_promo_code_is_not_used_up(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $f = $this->create_fixture();
        foreach (['STAFF-1' => $f->student, 'PARTY-1' => $f->banquet] as $code => $type) {
            $DB->insert_record('confcheckin_promocode', (object) [
                'confcheckin' => $f->id, 'code' => $code, 'tickettypeid' => $type->id, 'maxuses' => 1,
                'timesused' => 0, 'timecreated' => time(),
            ]);
        }
        $this->assert_refused(fn() => ticket_service::redeem_promocode($f->id, 'STAFF-1', (int) $f->ann->id));
        $this->assertEquals(0, $DB->get_field('confcheckin_promocode', 'timesused', ['code' => 'STAFF-1']));
        ticket_service::redeem_promocode($f->id, 'PARTY-1', (int) $f->ann->id);
        $bob = $this->getDataGenerator()->create_user();
        $this->assertSame('promo', ticket_service::redeem_promocode($f->id, 'STAFF-1', (int) $bob->id)->origin);
    }

    /**
     * Buying is refused before the payment; a payment already made is delivered all the same.
     */
    public function test_buying(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $DB->set_field('confcheckin_tickettype', 'price', '5000.00', ['confcheckin' => $f->id]);
        $student = $DB->get_record('confcheckin_tickettype', ['id' => $f->student->id]);
        $banquet = $DB->get_record('confcheckin_tickettype', ['id' => $f->banquet->id]);
        $this->assert_refused(fn() => ticket_service::require_can_start_purchase($f->id, $student, (int) $f->ann->id));
        ticket_service::require_can_start_purchase($f->id, $banquet, (int) $f->ann->id);

        $this->assertTrue(service_provider::deliver_order('tickettype', (int) $student->id, 0, (int) $f->ann->id));
        $report = new ticket_report($f->id, [$f->ann]);
        $this->assertCount(1, $report->people(ticket_report::SEVERAL));
    }

    /**
     * Auto-grant skips a person with another conference ticket and lists them; revoking the ticket
     * they hold gives them the automatic one. The banquet is granted as ever.
     */
    public function test_auto_grant(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $annid = (int) $f->ann->id;
        $group = $this->getDataGenerator()->create_group(['courseid' => $f->course->id]);
        autogrant::save((int) $f->student->id, [(int) $group->id], []);
        autogrant::save((int) $f->banquet->id, [(int) $group->id], []);
        $bob = $this->getDataGenerator()->create_and_enrol($f->course, 'student');
        groups_add_member($group, $annid);
        groups_add_member($group, $bob->id);
        $this->assertDebuggingNotCalled();

        $types = fn(int $userid): array => array_map('intval', array_values($DB->get_fieldset_select(
            'confcheckin_ticket',
            'tickettypeid',
            'confcheckin = ? AND userid = ?',
            [$f->id, $userid]
        )));
        $this->assertEqualsCanonicalizing([(int) $f->member->id, (int) $f->banquet->id], $types($annid));
        $this->assertEqualsCanonicalizing([(int) $f->student->id, (int) $f->banquet->id], $types((int) $bob->id));
        $this->assertSame(['issued' => 0, 'missed' => 0], autogrant::sync($f->id, (int) $f->student->id));
        $skipped = conference_ticket::skipped_grants($f->id);
        $this->assertCount(1, $skipped);
        $this->assertSame([$annid, 'Student', 'Member'], [$skipped[0]->userid, $skipped[0]->typename, $skipped[0]->heldname]);

        $issued = conference_ticket::revoke($f->ticket);
        $this->assertSame((int) $f->student->id, (int) $issued->tickettypeid);
        $this->assertEqualsCanonicalizing([(int) $f->student->id, (int) $f->banquet->id], $types($annid));
        $this->assertSame([], conference_ticket::skipped_grants($f->id));
    }

    /**
     * The door and a sponsor's scan tell the person scanning, and issue nothing.
     */
    public function test_door_and_sponsor(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        $token = pass_service::get_token($f->id, (int) $f->ann->id);
        $hall = $f->plugin->create_checkpoint([
            'confcheckin' => $f->id, 'name' => 'Student hall', 'tickettypeid' => $f->student->id,
        ]);
        $result = scan_service::issue_door_ticket(
            $f->cm,
            $f->confcheckin,
            (int) $hall->id,
            $token,
            (int) $f->student->id,
            '',
            (int) get_admin()->id
        );
        $this->assertSame(['noticket', 'red', 'Holds: Member'], [$result['outcome'], $result['colour'], $result['detail']]);

        $sponsor = $f->plugin->create_sponsor(['confcheckin' => $f->id, 'name' => 'Acme', 'tickettypeid' => $f->student->id]);
        $result = sponsor_grant::grant($f->cm, $f->confcheckin, (int) $sponsor->id, $token, (int) get_admin()->id);
        $this->assertSame(['hasconference', 'Holds: Member'], [$result['outcome'], $result['detail']]);
        $this->assertSame(1, $DB->count_records('confcheckin_ticket', ['confcheckin' => $f->id]));

        $sponsor = $f->plugin->create_sponsor(['confcheckin' => $f->id, 'name' => 'Beta', 'tickettypeid' => $f->banquet->id]);
        $result = sponsor_grant::grant($f->cm, $f->confcheckin, (int) $sponsor->id, $token, (int) get_admin()->id);
        $this->assertSame('granted', $result['outcome']);
    }

    /**
     * While no type is marked, a person can hold several, as before 0.4.0.
     */
    public function test_no_limit_until_a_type_is_marked(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $DB->set_field('confcheckin_tickettype', 'isconference', 0, ['confcheckin' => $f->id]);
        ticket_service::issue_free_ticket($f->id, (int) $f->student->id, (int) $f->ann->id);
        $this->assertSame([], conference_ticket::held($f->id));
        $this->assertCount(3, scan_service::attendance_type_ids($f->id));
    }
}
