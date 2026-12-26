<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_confcheckin\privacy;

use advanced_testcase;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use mod_confcheckin\local\checkin_service;
use mod_confcheckin\local\ticket_service;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confcheckin\privacy\provider, focused on the Phase 4.5 additions:
 * a confcheckin_checkin row involves both a ticket holder (attendee) and a
 * scannedby (staff member), and the two must be treated differently by
 * export/delete -- see that class's own docblock for the full rationale.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends advanced_testcase {
    /**
     * Creates a confcheckin instance, one ticket type, and one checked-in ticket.
     *
     * @return array{0: \context_module, 1: \stdClass, 2: \stdClass, 3: \stdClass}
     *     [$context, $confcheckin, $attendee, $staff]
     */
    private function create_checked_in_fixture(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);
        $context = \context_module::instance($cm->id);

        $tickettypeid = $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Test ticket',
            'price'        => '0.00',
            'currency'     => 'USD',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);

        $attendee = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();

        $ticket = (object) [
            'confcheckin'  => $confcheckin->id,
            'tickettypeid' => $tickettypeid,
            'userid'       => $attendee->id,
            'origin'       => 'free',
            'promocodeid'  => null,
            'qrtoken'      => ticket_service::generate_qrtoken(),
            'timecreated'  => time(),
            'timemodified' => time(),
        ];
        $ticket->id = $DB->insert_record('confcheckin_ticket', $ticket);

        $token = \mod_confcheckin\local\pass_service::get_token((int) $confcheckin->id, (int) $attendee->id);
        checkin_service::record_checkin((int) $confcheckin->id, $token, (int) $staff->id);

        return [$context, $confcheckin, $attendee, $staff];
    }

    /**
     * get_contexts_for_userid() includes a context for the ATTENDEE (ticket holder)
     * and, separately, for the STAFF member who performed the scan -- two different
     * people, two different reasons to be included.
     */
    public function test_get_contexts_for_userid_includes_attendee_and_scanner(): void {
        $this->resetAfterTest();

        [$context, , $attendee, $staff] = $this->create_checked_in_fixture();

        $attendeecontexts = provider::get_contexts_for_userid((int) $attendee->id);
        $this->assertContains((int) $context->id, array_map('intval', $attendeecontexts->get_contextids()));

        $staffcontexts = provider::get_contexts_for_userid((int) $staff->id);
        $this->assertContains((int) $context->id, array_map('intval', $staffcontexts->get_contextids()));
    }

    /**
     * export_user_data() for the ATTENDEE includes their ticket with its check-in
     * timestamp; for the STAFF member, it includes a separate "check-ins performed"
     * list, not the ticket itself (they don't hold one).
     */
    public function test_export_user_data_distinguishes_attendee_and_scanner(): void {
        global $DB;
        $this->resetAfterTest();

        [$context, , $attendee, $staff] = $this->create_checked_in_fixture();

        $attendeeapproved = new approved_contextlist($attendee, 'mod_confcheckin', [$context->id]);
        provider::export_user_data($attendeeapproved);
        $ticketkey = get_string('privacy:metadata:confcheckin_ticket', 'confcheckin');
        $attendeedata = writer::with_context($context)->get_data([$ticketkey]);
        $this->assertNotEmpty($attendeedata->tickets);
        $this->assertNotNull($attendeedata->tickets[0]->checkedin);
        // The pass is exported as existing, with its dates, never with its token (it admits its bearer).
        $passdata = writer::with_context($context)->get_data([get_string('privacy:metadata:confcheckin_pass', 'confcheckin')]);
        $this->assertNotEmpty($passdata->timecreated);
        $this->assertObjectNotHasProperty('token', $passdata);
        $token = $DB->get_field('confcheckin_pass', 'token', ['userid' => $attendee->id]);
        $this->assertStringNotContainsString($token, json_encode([$attendeedata, $passdata]));

        writer::reset();

        $staffapproved = new approved_contextlist($staff, 'mod_confcheckin', [$context->id]);
        provider::export_user_data($staffapproved);
        $staffdata = writer::with_context($context)->get_data([
            get_string('privacy:metadata:confcheckin_scan', 'confcheckin'),
            get_string('privacy:scansmade', 'confcheckin'),
        ]);
        $this->assertNotEmpty($staffdata->scansmade);
        $this->assertSame('admitted', $staffdata->scansmade[0]->outcome);
        writer::reset();
    }

    /**
     * A person holding two ticket types (Conference and Banquet, MoodleMoot 2027 spec
     * item 4) gets both exported, each with its type's name, and both deleted.
     */
    public function test_two_ticket_types_held_are_exported_and_deleted(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, $confcheckin, $attendee] = $this->create_checked_in_fixture();
        $banquetid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Banquet',
            'price'        => '0.00',
            'currency'     => 'JPY',
            'sortorder'    => 1,
            'visible'      => 1,
            'soldcount'    => 0,
            'markertext'   => 'B',
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        ticket_service::issue_free_ticket((int) $confcheckin->id, $banquetid, (int) $attendee->id);

        provider::export_user_data(new approved_contextlist($attendee, 'mod_confcheckin', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('privacy:metadata:confcheckin_ticket', 'confcheckin')]);
        $names = array_map(static fn ($ticket) => $ticket->tickettype, $data->tickets);
        sort($names);
        $this->assertSame(['Banquet', 'Test ticket'], $names);
        // The export writer is not reset between tests, and context ids repeat after a
        // reset: leave nothing behind for later tests that assert an empty export.
        writer::reset();

        provider::delete_data_for_user(new approved_contextlist($attendee, 'mod_confcheckin', [$context->id]));
        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['userid' => $attendee->id]));
        // The ticket type and its marker are configuration and stay.
        $this->assertSame('B', $DB->get_field('confcheckin_tickettype', 'markertext', ['id' => $banquetid]));
    }

    /**
     * A guest's export names the sponsor who gave their guest ticket (confcheckin_ticket.sponsorid,
     * declared in get_metadata()); deleting the guest's data removes that ticket.
     */
    public function test_guest_ticket_export_names_the_sponsor(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, $confcheckin, $attendee, $staff] = $this->create_checked_in_fixture();
        $guesttype = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Guest', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 1, 'visible' => 0, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $sponsorid = (int) $DB->insert_record('confcheckin_sponsor', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Acme', 'tickettypeid' => $guesttype,
            'allowance' => null, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        ticket_service::issue_special_ticket(
            (int) $confcheckin->id,
            $guesttype,
            (int) $attendee->id,
            'sponsor',
            ['sponsorid' => $sponsorid, 'grantedby' => (int) $staff->id]
        );

        provider::export_user_data(new approved_contextlist($attendee, 'mod_confcheckin', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('privacy:metadata:confcheckin_ticket', 'confcheckin')]);
        $sponsors = [];
        foreach ($data->tickets as $ticket) {
            $sponsors[$ticket->tickettype] = property_exists($ticket, 'sponsor') ? $ticket->sponsor : 'missing';
        }
        writer::reset();
        $this->assertSame('Acme', $sponsors['Guest']);
        $this->assertNull($sponsors['Test ticket']);

        provider::delete_data_for_user(new approved_contextlist($attendee, 'mod_confcheckin', [$context->id]));
        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['userid' => $attendee->id]));
    }

    /**
     * delete_data_for_user() for the ATTENDEE removes their own ticket and its
     * check-in row entirely.
     */
    public function test_delete_data_for_user_removes_attendees_own_ticket_and_checkin(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, , $attendee] = $this->create_checked_in_fixture();

        $ticketid = (int) $DB->get_field('confcheckin_ticket', 'id', ['userid' => $attendee->id]);
        $this->assertTrue($DB->record_exists('confcheckin_scan', ['ticketid' => $ticketid]));

        $approved = new approved_contextlist($attendee, 'mod_confcheckin', [$context->id]);
        provider::delete_data_for_user($approved);

        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['id' => $ticketid]));
        $this->assertFalse($DB->record_exists('confcheckin_scan', ['userid' => $attendee->id]));
        $this->assertFalse($DB->record_exists('confcheckin_pass', ['userid' => $attendee->id]));
    }

    /**
     * delete_data_for_user() for the STAFF member (who only performed a scan on
     * SOMEONE ELSE's ticket) does NOT remove that check-in row -- a deliberate,
     * documented limitation (see provider::class's own docblock): the check-in
     * event belongs to the attendee/ticket, and confcheckin_checkin.scannedby has
     * no NULL/anonymisation path in this schema.
     */
    public function test_delete_data_for_user_does_not_remove_checkin_the_user_only_scanned(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, , $attendee, $staff] = $this->create_checked_in_fixture();

        $ticketid = (int) $DB->get_field('confcheckin_ticket', 'id', ['userid' => $attendee->id]);

        $approved = new approved_contextlist($staff, 'mod_confcheckin', [$context->id]);
        provider::delete_data_for_user($approved);

        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['id' => $ticketid]));
        $this->assertTrue($DB->record_exists('confcheckin_scan', ['ticketid' => $ticketid, 'scannedby' => $staff->id]));
    }

    /**
     * delete_data_for_all_users_in_context() removes every confcheckin_checkin row
     * for the instance BEFORE removing the confcheckin_ticket rows they reference
     * (mirrors lib.php::confcheckin_delete_instance()'s own ordering rationale).
     */
    public function test_delete_data_for_all_users_in_context_removes_checkins_and_tickets(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, $confcheckin] = $this->create_checked_in_fixture();

        provider::delete_data_for_all_users_in_context($context);

        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['confcheckin' => $confcheckin->id]));
        $this->assertSame(0, $DB->count_records('confcheckin_scan'));
        $this->assertSame(0, $DB->count_records('confcheckin_pass'));
    }

    /**
     * A pass holder is a user in the context, and delete_data_for_users() removes their pass.
     */
    public function test_pass_holders_are_listed_and_deleted(): void {
        global $DB;
        $this->resetAfterTest();

        [$context, $confcheckin, $attendee] = $this->create_checked_in_fixture();
        // A pass with no ticket left (the ticket revoked) still counts.
        $DB->delete_records('confcheckin_scan');
        $DB->delete_records('confcheckin_ticket', ['userid' => $attendee->id]);
        $this->assertTrue($DB->record_exists('confcheckin_pass', ['userid' => $attendee->id]));

        $contextids = array_map('intval', provider::get_contexts_for_userid((int) $attendee->id)->get_contextids());
        $this->assertContains((int) $context->id, $contextids);
        $userlist = new \core_privacy\local\request\userlist($context, 'mod_confcheckin');
        provider::get_users_in_context($userlist);
        $this->assertContains((int) $attendee->id, $userlist->get_userids());

        provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            $context,
            'mod_confcheckin',
            [(int) $attendee->id]
        ));
        $this->assertFalse($DB->record_exists('confcheckin_pass', ['confcheckin' => $confcheckin->id]));
    }

    /**
     * Creates a ticket payment by $attendee for the fixture's ticket type, plus one by
     * another user, and returns [$paymentid, $otherpaymentid, $otheruser].
     *
     * @param \stdClass $confcheckin
     * @param \stdClass $attendee
     * @return array{0: int, 1: int, 2: \stdClass}
     */
    private function create_payments(\stdClass $confcheckin, \stdClass $attendee): array {
        global $DB;

        $paymentgenerator = $this->getDataGenerator()->get_plugin_generator('core_payment');
        $account = $paymentgenerator->create_payment_account(['gateways' => 'paypal']);
        $tickettypeid = (int) $DB->get_field('confcheckin_tickettype', 'id', ['confcheckin' => $confcheckin->id]);
        $otheruser = $this->getDataGenerator()->create_user();

        $record = [
            'accountid'   => $account->get('id'),
            'amount'      => 10,
            'component'   => 'mod_confcheckin',
            'paymentarea' => 'tickettype',
            'itemid'      => $tickettypeid,
        ];
        $paymentid = $paymentgenerator->create_payment($record + ['userid' => $attendee->id]);
        $otherpaymentid = $paymentgenerator->create_payment($record + ['userid' => $otheruser->id]);
        // The generator's payments use the PayPal gateway, whose privacy export reads its own order row.
        foreach ([$paymentid, $otherpaymentid] as $id) {
            $DB->insert_record('paygw_paypal', ['paymentid' => $id, 'pp_orderid' => 'TEST-' . $id]);
        }

        return [$paymentid, $otherpaymentid, $otheruser];
    }

    /**
     * Ticket payments map to the activity's context, so core_payment's own
     * get_contexts_for_userid() reports it (security audit 2026-10-28, F5).
     */
    public function test_payment_context_is_the_activity(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, $confcheckin, $attendee] = $this->create_checked_in_fixture();
        $this->create_payments($confcheckin, $attendee);
        $tickettypeid = (int) $DB->get_field('confcheckin_tickettype', 'id', ['confcheckin' => $confcheckin->id]);

        $this->assertSame((int) $context->id, provider::get_contextid_for_payment('tickettype', $tickettypeid));
        $this->assertNull(provider::get_contextid_for_payment('tickettype', 999999));
        $this->assertNull(provider::get_contextid_for_payment('otherarea', $tickettypeid));

        $contextlist = \core_payment\privacy\provider::get_contexts_for_userid((int) $attendee->id);
        $this->assertContains((int) $context->id, array_map('intval', $contextlist->get_contextids()));
    }

    /**
     * Called by core_payment, export_user_data() exports the user's payment; the
     * ticket data is left to this plugin's own call.
     */
    public function test_export_payment_data(): void {
        $this->resetAfterTest();

        [$context, $confcheckin, $attendee] = $this->create_checked_in_fixture();
        [$paymentid] = $this->create_payments($confcheckin, $attendee);

        provider::export_user_data(new approved_contextlist($attendee, 'core_payment', [$context->id]));

        $data = writer::with_context($context)->get_data([
            get_string('payments', 'payment'),
            get_string('privacy:path:payments', 'confcheckin'),
            'payment-' . $paymentid,
        ]);
        $this->assertNotEmpty($data);
        $ticketkey = get_string('privacy:metadata:confcheckin_ticket', 'confcheckin');
        $this->assertEmpty(writer::with_context($context)->get_data([$ticketkey]));
    }

    /**
     * Called by core_payment, the userlist gets the payers, and deleting one user
     * removes only that user's payment and leaves the ticket alone.
     */
    public function test_delete_payment_data_for_user(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, $confcheckin, $attendee] = $this->create_checked_in_fixture();
        [$paymentid, $otherpaymentid, $otheruser] = $this->create_payments($confcheckin, $attendee);

        $userlist = new \core_privacy\local\request\userlist($context, 'core_payment');
        provider::get_users_in_context($userlist);
        $userids = array_map('intval', $userlist->get_userids());
        sort($userids);
        $expected = [(int) $attendee->id, (int) $otheruser->id];
        sort($expected);
        $this->assertSame($expected, $userids);

        provider::delete_data_for_user(new approved_contextlist($attendee, 'core_payment', [$context->id]));

        $this->assertFalse($DB->record_exists('payments', ['id' => $paymentid]));
        $this->assertTrue($DB->record_exists('payments', ['id' => $otherpaymentid]));
        $this->assertSame(1, $DB->count_records('confcheckin_ticket', ['userid' => $attendee->id]));

        $approveduserlist = new \core_privacy\local\request\approved_userlist($context, 'core_payment', [$otheruser->id]);
        provider::delete_data_for_users($approveduserlist);
        $this->assertFalse($DB->record_exists('payments', ['id' => $otherpaymentid]));
    }

    /**
     * Deleting the whole activity context removes its ticket payments too.
     */
    public function test_delete_all_users_removes_payments(): void {
        $this->resetAfterTest();
        global $DB;

        [$context, $confcheckin, $attendee] = $this->create_checked_in_fixture();
        $this->create_payments($confcheckin, $attendee);

        provider::delete_data_for_all_users_in_context($context);

        $this->assertSame(0, $DB->count_records('payments', ['component' => 'mod_confcheckin']));
    }

    /**
     * Metadata declares the link to the payment subsystem.
     */
    public function test_metadata_links_core_payment(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_confcheckin'));

        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('core_payment', $names);
    }

    /**
     * The sort a user chose by clicking a table header is kept as a user preference
     * (flextable_<table id>), so the provider declares those preferences and exports them.
     */
    public function test_table_sort_preferences_are_declared_and_exported(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        // A header click, as on report.php: core saves it as the user's preference.
        $_GET['tsort'] = 'checkintime';
        $_GET['tdir'] = SORT_DESC;
        $table = new \mod_confcheckin\table\report_table(new \moodle_url('/mod/confcheckin/report.php'), 1, false);
        $table->setup();
        unset($_GET['tsort'], $_GET['tdir']);
        $this->assertNotNull(get_user_preferences('flextable_mod_confcheckin-report', null, $user));

        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_confcheckin'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('flextable_mod_confcheckin-report', $names, 'The table sort preference is not declared.');

        \core_privacy\manager::component_class_callback(
            'mod_confcheckin',
            \core_privacy\local\request\user_preference_provider::class,
            'export_user_preferences',
            [(int) $user->id]
        );
        $preferences = (array) writer::with_context(\context_system::instance())->get_user_preferences('mod_confcheckin');
        $this->assertArrayHasKey('flextable_mod_confcheckin-report', $preferences, 'The table sort preference is not exported.');
        $this->assertStringContainsString(
            get_string('checkintime', 'confcheckin'),
            $preferences['flextable_mod_confcheckin-report']->description
        );
    }

    /**
     * The scanner's mute choice is a user preference: the plugin lets the user save their own
     * (only theirs), ticks the scanner's box from it, and declares and exports it (bug,
     * 2026-12-24: it was kept in the browser's localStorage, which every cache purge and login
     * empties).
     */
    public function test_scanner_mute_choice_is_kept_declared_and_exported(): void {
        $this->resetAfterTest();
        $name = 'mod_confcheckin_scannermuted';
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->assertTrue(\core_user::can_edit_preference($name, $user), 'The scanner cannot save the mute choice.');
        $other = $this->getDataGenerator()->create_user();
        $this->assertFalse(\core_user::can_edit_preference($name, $other));

        $mutebox = function (): string {
            preg_match('/<input[^>]*mod_confcheckin-scanner-mute[^>]*>/', \mod_confcheckin\output\scanner::markup(), $matches);
            return $matches[0] ?? '';
        };
        $this->assertNotSame('', $mutebox());
        $this->assertStringNotContainsString('checked', $mutebox());
        set_user_preference($name, \core_user::clean_preference('1', $name));
        $this->assertStringContainsString('checked="checked"', $mutebox());

        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_confcheckin'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains($name, $names);

        provider::export_user_preferences((int) $user->id);
        $preferences = (array) writer::with_context(\context_system::instance())->get_user_preferences('mod_confcheckin');
        $this->assertArrayHasKey($name, $preferences);
        $this->assertSame(get_string('yes'), $preferences[$name]->value);
    }

    /**
     * Every table's sort preference is exported with that table's name: a new table was missing
     * from the list (pre-flight, 2026-12-26).
     */
    public function test_every_table_preference_has_a_name(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $names = \mod_confcheckin\table\array_table::preference_names();
        foreach ($names as $name) {
            set_user_preference($name, json_encode(['sortby' => []]), $user);
        }

        provider::export_user_preferences((int) $user->id);
        $exported = (array) writer::with_context(\context_system::instance())->get_user_preferences('mod_confcheckin');
        $this->assertSame([], array_diff($names, array_keys($exported)));
        $this->assertStringContainsString(
            get_string('receiptamounts', 'confcheckin'),
            $exported[$names['receiptamounts']]->description
        );
    }

    /**
     * What was paid for a ticket, and the promo code it was got with, are exported.
     */
    public function test_amount_paid_and_promo_code_are_exported(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $module = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = $generator->create_tickettype(['confcheckin' => $module->id, 'name' => 'Full'])->id;
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ticketid = $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $user->id, 'origin' => 'purchase'])->id;
        $promocodeid = $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin' => $module->id, 'tickettypeid' => $typeid, 'code' => 'EARLY',
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->update_record('confcheckin_ticket', (object) [
            'id' => $ticketid, 'paidamount' => '4500.00', 'paidcurrency' => 'JPY', 'paidmanual' => 1, 'promocodeid' => $promocodeid,
        ]);

        $context = \context_module::instance($module->cmid);
        provider::export_user_data(new \core_privacy\local\request\approved_contextlist($user, 'mod_confcheckin', [$context->id]));
        $data = json_encode(writer::with_context($context)->get_data(
            [get_string('privacy:metadata:confcheckin_ticket', 'confcheckin')]
        ));
        foreach (['"paidamount":"4500.00"', '"paidcurrency":"JPY"', '"promocode":"EARLY"'] as $expected) {
            $this->assertStringContainsString($expected, $data);
        }
    }
}
