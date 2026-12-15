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
 * Check-in report for mod_confcheckin (user request, 2026-07-08), gated on
 * mod/confcheckin:viewreport (editingteacher/manager only, per
 * db/access.php).
 *
 * Lists every user ENROLLED IN THE COURSE, not just ticket holders -- this is
 * deliberate: a plain "ticket holders and their check-in status" report could
 * only ever show people who already have a ticket, but the request was
 * specifically to also surface people who have NOT checked in, which includes
 * both "has a ticket but hasn't shown up yet" and "no ticket at all". Starting
 * from the full enrolled-user list is what makes both of those visible in one
 * place, alongside who's already checked in and when.
 *
 * Two enhancements added the same day, both user-requested:
 * - Sortable columns. First client-side (amd/src/report_table.js); since 2026-12-05
 *   (owner: every table sortable, the sort kept the core way) a core flexible_table
 *   sorted in PHP, classes/table/report_table.php: the rows combine
 *   get_enrolled_users() with a separate ticket/check-in query, not one SQL result a
 *   table_sql could order, and course-sized lists need no paging.
 * - A manual check-in/remove-check-in toggle, gated separately on
 *   mod/confcheckin:scancheckin (the same capability the QR scanner itself
 *   requires -- viewing the report and recording a check-in are different
 *   actions, even though today's archetype defaults happen to grant both to
 *   the same roles). Implemented as a plain GET link + sesskey + redirect,
 *   the exact pattern orphanedtickets.php's own revoke-ticket action already
 *   uses, rather than introducing a new AJAX external function/web service
 *   for a single button. Only ever acts on a ticket a report row already
 *   shows (re-scoped to this instance below before use, same as every other
 *   caller-supplied id in this project -- see RELATIONS.md), never issues a
 *   new ticket: a user with no ticket at all has nothing here for the toggle
 *   to act on, and the button does not appear for them. A user holding more
 *   than one ticket (a rare edge case -- see get_tickets_by_user()'s own
 *   docblock) has the toggle act on their earliest-issued ticket only; the
 *   report's own aggregated Checked in/Check-in time columns still correctly
 *   reflect ALL of their tickets either way.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\checkin_service;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\pass_service;
use mod_confcheckin\table\report_table;

