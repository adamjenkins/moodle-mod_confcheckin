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
use core_external\external_description;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use mod_confcheckin\local\checkpoint_service;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\pass_service;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the sponsor web services, and the owner's hard rule (2026-12-15: "we don't give lists
 * to sponsors, ever"): a sponsor's staff member can reach no page or web service that lists
 * attendees or grants.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(sponsor_grant_ticket::class)]
#[CoversClass(sponsor_undo_ticket::class)]
final class sponsor_test extends advanced_testcase {
    /**
     * A course with an activity, a Guest type, a sponsor, its staff member (a student) and a guest.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        global $DB;

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $confcheckin = $gen->create_module('confcheckin', ['course' => $course->id]);
        $f = (object) [
            'course'      => $course,
            'confcheckin' => $confcheckin,
            'cm'          => get_coursemodule_from_instance('confcheckin', $confcheckin->id),
            'staff'       => $gen->create_and_enrol($course, 'student'),
            'guest'       => $gen->create_and_enrol($course, 'student', ['firstname' => 'Gail', 'lastname' => 'Guest']),
        ];
        $f->guesttype = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Guest', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 0, 'visible' => 1, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $f->sponsor = (int) $DB->insert_record('confcheckin_sponsor', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Acme', 'tickettypeid' => $f->guesttype,
            'allowance' => null, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('confcheckin_sponsor_staff', (object) ['sponsorid' => $f->sponsor, 'userid' => $f->staff->id]);
        $f->token = pass_service::get_token((int) $confcheckin->id, (int) $f->guest->id);
        return $f;
    }

    /**
     * Staff grant then undo through the web services; the answer is about the one person.
     */
    public function test_grant_and_undo(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->setUser($f->staff);

        $result = \core_external\external_api::clean_returnvalue(
            sponsor_grant_ticket::execute_returns(),
            sponsor_grant_ticket::execute((int) $f->cm->id, $f->sponsor, $f->token)
        );
        $this->assertSame(['granted', 'Gail Guest', true], [$result['outcome'], $result['name'], $result['canundo']]);
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id, 'sponsorid' => $f->sponsor]));

        $undone = \core_external\external_api::clean_returnvalue(
            sponsor_undo_ticket::execute_returns(),
            sponsor_undo_ticket::execute((int) $f->cm->id, $f->sponsor, $f->token)
        );
        $this->assertSame('undone', $undone['outcome']);
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
    }

    /**
     * A sponsor id of another course is refused at this cmid, even for an editing teacher of both.
     */
    public function test_sponsor_of_another_course_is_refused(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $g = $this->create_fixture();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user((int) $teacher->id, (int) $f->course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user((int) $teacher->id, (int) $g->course->id, 'editingteacher');
        $this->setUser($teacher);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:invalidsponsor', 'confcheckin'));
        sponsor_grant_ticket::execute((int) $f->cm->id, $g->sponsor, $f->token);
    }

    /**
     * The hard rule: a sponsor's staff member reaches no list. Every page that lists attendees,
     * tickets, scans or grants refuses them; every other web service refuses them; and the two
     * sponsor web services return one person's result, with no list anywhere in their structure.
     */
    public function test_sponsor_staff_reach_no_list(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $checkpoints = checkpoint_service::get_checkpoints((int) $f->confcheckin->id);
        $checkpointid = (int) reset($checkpoints)->id;
        $cmid = (int) $f->cm->id;
        $this->setUser($f->staff);

        // The guards of the pages with lists: report.php and checkpointreport.php (viewreport),
        // sponsors.php, tickettypes.php, checkpoints.php, orphanedtickets.php, promocodes.php
        // (manage), badges.php (downloadbadges), scan.php (scancheckin), templates.php.
        $guards = [
            'viewreport'        => fn() => instance_helper::require_viewreport($cmid),
            'manage'            => fn() => instance_helper::require_manage($cmid),
            'downloadbadges'    => fn() => instance_helper::require_downloadbadges($cmid),
            'scancheckin'       => fn() => instance_helper::require_scancheckin($cmid),
            'managetemplates'   => fn() => instance_helper::require_managetemplates($cmid),
            'record_checkin'    => fn() => record_checkin::execute($cmid, $f->token),
            'scan'              => fn() => scan::execute($cmid, $checkpointid, $f->token),
            'admit_walkin'      => fn() => admit_walkin::execute($cmid, $checkpointid, $f->token),
            'issue_door_ticket' => fn() => issue_door_ticket::execute($cmid, $checkpointid, $f->token, $f->guesttype),
            'toggle_visible'    => fn() => toggle_tickettype_visible::execute($cmid, $f->guesttype, false),
            'get_templates'     => fn() => get_templates::execute($cmid),
            'save_template'     => fn() => save_template::execute($cmid, 'badge', '<p>x</p>', '', 'hagaki', 0, 0, 'x'),
            'preview_template'  => fn() => preview_template::execute($cmid, 'badge'),
            'get_tickettypes'   => fn() => get_tickettypes::execute($cmid),
        ];
        $reached = [];
        foreach ($guards as $name => $call) {
            try {
                $call();
                $reached[] = $name;
            } catch (\required_capability_exception $e) {
                // Refused, as it must be.
                continue;
            }
        }
        $this->assertSame([], $reached, 'Sponsor staff reached: ' . implode(', ', $reached));

        // Every web service of the plugin is in $guards or is a sponsor one: a new one must be added.
        $functions = [];
        include(__DIR__ . '/../../db/services.php');
        $this->assertEqualsCanonicalizing([
            'mod_confcheckin_record_checkin', 'mod_confcheckin_scan', 'mod_confcheckin_admit_walkin',
            'mod_confcheckin_issue_door_ticket', 'mod_confcheckin_toggle_tickettype_visible',
            'mod_confcheckin_sponsor_grant_ticket', 'mod_confcheckin_sponsor_undo_ticket',
            'mod_confcheckin_get_templates', 'mod_confcheckin_save_template', 'mod_confcheckin_preview_template',
            'mod_confcheckin_get_tickettypes',
        ], array_keys($functions));

        // The sponsor web services describe one person, never a list.
        foreach ([sponsor_grant_ticket::execute_returns(), sponsor_undo_ticket::execute_returns()] as $returns) {
            $this->assertFalse($this->has_list($returns));
        }
        $this->assertSame(
            ['outcome', 'colour', 'title', 'name', 'detail', 'canundo'],
            array_keys(sponsor_grant_ticket::execute($cmid, $f->sponsor, $f->token))
        );
    }

    /**
     * Whether a return description holds a list anywhere.
     *
     * @param external_description $description
     * @return bool
     */
    private function has_list(external_description $description): bool {
        if ($description instanceof external_multiple_structure) {
            return true;
        }
        if ($description instanceof external_single_structure) {
            foreach ($description->keys as $key) {
                if ($this->has_list($key)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Once the guest is in, the undo web service refuses the sponsor's staff, and warns an
     * organiser before it undoes (owner, 2026-12-24).
     */
    public function test_undo_once_the_guest_is_in(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $organiser = $this->getDataGenerator()->create_and_enrol($f->course, 'editingteacher');
        $cmid = (int) $f->cm->id;
        $undo = fn(bool ...$confirmed): string => \core_external\external_api::clean_returnvalue(
            sponsor_undo_ticket::execute_returns(),
            sponsor_undo_ticket::execute($cmid, $f->sponsor, $f->token, ...$confirmed)
        )['outcome'];

        $this->setUser($f->staff);
        sponsor_grant_ticket::execute($cmid, $f->sponsor, $f->token);
        $checkpoints = checkpoint_service::get_checkpoints((int) $f->confcheckin->id);
        $this->setUser($organiser);
        $this->assertSame('admitted', scan::execute($cmid, (int) reset($checkpoints)->id, $f->token)['outcome']);

        $this->setUser($f->staff);
        $this->assertSame('alreadyin', $undo());
        $this->setUser($organiser);
        $this->assertSame('confirmundo', $undo());
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
        $this->assertSame('undone', $undo(true));
        $this->assertFalse($DB->record_exists('confcheckin_ticket', ['userid' => $f->guest->id]));
    }
}
