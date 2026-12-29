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

namespace mod_confcheckin\table;

use advanced_testcase;
use mod_confcheckin\local\checkin_service;
use mod_confcheckin\local\ticket_service;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The sortable tables (owner, 2026-12-05: every table sortable by its column headers).
 *
 * @package    mod_confcheckin
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(array_table::class)]
#[CoversClass(report_table::class)]
#[CoversClass(tickettypes_table::class)]
#[CoversClass(promocodes_table::class)]
#[CoversClass(orphanedtickets_table::class)]
#[CoversClass(mytickets_table::class)]
#[CoversClass(index_table::class)]
final class tables_test extends advanced_testcase {
    /**
     * Sets a table's sort as a header click would, then sets it up.
     *
     * @param array_table $table
     * @param string $column
     * @param int $direction SORT_ASC or SORT_DESC
     * @return void
     */
    private function sort_by(array_table $table, string $column, int $direction = SORT_ASC): void {
        $table->set_sortdata([['sortby' => $column, 'sortorder' => $direction]]);
        $table->setup();
    }

    /**
     * The plain text of one column of the rows, in display order.
     *
     * @param array_table $table
     * @param string $column
     * @return string[]
     */
    private function column_text(array_table $table, string $column): array {
        return array_map(
            fn(array $cells): string => trim(html_entity_decode(strip_tags((string) $cells[$column]), ENT_QUOTES)),
            $table->get_sorted_rows()
        );
    }

    /**
     * Inserts a ticket type.
     *
     * @param int $confcheckinid
     * @param array $overrides
     * @return \stdClass
     */
    private function create_tickettype(int $confcheckinid, array $overrides = []): \stdClass {
        global $DB;
        $record = (object) array_merge([
            'confcheckin'   => $confcheckinid,
            'name'          => 'moot27c_ Type',
            'price'         => '0.00',
            'currency'      => 'JPY',
            'capacity'      => null,
            'maxperuser'    => null,
            'presenteronly' => 0,
            'sortorder'     => 0,
            'visible'       => 1,
            'soldcount'     => 0,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ], $overrides);
        $record->id = $DB->insert_record('confcheckin_tickettype', $record);
        return $DB->get_record('confcheckin_tickettype', ['id' => $record->id]);
    }

    /**
     * The check-in report sorts by last name, ticket type, checked in and check-in time,
     * both ways, from the real ticket query; the toggle column is not sortable.
     */
    public function test_report_table_sorts(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $confcheckin = $generator->create_module('confcheckin', ['course' => $course->id]);
        $speaker = $this->create_tickettype((int) $confcheckin->id, ['name' => 'moot27c_ Speaker']);
        $attendee = $this->create_tickettype((int) $confcheckin->id, ['name' => 'moot27c_ Attendee']);

        $ann = $generator->create_user(['firstname' => 'Ann', 'lastname' => 'Cole']);
        $bob = $generator->create_user(['firstname' => 'Bob', 'lastname' => 'Abe']);
        $cat = $generator->create_user(['firstname' => 'Cat', 'lastname' => 'Baba']);
        $annticket = ticket_service::issue_free_ticket((int) $confcheckin->id, (int) $speaker->id, (int) $ann->id);
        $bobticket = ticket_service::issue_free_ticket((int) $confcheckin->id, (int) $attendee->id, (int) $bob->id);
        checkin_service::set_checkin((int) $bobticket->id, true, (int) $ann->id);
        $this->waitForSecond();
        checkin_service::set_checkin((int) $annticket->id, true, (int) $ann->id);

        $tickets = checkin_service::get_tickets_by_user((int) $confcheckin->id);
        $build = function (string $column, int $direction) use ($course, $ann, $bob, $cat, $tickets): report_table {
            $table = new report_table(new \moodle_url('/mod/confcheckin/report.php'), (int) $course->id, true);
            $this->sort_by($table, $column, $direction);
            foreach ([$ann, $bob, $cat] as $user) {
                $held = $tickets[(int) $user->id] ?? [];
                $table->add_user($user, $held, 'toggle', $held ? $held[0]->checkedintime : null);
            }
            return $table;
        };

        $names = fn(report_table $table): array => $this->column_text($table, 'fullname');
        $this->assertSame(['Bob Abe', 'Cat Baba', 'Ann Cole'], $names($build('lastname', SORT_ASC)));
        $this->assertSame(['Ann Cole', 'Cat Baba', 'Bob Abe'], $names($build('lastname', SORT_DESC)));
        $this->assertSame(['Ann Cole', 'Bob Abe', 'Cat Baba'], $names($build('firstname', SORT_ASC)));
        // Ticket type by name: "moot27c_ Attendee", "moot27c_ Speaker", "No ticket".
        $this->assertSame(['Bob Abe', 'Ann Cole', 'Cat Baba'], $names($build('tickettype', SORT_ASC)));
        $this->assertSame(['Cat Baba', 'Ann Cole', 'Bob Abe'], $names($build('tickettype', SORT_DESC)));
        // Checked in as yes/no, and the stable sort keeps the added order within a group.
        $this->assertSame(['Cat Baba', 'Ann Cole', 'Bob Abe'], $names($build('checkedin', SORT_ASC)));
        $this->assertSame(['Ann Cole', 'Bob Abe', 'Cat Baba'], $names($build('checkedin', SORT_DESC)));
        // By the raw time; nobody checked in stays last both ways.
        $this->assertSame(['Bob Abe', 'Ann Cole', 'Cat Baba'], $names($build('checkintime', SORT_ASC)));
        $this->assertSame(['Ann Cole', 'Bob Abe', 'Cat Baba'], $names($build('checkintime', SORT_DESC)));

        $table = $build('toggle', SORT_ASC);
        $this->assertFalse($table->is_sortable('toggle'));
        $this->assertSame([], $table->get_sort_columns());
        $this->assertSame(['Ann Cole', 'Bob Abe', 'Cat Baba'], $names($table));
    }

