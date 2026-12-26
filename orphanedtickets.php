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
 * Orphaned auto-granted ticket report for mod_confcheckin (Phase 4.5 follow-up).
 *
 * A "grant"-origin ticket is orphaned when its ticket type's linked group no
 * longer counts the holder as a member, or its linked enrolment method instance
 * no longer enrols them. Auto-revoking on group/enrolment removal was explicitly
 * rejected (user feedback, 2026-07-05: leave the ticket alone once granted) in
 * favour of this manual report, which lets an organiser review and revoke each
 * one deliberately -- see classes/local/ticket_service.php's find_orphaned_tickets()/
 * revoke_ticket() docblocks.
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
use mod_confcheckin\local\ticket_service;
use mod_confcheckin\table\orphanedtickets_table;

$id = required_param('id', PARAM_INT);
$revokeid = optional_param('revoke', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_manage($id);

$pageurl = new moodle_url('/mod/confcheckin/orphanedtickets.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('orphanedtickets', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

// In separate groups, only the holders the viewer can reach (owner, 2026-12-24: "obey groups
// everywhere except for sponsors").
$orphaned = ticket_service::find_orphaned_tickets((int) $confcheckin->id, $cm, (int) $USER->id);

if ($revokeid) {
    require_sesskey();

    // Only a ticket this page lists for this viewer: of this activity, orphaned, in their groups.
    if (!isset($orphaned[$revokeid])) {
        throw new \moodle_exception('error:invalidticket', 'confcheckin');
    }
    $ticket = $orphaned[$revokeid]['ticket'];

    $ticketuser = \core_user::get_user((int) $ticket->userid);
    $username = $ticketuser ? s(fullname($ticketuser)) : '?';

    if (!$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmrevoketicket', 'confcheckin', $username),
            new moodle_url($pageurl, ['revoke' => $revokeid, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    $issued = conference_ticket::revoke($ticket);
    $message = trim(get_string('ticketrevoked', 'confcheckin') . ' ' . conference_ticket::granted_message($issued));
    redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

// The activity name is already shown by core's page/activity header (see view.php).
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('orphanedtickets', 'confcheckin'), $PAGE->activityheader->get_heading_level());
echo html_writer::tag('p', get_string('orphanedtickets_help', 'confcheckin'));
if (instance_helper::restricted_group_ids($cm, $context, (int) $USER->id) !== null) {
    // Someone who left the group is just who this viewer can no longer see.
    echo $OUTPUT->notification(get_string('orphanedticketsgroups', 'confcheckin'), 'info');
}

if (!$orphaned) {
    echo $OUTPUT->notification(get_string('noorphanedtickets', 'confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Every data column sortable (owner, 2026-12-05): classes/table/orphanedtickets_table.php.
$table = new orphanedtickets_table($pageurl);
$table->setup();

foreach ($orphaned as $entry) {
    $ticket = $entry['ticket'];
    $revokeurl = new moodle_url($pageurl, ['revoke' => $ticket->id, 'sesskey' => sesskey()]);
    $table->add_orphan(
        $entry,
        \core_user::get_user((int) $ticket->userid) ?: null,
        checkin_service::has_checked_in((int) $ticket->id),
        html_writer::link($revokeurl, get_string('revoke', 'confcheckin'))
    );
}

$table->print_table();

echo $OUTPUT->footer();
