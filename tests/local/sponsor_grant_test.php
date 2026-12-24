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

namespace mod_confcheckin\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for sponsors' guest tickets (owner, 2026-12-15): a sponsor's staff scan a guest's badge
 * and that gives the sponsor's ticket; undo within 30 minutes (organisers any time); the
 * allowance; and the sponsor and pass bound to the activity.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(sponsor_grant::class)]
final class sponsor_grant_test extends advanced_testcase {
    /**
     * A course with an activity, a Guest type, a sponsor "Acme" giving it, its staff member, an
     * organiser (editing teacher) and a guest with a pass.
     *
     * @param int|null $allowance The sponsor's allowance
     * @return \stdClass
     */
    private function create_fixture(?int $allowance = null): \stdClass {
        global $DB;

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $confcheckin = $gen->create_module('confcheckin', ['course' => $course->id]);
        $f = (object) [
            'course'      => $course,
            'confcheckin' => $confcheckin,
            'cm'          => get_coursemodule_from_instance('confcheckin', $confcheckin->id),
            'staff'       => $gen->create_and_enrol($course, 'student', ['firstname' => 'Sue', 'lastname' => 'Sponsor']),
            'organiser'   => $gen->create_and_enrol($course, 'editingteacher'),
            'guest'       => $gen->create_and_enrol($course, 'student', ['firstname' => 'Gail', 'lastname' => 'Guest']),
            'other'       => $gen->create_and_enrol($course, 'student'),
        ];
        $f->guesttype = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Guest', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 0, 'visible' => 0, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $f->sponsor = (int) $DB->insert_record('confcheckin_sponsor', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Acme', 'tickettypeid' => $f->guesttype,
            'allowance' => $allowance, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('confcheckin_sponsor_staff', (object) ['sponsorid' => $f->sponsor, 'userid' => $f->staff->id]);
        return $f;
    }

    /**
     * Grants as a user.
     *
     * @param \stdClass $f The fixture
     * @param int $userid The guest
     * @param int $by Who grants
     * @return array
     */
    private function grant(\stdClass $f, int $userid, int $by): array {
        $token = pass_service::get_token((int) $f->confcheckin->id, $userid);
        return sponsor_grant::grant($f->cm, $f->confcheckin, $f->sponsor, $token, $by);
    }

    /**
     * Undoes as a user.
     *
     * @param \stdClass $f The fixture
     * @param int $userid The guest
     * @param int $by Who undoes
     * @return array
     */
    private function undo(\stdClass $f, int $userid, int $by): array {
        $token = pass_service::get_token((int) $f->confcheckin->id, $userid);
        return sponsor_grant::undo($f->cm, $f->confcheckin, $f->sponsor, $token, $by);
    }

    /**
     * Staff scan a guest: a sponsor ticket, with the sponsor and giver; the result names only that
     * person; a second scan is amber and still offers undo; the guest's entry scan says "Guest of".
     */
    public function test_staff_grant_a_guest_ticket(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();

        $result = $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->assertSame(['granted', 'green', 'Gail Guest', true], [
            $result['outcome'], $result['colour'], $result['name'], $result['canundo'],
        ]);
        $this->assertSame(['outcome', 'colour', 'title', 'name', 'detail', 'canundo'], array_keys($result));
        $ticket = $DB->get_record('confcheckin_ticket', ['userid' => $f->guest->id], '*', MUST_EXIST);
        $this->assertSame('sponsor', $ticket->origin);
        $this->assertEquals($f->sponsor, $ticket->sponsorid);
        $this->assertEquals($f->staff->id, $ticket->grantedby);
        $this->assertEquals($f->guesttype, $ticket->tickettypeid);

        $again = $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->assertSame(['already', 'amber', true], [$again['outcome'], $again['colour'], $again['canundo']]);
        $this->assertSame(1, $DB->count_records('confcheckin_ticket', ['userid' => $f->guest->id]));

        // At a checkpoint admitting the guest type, the scan names the sponsor.
        $checkpoints = checkpoint_service::get_checkpoints((int) $f->confcheckin->id);
        $token = pass_service::get_token((int) $f->confcheckin->id, (int) $f->guest->id);
        $scan = scan_service::scan($f->cm, $f->confcheckin, (int) reset($checkpoints)->id, $token, (int) $f->organiser->id);
        $this->assertSame('admitted', $scan['outcome']);
        $this->assertSame('Guest of Acme', $scan['detail']);
    }

