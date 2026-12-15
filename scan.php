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
 * QR check-in scanner for mod_confcheckin (Phase 4.5), gated on
 * mod/confcheckin:scancheckin.
 *
 * Camera-only (2026-07-09 rework): there is no manual/typed input path and no
 * USB/Bluetooth barcode-scanner-gun support any more -- the camera starts
 * automatically on page load and is the only way to record a check-in here.
 * amd/src/scanner.js prefers the browser's native BarcodeDetector API where
 * available (Chromium-based browsers), and falls back to the vendored jsQR
 * pure-JS decoder (thirdparty/jsQR/, loaded below) everywhere else -- notably
 * Safari/iPhone and Firefox, neither of which implement BarcodeDetector. When
 * more than one camera is available, a device-select control lets the operator
 * switch between them. See amd/src/scanner.js's own docblock for the full
 * acquisition/decode/error-handling design.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\checkpoint_service;
use mod_confcheckin\local\instance_helper;

$id = required_param('id', PARAM_INT);
$checkpointid = optional_param('checkpoint', 0, PARAM_INT);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_scancheckin($id);

$pageurl = new moodle_url('/mod/confcheckin/scan.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('scancheckin', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The activity's description is not needed to scan, and on a phone it pushes the camera down.
$PAGE->activityheader->set_description('');

// Where the scanner stands (2026-12-15): chosen once per device, kept in the page address so a
// bookmark or a reload stays at the same door. With one checkpoint there is nothing to choose.
$checkpoints = checkpoint_service::get_checkpoints((int) $confcheckin->id);
if ($checkpointid) {
    $checkpoint = checkpoint_service::get_in_instance((int) $confcheckin->id, $checkpointid);
} else if (count($checkpoints) === 1) {
    $checkpoint = reset($checkpoints);
} else {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('scancheckin', 'confcheckin'), $PAGE->activityheader->get_heading_level());
    if (!$checkpoints) {
        echo $OUTPUT->notification(get_string('nocheckpoints', 'confcheckin'), \core\output\notification::NOTIFY_WARNING);
    } else {
        echo html_writer::tag('p', get_string('choosecheckpoint', 'confcheckin'));
        echo html_writer::start_div('mod_confcheckin-checkpointchooser');
        foreach ($checkpoints as $option) {
            echo html_writer::link(
                new moodle_url($pageurl, ['checkpoint' => $option->id]),
                format_string($option->name, true, ['context' => $context]),
                ['class' => 'btn btn-primary btn-lg']
            );
        }
        echo html_writer::end_div();
    }
    echo $OUTPUT->footer();
    exit;
}
$PAGE->set_url(new moodle_url($pageurl, ['checkpoint' => $checkpoint->id]));

\mod_confcheckin\output\scanner::require_js((int) $cm->id, (int) $checkpoint->id, 0);

// The activity name is already shown by core's page/activity header (see view.php).
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('scancheckin', 'confcheckin'), $PAGE->activityheader->get_heading_level());

echo html_writer::start_div('mod_confcheckin-scanner-checkpoint');
echo html_writer::span(get_string('scanningat', 'confcheckin'), 'mod_confcheckin-scanner-checkpointlabel');
echo html_writer::span(format_string($checkpoint->name, true, ['context' => $context]), 'mod_confcheckin-scanner-checkpointname');
if (count($checkpoints) > 1) {
    echo html_writer::link(
        $pageurl,
        get_string('changecheckpoint', 'confcheckin'),
        ['class' => 'btn btn-outline-secondary btn-sm']
    );
}
echo html_writer::end_div();

echo html_writer::tag('p', get_string('scancheckin_help', 'confcheckin'));

echo \mod_confcheckin\output\scanner::markup();

echo $OUTPUT->footer();
