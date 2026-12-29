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
 * Defines the restore structure for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure step to restore one confcheckin activity.
 *
 * confprogramcmid is a cross-activity reference into a sibling mod_confprogram
 * instance in the same course backup -- NOT a value this step can resolve during its
 * own main structure processing, since restore does not guarantee that sibling has
 * already been restored by the time this step's process_confcheckin() runs (activities
 * are restored in whatever order the backup file lists them, not in dependency order).
 * groupid/enrolid/eligibilitygroupid/eligibilityenrolid/addtogroupid on a ticket type reference
 * course-level groups/enrolment methods (core's own 'group'/'enrol' restore mappings,
 * set by course-level restore steps that in practice run before any activity's own
 * structure step, but treated here with the same after_restore()-deferred caution as
 * the genuinely cross-activity references, for consistency and safety). Every activity's
 * main structure step completes before ANY activity's after_restore() runs, so that IS
 * the safe place to resolve all of these -- this class inserts every affected row with
 * its OLD (unmapped) value during the main pass, then fixes them all up in
 * after_restore() below.
 *
 * paymentaccountid is never remapped (core_payment accounts are not part of a
 * course backup), but after_restore() keeps it only on a same-site restore where
 * the account is one the target course can use, and clears it otherwise.
 */
class restore_confcheckin_activity_structure_step extends restore_activity_structure_step {
    /**
     * Defines the confcheckin activity structure for restore.
     *
     * @return array The restore_path_element[] paths, wrapped into standard activity structure
     */
    protected function define_structure() {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('confcheckin', '/activity/confcheckin');
        $paths[] = new restore_path_element('confcheckin_category', '/activity/confcheckin/categories/category');
        $paths[] = new restore_path_element('confcheckin_tickettype', '/activity/confcheckin/tickettypes/tickettype');
        $paths[] = new restore_path_element(
            'confcheckin_autogrant',
            '/activity/confcheckin/tickettypes/tickettype/autogrants/autogrant'
        );
        $paths[] = new restore_path_element('confcheckin_promocode', '/activity/confcheckin/promocodes/promocode');
        $paths[] = new restore_path_element('confcheckin_template', '/activity/confcheckin/templates/template');
        $paths[] = new restore_path_element('confcheckin_sponsor', '/activity/confcheckin/sponsors/sponsor');
        $paths[] = new restore_path_element('confcheckin_checkpoint', '/activity/confcheckin/checkpoints/checkpoint');
        $paths[] = new restore_path_element(
            'confcheckin_checkpoint_type',
            '/activity/confcheckin/checkpoints/checkpoint/checkpointtypes/checkpointtype'
        );

        if ($userinfo) {
            $paths[] = new restore_path_element(
                'confcheckin_sponsor_staff',
                '/activity/confcheckin/sponsors/sponsor/sponsorstaff/staffmember'
            );
            $paths[] = new restore_path_element('confcheckin_ticket', '/activity/confcheckin/tickets/ticket');
            // Backups made before checkpoints (2026-12-15) carry per-ticket check-ins instead.
            $paths[] = new restore_path_element(
                'confcheckin_checkin',
                '/activity/confcheckin/tickets/ticket/checkins/checkin'
            );
            $paths[] = new restore_path_element('confcheckin_scan', '/activity/confcheckin/checkpoints/checkpoint/scans/scan');
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the main confcheckin instance record. confprogramcmid is left as its
     * old (unmapped) value here -- see this class's docblock -- and corrected in
     * after_restore().
     *
     * @param array|stdClass $data The parsed confcheckin element
     * @return void
     */
    protected function process_confcheckin($data) {
        global $DB;

        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->name = clean_param((string) $data->name, PARAM_TEXT);
        $data->walkincertificate = empty($data->walkincertificate) ? 0 : 1;
        foreach (['salesopen', ...array_values(\mod_confcheckin\local\documents::OPEN_FIELDS)] as $field) {
            // A backup from before these switches has none: open, as the activity was.
            $data->$field = (int) (bool) ($data->$field ?? 1);
        }

        $newitemid = $DB->insert_record('confcheckin', $data);
        $this->apply_activity_instance($newitemid);
        // A backup from before the categories brings none: every activity has the built-in one.
        \mod_confcheckin\local\ticket_category::conference_id((int) $newitemid);
    }

    /**
     * Restores a ticket category, to the rules category_form enforces. The built-in one is there
     * already and takes the backup's name and limit.
     *
     * @param array|stdClass $data The parsed category element
     * @return void
     */
    protected function process_confcheckin_category($data) {
        global $DB;

        $data = (object) $data;
        $confcheckinid = (int) $this->get_new_parentid('confcheckin');
        $limit = $data->maxperuser ?? null;
        $record = (object) [
            'confcheckin' => $confcheckinid,
            'name'        => \core_text::substr(trim(clean_param((string) ($data->name ?? ''), PARAM_TEXT)), 0, 255),
            'maxperuser'  => $limit === null || $limit === '' ? null : max(1, (int) $limit),
        ];
        if (!empty($data->isconference)) {
            $record->id = \mod_confcheckin\local\ticket_category::conference_id($confcheckinid);
            $DB->update_record('confcheckin_category', $record);
        } else {
            $record->name = $record->name === '' ? '-' : $record->name;
            $record->id = $DB->insert_record('confcheckin_category', $record);
        }
        $this->set_mapping('confcheckin_category', $data->id, $record->id);
    }

    /**
     * Restores a ticket type. eligibilitygroupid/eligibilityenrolid/addtogroupid are
     * left as their old (unmapped) values here -- see this class's docblock -- and
     * corrected in after_restore(). Records its own old-to-new id mapping, required by
     * process_confcheckin_promocode()/process_confcheckin_ticket() to resolve
     * tickettypeid against.
     *
     * @param array|stdClass $data The parsed tickettype element
     * @return void
     */
    protected function process_confcheckin_tickettype($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confcheckin = $this->get_new_parentid('confcheckin');
        $data->validfrom = $data->validfrom !== null ? $this->apply_date_offset($data->validfrom) : null;
        $data->validto = $data->validto !== null ? $this->apply_date_offset($data->validto) : null;

        // A backup made before maxperuser existed (or before it joined the backup
        // field list -- FABLE.md review, 2026-07-09: it was omitted, so every
        // restore silently converted "unlimited"/custom caps to the column
        // default of 1) has no maxperuser element. Restore such rows as NULL
        // (unlimited), the behaviour those ticket types actually had.
        if (!property_exists($data, 'maxperuser') || $data->maxperuser === '') {
            $data->maxperuser = null;
        }

        // Name and marker text are cleaned as the ticket type form cleans them (PARAM_TEXT),
        // so a backup cannot bring in markup the form never accepts (preflight 3a, 2026-12-05).
        $data->name = clean_param((string) ($data->name ?? ''), PARAM_TEXT);

        // A backup made before markers existed has no markertext; keep it to the column size.
        $markertext = isset($data->markertext) ? trim(clean_param((string) $data->markertext, PARAM_TEXT)) : '';
        $data->markertext = $markertext !== ''
            ? \core_text::substr($markertext, 0, \mod_confcheckin\local\marker::MAXTEXTLENGTH)
            : null;

        // A backup made before showavailability existed has none: show the window, the
        // column default and what those ticket types did (preflight 4d, 2026-12-05).
        // Older ones have no description or card switches either: the cards look as they did.
        $data->description = isset($data->description) ? clean_param($data->description, PARAM_TEXT) : null;
        $data->showprice = (int) !empty($data->showprice ?? 1);
        $data->showleft = (int) !empty($data->showleft);
        $data->showmaxperuser = (int) !empty($data->showmaxperuser);
        $data->showavailability = isset($data->showavailability) && (int) $data->showavailability === 0 ? 0 : 1;

        if (!empty($data->categoryid)) {
            $data->categoryid = $this->get_mappingid('confcheckin_category', $data->categoryid) ?: null;
        } else {
            // Before the categories, a type was marked as a conference ticket or not.
            $data->categoryid = empty($data->isconference)
                ? null
                : \mod_confcheckin\local\ticket_category::conference_id((int) $data->confcheckin);
        }

        self::sanitise_restored_tickettype($data);

        $newitemid = $DB->insert_record('confcheckin_tickettype', $data);
        // Restorefiles = true: add_related_files() restores the 'marker' images by this mapping.
        $this->set_mapping('confcheckin_tickettype', $oldid, $newitemid, true);

        // A backup made before 0.4.0 has one group or enrolment method, in the ticket type itself.
        $this->insert_autogrant((int) $newitemid, $data);
    }

    /**
     * Restores one auto-grant source of a ticket type.
     *
     * @param array|stdClass $data The parsed autogrant element
     * @return void
     */
    protected function process_confcheckin_autogrant($data) {
        $this->insert_autogrant((int) $this->get_new_parentid('confcheckin_tickettype'), (object) $data);
    }

    /**
     * Stores auto-grant sources with their old ids, which after_restore() maps.
     *
     * @param int $tickettypeid The new ticket type
     * @param stdClass $data Its groupid or enrolid is the source
     * @return void
     */
    private function insert_autogrant(int $tickettypeid, stdClass $data): void {
        global $DB;
        foreach (\mod_confcheckin\local\autogrant::FIELDS as $field) {
            if (!empty($data->$field)) {
                $DB->insert_record('confcheckin_autogrant', (object) [
                    'tickettypeid' => $tickettypeid, $field => (int) $data->$field,
                ]);
            }
        }
    }

    /**
     * Restores a promo code. tickettypeid is resolved via the 'confcheckin_tickettype'
     * mapping set above -- tickettypes are always restored first (see
     * backup_confcheckin_stepslib.php's docblock), so this mapping is guaranteed to
     * already exist. Records its own old-to-new id mapping, required by
     * process_confcheckin_ticket() to resolve promocodeid against.
     *
     * @param array|stdClass $data The parsed promocode element
     * @return void
     */
    protected function process_confcheckin_promocode($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confcheckin = $this->get_new_parentid('confcheckin');
        $data->tickettypeid = $this->get_mappingid('confcheckin_tickettype', $data->tickettypeid);
        $data->timeexpires = $data->timeexpires !== null ? $this->apply_date_offset($data->timeexpires) : null;

        // Hold the code to the same character rule as promocode_form (security audit
        // 2026-10-28, F6). A code that is empty after cleaning, or that now clashes
        // with another code in this activity, is dropped rather than inserted; a
        // restored ticket that used it keeps its ticket, with no promo code link.
        $data->code = clean_param(trim((string) $data->code), PARAM_ALPHANUMEXT);
        if (
            $data->code === ''
                || !$data->tickettypeid
                || $DB->record_exists('confcheckin_promocode', ['confcheckin' => $data->confcheckin, 'code' => $data->code])
        ) {
            return;
        }
        if ($data->maxuses !== null && (!ctype_digit((string) $data->maxuses) || (int) $data->maxuses < 1)) {
            // Not a valid limit: restore the code as used up (0 uses) rather than
            // unlimited, so the organiser has to set a real limit before it works.
            $data->maxuses = 0;
        }
        $data->timesused = max(0, (int) ($data->timesused ?? 0));
        $sponsor = \core_text::substr(trim(clean_param((string) ($data->sponsor ?? ''), PARAM_TEXT)), 0, 255);
        $data->sponsor = $sponsor === '' ? null : $sponsor;

        $newitemid = $DB->insert_record('confcheckin_promocode', $data);
        $this->set_mapping('confcheckin_promocode', $oldid, $newitemid);
    }

    /**
     * Restores a badge/ticket/receipt/certificate template.
     *
     * @param array|stdClass $data The parsed template element
     * @return void
     */
    protected function process_confcheckin_template($data) {
        global $DB;

        $data = (object) $data;
        $data->confcheckin = $this->get_new_parentid('confcheckin');

        // One template of each known type: a second would break the unique index and stop the restore.
        if (
            !in_array($data->templatetype ?? '', \mod_confcheckin\local\pdf_generator::VALID_TYPES, true)
            || $DB->record_exists('confcheckin_template', [
                'confcheckin' => $data->confcheckin, 'templatetype' => $data->templatetype,
            ])
        ) {
            return;
        }

        // The template editor is trusted (managetemplates carries RISK_XSS); a backup file
        // is not, so its HTML is cleaned like any other untrusted HTML (preflight 3a,
        // 2026-12-05). The default templates come through unchanged.
        $data->content = \mod_confcheckin\local\template_service::clean_html((string) ($data->content ?? ''));
        if (isset($data->presentationinfoformat)) {
            $data->presentationinfoformat = clean_text((string) $data->presentationinfoformat, FORMAT_HTML);
        }

        // A backup made before page sizes existed printed on A4 with 15 mm margins: keep
        // that. An unknown size or an out-of-range margin is brought back into range.
        $pagesize = (string) ($data->pagesize ?? '');
        $data->pagesize = $pagesize === '' ? 'a4' : $pagesize;
        if (!isset(\mod_confcheckin\local\pdf_generator::PAGE_SIZES[$data->pagesize])) {
            $data->pagesize = 'a4';
        }
        $data->pagemargin = isset($data->pagemargin) && $data->pagemargin !== ''
            ? \mod_confcheckin\local\pdf_generator::clamp_margin($data->pagesize, (int) $data->pagemargin)
            : ($pagesize === '' ? 15 : null);
        // A backup from before bleeds has none; an unknown bleed is none.
        $bleed = (int) ($data->bleed ?? 0);
        $data->bleed = in_array($bleed, \mod_confcheckin\local\pdf_generator::BLEEDS, true) ? $bleed : 0;

        $DB->insert_record('confcheckin_template', $data);
    }

    /**
     * Restores an issued ticket. tickettypeid/promocodeid are resolved via this
     * plugin's own mappings, set above (tickettypes/promocodes are always restored
     * before tickets -- see backup_confcheckin_stepslib.php's docblock). qrtoken is
     * deliberately regenerated, never carried over from the backup: it carries a
     * sitewide UNIQUE constraint (see install.xml), so restoring the identical value
     * would collide outright if the original course (or an earlier restore of the same
     * backup) still exists on the same site: and even where no collision would occur,
     * reusing the exact same secret would let a physically-printed badge from the
     * original ticket check in against the RESTORED copy's activity too, which a
     * restore should not do -- the restored ticket is a new, independent copy.
     * Records its own old-to-new id mapping, required by
     * process_confcheckin_checkin() to resolve its parent ticket via
     * get_new_parentid('confcheckin_ticket').
     *
     * @param array|stdClass $data The parsed ticket element
     * @return void
     */
    protected function process_confcheckin_ticket($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confcheckin = $this->get_new_parentid('confcheckin');
        $data->tickettypeid = $this->get_mappingid('confcheckin_tickettype', $data->tickettypeid);
        if (!empty($data->promocodeid)) {
            $data->promocodeid = $this->get_mappingid('confcheckin_promocode', $data->promocodeid) ?: null;
        }
        $data->userid = $this->get_mappingid('user', $data->userid);
        $data->qrtoken = \mod_confcheckin\local\ticket_service::generate_qrtoken();
        // A sponsor's guest ticket keeps its sponsor and giver when they are in the restore.
        $data->sponsorid = empty($data->sponsorid) ? null : ($this->get_mappingid('confcheckin_sponsor', $data->sponsorid) ?: null);
        $data->grantedby = empty($data->grantedby) ? null : ($this->get_mappingid('user', $data->grantedby) ?: null);
        // The door note as the scanner's web service cleans it: plain text, up to 255 characters.
        $data->note = self::clean_line($data->note ?? '') ?: null;
        // The origin is printed: only the ones the plugin writes.
        if (!in_array($data->origin ?? '', \mod_confcheckin\local\ticket_service::ORIGINS, true)) {
            $data->origin = 'free';
        }
        // The amount paid, checked as receipt_amount_form does; one that is not valid is left out, and
        // the receipt then prints the ticket type's price. The payment itself is never in a backup.
        $data->paymentid = null;
        $data->paidmanual = empty($data->paidmanual) ? 0 : 1;
        $amount = (string) ($data->paidamount ?? '');
        $currency = (string) ($data->paidcurrency ?? '');
        if (!\mod_confcheckin\local\receipt_service::amount_errors($amount, $currency)) {
            $data->paidamount = \mod_confcheckin\local\receipt_service::format_amount((float) confcheckin_parse_price($amount));
        } else {
            $data->paidamount = null;
            $data->paidcurrency = null;
            $data->paidmanual = 0;
        }

        $newitemid = $DB->insert_record('confcheckin_ticket', $data);
        $this->set_mapping('confcheckin_ticket', $oldid, $newitemid);
    }

    /**
     * Restores a sponsor; one whose ticket type is not in the backup is dropped.
     *
     * @param array|stdClass $data The parsed sponsor element
     * @return void
     */
    protected function process_confcheckin_sponsor($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $tickettypeid = $this->get_mappingid('confcheckin_tickettype', $data->tickettypeid);
        if (!$tickettypeid) {
            return;
        }
        $data->confcheckin = $this->get_new_parentid('confcheckin');
        $data->tickettypeid = $tickettypeid;
        // As sponsor_form: a plain-text name, and an allowance that is none or a whole number >= 0.
        $data->name = self::clean_line($data->name ?? '');
        $data->allowance = ($data->allowance ?? '') === '' ? null : max(0, (int) $data->allowance);
        $newitemid = $DB->insert_record('confcheckin_sponsor', $data);
        $this->set_mapping('confcheckin_sponsor', $oldid, $newitemid);
    }

    /**
     * Restores a sponsor's staff member, when both are in the restore.
     *
     * @param array|stdClass $data The parsed staffmember element
     * @return void
     */
    protected function process_confcheckin_sponsor_staff($data) {
        global $DB;

        $data = (object) $data;
        $sponsorid = $this->get_new_parentid('confcheckin_sponsor');
        $userid = $this->get_mappingid('user', $data->userid);
        $record = ['sponsorid' => $sponsorid, 'userid' => $userid];
        if ($sponsorid && $userid && !$DB->record_exists('confcheckin_sponsor_staff', $record)) {
            $DB->insert_record('confcheckin_sponsor_staff', (object) $record);
        }
    }

    /**
     * A one-line name or note as the forms clean it: plain text, trimmed, up to 255 characters.
     *
     * @param string|null $text The text from the backup
     * @return string
     */
    protected static function clean_line(?string $text): string {
        return \core_text::substr(trim(clean_param((string) $text, PARAM_TEXT)), 0, 255);
    }

    /** @var stdClass[] Check-ins of a backup made before checkpoints, made scans in after_execute(). */
    protected $legacycheckins = [];

    /**
     * Keeps a check-in of a backup made before checkpoints (2026-12-15): after_execute() makes
     * it an admission at the restored activity's attendance checkpoint, as the upgrade did.
     *
     * @param array|stdClass $data The parsed checkin element
     * @return void
     */
    protected function process_confcheckin_checkin($data) {
        $data = (object) $data;
        $this->legacycheckins[] = (object) [
            'ticketid'    => (int) $this->get_new_parentid('confcheckin_ticket'),
            'scannedby'   => (int) $this->get_mappingid('user', $data->scannedby),
            'timecreated' => (int) $data->timecreated,
        ];
    }

    /**
     * Restores a checkpoint.
     *
     * @param array|stdClass $data The parsed checkpoint element
     * @return void
     */
    protected function process_confcheckin_checkpoint($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confcheckin = $this->get_new_parentid('confcheckin');
        $data->name = self::clean_line($data->name ?? '');
        $data->mode = in_array($data->mode ?? '', \mod_confcheckin\local\checkpoint_service::MODES, true) ? $data->mode : 'once';
        $data->alltypes = empty($data->alltypes) ? 0 : 1;
        $data->countsforattendance = empty($data->countsforattendance) ? 0 : 1;
        $newitemid = $DB->insert_record('confcheckin_checkpoint', $data);
        $this->set_mapping('confcheckin_checkpoint', $oldid, $newitemid);
    }

    /**
     * Restores a ticket type a checkpoint admits; one whose type is not in the backup is dropped.
     *
     * @param array|stdClass $data The parsed checkpointtype element
     * @return void
     */
    protected function process_confcheckin_checkpoint_type($data) {
        global $DB;

        $data = (object) $data;
        $tickettypeid = $this->get_mappingid('confcheckin_tickettype', $data->tickettypeid);
        if (!$tickettypeid) {
            return;
        }
        $DB->insert_record('confcheckin_checkpoint_type', (object) [
            'checkpointid' => $this->get_new_parentid('confcheckin_checkpoint'),
            'tickettypeid' => $tickettypeid,
        ]);
    }

    /**
     * Restores a scan. A person, scanner or ticket not in the restore becomes 0.
     *
     * @param array|stdClass $data The parsed scan element
     * @return void
     */
    protected function process_confcheckin_scan($data) {
        global $DB;

        $data = (object) $data;
        // Only the outcomes the scanner writes; anything else in a crafted backup is dropped.
        if (!in_array($data->outcome ?? '', \mod_confcheckin\local\scan_service::OUTCOMES, true)) {
            return;
        }
        $data->confcheckin = $this->get_new_parentid('confcheckin');
        $data->checkpointid = $this->get_new_parentid('confcheckin_checkpoint');
        $data->userid = empty($data->userid) ? 0 : (int) $this->get_mappingid('user', $data->userid);
        $data->scannedby = empty($data->scannedby) ? 0 : (int) $this->get_mappingid('user', $data->scannedby);
        $data->ticketid = empty($data->ticketid) ? 0 : (int) $this->get_mappingid('confcheckin_ticket', $data->ticketid);
        $DB->insert_record('confcheckin_scan', $data);
    }

    /**
     * Holds a restored ticket type to the same rules tickettype_form enforces
     * (security audit 2026-10-28, F6), since a crafted or damaged backup can carry
     * values the form would refuse. Anything that cannot be repaired safely leaves
     * the type HIDDEN, so the organiser reviews it before anyone can buy it:
     * - an invalid or negative price becomes 0.00, hidden (never silently "free");
     * - an unknown currency becomes JPY (the column default), hidden;
     * - a fractional price in a zero-decimal currency is kept, hidden;
     * - a capacity that is not a whole number of at least 1 becomes 0 (sold out), hidden;
     * - a maxperuser that is not a whole number of at least 1 becomes 1 (the default).
     *
     * @param stdClass $data The tickettype record about to be inserted (changed in place)
     * @return void
     */
    public static function sanitise_restored_tickettype(stdClass $data): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

        $hide = false;

        $price = confcheckin_parse_price((string) ($data->price ?? ''));
        if ($price === false) {
            $data->price = '0.00';
            $price = 0.0;
            $hide = true;
        }

        $currency = strtoupper(trim((string) ($data->currency ?? '')));
        if (!preg_match('/^[A-Z]{3}$/', $currency) || !confcheckin_is_valid_currency($currency)) {
            $data->currency = 'JPY';
            $hide = true;
        } else {
            $data->currency = $currency;
        }

        if (confcheckin_is_zero_decimal_currency($data->currency) && floor($price) != $price) {
            $hide = true;
        }

        if (
            isset($data->capacity) && $data->capacity !== null
                && (!ctype_digit((string) $data->capacity) || (int) $data->capacity < 1)
        ) {
            $data->capacity = 0;
            $hide = true;
        }

        if ($data->maxperuser !== null && (!ctype_digit((string) $data->maxperuser) || (int) $data->maxperuser < 1)) {
            $data->maxperuser = 1;
        }

        // A backup from before 0.4.0 has none of these switches: the columns' defaults apply.
        foreach (\mod_confcheckin\local\documents::SWITCHES as $field) {
            if (isset($data->$field)) {
                $data->$field = empty($data->$field) ? 0 : 1;
            }
        }

        if ($hide) {
            $data->visible = 0;
        }
    }

    /**
     * Restores files attached to the confcheckin intro, and ticket type marker images.
     *
     * @return void
     */
    protected function after_execute() {
        $this->add_related_files('mod_confcheckin', 'intro', null);
        // Marker images, itemid remapped through the ticket type mapping set in
        // process_confcheckin_tickettype() (MoodleMoot 2027 spec item 4).
        $this->add_related_files('mod_confcheckin', 'marker', 'confcheckin_tickettype');

        $this->remap_template_ticket_symbols();

        // Passes are never in a backup: every restored ticket holder gets one with a fresh
        // token, so badges printed for the original activity do not scan in this copy
        // (owner, 2026-12-15).
        \mod_confcheckin\local\pass_service::ensure_for_ticket_holders((int) $this->task->get_activityid());

        $this->restore_legacy_checkins();
    }

    /**
     * A backup made before checkpoints has none: give the activity its default checkpoint and
     * make its check-ins admissions there, as the 2026121502 upgrade did.
     *
     * @return void
     */
    protected function restore_legacy_checkins(): void {
        global $DB;

        $confcheckinid = (int) $this->task->get_activityid();
        if ($DB->record_exists('confcheckin_checkpoint', ['confcheckin' => $confcheckinid])) {
            return;
        }
        $checkpoint = \mod_confcheckin\local\checkpoint_service::create_default($confcheckinid);
        foreach ($this->legacycheckins as $checkin) {
            $userid = (int) $DB->get_field('confcheckin_ticket', 'userid', ['id' => $checkin->ticketid]);
            if (!$userid) {
                continue;
            }
            \mod_confcheckin\local\scan_service::record(
                $confcheckinid,
                $checkpoint,
                $userid,
                $checkin->ticketid,
                $checkin->scannedby,
                'admitted',
                $checkin->timecreated
            );
        }
    }

    /**
     * Rewrites the ticket type id in every ticket_symbol_<id> placeholder of this
     * activity's restored templates to the restored ticket type's id (bug, 2026-12-14):
     * the placeholder carries the id (marker::placeholder_name()), and restore gives
     * every ticket type a new one, so left alone the markers printed nothing. Runs here,
     * when every ticket type of this activity has its mapping. One pass, so an old id
     * that equals another type's new id is never rewritten twice. An id with no mapping
     * (a type not in the backup) is left as it was: it prints nothing, as before.
     *
     * @return void
     */
    protected function remap_template_ticket_symbols(): void {
        global $DB;

        $confcheckinid = $this->task->get_activityid();
        // No \b: a site's delimiter may itself be word characters (placeholder::DELIMITER_PATTERN).
        $pattern = '/(' . preg_quote(\mod_confcheckin\local\marker::PLACEHOLDER_PREFIX, '/') . ')(\d+)/';
        $templates = $DB->get_records('confcheckin_template', ['confcheckin' => $confcheckinid], 'id', 'id, content');
        foreach ($templates as $template) {
            $content = (string) $template->content;
            $remapped = preg_replace_callback($pattern, function (array $matches): string {
                $newid = $this->get_mappingid('confcheckin_tickettype', (int) $matches[2]);
                return $matches[1] . ($newid ? (int) $newid : $matches[2]);
            }, $content);
            if ($remapped !== null && $remapped !== $content) {
                $DB->set_field('confcheckin_template', 'content', $remapped, ['id' => $template->id]);
            }
        }
    }

    /**
     * Fixes up every cross-activity/course-level reference now that ALL activities in
     * this course restore have completed their main structure step (see this class's
     * docblock for why this can only safely happen here), and recomputes each ticket
     * type's soldcount from the actually-restored confcheckin_ticket rows (it must not
     * simply carry over the backed-up value, which would overstate usage whenever
     * 'userinfo' was off and no ticket rows travelled at all).
     *
     * @return void
     */
    protected function after_restore() {
        global $DB;

        $confcheckinid = $this->task->get_activityid();

        $confcheckin = $DB->get_record('confcheckin', ['id' => $confcheckinid], '*', MUST_EXIST);
        if ($confcheckin->confprogramcmid !== null) {
            $newcmid = $this->get_mappingid('course_module', $confcheckin->confprogramcmid);
            // Null (this column is nullable, unlike the sibling plugins' equivalent
            // required links) when the linked mod_confprogram instance wasn't included
            // in this backup/restore -- a confcheckin instance with no link simply has
            // no usable presenteronly ticket types, a real, already-supported state (see
            // classes/local/eligibility.php's docblock), not a broken one.
            $DB->set_field('confcheckin', 'confprogramcmid', $newcmid ?: null, ['id' => $confcheckinid]);
        }

        // Keep the payment account only when it is the same site's account and this
        // course can use it (system or a parent category of the target course);
        // otherwise clear it so the organiser picks one again (security audit
        // 2026-10-28, F2). An id from another site names an unrelated account here.
        if (!empty($confcheckin->paymentaccountid)) {
            $keep = $this->task->is_samesite()
                && \mod_confcheckin\payment\service_provider::is_account_usable_in_context(
                    (int) $confcheckin->paymentaccountid,
                    \context_course::instance($this->get_courseid())
                );
            if (!$keep) {
                $DB->set_field('confcheckin', 'paymentaccountid', null, ['id' => $confcheckinid]);
            }
        }

        $tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckinid]);
        foreach ($tickettypes as $tickettype) {
            foreach ($DB->get_records('confcheckin_autogrant', ['tickettypeid' => $tickettype->id]) as $source) {
                $field = $source->groupid ? 'groupid' : 'enrolid';
                $newid = $this->get_mappingid($source->groupid ? 'group' : 'enrol', $source->$field);
                if ($newid) {
                    $DB->set_field('confcheckin_autogrant', $field, $newid, ['id' => $source->id]);
                } else {
                    $DB->delete_records('confcheckin_autogrant', ['id' => $source->id]);
                }
            }
            foreach (['eligibilitygroupid', 'eligibilityenrolid', 'addtogroupid'] as $field) {
                if (empty($tickettype->$field)) {
                    continue;
                }
                $mappingname = in_array($field, ['eligibilitygroupid', 'addtogroupid'], true) ? 'group' : 'enrol';
                $newid = $this->get_mappingid($mappingname, $tickettype->$field);
                $DB->set_field('confcheckin_tickettype', $field, $newid ?: null, ['id' => $tickettype->id]);
                if (!$newid && $field !== 'addtogroupid') {
                    // Restored without the group or enrolment method that says who can get it: hidden
                    // until an organiser has looked, not open to everybody.
                    $DB->set_field('confcheckin_tickettype', 'visible', 0, ['id' => $tickettype->id]);
                }
            }

            $soldcount = $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettype->id]);
            $DB->set_field('confcheckin_tickettype', 'soldcount', $soldcount, ['id' => $tickettype->id]);
        }
    }
}
