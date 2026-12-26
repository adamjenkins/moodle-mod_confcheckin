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

use mod_confcheckin\local\receipt_service;

/**
 * The receipt amounts table (receiptamounts.php): every ticket whose type gives receipts, sortable by holder (first or
 * last name), ticket type, purchase time, amount and where the amount comes from; the edit link is not.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receiptamounts_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The receipt amounts page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['receiptamounts'], $baseurl, [
            'fullname'    => get_string('ticketholder', 'confcheckin'),
            'tickettype'  => get_string('tickettypename', 'confcheckin'),
            'timecreated' => get_string('purchased', 'confcheckin'),
            'amount'      => get_string('receiptamount', 'confcheckin'),
            'source'      => get_string('receiptamountsource', 'confcheckin'),
            'actions'     => '',
        ], ['actions']);
    }

    /**
     * Adds one ticket's row.
     *
     * @param \stdClass $ticket The confcheckin_ticket record
     * @param \stdClass|null $tickettype Its ticket type, null if the type was deleted
     * @param \stdClass|null $holder The ticket holder, null if the user is gone
     * @param string $actionshtml The edit link
     * @return void
     */
    public function add_ticket(\stdClass $ticket, ?\stdClass $tickettype, ?\stdClass $holder, string $actionshtml): void {
        $source = receipt_service::source($ticket);
        $known = $tickettype || $source !== 'price';
        $this->add_sortable_row(
            [
                'fullname'    => $holder ? s(fullname($holder)) : '?',
                'tickettype'  => $tickettype ? format_string($tickettype->name) : '?',
                'timecreated' => userdate($ticket->timecreated),
                'amount'      => $known ? s(receipt_service::cost_string($ticket, $tickettype ?? new \stdClass())) : '-',
                'source'      => get_string('receiptamountsource:' . $source, 'confcheckin'),
                'actions'     => $actionshtml,
            ],
            ($holder ? self::name_sort_values($holder) : []) + [
                'timecreated' => (int) $ticket->timecreated,
                'amount'      => $known ? (float) ($source === 'price' ? $tickettype->price : $ticket->paidamount) : null,
            ]
        );
    }
}
