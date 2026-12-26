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
 * Tickets and check-in, the organiser's report (mod/confcheckin:viewreport): how many tickets of
 * each type were issued and how people got them, and everyone with their tickets and whether they
 * have checked in to the conference. Until 0.4.0 it was the check-in report.
 *
 * The list has every active participant of the course, those without a ticket too, so that it also
 * shows who is missing. A ticket holder who is no longer an active participant is listed as such,
 * unless the page shows one group only. Filters: ticket type (or no ticket), how the ticket was
 * obtained, and checked in or not.
 *
 * Check in / Remove check-in (mod/confcheckin:scancheckin, as the scanner) records the check-in to
 * the conference, so it is offered only for a ticket that a checkpoint counting for attendance
 * takes. A dinner ticket is checked in at the dinner's own checkpoint (owner, 2026-12-26).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\checkin_service;
use mod_confcheckin\local\conference_ticket;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\pass_service;
use mod_confcheckin\local\scan_service;
use mod_confcheckin\local\ticket_report;
use mod_confcheckin\local\ticket_service;
use mod_confcheckin\table\report_table;
use mod_confcheckin\table\ticketsummary_table;

$id = required_param('id', PARAM_INT);
$toggleticketid = optional_param('togglecheckin', 0, PARAM_INT);
$targetstate = optional_param('checkedin', 0, PARAM_BOOL);
$reissueuserid = optional_param('reissuepass', 0, PARAM_INT);
$revokeid = optional_param('revoke', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$tickettypeid = optional_param('tickettype', 0, PARAM_INT);
$origin = optional_param('origin', '', PARAM_ALPHA);
$status = optional_param('status', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_viewreport($id);

if ($tickettypeid && !in_array($tickettypeid, [ticket_report::NO_TICKET, ticket_report::SEVERAL], true)) {
    instance_helper::require_tickettype_in_instance((int) $confcheckin->id, $tickettypeid);
}
$origin = in_array($origin, ticket_service::ORIGINS, true) ? $origin : '';
$status = in_array($status, ticket_report::STATUSES, true) ? $status : '';

// The filters stay in every link of the page: sorting, checking in, the group menu.
$baseurl = new moodle_url('/mod/confcheckin/report.php', ['id' => $cm->id]);
$filters = array_filter(['tickettype' => $tickettypeid, 'origin' => $origin, 'status' => $status]);
$pageurl = new moodle_url($baseurl, $filters);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('ticketreport', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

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

if ($revokeid) {
    // Someone got the wrong ticket: the organiser takes it back, then they can get the right one.
    require_capability('mod/confcheckin:managetickettypes', $context);
    $ticket = $DB->get_record('confcheckin_ticket', ['id' => $revokeid, 'confcheckin' => $confcheckin->id]);
    if (!$ticket || !instance_helper::can_access_holder($cm, $context, (int) $ticket->userid, (int) $USER->id)) {
        throw new \moodle_exception('error:invalidticket', 'confcheckin');
    }
    if (!$confirm) {
        $holder = core_user::get_user((int) $ticket->userid, '*', MUST_EXIST);
        $typename = $DB->get_field('confcheckin_tickettype', 'name', ['id' => $ticket->tickettypeid]);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmrevoketype', 'confcheckin', (object) [
                'name' => s(fullname($holder)),
                'type' => format_string($typename),
            ]) . ($ticket->origin === 'purchase' ? ' ' . get_string('confirmrevokepaid', 'confcheckin') : '')
                . ($ticket->origin === 'promo' ? ' ' . get_string('confirmrevokepromo', 'confcheckin') : ''),
            new moodle_url($pageurl, ['revoke' => $ticket->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    $issued = conference_ticket::revoke($ticket);
    $message = trim(get_string('ticketrevoked', 'confcheckin') . ' ' . conference_ticket::granted_message($issued));
    redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($reissueuserid) {
    require_capability('mod/confcheckin:managetickettypes', $context);
    // Bound to this instance: the pass of this user in THIS activity, and in the viewer's groups.
    $pass = pass_service::get_for_reissue($cm, $context, (int) $confcheckin->id, $reissueuserid, (int) $USER->id);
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

$notingroup = $grouprestricted && !$currentgroup;
$users = [];
$notactive = [];
if (!$notingroup) {
    // With onlyactive => true, a suspended enrolment shouldn't appear as "hasn't checked in yet"
    // alongside people who are expected to attend. Only the fields shown are selected: u.* is
    // megabytes on a conference-sized course.
    $namefields = \core_user\fields::for_name()->get_required_fields();
    $users = get_enrolled_users(
        context_course::instance($course->id),
        '',
        $currentgroup ?: 0,
        'u.id, u.' . implode(', u.', $namefields),
        'u.lastname, u.firstname',
        0,
        0,
        true
    );
    if (!$currentgroup) {
        // Tickets of people who have left since: they were issued, so they are counted.
        $holderids = $DB->get_fieldset_select('confcheckin_ticket', 'DISTINCT userid', 'confcheckin = ?', [$confcheckin->id]);
        $goneids = array_diff($holderids, array_keys($users));
        if ($goneids) {
            [$insql, $params] = $DB->get_in_or_equal($goneids);
            $notactive = $DB->get_records_select(
                'user',
                "deleted = 0 AND id $insql",
                $params,
                'lastname, firstname',
                'id, ' . implode(', ', $namefields)
            );
            $users += $notactive;
        }
    }
}
$report = new ticket_report((int) $confcheckin->id, $users);
$people = $report->people($tickettypeid, $origin, $status);

if ($download !== '' && !$notingroup) {
    // One line per ticket, and one for each person without any.
    $rows = [];
    foreach ($people as $user) {
        $attended = $report->attended((int) $user->id);
        foreach ($report->tickets_of((int) $user->id) ?: [null] as $ticket) {
            $rows[] = [
                'fullname'    => fullname($user),
                'tickettype'  => $ticket
                    ? format_string($ticket->tickettypename, true, ['context' => $context, 'escape' => false])
                    : get_string('noticketheld', 'confcheckin'),
                'origin'      => $ticket ? get_string('origin:' . $ticket->origin, 'confcheckin') : '',
                'issued'      => $ticket ? userdate((int) $ticket->timecreated) : '',
                'checkedin'   => $attended === null ? get_string('no') : get_string('yes'),
                'checkintime' => $attended === null ? '' : userdate($attended),
            ];
        }
    }
    \core\dataformat::download_data(
        clean_filename(format_string($confcheckin->name, true, ['context' => $context, 'escape' => false])
            . '-' . get_string('ticketreport', 'confcheckin')),
        $download,
        report_table::columns(),
        new ArrayIterator($rows),
        fn(array $row, bool $supportshtml): array => $supportshtml ? array_map('s', $row) : $row
    );
    exit;
}

// The activity name is already shown by core's page/activity header (see view.php).
$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('ticketreport', 'confcheckin'), $headinglevel);
echo html_writer::tag('p', get_string('ticketreport_help', 'confcheckin'));

groups_print_activity_menu($cm, $pageurl);

if ($notingroup) {
    echo $OUTPUT->notification(get_string('notingroup'), 'info');
    echo $OUTPUT->footer();
    exit;
}

if (!$users) {
    echo $OUTPUT->notification(get_string('noenrolledusers', 'confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$typeoptions = [0 => get_string('ticketreport:all', 'confcheckin')];
$summary = $report->summary();
if ($summary) {
    echo $OUTPUT->heading(get_string('ticketsummary', 'confcheckin'), $headinglevel + 1);
    $summarytable = new ticketsummary_table($pageurl);
    $summarytable->setup();
    foreach ($summary as $row) {
        $summarytable->add_summary_row($row, $baseurl);
        $typeoptions[$row->id] = format_string($row->name);
    }
    $summarytable->print_table();
}
$typeoptions[ticket_report::NO_TICKET] = get_string('noticketheld', 'confcheckin');
$several = count($report->people(ticket_report::SEVERAL));
if ($several || $tickettypeid === ticket_report::SEVERAL) {
    $typeoptions[ticket_report::SEVERAL] = get_string('ticketreport:several', 'confcheckin');
}
if ($several) {
    // Held since before the types were marked, or bought while another was being issued.
    echo $OUTPUT->notification(
        get_string('ticketreport:severalwarning', 'confcheckin', $several) . ' ' . html_writer::link(
            new moodle_url($baseurl, ['tickettype' => ticket_report::SEVERAL]),
            get_string('ticketreport:severalshow', 'confcheckin')
        ),
        'warning'
    );
}

echo $OUTPUT->heading(get_string('ticketreport:people', 'confcheckin'), $headinglevel + 1);
$originoptions = ['' => get_string('ticketreport:anyorigin', 'confcheckin')];
foreach (ticket_service::ORIGINS as $name) {
    $originoptions[$name] = get_string('origin:' . $name, 'confcheckin');
}
$filtermenus = [
    'tickettype' => [$typeoptions, $tickettypeid, get_string('tickettypename', 'confcheckin')],
    'origin'     => [$originoptions, $origin, get_string('origin', 'confcheckin')],
    'status'     => [[
        ''    => get_string('ticketreport:anystatus', 'confcheckin'),
        'in'  => get_string('checkedin', 'confcheckin'),
        'out' => get_string('ticketreport:notcheckedin', 'confcheckin'),
    ], $status, get_string('checkedin', 'confcheckin')],
];
$menus = '';
foreach ($filtermenus as $name => [$options, $selected, $label]) {
    $url = new moodle_url($pageurl);
    $url->remove_params($name);
    $menus .= $OUTPUT->single_select($url, $name, $options, $selected, null, null, ['label' => $label]);
}
echo html_writer::div($menus, 'd-flex flex-wrap gap-3 mb-2');

$withticket = count(array_filter($users, fn(stdClass $user): bool => (bool) $report->tickets_of((int) $user->id)));
echo html_writer::tag('p', get_string('ticketreport:shown', 'confcheckin', (object) [
    'shown'      => count($people),
    'total'      => count($users),
    'withticket' => $withticket,
    'without'    => count($users) - $withticket,
]));

if (!$people) {
    echo $OUTPUT->notification(get_string('ticketreport:none', 'confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Sortable by every data column, server-side and kept as the user's preference
// (owner, 2026-12-05): see classes/table/report_table.php.
$table = new report_table($pageurl, (int) $course->id, $cantogglecheckin || $canreissue);
$passholders = $canreissue
    ? array_flip($DB->get_fieldset_select('confcheckin_pass', 'userid', 'confcheckin = ?', [$confcheckin->id]))
    : [];
$conferencetypes = scan_service::attendance_type_ids((int) $confcheckin->id);
$table->setup();

foreach ($people as $user) {
    $tickets = $report->tickets_of((int) $user->id);
    $attended = $report->attended((int) $user->id);

    $togglehtml = '';
    // Checking in needs a ticket that checks in to the conference; undoing it, any ticket.
    $usable = $attended !== null ? $tickets : array_filter(
        $tickets,
        fn(stdClass $ticket): bool => in_array((int) $ticket->tickettypeid, $conferencetypes, true)
    );
    if ($cantogglecheckin && $usable) {
        $toggleurl = new moodle_url($pageurl, [
            'togglecheckin' => reset($usable)->id,
            'checkedin'     => $attended !== null ? 0 : 1,
            'sesskey'       => sesskey(),
        ]);
        $togglehtml = html_writer::link(
            $toggleurl,
            get_string($attended !== null ? 'removecheckin' : 'checkin', 'confcheckin'),
            ['class' => 'btn btn-sm ' . ($attended !== null ? 'btn-outline-danger' : 'btn-outline-success')]
        );
    }

    if ($canreissue && isset($passholders[$user->id])) {
        $reissueurl = new moodle_url($pageurl, ['reissuepass' => $user->id]);
        $togglehtml .= ' ' . html_writer::link($reissueurl, get_string('reissuepass', 'confcheckin'), [
            'class' => 'btn btn-sm btn-outline-secondary',
        ]);
    }

    if ($canreissue) {
        foreach ($tickets as $ticket) {
            $ticket->revokehtml = html_writer::link(
                new moodle_url($pageurl, ['revoke' => $ticket->id]),
                get_string('revoke', 'confcheckin')
                    . html_writer::span(': ' . format_string($ticket->tickettypename), 'visually-hidden'),
                ['class' => 'small']
            );
        }
    }

    $table->add_user($user, $tickets, $togglehtml, $attended, isset($notactive[$user->id]));
}

$table->print_table();
echo $OUTPUT->download_dataformat_selector(
    get_string('ticketreport:download', 'confcheckin'),
    $baseurl->out_omit_querystring(),
    'download',
    ['id' => $cm->id] + $filters
);

echo $OUTPUT->footer();
