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

/**
 * Helpers for the upgrade steps of mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Stores the amount paid on tickets bought before the plugin stored it, from Moodle's payment records.
 *
 * A gateway saves the payment and the ticket is made straight after it, so a ticket's payment is the
 * same buyer's, for the same ticket type, made in the ten minutes before it. Only a pair where neither
 * side has another candidate is used; any other ticket keeps no amount, and its receipt goes on
 * printing the ticket type's current price.
 *
 * @return int The number of tickets filled in
 */
function mod_confcheckin_upgrade_store_paid_amounts(): int {
    global $DB;

    $sql = "SELECT " . $DB->sql_concat('t.id', "'-'", 'p.id') . " AS pairid, t.id AS ticketid, p.id AS paymentid,
                   p.amount, p.currency
              FROM {confcheckin_ticket} t
              JOIN {payments} p ON p.component = :component AND p.paymentarea = :paymentarea
                   AND p.itemid = t.tickettypeid AND p.userid = t.userid
                   AND p.timecreated <= t.timecreated AND p.timecreated >= t.timecreated - 600
             WHERE t.origin = :origin AND t.paidamount IS NULL";
    $pairs = $DB->get_records_sql($sql, [
        'component'   => 'mod_confcheckin',
        'paymentarea' => 'tickettype',
        'origin'      => 'purchase',
    ]);
    $tickets = array_count_values(array_column($pairs, 'ticketid'));
    $payments = array_count_values(array_column($pairs, 'paymentid'));

    $filled = 0;
    foreach ($pairs as $pair) {
        if ($tickets[$pair->ticketid] === 1 && $payments[$pair->paymentid] === 1) {
            $DB->update_record('confcheckin_ticket', (object) [
                'id'           => $pair->ticketid,
                'paidamount'   => preg_replace('/^(-?\d+\.\d\d)0$/', '$1', number_format((float) $pair->amount, 3, '.', '')),
                'paidcurrency' => $pair->currency,
                'paymentid'    => $pair->paymentid,
            ]);
            $filled++;
        }
    }
    return $filled;
}
