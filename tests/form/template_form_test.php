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

namespace mod_confcheckin\form;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confcheckin\form\template_form: its page size choices and the margin
 * check (2026-12-14).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(template_form::class)]
final class template_form_test extends advanced_testcase {
    /**
     * The form builds and renders with a choice for every page size, and its validation
     * accepts a margin up to a third of the page's shorter side and refuses one beyond it,
     * a negative one and an unknown page size.
     */
    public function test_page_size_and_margin(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $context = \context_module::instance($confcheckin->cmid);
        // Rendering the editor reads the page URL (TinyMCE's autosave plugin).
        global $PAGE;
        $PAGE->set_url(new \moodle_url('/mod/confcheckin/templates.php', ['id' => $confcheckin->cmid]));

        $form = new template_form(null, ['templatetype' => 'badge', 'context' => $context]);
        $html = $form->render();
        foreach (array_keys(\mod_confcheckin\local\pdf_generator::PAGE_SIZES) as $pagesize) {
            $this->assertStringContainsString('value="' . $pagesize . '"', $html);
            $this->assertStringContainsString(get_string('pagesize:' . $pagesize, 'confcheckin'), $html);
        }
        // No missing string among the new ones (a missing key renders as [[key]]).
        foreach (['pagesize', 'pagemargin', 'bleed', 'bleednone'] as $key) {
            $this->assertStringNotContainsString('[[' . $key, $html);
            $this->assertStringContainsString(get_string($key, 'confcheckin'), $html);
        }

        $data = ['templatetype' => 'badge', 'content' => ['text' => '<p>x</p>', 'format' => FORMAT_HTML]];
        $this->assertSame([], $form->validation($data + ['pagesize' => 'postcard', 'pagemargin' => '33'], []));
        $this->assertSame([], $form->validation($data + ['pagesize' => 'businesscard', 'pagemargin' => '0'], []));

        $errors = $form->validation($data + ['pagesize' => 'postcard', 'pagemargin' => '34'], []);
        $this->assertSame(get_string('error:pagemargin', 'confcheckin', 33), $errors['pagemargin']);
        $errors = $form->validation($data + ['pagesize' => 'businesscard', 'pagemargin' => '19'], []);
        $this->assertSame(get_string('error:pagemargin', 'confcheckin', 18), $errors['pagemargin']);
        $errors = $form->validation($data + ['pagesize' => 'a4', 'pagemargin' => '-1'], []);
        $this->assertArrayHasKey('pagemargin', $errors);
        $errors = $form->validation($data + ['pagesize' => 'letter', 'pagemargin' => '5'], []);
        $this->assertArrayHasKey('pagesize', $errors);
    }
}
