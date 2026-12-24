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

namespace mod_confcheckin;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Uninstalling the plugin removes the user preferences it stored.
 *
 * Core's uninstall_plugin() deletes the plugin's tables, settings and files, but not its
 * user preferences, so the table sort preferences (flextable_mod_confcheckin-*) and the
 * scanner's mute choice need the plugin's own xmldb_confcheckin_uninstall().
 *
 * @package    mod_confcheckin
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('xmldb_confcheckin_uninstall')]
final class uninstall_test extends advanced_testcase {
    /**
     * The uninstall hook deletes every user's preferences of the plugin, and nothing else.
     */
    public function test_uninstall_removes_preferences(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $ann = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();
        set_user_preference('flextable_mod_confcheckin-report', '{"sortby":{"lastname":4}}', $ann);
        set_user_preference('flextable_mod_confcheckin-tickettypes', '{"sortby":{"price":3}}', $bob);
        set_user_preference('mod_confcheckin_scannermuted', 1, $bob);
        set_user_preference('flextable_mod_assign_grading-1', '{"sortby":{"lastname":4}}', $ann);

        if (file_exists($CFG->dirroot . '/mod/confcheckin/db/uninstall.php')) {
            require_once($CFG->dirroot . '/mod/confcheckin/db/uninstall.php');
        }
        $this->assertTrue(
            function_exists('xmldb_confcheckin_uninstall'),
            'No uninstall hook: the table sort preferences would be left behind.'
        );
        $this->assertTrue(xmldb_confcheckin_uninstall());

        // Read the table: the user objects above still hold the preferences they cached.
        $exists = fn(\stdClass $user, string $name): bool =>
            $DB->record_exists('user_preferences', ['userid' => $user->id, 'name' => $name]);
        $this->assertFalse($exists($ann, 'flextable_mod_confcheckin-report'));
        $this->assertFalse($exists($bob, 'flextable_mod_confcheckin-tickettypes'));
        $this->assertFalse($exists($bob, 'mod_confcheckin_scannermuted'));
        $this->assertTrue($exists($ann, 'flextable_mod_assign_grading-1'));
    }
}
