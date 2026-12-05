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
 * List of all confcheckin instances in a course.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

$courseid = required_param('id', PARAM_INT);

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);

$coursecontext = context_course::instance($course->id);

$PAGE->set_url('/mod/confcheckin/index.php', ['id' => $course->id]);
$PAGE->set_title(get_string('modulenameplural', 'mod_confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($coursecontext);
$PAGE->set_pagelayout('incourse');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_confcheckin'));

$modinfo = get_fast_modinfo($course);
$instances = $modinfo->get_instances_of('confcheckin');

if (!$instances) {
    echo $OUTPUT->notification(get_string('noinstances', 'mod_confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Sortable by name (owner, 2026-12-05); unsorted it keeps the course order.
$table = new \mod_confcheckin\table\index_table(new moodle_url('/mod/confcheckin/index.php', ['id' => $course->id]));
$table->setup();

foreach ($instances as $cm) {
    if (!$cm->uservisible) {
        continue;
    }
    $table->add_instance(
        format_string($cm->name, true, ['context' => $cm->context]),
        new moodle_url('/mod/confcheckin/view.php', ['id' => $cm->id])
    );
}

$table->print_table();

echo $OUTPUT->footer();
