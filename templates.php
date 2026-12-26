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
 * Badge/ticket/receipt/certificate template management screen for mod_confcheckin
 * (Phase 4.4).
 *
 * One TinyMCE template per type per instance (confcheckin_template, unique on
 * confcheckin+templatetype -- see db/install.xml). Visiting this page for a type
 * that has no row yet pre-fills the editor with pdf_generator's built-in fallback
 * content, so an organiser edits from a real starting point rather than a blank box;
 * saving with the fallback content untouched still creates a real row (harmless --
 * get_template_content() would have produced the identical rendered PDF either way).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\template_form;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\marker;
use mod_confcheckin\local\pdf_generator;
use mod_confcheckin\local\placeholder;
use mod_confcheckin\local\template_service;
use mod_confcheckin\local\template_transfer;

$id = required_param('id', PARAM_INT);
$templatetype = optional_param('type', 'badge', PARAM_ALPHA);

// The real login/capability/instance check happens inside require_managetemplates()
// below (mirroring purchase.php's own pattern); this bare call exists only so a
// static "is there a login check in this file" scan does not flag a false positive.
require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_managetemplates($id);

if (!in_array($templatetype, pdf_generator::VALID_TYPES, true)) {
    throw new \moodle_exception('error:invalidtemplatetype', 'confcheckin');
}

if (optional_param('export', 0, PARAM_BOOL)) {
    require_sesskey();
    send_file(
        template_transfer::export($confcheckin),
        template_transfer::filename($confcheckin),
        0,
        0,
        true,
        true,
        'application/json'
    );
}

$pageurl = new moodle_url('/mod/confcheckin/templates.php', ['id' => $cm->id, 'type' => $templatetype]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('managetemplates', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

$existing = $DB->get_record('confcheckin_template', [
    'confcheckin'  => $confcheckin->id,
    'templatetype' => $templatetype,
]);

// What the PDFs print on now: the saved page, or this type's default until one is saved.
$pagesetup = pdf_generator::get_page_setup((int) $confcheckin->id, $templatetype);

$form = new template_form($pageurl, ['templatetype' => $templatetype, 'context' => $context]);

$draftitemid = file_get_submitted_draft_itemid('content') ?: file_get_unused_draft_itemid();
$form->set_data((object) [
    'templatetype'           => $templatetype,
    'content'                => [
        'text'   => $existing->content ?? pdf_generator::default_template($templatetype),
        'format' => $existing->contentformat ?? FORMAT_HTML,
        'itemid' => $draftitemid,
    ],
    'presentationinfoformat' => $existing->presentationinfoformat ?? '',
    'pagesize'               => $pagesetup['pagesize'],
    'pagemargin'             => $pagesetup['margin'],
    'bleed'                  => $pagesetup['bleed'],
]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/mod/confcheckin/view.php', ['id' => $cm->id]));
} else if ($data = $form->get_data()) {
    [$content, $refused] = template_service::embed_draft_images($data->content['text'], (int) $data->content['itemid']);
    template_service::save((int) $confcheckin->id, $templatetype, [
        'content'                => $content,
        'contentformat'          => $data->content['format'],
        'presentationinfoformat' => $data->presentationinfoformat,
        'pagesize'               => $data->pagesize,
        'pagemargin'             => $data->pagemargin,
        'bleed'                  => $data->bleed,
    ]);
    if ($refused) {
        \core\notification::warning(get_string('templateimagesrefused', 'confcheckin', s(implode(', ', $refused))));
    }

    redirect($pageurl, get_string('templatesaved', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// The activity name is already shown by core's page/activity header (see view.php).
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managetemplates', 'confcheckin'), $PAGE->activityheader->get_heading_level());

$tablinks = [];
foreach (pdf_generator::VALID_TYPES as $type) {
    $label = get_string($type, 'confcheckin');
    if ($type === $templatetype) {
        $tablinks[] = html_writer::tag('strong', $label);
    } else {
        $tablinks[] = html_writer::link(
            new moodle_url('/mod/confcheckin/templates.php', ['id' => $cm->id, 'type' => $type]),
            $label
        );
    }
}
echo html_writer::tag('p', implode(' | ', $tablinks));

echo html_writer::div(
    $OUTPUT->single_button(new moodle_url($pageurl, ['export' => 1]), get_string('exporttemplates', 'confcheckin'))
        . $OUTPUT->single_button(
            new moodle_url('/mod/confcheckin/importtemplates.php', ['id' => $cm->id]),
            get_string('importtemplates', 'confcheckin'),
            'get'
        ),
    'd-flex flex-wrap gap-2 mb-3'
);

// Built from placeholder::wrap() rather than a fixed lang string, so this always
// shows whichever delimiter pair is CURRENTLY configured (see settings.php).
$placeholdernames = [
    'fullname', 'lastname', 'firstname', 'lastnamephonetic', 'firstnamephonetic', 'affiliation', 'institution',
    'department', 'email', 'tickettype', 'cost', 'confcheckinname', 'coursefullname', 'courseshortname', 'origin',
    'qrtoken', 'qrcode', 'qrcodesmall', 'ticketid', 'ticketdate',
];
// Escaped: the delimiters are an admin setting, and this notification is HTML.
$wrapescaped = static fn (string $name): string => s(placeholder::wrap($name));
$placeholderlist = implode(', ', array_map($wrapescaped, $placeholdernames));
$presenterplaceholderlist = implode(
    ', ',
    array_map($wrapescaped, ['presentationinfo', 'submissiontitle', 'track'])
);
echo $OUTPUT->notification(
    get_string('templateplaceholders', 'confcheckin', (object) [
        'placeholders' => $placeholderlist,
        'presenterplaceholders' => $presenterplaceholderlist,
    ]),
    'info'
);

// One placeholder per ticket type (MoodleMoot 2027 spec item 4), listed with each
// type's name, since the placeholder itself carries only the type id.
$tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder ASC, id ASC');
if ($tickettypes) {
    $items = [];
    foreach ($tickettypes as $tickettype) {
        $items[] = html_writer::tag('code', s(placeholder::wrap(marker::placeholder_name((int) $tickettype->id))))
            . ' ' . get_string('tickettypemarkerfor', 'confcheckin', format_string($tickettype->name));
    }
    echo $OUTPUT->notification(
        html_writer::tag('p', get_string('tickettypeplaceholders', 'confcheckin')) . html_writer::alist($items),
        'info'
    );
}

$form->display();

echo $OUTPUT->footer();
