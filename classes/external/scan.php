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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_confcheckin\local\scan_service;

/**
 * AJAX-only external function backing the scanner at a checkpoint (scan.php,
 * amd/src/scanner.js): scans a pass and returns green, amber or red with what the door needs.
 *
 * The instance comes from the validated cmid; the checkpoint id from the client is bound to it
 * in scan_service (checkpoint_service::get_in_instance()), and so is the scanned pass.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scan extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'         => new external_value(PARAM_INT, 'The confcheckin course-module id'),
            'checkpointid' => new external_value(PARAM_INT, 'The checkpoint of this activity where the scan happens'),
            'token'        => new external_value(PARAM_ALPHANUM, 'The scanned pass token'),
        ]);
    }

    /**
     * Scans a pass at a checkpoint.
     *
     * @param int $cmid The confcheckin course-module id
     * @param int $checkpointid The checkpoint id
     * @param string $token The scanned pass token
     * @return array
     */
    public static function execute(int $cmid, int $checkpointid, string $token): array {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'checkpointid' => $checkpointid, 'token' => $token]
        );

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        self::validate_context($context);
        require_capability('mod/confcheckin:scancheckin', $context);

        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        $result = scan_service::scan($cm, $confcheckin, $params['checkpointid'], $params['token'], (int) $USER->id);

        return self::result_values($result);
    }

    /**
     * The result the scanner shows, as returned: never the pass, the scan id or anything else.
     *
     * @param array $result A scan_service result
     * @return array
     */
    public static function result_values(array $result): array {
        return [
            'outcome'   => $result['outcome'],
            'colour'    => $result['colour'],
            'title'     => $result['title'],
            'name'      => $result['name'],
            'detail'    => $result['detail'],
            'canwalkin' => (bool) $result['canwalkin'],
            'doortypes' => $result['doortypes'],
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'outcome'   => new external_value(PARAM_ALPHA, 'admitted, walkin, repeat, noticket, unknown or wrongevent'),
            'colour'    => new external_value(PARAM_ALPHA, 'green, amber or red'),
            'title'     => new external_value(PARAM_TEXT, 'The big line: what happened'),
            'name'      => new external_value(PARAM_TEXT, 'The pass holder\'s full name, or empty'),
            'detail'    => new external_value(PARAM_TEXT, 'A smaller line: when admitted before, or the tickets held'),
            'canwalkin' => new external_value(PARAM_BOOL, 'Whether the scanner may let this person in anyway'),
            'doortypes' => new external_multiple_structure(new external_single_structure([
                'id'   => new external_value(PARAM_INT, 'A ticket type that admits here'),
                'name' => new external_value(PARAM_TEXT, 'Its name'),
            ]), 'The door tickets the scanner may issue (noticket only)'),
        ]);
    }
}
