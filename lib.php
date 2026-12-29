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
 * Library functions for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Returns the features this module supports.
 *
 * @param string $feature FEATURE_xx constant for requested feature
 * @return mixed True if module supports feature, false if not, null if doesn't know
 */
function confcheckin_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO        => true,
        FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_BACKUP_MOODLE2   => true,
        FEATURE_GROUPS           => true,
        FEATURE_GRADE_HAS_GRADE  => false,
        FEATURE_MOD_PURPOSE      => MOD_PURPOSE_COLLABORATION,
        default                  => null,
    };
}

/**
 * The user preferences of this plugin that its JavaScript may save: whether the scanner's sounds
 * are muted. Only the user may change their own.
 *
 * @return array[] preference name => definition (see \core_user::fill_preferences_cache())
 */
function confcheckin_user_preferences(): array {
    return [
        \mod_confcheckin\output\scanner::MUTE_PREFERENCE => [
            'type'               => PARAM_BOOL,
            'null'               => NULL_NOT_ALLOWED,
            'default'            => 0,
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ],
    ];
}

/**
 * Adds a new instance of the confcheckin activity.
 *
 * @param stdClass $data Data from the settings form
 * @param mod_confcheckin_mod_form|null $form The form instance
 * @return int The id of the newly inserted record
 */
function confcheckin_add_instance(stdClass $data, ?mod_confcheckin_mod_form $form = null) {
    global $DB;

    $data->timecreated  = time();
    $data->timemodified = $data->timecreated;

    if (!isset($data->intro)) {
        $data->intro = '';
    }
    if (!isset($data->introformat)) {
        $data->introformat = FORMAT_HTML;
    }

    confcheckin_normalise_soft_links($data);

    $id = $DB->insert_record('confcheckin', $data);
    // Every activity starts with one checkpoint: any ticket admits, once, and it proves
    // attendance, so scanning works before the organiser sets up any (2026-12-15).
    \mod_confcheckin\local\checkpoint_service::create_default((int) $id);
    // And with the built-in Conference category (2026-12-29).
    \mod_confcheckin\local\ticket_category::conference_id((int) $id);

    return $id;
}

/**
 * Normalises the mod_form.php "0 = none" select sentinel to a real null for the two
 * nullable soft-link columns, matching db/install.xml's "null means no link" column
 * comments (mod_form.php's select elements use 0, not an empty string, as their
 * "unset" option value, since both fields are PARAM_INT).
 *
 * @param stdClass $data Data from the settings form, modified in place
 * @return void
 */
function confcheckin_normalise_soft_links(stdClass $data): void {
    if (isset($data->confprogramcmid) && (int) $data->confprogramcmid === 0) {
        $data->confprogramcmid = null;
    }
    if (isset($data->paymentaccountid) && (int) $data->paymentaccountid === 0) {
        $data->paymentaccountid = null;
    }
}

/**
 * Updates an existing instance of the confcheckin activity.
 *
 * @param stdClass $data Data from the settings form
 * @param mod_confcheckin_mod_form|null $form The form instance
 * @return bool
 */
function confcheckin_update_instance(stdClass $data, ?mod_confcheckin_mod_form $form = null) {
    global $DB;

    $data->timemodified = time();
    $data->id = $data->instance;

    confcheckin_normalise_soft_links($data);

    return $DB->update_record('confcheckin', $data);
}

/**
 * Deletes an instance of the confcheckin activity and all associated data.
 *
 * Moodle's DDL layer never creates DB-enforced foreign key constraints on any
 * supported driver, so no real database would reject an out-of-order delete
 * here. The order below still matters for a different reason: this instance's
 * confcheckin_ticket ids are collected before confcheckin_ticket itself is
 * deleted, because confcheckin_checkin rows (which hold scannedby personal
 * data) are looked up by ticketid -- deleting the tickets first would leave
 * no way to identify which check-in rows belong to this instance, orphaning
 * them with no cleanup path.
 *
 * @param int $id The instance id
 * @return bool
 */
