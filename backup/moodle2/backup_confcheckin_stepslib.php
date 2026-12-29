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
 * Defines the backup structure for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines the complete confcheckin structure for backup, with file annotations.
 *
 * Instance CONFIGURATION (ticket types, promo codes, badge/ticket/receipt/certificate
 * templates) is always included, regardless of the 'userinfo' setting. Issued tickets
 * and their check-ins are user data and only included when 'userinfo' is on.
 *
 * confprogramcmid (nullable) is a cross-activity reference into a sibling
 * mod_confprogram instance; tickettype.groupid/enrolid/eligibilitygroupid/
 * eligibilityenrolid reference course-level groups/enrolment methods -- see
 * restore_confcheckin_stepslib.php's docblock for why all of these are resolved in
 * after_restore(), not here or in restore's own process_*() methods. paymentaccountid
 * (a core_payment account id) is NOT remapped -- core_payment accounts live in the
 * system or a category context, outside any course backup. The restore step keeps
 * the id only on a same-site restore into a course that can use that account, and
 * clears it otherwise (security audit 2026-10-28, F2).
 *
 * No persistent file storage exists for generated badge/ticket/receipt/certificate
 * PDFs (see pdf_generator.php -- they are rendered on demand, never saved), so this
 * plugin has nothing to annotate/back up there; only the standard intro file area
 * applies, plus each ticket type's marker image (file area 'marker', itemid = the
 * ticket type id, instance configuration like the type itself). Template content
 * keeps its images inside its own HTML (template_service.php) -- no file area to annotate either.
 * A paid ticket carries the amount paid, not its payment id: payments are not in a backup.
 */
