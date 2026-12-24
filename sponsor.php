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
 * The sponsor page (owner, 2026-12-15): a sponsor's staff scan their guest's badge and that gives
 * the guest the sponsor's ticket. They see the name of the person scanned and the result, and an
 * Undo for 30 minutes until the guest is let in, nothing else: no list of attendees or of grants, ever (owner: "we don't
 * give lists to sponsors, ever"). Organisers (managetickettypes) may use it for any sponsor.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\sponsor_grant;

$id = required_param('id', PARAM_INT);
$sponsorid = optional_param('sponsor', 0, PARAM_INT);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_grantsponsorticket($id);

$pageurl = new moodle_url('/mod/confcheckin/sponsor.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('sponsorguests', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The activity's description is not needed to scan, and on a phone it pushes the camera down.
$PAGE->activityheader->set_description('');

$sponsors = sponsor_grant::sponsors_for($context, (int) $confcheckin->id, (int) $USER->id);
if ($sponsorid) {
    $sponsor = sponsor_grant::get_in_instance((int) $confcheckin->id, $sponsorid);
    if (!sponsor_grant::can_grant($context, $sponsor, (int) $USER->id)) {
        throw new \moodle_exception('error:notsponsorstaff', 'confcheckin');
    }
} else if (count($sponsors) === 1) {
    $sponsor = reset($sponsors);
} else {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('sponsorguests', 'confcheckin'), $PAGE->activityheader->get_heading_level());
    if (!$sponsors) {
        echo $OUTPUT->notification(get_string('sponsor:notstaff', 'confcheckin'), \core\output\notification::NOTIFY_INFO);
    } else {
        echo html_writer::tag('p', get_string('sponsor:choose', 'confcheckin'));
        echo html_writer::start_div('mod_confcheckin-checkpointchooser');
        foreach ($sponsors as $option) {
            echo html_writer::link(
                new moodle_url($pageurl, ['sponsor' => $option->id]),
                format_string($option->name, true, ['context' => $context]),
                ['class' => 'btn btn-primary btn-lg']
            );
        }
        echo html_writer::end_div();
    }
    echo $OUTPUT->footer();
    exit;
}
$PAGE->set_url(new moodle_url($pageurl, ['sponsor' => $sponsor->id]));
\mod_confcheckin\output\scanner::require_js((int) $cm->id, 0, (int) $sponsor->id);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('sponsorguests', 'confcheckin'), $PAGE->activityheader->get_heading_level());

$tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $sponsor->tickettypeid, 'confcheckin' => $confcheckin->id]);
echo html_writer::start_div('mod_confcheckin-scanner-checkpoint');
echo html_writer::span(get_string('sponsor:givingfor', 'confcheckin'), 'mod_confcheckin-scanner-checkpointlabel');
echo html_writer::span(format_string($sponsor->name, true, ['context' => $context]), 'mod_confcheckin-scanner-checkpointname');
if (count($sponsors) > 1) {
    echo html_writer::link($pageurl, get_string('sponsor:change', 'confcheckin'), ['class' => 'btn btn-outline-secondary btn-sm']);
}
echo html_writer::end_div();
echo html_writer::tag('p', get_string('sponsor:help', 'confcheckin', $tickettype
    ? format_string($tickettype->name, true, ['context' => $context])
    : '-'));

echo \mod_confcheckin\output\scanner::markup();

echo $OUTPUT->footer();
