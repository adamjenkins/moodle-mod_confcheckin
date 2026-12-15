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

namespace mod_confcheckin\external;

use advanced_testcase;
use mod_confcheckin\local\checkpoint_service;
use mod_confcheckin\local\pass_service;
use mod_confcheckin\local\ticket_service;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the scan AJAX external function: the capability, the checkpoint bound to the
 * activity of the cmid, and the result the scanner shows.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(scan::class)]
final class scan_test extends advanced_testcase {
    /**
     * A course with an activity, a free ticket type, an attendee holding it and a teacher.
     *
     * @return \stdClass course, cm, confcheckin, checkpoint, attendee, teacher, student
     */
    private function create_fixture(): \stdClass {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Participant',
            'price'        => '0.00',
            'currency'     => 'JPY',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        $attendee = $this->getDataGenerator()->create_and_enrol($course, 'student');
        ticket_service::issue_free_ticket((int) $confcheckin->id, $tickettypeid, (int) $attendee->id);
        $checkpoints = checkpoint_service::get_checkpoints((int) $confcheckin->id);

        return (object) [
            'course'      => $course,
            'cm'          => get_coursemodule_from_instance('confcheckin', $confcheckin->id),
            'confcheckin' => $confcheckin,
            'checkpoint'  => reset($checkpoints),
            'attendee'    => $attendee,
            'token'       => pass_service::get_token((int) $confcheckin->id, (int) $attendee->id),
            'teacher'     => $this->getDataGenerator()->create_and_enrol($course, 'editingteacher'),
        ];
    }

    /**
     * A teacher scans green, then amber.
     */
    public function test_teacher_scans_green_then_amber(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->setUser($f->teacher);

        $first = scan::clean_returnvalue(
            scan::execute_returns(),
            scan::execute((int) $f->cm->id, (int) $f->checkpoint->id, $f->token)
        );
        $this->assertSame('green', $first['colour']);
        $this->assertSame(fullname($f->attendee), $first['name']);
        $second = scan::clean_returnvalue(
            scan::execute_returns(),
            scan::execute((int) $f->cm->id, (int) $f->checkpoint->id, $f->token)
        );
        $this->assertSame('amber', $second['colour']);
    }

    /**
     * A student, without mod/confcheckin:scancheckin, cannot scan.
     */
    public function test_student_cannot_scan(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->setUser($f->attendee);

        try {
            scan::execute((int) $f->cm->id, (int) $f->checkpoint->id, $f->token);
            $this->fail('A student scanned.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('confcheckin_scan'));
    }

    /**
     * A checkpoint id of another course, sent with this course's cmid, is refused (cross-course id).
     */
    public function test_checkpoint_of_another_course_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $other = $this->create_fixture();
        $this->setUser($f->teacher);

        try {
            scan::execute((int) $f->cm->id, (int) $other->checkpoint->id, $f->token);
            $this->fail('A checkpoint of another course was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidcheckpoint', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('confcheckin_scan'));
    }

    /**
     * A teacher of one course scanning through another course's cmid is refused.
     */
    public function test_teacher_of_another_course_cannot_scan_here(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $other = $this->create_fixture();
        $this->setUser($other->teacher);

        $this->expectException(\moodle_exception::class);
        scan::execute((int) $f->cm->id, (int) $f->checkpoint->id, $f->token);
    }

    /**
     * A scanner without mod/confcheckin:admitwalkin (a non-editing teacher given scancheckin)
     * sees a red result without the walk-in actions and cannot call them; an editing teacher can.
     */
    public function test_walkin_needs_admitwalkin(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        // A checkpoint that the attendee's Participant ticket does not admit at.
        $reception = checkpoint_service::save((int) $f->confcheckin->id, (object) [
            'name' => 'Reception', 'mode' => 'once', 'alltypes' => 0, 'countsforattendance' => 0,
        ], []);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $context = \context_module::instance($f->cm->id);
        assign_capability('mod/confcheckin:scancheckin', CAP_ALLOW, $role, $context->id);
        $scanner = $this->getDataGenerator()->create_and_enrol($f->course, 'teacher');

        $this->setUser($scanner);
        $red = scan::execute((int) $f->cm->id, (int) $reception->id, $f->token);
        $this->assertSame(['noticket', false], [$red['outcome'], $red['canwalkin']]);
        try {
            admit_walkin::execute((int) $f->cm->id, (int) $reception->id, $f->token);
            $this->fail('A scanner without admitwalkin let someone in.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($f->teacher);
        $walkin = admit_walkin::clean_returnvalue(
            admit_walkin::execute_returns(),
            admit_walkin::execute((int) $f->cm->id, (int) $reception->id, $f->token)
        );
        $this->assertSame(['walkin', 'green'], [$walkin['outcome'], $walkin['colour']]);
    }
}
