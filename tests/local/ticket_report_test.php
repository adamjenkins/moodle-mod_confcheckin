<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_confcheckin\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the counts and filters of the tickets and check-in report.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(ticket_report::class)]
final class ticket_report_test extends advanced_testcase {
    /**
     * Counts per type and origin, and the filters, all limited to the people given.
     */
    public function test_summary_and_filters(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('mod_confcheckin');
        $course = $generator->create_course(['summary' => '']);
        $id = (int) $generator->create_module('confcheckin', ['course' => $course->id])->id;
        $conference = (int) $plugin->create_tickettype(['confcheckin' => $id, 'name' => 'Conference', 'isconference' => 1])->id;
        $dinner = (int) $plugin->create_tickettype([
            'confcheckin' => $id, 'name' => 'Dinner', 'sortorder' => 1, 'givescertificate' => 0,
        ])->id;
        $users = [];
        foreach (['ann', 'bob', 'cat', 'dan', 'eve'] as $name) {
            $users[$name] = $generator->create_user(['firstname' => $name, 'lastname' => 'X']);
        }
        $give = fn(int $type, string $name, string $origin, int $in = 0) => $plugin->create_ticket([
            'tickettypeid' => $type, 'userid' => $users[$name]->id, 'origin' => $origin, 'checkedin' => $in,
        ]);
        $give($conference, 'ann', 'purchase', 1);
        $give($dinner, 'ann', 'promo');
        $give($conference, 'bob', 'grant');
        $give($dinner, 'cat', 'purchase');
        // Eve is not among the people the viewer may see.
        $give($conference, 'eve', 'purchase', 1);
        $seen = $users;
        unset($seen['eve']);
        $report = new ticket_report($id, $seen);

        $rows = $report->summary();
        $this->assertSame([$conference, $dinner], array_keys($rows));
        $this->assertSame([2, 1], [$rows[$conference]->issued, $rows[$conference]->camein]);
        $this->assertSame(
            ['purchase' => 1, 'free' => 0, 'promo' => 0, 'grant' => 1, 'door' => 0, 'sponsor' => 0],
            $rows[$conference]->origins
        );
        $this->assertSame([2, 0], [$rows[$dinner]->issued, $rows[$dinner]->camein]);

        $names = function (int $type = 0, string $origin = '', string $status = '') use (&$report): array {
            return array_values(array_map(
                fn(\stdClass $user): string => $user->firstname,
                $report->people($type, $origin, $status)
            ));
        };
        $this->assertSame(['ann', 'bob', 'cat', 'dan'], $names());
        $this->assertSame(['ann', 'bob'], $names($conference));
        $this->assertSame(['ann', 'cat'], $names($dinner));
        $this->assertSame(['dan'], $names(ticket_report::NO_TICKET));
        $this->assertSame(['ann', 'cat'], $names(0, 'purchase'));
        // The type and the origin must be of the same ticket: Ann bought the other one.
        $this->assertSame(['cat'], $names($dinner, 'purchase'));
        $this->assertSame(['ann'], $names(0, '', 'in'));
        $this->assertSame(['cat'], $names($dinner, '', 'out'));

        // Someone with two conference tickets, from before the types were marked.
        $this->assertSame([], $names(ticket_report::SEVERAL));
        $give($conference, 'bob', 'free');
        $report = new ticket_report($id, $seen);
        $this->assertSame(['bob'], $names(ticket_report::SEVERAL));
    }
}
