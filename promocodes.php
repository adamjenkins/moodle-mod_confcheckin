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
 * Promo code management screen for mod_confcheckin.
 *
 * Gated on mod/confcheckin:managetickettypes -- the same capability as
 * tickettypes.php, since both are "organiser configures the ticket economics"
 * actions (see db/access.php's docblock for that capability).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\promocode_bulk_form;
use mod_confcheckin\form\promocode_form;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\promocode_service;
use mod_confcheckin\table\promocodes_table;

$id = required_param('id', PARAM_INT);
$deleteid = optional_param('delete', 0, PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);
$copyid = optional_param('copy', 0, PARAM_INT);
$bulk = optional_param('bulk', 0, PARAM_BOOL);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

// The real login/capability/instance check happens inside require_manage() below
// (mirroring mod_confscheduler's scheduler_context_trait pattern); this bare call
// exists only so a static "is there a login check in this file" scan does not flag a
// false positive.
require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_manage($id);

$pageurl = new moodle_url('/mod/confcheckin/promocodes.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('managepromocodes', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

$tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder ASC, id ASC');
$tickettypeoptions = [];
foreach ($tickettypes as $tickettype) {
    $tickettypeoptions[$tickettype->id] = format_string($tickettype->name);
}

if (!$tickettypeoptions) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('notickettypesyet', 'confcheckin'), 'info');
    echo $OUTPUT->continue_button(new moodle_url('/mod/confcheckin/tickettypes.php', ['id' => $cm->id]));
    echo $OUTPUT->footer();
    exit;
}

