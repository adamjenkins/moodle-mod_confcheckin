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
 * TinyMCE template editor form used on templates.php, one instance per template type
 * (badge/ticket/receipt/certificate).
 *
 * Required custom data:
 * - templatetype: string, one of \mod_confcheckin\local\pdf_generator::VALID_TYPES
 * - context: \context_module, this confcheckin instance's own context (required by the
 *   'editor' element even though maxfiles is 0 here -- there is no embedded file
 *   picker/manager to scope, only the rich-text editor itself)
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_form extends \moodleform {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;
        $templatetype = $this->_customdata['templatetype'];
        $context = $this->_customdata['context'];

        // Named 'templatetype', not 'type': templates.php treats the querystring
        // 'type' param as which template is being edited, matching every other page
        // in this plugin's "POST field name must not collide with a GET routing
        // param" convention (see track_form/tickettype_form in the sibling plugins).
        $mform->addElement('hidden', 'templatetype', $templatetype);
        $mform->setType('templatetype', PARAM_ALPHA);

        $editoroptions = [
            'maxfiles'  => 0,
            'noclean'   => true,
            'context'   => $context,
            'subdirs'   => 0,
        ];
        $mform->addElement(
            'editor',
            'content',
            get_string('templatecontent', 'confcheckin'),
            null,
            $editoroptions
        );
        // PARAM_RAW on purpose: template HTML from the editor, whose author holds
        // managetemplates (RISK_XSS). It is rendered only into PDFs by TCPDF, never into a
        // page, with every placeholder value escaped (placeholder.php).
        $mform->setType('content', PARAM_RAW);
        $mform->addHelpButton('content', 'templatecontent', 'confcheckin');

        // A "template within a template" (user feedback, 2026-07-05): this
        // template type's own mini format, applied once per accepted submission a
        // ticket holder presents to build the [[presentationinfo]] placeholder
        // above -- see classes/local/placeholder.php::render_presentationinfo().
        // Plain textarea, not TinyMCE: it is meant to hold a short HTML-ish
        // snippet (e.g. "<strong>{title}</strong> ({track})"), not a full document.
        $mform->addElement(
            'textarea',
            'presentationinfoformat',
            get_string('presentationinfoformat', 'confcheckin'),
            ['rows' => 3, 'cols' => 60]
        );
        // A small HTML snippet such as "<strong>{title}</strong> ({track})": cleaned HTML.
        $mform->setType('presentationinfoformat', PARAM_CLEANHTML);
        $mform->addHelpButton('presentationinfoformat', 'presentationinfoformat', 'confcheckin');

        // Page size and margin of this template's PDFs (2026-12-14, MoodleMoot Japan 2027
        // badges on 100 x 150 mm postcards). Defaults come from templates.php's set_data().
        $pagesizes = [];
        foreach (array_keys(\mod_confcheckin\local\pdf_generator::PAGE_SIZES) as $pagesize) {
            $pagesizes[$pagesize] = get_string('pagesize:' . $pagesize, 'confcheckin');
        }
        $mform->addElement('select', 'pagesize', get_string('pagesize', 'confcheckin'), $pagesizes);
        $mform->setType('pagesize', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('pagesize', 'pagesize', 'confcheckin');

        $mform->addElement('text', 'pagemargin', get_string('pagemargin', 'confcheckin'), ['size' => 4]);
        $mform->setType('pagemargin', PARAM_INT);
        $mform->addRule('pagemargin', null, 'required', null, 'client');
        $mform->addHelpButton('pagemargin', 'pagemargin', 'confcheckin');

        // The bleed a print shop needs round the cut, none by default.
        $bleeds = [];
        foreach (\mod_confcheckin\local\pdf_generator::BLEEDS as $bleed) {
            $bleeds[$bleed] = $bleed ? get_string('bleedmm', 'confcheckin', $bleed) : get_string('bleednone', 'confcheckin');
        }
        $mform->addElement('select', 'bleed', get_string('bleed', 'confcheckin'), $bleeds);
        $mform->setType('bleed', PARAM_INT);
        $mform->addHelpButton('bleed', 'bleed', 'confcheckin');

        $this->add_action_buttons();
    }

    /**
     * Checks the margin leaves room on the chosen page size.
     *
     * @param array $data Submitted data
     * @param array $files Submitted files
     * @return array Errors keyed by element name
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $pagesize = (string) ($data['pagesize'] ?? '');
        if (!isset(\mod_confcheckin\local\pdf_generator::PAGE_SIZES[$pagesize])) {
            $errors['pagesize'] = get_string('required');
            return $errors;
        }
        $max = \mod_confcheckin\local\pdf_generator::max_margin($pagesize);
        $margin = $data['pagemargin'] ?? '';
        if (!is_numeric($margin) || (int) $margin < 0 || (int) $margin > $max) {
            $errors['pagemargin'] = get_string('error:pagemargin', 'confcheckin', $max);
        }

        return $errors;
    }
}
