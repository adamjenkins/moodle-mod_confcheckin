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
 * The check-in report's table (report.php): every enrolled user, their ticket types,
 * whether and when they checked in, and the check-in toggle.
 *
 * Sortable by name (first or last), ticket type, checked in and check-in time; the
 * toggle column is not. Replaces the client-side sorting of 2026-07-08
 * (amd/src/report_table.js), so the sort is kept between visits and after a toggle.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends array_table {
    /** @var int The course id, for the profile links. */
    protected int $courseid;

    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The report page
     * @param int $courseid The course id
     * @param bool $withtoggle Whether the check-in toggle column is shown
     */
    public function __construct(\moodle_url $baseurl, int $courseid, bool $withtoggle) {
        $columns = [
            'fullname'    => get_string('fullname'),
            'tickettype'  => get_string('tickettypename', 'confcheckin'),
            'checkedin'   => get_string('checkedin', 'confcheckin'),
            'checkintime' => get_string('checkintime', 'confcheckin'),
        ];
        if ($withtoggle) {
            $columns['toggle'] = '';
        }
        parent::__construct('mod_confcheckin-report', $baseurl, $columns, ['toggle'], 'mod_confcheckin-report-table');
        $this->courseid = $courseid;
    }

    /**
     * Adds one enrolled user's row.
     *
     * @param \stdClass $user The user, with the name fields
     * @param \stdClass[] $tickets The user's tickets in this activity (from
     *     checkin_service::get_tickets_by_user()), possibly none
     * @param string $togglehtml The check-in toggle, or ''
     * @return void
     */
    public function add_user(\stdClass $user, array $tickets, string $togglehtml = ''): void {
        $profileurl = new \moodle_url('/user/view.php', ['id' => $user->id, 'course' => $this->courseid]);
        // Escaped for defence in depth: names are PARAM_NOTAGS on input, but nothing
        // here should rely on that (security audit 2026-10-28, F7).
        $namehtml = \html_writer::link($profileurl, s(fullname($user)));

        $ischeckedin = false;
        $latestcheckintime = null;
        $checkintimetext = '-';
        if ($tickets) {
            $tickettypetext = implode(', ', array_unique(array_map(
                fn($ticket) => format_string($ticket->tickettypename),
                $tickets
            )));
            $checkedintickets = array_filter($tickets, fn($ticket) => $ticket->checkedintime !== null);
            if ($checkedintickets) {
                $ischeckedin = true;
                $latestcheckintime = max(array_map(fn($ticket) => (int) $ticket->checkedintime, $checkedintickets));
                $checkintimetext = implode(', ', array_map(
                    fn($ticket) => userdate((int) $ticket->checkedintime),
                    $checkedintickets
                ));
            }
        } else {
            $tickettypetext = get_string('noticketheld', 'confcheckin');
        }

        $this->add_sortable_row(
            [
                'fullname'    => $namehtml,
                'tickettype'  => $tickettypetext,
                'checkedin'   => $ischeckedin ? get_string('yes') : get_string('no'),
                'checkintime' => $checkintimetext,
                'toggle'      => $togglehtml,
            ],
            self::name_sort_values($user) + [
                // Yes/No as 1/0 (translated text would not group the same in every
                // language), and the raw time, not the formatted date.
                'checkedin'   => (int) $ischeckedin,
                'checkintime' => $latestcheckintime,
            ]
        );
    }
}