    /**
     * A header click (tsort/tdir) is kept as the user's preference, the core way, and
     * applies on the next visit without the parameter.
     */
    public function test_report_table_keeps_the_sort_as_a_preference(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $url = new \moodle_url('/mod/confcheckin/report.php');

        $_GET['tsort'] = 'checkintime';
        $_GET['tdir'] = SORT_DESC;
        $table = new report_table($url, 1, false);
        $table->setup();
        unset($_GET['tsort'], $_GET['tdir']);
        $this->assertSame(['checkintime' => SORT_DESC], $table->get_sort_columns());

        $prefs = json_decode(get_user_preferences('flextable_mod_confcheckin-report', '', $user), true);
        $this->assertSame(['checkintime' => SORT_DESC], $prefs['sortby']);

        $next = new report_table($url, 1, false);
        $next->setup();
        $this->assertSame(['checkintime' => SORT_DESC], $next->get_sort_columns());
    }

    /**
     * Ticket types keep their manual sort order unsorted, sort by price, tickets
     * issued, visible and name, and a header sort never writes sortorder.
     */
    public function test_tickettypes_table_sorts_without_changing_sortorder(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $id = (int) $confcheckin->id;
        $this->create_tickettype($id, ['name' => 'moot27c_ Student', 'price' => '1000.00', 'capacity' => 50, 'sortorder' => 1,
            'soldcount' => 3]);
        $this->create_tickettype($id, ['name' => 'moot27c_ Full', 'price' => '9000.00', 'capacity' => null, 'sortorder' => 0,
            'soldcount' => 23]);
        $this->create_tickettype($id, ['name' => 'moot27c_ Day', 'price' => '500.00',
            'capacity' => 200, 'sortorder' => 2, 'soldcount' => 7,
            'visible' => 0]);

        $build = function (?string $column, int $direction = SORT_ASC) use ($DB, $id): tickettypes_table {
            $table = new tickettypes_table(new \moodle_url('/mod/confcheckin/tickettypes.php'));
            if ($column === null) {
                $table->setup();
            } else {
                $this->sort_by($table, $column, $direction);
            }
            foreach ($DB->get_records('confcheckin_tickettype', ['confcheckin' => $id], 'sortorder ASC, id ASC') as $type) {
                $table->add_tickettype($type, [
                    'name' => format_string($type->name), 'price' => '', 'capacity' => '', 'maxperuser' => '',
                    'presenteronly' => '', 'visible' => '', 'autogrant' => '', 'eligibility' => '',
                    'addtogroup' => '', 'marker' => '<img src="x">', 'actions' => '',
                ]);
            }
            return $table;
        };
        $names = fn(tickettypes_table $table): array => $this->column_text($table, 'name');
        $before = $DB->get_records_menu('confcheckin_tickettype', ['confcheckin' => $id], 'id', 'id, sortorder');

        $this->assertSame(['moot27c_ Full', 'moot27c_ Student', 'moot27c_ Day'], $names($build(null)));
        $this->assertSame(['moot27c_ Day', 'moot27c_ Student', 'moot27c_ Full'], $names($build('price')));
        $this->assertSame(['moot27c_ Full', 'moot27c_ Student', 'moot27c_ Day'], $names($build('price', SORT_DESC)));
        $this->assertSame(['moot27c_ Student', 'moot27c_ Day', 'moot27c_ Full'], $names($build('capacity')));
        $this->assertSame(['moot27c_ Day', 'moot27c_ Full', 'moot27c_ Student'], $names($build('name')));
        $this->assertSame(['moot27c_ Day', 'moot27c_ Full', 'moot27c_ Student'], $names($build('visible')));

        $table = $build('marker');
        $this->assertFalse($table->is_sortable('marker'));
        $this->assertFalse($table->is_sortable('actions'));
        $this->assertSame(['moot27c_ Full', 'moot27c_ Student', 'moot27c_ Day'], $names($table));
        $this->assertSame($before, $DB->get_records_menu('confcheckin_tickettype', ['confcheckin' => $id], 'id', 'id, sortorder'));
    }

