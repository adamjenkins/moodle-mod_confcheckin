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
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\pdf_generator;
use mod_confcheckin\local\placeholder;
use mod_confcheckin\local\template_service;

/**
 * Web service: the PDF of a template, saved or not, for a made-up holder or a real ticket.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_template extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $saved = 'the saved one if left out';
        return new external_function_parameters([
            'cmid'                   => new external_value(PARAM_INT, 'The confcheckin course-module id'),
            'type'                   => new external_value(PARAM_ALPHA, 'badge, ticket, receipt or certificate'),
            'ticketid'               => new external_value(
                PARAM_INT,
                'Print this ticket, which needs the right to download it; 0 for a made-up holder',
                VALUE_DEFAULT,
                0
            ),
            'tickettypeids'          => new external_multiple_structure(
                new external_value(PARAM_INT, 'A ticket type id'),
                'The ticket types the made-up holder holds; none for the activity\'s first',
                VALUE_DEFAULT,
                []
            ),
            'content'                => new external_value(PARAM_RAW, "HTML; $saved", VALUE_DEFAULT, null, NULL_ALLOWED),
            'presentationinfoformat' => new external_value(PARAM_RAW, "Talks; $saved", VALUE_DEFAULT, null, NULL_ALLOWED),
            'pagesize'               => new external_value(PARAM_ALPHANUMEXT, "Paper; $saved", VALUE_DEFAULT, null, NULL_ALLOWED),
            'pagemargin'             => new external_value(PARAM_INT, "Margin in mm; $saved", VALUE_DEFAULT, null, NULL_ALLOWED),
            'bleed'                  => new external_value(PARAM_INT, "Bleed in mm; $saved", VALUE_DEFAULT, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Builds the PDF. Nothing is saved.
     *
     * @param int $cmid The confcheckin course-module id
     * @param string $type The template type
     * @param int $ticketid A ticket of this activity, or 0
     * @param int[] $tickettypeids Ticket types of this activity
     * @param string|null $content Template HTML
     * @param string|null $presentationinfoformat How each talk prints
     * @param string|null $pagesize The page size
     * @param int|null $pagemargin The margin, in mm
     * @param int|null $bleed The bleed, in mm
     * @return array
     */
    public static function execute(
        int $cmid,
        string $type,
        int $ticketid = 0,
        array $tickettypeids = [],
        ?string $content = null,
        ?string $presentationinfoformat = null,
        ?string $pagesize = null,
        ?int $pagemargin = null,
        ?int $bleed = null
    ): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid'                   => $cmid,
            'type'                   => $type,
            'ticketid'               => $ticketid,
            'tickettypeids'          => $tickettypeids,
            'content'                => $content,
            'presentationinfoformat' => $presentationinfoformat,
            'pagesize'               => $pagesize,
            'pagemargin'             => $pagemargin,
            'bleed'                  => $bleed,
        ]);

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/confcheckin:managetemplates', $context);

        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        $template = template_service::get((int) $confcheckin->id, $params['type']);
        foreach (template_service::FIELDS as $field) {
            $template[$field] = $params[$field] ?? $template[$field];
        }
        if ($params['content'] !== null) {
            // As save_template cleans it, so that the preview is what saving would print.
            $template['content'] = template_service::clean_html($template['content']);
        }
        $template['presentationinfoformat'] = clean_param($template['presentationinfoformat'], PARAM_CLEANHTML);
        $errors = template_service::page_errors($template['pagesize'], $template['pagemargin'], $template['bleed']);
        if ($errors) {
            throw new \moodle_exception('error:templatesettings', 'confcheckin', '', implode(' ', $errors));
        }

        if ($params['ticketid']) {
            $ticket = $DB->get_record('confcheckin_ticket', ['id' => $params['ticketid'], 'confcheckin' => $confcheckin->id]);
            if (!$ticket) {
                throw new \moodle_exception('error:invalidticket', 'confcheckin');
            }
            instance_helper::require_ticket_download($cm, $context, $ticket, $params['type'], (int) $USER->id);
            $values = placeholder::build_context(
                $confcheckin,
                instance_helper::require_tickettype_in_instance((int) $confcheckin->id, (int) $ticket->tickettypeid),
                $ticket,
                \core_user::get_user((int) $ticket->userid, '*', MUST_EXIST),
                $params['type'],
                $template['presentationinfoformat']
            );
        } else {
            $types = array_map(
                static fn (int $id): \stdClass => instance_helper::require_tickettype_in_instance((int) $confcheckin->id, $id),
                array_unique($params['tickettypeids'])
            );
            $values = placeholder::sample_context($confcheckin, $params['type'], $template['presentationinfoformat'], $types);
        }

        $pdf = pdf_generator::build_preview($confcheckin, $params['type'], $template, $values);
        $pages = $pdf->getNumPages();
        return [
            'filename' => clean_filename($params['type'] . '-preview.pdf'),
            'mimetype' => 'application/pdf',
            'pages'    => $pages,
            'content'  => base64_encode($pdf->Output('', 'S')),
            'warnings' => template_service::warnings($confcheckin, $template['content']),
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'filename' => new external_value(PARAM_FILE, 'A name for the file'),
            'mimetype' => new external_value(PARAM_RAW, 'application/pdf'),
            'pages'    => new external_value(PARAM_INT, 'How many pages one ticket takes'),
            'content'  => new external_value(PARAM_RAW, 'The PDF, base64 encoded'),
            'warnings' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Something in the template that will not print')
            ),
        ]);
    }
}
