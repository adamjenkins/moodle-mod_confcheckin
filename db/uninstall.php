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
 * Uninstall hook for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Deletes every user's preferences of this plugin, the table sorts (flextable_mod_confcheckin-*)
 * and the scanner's mute choice (mod_confcheckin_scannermuted), which core's
 * uninstall_plugin() leaves behind: it removes a plugin's tables, settings and files, not
 * its user preferences.
 *
 * @return bool
 */
function xmldb_confcheckin_uninstall() {
    global $DB;

    $names = \mod_confcheckin\table\array_table::preference_names();
    $names[] = \mod_confcheckin\output\scanner::MUTE_PREFERENCE;
    [$insql, $params] = $DB->get_in_or_equal(array_values($names));
    $preferences = $DB->get_recordset_select('user_preferences', "name $insql", $params, '', 'id, userid, name');
    foreach ($preferences as $preference) {
        // Through core's API, so the cached preferences of a logged-in user are refreshed too.
        unset_user_preference($preference->name, (int) $preference->userid);
    }
    $preferences->close();

    return true;
}
