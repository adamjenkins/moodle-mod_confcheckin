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
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\documents;
use mod_confcheckin\local\marker;

/**
 * Add/edit ticket type mini-form used on tickettypes.php.
 *
 * eligibilitygroupid/eligibilityenrolid (user request, 2026-07-06) are a separate
 * pair of fields from the auto-grant sources above: those auto-grant a ticket on
 * joining/enrolling, these instead gate whether a user may purchase/claim this
 * ticket type at all -- see classes/local/eligibility.php.
 *
 * addtogroupid (user request, 2026-07-07) is yet another, independent direction:
 * a user issued a ticket of this type is added TO this group, the reverse of
 * auto-grant's "group membership grants a ticket" -- see
 * classes/local/ticket_service.php::insert_ticket().
 *
 * maxperuser (user request, 2026-07-08) is a per-ticket-type cap on how many
 * tickets a single user may hold at once (blank means unlimited, matching
 * capacity's own "blank = unlimited" convention above it; default 1), enforced
 * in classes/local/ticket_service.php::require_within_maxperuser().
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tickettype_form extends \moodleform {
    /**
     * The groups or enrolment methods a ticket type can require. Besides those to choose from, it has the
     * one the type requires now, also when that is disabled or deleted.
     *
     * @param string $source group or enrol
     * @return string[] Id => name, 0 first
     */
    private function eligibility_options(string $source): array {
        return $this->_customdata['eligibility' . $source . 'options'] ?? $this->_customdata[$source . 'options'];
    }

    /**
     * Defines the form fields.
     *
     * Optional custom data:
     * - editing: bool, true when this form is editing an existing ticket type (changes
     *   the submit button label). Defaults to false (adding a new one).
     *
     * Required custom data:
     * - groupoptions: array, this course's groups as id => name, plus a 0 => "None" entry
     * - enroloptions: array, this course's enabled enrolment method instances as
     *   id => display name, plus a 0 => "None" entry
     * - categoryoptions: array, ticket_category::options()
     */
    public function definition() {
        $mform = $this->_form;
        $editing = !empty($this->_customdata['editing']);

        // Named 'tickettypeid', not 'id': tickettypes.php treats the querystring 'id'
        // param as the course-module id, matching mod_confsubmissions's track_form
        // convention for the identical reason (POST would otherwise collide with GET).
        $mform->addElement('hidden', 'tickettypeid', 0);
        $mform->setType('tickettypeid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('tickettypename', 'confcheckin'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('textarea', 'description', get_string('typedescription', 'confcheckin'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('description', PARAM_TEXT);
        $mform->addHelpButton('description', 'typedescription', 'confcheckin');

        $mform->addElement(
            'select',
            'categoryid',
            get_string('category', 'confcheckin'),
            $this->_customdata['categoryoptions'] ?? [0 => get_string('none')]
        );
        $mform->setType('categoryid', PARAM_INT);
        $mform->addHelpButton('categoryid', 'category', 'confcheckin');

        $mform->addElement('text', 'price', get_string('price', 'confcheckin'), ['size' => 10]);
        // Not PARAM_FLOAT: validation() parses the decimal itself (confcheckin_parse_price()).
        $mform->setType('price', PARAM_NOTAGS);
        $mform->setDefault('price', '0.00');
        $mform->addRule('price', null, 'required', null, 'client');
        $mform->addHelpButton('price', 'price', 'confcheckin');

        $mform->addElement('select', 'currency', get_string('currency', 'confcheckin'), confcheckin_get_currency_options());
        $mform->setType('currency', PARAM_ALPHA);
        $mform->setDefault('currency', 'JPY');

        $mform->addElement('text', 'capacity', get_string('capacity', 'confcheckin'), ['size' => 6]);
        // Not PARAM_INT: blank means unlimited, which PARAM_INT would turn into 0; validation() parses it.
        $mform->setType('capacity', PARAM_NOTAGS);
        $mform->addHelpButton('capacity', 'capacity', 'confcheckin');

        $mform->addElement('text', 'maxperuser', get_string('maxperuser', 'confcheckin'), ['size' => 6]);
        // Not PARAM_INT: blank means unlimited, which PARAM_INT would turn into 0; validation() parses it.
        $mform->setType('maxperuser', PARAM_NOTAGS);
        $mform->setDefault('maxperuser', 1);
        $mform->addHelpButton('maxperuser', 'maxperuser', 'confcheckin');

        $mform->addElement('advcheckbox', 'presenteronly', get_string('presenteronly', 'confcheckin'));
        $mform->addHelpButton('presenteronly', 'presenteronly', 'confcheckin');
        $mform->setDefault('presenteronly', 0);

        $mform->addElement(
            'date_selector',
            'validfrom',
            get_string('validfrom', 'confcheckin'),
            ['optional' => true]
        );
        $mform->addHelpButton('validfrom', 'validfrom', 'confcheckin');

        $mform->addElement(
            'date_selector',
            'validto',
            get_string('validto', 'confcheckin'),
            ['optional' => true]
        );
        $mform->addHelpButton('validto', 'validto', 'confcheckin');

        $mform->addElement('advcheckbox', 'showavailability', get_string('showavailability', 'confcheckin'));
        $mform->addHelpButton('showavailability', 'showavailability', 'confcheckin');
        $mform->setDefault('showavailability', 1);

        $mform->addElement('text', 'sortorder', get_string('sortorder', 'confcheckin'), ['size' => 4]);
        $mform->setType('sortorder', PARAM_INT);
        $mform->setDefault('sortorder', 0);
        $mform->addHelpButton('sortorder', 'sortorder', 'confcheckin');

        $mform->addElement('advcheckbox', 'visible', get_string('visible', 'confcheckin'));
        $mform->addHelpButton('visible', 'visible', 'confcheckin');
        $mform->setDefault('visible', 1);

        $mform->addElement('advcheckbox', 'issuable', get_string('issuable', 'confcheckin'));
        $mform->addHelpButton('issuable', 'issuable', 'confcheckin');
        $mform->setDefault('issuable', 1);

        // What the type's card shows where tickets are bought (owner, 2026-12-29).
        $mform->addElement('header', 'cardheader', get_string('cardheader', 'confcheckin'));
        $mform->addHelpButton('cardheader', 'cardheader', 'confcheckin');
        $mform->setExpanded('cardheader', true);
        foreach (['showprice' => 1, 'showleft' => 0, 'showmaxperuser' => 0] as $field => $default) {
            $mform->addElement('advcheckbox', $field, get_string($field, 'confcheckin'));
            $mform->setDefault($field, $default);
        }
        // Without a capacity there is no number left to show.
        $mform->disabledIf('showleft', 'capacity', 'eq', '');

        // The documents a holder can get (owner, 2026-12-26): local\documents.
        $mform->addElement('header', 'documentsheader', get_string('documents', 'confcheckin'));
        $mform->addHelpButton('documentsheader', 'documents', 'confcheckin');
        $mform->setExpanded('documentsheader', true);
        foreach (documents::FIELDS as $document => $field) {
            $mform->addElement('advcheckbox', $field, get_string($document, 'confcheckin'));
            $mform->setDefault($field, 1);
        }

        // Badge marker (MoodleMoot 2027 spec item 4): printed by this type's own
        // ticket_symbol_<id> placeholder on the PDFs of people who hold this type.
        $mform->addElement('header', 'markerheader', get_string('markerheader', 'confcheckin'));
        $mform->addHelpButton('markerheader', 'markerheader', 'confcheckin');
        $mform->setExpanded('markerheader', true);

        $mform->addElement('text', 'markertext', get_string('markertext', 'confcheckin'), ['size' => 12]);
        $mform->setType('markertext', PARAM_TEXT);
        $mform->addRule(
            'markertext',
            get_string('maximumchars', '', marker::MAXTEXTLENGTH),
            'maxlength',
            marker::MAXTEXTLENGTH,
            'client'
        );
        $mform->addHelpButton('markertext', 'markertext', 'confcheckin');

        $mform->addElement(
            'filemanager',
            'markerimage_filemanager',
            get_string('markerimage', 'confcheckin'),
            null,
            marker::filemanager_options()
        );
        $mform->addHelpButton('markerimage_filemanager', 'markerimage', 'confcheckin');

        $mform->addElement('header', 'autograntheader', get_string('autogrant', 'confcheckin'));
        $mform->addHelpButton('autograntheader', 'autogrant', 'confcheckin');

        // Several of either (owner, 2026-12-26), without the "None" of the single selects.
        $sourcefields = ['groupids' => ['autograntgroup', 'groupoptions'], 'enrolids' => ['autograntenrol', 'enroloptions']];
        foreach ($sourcefields as $name => $of) {
            $options = $this->_customdata[$of[1]];
            unset($options[0]);
            $mform->addElement('autocomplete', $name, get_string($of[0], 'confcheckin'), $options, [
                'multiple'          => true,
                'noselectionstring' => get_string('none'),
            ]);
            $mform->setType($name, PARAM_INT);
        }

        $mform->addElement('header', 'eligibilityheader', get_string('eligibilityheader', 'confcheckin'));
        $mform->addHelpButton('eligibilityheader', 'eligibilityheader', 'confcheckin');

        $mform->addElement(
            'select',
            'eligibilitygroupid',
            get_string('eligibilitygroup', 'confcheckin'),
            $this->eligibility_options('group')
        );
        $mform->setType('eligibilitygroupid', PARAM_INT);
        $mform->setDefault('eligibilitygroupid', 0);
        $mform->addHelpButton('eligibilitygroupid', 'eligibilitygroup', 'confcheckin');

        $mform->addElement(
            'select',
            'eligibilityenrolid',
            get_string('eligibilityenrol', 'confcheckin'),
            $this->eligibility_options('enrol')
        );
        $mform->setType('eligibilityenrolid', PARAM_INT);
        $mform->setDefault('eligibilityenrolid', 0);
        $mform->addHelpButton('eligibilityenrolid', 'eligibilityenrol', 'confcheckin');

        $mform->addElement('header', 'addtogroupheader', get_string('addtogroupheader', 'confcheckin'));
        $mform->addHelpButton('addtogroupheader', 'addtogroupheader', 'confcheckin');

        $mform->addElement(
            'select',
            'addtogroupid',
            get_string('addtogroup', 'confcheckin'),
            $this->_customdata['groupoptions']
        );
        $mform->setType('addtogroupid', PARAM_INT);
        $mform->setDefault('addtogroupid', 0);
        $mform->addHelpButton('addtogroupid', 'addtogroup', 'confcheckin');

        $this->add_action_buttons(
            false,
            $editing ? get_string('savechanges') : get_string('addtickettype', 'confcheckin')
        );
    }

    /**
     * The ids chosen in a multiple select, from its submitted value.
     *
     * @param mixed $value The field's value: a list of ids, or empty
     * @return int[]
     */
    public static function selected_ids($value): array {
        return array_values(array_unique(array_filter(array_map('intval', (array) $value))));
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

        if (trim((string) ($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        }

        $parsedprice = confcheckin_parse_price((string) ($data['price'] ?? ''));
        if ($parsedprice === false) {
            $errors['price'] = get_string('error:invalidprice', 'confcheckin');
        }

        if (!confcheckin_is_valid_currency((string) ($data['currency'] ?? ''))) {
            $errors['currency'] = get_string('error:invalidcurrency', 'confcheckin');
        } else if (
            $parsedprice !== false
                && confcheckin_is_zero_decimal_currency((string) $data['currency'])
                && floor($parsedprice) != $parsedprice
        ) {
            // ISO 4217 gives JPY (this plugin's default currency), KRW, VND etc. zero
            // decimal places, and real gateways REJECT fractional amounts in them at
            // checkout time -- so "¥500.50" would save fine here and then fail for
            // every buyer with an opaque gateway error (FABLE.md review, 2026-07-09).
            $errors['price'] = get_string('error:fractionalzerodecimal', 'confcheckin');
        }

        if (!empty($data['categoryid']) && !isset($this->_customdata['categoryoptions'][(int) $data['categoryid']])) {
            $errors['categoryid'] = get_string('error:invalidcategory', 'confcheckin');
        }

        $capacity = trim((string) ($data['capacity'] ?? ''));
        if ($capacity !== '' && (!ctype_digit($capacity) || (int) $capacity < 1)) {
            $errors['capacity'] = get_string('error:invalidcapacity', 'confcheckin');
        }

        if (\core_text::strlen(trim((string) ($data['markertext'] ?? ''))) > marker::MAXTEXTLENGTH) {
            $errors['markertext'] = get_string('maximumchars', '', marker::MAXTEXTLENGTH);
        }

        $maxperuser = trim((string) ($data['maxperuser'] ?? ''));
        if ($maxperuser !== '' && (!ctype_digit($maxperuser) || (int) $maxperuser < 1)) {
            $errors['maxperuser'] = get_string('error:invalidmaxperuser', 'confcheckin');
        }

        if (
            !empty($data['validfrom']) && !empty($data['validto'])
                && (int) $data['validto'] < (int) $data['validfrom']
        ) {
            $errors['validto'] = get_string('error:validtobeforevalidfrom', 'confcheckin');
        }

        $groupids = self::selected_ids($data['groupids'] ?? []);
        $enrolids = self::selected_ids($data['enrolids'] ?? []);
        if ($groupids && $enrolids) {
            $errors['enrolids'] = get_string('error:autograntexclusive', 'confcheckin');
        }

        if (!empty($data['eligibilitygroupid']) && !empty($data['eligibilityenrolid'])) {
            $errors['eligibilityenrolid'] = get_string('error:eligibilityexclusive', 'confcheckin');
        }

        // The select elements are themselves scoped to this course (see lib.php's
        // confcheckin_group_options()/confcheckin_enrol_options()), but a raw POST is
        // not bound by what the select rendered -- re-check the submitted id is one of
        // the options actually offered, so a crafted request naming another course's
        // group/enrolment instance is rejected here rather than silently accepted.
        if (array_diff($groupids, array_keys($this->_customdata['groupoptions']))) {
            $errors['groupids'] = get_string('error:invalidautogrant', 'confcheckin');
        }
        if (array_diff($enrolids, array_keys($this->_customdata['enroloptions']))) {
            $errors['enrolids'] = get_string('error:invalidautogrant', 'confcheckin');
        }
        if (
            !empty($data['eligibilitygroupid'])
                && !array_key_exists((int) $data['eligibilitygroupid'], $this->eligibility_options('group'))
        ) {
            $errors['eligibilitygroupid'] = get_string('error:invalidautogrant', 'confcheckin');
        }
        if (
            !empty($data['eligibilityenrolid'])
                && !array_key_exists((int) $data['eligibilityenrolid'], $this->eligibility_options('enrol'))
        ) {
            $errors['eligibilityenrolid'] = get_string('error:invalidautogrant', 'confcheckin');
        }
        if (
            !empty($data['addtogroupid'])
                && !array_key_exists((int) $data['addtogroupid'], $this->_customdata['groupoptions'])
        ) {
            $errors['addtogroupid'] = get_string('error:invalidautogrant', 'confcheckin');
        }

        return $errors;
    }
}
