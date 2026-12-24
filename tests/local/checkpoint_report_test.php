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
     * An activity with a Reception ticket type and a Reception checkpoint admitting it once.
     *
     * @return array [confcheckin, cm, its id, the ticket type id, the checkpoint]
     */
    private function create_reception(): array {
        global $DB;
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
        return [$confcheckin, $cm, $id, $typeid, $checkpoint];
    }

    /**
     * A reception checkpoint with Ada (reception ticket, came in), Bob (reception ticket, not
     * yet), Cy (turned away, then let in as a walk-in) and an unknown code.
     */
    public function test_three_tabs(): void {
        $this->resetAfterTest();
        [$confcheckin, $cm, $id, $typeid, $checkpoint] = $this->create_reception();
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
     * The download escapes its plain-text cells for a format that prints them as HTML (core's
     * HTML and PDF formats), so a door note or a name with a tag is text there, not markup or an
     * image the server fetches; CSV and spreadsheets get the text unchanged.
     */
    public function test_download_escapes_cells_for_html_formats(): void {
        global $DB;
        $this->resetAfterTest();
        [$confcheckin, $cm, $id, $typeid, $checkpoint] = $this->create_reception();
        $admin = (int) get_admin()->id;
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Theo &amp; Co', 'lastname' => 'Test']);
        pass_service::ensure($id, (int) $user->id);
        $token = pass_service::get_token($id, (int) $user->id);
        $DB->insert_record('confcheckin_ticket', (object) [
            'confcheckin' => $id, 'tickettypeid' => $typeid, 'userid' => $user->id, 'origin' => 'door',
            'note' => '<img src="http://example.invalid/x.png">', 'qrtoken' => str_repeat('ab', 32),
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        scan_service::scan($cm, $confcheckin, (int) $checkpoint->id, $token, $admin);

        $columns = checkpoint_report::columns('admitted');
        $rows = (new checkpoint_report($cm, $checkpoint, $admin))->rows('admitted');
        $this->assertCount(1, $rows);
        $html = implode("\n", checkpoint_report::download_record($rows[0], $columns, true));
        $plain = implode("\n", checkpoint_report::download_record($rows[0], $columns, false));
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img src=&quot;http://example.invalid/x.png&quot;&gt;', $html);
        $this->assertStringContainsString('<img src="http://example.invalid/x.png">', $plain);
    }

    /**
     * In separate groups, a viewer without accessallgroups sees only the people of their groups,
     * and of the scans that matched no one only their own (bug, 2026-12-24: another group's
     * refusals, logged without a name, showed to them); someone with accessallgroups sees all.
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

        $checkpointid = (int) reset($checkpoints)->id;
        $admin = get_admin();
        scan_service::scan($cm, $confcheckin, $checkpointid, str_repeat('cd', 32), (int) $admin->id);
        scan_service::scan($cm, $confcheckin, $checkpointid, str_repeat('ef', 32), (int) $viewer->id);
        $scanners = fn(checkpoint_report $r): array =>
            array_column(array_column($r->rows('turnedaway'), 'cells'), 'scannedby');
        $this->assertSame([fullname($viewer)], $scanners($report));
        $everyone = new checkpoint_report($cm, reset($checkpoints), (int) $admin->id);
        $this->assertSame([fullname($admin), fullname($viewer)], $scanners($everyone));

        // The Checkpoints page's count follows the same rule.
        foreach ([$mine, $theirs] as $holder) {
            $token = pass_service::get_token($id, (int) $holder->id);
            scan_service::scan($cm, $confcheckin, $checkpointid, $token, (int) $admin->id);
        }
        $this->assertSame([$checkpointid => 1], checkpoint_report::admitted_counts($cm, $id, (int) $viewer->id));
        $this->assertSame([$checkpointid => 2], checkpoint_report::admitted_counts($cm, $id, (int) $admin->id));
    }
}
