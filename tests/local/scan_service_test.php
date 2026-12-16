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
 * Tests for checkpoints and scanning (owner, 2026-12-15): green, amber and red at a conference
 * entry and at a reception, daily checkpoints, attendance and certificates, and every id bound
 * to its activity.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(scan_service::class)]
#[CoversClass(checkpoint_service::class)]
final class scan_service_test extends advanced_testcase {
    /**
     * An activity with a Participant and a Reception type, an Entry checkpoint (Participant,
     * counts for attendance) and a Reception checkpoint (Reception only).
     *
     * @return \stdClass confcheckin, cm, participant, reception, entry, receptionpoint
     */
    private function create_activity(): \stdClass {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $fixture = (object) [
            'confcheckin' => $confcheckin,
            'cm'          => get_coursemodule_from_instance('confcheckin', $confcheckin->id),
        ];
        foreach (['participant' => 'Participant', 'reception' => 'Reception'] as $key => $name) {
            $fixture->$key = (int) $DB->insert_record('confcheckin_tickettype', (object) [
                'confcheckin'  => $confcheckin->id,
                'name'         => $name,
                'price'        => '0.00',
                'currency'     => 'JPY',
                'sortorder'    => $key === 'participant' ? 0 : 1,
                'visible'      => 1,
                'soldcount'    => 0,
                'timecreated'  => time(),
                'timemodified' => time(),
            ]);
        }
        // The default checkpoint becomes the entry, admitting participants only.
        $default = checkpoint_service::get_checkpoints((int) $confcheckin->id);
        $fixture->entry = checkpoint_service::save((int) $confcheckin->id, (object) [
            'id' => reset($default)->id, 'name' => 'Conference entry', 'mode' => 'once', 'alltypes' => 0,
            'countsforattendance' => 1,
        ], [$fixture->participant]);
        $fixture->receptionpoint = checkpoint_service::save((int) $confcheckin->id, (object) [
            'name' => 'Reception', 'mode' => 'once', 'alltypes' => 0, 'countsforattendance' => 0,
        ], [$fixture->reception]);
        return $fixture;
    }

    /**
     * Scans a person's pass.
     *
     * @param \stdClass $fixture The activity
     * @param \stdClass $checkpoint Where
     * @param int $userid Whose pass
     * @param int $by The scanner
     * @return array The result
     */
    private function scan(\stdClass $fixture, \stdClass $checkpoint, int $userid, int $by): array {
        $token = pass_service::get_token((int) $fixture->confcheckin->id, $userid);
        return scan_service::scan($fixture->cm, $fixture->confcheckin, (int) $checkpoint->id, $token, $by);
    }

    /**
     * A new activity has one checkpoint: any ticket, once, counting for attendance.
     */
    public function test_new_activity_has_a_default_checkpoint(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);

