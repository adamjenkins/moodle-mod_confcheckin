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
 * Adds or changes a ticket category (categories.php). Custom data: editing, bool.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('categoryname', 'confcheckin'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('text', 'maxperuser', get_string('categorymaxperuser', 'confcheckin'), ['size' => 6]);
        // Not PARAM_INT: empty means no limit, which PARAM_INT would turn into 0; validation() checks it.
        $mform->setType('maxperuser', PARAM_RAW_TRIMMED);
        $mform->setDefault('maxperuser', 1);
        $mform->addHelpButton('maxperuser', 'categorymaxperuser', 'confcheckin');

        $editing = !empty($this->_customdata['editing']);
        $this->add_action_buttons($editing, $editing ? get_string('savechanges') : get_string('addcategory', 'confcheckin'));
    }

    /**
     * A name, and a limit that is empty or a whole number of at least 1.
     *
     * @param array $data Submitted form data
     * @param array $files Uploaded files
     * @return array Errors keyed by field name
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = get_string('required');
        } else if (\core_text::strlen($name) > 255) {
            $errors['name'] = get_string('maximumchars', '', 255);
        }
        $limit = trim((string) ($data['maxperuser'] ?? ''));
        if ($limit !== '' && (!ctype_digit($limit) || (int) $limit < 1)) {
            $errors['maxperuser'] = get_string('error:invalidmaxperuser', 'confcheckin');
        }
        return $errors;
    }
}
