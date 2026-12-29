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
 * The "My tickets" table on purchase.php: sortable by ticket type, origin, purchase time
 * and checked in; the download links are not. Default order: oldest ticket first.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mytickets_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The purchase page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['mytickets'], $baseurl, [
            'tickettype'  => get_string('tickettypename', 'confcheckin'),
            'origin'      => get_string('origin', 'confcheckin'),
            'timecreated' => get_string('purchased', 'confcheckin'),
            'checkedin'   => get_string('checkedin', 'confcheckin'),
            'downloads'   => '',
        ], ['downloads']);
    }

    /**
     * Adds one ticket's row.
     *
     * @param \stdClass $ticket The ticket record
     * @param string $tickettypename The formatted ticket type name
     * @param bool $checkedin Whether the ticket has been checked in
     * @param string $downloadshtml The download links
     * @return void
     */
    public function add_ticket(\stdClass $ticket, string $tickettypename, bool $checkedin, string $downloadshtml): void {
        $this->add_sortable_row(
            [
                // The id is what "Show my ticket" jumps to: amd/src/show_ticket.js.
                'tickettype'  => \html_writer::span(
                    $tickettypename,
                    'mod_confcheckin-ticketanchor',
                    ['id' => 'confcheckin-ticket-' . $ticket->id]
                ),
                'origin'      => s(get_string('origin:' . $ticket->origin, 'confcheckin')),
                'timecreated' => userdate($ticket->timecreated),
                'checkedin'   => $checkedin ? get_string('checkedin', 'confcheckin') : '-',
                'downloads'   => $downloadshtml,
            ],
            [
                'timecreated' => (int) $ticket->timecreated,
                'checkedin'   => (int) $checkedin,
            ]
        );
    }
}