        $checkpoints = checkpoint_service::get_checkpoints((int) $confcheckin->id);
        $this->assertCount(1, $checkpoints);
        $checkpoint = reset($checkpoints);
        $this->assertSame('once', $checkpoint->mode);
        $this->assertEquals(1, $checkpoint->alltypes);
        $this->assertEquals(1, $checkpoint->countsforattendance);
    }

    /**
     * At the entry: green the first time, amber with when and by whom the second, red for a
     * person whose only ticket is for the reception (naming what they hold). Every scan is logged.
     */
    public function test_green_amber_red_at_the_entry(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $ada = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $bob = $this->getDataGenerator()->create_user(['firstname' => 'Bob', 'lastname' => 'Brown']);
        $staff = $this->getDataGenerator()->create_user(['firstname' => 'Sam', 'lastname' => 'Staff']);
        ticket_service::issue_free_ticket($id, $f->participant, (int) $ada->id);
        ticket_service::issue_free_ticket($id, $f->reception, (int) $bob->id);

        $green = $this->scan($f, $f->entry, (int) $ada->id, (int) $staff->id);
        $this->assertSame(['admitted', 'green', 'Ada Lovelace'], [$green['outcome'], $green['colour'], $green['name']]);
        $this->assertStringContainsString('Participant', $green['title']);

        $amber = $this->scan($f, $f->entry, (int) $ada->id, (int) $staff->id);
        $this->assertSame(['repeat', 'amber'], [$amber['outcome'], $amber['colour']]);
        $this->assertStringContainsString('Sam Staff', $amber['detail']);

        $red = $this->scan($f, $f->entry, (int) $bob->id, (int) $staff->id);
        $this->assertSame(['noticket', 'red', 'Bob Brown'], [$red['outcome'], $red['colour'], $red['name']]);
        $this->assertStringContainsString('Reception', $red['detail']);

        $outcomes = $DB->get_fieldset_select('confcheckin_scan', 'outcome', 'checkpointid = ? ORDER BY id', [$f->entry->id]);
        $this->assertSame(['admitted', 'repeat', 'noticket'], $outcomes);
    }

    /**
     * At the reception: green for a reception ticket holder, amber on the rescan, red for a
     * participant without one. Being admitted there is not attendance.
     */
    public function test_green_amber_red_at_the_reception(): void {
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $ada = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->participant, (int) $ada->id);
        ticket_service::issue_free_ticket($id, $f->participant, (int) $bob->id);
        ticket_service::issue_free_ticket($id, $f->reception, (int) $bob->id);

        $this->assertSame('green', $this->scan($f, $f->receptionpoint, (int) $bob->id, (int) $staff->id)['colour']);
        $this->assertSame('amber', $this->scan($f, $f->receptionpoint, (int) $bob->id, (int) $staff->id)['colour']);
        $red = $this->scan($f, $f->receptionpoint, (int) $ada->id, (int) $staff->id);
        $this->assertSame(['noticket', 'red'], [$red['outcome'], $red['colour']]);
        $this->assertStringContainsString('Participant', $red['detail']);

        $this->assertFalse(scan_service::has_attended($id, (int) $bob->id));
        $this->scan($f, $f->entry, (int) $bob->id, (int) $staff->id);
        $this->assertTrue(scan_service::has_attended($id, (int) $bob->id));
    }

    /**
     * An unknown code is red and logged without a person; a pass of another course is red as
     * another event's.
     */
    public function test_unknown_and_other_event_codes_are_red(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $other = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $other->confcheckin->id, $other->participant, (int) $user->id);

        $unknown = scan_service::scan($f->cm, $f->confcheckin, (int) $f->entry->id, str_repeat('ab', 32), (int) $staff->id);
        $this->assertSame(['unknown', 'red', ''], [$unknown['outcome'], $unknown['colour'], $unknown['name']]);

        $token = pass_service::get_token((int) $other->confcheckin->id, (int) $user->id);
        $wrong = scan_service::scan($f->cm, $f->confcheckin, (int) $f->entry->id, $token, (int) $staff->id);
        $this->assertSame(['wrongevent', 'red', ''], [$wrong['outcome'], $wrong['colour'], $wrong['name']]);

        $withperson = $DB->count_records_select('confcheckin_scan', 'confcheckin = ? AND userid <> 0', [$f->confcheckin->id]);
        $this->assertSame(0, $withperson);
        $this->assertSame(2, $DB->count_records('confcheckin_scan', ['confcheckin' => $f->confcheckin->id]));
    }

    /**
     * A checkpoint id of another course is refused, and nothing is recorded (cross-course id).
     */
    public function test_checkpoint_of_another_course_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $other = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $f->confcheckin->id, $f->participant, (int) $user->id);

        try {
            $this->scan($f, $other->entry, (int) $user->id, (int) $user->id);
            $this->fail('A checkpoint of another course was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidcheckpoint', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('confcheckin_scan'));
    }

    /**
     * A daily checkpoint admits a person again on another day, not twice the same day.
     */
    public function test_daily_checkpoint_admits_once_a_day(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $daily = checkpoint_service::save($id, (object) [
            'name' => 'Day pass', 'mode' => 'daily', 'alltypes' => 1, 'countsforattendance' => 1,
        ], []);
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->participant, (int) $user->id);

        $this->assertSame('green', $this->scan($f, $daily, (int) $user->id, (int) $user->id)['colour']);
        $this->assertSame('amber', $this->scan($f, $daily, (int) $user->id, (int) $user->id)['colour']);

        // Move today's scans to yesterday: today starts afresh.
        $yesterday = time() - DAYSECS;
        $DB->set_field('confcheckin_scan', 'day', scan_service::day($yesterday), ['checkpointid' => $daily->id]);
        $DB->set_field('confcheckin_scan', 'timecreated', $yesterday, ['checkpointid' => $daily->id]);
        $this->assertSame('green', $this->scan($f, $daily, (int) $user->id, (int) $user->id)['colour']);
    }

    /**
     * A holder outside the scanner's groups (separate groups, no accessallgroups) is the same red
     * as an unknown code, with no name.
     */
    public function test_holder_outside_the_scanners_groups_is_unknown(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $course = $DB->get_record('course', ['id' => $f->cm->course]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $f->cm->id]);
        $f->cm = get_coursemodule_from_id('confcheckin', $f->cm->id);
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $holder = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $scanner = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $holder->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $scanner->id]);
        ticket_service::issue_free_ticket($id, $f->participant, (int) $holder->id);

        $result = $this->scan($f, $f->entry, (int) $holder->id, (int) $scanner->id);
        $this->assertSame(['unknown', 'red', ''], [$result['outcome'], $result['colour'], $result['name']]);
    }

    /**
     * Certificates: one per person admitted at a checkpoint that counts for attendance, on
     * their first ticket; none for a person admitted only at the reception.
     */
    public function test_certificates_follow_attendance(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $ada = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $adaticket = ticket_service::issue_free_ticket($id, $f->participant, (int) $ada->id);
        ticket_service::issue_free_ticket($id, $f->reception, (int) $ada->id);
        ticket_service::issue_free_ticket($id, $f->participant, (int) $bob->id);
        ticket_service::issue_free_ticket($id, $f->reception, (int) $bob->id);

        $this->scan($f, $f->entry, (int) $ada->id, (int) $staff->id);
        $this->scan($f, $f->receptionpoint, (int) $bob->id, (int) $staff->id);

        $tickets = ticket_service::get_download_tickets($f->confcheckin, 'certificate', $f->cm, get_admin()->id);
        $this->assertSame([(int) $adaticket->id], array_map('intval', array_keys($tickets)));
    }

    /**
     * Saving a checkpoint keeps only this activity's ticket types; deleting one removes its scans;
     * a checkpoint of another course can be neither saved nor deleted (cross-course id).
     */
    public function test_checkpoint_save_and_delete_are_bound_to_the_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $other = $this->create_activity();
        $id = (int) $f->confcheckin->id;

        $saved = checkpoint_service::save($id, (object) [
            'name' => 'Mixed', 'mode' => 'once', 'alltypes' => 0, 'countsforattendance' => 0,
        ], [$f->reception, $other->reception]);
        $this->assertSame([$f->reception], checkpoint_service::get_type_ids((int) $saved->id));

        foreach (['save', 'delete'] as $action) {
            try {
                if ($action === 'save') {
                    checkpoint_service::save($id, (object) ['id' => $other->entry->id, 'name' => 'Hijack', 'mode' => 'once'], []);
                } else {
                    checkpoint_service::delete($id, (int) $other->entry->id);
                }
                $this->fail("$action accepted a checkpoint of another course.");
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidcheckpoint', $e->errorcode);
            }
        }
        $this->assertSame('Conference entry', $DB->get_field('confcheckin_checkpoint', 'name', ['id' => $other->entry->id]));

        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->reception, (int) $user->id);
        $this->scan($f, $saved, (int) $user->id, (int) $user->id);
        checkpoint_service::delete($id, (int) $saved->id);
        $this->assertSame(0, $DB->count_records('confcheckin_scan', ['checkpointid' => $saved->id]));
        $this->assertSame(0, $DB->count_records('confcheckin_checkpoint_type', ['checkpointid' => $saved->id]));
    }

    /**
     * Deleting the activity and a course reset of tickets remove its checkpoints and scans.
     */
    public function test_scans_go_with_the_activity_and_a_reset(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/confcheckin/lib.php');
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->participant, (int) $user->id);
        $this->scan($f, $f->entry, (int) $user->id, (int) $user->id);

        confcheckin_reset_userdata((object) ['courseid' => $f->cm->course, 'reset_confcheckin_tickets' => 1]);
        $this->assertSame(0, $DB->count_records('confcheckin_scan', ['confcheckin' => $id]));
        $this->assertSame(2, $DB->count_records('confcheckin_checkpoint', ['confcheckin' => $id]));

        confcheckin_delete_instance($id);
        $this->assertSame(0, $DB->count_records('confcheckin_checkpoint', ['confcheckin' => $id]));
        $this->assertSame(0, $DB->count_records('confcheckin_checkpoint_type', ['checkpointid' => $f->entry->id]));
    }

    /**
     * A red "no ticket" result offers staff who may admit walk-ins "Let in anyway" and a door
     * ticket of each type that admits there; a scanner without that right gets neither.
     */
    public function test_red_result_offers_walkin_only_to_staff_who_may(): void {
        $this->resetAfterTest();
        $f = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $f->confcheckin->id, $f->participant, (int) $user->id);

        $plain = $this->getDataGenerator()->create_user();
        $red = $this->scan($f, $f->receptionpoint, (int) $user->id, (int) $plain->id);
        $this->assertSame(['noticket', false, []], [$red['outcome'], $red['canwalkin'], $red['doortypes']]);

        $red = $this->scan($f, $f->receptionpoint, (int) $user->id, (int) get_admin()->id);
        $this->assertTrue($red['canwalkin']);
        $this->assertSame([['id' => $f->reception, 'name' => 'Reception']], $red['doortypes']);
    }

    /**
     * A walk-in is green, a rescan of them amber, and at a checkpoint that counts it earns the
     * certificate while the activity's walkincertificate is on (the default), not when off.
     */
    public function test_walkin_and_its_certificate(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $admin = (int) get_admin()->id;
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->reception, (int) $user->id);
        $token = pass_service::get_token($id, (int) $user->id);

        $this->assertSame('red', $this->scan($f, $f->entry, (int) $user->id, $admin)['colour']);
        $walkin = scan_service::admit_walkin($f->cm, $f->confcheckin, (int) $f->entry->id, $token, $admin);
        $this->assertSame(['walkin', 'green'], [$walkin['outcome'], $walkin['colour']]);
        $this->assertSame(['repeat', 'amber'], array_values(array_intersect_key(
            $this->scan($f, $f->entry, (int) $user->id, $admin),
            ['outcome' => 0, 'colour' => 0]
        )));
        // Letting them in twice records one walk-in.
        scan_service::admit_walkin($f->cm, $f->confcheckin, (int) $f->entry->id, $token, $admin);
        $this->assertSame(1, $DB->count_records('confcheckin_scan', ['userid' => $user->id, 'outcome' => 'walkin']));

        $this->assertEquals(1, $DB->get_field('confcheckin', 'walkincertificate', ['id' => $id]));
        $this->assertTrue(scan_service::has_attended($id, (int) $user->id));
        $DB->set_field('confcheckin', 'walkincertificate', 0, ['id' => $id]);
        $this->assertFalse(scan_service::has_attended($id, (int) $user->id));
    }

    /**
     * A door ticket: of a type that admits at the checkpoint, origin door with the note, and the
     * person admitted with it. A type that does not admit there, or of another course, is refused.
     */
    public function test_door_ticket(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $other = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $admin = (int) get_admin()->id;
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->participant, (int) $user->id);
        $token = pass_service::get_token($id, (int) $user->id);

        foreach ([$f->participant, $other->reception] as $wrongtype) {
            try {
                $receptionid = (int) $f->receptionpoint->id;
                scan_service::issue_door_ticket($f->cm, $f->confcheckin, $receptionid, $token, $wrongtype, '', $admin);
                $this->fail('A ticket type that does not admit here was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidtickettype', $e->errorcode);
            }
        }

        $result = scan_service::issue_door_ticket(
            $f->cm,
            $f->confcheckin,
            (int) $f->receptionpoint->id,
            $token,
            $f->reception,
            ' Paid cash 3000 yen ',
            $admin
        );
        $this->assertSame(['admitted', 'green'], [$result['outcome'], $result['colour']]);
        $ticket = $DB->get_record('confcheckin_ticket', ['userid' => $user->id, 'tickettypeid' => $f->reception], '*', MUST_EXIST);
        $this->assertSame(['door', 'Paid cash 3000 yen'], [$ticket->origin, $ticket->note]);
        $this->assertTrue($DB->record_exists('confcheckin_scan', ['ticketid' => $ticket->id, 'outcome' => 'admitted']));
        $this->assertSame('amber', $this->scan($f, $f->receptionpoint, (int) $user->id, $admin)['colour']);
    }

    /**
     * A door ticket is not issued to someone already in, or already holding a ticket that admits
     * there (a second phone, a repeated request): they get the normal scan result and keep the
     * tickets they have, so no extra place is taken.
     */
    public function test_door_ticket_is_not_issued_twice(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $id = (int) $f->confcheckin->id;
        $admin = (int) get_admin()->id;
        $receptionid = (int) $f->receptionpoint->id;
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->participant, (int) $user->id);
        $token = pass_service::get_token($id, (int) $user->id);

        $first = scan_service::issue_door_ticket($f->cm, $f->confcheckin, $receptionid, $token, $f->reception, '', $admin);
        $second = scan_service::issue_door_ticket($f->cm, $f->confcheckin, $receptionid, $token, $f->reception, '', $admin);
        $this->assertSame('green', $first['colour']);
        $this->assertSame('amber', $second['colour']);
        $this->assertSame(1, $DB->count_records('confcheckin_ticket', ['userid' => $user->id, 'tickettypeid' => $f->reception]));
        $this->assertSame(1, $DB->count_records('confcheckin_scan', ['userid' => $user->id, 'outcome' => 'admitted']));

        // Holding a ticket that admits, not yet scanned: admitted with it, no door ticket.
        $holder = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, $f->reception, (int) $holder->id);
        $token = pass_service::get_token($id, (int) $holder->id);
        $result = scan_service::issue_door_ticket($f->cm, $f->confcheckin, $receptionid, $token, $f->reception, '', $admin);
        $this->assertSame('green', $result['colour']);
        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['userid' => $holder->id, 'origin' => 'door']));
    }

    /**
     * Walk-ins and door tickets need mod/confcheckin:admitwalkin.
     */
    public function test_walkin_and_door_ticket_need_the_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        $plain = $this->getDataGenerator()->create_user();
        $token = pass_service::get_token((int) $f->confcheckin->id, (int) $user->id);

        foreach (['walkin', 'door'] as $action) {
            try {
                if ($action === 'walkin') {
                    scan_service::admit_walkin($f->cm, $f->confcheckin, (int) $f->entry->id, $token, (int) $plain->id);
                } else {
                    scan_service::issue_door_ticket(
                        $f->cm,
                        $f->confcheckin,
                        (int) $f->entry->id,
                        $token,
                        $f->participant,
                        '',
                        (int) $plain->id
                    );
                }
                $this->fail("$action without the capability was accepted.");
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
        $this->assertSame(0, $DB->count_records('confcheckin_scan'));
        $this->assertSame(0, $DB->count_records('confcheckin_ticket'));
    }
}