function confcheckin_delete_instance($id) {
    global $DB;

    if (!$confcheckin = $DB->get_record('confcheckin', ['id' => $id])) {
        return false;
    }

    $ticketids = $DB->get_fieldset_select(
        'confcheckin_ticket',
        'id',
        'confcheckin = :confcheckin',
        ['confcheckin' => $id]
    );
    if ($ticketids) {
        [$insql, $params] = $DB->get_in_or_equal($ticketids);
        $DB->delete_records_select('confcheckin_checkin', "ticketid $insql", $params);
    }

    $DB->delete_records('confcheckin_ticket', ['confcheckin' => $id]);
    $DB->delete_records('confcheckin_pass', ['confcheckin' => $id]);
    $DB->delete_records('confcheckin_scan', ['confcheckin' => $id]);
    \mod_confcheckin\local\checkpoint_service::delete_all((int) $id);
    $sponsorids = $DB->get_fieldset_select('confcheckin_sponsor', 'id', 'confcheckin = ?', [$id]);
    if ($sponsorids) {
        [$insql, $inparams] = $DB->get_in_or_equal($sponsorids);
        $DB->delete_records_select('confcheckin_sponsor_staff', "sponsorid $insql", $inparams);
    }
    $DB->delete_records('confcheckin_sponsor', ['confcheckin' => $id]);
    $DB->delete_records('confcheckin_promocode', ['confcheckin' => $id]);
    $DB->delete_records_select(
        'confcheckin_autogrant',
        'tickettypeid IN (SELECT id FROM {confcheckin_tickettype} WHERE confcheckin = ?)',
        [$id]
    );
    $DB->delete_records('confcheckin_tickettype', ['confcheckin' => $id]);
    $DB->delete_records('confcheckin_category', ['confcheckin' => $id]);
    $DB->delete_records('confcheckin_template', ['confcheckin' => $id]);

    $DB->delete_records('confcheckin', ['id' => $id]);

    return true;
}

/**
 * Returns a currency-code => "CODE - Name" select option list covering every ISO 4217
 * code Moodle core knows about (lang/en/currencies.php, component 'core_currencies'),
 * NOT just the currencies supported by whatever payment gateways happen to be
 * installed/enabled right now (unlike enrol_fee's own get_possible_currencies(), which
 * intentionally restricts to \core_payment\helper::get_supported_currencies()).
 * Ticket types are organiser configuration that can reasonably be entered before a
 * payment gateway account exists at all (e.g. while setting up a free/promo-only
 * instance, or before a PayPal account is configured), so this plugin validates
 * currency against the full ISO 4217 set core ships strings for, via
 * confcheckin_is_valid_currency() below, rather than against the narrower
 * currently-enabled-gateway subset.
 *
 * @return array<string, string> Currency code => display label, sorted by code
 */
function confcheckin_get_currency_options(): array {
    $strings = get_string_manager()->load_component_strings('core_currencies', current_language());

    $options = [];
    foreach ($strings as $code => $name) {
        $options[$code] = "$code - $name";
    }
    ksort($options);

    return $options;
}

/**
 * Whether a string is a real ISO 4217 currency code, i.e. one core has a display name
 * string for in the 'core_currencies' component. See confcheckin_get_currency_options()'s
 * docblock for why this is checked against the full ISO 4217 set rather than the
 * currently-enabled-payment-gateway subset.
 *
 * @param string $code A currency code, e.g. 'USD'
 * @return bool
 */
function confcheckin_is_valid_currency(string $code): bool {
    return get_string_manager()->string_exists($code, 'core_currencies');
}

/**
 * Whether a currency has zero decimal places under ISO 4217 -- payment gateways
 * (PayPal and most others) REJECT fractional amounts in these at checkout time,
 * so a ticket price like "500.50 JPY" must be refused at form-validation time
 * instead of failing opaquely for every buyer (FABLE.md review, 2026-07-09).
 * The list mirrors the zero-decimal set gateway APIs publish (e.g. Stripe's);
 * a fixed constant rather than intl/NumberFormatter, so validation does not
 * depend on the PHP intl extension being present.
 *
 * @param string $code A currency code, e.g. 'JPY'
 * @return bool
 */