    /**
     * Someone who already holds the type is not given a second; the allowance stops grants.
     */
    public function test_hasticket_and_allowance(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture(1);
        ticket_service::issue_free_ticket((int) $f->confcheckin->id, $f->guesttype, (int) $f->other->id);

        $this->assertSame('hasticket', $this->grant($f, (int) $f->other->id, (int) $f->staff->id)['outcome']);
        $this->assertSame('granted', $this->grant($f, (int) $f->guest->id, (int) $f->staff->id)['outcome']);
        $third = $this->getDataGenerator()->create_and_enrol($f->course, 'student');
        $used = $this->grant($f, (int) $third->id, (int) $f->staff->id);
        $this->assertSame(['allowanceused', 'red'], [$used['outcome'], $used['colour']]);
    }

    /**
     * Staff may undo within 30 minutes only, from a rescan; an organiser at any time.
     */
    public function test_undo_window(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();

        $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $undone = $this->undo($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->assertSame('undone', $undone['outcome']);
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
        $this->assertSame('nothingtoundo', $this->undo($f, (int) $f->guest->id, (int) $f->staff->id)['outcome']);

        // 31 minutes later: staff cannot; a rescan no longer offers undo; the organiser can.
        $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $DB->set_field('confcheckin_ticket', 'timecreated', time() - 31 * MINSECS, ['userid' => $f->guest->id]);
        $this->assertSame('toolate', $this->undo($f, (int) $f->guest->id, (int) $f->staff->id)['outcome']);
        $this->assertFalse($this->grant($f, (int) $f->guest->id, (int) $f->staff->id)['canundo']);
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
        $this->assertSame('undone', $this->undo($f, (int) $f->guest->id, (int) $f->organiser->id)['outcome']);
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
    }

    /**
     * A participant not on the sponsor's staff is refused, though they hold the capability.
     */
    public function test_not_staff_is_refused(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:notsponsorstaff', 'confcheckin'));
        $this->grant($f, (int) $f->guest->id, (int) $f->other->id);
    }

    /**
     * A sponsor id of another activity is refused, even for an organiser of this one.
     */
    public function test_sponsor_of_another_activity_is_refused(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $g = $this->create_fixture();
        $token = pass_service::get_token((int) $f->confcheckin->id, (int) $f->guest->id);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:invalidsponsor', 'confcheckin'));
        sponsor_grant::grant($f->cm, $f->confcheckin, $g->sponsor, $token, (int) $f->organiser->id);
    }

    /**
     * A pass of another activity is red "another event" and gives nothing.
     */
    public function test_pass_of_another_activity_gives_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $g = $this->create_fixture();
        $token = pass_service::get_token((int) $g->confcheckin->id, (int) $g->guest->id);
        $result = sponsor_grant::grant($f->cm, $f->confcheckin, $f->sponsor, $token, (int) $f->staff->id);
        $this->assertSame(['wrongevent', 'red', ''], [$result['outcome'], $result['colour'], $result['name']]);
        $this->assertSame(0, $DB->count_records('confcheckin_ticket'));
    }

    /**
     * The organiser's undo on the Sponsors page takes only a guest ticket of this activity, given
     * by a sponsor, held by someone in the organiser's groups: a ticket of another course, a ticket
     * no sponsor gave, and (in separate groups, without accessallgroups) a guest outside the
     * organiser's groups are refused.
     */
    public function test_organiser_undo_is_bound_to_the_activity_and_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $g = $this->create_fixture();
        $context = \context_module::instance($f->cm->id);
        $organiser = (int) $f->organiser->id;
        $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->grant($g, (int) $g->guest->id, (int) $g->staff->id);
        $ours = $DB->get_record('confcheckin_ticket', ['confcheckin' => $f->confcheckin->id, 'userid' => $f->guest->id]);
        $theirs = $DB->get_record('confcheckin_ticket', ['confcheckin' => $g->confcheckin->id, 'userid' => $g->guest->id]);
        $plain = ticket_service::issue_free_ticket((int) $f->confcheckin->id, $f->guesttype, (int) $f->other->id);

        $id = (int) $f->confcheckin->id;
        $ticket = sponsor_grant::guest_ticket_for_organiser($f->cm, $context, $id, (int) $ours->id, $organiser);
        $this->assertSame((int) $ours->id, (int) $ticket->id);
        foreach ([(int) $theirs->id, (int) $plain->id] as $ticketid) {
            try {
                sponsor_grant::guest_ticket_for_organiser($f->cm, $context, $id, $ticketid, $organiser);
                $this->fail("Ticket $ticketid was accepted.");
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidticket', $e->errorcode);
            }
        }