    /**
     * Promo codes sort by code, times used and expiry ("never" last).
     */
    public function test_promocodes_table_sorts(): void {
        $this->resetAfterTest();
        $codes = [
            (object) ['id' => 1, 'code' => 'MOOT27C_B', 'sponsor' => 'Acme', 'timesused' => 5, 'maxuses' => null,
                'timeexpires' => null],
            (object) ['id' => 2, 'code' => 'MOOT27C_A', 'sponsor' => null, 'timesused' => 9, 'maxuses' => 10,
                'timeexpires' => 2000000000],
            (object) ['id' => 3, 'code' => 'MOOT27C_C', 'sponsor' => null, 'timesused' => 0, 'maxuses' => 1,
                'timeexpires' => 1900000000],
        ];
        $build = function (string $column, int $direction = SORT_ASC) use ($codes): promocodes_table {
            $table = new promocodes_table(new \moodle_url('/mod/confcheckin/promocodes.php'));
            $this->sort_by($table, $column, $direction);
            foreach ($codes as $code) {
                $table->add_promocode($code, 'moot27c_ Type', '');
            }
            return $table;
        };
        $order = fn(promocodes_table $table): array => $this->column_text($table, 'code');

        $this->assertSame(['MOOT27C_A', 'MOOT27C_B', 'MOOT27C_C'], $order($build('code')));
        $this->assertSame(['MOOT27C_C', 'MOOT27C_B', 'MOOT27C_A'], $order($build('code', SORT_DESC)));
        $this->assertSame(['MOOT27C_C', 'MOOT27C_B', 'MOOT27C_A'], $order($build('uses')));
        $this->assertSame(['MOOT27C_C', 'MOOT27C_A', 'MOOT27C_B'], $order($build('timeexpires')));
        $this->assertSame(['MOOT27C_B', 'MOOT27C_A', 'MOOT27C_C'], $order($build('timeexpires', SORT_DESC)));
        $this->assertSame(['0 / 1', '5 / ∞Unlimited', '9 / 10'], $this->column_text($build('uses'), 'uses'));
        $this->assertFalse($build('code')->is_sortable('actions'));
    }

