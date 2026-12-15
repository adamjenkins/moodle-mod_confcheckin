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
 * Every guest ticket the sponsors gave, for organisers only (sponsors.php needs
 * mod/confcheckin:managetickettypes; sponsors never see it). Sortable by every data column.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sponsorgrants_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The sponsors page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['sponsorgrants'], $baseurl, [
            'fullname'  => get_string('fullname'),
            'sponsor'   => get_string('sponsorname', 'confcheckin'),
            'grantedby' => get_string('sponsorgrantedby', 'confcheckin'),
            'time'      => get_string('report:time', 'confcheckin'),
            'actions'   => '',
        ], ['actions']);
    }

    /**
     * Adds one guest ticket's row.
     *
     * @param \stdClass $user The guest, with the name fields
     * @param int $time When it was given
     * @param array $cells Column name => cell HTML
     * @return void
     */
    public function add_grant(\stdClass $user, int $time, array $cells): void {
        $this->add_sortable_row($cells, self::name_sort_values($user) + ['time' => $time]);
    }
}
