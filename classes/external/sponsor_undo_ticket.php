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
use mod_confcheckin\local\sponsor_grant;

/**
 * AJAX-only external function for the sponsor page (sponsor.php).
 * Takes back the sponsor's guest ticket of the person whose badge was just scanned.
 *
 * Needs mod/confcheckin:grantsponsorticket and a place on the sponsor's staff (or managing ticket
 * types); sponsor_grant checks both and binds the sponsor and the pass to the activity of the
 * validated cmid. It answers about the one person scanned and never returns a list (owner,
 * 2026-12-15: "we don't give lists to sponsors, ever").
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sponsor_undo_ticket extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'      => new external_value(PARAM_INT, 'The confcheckin course-module id'),
            'sponsorid' => new external_value(PARAM_INT, 'A sponsor of this activity'),
            'token'     => new external_value(PARAM_ALPHANUM, 'The pass token just scanned'),
            'confirmed' => new external_value(
                PARAM_BOOL,
                'An organiser has seen the warning (outcome confirmundo) that the guest\'s entry goes too',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Takes back the sponsor's guest ticket of the person whose badge was just scanned.
     *
     * @param int $cmid The confcheckin course-module id
     * @param int $sponsorid The sponsor
     * @param string $token The pass token
     * @param bool $confirmed Whether an organiser confirms removing the entry of a guest who is in
     * @return array
     */
    public static function execute(int $cmid, int $sponsorid, string $token, bool $confirmed = false): array {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'sponsorid' => $sponsorid, 'token' => $token, 'confirmed' => $confirmed]
        );

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        self::validate_context($context);
        require_capability('mod/confcheckin:grantsponsorticket', $context);

        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        return sponsor_grant::undo(
            $cm,
            $confcheckin,
            $params['sponsorid'],
            $params['token'],
            (int) $USER->id,
            $params['confirmed']
        );
    }

    /**
     * Returns description of method result value: one person, never a list.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'outcome' => new external_value(PARAM_ALPHA, 'granted, already, hasticket, hasconference, notissuable, '
                . 'allowanceused, undone, '
                . 'nothingtoundo, '
                . 'toolate, alreadyin, confirmundo, unknown or wrongevent'),
            'colour'  => new external_value(PARAM_ALPHA, 'green, amber or red'),
            'title'   => new external_value(PARAM_TEXT, 'The big line: what happened'),
            'name'    => new external_value(PARAM_TEXT, 'The name of the person scanned, or empty'),
            'detail'  => new external_value(PARAM_TEXT, 'A smaller line, or empty'),
            'canundo' => new external_value(PARAM_BOOL, 'Whether Undo is offered'),
        ]);
    }
}
