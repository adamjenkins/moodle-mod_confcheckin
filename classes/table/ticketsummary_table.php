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

use mod_confcheckin\local\ticket_service;

/**
 * How many tickets of each type were issued and how people got them (report.php). Each count
 * links to the people behind it.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticketsummary_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The report page
     */
    public function __construct(\moodle_url $baseurl) {
        $columns = [
            'name'   => get_string('tickettypename', 'confcheckin'),
            'issued' => get_string('ticketsissued', 'confcheckin'),
        ];
        foreach (ticket_service::ORIGINS as $origin) {
            $columns[$origin] = get_string('origin:' . $origin, 'confcheckin');
        }
        $columns['camein'] = get_string('report:tab:admitted', 'confcheckin');
        parent::__construct(self::TABLES['ticketsummary'], $baseurl, $columns);
    }

    /**
     * Adds one ticket type's row.
     *
     * @param \stdClass $row A row of ticket_report::summary()
     * @param \moodle_url $pageurl The report page, without filters
     * @return void
     */
    public function add_summary_row(\stdClass $row, \moodle_url $pageurl): void {
        $link = static fn (int $count, array $filter): string => $count
            ? \html_writer::link(new \moodle_url($pageurl, ['tickettype' => $row->id] + $filter), (string) $count)
            : '0';
        $cells = ['name' => format_string($row->name), 'issued' => $link($row->issued, [])];
        $sort = ['issued' => $row->issued, 'camein' => $row->camein];
        foreach (ticket_service::ORIGINS as $origin) {
            $cells[$origin] = $link($row->origins[$origin], ['origin' => $origin]);
            $sort[$origin] = $row->origins[$origin];
        }
        $cells['camein'] = (string) $row->camein;
        $this->add_sortable_row($cells, $sort);
    }
}
