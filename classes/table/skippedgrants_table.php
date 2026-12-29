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

namespace mod_confcheckin\table;

/**
 * The people who were not given an auto-granted ticket because they have as many tickets as its
 * category allows (tickettypes.php).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class skippedgrants_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The ticket type page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['skippedgrants'], $baseurl, [
            'fullname'   => get_string('fullname'),
            'tickettype' => get_string('skippedgrants:notgiven', 'confcheckin'),
            'held'       => get_string('skippedgrants:held', 'confcheckin'),
        ]);
    }

    /**
     * Adds one person's row.
     *
     * @param \stdClass $user The person, with the name fields
     * @param \stdClass $grant An item of ticket_category::skipped_grants()
     * @param int $courseid The course, for the profile link
     * @return void
     */
    public function add_grant(\stdClass $user, \stdClass $grant, int $courseid): void {
        $profileurl = new \moodle_url('/user/view.php', ['id' => $user->id, 'course' => $courseid]);
        $this->add_sortable_row([
            'fullname'   => \html_writer::link($profileurl, s(fullname($user))),
            'tickettype' => format_string($grant->typename),
            'held'       => format_string($grant->heldname),
        ], self::name_sort_values($user));
    }
}
