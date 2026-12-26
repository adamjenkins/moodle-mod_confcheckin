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

namespace mod_confcheckin\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Corrects the amount on one bought ticket's receipt (receiptamounts.php).
 *
 * Custom data:
 * - holder: string, the ticket holder's name, escaped;
 * - tickettype: string, the ticket type's name, formatted;
 * - payment: string, the amount in Moodle's payment record, or ''.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receipt_amount_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('static', 'holder', get_string('ticketholder', 'confcheckin'), $this->_customdata['holder']);
        $mform->addElement('static', 'tickettype', get_string('tickettypename', 'confcheckin'), $this->_customdata['tickettype']);
        if ($this->_customdata['payment'] !== '') {
            $mform->addElement(
                'static',
                'payment',
                get_string('receiptamountpayment', 'confcheckin'),
                s($this->_customdata['payment'])
            );
        }

        $mform->addElement('text', 'amount', get_string('receiptamount', 'confcheckin'), ['size' => 10]);
        // Not PARAM_FLOAT: validation() parses it, as the ticket type's price.
        $mform->setType('amount', PARAM_NOTAGS);
        $mform->addRule('amount', null, 'required', null, 'client');
        $mform->addHelpButton('amount', 'receiptamount', 'confcheckin');

        $mform->addElement('select', 'currency', get_string('currency', 'confcheckin'), confcheckin_get_currency_options());
        $mform->setType('currency', PARAM_ALPHA);

        $this->add_action_buttons();
    }

    /**
     * Checks the amount and the currency.
     *
     * @param array $data Submitted data
     * @param array $files Submitted files
     * @return array Errors keyed by element name
     */
    public function validation($data, $files) {
        return parent::validation($data, $files) + \mod_confcheckin\local\receipt_service::amount_errors(
            (string) ($data['amount'] ?? ''),
            (string) ($data['currency'] ?? '')
        );
    }
}
