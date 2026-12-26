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
 * The orphaned ticket table (orphanedtickets.php): sortable by holder (first or last
 * name), ticket type, purchase time, checked in and reason; the revoke link is not.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class orphanedtickets_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The orphaned ticket page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['orphanedtickets'], $baseurl, [
            'fullname'    => get_string('ticketholder', 'confcheckin'),
            'tickettype'  => get_string('tickettypename', 'confcheckin'),
            'timecreated' => get_string('purchased', 'confcheckin'),
            'checkedin'   => get_string('checkedin', 'confcheckin'),
            'reason'      => get_string('orphanedreason', 'confcheckin'),
            'actions'     => '',
        ], ['actions']);
    }

    /**
     * Adds one orphaned ticket's row.
     *
     * @param array $entry One entry of ticket_service::find_orphaned_tickets()
     * @param \stdClass|null $holder The ticket holder, null if the user is gone
     * @param bool $checkedin Whether the ticket has been checked in
     * @param string $actionshtml The revoke link
     * @return void
     */
    public function add_orphan(array $entry, ?\stdClass $holder, bool $checkedin, string $actionshtml): void {
        $ticket = $entry['ticket'];
        $this->add_sortable_row(
            [
                'fullname'    => $holder ? s(fullname($holder)) : '?',
                'tickettype'  => format_string($entry['tickettype']->name),
                'timecreated' => userdate($ticket->timecreated),
                'checkedin'   => $checkedin ? get_string('checkedin', 'confcheckin') : '-',
                'reason'      => get_string('orphanedreason:' . $entry['reason'], 'confcheckin'),
                'actions'     => $actionshtml,
            ],
            ($holder ? self::name_sort_values($holder) : []) + [
                'timecreated' => (int) $ticket->timecreated,
                'checkedin'   => (int) $checkedin,
            ]
        );
    }
}
