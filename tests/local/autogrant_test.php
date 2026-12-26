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
use core_courseformat\formatactions;
use mod_confcheckin\payment\service_provider;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for auto-grant from several groups or enrolment methods, and for the "Can be issued" switch
 * (owner, 2026-12-26).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(autogrant::class)]
#[CoversClass(ticket_service::class)]
#[CoversClass(\mod_confcheckin\observer::class)]
final class autogrant_test extends advanced_testcase {
    /**
     * An activity with a Banquet type and the groups Acme and Beta, and ann and bob in the course.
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
        $f->banquet = (int) $f->plugin->create_tickettype(['confcheckin' => $f->id, 'name' => 'Banquet'])->id;
        $f->acme = (int) $generator->create_group(['courseid' => $f->course->id, 'name' => 'Acme'])->id;
        $f->beta = (int) $generator->create_group(['courseid' => $f->course->id, 'name' => 'Beta'])->id;
        $f->ann = (int) $generator->create_and_enrol($f->course, 'student')->id;
        $f->bob = (int) $generator->create_and_enrol($f->course, 'student')->id;
        return $f;
    }

    /**
     * Any of the groups gives the ticket, once, also to who is in two or moves; only someone in
     * none of them is orphaned.
     */
    public function test_several_groups_give_one_ticket(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        groups_add_member($f->acme, $f->ann);
        autogrant::save($f->banquet, [$f->acme, $f->beta, $f->acme], []);
        $this->assertSame(['groupid' => [$f->acme, $f->beta], 'enrolid' => []], autogrant::sources($f->banquet));
        $this->assertSame(['issued' => 1, 'missed' => 0], autogrant::sync($f->id, $f->banquet));

        groups_add_member($f->beta, $f->ann);
        groups_add_member($f->beta, $f->bob);
        $holders = fn(): array => array_map('intval', $DB->get_fieldset_select(
            'confcheckin_ticket',
            'userid',
            'tickettypeid = ?',
            [$f->banquet]
        ));
        $this->assertEqualsCanonicalizing([$f->ann, $f->bob], $holders());

        groups_remove_member($f->acme, $f->ann);
        groups_remove_member($f->beta, $f->bob);
        $this->assertSame([$f->bob], array_values(array_map(
            fn(array $entry): int => (int) $entry['ticket']->userid,
            ticket_service::find_orphaned_tickets($f->id)
        )));
        groups_add_member($f->acme, $f->bob);
        $this->assertSame([], ticket_service::find_orphaned_tickets($f->id));
        $this->assertCount(2, $holders());
    }

    /**
     * Any of several enrolment methods gives the ticket; another method does not.
     */
    public function test_several_enrolment_methods(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $self = enrol_get_plugin('self');
        $ids = [];
        foreach (['Acme key', 'Beta key'] as $name) {
            $ids[] = (int) $self->add_instance($f->course, ['name' => $name, 'status' => ENROL_INSTANCE_ENABLED]);
        }
        autogrant::save($f->banquet, [], $ids);
        $this->assertSame(['issued' => 0, 'missed' => 0], autogrant::sync($f->id, $f->banquet));
        foreach ($ids as $id) {
            $self->enrol_user($DB->get_record('enrol', ['id' => $id]), $f->ann);
        }
        $this->assertSame([$f->ann], autogrant::user_ids($f->banquet));
        $this->assertSame(1, $DB->count_records('confcheckin_ticket', ['confcheckin' => $f->id]));
    }

