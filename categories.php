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
 * Ticket categories of an activity: the kinds of ticket, and how many of each one person can have.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\category_form;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\ticket_category;
use mod_confcheckin\table\categories_table;

$id = required_param('id', PARAM_INT);
$deleteid = optional_param('delete', 0, PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_manage($id);

$pageurl = new moodle_url('/mod/confcheckin/categories.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('managecategories', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->activityheader->set_description('');

$typenames = [];
$types = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder, id', 'id, name, categoryid');
foreach ($types as $type) {
    $typenames[(int) $type->categoryid][] = format_string($type->name);
}

if ($deleteid) {
    require_sesskey();
    $category = ticket_category::require_in_instance((int) $confcheckin->id, $deleteid);
    if (!$confirm && !$category->isconference) {
        $heldback = ticket_category::count_held_back((int) $confcheckin->id, (int) $category->id);
        $message = get_string('confirmdeletecategory', 'confcheckin', (object) [
            'name'  => ticket_category::name($category),
            'types' => count($typenames[(int) $category->id] ?? []),
        ]);
        if ($heldback) {
            $message .= ' ' . get_string('confirmdeletecategoryheldback', 'confcheckin', $heldback);
        }
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            $message,
            new moodle_url($pageurl, ['delete' => $category->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    ticket_category::delete((int) $confcheckin->id, $deleteid);
    redirect($pageurl, get_string('categorydeleted', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$editing = $editid ? ticket_category::require_in_instance((int) $confcheckin->id, $editid) : null;
$form = new category_form(new moodle_url($pageurl, $editing ? ['edit' => $editing->id] : []), ['editing' => (bool) $editing]);
if ($editing) {
    $form->set_data([
        // As stored, for an organiser who writes multilang names; the built-in name when it has none.
        'name'       => $editing->name === '' ? ticket_category::name($editing) : $editing->name,
        'maxperuser' => $editing->maxperuser ?? '',
    ]);
}
if ($form->is_cancelled()) {
    redirect($pageurl);
}
if ($data = $form->get_data()) {
    ticket_category::save(
        (int) $confcheckin->id,
        $editing ? (int) $editing->id : 0,
        $data->name,
        $data->maxperuser === '' ? null : (int) $data->maxperuser
    );
    redirect($pageurl, get_string('categorysaved', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managecategories', 'confcheckin'), $headinglevel);
echo html_writer::tag('p', html_writer::link(
    new moodle_url('/mod/confcheckin/tickettypes.php', ['id' => $cm->id]),
    get_string('managetickettypes', 'confcheckin')
));
echo html_writer::tag('p', get_string('managecategories_desc', 'confcheckin'));

$table = new categories_table($pageurl);
$table->setup();
foreach (ticket_category::get_all((int) $confcheckin->id) as $category) {
    $actions = $OUTPUT->action_icon(
        new moodle_url($pageurl, ['edit' => $category->id]),
        new pix_icon('t/edit', get_string('edit')),
        null,
        ['title' => get_string('edit')]
    );
    if (!$category->isconference) {
        $actions .= ' ' . $OUTPUT->action_icon(
            new moodle_url($pageurl, ['delete' => $category->id, 'sesskey' => sesskey()]),
            new pix_icon('t/delete', get_string('delete')),
            null,
            ['title' => get_string('delete')]
        );
    }
    $table->add_category($category, $typenames[(int) $category->id] ?? [], $actions);
}
$table->print_table();

echo $OUTPUT->heading(get_string($editing ? 'editcategory' : 'addcategory', 'confcheckin'), $headinglevel + 1);
$form->display();

echo $OUTPUT->footer();
