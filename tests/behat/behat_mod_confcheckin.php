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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat page names for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_confcheckin extends behat_base {
    /**
     * Converts page names to URLs for steps like 'When I am on the "[identifier]" "[page type]" page'.
     *
     * Recognised page names are:
     * | Type         | Identifier meaning            | Description                          |
     * | Sponsor page | Activity idnumber or its name | Where sponsor staff give guest tickets |
     *
     * @param string $type Which type of page this is, e.g. 'Sponsor page'
     * @param string $identifier The activity's idnumber or name
     * @return moodle_url
     * @throws Exception if the page type is not recognised
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $cm = $this->get_cm_by_activity_name('confcheckin', $identifier);
        return match (strtolower($type)) {
            'sponsor page' => new moodle_url('/mod/confcheckin/sponsor.php', ['id' => $cm->id]),
            default => throw new Exception("Unrecognised confcheckin page type '{$type}'."),
        };
    }
}
