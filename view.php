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
 * Main view page for mod_confcheckin.
 *
 * Renders the activity intro, the viewer's own QR code and tickets if they hold any, and
 * capability-gated links into every screen this plugin now has (ticket type/promo code/template management, ticket purchase,
 * bulk badge/ticket/receipt/certificate downloads, the QR scanner). No general
 * "view this activity" capability exists -- plain course-module visibility
 * (require_login()) gates the page itself, and each link below is only shown to a
 * user who actually holds the capability the target page requires.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'confcheckin');
$confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);

$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$pageurl = new moodle_url('/mod/confcheckin/view.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// The activity name and description are already shown by core (Boost's page header and
// the activity header, \core\output\activity_header), so this page prints neither itself:
// same as core's mod_page/mod_forum/mod_assign view.php.
// The activity header shows the intro unless the page layout suppresses it (no activity
// header at all, 'nodescription', or 'nocompletion', since activity_header only renders
// the description inside its completion/activity-info block), so print it ourselves only
// then, the way mod_page does for its popup layout.
$activityheaderoptions = $PAGE->layout_options['activityheader'] ?? [];
$headershowsintro = empty($PAGE->layout_options['noactivityheader'])
    && empty($activityheaderoptions['nodescription'])
    && empty($activityheaderoptions['nocompletion']);

// Asked for before the header is printed, as on the purchase page.
$headinglevel = $PAGE->activityheader->get_heading_level();

echo $OUTPUT->header();

if (!$headershowsintro && trim((string) $confcheckin->intro) !== '') {
    echo $OUTPUT->box(
        format_module_intro('confcheckin', $confcheckin, $cm->id),
        'generalbox mod_introbox',
        'confcheckinintro'
    );
}

// First on the page, so that a ticket holder finds it at once at the door (owner, 2026-12-26).
echo \mod_confcheckin\output\pass_card::html((int) $confcheckin->id, $USER);
// And their tickets under it, those of hidden types too (owner, 2026-12-26).
\mod_confcheckin\output\my_tickets::display($confcheckin, $cm, $context, (int) $USER->id, $pageurl, $headinglevel);

$links = [];
if (has_capability('mod/confcheckin:purchase', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/purchase.php', ['id' => $cm->id]),
        get_string('purchaseticket', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:managetickettypes', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/tickettypes.php', ['id' => $cm->id]),
        get_string('managetickettypes', 'confcheckin')
    );
}
// Right under the ticket types (owner, 2026-12-26).
if (has_capability('mod/confcheckin:viewreport', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/report.php', ['id' => $cm->id]),
        get_string('ticketreport', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:managetickettypes', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/promocodes.php', ['id' => $cm->id]),
        get_string('managepromocodes', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:viewreport', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/promocodereport.php', ['id' => $cm->id]),
        get_string('promoreport', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:managetickettypes', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/checkpoints.php', ['id' => $cm->id]),
        get_string('managecheckpoints', 'confcheckin')
    );
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/sponsors.php', ['id' => $cm->id]),
        get_string('managesponsors', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:managetemplates', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/templates.php', ['id' => $cm->id]),
        get_string('managetemplates', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:overridereceipt', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/receiptamounts.php', ['id' => $cm->id]),
        get_string('receiptamounts', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:downloadbadges', $context)) {
    foreach (['badge', 'ticket', 'receipt', 'certificate'] as $type) {
        $links[] = html_writer::link(
            new moodle_url('/mod/confcheckin/badges.php', ['id' => $cm->id, 'type' => $type, 'sesskey' => sesskey()]),
            get_string('downloadall', 'confcheckin', get_string($type, 'confcheckin'))
        );
    }
    // Every badge in one PDF, a page each, for printing (2026-12-14).
    foreach (['lastname', 'firstname'] as $sort) {
        $links[] = html_writer::link(
            new moodle_url('/mod/confcheckin/badges.php', [
                'id' => $cm->id, 'type' => 'badge', 'format' => 'pdf', 'sort' => $sort, 'sesskey' => sesskey(),
            ]),
            get_string('printallbadges' . $sort, 'confcheckin')
        );
    }
    // The same print in two layers, for pre-printed stock (2026-12-14): the static art once, and
    // each holder's own content alone, by last name.
    foreach (['blank', 'details'] as $layer) {
        $links[] = html_writer::link(
            new moodle_url('/mod/confcheckin/badges.php', [
                'id' => $cm->id, 'type' => 'badge', 'format' => 'pdf', 'layer' => $layer, 'sesskey' => sesskey(),
            ]),
            get_string('printbadgelayer' . $layer, 'confcheckin')
        ) . ' ' . $OUTPUT->help_icon('printbadgelayers', 'confcheckin');
    }
}
// The sponsor page, for a sponsor's staff (and organisers, when there are sponsors).
if (\mod_confcheckin\local\sponsor_grant::sponsors_for($context, (int) $confcheckin->id, (int) $USER->id)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/sponsor.php', ['id' => $cm->id]),
        get_string('sponsorguests', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:scancheckin', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/scan.php', ['id' => $cm->id]),
        get_string('scancheckin', 'confcheckin')
    );
}
if (has_capability('mod/confcheckin:viewreport', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/confcheckin/checkpointreport.php', ['id' => $cm->id]),
        get_string('checkpointreport', 'confcheckin')
    );
}

if ($links) {
    echo html_writer::alist($links);
} else {
    echo $OUTPUT->notification(get_string('scaffoldnotice', 'confcheckin'), 'info');
}

echo $OUTPUT->footer();
