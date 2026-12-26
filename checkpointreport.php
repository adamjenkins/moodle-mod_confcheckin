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
 * The checkpoint report (owner, 2026-12-15: "We want to find out who actually showed up for the
 * party"): for one checkpoint, three sortable tabs (came in, not yet, turned away) and a download
 * of the tab shown. Organisers only (mod/confcheckin:viewreport); the group rule applies.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\checkpoint_report;
use mod_confcheckin\local\checkpoint_service;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\table\checkpointreport_table;

$id = required_param('id', PARAM_INT);
$checkpointid = optional_param('checkpoint', 0, PARAM_INT);
$tab = optional_param('tab', 'admitted', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_viewreport($id);
if (!in_array($tab, checkpoint_report::TABS, true)) {
    $tab = 'admitted';
}

$checkpoints = checkpoint_service::get_checkpoints((int) $confcheckin->id);
if ($checkpointid) {
    $checkpoint = checkpoint_service::get_in_instance((int) $confcheckin->id, $checkpointid);
} else if ($checkpoints) {
    $checkpoint = reset($checkpoints);
} else {
    throw new \moodle_exception('nocheckpoints', 'confcheckin');
}

$pageurl = new moodle_url('/mod/confcheckin/checkpointreport.php', ['id' => $cm->id, 'checkpoint' => $checkpoint->id]);
$taburl = new moodle_url($pageurl, ['tab' => $tab]);
$PAGE->set_url($taburl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('checkpointreport', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

$report = new checkpoint_report($cm, $checkpoint, (int) $USER->id);
$rows = $report->rows($tab);
$checkpointname = format_string($checkpoint->name, true, ['context' => $context]);

if ($download !== '') {
    $columns = checkpoint_report::columns($tab);
    $filename = clean_filename(format_string($checkpoint->name, true, ['context' => $context, 'escape' => false])
        . '-' . get_string('report:tab:' . $tab, 'confcheckin'));
    \core\dataformat::download_data(
        $filename,
        $download,
        $columns,
        new ArrayIterator($rows),
        fn(array $row, bool $supportshtml): array => checkpoint_report::download_record($row, $columns, $supportshtml)
    );
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('checkpointreport', 'confcheckin'), $PAGE->activityheader->get_heading_level());

if (count($checkpoints) > 1) {
    $options = array_map(fn($option) => format_string($option->name, true, ['context' => $context]), $checkpoints);
    echo $OUTPUT->single_select(
        new moodle_url('/mod/confcheckin/checkpointreport.php', ['id' => $cm->id, 'tab' => $tab]),
        'checkpoint',
        $options,
        $checkpoint->id,
        null,
        null,
        ['label' => get_string('checkpointname', 'confcheckin')]
    );
} else {
    echo html_writer::tag('p', s(get_string('checkpointname', 'confcheckin')) . ': ' . $checkpointname);
}

$tabs = [];
foreach (checkpoint_report::TABS as $name) {
    $count = $name === $tab ? count($rows) : count($report->rows($name));
    $tabs[] = new tabobject(
        $name,
        new moodle_url($pageurl, ['tab' => $name]),
        get_string('report:tab:' . $name, 'confcheckin') . " ($count)"
    );
}
echo $OUTPUT->tabtree($tabs, $tab);

if ($rows) {
    $table = new checkpointreport_table($taburl, $tab, (int) $course->id);
    $table->setup();
    foreach ($rows as $row) {
        $table->add_report_row($row);
    }
    $table->print_table();
    echo $OUTPUT->download_dataformat_selector(
        get_string('report:download', 'confcheckin'),
        $PAGE->url->out_omit_querystring(),
        'download',
        ['id' => $cm->id, 'checkpoint' => $checkpoint->id, 'tab' => $tab]
    );
} else {
    echo $OUTPUT->notification(get_string('report:empty:' . $tab, 'confcheckin'), \core\output\notification::NOTIFY_INFO);
}

echo $OUTPUT->footer();
