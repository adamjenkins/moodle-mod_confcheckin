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
 * Checkpoints of a check-in activity (2026-12-15): the scan points, such as "Conference entry"
 * and "Reception", with which ticket types admit at each, how often, and whether being admitted
 * there proves attendance. Managed by whoever manages ticket types (owner, 2026-12-15).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\checkpoint_form;
use mod_confcheckin\local\checkpoint_report;
use mod_confcheckin\local\checkpoint_service;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\ticket_category;
use mod_confcheckin\table\checkpoints_table;

$id = required_param('id', PARAM_INT);
$deleteid = optional_param('delete', 0, PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_manage($id);
$confcheckinid = (int) $confcheckin->id;

$pageurl = new moodle_url('/mod/confcheckin/checkpoints.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('managecheckpoints', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

if ($deleteid) {
    require_sesskey();
    $checkpoint = checkpoint_service::get_in_instance($confcheckinid, $deleteid);
    if (!$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmdeletecheckpoint', 'confcheckin', (object) [
                'name'  => format_string($checkpoint->name, true, ['context' => $context]),
                'scans' => $DB->count_records('confcheckin_scan', ['checkpointid' => $checkpoint->id]),
            ]),
            new moodle_url($pageurl, ['delete' => $deleteid, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    checkpoint_service::delete($confcheckinid, (int) $checkpoint->id);
    redirect($pageurl, get_string('checkpointdeleted', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckinid], 'sortorder, id');
$tickettypeoptions = array_map(
    fn($tickettype) => format_string($tickettype->name, true, ['context' => $context]),
    $tickettypes
);

$editcheckpoint = $editid ? checkpoint_service::get_in_instance($confcheckinid, $editid) : null;
$formurl = new moodle_url($pageurl, $editid ? ['edit' => $editid] : []);
$form = new checkpoint_form($formurl, ['tickettypeoptions' => $tickettypeoptions, 'editing' => (bool) $editcheckpoint]);
if ($editcheckpoint) {
    $selected = array_fill_keys(checkpoint_service::get_type_ids((int) $editcheckpoint->id), 1);
    $form->set_data((object) [
        'checkpointid'        => $editcheckpoint->id,
        'name'                => $editcheckpoint->name,
        'mode'                => $editcheckpoint->mode,
        'alltypes'            => $editcheckpoint->alltypes,
        'countsforattendance' => $editcheckpoint->countsforattendance,
        'tickettypes'         => $selected,
    ]);
}

if ($form->is_cancelled()) {
    redirect($pageurl);
} else if ($data = $form->get_data()) {
    $chosen = array_keys(array_filter((array) ($data->tickettypes ?? [])));
    // The id saved is the one the page was opened with, bound to this activity above, never
    // the form's hidden field alone.
    checkpoint_service::save($confcheckinid, (object) [
        'id'                  => $editcheckpoint ? (int) $editcheckpoint->id : 0,
        'name'                => $data->name,
        'mode'                => $data->mode,
        'alltypes'            => $data->alltypes,
        'countsforattendance' => $data->countsforattendance,
    ], $chosen);
    redirect($pageurl, get_string('checkpointsaved', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managecheckpoints', 'confcheckin'), $PAGE->activityheader->get_heading_level());
echo html_writer::tag('p', get_string('managecheckpoints_help', 'confcheckin'));

$checkpoints = checkpoint_service::get_checkpoints($confcheckinid);
$admitted = checkpoint_report::admitted_counts($cm, $confcheckinid, (int) $USER->id);

$table = new checkpoints_table($pageurl);
$table->setup();
$yes = get_string('yes');
$no = get_string('no');
foreach ($checkpoints as $checkpoint) {
    if (!empty($checkpoint->alltypes)) {
        $conferenceonly = !empty($checkpoint->countsforattendance) && ticket_category::conference_type_ids((int) $confcheckin->id);
        $admits = get_string($conferenceonly ? 'checkpointconferencetypes' : 'checkpointalltypes', 'confcheckin');
    } else {
        $names = [];
        foreach (checkpoint_service::get_type_ids((int) $checkpoint->id) as $tickettypeid) {
            if (isset($tickettypeoptions[$tickettypeid])) {
                $names[] = $tickettypeoptions[$tickettypeid];
            }
        }
        $admits = $names ? implode(', ', $names) : '-';
    }
    $count = (int) ($admitted[$checkpoint->id] ?? 0);
    $actions = $OUTPUT->action_icon(
        new moodle_url($pageurl, ['edit' => $checkpoint->id]),
        new pix_icon('t/edit', get_string('edit'))
    ) . $OUTPUT->action_icon(
        new moodle_url($pageurl, ['delete' => $checkpoint->id, 'sesskey' => sesskey()]),
        new pix_icon('t/delete', get_string('delete'))
    );
    $table->add_checkpoint($checkpoint, $count, [
        'name'       => html_writer::link(
            new moodle_url('/mod/confcheckin/scan.php', ['id' => $cm->id, 'checkpoint' => $checkpoint->id]),
            format_string($checkpoint->name, true, ['context' => $context])
        ),
        'admits'     => $admits,
        'mode'       => get_string('checkpointmode:' . $checkpoint->mode, 'confcheckin'),
        'attendance' => $checkpoint->countsforattendance ? $yes : $no,
        'admitted'   => has_capability('mod/confcheckin:viewreport', $context)
            ? html_writer::link(
                new moodle_url('/mod/confcheckin/checkpointreport.php', ['id' => $cm->id, 'checkpoint' => $checkpoint->id]),
                $count
            )
            : $count,
        'actions'    => $actions,
    ]);
}
$table->print_table();

echo $OUTPUT->heading(
    get_string($editcheckpoint ? 'editcheckpoint' : 'addcheckpoint', 'confcheckin'),
    $PAGE->activityheader->get_heading_level() + 1
);
$form->display();

echo $OUTPUT->footer();
