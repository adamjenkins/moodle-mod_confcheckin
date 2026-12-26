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

namespace mod_confcheckin\local;

/**
 * What a bought ticket cost: the amount its receipt prints.
 *
 * It is stored on the ticket when the ticket is bought, from Moodle's own payment record, so a later
 * change of the ticket type's price does not change old receipts (owner, 2026-12-26). Someone with
 * mod/confcheckin:overridereceipt can correct it; the log keeps the old and the new amount. A ticket
 * with no stored amount (bought before 0.3.0 and not matched to a payment) prints the type's price of
 * today, as every ticket did before.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receipt_service {
    /** @var float The largest amount accepted: the column holds 20 characters. */
    public const MAX_AMOUNT = 9999999999999.99;

    /**
     * The fields that store what was paid for a ticket type bought through core_payment.
     *
     * @param \stdClass $tickettype The ticket type bought
     * @param int $paymentid The payment core_payment recorded, or 0
     * @param int $userid The buyer
     * @return array paidamount, paidcurrency and paymentid: the payment's, or the type's price if the
     *     payment is not this buyer's payment for this ticket type
     */
    public static function paid_fields(\stdClass $tickettype, int $paymentid, int $userid): array {
        global $DB;

        $payment = $paymentid ? $DB->get_record('payments', [
            'id'          => $paymentid,
            'component'   => 'mod_confcheckin',
            'paymentarea' => 'tickettype',
            'itemid'      => $tickettype->id,
            'userid'      => $userid,
        ], 'id, amount, currency') : false;

        return [
            'paidamount'   => self::format_amount((float) ($payment ? $payment->amount : $tickettype->price)),
            'paidcurrency' => $payment ? $payment->currency : $tickettype->currency,
            'paymentid'    => $payment ? (int) $payment->id : null,
        ];
    }

    /**
     * An amount as the ticket stores it.
     *
     * @param float $amount
     * @return string
     */
    public static function format_amount(float $amount): string {
        // Three decimals only when a payment has them (KWD, BHD).
        return preg_replace('/^(-?\d+\.\d\d)0$/', '$1', number_format($amount, 3, '.', ''));
    }

    /**
     * Where the amount on a ticket's receipt comes from.
     *
     * @param \stdClass $ticket The confcheckin_ticket record
     * @return string manual (corrected by hand), recorded (stored at purchase) or price (the type's price of today)
     */
    public static function source(\stdClass $ticket): string {
        if (!isset($ticket->paidamount)) {
            return 'price';
        }
        return empty($ticket->paidmanual) ? 'recorded' : 'manual';
    }

    /**
     * The amount a ticket prints, with its currency.
     *
     * @param \stdClass $ticket The confcheckin_ticket record
     * @param \stdClass $tickettype Its ticket type, for a ticket with no stored amount
     * @return string Plain text
     */
    public static function cost_string(\stdClass $ticket, \stdClass $tickettype): string {
        $stored = self::source($ticket) !== 'price';
        return \core_payment\helper::get_cost_as_string(
            (float) ($stored ? $ticket->paidamount : $tickettype->price),
            (string) ($stored ? $ticket->paidcurrency : $tickettype->currency)
        );
    }

    /**
     * The bought ticket whose amount someone may correct: of this activity, and held by someone in
     * their groups. The caller has checked mod/confcheckin:overridereceipt in the activity.
     *
     * @param \stdClass $confcheckin The activity
     * @param \cm_info|\stdClass $cm Its course module
     * @param int $ticketid The ticket id from the request
     * @param int $viewerid Who corrects it
     * @return \stdClass The confcheckin_ticket record
     * @throws \moodle_exception error:invalidticket for any other ticket
     */
    public static function get_ticket(\stdClass $confcheckin, $cm, int $ticketid, int $viewerid): \stdClass {
        $tickets = ticket_service::get_download_tickets($confcheckin, 'receipt', $cm, $viewerid);
        if (!isset($tickets[$ticketid])) {
            throw new \moodle_exception('error:invalidticket', 'confcheckin');
        }
        return $tickets[$ticketid];
    }

    /**
     * Whether an amount can be stored in a currency, or the error that says why not.
     *
     * @param string $amount As typed
     * @param string $currency Currency code
     * @return array Errors keyed by amount and currency, empty when it can
     */
    public static function amount_errors(string $amount, string $currency): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

        $errors = [];
        $parsed = confcheckin_parse_price($amount);
        if ($parsed === false || $parsed > self::MAX_AMOUNT) {
            $errors['amount'] = get_string('error:invalidprice', 'confcheckin');
        }
        if (!confcheckin_is_valid_currency($currency)) {
            $errors['currency'] = get_string('error:invalidcurrency', 'confcheckin');
        } else if (!$errors && confcheckin_is_zero_decimal_currency($currency) && floor($parsed) != $parsed) {
            $errors['amount'] = get_string('error:fractionalzerodecimal', 'confcheckin');
        }
        return $errors;
    }

    /**
     * Corrects the amount on a bought ticket's receipt, and logs the change. The caller has checked
     * mod/confcheckin:overridereceipt and that the viewer can reach the ticket.
     *
     * @param \stdClass $ticket The confcheckin_ticket record, of this activity
     * @param \context_module $context The activity's context
     * @param string $amount As typed
     * @param string $currency Currency code
     * @return void
     * @throws \moodle_exception for a ticket that was not bought, or an amount that cannot be stored
     */
    public static function override(\stdClass $ticket, \context_module $context, string $amount, string $currency): void {
        global $DB;

        if ($ticket->origin !== 'purchase') {
            throw new \moodle_exception('error:noreceiptforfree', 'confcheckin');
        }
        $errors = self::amount_errors($amount, $currency);
        if ($errors) {
            throw new \moodle_exception('error:receiptamount', 'confcheckin', '', implode(' ', $errors));
        }

        $new = self::format_amount((float) confcheckin_parse_price($amount));
        $DB->update_record('confcheckin_ticket', (object) [
            'id'           => $ticket->id,
            'paidamount'   => $new,
            'paidcurrency' => $currency,
            'paidmanual'   => 1,
            'timemodified' => time(),
        ]);

        \mod_confcheckin\event\receipt_amount_changed::create([
            'objectid'      => $ticket->id,
            'context'       => $context,
            'relateduserid' => $ticket->userid,
            'other'         => [
                'oldamount'   => $ticket->paidamount ?? '',
                'oldcurrency' => $ticket->paidcurrency ?? '',
                'amount'      => $new,
                'currency'    => $currency,
            ],
        ])->trigger();
    }

    /**
     * How many bought tickets of a type have no stored amount: their receipts change with its price.
     *
     * @param int $tickettypeid The ticket type id
     * @return int
     */
    public static function count_unrecorded(int $tickettypeid): int {
        global $DB;

        return $DB->count_records_select(
            'confcheckin_ticket',
            'tickettypeid = :tickettypeid AND origin = :origin AND paidamount IS NULL',
            ['tickettypeid' => $tickettypeid, 'origin' => 'purchase']
        );
    }
}
