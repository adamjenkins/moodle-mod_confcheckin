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
 * Asks which templates of an uploaded file to import, and which ticket type is which.
 *
 * Custom data:
 * - templatetypes: array<string, bool>, the template types in the file => whether the activity has one saved;
 * - filetypes: array<int, array>, the ticket types the file's templates name, from template_transfer::parse();
 * - matches: array<int, int>, from template_transfer::match_types();
 * - tickettypes: array<int, string>, this activity's own ticket types.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_templates_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'templatesheader', get_string('importtemplateswhich', 'confcheckin'));
        foreach ($this->_customdata['templatetypes'] as $type => $saved) {
            $mform->addElement(
                'advcheckbox',
                'import_' . $type,
                get_string($type, 'confcheckin'),
                get_string($saved ? 'importtemplatesreplace' : 'importtemplatesnew', 'confcheckin')
            );
            $mform->setDefault('import_' . $type, 1);
        }

        if ($this->_customdata['filetypes']) {
            $mform->addElement('header', 'typesheader', get_string('importtemplatestypes', 'confcheckin'));
            $mform->setExpanded('typesheader');
            $mform->addElement('static', 'typesintro', '', get_string('importtemplatestypes_desc', 'confcheckin'));
            $options = [0 => get_string('importtemplatesnotype', 'confcheckin')] + $this->_customdata['tickettypes'];
            foreach ($this->_customdata['filetypes'] as $id => $filetype) {
                $name = trim($filetype['name']) !== '' ? $filetype['name'] : '#' . $id;
                $mform->addElement('select', 'type_' . $id, format_string($name), $options);
                $mform->setType('type_' . $id, PARAM_INT);
                $mform->setDefault('type_' . $id, $this->_customdata['matches'][$id] ?? 0);
            }
        }

        $this->add_action_buttons(true, get_string('importtemplates', 'confcheckin'));
    }

    /**
     * Something must be ticked.
     *
     * @param array $data Submitted data
     * @param array $files Submitted files
     * @return array Errors keyed by element name
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $types = array_keys($this->_customdata['templatetypes']);
        $ticked = array_filter($types, static fn (string $type): bool => !empty($data['import_' . $type]));
        if (!$ticked) {
            $errors['import_' . reset($types)] = get_string('error:importnothing', 'confcheckin');
        }
        return $errors;
    }
}
