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

declare(strict_types=1);

namespace mod_confcheckin\external;

use advanced_testcase;
use core_external\external_api;
use mod_confcheckin\local\template_service;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the template and ticket type web services.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_templates::class)]
#[CoversClass(save_template::class)]
#[CoversClass(preview_template::class)]
#[CoversClass(get_tickettypes::class)]
final class templates_test extends advanced_testcase {
    /**
     * A course with an activity, one ticket type and one ticket, and a teacher logged in.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: int, 3: \stdClass} [$course, $module, $tickettypeid, $ticket]
     */
    private function create_fixture(): array {
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $module = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = (int) $generator->create_tickettype(['confcheckin' => $module->id, 'name' => 'Attendee'])->id;
        $holder = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ticket = $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $holder->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        return [$course, $module, $typeid, $ticket];
    }

    /**
     * Read, change, save, and be refused when saving from the old copy again.
     */
    public function test_read_and_save(): void {
        $this->resetAfterTest();
        [, $module, $typeid] = $this->create_fixture();
        $cmid = (int) $module->cmid;

        $read = external_api::clean_returnvalue(get_templates::execute_returns(), get_templates::execute($cmid));
        $this->assertSame(['badge', 'ticket', 'receipt', 'certificate'], array_column($read['templates'], 'type'));
        $this->assertSame('[[', $read['delimiterstart']);
        $badge = $read['templates'][0];
        $this->assertFalse($badge['saved']);

        $html = '<table width="100%"><tr><td height="80.7mm" width="81.82%" onclick="alert(1)">[[fullname]] '
            . "[[ticket_symbol_{$typeid}]] [[nosuch]]</td></tr></table><script>alert(1)</script>";
        $saved = external_api::clean_returnvalue(
            save_template::execute_returns(),
            save_template::execute($cmid, 'badge', $html, '<b>{title}</b>', 'hagaki', 0, 5, $badge['hash'])
        );
        $this->assertSame(
            "<table width=\"100%\"><tr><td height=\"80.7mm\" width=\"81.82%\">[[fullname]] [[ticket_symbol_{$typeid}]] "
                . '[[nosuch]]</td></tr></table>',
            $saved['content']
        );
        $this->assertCount(1, $saved['warnings']);
        $this->assertStringContainsString('nosuch', $saved['warnings'][0]);

        $again = get_templates::execute($cmid)['templates'][0];
        $this->assertSame([true, $saved['hash'], $saved['content']], [$again['saved'], $again['hash'], $again['content']]);

        $this->expectExceptionMessage(get_string('error:templatechanged', 'confcheckin'));
        save_template::execute($cmid, 'badge', '<p>x</p>', '', 'hagaki', 0, 5, $badge['hash']);
    }

    /**
     * A preview is a PDF, of unsaved content too, and saves nothing.
     */
    public function test_preview(): void {
        $this->resetAfterTest();
        [, $module, $typeid, $ticket] = $this->create_fixture();
        $cmid = (int) $module->cmid;

        $sample = external_api::clean_returnvalue(
            preview_template::execute_returns(),
            preview_template::execute($cmid, 'badge', 0, [$typeid], '<p>[[fullname]]</p><br pagebreak="true" /><p>Back</p>')
        );
        $this->assertStringStartsWith('%PDF-', base64_decode($sample['content']));
        $this->assertSame(2, $sample['pages']);
        $this->assertSame([], $sample['warnings']);

        $real = preview_template::execute($cmid, 'ticket', (int) $ticket->id);
        $this->assertStringStartsWith('%PDF-', base64_decode($real['content']));
        $this->assertFalse(template_service::get((int) $module->id, 'badge')['saved']);

        $this->expectExceptionMessage(get_string('error:pagemargin', 'confcheckin', 33));
        preview_template::execute($cmid, 'badge', 0, [], '<p>x</p>', null, 'hagaki', 90);
    }

    /**
     * A preview shows no ticket and no ticket type of another activity, and a real ticket only to
     * someone who may download it.
     */
    public function test_preview_is_bound_to_the_activity(): void {
        global $DB;

        $this->resetAfterTest();
        [, , $othertypeid, $otherticket] = $this->create_fixture();
        [$course, $module, , $ticket] = $this->create_fixture();
        $cmid = (int) $module->cmid;

        $calls = [
            'error:invalidticket'     => [$cmid, 'badge', (int) $otherticket->id],
            'error:invalidtickettype' => [$cmid, 'badge', 0, [$othertypeid]],
        ];
        foreach ($calls as $error => $arguments) {
            try {
                preview_template::execute(...$arguments);
                $this->fail("No {$error}.");
            } catch (\moodle_exception $e) {
                $this->assertSame($error, $e->errorcode);
            }
        }

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('mod/confcheckin:downloadbadges', CAP_PROHIBIT, $roleid, \context_course::instance($course->id), true);
        $this->assertNotEmpty(preview_template::execute($cmid, 'badge')['content']);
        $this->expectException(\required_capability_exception::class);
        preview_template::execute($cmid, 'badge', (int) $ticket->id);
    }

    /**
     * The ticket types of this activity only, with the placeholder that prints each marker.
     */
    public function test_ticket_types(): void {
        global $DB;

        $this->resetAfterTest();
        $this->create_fixture();
        [, $module, $typeid] = $this->create_fixture();
        $DB->update_record('confcheckin_tickettype', (object) [
            'id' => $typeid, 'price' => '5000.00', 'markertext' => 'A', 'capacity' => null,
        ]);

        $types = external_api::clean_returnvalue(
            get_tickettypes::execute_returns(),
            get_tickettypes::execute((int) $module->cmid)
        );
        $this->assertCount(1, $types);
        $this->assertSame(
            [$typeid, 'Attendee', '5000.00', 'A', false, null, "[[ticket_symbol_{$typeid}]]", null],
            [
                $types[0]['id'], $types[0]['name'], $types[0]['price'], $types[0]['markertext'], $types[0]['hasmarkerimage'],
                $types[0]['capacity'], $types[0]['placeholder'], $types[0]['groupid'],
            ]
        );

        // A type restored as sold out has a capacity of 0, which is not "no limit".
        $DB->set_field('confcheckin_tickettype', 'capacity', 0, ['id' => $typeid]);
        $this->assertSame(0, get_tickettypes::execute((int) $module->cmid)[0]['capacity']);
    }

    /**
     * Every function refuses a student of the course.
     */
    public function test_a_student_is_refused(): void {
        $this->resetAfterTest();
        [$course, $module] = $this->create_fixture();
        $cmid = (int) $module->cmid;
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $calls = [
            static fn () => get_templates::execute($cmid),
            static fn () => save_template::execute($cmid, 'badge', '<p>x</p>', '', 'hagaki', 0, 0, 'x'),
            static fn () => preview_template::execute($cmid, 'badge'),
            static fn () => get_tickettypes::execute($cmid),
        ];
        foreach ($calls as $number => $call) {
            try {
                $call();
                $this->fail("Function {$number} answered a student.");
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
    }
}
