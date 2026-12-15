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
 * The sponsors of an activity on sponsors.php, sortable by every data column.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sponsors_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The sponsors page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['sponsors'], $baseurl, [
            'name'       => get_string('sponsorname', 'confcheckin'),
            'tickettype' => get_string('sponsortickettype', 'confcheckin'),
            'given'      => get_string('sponsorgiven', 'confcheckin'),
            'allowance'  => get_string('sponsorallowance', 'confcheckin'),
            'staff'      => get_string('sponsorstaff', 'confcheckin'),
            'actions'    => '',
        ], ['actions']);
    }

    /**
     * Adds one sponsor's row.
     *
     * @param \stdClass $sponsor The sponsor
     * @param int $given Guest tickets given
     * @param array $cells Column name => cell HTML
     * @return void
     */
    public function add_sponsor(\stdClass $sponsor, int $given, array $cells): void {
        $this->add_sortable_row($cells, [
            'given'     => $given,
            'allowance' => $sponsor->allowance === null ? PHP_INT_MAX : (int) $sponsor->allowance,
        ]);
    }
}