class backup_confcheckin_activity_structure_step extends backup_activity_structure_step {
    /**
     * Defines the confcheckin activity structure for backup.
     *
     * @return backup_nested_element The root element, wrapped into standard activity structure
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $confcheckin = new backup_nested_element('confcheckin', ['id'], [
            'name', 'intro', 'introformat', 'confprogramcmid', 'paymentaccountid', 'walkincertificate',
            'salesopen', 'badgeopen', 'ticketopen', 'receiptopen', 'certificateopen',
            'timecreated', 'timemodified',
        ]);

        $categories = new backup_nested_element('categories');
        $category = new backup_nested_element('category', ['id'], ['name', 'maxperuser', 'isconference']);

        $tickettypes = new backup_nested_element('tickettypes');
        $tickettype = new backup_nested_element('tickettype', ['id'], [
            'name', 'price', 'currency', 'capacity', 'maxperuser', 'presenteronly', 'validfrom',
            'validto', 'sortorder', 'visible', 'soldcount',
            'eligibilitygroupid', 'eligibilityenrolid', 'addtogroupid', 'markertext', 'showavailability',
            'description', 'showprice', 'showleft', 'showmaxperuser',
            'categoryid', 'issuable', 'givesbadge', 'givesticket', 'givesreceipt', 'givescertificate',
            'timecreated', 'timemodified',
        ]);

        $autogrants = new backup_nested_element('autogrants');
        $autogrant = new backup_nested_element('autogrant', ['id'], ['groupid', 'enrolid']);

        $promocodes = new backup_nested_element('promocodes');
        $promocode = new backup_nested_element('promocode', ['id'], [
            'code', 'tickettypeid', 'sponsor', 'maxuses', 'timesused', 'timeexpires', 'timecreated',
        ]);

        $templates = new backup_nested_element('templates');
        $template = new backup_nested_element('template', ['id'], [
            'templatetype', 'content', 'contentformat', 'presentationinfoformat', 'pagesize', 'pagemargin',
            'bleed', 'timecreated', 'timemodified',
        ]);

        $tickets = new backup_nested_element('tickets');
        $ticket = new backup_nested_element('ticket', ['id'], [
            'tickettypeid', 'userid', 'origin', 'promocodeid', 'qrtoken', 'note', 'sponsorid', 'grantedby',
            'paidamount', 'paidcurrency', 'paidmanual',
            'timecreated', 'timemodified',
        ]);

        // Sponsors are configuration, always backed up; their staff with user info (2026-12-15).
        // Before the tickets, so a guest ticket's sponsorid maps on restore.
        $sponsors = new backup_nested_element('sponsors');
        $sponsor = new backup_nested_element('sponsor', ['id'], [
            'name', 'tickettypeid', 'allowance', 'timecreated', 'timemodified',
        ]);
        $sponsorstaff = new backup_nested_element('sponsorstaff');
        $staffmember = new backup_nested_element('staffmember', ['id'], ['userid']);

        // Checkpoints and their ticket types are configuration, always backed up; the scans
        // with user info (2026-12-15). The old per-ticket check-ins are not backed up any more:
        // they became scans in the 2026121502 upgrade. Passes are never backed up: a restore
        // makes fresh ones (restore step after_execute()).
        $checkpoints = new backup_nested_element('checkpoints');
        $checkpoint = new backup_nested_element('checkpoint', ['id'], [
            'name', 'sortorder', 'mode', 'alltypes', 'countsforattendance', 'timecreated', 'timemodified',
        ]);
        $checkpointtypes = new backup_nested_element('checkpointtypes');
        $checkpointtype = new backup_nested_element('checkpointtype', ['id'], ['tickettypeid']);
        $scans = new backup_nested_element('scans');
        $scan = new backup_nested_element('scan', ['id'], [
            'userid', 'ticketid', 'scannedby', 'outcome', 'day', 'timecreated',
        ]);

        // Build the tree. Ticket types come before promocodes/tickets -- both reference
        // tickettypeid, and restore must have already mapped this plugin's own
        // 'confcheckin_tickettype' ids by the time those siblings are processed.
        // Categories come before the ticket types, which name one.
        $confcheckin->add_child($categories);
        $categories->add_child($category);

        $confcheckin->add_child($tickettypes);
        $tickettypes->add_child($tickettype);
        $tickettype->add_child($autogrants);
        $autogrants->add_child($autogrant);

        $confcheckin->add_child($promocodes);
        $promocodes->add_child($promocode);

        $confcheckin->add_child($templates);
        $templates->add_child($template);

        $confcheckin->add_child($sponsors);
        $sponsors->add_child($sponsor);
        $sponsor->add_child($sponsorstaff);
        $sponsorstaff->add_child($staffmember);

        $confcheckin->add_child($tickets);
        $tickets->add_child($ticket);

        // After the tickets: a scan maps its ticket id, a checkpoint type its ticket type id.
        $confcheckin->add_child($checkpoints);
        $checkpoints->add_child($checkpoint);
        $checkpoint->add_child($checkpointtypes);
        $checkpointtypes->add_child($checkpointtype);
        $checkpoint->add_child($scans);
        $scans->add_child($scan);

        // Define sources.
        $confcheckin->set_source_table('confcheckin', ['id' => backup::VAR_ACTIVITYID]);
        $category->set_source_table('confcheckin_category', ['confcheckin' => backup::VAR_PARENTID], 'id ASC');
        $tickettype->set_source_table(
            'confcheckin_tickettype',
            ['confcheckin' => backup::VAR_PARENTID],
            'sortorder ASC'
        );
        $autogrant->set_source_table('confcheckin_autogrant', ['tickettypeid' => backup::VAR_PARENTID], 'id ASC');
        $promocode->set_source_table('confcheckin_promocode', ['confcheckin' => backup::VAR_PARENTID]);
        $template->set_source_table('confcheckin_template', ['confcheckin' => backup::VAR_PARENTID]);
        $checkpoint->set_source_table('confcheckin_checkpoint', ['confcheckin' => backup::VAR_PARENTID], 'sortorder ASC');
        $sponsor->set_source_table('confcheckin_sponsor', ['confcheckin' => backup::VAR_PARENTID], 'id ASC');
        $checkpointtype->set_source_table('confcheckin_checkpoint_type', ['checkpointid' => backup::VAR_PARENTID]);

        // The rest only happen if we are including user info.
        if ($userinfo) {
            $ticket->set_source_table('confcheckin_ticket', ['confcheckin' => backup::VAR_PARENTID]);
            $scan->set_source_table('confcheckin_scan', ['checkpointid' => backup::VAR_PARENTID], 'id ASC');
            $staffmember->set_source_table('confcheckin_sponsor_staff', ['sponsorid' => backup::VAR_PARENTID]);
        }

        // Define id annotations.
        $ticket->annotate_ids('user', 'userid');
        $scan->annotate_ids('user', 'userid');
        $scan->annotate_ids('user', 'scannedby');
        $staffmember->annotate_ids('user', 'userid');
        $ticket->annotate_ids('user', 'grantedby');
        // The groups a ticket type grants from, is limited to or adds holders to: a backup of
        // the activity alone (not the whole course) then carries them, and restore maps or
        // recreates them (bug, 2026-12-14: an activity backup restored with every group
        // cleared). A whole-course backup carries all groups anyway.
        $autogrant->annotate_ids('group', 'groupid');
        $tickettype->annotate_ids('group', 'eligibilitygroupid');
        $tickettype->annotate_ids('group', 'addtogroupid');

        // Define file annotations.
        $confcheckin->annotate_files('mod_confcheckin', 'intro', null);
        // Ticket type marker images (MoodleMoot 2027 spec item 4), itemid = ticket type id.
        $tickettype->annotate_files('mod_confcheckin', 'marker', 'id');

        // Return the root element, wrapped into standard activity structure.
        return $this->prepare_activity_structure($confcheckin);
    }
}
