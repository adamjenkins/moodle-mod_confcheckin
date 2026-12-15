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
 * Add/edit checkpoint form used on checkpoints.php.
 *
 * Custom data:
 * - tickettypeoptions: array<int, string>, this activity's own ticket types (id => name); the
 *   checkboxes are built only from them and checkpoint_service::save() drops any other id.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkpoint_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;
        $options = $this->_customdata['tickettypeoptions'] ?? [];

        // Named 'checkpointid', not 'id': the page's querystring 'id' is the course module.
        $mform->addElement('hidden', 'checkpointid', 0);
        $mform->setType('checkpointid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('checkpointname', 'confcheckin'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('select', 'mode', get_string('checkpointmode', 'confcheckin'), [
            'once'  => get_string('checkpointmode:once', 'confcheckin'),
            'daily' => get_string('checkpointmode:daily', 'confcheckin'),
        ]);
        $mform->addHelpButton('mode', 'checkpointmode', 'confcheckin');

        $mform->addElement('advcheckbox', 'alltypes', get_string('checkpointalltypes', 'confcheckin'));
        $mform->setDefault('alltypes', 1);
        $mform->addHelpButton('alltypes', 'checkpointalltypes', 'confcheckin');

        $group = [];
        foreach ($options as $tickettypeid => $name) {
            $group[] = $mform->createElement('advcheckbox', $tickettypeid, '', $name);
        }
        if ($group) {
            $mform->addGroup($group, 'tickettypes', get_string('checkpointtypes', 'confcheckin'), '<br>');
            $mform->hideIf('tickettypes', 'alltypes', 'checked');
        }

        $mform->addElement('advcheckbox', 'countsforattendance', get_string('countsforattendance', 'confcheckin'));
        $mform->addHelpButton('countsforattendance', 'countsforattendance', 'confcheckin');

        $this->add_action_buttons(true, get_string(
            empty($this->_customdata['editing']) ? 'addcheckpoint' : 'savechanges',
            empty($this->_customdata['editing']) ? 'confcheckin' : 'moodle'
        ));
    }

    /**
     * A checkpoint that admits only chosen types needs at least one.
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
        if (empty($data['alltypes']) && !array_filter((array) ($data['tickettypes'] ?? []))) {
            $errors['tickettypes'] = get_string('error:checkpointnotypes', 'confcheckin');
        }
        return $errors;
    }
}
