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

/**
 * The checkpoints of an activity on checkpoints.php, sortable by every data column. With no
 * sort chosen the rows keep the checkpoints' own order.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkpoints_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The checkpoints page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['checkpoints'], $baseurl, [
            'name'       => get_string('checkpointname', 'confcheckin'),
            'admits'     => get_string('checkpointtypes', 'confcheckin'),
            'mode'       => get_string('checkpointmode', 'confcheckin'),
            'attendance' => get_string('countsforattendance', 'confcheckin'),
            'admitted'   => get_string('admittedcount', 'confcheckin'),
            'actions'    => '',
        ], ['actions']);
    }

    /**
     * Adds one checkpoint's row. Add them in their order: that is the default order.
     *
     * @param \stdClass $checkpoint The checkpoint
     * @param int $admitted How many people were admitted there
     * @param array $cells Column name => cell HTML, for every column
     * @return void
     */
    public function add_checkpoint(\stdClass $checkpoint, int $admitted, array $cells): void {
        $this->add_sortable_row($cells, [
            'attendance' => (int) $checkpoint->countsforattendance,
            'admitted'   => $admitted,
        ]);
    }
}
