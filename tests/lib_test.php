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

namespace mod_confcheckin;

use advanced_testcase;
use mod_confcheckin\local\marker;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Tests for confcheckin_pluginfile(), which serves the marker images (preflight 5a,
 * 2026-12-05: the file server had no test). Only refusals are tested: a served file
 * ends the request.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('confcheckin_pluginfile')]
final class lib_test extends advanced_testcase {
    /**
     * Loads lib.php, where the callback is declared.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/confcheckin/lib.php');
    }

    /**
     * Creates an activity with one ticket type carrying a marker image.
     *
     * @param \stdClass $course The course
     * @return array{0: \cm_info, 1: \context_module, 2: int} [$cm, $context, $tickettypeid]
     */
    private function create_activity_with_marker(\stdClass $course): array {
        global $DB;

        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($confcheckin->cmid);
        $context = \context_module::instance($cm->id);
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Banquet',
            'price'        => '0.00',
            'currency'     => 'JPY',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_confcheckin',
            'filearea'  => marker::FILEAREA,
            'itemid'    => $tickettypeid,
            'filepath'  => '/',
            'filename'  => 'banquet.png',
        ], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        return [$cm, $context, $tickettypeid];
    }

    /**
     * A student, who cannot manage ticket types, is refused a marker image.
     */
    public function test_pluginfile_requires_managetickettypes(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        [$cm, $context, $tickettypeid] = $this->create_activity_with_marker($course);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $this->expectException(\required_capability_exception::class);
        confcheckin_pluginfile($course, $cm, $context, marker::FILEAREA, [$tickettypeid, 'banquet.png'], false);
    }

    /**
     * A manager is refused, with false, any file area but the marker one, a ticket type of
     * another activity named in the URL, and a file name that is not the marker's.
     */
    public function test_pluginfile_refuses_what_is_not_this_activitys_marker(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        [$cm, $context, $tickettypeid] = $this->create_activity_with_marker($course);
        [, , $othertickettypeid] = $this->create_activity_with_marker($course);
        $this->setAdminUser();

        $area = marker::FILEAREA;
        $this->assertFalse(confcheckin_pluginfile($course, $cm, $context, 'intro', [$tickettypeid, 'banquet.png'], false));
        $this->assertFalse(confcheckin_pluginfile($course, $cm, $context, $area, [$othertickettypeid, 'banquet.png'], false));
        $this->assertFalse(confcheckin_pluginfile($course, $cm, $context, $area, [$tickettypeid, 'other.png'], false));
        $coursecontext = \context_course::instance($course->id);
        $this->assertFalse(confcheckin_pluginfile($course, $cm, $coursecontext, $area, [$tickettypeid, 'banquet.png'], false));
    }

    /**
     * The group or enrolment method a ticket type requires stays in the form's list when it is disabled or
     * deleted: without it, saving the type opened it to everybody (0.4.2 audit).
     */
    public function test_a_lost_requirement_stays_in_the_options(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $enrolid = (int) $DB->get_field('enrol', 'id', ['courseid' => $course->id, 'enrol' => 'manual'], MUST_EXIST);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['id' => $enrolid]);

        $this->assertArrayNotHasKey($enrolid, confcheckin_enrol_options((int) $course->id));
        $this->assertArrayHasKey($enrolid, confcheckin_enrol_options((int) $course->id, $enrolid));
        $this->assertArrayHasKey(987654, confcheckin_enrol_options((int) $course->id, 987654));
        $this->assertArrayNotHasKey(987654, confcheckin_group_options((int) $course->id));
        $this->assertArrayHasKey(987654, confcheckin_group_options((int) $course->id, 987654));
    }
}
