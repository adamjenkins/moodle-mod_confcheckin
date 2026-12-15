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

use mod_confcheckin\local\checkpoint_report;

/**
 * One tab of the checkpoint report (checkpointreport.php), sortable by every column: who came
 * in, who has not yet, who was turned away. The rows come from checkpoint_report.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkpointreport_table extends array_table {
    /** @var int The course id, for the profile links. */
    protected int $courseid;

    /**
     * Defines the columns of a tab.
     *
     * @param \moodle_url $baseurl The report page, with its checkpoint and tab
     * @param string $tab One of checkpoint_report::TABS
     * @param int $courseid The course id
     */
    public function __construct(\moodle_url $baseurl, string $tab, int $courseid) {
        parent::__construct(self::TABLES['checkpoint' . $tab], $baseurl, checkpoint_report::columns($tab));
        $this->courseid = $courseid;
    }

    /**
     * Adds one report row.
     *
     * @param array $row A checkpoint_report row
     * @return void
     */
    public function add_report_row(array $row): void {
        $cells = array_map('s', $row['cells']);
        if ($row['user']) {
            $profileurl = new \moodle_url('/user/view.php', ['id' => $row['userid'], 'course' => $this->courseid]);
            $cells['fullname'] = \html_writer::link($profileurl, s(fullname($row['user'])));
        }
        $this->add_sortable_row($cells, ($row['user'] ? self::name_sort_values($row['user']) : []) + $row['sort']);
    }
}
