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
 * Changes the ticket type or the expiry date of several promo codes at once (owner, 2026-12-26).
 * Custom data: tickettypeoptions, this activity's own ticket types (id => name).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class promocode_bulk_form extends \moodleform {
    /**
     * Defines the form fields. Neither setting changes unless the organiser says so.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'codes', '');
        $mform->setType('codes', PARAM_SEQUENCE);

        $mform->addElement(
            'select',
            'tickettypeid',
            get_string('grantsticketype', 'confcheckin'),
            [0 => get_string('donotchange', 'confcheckin')] + $this->_customdata['tickettypeoptions']
        );

        $mform->addElement('advcheckbox', 'setexpiry', get_string('changeexpiry', 'confcheckin'));
        $mform->addElement('date_selector', 'timeexpires', get_string('timeexpires', 'confcheckin'), ['optional' => true]);
        $mform->addHelpButton('timeexpires', 'timeexpires', 'confcheckin');
        $mform->hideIf('timeexpires', 'setexpiry');

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Server-side validation.
     *
     * @param array $data Submitted form data
     * @param array $files Uploaded files
     * @return array Errors keyed by field name
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $type = (int) ($data['tickettypeid'] ?? 0);
        if ($type && !isset($this->_customdata['tickettypeoptions'][$type])) {
            $errors['tickettypeid'] = get_string('error:invalidtickettype', 'confcheckin');
        } else if (!$type && empty($data['setexpiry'])) {
            $errors['setexpiry'] = get_string('error:nothingtochange', 'confcheckin');
        }
        return $errors;
    }
}
