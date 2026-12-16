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
 * Add/edit sponsor form used on sponsors.php.
 *
 * Custom data:
 * - tickettypeoptions: array<int, string>, this activity's own ticket types;
 * - staffoptions: array<int, string>, the course's enrolled users (id => name);
 * - editing: bool.
 * validation() accepts only ids from these lists, and sponsors.php binds them again.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sponsor_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'sponsorid', 0);
        $mform->setType('sponsorid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('sponsorname', 'confcheckin'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement(
            'select',
            'tickettypeid',
            get_string('sponsortickettype', 'confcheckin'),
            $this->_customdata['tickettypeoptions'] ?? []
        );
        $mform->addHelpButton('tickettypeid', 'sponsortickettype', 'confcheckin');

        $mform->addElement('text', 'allowance', get_string('sponsorallowance', 'confcheckin'), ['size' => 6]);
        // PARAM_RAW_TRIMMED, not PARAM_INT: an empty box means "no limit", which PARAM_INT would
        // turn into 0 (none at all). validation() accepts only empty or digits, and sponsors.php
        // stores null or (int).
        $mform->setType('allowance', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('allowance', 'sponsorallowance', 'confcheckin');

        $mform->addElement(
            'autocomplete',
            'staff',
            get_string('sponsorstaff', 'confcheckin'),
            $this->_customdata['staffoptions'] ?? [],
            ['multiple' => true]
        );
        $mform->addHelpButton('staff', 'sponsorstaff', 'confcheckin');

        $this->add_action_buttons(true, get_string(
            empty($this->_customdata['editing']) ? 'addsponsor' : 'savechanges',
            empty($this->_customdata['editing']) ? 'confcheckin' : 'moodle'
        ));
    }

    /**
     * The ticket type and staff must come from the lists; the allowance is empty or a whole number.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        }
        if (!array_key_exists((int) ($data['tickettypeid'] ?? 0), $this->_customdata['tickettypeoptions'] ?? [])) {
            $errors['tickettypeid'] = get_string('error:invalidtickettype', 'confcheckin');
        }
        $allowance = trim((string) ($data['allowance'] ?? ''));
        if ($allowance !== '' && !preg_match('/^\d+$/', $allowance)) {
            $errors['allowance'] = get_string('error:sponsorallowance', 'confcheckin');
        }
        foreach ((array) ($data['staff'] ?? []) as $userid) {
            if (!array_key_exists((int) $userid, $this->_customdata['staffoptions'] ?? [])) {
                $errors['staff'] = get_string('error:sponsorstaff', 'confcheckin');
            }
        }
        return $errors;
    }
}