function confcheckin_is_zero_decimal_currency(string $code): bool {
    return in_array(strtoupper($code), [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
        'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ], true);
}

/**
 * Parses a user-entered price string into a validated decimal amount, applying the
 * same decimal-separator tolerance enrol_fee's edit_instance_validation() applies to
 * its own cost field (str_replace the current language's decimal separator with '.'
 * before is_numeric()), plus a non-negative check (enrol_fee's cost field allows
 * negative values since a negative enrolment cost has no real meaning there either,
 * but does not explicitly reject them; a ticket price has no meaningful negative
 * value, so this plugin rejects them explicitly).
 *
 * @param string $raw The raw, user-entered price string
 * @return float|false The parsed non-negative amount, or false if invalid
 */
function confcheckin_parse_price(string $raw) {
    $normalised = str_replace(get_string('decsep', 'langconfig'), '.', trim($raw));

    if ($normalised === '' || !is_numeric($normalised)) {
        return false;
    }

    $amount = (float) $normalised;
    if ($amount < 0) {
        return false;
    }

    return $amount;
}

/**
 * Returns a groupid => name select option list for a course, plus a leading
 * 0 => "None" entry -- backs the "auto-grant via group" select in
 * classes/form/tickettype_form.php (Phase 4.5 follow-up).
 *
 * @param int $courseid The course id
 * @param int $keepid The group a ticket type requires now: stays in the list when it has been deleted, so
 *        that saving the type does not lift the requirement
 * @return array<int, string> Group id => name, 0 first
 */
function confcheckin_group_options(int $courseid, int $keepid = 0): array {
    $options = [0 => get_string('none')];

    foreach (groups_get_all_groups($courseid) as $group) {
        $options[(int) $group->id] = format_string($group->name);
    }
    if ($keepid && !isset($options[$keepid])) {
        $options[$keepid] = get_string('deletedgroup', 'confcheckin');
    }

    return $options;
}

/**
 * Returns an {enrol}.id => display-name select option list for a course's own
 * ENABLED enrolment method instances, plus a leading 0 => "None" entry -- backs
 * the "auto-grant via enrolment method" select in classes/form/tickettype_form.php
 * (Phase 4.5 follow-up). Disabled instances are excluded: a disabled method can
 * enrol no one, so linking a ticket type to one could never actually grant
 * anything.
 *
 * @param int $courseid The course id
 * @param int $keepid The method a ticket type requires now: stays in the list when it has been disabled or
 *        deleted, so that saving the type does not lift the requirement
 * @return array<int, string> Enrol instance id => display name, 0 first
 */
function confcheckin_enrol_options(int $courseid, int $keepid = 0): array {
    global $DB;

    $options = [0 => get_string('none')];

    foreach (enrol_get_instances($courseid, true) as $instance) {
        $plugin = enrol_get_plugin($instance->enrol);
        if (!$plugin) {
            continue;
        }
        $options[(int) $instance->id] = $plugin->get_instance_name($instance);
    }
    if ($keepid && !isset($options[$keepid])) {
        $kept = $DB->get_record('enrol', ['id' => $keepid, 'courseid' => $courseid]);
        $plugin = $kept ? enrol_get_plugin($kept->enrol) : null;
        $options[$keepid] = $plugin ? $plugin->get_instance_name($kept) : get_string('deletedenrol', 'confcheckin');
    }

    return $options;
}

/**
 * Adds the confcheckin-specific elements to the course reset form.
 *
 * @param MoodleQuickForm $mform The course reset form
 * @return void
 */
function confcheckin_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'confcheckinheader', get_string('modulenameplural', 'confcheckin'));
    $mform->addElement('advcheckbox', 'reset_confcheckin_tickets', get_string('removetickets', 'confcheckin'));
}

/**
 * Course reset form defaults.
 *
 * @param stdClass $course The course object
 * @return array
 */
function confcheckin_reset_course_form_defaults($course) {
    return ['reset_confcheckin_tickets' => 1];
}

/**
 * Removes every issued ticket (and its check-in, if any) for every confcheckin
 * instance in a course, when a teacher resets the course for reuse, and resets each
 * ticket type's soldcount and each promo code's timesused back to 0 -- both are running
 * counts of the now-deleted tickets, and would otherwise overstate usage (a ticket type
 * showing "sold out" with zero actual tickets in the reused course) or block a promo
 * code from ever being redeemed again (a maxuses cap already reached by tickets that no
 * longer exist). Ticket types, promo codes, and templates are instance CONFIGURATION and
 * are deliberately left otherwise untouched, matching every sibling plugin's own
 * "config survives a reset, user data doesn't" convention.
 *
 * @param stdClass $data The data submitted from the reset course form
 * @return array status array
 */