$id = required_param('id', PARAM_INT);
$toggleticketid = optional_param('togglecheckin', 0, PARAM_INT);
$targetstate = optional_param('checkedin', 0, PARAM_BOOL);
$reissueuserid = optional_param('reissuepass', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_viewreport($id);

$pageurl = new moodle_url('/mod/confcheckin/report.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('checkinreport', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$cantogglecheckin = has_capability('mod/confcheckin:scancheckin', $context);
// Reissuing a pass (a lost or photographed badge) is for the people who manage the tickets.
$canreissue = has_capability('mod/confcheckin:managetickettypes', $context);

// Group mode (security audit 2026-10-28, F7): in separate groups, a viewer without
// moodle/site:accessallgroups sees (and can toggle) only the members of their own
// group(s), as in core reports. The default viewers (editing teachers, managers)
// hold accessallgroups, so for them nothing changes.
$groupmode = groups_get_activity_groupmode($cm);
$currentgroup = groups_get_activity_group($cm, true);
$grouprestricted = $groupmode == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $context);

if ($toggleticketid) {
    require_capability('mod/confcheckin:scancheckin', $context);
    require_sesskey();

    // Re-scope the caller-supplied ticket id to THIS instance before acting on it
    // -- see this file's own docblock/RELATIONS.md for why every id-taking entry
    // point in this project does this.
    $ticket = $DB->get_record('confcheckin_ticket', ['id' => $toggleticketid, 'confcheckin' => $confcheckin->id]);
    // The group rule the scanner and the badge downloads share (instance_helper::can_access_holder()).
    if (!$ticket || !instance_helper::can_access_holder($cm, $context, (int) $ticket->userid, (int) $USER->id)) {
        throw new \moodle_exception('error:invalidticket', 'confcheckin');
    }

    checkin_service::set_checkin((int) $ticket->id, $targetstate, (int) $USER->id);
    redirect($pageurl);
}

if ($reissueuserid) {
    require_capability('mod/confcheckin:managetickettypes', $context);
    // Bound to this instance: the pass of this user in THIS activity, and in the viewer's groups.
    $pass = $DB->get_record('confcheckin_pass', ['confcheckin' => $confcheckin->id, 'userid' => $reissueuserid]);
    if (!$pass || !instance_helper::can_access_holder($cm, $context, (int) $pass->userid, (int) $USER->id)) {
        throw new \moodle_exception('error:invalidticket', 'confcheckin');
    }
    $holder = core_user::get_user((int) $pass->userid, '*', MUST_EXIST);
    if (!$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('reissuepassconfirm', 'confcheckin', s(fullname($holder))),
            new moodle_url($pageurl, ['reissuepass' => $pass->userid, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    pass_service::reissue((int) $confcheckin->id, (int) $pass->userid);
    redirect(
        $pageurl,
        get_string('passreissued', 'confcheckin', s(fullname($holder))),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// The activity name is already shown by core's page/activity header (see view.php).
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('checkinreport', 'confcheckin'), $PAGE->activityheader->get_heading_level());
echo html_writer::tag('p', get_string('checkinreport_help', 'confcheckin'));

groups_print_activity_menu($cm, $pageurl);

if ($grouprestricted && !$currentgroup) {
    echo $OUTPUT->notification(get_string('notingroup'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$coursecontext = context_course::instance($course->id);
// With onlyactive => true, a suspended enrolment shouldn't appear as "hasn't checked
// in yet" alongside people who are actually expected to attend. Only id, name
// fields and email are selected -- u.* fetched every column of every enrolled
// user into memory, a multi-MB page on conference-sized open courses
// (FABLE.md review, 2026-07-09).
$reportfields = 'u.id, u.email, u.' . implode(', u.', \core_user\fields::for_name()->get_required_fields());
$enrolledusers = get_enrolled_users(
    $coursecontext,
    '',
    $currentgroup ?: 0,
    $reportfields,
    'u.lastname, u.firstname',
    0,
    0,
    true
);

$ticketsbyuser = checkin_service::get_tickets_by_user((int) $confcheckin->id);

if (!$enrolledusers) {
    echo $OUTPUT->notification(get_string('noenrolledusers', 'confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Sortable by every data column, server-side and kept as the user's preference
// (owner, 2026-12-05): see classes/table/report_table.php.
$table = new report_table($pageurl, (int) $course->id, $cantogglecheckin || $canreissue);
$passholders = $canreissue
    ? array_flip($DB->get_fieldset_select('confcheckin_pass', 'userid', 'confcheckin = ?', [$confcheckin->id]))
    : [];
$table->setup();

foreach ($enrolledusers as $user) {
    $tickets = $ticketsbyuser[(int) $user->id] ?? [];

    $togglehtml = '';
    if ($cantogglecheckin && $tickets) {
        // Earliest-issued ticket first (get_tickets_by_user() orders by userid
        // then ticket type, not ticket id -- re-sort here so "the ticket the
        // toggle acts on" is well-defined and stable) -- see this file's own
        // docblock for why a multi-ticket holder's toggle targets only this one.
        $ticketsbyid = $tickets;
        usort($ticketsbyid, fn($a, $b) => $a->id <=> $b->id);
        $primaryticket = $ticketsbyid[0];
        $primarycheckedin = $primaryticket->checkedintime !== null;

        $togglelabel = $primarycheckedin
            ? get_string('removecheckin', 'confcheckin')
            : get_string('checkin', 'confcheckin');
        $toggleurl = new moodle_url($pageurl, [
            'togglecheckin' => $primaryticket->id,
            'checkedin'     => $primarycheckedin ? 0 : 1,
            'sesskey'       => sesskey(),
        ]);
        $toggleclass = 'btn btn-sm ' . ($primarycheckedin ? 'btn-outline-danger' : 'btn-outline-success');
        $togglehtml = html_writer::link($toggleurl, $togglelabel, ['class' => $toggleclass]);
    }

    if ($canreissue && isset($passholders[$user->id])) {
        $reissueurl = new moodle_url($pageurl, ['reissuepass' => $user->id]);
        $togglehtml .= ' ' . html_writer::link($reissueurl, get_string('reissuepass', 'confcheckin'), [
            'class' => 'btn btn-sm btn-outline-secondary',
        ]);
    }

    $table->add_user($user, $tickets, $togglehtml);
}

$table->print_table();

echo $OUTPUT->footer();
