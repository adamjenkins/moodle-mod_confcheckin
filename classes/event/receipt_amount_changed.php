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

namespace mod_confcheckin\event;

/**
 * Someone corrected the amount on a bought ticket's receipt.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receipt_amount_changed extends \core\event\base {
    /**
     * Sets the event's fixed properties.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'confcheckin_ticket';
    }

    /**
     * The event's name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:receiptamountchanged', 'confcheckin');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        $old = $this->other['oldamount'] === ''
            ? 'no recorded amount'
            : "{$this->other['oldamount']} {$this->other['oldcurrency']}";
        return "The user with id '{$this->userid}' changed the amount on the receipt of the ticket with id '{$this->objectid}', "
            . "held by the user with id '{$this->relateduserid}', from {$old} to "
            . "{$this->other['amount']} {$this->other['currency']}.";
    }

    /**
     * The page the change was made on.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/confcheckin/receiptamounts.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Checks the event's data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        foreach (['oldamount', 'oldcurrency', 'amount', 'currency'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * How the ticket id maps when logs are restored.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'confcheckin_ticket', 'restore' => 'confcheckin_ticket'];
    }

    /**
     * Nothing in other holds an id.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
