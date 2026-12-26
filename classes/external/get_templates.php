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
use mod_confcheckin\local\pdf_generator;
use mod_confcheckin\local\placeholder;
use mod_confcheckin\local\template_service;

/**
 * Web service: an activity's four PDF templates, saved or built in.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_templates extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The confcheckin course-module id'),
        ]);
    }

    /**
     * Reads the templates.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array
     */
    public static function execute(int $cmid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/confcheckin:managetemplates', $context);

        return [
            'pluginversion'  => (int) get_config('mod_confcheckin', 'version'),
            'delimiterstart' => placeholder::delimiter_start(),
            'delimiterend'   => placeholder::delimiter_end(),
            'templates'      => array_map(
                static fn (string $type): array => template_service::get((int) $cm->instance, $type),
                pdf_generator::VALID_TYPES
            ),
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'pluginversion'  => new external_value(PARAM_INT, 'The installed version of mod_confcheckin'),
            'delimiterstart' => new external_value(PARAM_RAW, 'What opens a placeholder, normally [['),
            'delimiterend'   => new external_value(PARAM_RAW, 'What closes a placeholder, normally ]]'),
            'templates'      => new external_multiple_structure(new external_single_structure([
                'type'                   => new external_value(PARAM_ALPHA, 'badge, ticket, receipt or certificate'),
                'saved'                  => new external_value(PARAM_BOOL, 'False while the built-in default is used'),
                'content'                => new external_value(PARAM_RAW, 'The template HTML'),
                'contentformat'          => new external_value(PARAM_INT, 'The text format; PDFs always read it as HTML'),
                'presentationinfoformat' => new external_value(PARAM_RAW, 'How each talk prints; empty for the title alone'),
                'pagesize'               => new external_value(PARAM_ALPHANUMEXT, 'hagaki, postcard, a6, a4 or businesscard'),
                'pagemargin'             => new external_value(PARAM_INT, 'The margin, in mm'),
                'bleed'                  => new external_value(PARAM_INT, 'The bleed, in mm'),
                'timemodified'           => new external_value(PARAM_INT, 'When it was saved, 0 if never'),
                'hash'                   => new external_value(PARAM_ALPHANUM, 'Send it back when saving a change'),
            ])),
        ]);
    }
}
