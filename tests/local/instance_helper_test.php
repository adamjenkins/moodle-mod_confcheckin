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
 * Tests for \mod_confcheckin\local\instance_helper's instance-scoping lookups: the same
 * "does this id belong to this instance, with an identical error either way" pattern
 * used throughout this project (see RELATIONS.md).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(instance_helper::class)]
final class instance_helper_test extends advanced_testcase {
    public function test_require_tickettype_in_instance_no_enumeration_oracle(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckina = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $confcheckinb = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);

        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckinb->id,
            'name'         => 'Belongs to B',
            'price'        => '0.00',
            'currency'     => 'USD',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);

        // A ticket type belonging to instance B, looked up scoped to instance A.
        $wronginstancemessage = null;
        try {
            instance_helper::require_tickettype_in_instance((int) $confcheckina->id, $tickettypeid);
        } catch (\moodle_exception $e) {
            $wronginstancemessage = $e->getMessage();
        }

        // A tickettypeid that does not exist at all.
        $nonexistentmessage = null;
        try {
            instance_helper::require_tickettype_in_instance((int) $confcheckina->id, $tickettypeid + 999999);
        } catch (\moodle_exception $e) {
            $nonexistentmessage = $e->getMessage();
        }

        $this->assertNotNull($wronginstancemessage);
        $this->assertSame($wronginstancemessage, $nonexistentmessage);

        // Scoped to its real instance, the lookup succeeds.
        $record = instance_helper::require_tickettype_in_instance((int) $confcheckinb->id, $tickettypeid);
        $this->assertSame($tickettypeid, (int) $record->id);
    }

    public function test_require_promocode_in_instance_no_enumeration_oracle(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckina = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $confcheckinb = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);

        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckinb->id,
            'name'         => 'Belongs to B',
            'price'        => '0.00',
            'currency'     => 'USD',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        $promocodeid = (int) $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin'  => $confcheckinb->id,
            'code'         => 'BCODE',
            'tickettypeid' => $tickettypeid,
            'timesused'    => 0,
            'timecreated'  => time(),
        ]);

        $wronginstancemessage = null;
        try {
            instance_helper::require_promocode_in_instance((int) $confcheckina->id, $promocodeid);
        } catch (\moodle_exception $e) {
            $wronginstancemessage = $e->getMessage();
        }

        $nonexistentmessage = null;
        try {
            instance_helper::require_promocode_in_instance((int) $confcheckina->id, $promocodeid + 999999);
        } catch (\moodle_exception $e) {
            $nonexistentmessage = $e->getMessage();
        }

        $this->assertNotNull($wronginstancemessage);
        $this->assertSame($wronginstancemessage, $nonexistentmessage);
    }

    /**
     * In separate groups, a holder of mod/confcheckin:downloadbadges without
     * moodle/site:accessallgroups can download the PDFs of their own group's holders
     * only (preflight 7h, 2026-12-05: badge.php ignored the group mode).
     */
    public function test_require_ticket_download_separate_groups(): void {
        $this->resetAfterTest();

        [$cm, $context, $teacher, $ticketa, $ticketb] = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_separate_groups_fixture('mod/confcheckin:downloadbadges');
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $context, $teacher));
        $this->setUser($teacher);

        instance_helper::require_ticket_download($cm, $context, $ticketa, 'ticket', (int) $teacher->id);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:invalidticket', 'confcheckin'));
        instance_helper::require_ticket_download($cm, $context, $ticketb, 'ticket', (int) $teacher->id);
    }

    /**
     * can_access_holder(), the rule the check-in report's toggle, the QR scanner and both
     * badge downloads share: everyone outside separate groups, and in separate groups
     * holders sharing one of the viewer's groups, or anyone for a viewer with
     * moodle/site:accessallgroups (preflight 5a, 2026-12-05).
     */
    public function test_can_access_holder(): void {
        global $DB;
        $this->resetAfterTest();

        [$cm, $context, $teacher, $ticketa, $ticketb] = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_separate_groups_fixture('mod/confcheckin:scancheckin');
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $context, $teacher));

        $this->assertTrue(instance_helper::can_access_holder($cm, $context, (int) $ticketa->userid, (int) $teacher->id));
        $this->assertFalse(instance_helper::can_access_holder($cm, $context, (int) $ticketb->userid, (int) $teacher->id));

        $editor = $this->getDataGenerator()->create_and_enrol($cm->get_course(), 'editingteacher');
        $this->assertTrue(instance_helper::can_access_holder($cm, $context, (int) $ticketb->userid, (int) $editor->id));

        $DB->set_field('course_modules', 'groupmode', VISIBLEGROUPS, ['id' => $cm->id]);
        rebuild_course_cache((int) $cm->course, true);
        $cm = get_fast_modinfo((int) $cm->course)->get_cm((int) $cm->id);
        $this->assertTrue(instance_helper::can_access_holder($cm, $context, (int) $ticketb->userid, (int) $teacher->id));
    }

    /**
     * A course that forces separate groups limits a viewer the same way on the pages, which pass
     * a cm_info, and in the web services, which pass a plain record (bug, 2026-12-24: without
     * FEATURE_GROUPS the pages showed everyone, while a scan of the same person said "not
     * recognised").
     */
    public function test_forced_separate_groups_apply_to_pages_and_web_services(): void {
        $this->resetAfterTest();

        [$cminfo, $context, $teacher, $ticketa, $ticketb] = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_separate_groups_fixture('mod/confcheckin:scancheckin', true);
        $record = get_coursemodule_from_id('confcheckin', $cminfo->id, 0, false, MUST_EXIST);
        $viewerid = (int) $teacher->id;

        $answers = [];
        foreach (['page' => $cminfo, 'web service' => $record] as $caller => $cm) {
            $answers[$caller] = [
                'own group'   => instance_helper::can_access_holder($cm, $context, (int) $ticketa->userid, $viewerid),
                'other group' => instance_helper::can_access_holder($cm, $context, (int) $ticketb->userid, $viewerid),
            ];
        }
        $expected = ['own group' => true, 'other group' => false];
        $this->assertSame(['page' => $expected, 'web service' => $expected], $answers);
    }
}