    /**
     * Orphaned tickets sort by holder's last name, purchase time and checked in.
     */
    public function test_orphanedtickets_table_sorts(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $zed = $generator->create_user(['firstname' => 'Amy', 'lastname' => 'Zed']);
        $ito = $generator->create_user(['firstname' => 'Ken', 'lastname' => 'Ito']);
        $type = (object) ['name' => 'moot27c_ Grant'];
        $entries = [
            [['ticket' => (object) ['timecreated' => 200], 'tickettype' => $type, 'reason' => 'group'], $zed, false],
            [['ticket' => (object) ['timecreated' => 100], 'tickettype' => $type, 'reason' => 'group'], $ito, true],
        ];
        $build = function (string $column, int $direction = SORT_ASC) use ($entries): orphanedtickets_table {
            $table = new orphanedtickets_table(new \moodle_url('/mod/confcheckin/orphanedtickets.php'));
            $this->sort_by($table, $column, $direction);
            foreach ($entries as [$entry, $holder, $checkedin]) {
                $table->add_orphan($entry, $holder, $checkedin, 'revoke');
            }
            return $table;
        };
        $names = fn(orphanedtickets_table $table): array => $this->column_text($table, 'fullname');

        $this->assertSame(['Ken Ito', 'Amy Zed'], $names($build('lastname')));
        $this->assertSame(['Amy Zed', 'Ken Ito'], $names($build('firstname')));
        $this->assertSame(['Ken Ito', 'Amy Zed'], $names($build('timecreated')));
        $this->assertSame(['Amy Zed', 'Ken Ito'], $names($build('timecreated', SORT_DESC)));
        $this->assertSame(['Ken Ito', 'Amy Zed'], $names($build('checkedin', SORT_DESC)));
        $this->assertFalse($build('lastname')->is_sortable('actions'));
    }

    /**
     * "My tickets" sorts by ticket type and purchase time; the downloads are not sortable.
     */
    public function test_mytickets_table_sorts(): void {
        $this->resetAfterTest();
        $tickets = [
            [(object) ['id' => 1, 'origin' => 'free', 'timecreated' => 100], 'moot27c_ Workshop'],
            [(object) ['id' => 2, 'origin' => 'purchase', 'timecreated' => 300], 'moot27c_ Banquet'],
            [(object) ['id' => 3, 'origin' => 'promo', 'timecreated' => 200], 'moot27c_ Conference'],
        ];
        $build = function (string $column, int $direction = SORT_ASC) use ($tickets): mytickets_table {
            $table = new mytickets_table(new \moodle_url('/mod/confcheckin/purchase.php'));
            $this->sort_by($table, $column, $direction);
            foreach ($tickets as [$ticket, $name]) {
                $table->add_ticket($ticket, $name, false, 'download');
            }
            return $table;
        };
        $order = fn(mytickets_table $table): array => $this->column_text($table, 'tickettype');

        $this->assertSame(['moot27c_ Banquet', 'moot27c_ Conference', 'moot27c_ Workshop'], $order($build('tickettype')));
        $this->assertSame(['moot27c_ Workshop', 'moot27c_ Conference', 'moot27c_ Banquet'], $order($build('timecreated')));
        $this->assertSame(
            ['moot27c_ Banquet', 'moot27c_ Conference', 'moot27c_ Workshop'],
            $order($build('timecreated', SORT_DESC))
        );
        $this->assertFalse($build('tickettype')->is_sortable('downloads'));
    }

    /**
     * The activity index sorts by name in natural order, and keeps the course order unsorted.
     */
    public function test_index_table_sorts(): void {
        $this->resetAfterTest();
        $build = function (?string $column, int $direction = SORT_ASC): index_table {
            $table = new index_table(new \moodle_url('/mod/confcheckin/index.php'));
            if ($column === null) {
                $table->setup();
            } else {
                $this->sort_by($table, $column, $direction);
            }
            foreach (['moot27c_ Day 10', 'moot27c_ Day 2', 'moot27c_ day 1'] as $name) {
                $table->add_instance($name, new \moodle_url('/mod/confcheckin/view.php'));
            }
            return $table;
        };
        $order = fn(index_table $table): array => $this->column_text($table, 'name');

        $this->assertSame(['moot27c_ Day 10', 'moot27c_ Day 2', 'moot27c_ day 1'], $order($build(null)));
        $this->assertSame(['moot27c_ day 1', 'moot27c_ Day 2', 'moot27c_ Day 10'], $order($build('name')));
        $this->assertSame(['moot27c_ Day 10', 'moot27c_ Day 2', 'moot27c_ day 1'], $order($build('name', SORT_DESC)));
    }
}
