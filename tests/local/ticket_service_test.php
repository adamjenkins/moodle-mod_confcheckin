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

namespace mod_confcheckin\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confcheckin\local\ticket_service: capacity enforcement (including the
 * boundary case), promo code redemption (including the max-uses boundary), free ticket
 * issuance, and qrtoken generation.
 *
 * These tests exercise the boundary logic (capacity N succeeds, N+1 cleanly fails) that
 * a single PHPUnit process/connection CAN verify; the real concurrency guarantee (two
 * genuinely simultaneous requests on separate DB connections) is provided by the
 * SELECT ... FOR UPDATE row locking documented in ticket_service's own docblock, and was
 * additionally verified live against this checkout's mariadb backend -- see this
 * plugin's changelog.md.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(ticket_service::class)]
final class ticket_service_test extends advanced_testcase {
    /**
     * Creates a confcheckin instance and returns its id.
     *
     * @return int
     */
    private function create_confcheckin(): int {
        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);

        return (int) $confcheckin->id;
    }

    /**
     * Inserts a confcheckin_tickettype row and returns its id.
     *
     * @param int $confcheckinid
     * @param array $overrides
     * @return int
     */
    private function create_tickettype(int $confcheckinid, array $overrides = []): int {
        global $DB;

        $record = array_merge([
            'confcheckin'   => $confcheckinid,
            'name'          => 'Test ticket',
            'price'         => '0.00',
            'currency'      => 'USD',
            'capacity'      => null,
            'presenteronly' => 0,
            'validfrom'     => null,
            'validto'       => null,
            'sortorder'     => 0,
            'visible'       => 1,
            'soldcount'     => 0,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ], $overrides);

        $sources = array_intersect_key($record, ['groupid' => 1, 'enrolid' => 1]);
        $id = (int) $DB->insert_record('confcheckin_tickettype', (object) array_diff_key($record, $sources));
        \mod_confcheckin\local\autogrant::save(
            $id,
            array_filter([$sources['groupid'] ?? 0]),
            array_filter([$sources['enrolid'] ?? 0])
        );
        return $id;
    }

    /**
     * Inserts a confcheckin_promocode row and returns its id.
     *
     * @param int $confcheckinid
     * @param array $overrides
     * @return int
     */
    private function create_promocode(int $confcheckinid, array $overrides = []): int {
        global $DB;

        $record = array_merge([
            'confcheckin'  => $confcheckinid,
            'code'         => 'TESTCODE',
            'tickettypeid' => 0,
            'maxuses'      => null,
            'timesused'    => 0,
            'timeexpires'  => null,
            'timecreated'  => time(),
        ], $overrides);

        return (int) $DB->insert_record('confcheckin_promocode', (object) $record);
    }

    /**
     * A price-zero ticket type can be claimed directly, creating a ticket with
     * origin = 'free' and a well-formed qrtoken.
     */
    public function test_issue_free_ticket(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid);
        $user = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $this->assertSame('free', $ticket->origin);
        $this->assertNull($ticket->promocodeid);
        $this->assertSame(64, strlen($ticket->qrtoken));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $ticket->qrtoken);
        $this->assertSame(1, (int) $DB->get_field('confcheckin_tickettype', 'soldcount', ['id' => $tickettypeid]));
    }

    /**
     * A nonzero-price ticket type is refused by issue_free_ticket() as a defence-in-depth
     * check (purchase.php should never route a nonzero-price type here in the first
     * place, but the service itself does not trust that).
     */
    public function test_issue_free_ticket_rejects_nonzero_price(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '10.00']);
        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);
    }

    /**
     * Capacity enforcement boundary: buying up to capacity succeeds; the next attempt
     * cleanly fails with a moodle_exception, not a fatal error, and soldcount never
     * exceeds capacity.
     */
    public function test_capacity_boundary_enforced(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['capacity' => 1]);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $first->id);
        $this->assertSame('free', $ticket->origin);

        $this->expectException(\moodle_exception::class);
        try {
            ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $second->id);
        } finally {
            // Whether or not the exception was thrown as expected, soldcount must never
            // exceed capacity, and only one ticket must exist.
            $this->assertSame(1, (int) $DB->get_field('confcheckin_tickettype', 'soldcount', ['id' => $tickettypeid]));
            $this->assertEquals(1, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));
        }
    }

    /**
     * A ticket type with capacity = null (unlimited) never refuses on capacity grounds.
     */
    public function test_unlimited_capacity_never_refuses(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['capacity' => null]);

        for ($i = 0; $i < 5; $i++) {
            $user = $this->getDataGenerator()->create_user();
            $ticket = ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);
            $this->assertSame('free', $ticket->origin);
        }
    }

    /**
     * A valid promo code issues a ticket for the ticket type it specifies, with
     * origin = 'promo' and promocodeid set, and increments timesused.
     */
    public function test_redeem_promocode_success(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '25.00']);
        $promocodeid = $this->create_promocode($confcheckinid, ['tickettypeid' => $tickettypeid, 'code' => 'SPEAKER25']);
        $user = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::redeem_promocode($confcheckinid, 'SPEAKER25', (int) $user->id);

        $this->assertSame('promo', $ticket->origin);
        $this->assertSame($promocodeid, (int) $ticket->promocodeid);
        $this->assertSame($tickettypeid, (int) $ticket->tickettypeid);
        $this->assertSame(1, (int) $DB->get_field('confcheckin_promocode', 'timesused', ['id' => $promocodeid]));
    }

    /**
     * A promo code that does not exist, and one that exists but belongs to a different
     * confcheckin instance, both produce the exact same error message -- no enumeration
     * oracle for guessing whether a code exists elsewhere.
     */
    public function test_redeem_promocode_no_enumeration_oracle(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $othercheckinid = $this->create_confcheckin();
        $othertickettypeid = $this->create_tickettype($othercheckinid);
        $this->create_promocode($othercheckinid, ['tickettypeid' => $othertickettypeid, 'code' => 'ELSEWHERE']);
        $user = $this->getDataGenerator()->create_user();

        $nonexistentmessage = null;
        try {
            ticket_service::redeem_promocode($confcheckinid, 'DOES-NOT-EXIST', (int) $user->id);
        } catch (\moodle_exception $e) {
            $nonexistentmessage = $e->getMessage();
        }

        $wronginstancemessage = null;
        try {
            ticket_service::redeem_promocode($confcheckinid, 'ELSEWHERE', (int) $user->id);
        } catch (\moodle_exception $e) {
            $wronginstancemessage = $e->getMessage();
        }

        $this->assertNotNull($nonexistentmessage);
        $this->assertSame($nonexistentmessage, $wronginstancemessage);
    }

    /**
     * An expired promo code is refused.
     */
    public function test_redeem_promocode_rejects_expired(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid);
        $this->create_promocode($confcheckinid, [
            'tickettypeid' => $tickettypeid,
            'code'         => 'EXPIRED',
            'timeexpires'  => time() - DAYSECS,
        ]);
        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        ticket_service::redeem_promocode($confcheckinid, 'EXPIRED', (int) $user->id);
    }

    /**
     * Max-uses boundary: redeeming up to maxuses succeeds; the next redemption cleanly
     * fails, and timesused never exceeds maxuses.
     */
    public function test_redeem_promocode_maxuses_boundary(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid);
        $promocodeid = $this->create_promocode($confcheckinid, [
            'tickettypeid' => $tickettypeid,
            'code'         => 'ONCEONLY',
            'maxuses'      => 1,
        ]);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        ticket_service::redeem_promocode($confcheckinid, 'ONCEONLY', (int) $first->id);

        $this->expectException(\moodle_exception::class);
        try {
            ticket_service::redeem_promocode($confcheckinid, 'ONCEONLY', (int) $second->id);
        } finally {
            $this->assertSame(1, (int) $DB->get_field('confcheckin_promocode', 'timesused', ['id' => $promocodeid]));
        }
    }

    /**
     * A promo code granting a capacity-limited ticket type is itself subject to that
     * ticket type's capacity, not just its own maxuses.
     */
    public function test_redeem_promocode_respects_tickettype_capacity(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['capacity' => 1]);
        $this->create_promocode($confcheckinid, ['tickettypeid' => $tickettypeid, 'code' => 'TIGHT', 'maxuses' => 10]);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        ticket_service::redeem_promocode($confcheckinid, 'TIGHT', (int) $first->id);

        $this->expectException(\moodle_exception::class);
        ticket_service::redeem_promocode($confcheckinid, 'TIGHT', (int) $second->id);
    }

    /**
     * issue_purchased_ticket() creates exactly one ticket with origin = 'purchase' and a
     * genuinely random-looking qrtoken, and is subject to the same capacity enforcement.
     */
    public function test_issue_purchased_ticket(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '50.00', 'capacity' => 1]);
        $user = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_purchased_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        $this->assertSame('purchase', $ticket->origin);
        $this->assertEquals(1, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));

        $another = $this->getDataGenerator()->create_user();
        $this->expectException(\moodle_exception::class);
        ticket_service::issue_purchased_ticket($confcheckinid, $tickettypeid, (int) $another->id);
    }

    /**
     * issue_free_ticket() re-checks the eligibility group requirement (user request,
     * 2026-07-06) server-side: a non-member is rejected even though nothing upstream
     * (e.g. purchase.php) is trusted to have already filtered them out.
     */
    public function test_issue_free_ticket_rejects_ineligible_group_requirement(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $courseid = (int) $DB->get_field('confcheckin', 'course', ['id' => $confcheckinid]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $courseid]);
        $tickettypeid = $this->create_tickettype($confcheckinid, ['eligibilitygroupid' => $group->id]);

        $member = $this->getDataGenerator()->create_user();
        // Groups_add_member() silently no-ops for a user not enrolled in the group's
        // own course.
        $this->getDataGenerator()->enrol_user($member->id, $courseid);
        groups_add_member($group->id, $member->id);
        $nonmember = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $member->id);
        $this->assertSame('free', $ticket->origin);

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $nonmember->id);
    }

    /**
     * issue_purchased_ticket() re-checks the same eligibility group requirement --
     * this is the defence-in-depth fix that stops a crafted direct core_payment
     * request from buying an ineligible ticket type purchase.php merely hides from
     * the UI (see that method's own docblock).
     */
    public function test_issue_purchased_ticket_rejects_ineligible_group_requirement(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $courseid = (int) $DB->get_field('confcheckin', 'course', ['id' => $confcheckinid]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $courseid]);
        $tickettypeid = $this->create_tickettype(
            $confcheckinid,
            ['price' => '50.00', 'eligibilitygroupid' => $group->id]
        );

        $nonmember = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_purchased_ticket($confcheckinid, $tickettypeid, (int) $nonmember->id);
    }

    /**
     * generate_qrtoken() produces distinct, well-formed 64-character hex tokens across
     * repeated calls (a basic sanity check that it is not a constant or predictable
     * sequence).
     */
    public function test_generate_qrtoken_is_random_and_well_formed(): void {
        $tokens = [];
        for ($i = 0; $i < 20; $i++) {
            $token = ticket_service::generate_qrtoken();
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
            $tokens[] = $token;
        }

        $this->assertSame(count($tokens), count(array_unique($tokens)));
    }

    /**
     * issue_granted_ticket() creates a ticket with origin = 'grant', regardless of
     * the ticket type's own nonzero price (unlike issue_free_ticket(), which
     * refuses a nonzero-price type -- a group/enrolment grant is a deliberate
     * complimentary allocation).
     */
    public function test_issue_granted_ticket_ignores_price(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '99.00']);
        $user = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $this->assertSame('grant', $ticket->origin);
    }

    /**
     * issue_granted_ticket() is idempotent: calling it twice for the same user/type
     * returns the SAME ticket (no duplicate row, soldcount only incremented once) --
     * required since classes/observer.php and autogrant::sync()
     * can legitimately call it more than once for the same pair (re-running a sync,
     * a user leaving and rejoining a group).
     */
    public function test_issue_granted_ticket_is_idempotent(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid);
        $user = $this->getDataGenerator()->create_user();

        $first = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        $second = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $this->assertSame((int) $first->id, (int) $second->id);
        $this->assertEquals(1, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));
        $this->assertSame(1, (int) $DB->get_field('confcheckin_tickettype', 'soldcount', ['id' => $tickettypeid]));
    }

    /**
     * A user who already holds a ticket of a DIFFERENT origin (e.g. they already
     * purchased one) is not issued a second, duplicate ticket by
     * issue_granted_ticket() -- the idempotency check is per user+type, not
     * per user+type+origin.
     */
    public function test_issue_granted_ticket_does_not_duplicate_an_existing_ticket_of_any_origin(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '20.00']);
        $user = $this->getDataGenerator()->create_user();

        $purchased = ticket_service::issue_purchased_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        $granted = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $this->assertSame((int) $purchased->id, (int) $granted->id);
        $this->assertSame('purchase', $granted->origin);
        $this->assertEquals(1, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));
    }

    /**
     * issue_granted_ticket() still respects capacity for a genuinely NEW grant.
     */
    public function test_issue_granted_ticket_respects_capacity(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['capacity' => 1]);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $first->id);

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $second->id);
    }

    /**
     * revoke_ticket() deletes the ticket AND its check-in row (if any), and
     * decrements the ticket type's soldcount by one, freeing the capacity.
     */
    public function test_revoke_ticket_deletes_ticket_and_checkin_and_frees_capacity(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['capacity' => 1]);
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        checkin_service::record_checkin($confcheckinid, $this->pass($ticket), (int) $staff->id);

        ticket_service::revoke_ticket((int) $ticket->id);

        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['id' => $ticket->id]));
        $this->assertFalse($DB->record_exists('confcheckin_scan', ['ticketid' => $ticket->id]));
        $this->assertSame(0, (int) $DB->get_field('confcheckin_tickettype', 'soldcount', ['id' => $tickettypeid]));

        // The freed capacity is usable again.
        $another = $this->getDataGenerator()->create_user();
        $newticket = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $another->id);
        $this->assertNotNull($newticket);
    }

    /**
     * revoke_ticket() never lets soldcount go negative, even called on an already
     * (or never) issued ticket id.
     */
    public function test_revoke_ticket_on_nonexistent_ticket_is_a_no_op(): void {
        $this->resetAfterTest();

        ticket_service::revoke_ticket(999999);
        $this->addToAssertionCount(1);
    }

    /**
     * autogrant::sync() issues a ticket to every CURRENT member of a group, and
     * returns the count of NEWLY issued tickets (excluding anyone who already held
     * one).
     */
    public function test_sync_issues_to_group_to_current_members_only_once(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $tickettypeid = $this->create_tickettype((int) $confcheckin->id);

        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $member1 = $this->getDataGenerator()->create_user();
        $member2 = $this->getDataGenerator()->create_user();
        $nonmember = $this->getDataGenerator()->create_user();
        // The groups_add_member() function silently no-ops for a user not enrolled in the
        // group's course -- a real course participant always is.
        $this->getDataGenerator()->enrol_user($member1->id, $course->id);
        $this->getDataGenerator()->enrol_user($member2->id, $course->id);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member1->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member2->id]);

        autogrant::save($tickettypeid, [(int) $group->id], []);
        $issued = autogrant::sync((int) $confcheckin->id, $tickettypeid)['issued'];

        $this->assertSame(2, $issued);
        $this->assertEquals(2, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['tickettypeid' => $tickettypeid, 'userid' => $nonmember->id]));

        // Re-syncing does not duplicate.
        $reissued = autogrant::sync((int) $confcheckin->id, $tickettypeid)['issued'];
        $this->assertSame(0, $reissued);
        $this->assertEquals(2, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));
    }

    /**
     * autogrant::sync() issues a ticket to every user CURRENTLY enrolled via a
     * specific enrolment method instance.
     */
    public function test_sync_issues_to_enrolled_to_current_enrolments_only_once(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $tickettypeid = $this->create_tickettype((int) $confcheckin->id);

        $manualinstance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);

        $enrolled = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($enrolled->id, $course->id, 'student', 'manual');
        $notenrolled = $this->getDataGenerator()->create_user();

        autogrant::save($tickettypeid, [], [(int) $manualinstance->id]);
        $issued = autogrant::sync((int) $confcheckin->id, $tickettypeid)['issued'];

        $this->assertSame(1, $issued);
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['tickettypeid' => $tickettypeid, 'userid' => $enrolled->id]));
        $this->assertFalse(
            $DB->record_exists('confcheckin_ticket', ['tickettypeid' => $tickettypeid, 'userid' => $notenrolled->id])
        );
    }

    /**
     * find_orphaned_tickets() flags a 'grant'-origin ticket whose holder has since
     * left the linking group, but leaves a still-member's ticket alone, and never
     * flags a non-'grant'-origin ticket even if it happens to belong to a linked
     * ticket type.
     */
    public function test_find_orphaned_tickets_detects_group_departure(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $tickettypeid = $this->create_tickettype((int) $confcheckin->id, ['groupid' => $group->id]);

        $stays = $this->getDataGenerator()->create_user();
        $leaves = $this->getDataGenerator()->create_user();
        // The groups_add_member() function silently no-ops for a user not enrolled in the
        // group's course -- a real course participant always is.
        $this->getDataGenerator()->enrol_user($stays->id, $course->id);
        $this->getDataGenerator()->enrol_user($leaves->id, $course->id);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $stays->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $leaves->id]);

        autogrant::sync((int) $confcheckin->id, $tickettypeid);

        groups_remove_member($group->id, $leaves->id);

        $orphaned = ticket_service::find_orphaned_tickets((int) $confcheckin->id);

        $this->assertCount(1, $orphaned);
        $entry = reset($orphaned);
        $this->assertSame((int) $leaves->id, (int) $entry['ticket']->userid);
        $this->assertSame('group', $entry['reason']);
    }

    /**
     * find_orphaned_tickets() flags a 'grant'-origin ticket whose holder has since
     * been unenrolled from the linking enrolment method instance.
     */
    public function test_find_orphaned_tickets_detects_unenrolment(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $manualinstance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $tickettypeid = $this->create_tickettype((int) $confcheckin->id, ['enrolid' => $manualinstance->id]);

        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student', 'manual');
        autogrant::sync((int) $confcheckin->id, $tickettypeid);

        $manualplugin = enrol_get_plugin('manual');
        $manualplugin->unenrol_user($manualinstance, $user->id);

        $orphaned = ticket_service::find_orphaned_tickets((int) $confcheckin->id);

        $this->assertCount(1, $orphaned);
        $entry = reset($orphaned);
        $this->assertSame((int) $user->id, (int) $entry['ticket']->userid);
        $this->assertSame('enrol', $entry['reason']);
    }

    /**
     * find_orphaned_tickets() never flags a ticket whose holder is still a current
     * member/still enrolled.
     */
    public function test_find_orphaned_tickets_ignores_current_members(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $tickettypeid = $this->create_tickettype((int) $confcheckin->id, ['groupid' => $group->id]);

        $member = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($member->id, $course->id);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        autogrant::sync((int) $confcheckin->id, $tickettypeid);

        $this->assertSame([], ticket_service::find_orphaned_tickets((int) $confcheckin->id));
    }

    /**
     * addtogroupid (user request, 2026-07-07) adds the ticket holder to the chosen
     * course group -- the opposite direction from groupid's auto-grant. Exercised via
     * issue_free_ticket(); insert_ticket() is the single choke point every issuance
     * path (free/purchase/promo/grant) shares, so this covers all of them.
     */
    public function test_issue_free_ticket_adds_to_group(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $tickettypeid = $this->create_tickettype((int) $confcheckin->id, ['addtogroupid' => $group->id]);

        // Groups_add_member() itself (Moodle core, group/lib.php) silently no-ops for a
        // user not enrolled in the group's course -- a real precondition, not something
        // this feature can or should override, so the fixture enrols the user first,
        // the same as any real ticket buyer would already need to be to even reach
        // purchase.php (mod/confcheckin:purchase is a course-context capability).
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->assertFalse(groups_is_member($group->id, $user->id));

        ticket_service::issue_free_ticket((int) $confcheckin->id, $tickettypeid, (int) $user->id);

        $this->assertTrue(groups_is_member($group->id, $user->id));
    }

    /**
     * A ticket type with no addtogroupid set never touches group membership.
     */
    public function test_issue_free_ticket_without_addtogroupid_does_not_add_to_any_group(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid);

        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $this->assertFalse($DB->record_exists('groups_members', ['userid' => $user->id]));
    }

    /**
     * A stale addtogroupid (the group was deleted after the ticket type was
     * configured) must never block ticket issuance itself -- same "best-effort side
     * effect" posture as this project's notification-send code.
     */
    public function test_issue_free_ticket_survives_deleted_addtogroup(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['addtogroupid' => 999999]);
        $user = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $this->assertSame('free', $ticket->origin);
        // The failed group-add is reported through debugging(), not error_log().
        $this->assertDebuggingCalled();
    }

    /**
     * The per-user cap boundary (FABLE.md review, 2026-07-09 -- the feature
     * shipped without any test): N tickets are allowed, the N+1th is rejected.
     *
     * The expected exception MUST stay the last ticket_service call in this
     * test: on postgres/mssql, advanced_testcase wraps each test in its own
     * delegated transaction, so the rollback inside issue_free_ticket() is a
     * NESTED rollback that sets force_rollback for the rest of the test --
     * any later successful issuance would then die at allow_commit() with
     * "Transactions already disposed" (exactly the 2026-07-12 CI-only
     * failure; invisible on mariadb, which gets no wrapper transaction).
     * Hence the three formerly-combined maxperuser scenarios are three tests.
     */
    public function test_maxperuser_boundary(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['maxperuser' => 2]);
        $user = $this->getDataGenerator()->create_user();

        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        try {
            ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);
            $this->fail('The third ticket must exceed maxperuser = 2');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('error:maxperuserexceeded', 'confcheckin'),
                $e->getMessage()
            );
        }
    }

    /**
     * The maxperuser count is per user: one user sitting exactly at the cap
     * does not affect another user's issuance. (Deliberately reaches -- but
     * never exceeds -- the cap, so no rollback occurs; see
     * test_maxperuser_boundary()'s docblock.)
     */
    public function test_maxperuser_other_user_unaffected(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['maxperuser' => 2]);
        $user = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $ticket = ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user2->id);
        $this->assertNotEmpty($ticket->id);
    }

    /**
     * A NULL maxperuser means unlimited.
     */
    public function test_maxperuser_null_means_unlimited(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $unlimitedtypeid = $this->create_tickettype($confcheckinid, ['maxperuser' => null, 'name' => 'Unlimited']);
        $user = $this->getDataGenerator()->create_user();

        for ($i = 0; $i < 3; $i++) {
            ticket_service::issue_free_ticket($confcheckinid, $unlimitedtypeid, (int) $user->id);
        }
        $this->assertSame(3, $DB->count_records('confcheckin_ticket', [
            'tickettypeid' => $unlimitedtypeid,
            'userid'       => $user->id,
        ]));
    }

    /**
     * issue_purchased_ticket() rejects an INVISIBLE ticket type: purchase.php
     * merely hides one from the list, but core_payment itemids are guessable,
     * so delivery itself must refuse (FABLE.md review, 2026-07-09).
     */
    public function test_issue_purchased_ticket_rejects_invisible_type(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '10.00', 'visible' => 0]);
        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_purchased_ticket($confcheckinid, $tickettypeid, (int) $user->id);
    }

    /**
     * recount_soldcount() recomputes each type's soldcount from the actual
     * ticket rows -- the recovery the privacy delete paths rely on after
     * removing tickets without revoke_ticket()'s per-ticket decrement.
     */
    public function test_recount_soldcount(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['maxperuser' => null]);
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user1->id);
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user2->id);
        $this->assertSame(2, (int) $DB->get_field('confcheckin_tickettype', 'soldcount', ['id' => $tickettypeid]));

        // Simulate a privacy-style raw deletion that bypasses revoke_ticket().
        $DB->delete_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid, 'userid' => $user1->id]);
        ticket_service::recount_soldcount($confcheckinid);

        $this->assertSame(1, (int) $DB->get_field('confcheckin_tickettype', 'soldcount', ['id' => $tickettypeid]));
    }

    /**
     * issue_granted_ticket() stays quiet (no "found more than one record"
     * developer warning) and idempotent when the user already holds SEVERAL
     * tickets of the type -- legitimate under maxperuser > 1 (FABLE.md review,
     * 2026-07-09: the old get_record() lookup warned on every observer sync).
     */
    public function test_issue_granted_ticket_tolerates_multiple_existing_tickets(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['maxperuser' => null]);
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);
        ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        $ticket = ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, (int) $user->id);

        // Returned one of the existing tickets; issued nothing new.
        $this->assertSame(2, $DB->count_records('confcheckin_ticket', [
            'tickettypeid' => $tickettypeid,
            'userid'       => $user->id,
        ]));
        $this->assertSame((int) $user->id, (int) $ticket->userid);
        $this->assertDebuggingNotCalled();
    }

    /**
     * is_within_availability_window(): both null means no restriction; a $now before
     * validfrom or after validto is outside the window; a $now between them (or
     * exactly on a boundary) is within it.
     */
    public function test_is_within_availability_window(): void {
        $this->resetAfterTest();

        $noboundaries = (object) ['validfrom' => null, 'validto' => null];
        $this->assertTrue(ticket_service::is_within_availability_window($noboundaries, 12345));

        $windowed = (object) ['validfrom' => 1000, 'validto' => 2000];
        $this->assertFalse(ticket_service::is_within_availability_window($windowed, 999));
        $this->assertTrue(ticket_service::is_within_availability_window($windowed, 1000));
        $this->assertTrue(ticket_service::is_within_availability_window($windowed, 1500));
        $this->assertTrue(ticket_service::is_within_availability_window($windowed, 2000));
        $this->assertFalse(ticket_service::is_within_availability_window($windowed, 2001));
    }

    /**
     * issue_free_ticket() refuses a claim outside the ticket type's acquisition
     * window (validfrom/validto, user request 2026-07-10, e.g. early-bird
     * campaigns) -- both a not-yet-open and an already-closed window.
     */
    public function test_issue_free_ticket_rejects_outside_availability_window(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $notyetopenid = $this->create_tickettype($confcheckinid, ['validfrom' => time() + DAYSECS]);
        $alreadyclosedid = $this->create_tickettype($confcheckinid, ['validto' => time() - DAYSECS]);
        $user = $this->getDataGenerator()->create_user();

        try {
            ticket_service::issue_free_ticket($confcheckinid, $notyetopenid, (int) $user->id);
            $this->fail('Expected a moodle_exception for a not-yet-open availability window.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(get_string('error:notavailable', 'confcheckin'), $e->getMessage());
        }

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_free_ticket($confcheckinid, $alreadyclosedid, (int) $user->id);
    }

    /**
     * issue_purchased_ticket() re-checks the same availability window -- the
     * defence-in-depth fix that stops a crafted direct core_payment request from
     * buying outside the window purchase.php merely hides in the UI.
     */
    public function test_issue_purchased_ticket_rejects_outside_availability_window(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype(
            $confcheckinid,
            ['price' => '50.00', 'validfrom' => time() + DAYSECS]
        );
        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        ticket_service::issue_purchased_ticket($confcheckinid, $tickettypeid, (int) $user->id);
    }

    /**
     * redeem_promocode() deliberately does NOT enforce the availability window --
     * same precedent as it bypassing eligibility checks entirely (an organiser
     * handing someone a code is itself the authorisation).
     */
    public function test_redeem_promocode_bypasses_availability_window(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['validfrom' => time() + DAYSECS]);
        $this->create_promocode($confcheckinid, ['tickettypeid' => $tickettypeid]);
        $user = $this->getDataGenerator()->create_user();

        $ticket = ticket_service::redeem_promocode($confcheckinid, 'TESTCODE', (int) $user->id);

        $this->assertSame('promo', $ticket->origin);
    }

    /**
     * After PROMO_MAX_FAILURES wrong codes a user is locked out of promo redemption
     * in that activity only (security audit 2026-10-28, F4), and the lockout ends
     * after PROMO_LOCKOUT_SECONDS.
     */
    public function test_promo_lockout_after_max_failures(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $otherconfcheckinid = $this->create_confcheckin();
        $user = $this->getDataGenerator()->create_user();
        $otheruser = $this->getDataGenerator()->create_user();
        $now = time();

        for ($i = 1; $i < ticket_service::PROMO_MAX_FAILURES; $i++) {
            ticket_service::record_failed_promo_attempt($confcheckinid, (int) $user->id, $now);
        }
        $this->assertSame(0, ticket_service::get_promo_lockout_remaining($confcheckinid, (int) $user->id, $now));

        ticket_service::record_failed_promo_attempt($confcheckinid, (int) $user->id, $now);
        $this->assertSame(
            ticket_service::PROMO_LOCKOUT_SECONDS,
            ticket_service::get_promo_lockout_remaining($confcheckinid, (int) $user->id, $now)
        );

        // Other users and other activities are not affected.
        $this->assertSame(0, ticket_service::get_promo_lockout_remaining($confcheckinid, (int) $otheruser->id, $now));
        $this->assertSame(0, ticket_service::get_promo_lockout_remaining($otherconfcheckinid, (int) $user->id, $now));

        // The lockout ends on time.
        $this->assertSame(
            0,
            ticket_service::get_promo_lockout_remaining(
                $confcheckinid,
                (int) $user->id,
                $now + ticket_service::PROMO_LOCKOUT_SECONDS
            )
        );
    }

    /**
     * While locked out, even a valid code is refused, and no ticket is issued.
     * The lockout check runs before any transaction is opened.
     */
    public function test_redeem_promocode_refused_while_locked_out(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid);
        $this->create_promocode($confcheckinid, ['tickettypeid' => $tickettypeid]);
        $user = $this->getDataGenerator()->create_user();

        for ($i = 0; $i < ticket_service::PROMO_MAX_FAILURES; $i++) {
            ticket_service::record_failed_promo_attempt($confcheckinid, (int) $user->id);
        }

        try {
            ticket_service::redeem_promocode($confcheckinid, 'TESTCODE', (int) $user->id);
            $this->fail('A locked-out user must not be able to redeem a code');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:promocodelocked', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['userid' => $user->id]));
    }

    /**
     * A wrong code counts towards the lockout. The failing redemption is the last
     * ticket_service transaction in this test (see test_maxperuser_boundary()).
     */
    public function test_redeem_promocode_wrong_code_is_counted(): void {
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $user = $this->getDataGenerator()->create_user();

        for ($i = 1; $i < ticket_service::PROMO_MAX_FAILURES; $i++) {
            ticket_service::record_failed_promo_attempt($confcheckinid, (int) $user->id);
        }

        try {
            ticket_service::redeem_promocode($confcheckinid, 'NOSUCHCODE', (int) $user->id);
            $this->fail('An unknown code must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidpromocode', $e->errorcode);
        }

        $this->assertGreaterThan(0, ticket_service::get_promo_lockout_remaining($confcheckinid, (int) $user->id));
    }

    /**
     * require_can_start_purchase() applies the delivery-time gates before checkout
     * (security audit 2026-10-28, F3): hidden, closed window, maxperuser reached and
     * sold out are all refused; an open, visible type with seats left passes.
     */
    public function test_require_can_start_purchase_gates(): void {
        $this->resetAfterTest();
        global $DB;

        $confcheckinid = $this->create_confcheckin();
        $otherconfcheckinid = $this->create_confcheckin();
        $user = $this->getDataGenerator()->create_user();

        $cases = [
            'hidden'     => [['visible' => 0], 'error:invalidtickettype'],
            'notyetopen' => [['validfrom' => time() + DAYSECS], 'error:notavailable'],
            'closed'     => [['validto' => time() - DAYSECS], 'error:notavailable'],
            'soldout'    => [['capacity' => 2, 'soldcount' => 2], 'error:tickettypesoldout'],
        ];
        foreach ($cases as $name => [$overrides, $expected]) {
            $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '10.00'] + $overrides);
            $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid], '*', MUST_EXIST);
            try {
                ticket_service::require_can_start_purchase($confcheckinid, $tickettype, (int) $user->id);
                $this->fail("Case '$name' must be refused");
            } catch (\moodle_exception $e) {
                $this->assertSame($expected, $e->errorcode, "Case '$name'");
            }
        }

        // Maxperuser reached.
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '10.00', 'maxperuser' => 1]);
        $DB->insert_record('confcheckin_ticket', (object) [
            'confcheckin'  => $confcheckinid,
            'tickettypeid' => $tickettypeid,
            'userid'       => $user->id,
            'origin'       => 'purchase',
            'promocodeid'  => null,
            'qrtoken'      => ticket_service::generate_qrtoken(),
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid], '*', MUST_EXIST);
        try {
            ticket_service::require_can_start_purchase($confcheckinid, $tickettype, (int) $user->id);
            $this->fail('maxperuser reached must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:maxperuserexceeded', $e->errorcode);
        }

        // A type from another instance is refused.
        try {
            ticket_service::require_can_start_purchase($otherconfcheckinid, $tickettype, (int) $user->id);
            $this->fail('A type from another instance must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidtickettype', $e->errorcode);
        }

        // An open type with seats left passes without an exception.
        $tickettypeid = $this->create_tickettype($confcheckinid, ['price' => '10.00', 'capacity' => 5]);
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid], '*', MUST_EXIST);
        ticket_service::require_can_start_purchase($confcheckinid, $tickettype, (int) $user->id);
        $this->assertTrue(ticket_service::has_capacity_for_display($tickettype));
    }

    /**
     * In separate groups, the bulk download of a holder of mod/confcheckin:downloadbadges
     * without moodle/site:accessallgroups holds their own group's tickets only
     * (preflight 7h, 2026-12-05: badges.php put every holder in the ZIP).
     */
    public function test_get_download_tickets_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();

        [$cm, $context, $teacher, $ticketa, $ticketb] = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_separate_groups_fixture('mod/confcheckin:downloadbadges');
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $context, $teacher));
        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);

        foreach (['badge', 'ticket'] as $type) {
            $tickets = ticket_service::get_download_tickets($confcheckin, $type, $cm, (int) $teacher->id);
            $this->assertSame([(int) $ticketa->id], array_map('intval', array_keys($tickets)), $type);
        }

        $editor = $this->getDataGenerator()->create_and_enrol($cm->get_course(), 'editingteacher');
        $tickets = ticket_service::get_download_tickets($confcheckin, 'ticket', $cm, (int) $editor->id);
        $this->assertCount(2, $tickets);
    }

    /**
     * sort_tickets_by_holder() orders by last name then first name, or the other way
     * round, reading the phonetic name where the profile has one, with ties in ticket id
     * order (the one-PDF badge download, 2026-12-14).
     */
    public function test_sort_tickets_by_holder(): void {
        global $DB;
        $this->resetAfterTest();

        $confcheckinid = $this->create_confcheckin();
        $tickettypeid = $this->create_tickettype($confcheckinid, ['maxperuser' => null]);
        $people = [
            'sato'    => ['firstname' => 'Hanako', 'lastname' => 'Sato'],
            // Kanji last name read "Abe": sorts first by its phonetic reading.
            'abe'     => ['firstname' => 'Taro', 'lastname' => '阿部', 'lastnamephonetic' => 'Abe'],
            'brown'   => ['firstname' => 'Zoe', 'lastname' => 'Brown'],
            'brownal' => ['firstname' => 'Al', 'lastname' => 'brown'],
        ];
        // The data generator fills random phonetic names when none are given.
        foreach ($people as $key => $fields) {
            $people[$key] += ['firstnamephonetic' => '', 'lastnamephonetic' => ''];
        }
        $ticketids = [];
        foreach ($people as $key => $fields) {
            $user = $this->getDataGenerator()->create_user($fields);
            $ticketids[$key] = (int) ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $user->id)->id;
        }
        // A second ticket for Sato: a tie, kept in ticket id order.
        $satouser = $DB->get_field('confcheckin_ticket', 'userid', ['id' => $ticketids['sato']]);
        $ticketids['sato2'] = (int) ticket_service::issue_free_ticket($confcheckinid, $tickettypeid, (int) $satouser)->id;

        // Shuffled input, to show the order comes from the names.
        $tickets = $DB->get_records('confcheckin_ticket', ['confcheckin' => $confcheckinid], 'id DESC');

        $bylast = array_map('intval', array_keys(ticket_service::sort_tickets_by_holder($tickets, 'lastname')));
        $this->assertSame(
            [$ticketids['abe'], $ticketids['brownal'], $ticketids['brown'], $ticketids['sato'], $ticketids['sato2']],
            $bylast
        );

        $byfirst = array_map('intval', array_keys(ticket_service::sort_tickets_by_holder($tickets, 'firstname')));
        $this->assertSame(
            [$ticketids['brownal'], $ticketids['sato'], $ticketids['sato2'], $ticketids['abe'], $ticketids['brown']],
            $byfirst
        );

        $this->assertSame([], ticket_service::sort_tickets_by_holder([], 'lastname'));
    }

    /**
     * The pass token (the badge's QR code) of a ticket's holder in the ticket's activity.
     *
     * @param \stdClass $ticket A confcheckin_ticket record
     * @return string
     */
    private function pass(\stdClass $ticket): string {
        return \mod_confcheckin\local\pass_service::get_token((int) $ticket->confcheckin, (int) $ticket->userid);
    }

    /**
     * In separate groups, the orphaned tickets page lists (and so lets revoke) only the tickets of
     * holders in the viewer's groups (owner, 2026-12-24: "obey groups everywhere except for
     * sponsors"; the page listed everyone's).
     */
    public function test_find_orphaned_tickets_obeys_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();

        [$cm, , $teacher, $ticketa, $ticketb] = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_separate_groups_fixture('mod/confcheckin:managetickettypes');
        // Both tickets were granted through a group neither holder is in any more.
        $speakers = $this->getDataGenerator()->create_group(['courseid' => $cm->course]);
        autogrant::save((int) $ticketa->tickettypeid, [(int) $speakers->id], []);
        $DB->set_field('confcheckin_ticket', 'origin', 'grant', ['confcheckin' => $cm->instance]);

        $mine = ticket_service::find_orphaned_tickets((int) $cm->instance, $cm, (int) $teacher->id);
        $this->assertSame([(int) $ticketa->id], array_map('intval', array_keys($mine)));
        $all = ticket_service::find_orphaned_tickets((int) $cm->instance, $cm, (int) get_admin()->id);
        $this->assertEqualsCanonicalizing([(int) $ticketa->id, (int) $ticketb->id], array_map('intval', array_keys($all)));
    }
}
