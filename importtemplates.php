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
 * Imports badge, ticket, receipt and certificate templates from a file templates.php exported.
 *
 * Two steps: the file, then what to replace and which ticket type is which. Nothing is saved before
 * the second is submitted. The file stays in the user's own draft area between the two and is read,
 * checked and cleaned afresh each time.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\import_templates_file_form;
use mod_confcheckin\form\import_templates_form;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\template_service;
use mod_confcheckin\local\template_transfer;

$id = required_param('id', PARAM_INT);
$draftid = optional_param('draftid', 0, PARAM_INT);

// The real check is in require_managetemplates(); see templates.php.
require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_managetemplates($id);

$templatesurl = new moodle_url('/mod/confcheckin/templates.php', ['id' => $cm->id]);
$pageurl = new moodle_url('/mod/confcheckin/importtemplates.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('importtemplates', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

if ($draftid) {
    $files = get_file_storage()->get_area_files(
        context_user::instance($USER->id)->id,
        'user',
        'draft',
        $draftid,
        'id DESC',
        false
    );
    if (!$files) {
        redirect($pageurl);
    }
    try {
        $parsed = template_transfer::parse(reset($files)->get_content());
    } catch (moodle_exception $e) {
        redirect($pageurl, s($e->getMessage()), null, \core\output\notification::NOTIFY_ERROR);
    }

    $templatetypes = [];
    foreach (array_keys($parsed['templates']) as $type) {
        $templatetypes[$type] = template_service::get((int) $confcheckin->id, $type)['saved'];
    }
    $form = new import_templates_form(new moodle_url($pageurl, ['draftid' => $draftid]), [
        'templatetypes' => $templatetypes,
        'filetypes'     => $parsed['tickettypes'],
        'matches'       => template_transfer::match_types((int) $confcheckin->id, $parsed['tickettypes']),
        'tickettypes'   => array_map('format_string', $DB->get_records_menu(
            'confcheckin_tickettype',
            ['confcheckin' => $confcheckin->id],
            'sortorder ASC, id ASC',
            'id, name'
        )),
    ]);
    if ($form->is_cancelled()) {
        redirect($templatesurl);
    } else if ($data = $form->get_data()) {
        $wanted = array_filter(array_keys($templatetypes), static fn (string $type): bool => !empty($data->{'import_' . $type}));
        $map = [];
        foreach (array_keys($parsed['tickettypes']) as $filetypeid) {
            $map[$filetypeid] = (int) ($data->{'type_' . $filetypeid} ?? 0);
        }
        $saved = template_transfer::import($confcheckin, $parsed, $wanted, $map);
        foreach ($saved as $type) {
            $warnings = template_service::warnings(
                $confcheckin,
                template_service::get((int) $confcheckin->id, $type)['content']
            );
            foreach ($warnings as $warning) {
                \core\notification::warning(s(get_string($type, 'confcheckin') . ': ' . $warning));
            }
        }
        $names = array_map(static fn (string $type): string => get_string($type, 'confcheckin'), $saved);
        redirect(
            $templatesurl,
            get_string('templatesimported', 'confcheckin', implode(', ', $names)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
} else {
    $form = new import_templates_file_form($pageurl);
    if ($form->is_cancelled()) {
        redirect($templatesurl);
    } else if ($data = $form->get_data()) {
        redirect(new moodle_url($pageurl, ['draftid' => (int) $data->templatefile]));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importtemplates', 'confcheckin'), $PAGE->activityheader->get_heading_level());
echo $OUTPUT->notification(get_string('importtemplates_desc', 'confcheckin'), 'info');
$form->display();
echo $OUTPUT->footer();
