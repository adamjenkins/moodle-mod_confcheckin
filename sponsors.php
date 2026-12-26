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
 * Sponsors of a check-in activity (owner, 2026-12-15), for whoever manages ticket types: each
 * sponsor's name, the ticket type it gives its guests, how many it may give, and its staff, who
 * give them on sponsor.php. Below, every guest ticket given, with an Undo at any time; this list
 * is for organisers only, never for sponsors (owner: "we don't give lists to sponsors, ever").
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\sponsor_form;
use mod_confcheckin\local\conference_ticket;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\sponsor_grant;
use mod_confcheckin\table\sponsorgrants_table;
use mod_confcheckin\table\sponsors_table;

$id = required_param('id', PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);
$deleteid = optional_param('delete', 0, PARAM_INT);
$undoid = optional_param('undo', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_manage($id);
$confcheckinid = (int) $confcheckin->id;

$pageurl = new moodle_url('/mod/confcheckin/sponsors.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('managesponsors', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

if ($deleteid) {
    require_sesskey();
    $sponsor = sponsor_grant::get_in_instance($confcheckinid, $deleteid);
    if (!$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmdeletesponsor', 'confcheckin', format_string($sponsor->name, true, ['context' => $context])),
            new moodle_url($pageurl, ['delete' => $sponsor->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    // The guest tickets already given stay; they just no longer name the sponsor.
    $DB->set_field('confcheckin_ticket', 'sponsorid', null, ['sponsorid' => $sponsor->id, 'confcheckin' => $confcheckinid]);
    $DB->delete_records('confcheckin_sponsor_staff', ['sponsorid' => $sponsor->id]);
    $DB->delete_records('confcheckin_sponsor', ['id' => $sponsor->id]);
    redirect($pageurl, get_string('sponsordeleted', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($undoid) {
    // An organiser takes back a guest ticket at any time: bound to this activity, a sponsor and
    // the organiser's groups.
    $ticket = sponsor_grant::guest_ticket_for_organiser($cm, $context, $confcheckinid, $undoid, (int) $USER->id);
    $holder = core_user::get_user((int) $ticket->userid, '*', MUST_EXIST);
    if (!$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string(
                // Undoing deletes the guest's entry with the ticket: say so when they are in.
                sponsor_grant::let_in_with((int) $ticket->id) ? 'sponsor:undoconfirmin' : 'sponsor:undoconfirm',
                'confcheckin',
                s(fullname($holder))
            ),
            new moodle_url($pageurl, ['undo' => $ticket->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    $issued = conference_ticket::revoke($ticket);
    $message = trim(get_string('sponsor:undone', 'confcheckin') . ' ' . conference_ticket::granted_message($issued));
    redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$tickettypeoptions = array_map(
    fn($type) => format_string($type->name, true, ['context' => $context]),
    $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckinid], 'sortorder, id')
);
$staffoptions = sponsor_grant::staff_options((int) $course->id);

$editsponsor = $editid ? sponsor_grant::get_in_instance($confcheckinid, $editid) : null;
$form = new sponsor_form(
    new moodle_url($pageurl, $editid ? ['edit' => $editid] : []),
    ['tickettypeoptions' => $tickettypeoptions, 'staffoptions' => $staffoptions, 'editing' => (bool) $editsponsor]
);
if ($editsponsor) {
    $form->set_data((object) [
        'sponsorid'    => $editsponsor->id,
        'name'         => $editsponsor->name,
        'tickettypeid' => $editsponsor->tickettypeid,
        'allowance'    => $editsponsor->allowance,
        'staff'        => $DB->get_fieldset_select('confcheckin_sponsor_staff', 'userid', 'sponsorid = ?', [$editsponsor->id]),
    ]);
}

if ($form->is_cancelled()) {
    redirect($pageurl);
} else if ($data = $form->get_data()) {
    $now = time();
    $allowance = trim((string) $data->allowance);
    $record = (object) [
        'confcheckin'  => $confcheckinid,
        'name'         => core_text::substr(trim($data->name), 0, 255),
        'tickettypeid' => instance_helper::require_tickettype_in_instance($confcheckinid, (int) $data->tickettypeid)->id,
        'allowance'    => $allowance === '' ? null : (int) $allowance,
        'timemodified' => $now,
    ];
    $transaction = $DB->start_delegated_transaction();
    if ($editsponsor) {
        $record->id = $editsponsor->id;
        $DB->update_record('confcheckin_sponsor', $record);
    } else {
        $record->timecreated = $now;
        $record->id = $DB->insert_record('confcheckin_sponsor', $record);
    }
    $DB->delete_records('confcheckin_sponsor_staff', ['sponsorid' => $record->id]);
    foreach (array_unique(array_map('intval', (array) ($data->staff ?? []))) as $userid) {
        // Only enrolled users of this course (the form's own list).
        if (isset($staffoptions[$userid])) {
            $DB->insert_record('confcheckin_sponsor_staff', (object) ['sponsorid' => $record->id, 'userid' => $userid]);
        }
    }
    $transaction->allow_commit();
    redirect($pageurl, get_string('sponsorsaved', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managesponsors', 'confcheckin'), $PAGE->activityheader->get_heading_level());
$sponsorpage = new moodle_url('/mod/confcheckin/sponsor.php', ['id' => $cm->id]);
echo html_writer::tag('p', get_string('managesponsors_help', 'confcheckin', $sponsorpage->out(false)));

$sponsors = $DB->get_records('confcheckin_sponsor', ['confcheckin' => $confcheckinid], 'name, id');
$given = $DB->get_records_sql_menu(
    'SELECT sponsorid, COUNT(1) FROM {confcheckin_ticket} WHERE confcheckin = ? AND sponsorid IS NOT NULL GROUP BY sponsorid',
    [$confcheckinid]
);
$table = new sponsors_table($pageurl);
$table->setup();
foreach ($sponsors as $sponsor) {
    $staffnames = [];
    foreach ($DB->get_fieldset_select('confcheckin_sponsor_staff', 'userid', 'sponsorid = ?', [$sponsor->id]) as $userid) {
        $user = core_user::get_user((int) $userid);
        if ($user) {
            $staffnames[] = s(fullname($user));
        }
    }
    $count = (int) ($given[$sponsor->id] ?? 0);
    $table->add_sponsor($sponsor, $count, [
        'name'       => format_string($sponsor->name, true, ['context' => $context]),
        'tickettype' => $tickettypeoptions[$sponsor->tickettypeid] ?? '-',
        'given'      => $count,
        'allowance'  => sponsors_table::limit(null, $sponsor->allowance),
        'staff'      => $staffnames ? implode(', ', $staffnames) : '-',
        'actions'    => $OUTPUT->action_icon(
            new moodle_url($pageurl, ['edit' => $sponsor->id]),
            new pix_icon('t/edit', get_string('edit'))
        ) . $OUTPUT->action_icon(
            new moodle_url($pageurl, ['delete' => $sponsor->id, 'sesskey' => sesskey()]),
            new pix_icon('t/delete', get_string('delete'))
        ),
    ]);
}
$table->print_table();

echo $OUTPUT->heading(
    get_string($editsponsor ? 'editsponsor' : 'addsponsor', 'confcheckin'),
    $PAGE->activityheader->get_heading_level() + 1
);
$form->display();

// Every guest ticket given: organisers only (this page needs managetickettypes).
echo $OUTPUT->heading(get_string('sponsorgrants', 'confcheckin'), $PAGE->activityheader->get_heading_level() + 1);
$grants = $DB->get_records_select(
    'confcheckin_ticket',
    'confcheckin = ? AND sponsorid IS NOT NULL',
    [$confcheckinid],
    'timecreated DESC, id DESC'
);
if ($grants) {
    $grantstable = new sponsorgrants_table($pageurl);
    $grantstable->setup();
    foreach ($grants as $grant) {
        $user = core_user::get_user((int) $grant->userid);
        if (!$user || !instance_helper::can_access_holder($cm, $context, (int) $user->id, (int) $USER->id)) {
            continue;
        }
        $giver = $grant->grantedby ? core_user::get_user((int) $grant->grantedby) : null;
        $grantstable->add_grant($user, (int) $grant->timecreated, [
            'fullname'  => s(fullname($user)),
            'sponsor'   => isset($sponsors[$grant->sponsorid])
                ? format_string($sponsors[$grant->sponsorid]->name, true, ['context' => $context])
                : '-',
            'grantedby' => $giver ? s(fullname($giver)) : '-',
            'time'      => userdate((int) $grant->timecreated),
            'actions'   => html_writer::link(
                new moodle_url($pageurl, ['undo' => $grant->id]),
                get_string('undo', 'confcheckin'),
                ['class' => 'btn btn-outline-secondary btn-sm']
            ),
        ]);
    }
    $grantstable->print_table();
} else {
    echo html_writer::tag('p', get_string('sponsor:nogrants', 'confcheckin'));
}

echo $OUTPUT->footer();