    /**
     * Too few places: those who fit get their ticket and the rest are counted, without an error
     * that stops the save.
     */
    public function test_sync_with_too_little_capacity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $f = $this->create_fixture();
        groups_add_member($f->acme, $f->ann);
        groups_add_member($f->beta, $f->bob);
        $DB->set_field('confcheckin_tickettype', 'capacity', 1, ['id' => $f->banquet]);
        autogrant::save($f->banquet, [$f->acme, $f->beta], []);
        $this->assertSame(['issued' => 1, 'missed' => 1], autogrant::sync($f->id, $f->banquet));
    }

    /**
     * Deleting the activity deletes its sources and leaves another activity's.
     */
    public function test_deleting_the_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $other = $this->create_fixture();
        autogrant::save($f->banquet, [$f->acme, $f->beta], []);
        autogrant::save($other->banquet, [$other->acme], []);
        formatactions::cm($f->course)->delete((int) $f->cm->id);
        $this->assertEquals(
            [$other->banquet],
            $DB->get_fieldset_select('confcheckin_autogrant', 'tickettypeid', 'id > 0')
        );
    }

    /**
     * Switched off, no way gives a ticket of the type, although it is visible and in its dates; a
     * payment already made is delivered, and switching on gives the automatic tickets.
     */
    public function test_not_issuable(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $f = $this->create_fixture();
        $admin = (int) get_admin()->id;
        documents::set($f->id, $f->banquet, 'issuable', false);
        $type = $DB->get_record('confcheckin_tickettype', ['id' => $f->banquet]);
        $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin' => $f->id, 'code' => 'ACME-1', 'tickettypeid' => $f->banquet, 'timesused' => 0,
            'timecreated' => time(),
        ]);
        $ways = [
            'free'     => fn() => ticket_service::issue_free_ticket($f->id, $f->banquet, $f->ann),
            'promo'    => fn() => ticket_service::redeem_promocode($f->id, 'ACME-1', $f->ann),
            'purchase' => fn() => ticket_service::require_can_start_purchase($f->id, $type, $f->ann),
            'door'     => fn() => ticket_service::issue_special_ticket($f->id, $f->banquet, $f->ann, 'door'),
        ];
        foreach ($ways as $way => $issue) {
            try {
                $issue();
                $this->fail($way . ' was not refused');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:notissuable', $e->errorcode, $way);
            }
        }
        $this->assertEquals(0, $DB->get_field('confcheckin_promocode', 'timesused', ['code' => 'ACME-1']));

        $token = pass_service::get_token($f->id, $f->ann);
        $dinner = $f->plugin->create_checkpoint(['confcheckin' => $f->id, 'name' => 'Dinner']);
        $this->assertSame([], scan_service::door_types($dinner, \context_module::instance($f->cm->id)));
        $result = scan_service::issue_door_ticket($f->cm, $f->confcheckin, (int) $dinner->id, $token, $f->banquet, '', $admin);
        $this->assertSame(['noticket', 'red'], [$result['outcome'], $result['colour']]);
        $sponsor = $f->plugin->create_sponsor(['confcheckin' => $f->id, 'name' => 'Acme', 'tickettypeid' => $f->banquet]);
        $result = sponsor_grant::grant($f->cm, $f->confcheckin, (int) $sponsor->id, $token, $admin);
        $this->assertSame('notissuable', $result['outcome']);

        autogrant::save($f->banquet, [$f->acme], []);
        groups_add_member($f->acme, $f->bob);
        $this->assertDebuggingNotCalled();
        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['confcheckin' => $f->id]));

        $this->assertTrue(service_provider::deliver_order('tickettype', $f->banquet, 0, $f->ann));
        documents::set($f->id, $f->banquet, 'issuable', true);
        $this->assertSame(['issued' => 1, 'missed' => 0], autogrant::sync($f->id, $f->banquet));
        $this->assertSame(2, $DB->count_records('confcheckin_ticket', ['confcheckin' => $f->id]));
    }

    /**
     * The payment was started while the ticket could be bought: the gateway asks again before it
     * takes the money, and what changed meanwhile must not stop it. Nobody can start a new one.
     */
    public function test_payment_under_way_goes_on(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        $DB->set_field('confcheckin', 'paymentaccountid', $account->get('id'), ['id' => $f->id]);
        $member = (int) $f->plugin->create_tickettype(['confcheckin' => $f->id, 'name' => 'Member', 'isconference' => 1])->id;
        $student = (int) $f->plugin->create_tickettype([
            'confcheckin' => $f->id, 'name' => 'Student', 'isconference' => 1, 'price' => '5000.00', 'maxperuser' => 1,
        ])->id;
        $this->setUser($f->ann);
        service_provider::get_payable('tickettype', $student);

        ticket_service::issue_free_ticket($f->id, $member, $f->ann);
        documents::set($f->id, $student, 'issuable', false);
        $this->assertEquals(5000, service_provider::get_payable('tickettype', $student)->get_amount());
        $this->assertTrue(service_provider::deliver_order('tickettype', $student, 0, $f->ann));
        $this->assertCount(2, conference_ticket::held($f->id, $f->ann)[$f->ann]);

        // Paid and delivered: the next payment starts from the beginning. And bob never started one.
        $DB->delete_records('confcheckin_ticket', ['tickettypeid' => $student]);
        foreach ([$f->ann, $f->bob] as $userid) {
            $this->setUser($userid);
            try {
                service_provider::get_payable('tickettype', $student);
                $this->fail('A payment could start');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:notissuable', $e->errorcode);
            }
        }
    }

    /**
     * A type that adds its holders to a group is issued, and a bought one delivered, also when the
     * type that group gives automatically is full.
     */
    public function test_full_automatic_type_does_not_undo_the_ticket_that_led_to_it(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $f = $this->create_fixture();
        $DB->set_field('confcheckin_tickettype', 'capacity', 0, ['id' => $f->banquet]);
        autogrant::save($f->banquet, [$f->acme], []);
        $member = (int) $f->plugin->create_tickettype([
            'confcheckin' => $f->id, 'name' => 'Member', 'addtogroupid' => $f->acme,
        ])->id;
        $delivered = service_provider::deliver_order('tickettype', $member, 0, $f->ann);
        $this->assertDebuggingCalled();
        $this->assertTrue($delivered);
        $this->assertFalse($DB->is_transaction_started());
        $this->assertSame([$member], array_map('intval', $DB->get_fieldset_select(
            'confcheckin_ticket',
            'tickettypeid',
            'confcheckin = ?',
            [$f->id]
        )));
        $this->assertTrue(groups_is_member($f->acme, $f->ann));
    }

    /**
     * An activity where ann holds a sponsor's Guest ticket, which keeps back her automatic Staff one.
     *
     * @return array [the fixture with guest, staff and sponsor, a function giving ann's type ids]
     */
    private function create_held_back_fixture(): array {
        global $DB;
        $this->setAdminUser();
        $f = $this->create_fixture();
        foreach (['guest' => 'Guest', 'staff' => 'Staff'] as $key => $name) {
            $f->$key = (int) $f->plugin->create_tickettype([
                'confcheckin' => $f->id, 'name' => $name, 'isconference' => 1,
            ])->id;
        }
        $f->sponsor = $f->plugin->create_sponsor(['confcheckin' => $f->id, 'name' => 'Acme', 'tickettypeid' => $f->guest]);
        $f->token = pass_service::get_token($f->id, $f->ann);
        $result = sponsor_grant::grant($f->cm, $f->confcheckin, (int) $f->sponsor->id, $f->token, (int) get_admin()->id);
        $this->assertSame('granted', $result['outcome']);
        autogrant::save($f->staff, [$f->acme], []);
        groups_add_member($f->acme, $f->ann);
        $types = fn(): array => array_map('intval', $DB->get_fieldset_select(
            'confcheckin_ticket',
            'tickettypeid',
            'confcheckin = ? AND userid = ?',
            [$f->id, $f->ann]
        ));
        $this->assertSame([$f->guest], $types());
        return [$f, $types];
    }

    /**
     * Undoing a sponsor's ticket gives the automatic one that it kept back.
     */
    public function test_undoing_a_sponsor_ticket_gives_the_held_back_one(): void {
        $this->resetAfterTest();
        [$f, $types] = $this->create_held_back_fixture();
        $result = sponsor_grant::undo($f->cm, $f->confcheckin, (int) $f->sponsor->id, $f->token, (int) get_admin()->id);
        $this->assertSame('undone', $result['outcome']);
        $this->assertSame([$f->staff], $types());
    }

    /**
     * So does switching off that the ticket held is a conference ticket, or that the automatic one is.
     *
     * @param string $which The type switched off
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['guest'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['staff'])]
    public function test_unmarking_a_type_gives_the_held_back_ticket(string $which): void {
        $this->resetAfterTest();
        [$f, $types] = $this->create_held_back_fixture();
        documents::set($f->id, $f->$which, 'conference', false);
        $this->assertEqualsCanonicalizing([$f->guest, $f->staff], $types());
    }

    /**
     * A ticket whose type was deleted can still be revoked.
     */
    public function test_revoking_a_ticket_of_a_deleted_type(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $f = $this->create_fixture();
        $ticket = ticket_service::issue_free_ticket($f->id, $f->banquet, $f->ann);
        $DB->delete_records('confcheckin_tickettype', ['id' => $f->banquet]);
        ticket_service::revoke_ticket((int) $ticket->id);
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['id' => $ticket->id]));
    }
}