        // Separate groups: an organiser limited to their own group cannot undo a guest outside it.
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $f->cm->id]);
        $cm = get_coursemodule_from_id('confcheckin', $f->cm->id);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $context, $organiser));
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $f->course->id]);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $f->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $f->guest->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $organiser]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:invalidticket', 'confcheckin'));
        sponsor_grant::guest_ticket_for_organiser($cm, $context, $id, (int) $ours->id, $organiser);
    }

    /**
     * The Sponsors page's staff picker escapes names: formslib prints autocomplete option texts
     * as HTML.
     */
    public function test_staff_options_are_escaped(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $user = $this->getDataGenerator()->create_and_enrol($f->course, 'student', [
            'firstname' => 'Theo &amp; Co',
            'lastname'  => 'Zed',
        ]);
        $options = sponsor_grant::staff_options((int) $f->course->id);
        // An entity payload (the generator strips tags from names): escaped, it prints as "&amp;".
        $this->assertSame('Theo &amp;amp; Co Zed', $options[$user->id]);
    }

    /**
     * mod/confcheckin:grantsponsorticket is flagged RISK_PERSONAL: the result names the person.
     */
    public function test_grant_capability_is_flagged_personal(): void {
        $info = get_capability_info('mod/confcheckin:grantsponsorticket');
        $this->assertSame(RISK_PERSONAL, (int) $info->riskbitmask & RISK_PERSONAL);
    }

    /**
     * Scans the guest at the activity's first checkpoint, as the organiser.
     *
     * @param \stdClass $f The fixture
     * @return array The scan result
     */
    private function let_guest_in(\stdClass $f): array {
        $checkpoints = checkpoint_service::get_checkpoints((int) $f->confcheckin->id);
        $token = pass_service::get_token((int) $f->confcheckin->id, (int) $f->guest->id);
        return scan_service::scan($f->cm, $f->confcheckin, (int) reset($checkpoints)->id, $token, (int) $f->organiser->id);
    }

    /**
     * Once the guest is in, sponsor staff can no longer undo, though within the 30 minutes: the
     * ticket and the entry stay, and a rescan offers no undo (owner, 2026-12-24: "let only an
     * organizer undo a ticket once the guest is in"; the undo erased the entry).
     */
    public function test_staff_cannot_undo_once_the_guest_is_in(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->assertSame('admitted', $this->let_guest_in($f)['outcome']);

        $result = $this->undo($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->assertSame(['alreadyin', 'red', false], [$result['outcome'], $result['colour'], $result['canundo']]);
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
        $this->assertTrue($DB->record_exists('confcheckin_scan', ['userid' => $f->guest->id, 'outcome' => 'admitted']));

        $again = $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->assertSame(['already', false], [$again['outcome'], $again['canundo']]);
    }

    /**
     * An organiser can still undo then, after a warning: the first undo changes nothing and says
     * the entry goes too, and the confirmed one takes back the ticket and the entry.
     */
    public function test_organiser_undoes_after_a_warning_once_the_guest_is_in(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->let_guest_in($f);
        $organiser = (int) $f->organiser->id;

        $warning = $this->undo($f, (int) $f->guest->id, $organiser);
        $this->assertSame(['confirmundo', 'amber', true], [$warning['outcome'], $warning['colour'], $warning['canundo']]);
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));

        $token = pass_service::get_token((int) $f->confcheckin->id, (int) $f->guest->id);
        $undone = sponsor_grant::undo($f->cm, $f->confcheckin, $f->sponsor, $token, $organiser, true);
        $this->assertSame('undone', $undone['outcome']);
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
        $this->assertFalse($DB->record_exists('confcheckin_scan', ['userid' => $f->guest->id]));
    }

    /**
     * Confirming is for organisers: sponsor staff who send it are still refused.
     */
    public function test_staff_cannot_confirm_an_undo(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->grant($f, (int) $f->guest->id, (int) $f->staff->id);
        $this->let_guest_in($f);
        $token = pass_service::get_token((int) $f->confcheckin->id, (int) $f->guest->id);
        $result = sponsor_grant::undo($f->cm, $f->confcheckin, $f->sponsor, $token, (int) $f->staff->id, true);
        $this->assertSame('alreadyin', $result['outcome']);
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
    }

    /**
     * Separate groups do not limit a sponsor (owner, 2026-12-24: "obey groups everywhere except
     * for sponsors"): staff give and undo a ticket for a guest of another group.
     */
    public function test_sponsor_staff_are_exempt_from_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        foreach ([$f->staff, $f->guest] as $user) {
            $group = $gen->create_group(['courseid' => $f->course->id]);
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $f->cm->id]);
        $f->cm = get_coursemodule_from_id('confcheckin', $f->cm->id, 0, false, MUST_EXIST);
        $context = \context_module::instance($f->cm->id);
        $this->assertFalse(
            instance_helper::can_access_holder($f->cm, $context, (int) $f->guest->id, (int) $f->staff->id)
        );

        $this->assertSame('granted', $this->grant($f, (int) $f->guest->id, (int) $f->staff->id)['outcome']);
        $this->assertSame('undone', $this->undo($f, (int) $f->guest->id, (int) $f->staff->id)['outcome']);
    }
}
