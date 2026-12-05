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
 * The course's list of Conference Check-in activities (index.php), sortable by name.
 * Default order: the course order.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The index page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct('mod_confcheckin-index', $baseurl, ['name' => get_string('name')], [], 'mod_index');
    }

    /**
     * Adds one activity's row.
     *
     * @param string $name The formatted activity name
     * @param \moodle_url $url The activity's page
     * @return void
     */
    public function add_instance(string $name, \moodle_url $url): void {
        $this->add_sortable_row(['name' => \html_writer::link($url, $name)]);
    }
}
