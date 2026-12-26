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
 * "Shrink this image": the optional action offered with the warning for a marker image
 * over 100 KB (owner, 2026-12-05). Without confirm=1 it shows a confirm page (the
 * no-JavaScript path; with JavaScript, mod_confcheckin/shrinkmarker asks the same question
 * in a dialogue and comes here with confirm=1). With confirm=1 and a valid sesskey it
 * replaces the marker by a copy about 200 px high and returns to the ticket type list.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->libdir . '/filelib.php');

use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\marker;

// The real course/module login and capability check is instance_helper::require_manage()
// below, once the activity is known from the ticket type; this one keeps guests out first.
require_login();

$tickettypeid = required_param('tickettypeid', PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

// The activity, and so the context and the capability check, come from the ticket type
// record itself, never from a second caller-supplied id.
$tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid]);
if (!$tickettype) {
    throw new moodle_exception('error:invalidtickettype', 'confcheckin');
}
$cm = get_coursemodule_from_instance('confcheckin', $tickettype->confcheckin, 0, false, MUST_EXIST);
[$course, $cm, $context, $confcheckin] = instance_helper::require_manage((int) $cm->id);

$pageurl = new moodle_url('/mod/confcheckin/shrinkmarker.php', ['tickettypeid' => $tickettype->id]);
$returnurl = new moodle_url('/mod/confcheckin/tickettypes.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('markershrinktitle', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));

$name = s(format_string($tickettype->name, true, ['escape' => false]));
$file = marker::get_image_file($context, (int) $tickettype->id);
if (!$file) {
    redirect($returnurl, get_string('markershrinknoimage', 'confcheckin'), null, \core\output\notification::NOTIFY_INFO);
}
if (!marker::is_image_too_large($file)) {
    // Nothing to offer: the button is only shown over the limit, and shrink_image() would
    // leave the image as it is anyway.
    $a = (object) ['name' => $name, 'limit' => display_size(marker::WARN_IMAGE_BYTES, 0)];
    redirect($returnurl, get_string('markershrinknotlarge', 'confcheckin', $a), null, \core\output\notification::NOTIFY_INFO);
}

if ($confirm) {
    require_sesskey();
    $result = marker::shrink_image($context, $tickettype);
    $a = (object) [
        'name'    => $name,
        'oldsize' => display_size($result->oldsize),
        'newsize' => display_size($result->newsize),
        'width'   => $result->width,
        'height'  => $result->height,
        'limit'   => display_size(marker::WARN_IMAGE_BYTES, 0),
    ];
    [$stringid, $type] = match ($result->status) {
        'shrunk'     => ['markershrunk', \core\output\notification::NOTIFY_SUCCESS],
        'notsmaller' => ['markershrinknotsmaller', \core\output\notification::NOTIFY_WARNING],
        'toobig'     => ['markershrinktoobig', \core\output\notification::NOTIFY_WARNING],
        'notlarge'   => ['markershrinknotlarge', \core\output\notification::NOTIFY_INFO],
        'noimage'    => ['markershrinknoimage', \core\output\notification::NOTIFY_INFO],
        default      => ['markershrinkunreadable', \core\output\notification::NOTIFY_ERROR],
    };
    redirect($returnurl, get_string($stringid, 'confcheckin', $a), null, $type);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('markershrinktitle', 'confcheckin'), $PAGE->activityheader->get_heading_level());
echo $OUTPUT->confirm(
    marker::shrink_question($file, (string) $tickettype->name),
    new moodle_url($pageurl, ['confirm' => 1, 'sesskey' => sesskey()]),
    $returnurl
);
echo $OUTPUT->footer();
