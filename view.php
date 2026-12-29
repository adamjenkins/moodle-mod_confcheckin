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

use mod_confcheckin\output\management_menu;
use mod_confcheckin\output\ticket_shop;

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

// And under them, getting another (owner, 2026-12-29); purchase.php shows the same.
$canpurchase = has_capability('mod/confcheckin:purchase', $context);
if ($canpurchase) {
    echo $OUTPUT->heading(get_string('purchaseticket', 'confcheckin'), $headinglevel, 'mt-5');
    ticket_shop::display($confcheckin, (int) $cm->id, (int) $USER->id, 'view', $headinglevel + 1);
}

$menu = management_menu::sponsor_button((int) $confcheckin->id, (int) $cm->id, $context, (int) $USER->id)
    . management_menu::html((int) $confcheckin->id, (int) $cm->id, $context, (int) $USER->id, $headinglevel);
if ($menu === '' && !$canpurchase) {
    echo $OUTPUT->notification(get_string('scaffoldnotice', 'confcheckin'), 'info');
}
echo $menu;

echo $OUTPUT->footer();
