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
use mod_confcheckin\output\ticket_shop;
use mod_confcheckin\payment\service_provider;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the ticket categories and their limits (owner, 2026-12-26 and 2026-12-29), on every way to get a
 * ticket.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(ticket_category::class)]
#[CoversClass(ticket_service::class)]
#[CoversClass(scan_service::class)]
#[CoversClass(sponsor_grant::class)]
final class ticket_category_test extends advanced_testcase {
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
        $this->assertCount(1, ticket_category::held($f->id, $annid)[$annid][(int) $f->member->categoryid]);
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
        $skipped = ticket_category::skipped_grants($f->id);
        $this->assertCount(1, $skipped);
        $this->assertSame([$annid, 'Student', 'Member'], [$skipped[0]->userid, $skipped[0]->typename, $skipped[0]->heldname]);

        $issued = ticket_category::revoke($f->ticket);
        $this->assertSame((int) $f->student->id, (int) $issued->tickettypeid);
        $this->assertEqualsCanonicalizing([(int) $f->student->id, (int) $f->banquet->id], $types($annid));
        $this->assertSame([], ticket_category::skipped_grants($f->id));
    }

    /**
     * An organiser is told how many automatic tickets a change of category issued, and how many it could not.
     */
    public function test_released_tickets_are_reported(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $group = $this->getDataGenerator()->create_group(['courseid' => $f->course->id]);
        autogrant::save((int) $f->student->id, [(int) $group->id], []);
        $bob = $this->getDataGenerator()->create_and_enrol($f->course, 'student');
        ticket_service::issue_free_ticket($f->id, (int) $f->member->id, (int) $bob->id);
        groups_add_member($group, $f->ann->id);
        groups_add_member($group, $bob->id);
        $DB->set_field('confcheckin_tickettype', 'capacity', 1, ['id' => $f->student->id]);
        $conferenceid = (int) $f->member->categoryid;
        $this->assertSame(2, ticket_category::count_held_back($f->id, $conferenceid));
        $this->assertSame(0, ticket_category::count_held_back($f->id, 0));

        \core\notification::fetch();
        ticket_category::set_type($f->id, (int) $f->member->id, 0);
        $this->assertSame([
            get_string('heldbackissued', 'confcheckin', 1),
            get_string('heldbackmissed', 'confcheckin', 1),
        ], array_map(fn($notification) => $notification->get_message(), \core\notification::fetch()));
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
     * While no type has a category, a person can hold several, as before 0.4.0.
     */
    public function test_no_limit_without_a_category(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $DB->set_field('confcheckin_tickettype', 'categoryid', null, ['confcheckin' => $f->id]);
        ticket_service::issue_free_ticket($f->id, (int) $f->student->id, (int) $f->ann->id);
        $this->assertSame([], ticket_category::held($f->id));
        $this->assertCount(3, scan_service::attendance_type_ids($f->id));
    }

    /**
     * An activity with a paid and a free banquet type in one category, the free one automatic for a group.
     *
     * @param int|null $limit The category's limit
     * @return \stdClass
     */
    private function create_banquet_fixture(?int $limit = 1): \stdClass {
        global $DB;
        $f = $this->create_fixture();
        $f->category = ticket_category::save($f->id, 0, 'Banquet', $limit);
        $f->paid = $f->plugin->create_tickettype([
            'confcheckin' => $f->id, 'name' => 'Banquet (paid)', 'price' => '8000.00', 'categoryid' => $f->category,
        ]);
        $f->free = $f->plugin->create_tickettype([
            'confcheckin' => $f->id, 'name' => 'Banquet (free)', 'categoryid' => $f->category,
        ]);
        foreach (['paid', 'free'] as $key) {
            $f->$key = $DB->get_record('confcheckin_tickettype', ['id' => $f->$key->id], '*', MUST_EXIST);
        }
        $f->group = $this->getDataGenerator()->create_group(['courseid' => $f->course->id]);
        autogrant::save((int) $f->free->id, [(int) $f->group->id], []);
        $f->annid = (int) $f->ann->id;
        $f->types = fn(): array => array_values($DB->get_fieldset_sql(
            'SELECT tt.name FROM {confcheckin_ticket} t JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
              WHERE t.confcheckin = ? AND t.userid = ? ORDER BY tt.name',
            [$f->id, $f->annid]
        ));
        return $f;
    }

    /**
     * Who paid for the banquet is not given the free ticket too, until the paid one is revoked; the
     * conference ticket does not count.
     */
    public function test_paid_banquet_holds_back_the_free_one(): void {
        $this->resetAfterTest();
        $f = $this->create_banquet_fixture();
        ticket_service::require_can_start_purchase($f->id, $f->paid, $f->annid);
        $this->assertTrue(service_provider::deliver_order('tickettype', (int) $f->paid->id, 0, $f->annid));
        groups_add_member($f->group, $f->annid);
        $this->assertSame(['Banquet (paid)', 'Member'], ($f->types)());
        $skipped = ticket_category::skipped_grants($f->id);
        $this->assertSame(['Banquet (free)', 'Banquet (paid)'], [$skipped[0]->typename, $skipped[0]->heldname]);

        $ticket = ticket_category::held($f->id, $f->annid)[$f->annid][$f->category][0];
        $ticket->confcheckin = $f->id;
        ticket_category::revoke($ticket);
        $this->assertSame(['Banquet (free)', 'Member'], ($f->types)());
    }

    /**
     * Who has the free banquet ticket cannot buy the paid one, and is told which ticket they have.
     */
    public function test_free_banquet_refuses_the_paid_one(): void {
        $this->resetAfterTest();
        $f = $this->create_banquet_fixture();
        groups_add_member($f->group, $f->annid);
        $this->assertSame(['Banquet (free)', 'Member'], ($f->types)());
        $this->expectExceptionMessage('Your “Banquet (free)” ticket is already your Banquet ticket.');
        ticket_service::require_can_start_purchase($f->id, $f->paid, $f->annid);
    }

    /**
     * A limit of two allows two of any types and refuses the third; raising it, or taking it away,
     * gives the automatic ticket it held back.
     *
     * @param int|null $newlimit The limit afterwards
     */
    #[\PHPUnit\Framework\Attributes\TestWith([3])]
    #[\PHPUnit\Framework\Attributes\TestWith([null])]
    public function test_a_limit_of_two(?int $newlimit): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $f = $this->create_banquet_fixture(2);
        $DB->set_field('confcheckin_tickettype', 'price', '0.00', ['id' => $f->paid->id]);
        ticket_service::issue_free_ticket($f->id, (int) $f->paid->id, $f->annid);
        ticket_service::issue_free_ticket($f->id, (int) $f->paid->id, $f->annid);
        try {
            ticket_service::issue_free_ticket($f->id, (int) $f->free->id, $f->annid);
            $this->fail('A third ticket was issued');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:hascategorytickets', $e->errorcode);
            $message = 'You already have 2 Banquet tickets, the most one person can have.';
            $this->assertStringContainsString($message, $e->getMessage());
        }
        groups_add_member($f->group, $f->annid);
        $this->assertSame(['Banquet (paid)', 'Banquet (paid)', 'Member'], ($f->types)());
        $this->assertSame([], ticket_category::over_limit($f->id));

        ticket_category::save($f->id, $f->category, 'Banquet', 1);
        $this->assertSame([$f->annid], ticket_category::over_limit($f->id));
        ticket_category::save($f->id, $f->category, 'Banquet', $newlimit);
        $this->assertSame(['Banquet (free)', 'Banquet (paid)', 'Banquet (paid)', 'Member'], ($f->types)());
        $this->assertSame([], ticket_category::over_limit($f->id));
    }

    /**
     * Deleting a category keeps its types and tickets, and gives the automatic tickets it held back.
     */
    public function test_deleting_a_category(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_banquet_fixture();
        service_provider::deliver_order('tickettype', (int) $f->paid->id, 0, $f->annid);
        groups_add_member($f->group, $f->annid);
        ticket_category::delete($f->id, $f->category);
        $this->assertSame(['Banquet (free)', 'Banquet (paid)', 'Member'], ($f->types)());
        $this->assertNull($DB->get_field('confcheckin_tickettype', 'categoryid', ['id' => $f->paid->id]));

        $this->expectExceptionMessage(get_string('error:conferencecategory', 'confcheckin'));
        ticket_category::delete($f->id, ticket_category::conference_id($f->id));
    }

    /**
     * The built-in category keeps its name in every language until it is renamed.
     */
    public function test_conference_name(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $id = ticket_category::conference_id($f->id);
        ticket_category::save($f->id, $id, 'Conference', 2);
        $category = $DB->get_record('confcheckin_category', ['id' => $id]);
        $this->assertSame(['', '2', 'Conference'], [$category->name, (string) $category->maxperuser,
            ticket_category::name($category)]);
        ticket_category::save($f->id, $id, 'Moot', 1);
        $this->assertSame([0 => 'None', $id => 'Moot'], ticket_category::options($f->id));
    }

    /**
     * Ids of another activity are refused.
     *
     * @param string $action What is tried
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['save'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['delete'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['category'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['type'])]
    public function test_another_activitys_ids_are_refused(string $action): void {
        $this->resetAfterTest();
        $f = $this->create_banquet_fixture();
        $other = $this->create_fixture();
        $this->expectException(\moodle_exception::class);
        $key = $action === 'type' ? 'error:invalidtickettype' : 'error:invalidcategory';
        $this->expectExceptionMessage(get_string($key, 'confcheckin'));
        match ($action) {
            'save'     => ticket_category::save($other->id, $f->category, 'Taken', null),
            'delete'   => ticket_category::delete($other->id, $f->category),
            'category' => ticket_category::set_type($other->id, (int) $other->member->id, $f->category),
            'type'     => ticket_category::set_type($other->id, (int) $f->member->id, 0),
        };
    }

    /**
     * The message in place of a category's types says what the ticket held is good for, and names escaped.
     */
    public function test_covered_message(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_banquet_fixture();
        ticket_service::issue_free_ticket($f->id, (int) $f->free->id, $f->annid);
        $message = ticket_category::covered_message(ticket_category::blocking($f->paid, $f->annid), ['A &amp; B']);
        $this->assertStringContainsString('You already have your Banquet ticket: “Banquet (free)”.', $message);
        $this->assertStringContainsString('so you do not need them: A &amp; B.', $message);

        $DB->set_field('confcheckin_tickettype', 'name', 'Q&A', ['id' => $f->member->id]);
        $member = $DB->get_record('confcheckin_tickettype', ['id' => $f->member->id]);
        $message = ticket_category::covered_message(ticket_category::blocking($member, $f->annid), []);
        $this->assertStringContainsString('Your “Q&amp;A” ticket gets you in.', $message);
        $this->assertStringNotContainsString('do not need them', $message);
    }

    /**
     * A type's card shows the details that are switched on: the price alone at first.
     */
    public function test_card_details(): void {
        $this->resetAfterTest();
        $f = $this->create_banquet_fixture(2);
        $details = static fn(array $fields): array =>
            array_map('strip_tags', ticket_shop::details((object) ($fields + (array) $f->free)));
        $this->assertSame(['Free'], $details([]));
        $this->assertSame([], $details(['showprice' => 0]));
        $left = ['showprice' => 0, 'showleft' => 1];
        $this->assertSame(['40 left'], $details($left + ['capacity' => 60, 'soldcount' => 20]));
        $this->assertSame(['Only 12 left'], $details($left + ['capacity' => 60, 'soldcount' => 48]));
        $this->assertSame([], $details($left + ['capacity' => null]));
        $max = ['showprice' => 0, 'showmaxperuser' => 1];
        $this->assertSame(['One per person'], $details($max + ['maxperuser' => 1]));
        $this->assertSame(['Up to 2 per person'], $details($max + ['maxperuser' => 5]));
        $this->assertSame([], $details($max + ['maxperuser' => null, 'categoryid' => null]));
    }

    /**
     * No one is above the limits: neither the site administrator, nor whoever gives a ticket at the door.
     */
    public function test_limits_apply_to_everybody(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $f = $this->create_banquet_fixture();
        $adminid = (int) get_admin()->id;
        ticket_service::issue_free_ticket($f->id, (int) $f->free->id, $adminid);
        $workshop = $f->plugin->create_tickettype(['confcheckin' => $f->id, 'name' => 'Workshop', 'maxperuser' => 1]);
        ticket_service::issue_free_ticket($f->id, (int) $workshop->id, $adminid);
        $tries = [
            'error:hascategoryticket' => fn() => ticket_service::require_can_start_purchase($f->id, $f->paid, $adminid),
            'error:maxperuserexceeded' => fn() =>
                ticket_service::issue_special_ticket($f->id, (int) $workshop->id, $adminid, 'door', []),
        ];
        foreach ($tries as $expected => $try) {
            try {
                $try();
                $this->fail("Not refused: $expected");
            } catch (\moodle_exception $e) {
                $this->assertSame($expected, $e->errorcode);
            }
        }
        $this->assertSame(2, $DB->count_records('confcheckin_ticket', ['confcheckin' => $f->id, 'userid' => $adminid]));
    }
}
