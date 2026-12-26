<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Promo code report: who redeemed which code, and the sponsor or company it was given to
 * (owner, 2026-12-26). Needs mod/confcheckin:viewreport, as the other reports.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');

use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\promo_report;
use mod_confcheckin\local\scan_service;
use mod_confcheckin\table\promoreport_table;

$id = required_param('id', PARAM_INT);
$codeid = optional_param('code', 0, PARAM_INT);
$sponsor = optional_param('sponsor', '', PARAM_TEXT);
$download = optional_param('download', '', PARAM_ALPHA);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_viewreport($id);

$baseurl = new moodle_url('/mod/confcheckin/promocodereport.php', ['id' => $cm->id]);
$filters = array_filter(['code' => $codeid, 'sponsor' => $sponsor]);
$pageurl = new moodle_url($baseurl, $filters);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('promoreport', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->activityheader->set_description('');

$all = promo_report::redemptions($cm, (int) $USER->id);
$codes = [];
$sponsors = [];
foreach ($all as $ticket) {
    if ($ticket->code !== null) {
        $codes[(int) $ticket->promocodeid] = s($ticket->code);
    }
    if ((string) $ticket->sponsor !== '') {
        $sponsors[$ticket->sponsor] = s($ticket->sponsor);
    }
}
core_collator::asort($codes);
core_collator::asort($sponsors);

$tickets = array_filter($all, fn(stdClass $ticket): bool => (!$codeid || (int) $ticket->promocodeid === $codeid)
    && ($sponsor === '' || $ticket->sponsor === $sponsor));
$checkins = scan_service::ticket_checkin_times((int) $confcheckin->id);
$cells = fn(stdClass $ticket): array => [
    'sponsor'    => (string) $ticket->sponsor,
    'code'       => $ticket->code ?? get_string('promoreport:deletedcode', 'confcheckin'),
    'tickettype' => $ticket->typename === null
        ? '?'
        : format_string($ticket->typename, true, ['context' => $context, 'escape' => false]),
    'redeemed'   => userdate((int) $ticket->timecreated),
    'checkedin'  => isset($checkins[(int) $ticket->id]) ? get_string('yes') : get_string('no'),
];

if ($download !== '') {
    \core\dataformat::download_data(
        clean_filename(format_string($confcheckin->name, true, ['context' => $context, 'escape' => false])
            . '-' . get_string('promoreport', 'confcheckin')),
        $download,
        promoreport_table::columns(),
        new ArrayIterator(array_values($tickets)),
        function (stdClass $ticket, bool $supportshtml) use ($cells): array {
            $row = ['fullname' => fullname($ticket)] + $cells($ticket);
            return $supportshtml ? array_map('s', $row) : $row;
        }
    );
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('promoreport', 'confcheckin'), $PAGE->activityheader->get_heading_level());
echo html_writer::tag('p', get_string('promoreport_desc', 'confcheckin'));

if (!$all) {
    echo $OUTPUT->notification(get_string('promoreport:none', 'confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$menus = '';
$filtermenus = [
    'sponsor' => [['' => get_string('all')] + $sponsors, $sponsor, get_string('promosponsor', 'confcheckin')],
    'code'    => [[0 => get_string('all')] + $codes, $codeid, get_string('promocode', 'confcheckin')],
];
foreach ($filtermenus as $name => [$options, $selected, $label]) {
    $url = new moodle_url($pageurl);
    $url->remove_params($name);
    $menus .= $OUTPUT->single_select($url, $name, $options, $selected, null, null, ['label' => $label]);
}
echo html_writer::div($menus, 'd-flex flex-wrap gap-3 mb-2');
echo html_writer::tag('p', get_string('promoreport:shown', 'confcheckin', (object) [
    'shown' => count($tickets),
    'total' => count($all),
]));

if ($tickets) {
    $table = new promoreport_table($pageurl, (int) $course->id);
    $table->setup();
    foreach ($tickets as $ticket) {
        $user = clone $ticket;
        $user->id = $ticket->userid;
        $table->add_redemption($user, $cells($ticket), (int) $ticket->timecreated);
    }
    $table->print_table();
    echo $OUTPUT->download_dataformat_selector(
        get_string('ticketreport:download', 'confcheckin'),
        $baseurl->out_omit_querystring(),
        'download',
        ['id' => $cm->id] + $filters
    );
}

echo $OUTPUT->footer();