// Handle deletion, confirmed via sesskey on every state-changing request.
if ($deleteid) {
    require_sesskey();

    $promocode = instance_helper::require_promocode_in_instance($confcheckin->id, $deleteid);

    if (!$confirm) {
        $redeemed = $DB->count_records('confcheckin_ticket', ['confcheckin' => $confcheckin->id, 'promocodeid' => $promocode->id]);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmdeletepromocode', 'confcheckin', $promocode->code)
                . ($redeemed ? ' ' . get_string('confirmdeletepromocodeused', 'confcheckin', $redeemed) : ''),
            new moodle_url($pageurl, ['delete' => $deleteid, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    $DB->delete_records('confcheckin_promocode', ['id' => $deleteid, 'confcheckin' => $confcheckin->id]);
    redirect(
        $pageurl,
        get_string('promocodedeleted', 'confcheckin'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Several codes at once: the list posts the ticked codes here, then the form posts them back.
if ($bulk) {
    $bulkform = new promocode_bulk_form(new moodle_url($pageurl, ['bulk' => 1]), ['tickettypeoptions' => $tickettypeoptions]);
    if ($bulkform->is_cancelled()) {
        redirect($pageurl);
    }
    if ($formdata = $bulkform->get_data()) {
        $changed = promocode_service::update_many(
            (int) $confcheckin->id,
            explode(',', $formdata->codes),
            (int) $formdata->tickettypeid ?: null,
            !empty($formdata->setexpiry),
            !empty($formdata->timeexpires) ? (int) $formdata->timeexpires : null
        );
        redirect(
            $pageurl,
            get_string('promocodesupdated', 'confcheckin', $changed),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $ids = $bulkform->is_submitted()
        ? explode(',', required_param('codes', PARAM_SEQUENCE))
        : optional_param_array('promocodeids', [], PARAM_INT);
    $chosen = promocode_service::get_many((int) $confcheckin->id, $ids);
    if (!$chosen) {
        redirect($pageurl, get_string('error:nopromocodeschosen', 'confcheckin'), null, \core\output\notification::NOTIFY_ERROR);
    }
    $bulkform->set_data(['codes' => implode(',', array_keys($chosen))]);

    $headinglevel = $PAGE->activityheader->get_heading_level();
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('editpromocodes', 'confcheckin', count($chosen)), $headinglevel);
    echo html_writer::tag('p', s(implode(', ', array_column($chosen, 'code'))));
    $bulkform->display();
    echo $OUTPUT->footer();
    exit;
}

// When editing, the code must belong to this instance -- the same instance-scoping
// IDOR check already applied to deletion above.
$editpromocode = null;
if ($editid) {
    $editpromocode = instance_helper::require_promocode_in_instance($confcheckin->id, $editid);
}
$copypromocode = $copyid && !$editid ? instance_helper::require_promocode_in_instance($confcheckin->id, $copyid) : null;

$formcustomdata = [
    'editing'           => (bool) $editid,
    'tickettypeoptions' => $tickettypeoptions,
    'confcheckinid'     => $confcheckin->id,
    'excludeid'         => $editid,
];
// The posted form names the code too: without it, saving a code finds itself and calls it a duplicate.
$promocodeform = new promocode_form(
    new moodle_url($pageurl, array_filter(['edit' => $editid, 'copy' => $copypromocode ? $copyid : 0])),
    $formcustomdata
);

if ($editpromocode) {
    $promocodeform->set_data((object) [
        'promocodeid'  => $editpromocode->id,
        'code'         => $editpromocode->code,
        'tickettypeid' => $editpromocode->tickettypeid,
        'sponsor'      => $editpromocode->sponsor,
        'maxuses'      => $editpromocode->maxuses,
        'timeexpires'  => $editpromocode->timeexpires,
    ]);
} else {
    // A copy keeps the code to be changed; saving it unchanged is refused as a duplicate.
    $promocodeform->set_data(
        $copypromocode ? promocode_service::form_values($copypromocode) : promocode_service::defaults((int) $confcheckin->id)
    );
}

if ($promocodeform->is_cancelled()) {
    redirect($pageurl);
} else if ($formdata = $promocodeform->get_data()) {
    $promocodeid = $editid;

    // Re-verify server-side that the submitted tickettypeid belongs to this instance,
    // even though the form's own validation() already checked it against the
    // instance-scoped option set -- never trust a client-supplied id transitively.
    instance_helper::require_tickettype_in_instance($confcheckin->id, (int) $formdata->tickettypeid);

    $maxusesraw = trim((string) $formdata->maxuses);

    $record = (object) [
        'confcheckin'  => $confcheckin->id,
        'code'         => trim($formdata->code),
        'tickettypeid' => (int) $formdata->tickettypeid,
        'sponsor'      => trim((string) $formdata->sponsor) === '' ? null : trim((string) $formdata->sponsor),
        'maxuses'      => $maxusesraw === '' ? null : (int) $maxusesraw,
        'timeexpires'  => !empty($formdata->timeexpires) ? (int) $formdata->timeexpires : null,
    ];

    if ($promocodeid) {
        instance_helper::require_promocode_in_instance($confcheckin->id, $promocodeid);
        $record->id = $promocodeid;
        $DB->update_record('confcheckin_promocode', $record);
        redirect(
            $pageurl,
            get_string('promocodeupdated', 'confcheckin'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } else {
        $record->timesused = 0;
        $record->timecreated = time();
        $DB->insert_record('confcheckin_promocode', $record);
        redirect(
            $pageurl,
            get_string('promocodeadded', 'confcheckin'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

// The activity name is already shown by core's page/activity header (see view.php).
$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managepromocodes', 'confcheckin'), $headinglevel);
$reporturl = has_capability('mod/confcheckin:viewreport', $context)
    ? new moodle_url('/mod/confcheckin/promocodereport.php', ['id' => $cm->id])
    : null;
if ($reporturl) {
    echo html_writer::tag('p', html_writer::link($reporturl, get_string('promoreport', 'confcheckin')));
}

$promocodes = $DB->get_records('confcheckin_promocode', ['confcheckin' => $confcheckin->id], 'code ASC');

if ($promocodes) {
    // Every data column sortable (owner, 2026-12-05): classes/table/promocodes_table.php.
    $table = new promocodes_table($pageurl);
    $table->choose_rows();
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url($pageurl, ['bulk' => 1]))->out(false)]);
    $table->setup();

    foreach ($promocodes as $promocode) {
        $editurl = new moodle_url($pageurl, ['edit' => $promocode->id]);
        $editlink = $OUTPUT->action_icon(
            $editurl,
            new pix_icon('t/edit', get_string('edit')),
            null,
            ['title' => get_string('edit')]
        );

        $copylink = $OUTPUT->action_icon(
            new moodle_url($pageurl, ['copy' => $promocode->id]),
            new pix_icon('t/copy', get_string('copy', 'confcheckin')),
            null,
            ['title' => get_string('copy', 'confcheckin')]
        );

        $deleteurl = new moodle_url($pageurl, ['delete' => $promocode->id, 'sesskey' => sesskey()]);
        $deletelink = $OUTPUT->action_icon(
            $deleteurl,
            new pix_icon('t/delete', get_string('delete')),
            null,
            ['title' => get_string('delete')]
        );

        $table->add_promocode(
            $promocode,
            $tickettypeoptions[$promocode->tickettypeid] ?? get_string('error:invalidtickettype', 'confcheckin'),
            $editlink . ' ' . $copylink . ' ' . $deletelink,
            $reporturl
        );
    }

    $table->print_table();
    echo html_writer::tag('button', get_string('editselected', 'confcheckin'), [
        'type'            => 'submit',
        'class'           => 'btn btn-secondary mb-4',
        'data-action'     => 'toggle',
        'data-togglegroup' => promocodes_table::TOGGLEGROUP,
        'data-toggle'     => 'action',
        'disabled'        => 'disabled',
    ]);
    echo html_writer::end_tag('form');
} else {
    echo $OUTPUT->notification(get_string('nopromocodes', 'confcheckin'), 'info');
}

echo $OUTPUT->heading(
    match (true) {
        (bool) $editid => get_string('editpromocode', 'confcheckin'),
        (bool) $copypromocode => get_string('copypromocode', 'confcheckin', s($copypromocode->code)),
        default => get_string('addpromocode', 'confcheckin'),
    },
    $headinglevel + 1
);
if ($copypromocode) {
    echo html_writer::tag('p', get_string('copypromocode_desc', 'confcheckin'));
}
$promocodeform->display();

echo $OUTPUT->footer();
