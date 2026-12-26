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
use mod_confcheckin\local\template_service;

/**
 * Web service: saves one PDF template, unless it changed since the caller read it.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_template extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'                   => new external_value(PARAM_INT, 'The confcheckin course-module id'),
            'type'                   => new external_value(PARAM_ALPHA, 'badge, ticket, receipt or certificate'),
            'content'                => new external_value(PARAM_RAW, 'The template HTML, images as data: URIs; it is cleaned'),
            'presentationinfoformat' => new external_value(PARAM_RAW, 'How each talk prints; empty for the title alone'),
            'pagesize'               => new external_value(PARAM_ALPHANUMEXT, 'hagaki, postcard, a6, a4 or businesscard'),
            'pagemargin'             => new external_value(PARAM_INT, 'The margin, in mm'),
            'bleed'                  => new external_value(PARAM_INT, 'The bleed, in mm: 0, 3 or 5'),
            'expectedhash'           => new external_value(PARAM_ALPHANUM, 'The hash get_templates gave for this template'),
        ]);
    }

    /**
     * Saves the template.
     *
     * @param int $cmid The confcheckin course-module id
     * @param string $type The template type
     * @param string $content The template HTML
     * @param string $presentationinfoformat How each talk prints
     * @param string $pagesize The page size
     * @param int $pagemargin The margin, in mm
     * @param int $bleed The bleed, in mm
     * @param string $expectedhash The hash of the template this change was based on
     * @return array
     */
    public static function execute(
        int $cmid,
        string $type,
        string $content,
        string $presentationinfoformat,
        string $pagesize,
        int $pagemargin,
        int $bleed,
        string $expectedhash
    ): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid'                   => $cmid,
            'type'                   => $type,
            'content'                => $content,
            'presentationinfoformat' => $presentationinfoformat,
            'pagesize'               => $pagesize,
            'pagemargin'             => $pagemargin,
            'bleed'                  => $bleed,
            'expectedhash'           => $expectedhash,
        ]);

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/confcheckin:managetemplates', $context);

        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        // The editor's author is trusted on the page; a token is not, so its HTML is cleaned.
        $fields = array_intersect_key($params, array_flip(template_service::FIELDS));
        $fields['content'] = template_service::clean_html($params['content']);
        $fields['presentationinfoformat'] = clean_param($params['presentationinfoformat'], PARAM_CLEANHTML);
        template_service::save((int) $confcheckin->id, $params['type'], $fields, $params['expectedhash']);

        $saved = template_service::get((int) $confcheckin->id, $params['type']);
        return [
            'hash'         => $saved['hash'],
            'timemodified' => $saved['timemodified'],
            'content'      => $saved['content'],
            'warnings'     => template_service::warnings($confcheckin, $fields['content']),
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'hash'         => new external_value(PARAM_ALPHANUM, 'The hash of the saved template'),
            'timemodified' => new external_value(PARAM_INT, 'When it was saved'),
            'content'      => new external_value(PARAM_RAW, 'The template HTML as saved, after cleaning'),
            'warnings'     => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Something in the template that will not print')
            ),
        ]);
    }
}
