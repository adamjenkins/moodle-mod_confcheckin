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

namespace mod_confcheckin\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_confcheckin\local\scan_service;

/**
 * AJAX-only external function for the scanner's red result: Issues a door ticket after a red scan and admits the person with it.
 *
 * Needs mod/confcheckin:scancheckin and mod/confcheckin:admitwalkin. The checkpoint, the ticket
 * type and the pass are bound to the activity of the validated cmid in scan_service, and the
 * holder to the scanner's groups. Returns what scan returns.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_door_ticket extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'         => new external_value(PARAM_INT, 'The confcheckin course-module id'),
            'checkpointid' => new external_value(PARAM_INT, 'The checkpoint of this activity'),
            'token'        => new external_value(PARAM_ALPHANUM, 'The pass token just scanned'),
            'tickettypeid' => new external_value(PARAM_INT, 'A ticket type of this activity that admits at the checkpoint'),
            'note'         => new external_value(PARAM_TEXT, 'The door staff\'s note', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Issues a door ticket after a red scan and admits the person with it.
     *
     * @param int $cmid The confcheckin course-module id
     * @param int $checkpointid The checkpoint id
     * @param string $token The pass token
     * @param int $tickettypeid The ticket type
     * @param string $note The note
     * @return array
     */
    public static function execute(int $cmid, int $checkpointid, string $token, int $tickettypeid, string $note = ''): array {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'checkpointid' => $checkpointid, 'token' => $token, 'tickettypeid' => $tickettypeid, 'note' => $note]
        );

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        self::validate_context($context);
        require_capability('mod/confcheckin:scancheckin', $context);
        require_capability('mod/confcheckin:admitwalkin', $context);

        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        $result = scan_service::issue_door_ticket(
            $cm,
            $confcheckin,
            $params['checkpointid'],
            $params['token'],
            $params['tickettypeid'],
            $params['note'],
            (int) $USER->id
        );

        return scan::result_values($result);
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return scan::execute_returns();
    }
}
