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
 * Tests for the checkpoint report: who came in (with a ticket, a door ticket or as a walk-in),
 * who has not yet, who was turned away and whether they came in later, and the group rule.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(checkpoint_report::class)]
final class checkpoint_report_test extends advanced_testcase {
    /**
     * A reception checkpoint with Ada (reception ticket, came in), Bob (reception ticket, not
     * yet), Cy (turned away, then let in as a walk-in) and an unknown code.
     */
    public function test_three_tabs(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);
        $id = (int) $confcheckin->id;
        $typeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $id, 'name' => 'Reception', 'price' => '0.00', 'currency' => 'JPY', 'sortorder' => 0,
            'visible' => 1, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $checkpoint = checkpoint_service::save($id, (object) [
            'name' => 'Reception', 'mode' => 'once', 'alltypes' => 0, 'countsforattendance' => 0,
        ], [$typeid]);
        $admin = (int) get_admin()->id;
        $users = [];
        foreach (['Ada', 'Bob', 'Cy'] as $name) {
            $users[$name] = $this->getDataGenerator()->create_user(['firstname' => $name, 'lastname' => 'Test']);
            pass_service::ensure($id, (int) $users[$name]->id);
        }
        ticket_service::issue_free_ticket($id, $typeid, (int) $users['Ada']->id);
        ticket_service::issue_free_ticket($id, $typeid, (int) $users['Bob']->id);
        $scan = fn($name) => scan_service::scan(
            $cm,
            $confcheckin,
            (int) $checkpoint->id,
            pass_service::get_token($id, (int) $users[$name]->id),
            $admin
        );
        $scan('Ada');
        $scan('Cy');
        $cytoken = pass_service::get_token($id, (int) $users['Cy']->id);
        scan_service::admit_walkin($cm, $confcheckin, (int) $checkpoint->id, $cytoken, $admin);
        scan_service::scan($cm, $confcheckin, (int) $checkpoint->id, str_repeat('cd', 32), $admin);

        $report = new checkpoint_report($cm, $checkpoint, $admin);
        $admitted = $report->rows('admitted');
        $this->assertSame(['Ada Test', 'Cy Test'], array_column(array_column($admitted, 'cells'), 'fullname'));
        $this->assertSame(['Reception', 'Walk-in (no ticket)'], array_column(array_column($admitted, 'cells'), 'admission'));

        $notyet = $report->rows('notyet');
        $this->assertSame(['Bob Test'], array_column(array_column($notyet, 'cells'), 'fullname'));

        $away = array_column($report->rows('turnedaway'), 'cells');
        $this->assertSame(['Cy Test', '(not recognised)'], array_column($away, 'fullname'));
        $this->assertSame(['No ticket that admits here', 'Badge not recognised'], array_column($away, 'reason'));
        $this->assertSame(['Yes', '-'], array_column($away, 'latercame'));
    }

    /**
     * In separate groups, a viewer without accessallgroups sees only the people of their groups.
     */
    public function test_group_rule(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module(
            'confcheckin',
            ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]
        );
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);
        $id = (int) $confcheckin->id;
        $typeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $id, 'name' => 'Participant', 'price' => '0.00', 'currency' => 'JPY', 'sortorder' => 0,
            'visible' => 1, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $checkpoints = checkpoint_service::get_checkpoints($id);
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $mine = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Mine', 'lastname' => 'Test']);
        $theirs = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Theirs', 'lastname' => 'Test']);
        $viewer = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $mine->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $viewer->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $theirs->id]);
        ticket_service::issue_free_ticket($id, $typeid, (int) $mine->id);
        ticket_service::issue_free_ticket($id, $typeid, (int) $theirs->id);

        $report = new checkpoint_report($cm, reset($checkpoints), (int) $viewer->id);
        $this->assertSame(['Mine Test'], array_column(array_column($report->rows('notyet'), 'cells'), 'fullname'));
    }
}