function confcheckin_reset_userdata($data) {
    global $DB;

    $componentstr = get_string('modulenameplural', 'confcheckin');
    $status = [];

    if (!empty($data->reset_confcheckin_tickets)) {
        $confcheckinids = $DB->get_fieldset_select('confcheckin', 'id', 'course = ?', [$data->courseid]);

        if ($confcheckinids) {
            [$insql, $params] = $DB->get_in_or_equal($confcheckinids);
            $ticketids = $DB->get_fieldset_select('confcheckin_ticket', 'id', "confcheckin $insql", $params);

            if ($ticketids) {
                [$ticketinsql, $ticketparams] = $DB->get_in_or_equal($ticketids);
                $DB->delete_records_select('confcheckin_checkin', "ticketid $ticketinsql", $ticketparams);
            }

            $DB->delete_records_select('confcheckin_ticket', "confcheckin $insql", $params);
            $DB->delete_records_select('confcheckin_pass', "confcheckin $insql", $params);
            $DB->delete_records_select('confcheckin_scan', "confcheckin $insql", $params);
            // A sponsor's staff are people of this run of the course; the sponsors themselves stay.
            $DB->delete_records_select(
                'confcheckin_sponsor_staff',
                "sponsorid IN (SELECT id FROM {confcheckin_sponsor} WHERE confcheckin $insql)",
                $params
            );
            $DB->set_field_select('confcheckin_tickettype', 'soldcount', 0, "confcheckin $insql", $params);
            $DB->set_field_select('confcheckin_promocode', 'timesused', 0, "confcheckin $insql", $params);
        }

        $status[] = [
            'component' => $componentstr,
            'item' => get_string('removetickets', 'confcheckin'),
            'error' => false,
        ];
    }

    if (!empty($data->timeshift)) {
        // Any changes to the list of dates that needs to be rolled should be the same
        // during course restore and course reset (see MDL-9367). Not implemented via
        // shift_course_mod_dates() -- that helper shifts columns on the {$modname} table
        // itself, but validfrom/validto/timeexpires live on this plugin's own
        // confcheckin_tickettype/confcheckin_promocode tables instead, scoped through
        // confcheckin's own instance ids for this course rather than a courseid column
        // of their own.
        $confcheckinids = $DB->get_fieldset_select('confcheckin', 'id', 'course = ?', [$data->courseid]);
        if ($confcheckinids) {
            [$insql, $params] = $DB->get_in_or_equal($confcheckinids);
            foreach (['validfrom', 'validto'] as $field) {
                $DB->execute(
                    "UPDATE {confcheckin_tickettype}
                        SET $field = $field + ?
                      WHERE confcheckin $insql AND $field IS NOT NULL",
                    array_merge([$data->timeshift], $params)
                );
            }
            $DB->execute(
                "UPDATE {confcheckin_promocode}
                    SET timeexpires = timeexpires + ?
                  WHERE confcheckin $insql AND timeexpires IS NOT NULL",
                array_merge([$data->timeshift], $params)
            );
        }
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('date'),
            'error' => false,
        ];
    }

    return $status;
}

/**
 * Serves mod_confcheckin files: only ticket type marker images (file area 'marker',
 * MoodleMoot 2027 spec item 4), shown on the ticket type management page. PDFs embed
 * the image themselves, so only ticket type managers need it served.
 *
 * @param stdClass $course The course
 * @param stdClass $cm The course module
 * @param context $context The context
 * @param string $filearea The file area
 * @param array $args itemid, then the file path parts
 * @param bool $forcedownload Whether to force a download
 * @param array $options Additional send_stored_file() options
 * @return bool false if the file is not found; otherwise the file is sent and the script ends
 */
function confcheckin_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    if ($context->contextlevel != CONTEXT_MODULE || $filearea !== \mod_confcheckin\local\marker::FILEAREA) {
        return false;
    }

    require_login($course, true, $cm);
    require_capability('mod/confcheckin:managetickettypes', $context);

    $itemid = (int) array_shift($args);
    // The item must be a ticket type of THIS activity, not one named by a crafted URL.
    if (!$DB->record_exists('confcheckin_tickettype', ['id' => $itemid, 'confcheckin' => $cm->instance])) {
        return false;
    }

    $file = \mod_confcheckin\local\marker::get_image_file($context, $itemid);
    $filename = array_pop($args);
    if (!$file || $file->get_filename() !== $filename) {
        return false;
    }

    send_stored_file($file, DAYSECS, 0, $forcedownload, $options);
}
