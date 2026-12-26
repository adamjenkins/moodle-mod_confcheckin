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

/**
 * Activity settings form for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form for the Conference check-in activity.
 *
 * Ticket type/promo code management and the TinyMCE template editor get
 * their own dedicated screens (tickettypes.php, promocodes.php), the same
 * way mod_confsubmissions's track management and mod_confscheduler's room
 * management do not live in their settings forms either. This form does
 * carry the two soft-link settings needed before those screens are useful:
 * which mod_confprogram instance to check presenter-ticket eligibility
 * against (confprogramcmid, optional -- see classes/local/eligibility.php),
 * and which core_payment account paid ticket types are payable to
 * (paymentaccountid, optional -- an instance selling only free/promo ticket
 * types never needs one).
 */
class mod_confcheckin_mod_form extends moodleform_mod {
    /** @var int[] Valid confprogramcmid option keys (course_module ids in this course), set by definition(). */
    protected $confprogramcmids = [];

    /** @var int[] Payment account ids offered by get_payment_accounts_menu() for this context, set by definition(). */
    protected $paymentaccountids = [];

    /**
     * Defines the form fields.
     */
    public function definition() {
        global $DB;

        $mform = $this->_form;
        $courseid = $this->current->course ?? $this->course->id;

        // General section.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();

        // Which mod_confprogram instance (if any) grants presenter-ticket eligibility.
        // Deliberately optional (unlike mod_confscheduler's required confprogramcmid):
        // a confcheckin instance with no link simply has no usable presenteronly ticket
        // types -- see classes/local/eligibility.php's docblock.
        $options = [0 => get_string('none')];
        // Note: get_coursemodules_in_course() is an alternative, but its exact return
        // shape is unconfirmed against this Moodle version; querying course_modules
        // joined to modules directly here is unambiguous (same approach as
        // mod_confscheduler's mod_form.php).
        $confprogramcms = $DB->get_records_sql(
            "SELECT cm.id, cp.name
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = 'confprogram'
               JOIN {confprogram} cp ON cp.id = cm.instance
              WHERE cm.course = :courseid
           ORDER BY cp.name ASC",
            ['courseid' => $courseid]
        );
        foreach ($confprogramcms as $cm) {
            $options[$cm->id] = format_string($cm->name);
        }
        $this->confprogramcmids = array_keys($options);

        $mform->addElement(
            'select',
            'confprogramcmid',
            get_string('confprogramcmid', 'confcheckin'),
            $options
        );
        $mform->setDefault('confprogramcmid', 0);
        $mform->addHelpButton('confprogramcmid', 'confprogramcmid', 'confcheckin');

        // Which core_payment account paid ticket types are payable to. Optional, same
        // "no accounts configured yet" static-text fallback enrol_fee's edit_instance_form()
        // uses.
        $accounts = \core_payment\helper::get_payment_accounts_menu($this->get_context());
        $this->paymentaccountids = array_map('intval', array_keys($accounts));
        if ($accounts) {
            $accounts = [0 => get_string('none')] + $accounts;
            $mform->addElement('select', 'paymentaccountid', get_string('paymentaccountid', 'confcheckin'), $accounts);
            $mform->setDefault('paymentaccountid', 0);
        } else {
            $mform->addElement(
                'static',
                'paymentaccountid_text',
                get_string('paymentaccountid', 'confcheckin'),
                get_string('noaccountsavilable', 'payment')
            );
            $mform->addElement('hidden', 'paymentaccountid', 0);
            $mform->setType('paymentaccountid', PARAM_INT);
            // No account is offered here, so none may be submitted: a hidden field
            // is client-editable (security audit 2026-10-28, F2).
            $mform->setConstant('paymentaccountid', 0);
        }
        // The help icon must attach to whichever element is actually VISIBLE in this
        // branch -- attached to the hidden 'paymentaccountid' it silently never
        // rendered in the no-accounts case (FABLE.md review, 2026-07-09).
        if ($accounts) {
            $mform->addHelpButton('paymentaccountid', 'paymentaccountid', 'confcheckin');
        } else {
            $mform->addHelpButton('paymentaccountid_text', 'paymentaccountid', 'confcheckin');
        }

        // Walk-ins (owner, 2026-12-15): a person let in at the door without a ticket, at a
        // checkpoint that counts for attendance, earns the certificate unless this is off.
        $mform->addElement('advcheckbox', 'walkincertificate', get_string('walkincertificate', 'confcheckin'));
        $mform->setDefault('walkincertificate', 1);
        $mform->addHelpButton('walkincertificate', 'walkincertificate', 'confcheckin');

        // Switches for the whole activity (owner, 2026-12-26), above those of each ticket type.
        $mform->addElement('header', 'openheader', get_string('openheader', 'confcheckin'));
        $mform->setExpanded('openheader');
        $mform->addElement('advcheckbox', 'salesopen', get_string('salesopen', 'confcheckin'));
        $mform->setDefault('salesopen', 1);
        $mform->addHelpButton('salesopen', 'salesopen', 'confcheckin');
        foreach (\mod_confcheckin\local\documents::OPEN_FIELDS as $field) {
            $mform->addElement('advcheckbox', $field, get_string($field, 'confcheckin'));
            $mform->setDefault($field, 1);
            $mform->addHelpButton($field, 'documentopen', 'confcheckin');
        }

        // Standard module elements (visibility, groups, etc.).
        $this->standard_coursemodule_elements();

        $this->add_action_buttons();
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

        if (
            !empty($data['confprogramcmid'])
                && !in_array((int) $data['confprogramcmid'], $this->confprogramcmids, true)
        ) {
            // Reject a submitted value outside the course-scoped option set the UI actually
            // offered (e.g. a confprogram activity in an unrelated course), since
            // classes/local/eligibility.php trusts confcheckin.confprogramcmid implicitly.
            $errors['confprogramcmid'] = get_string('error:invalidconfprogramcmid', 'confcheckin');
        }

        if (
            !empty($data['paymentaccountid'])
                && !in_array((int) $data['paymentaccountid'], $this->paymentaccountids, true)
        ) {
            // Same rule for the payment account: only an account
            // get_payment_accounts_menu() offered for this context is accepted, since
            // classes/payment/service_provider.php routes payments to it.
            $errors['paymentaccountid'] = get_string('error:invalidpaymentaccount', 'confcheckin');
        }

        return $errors;
    }
}
