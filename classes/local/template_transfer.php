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

namespace mod_confcheckin\local;

/**
 * Exports an activity's four templates to one file, and imports such a file into another activity.
 *
 * The file is JSON: the templates with their pictures and page settings, the placeholder delimiters
 * they were written with, and the ticket types of the activity, because a badge names ticket types by
 * id ([[ticket_symbol_12]]) and ids differ between activities. An imported file is untrusted input:
 * its HTML is cleaned like a backup's, and its page settings are checked like the form's.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_transfer {
    /** @var string What the file says it is. */
    private const FORMAT = 'mod_confcheckin_templates';

    /** @var int The version of the file's layout this class reads and writes. */
    private const FORMAT_VERSION = 1;

    /**
     * The export file's contents.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @return string JSON
     */
    public static function export(\stdClass $confcheckin): string {
        global $DB;

        $types = [];
        $records = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder ASC, id ASC');
        foreach ($records as $type) {
            $types[] = ['id' => (int) $type->id, 'name' => $type->name, 'markertext' => (string) $type->markertext];
        }
        $templates = [];
        foreach (pdf_generator::VALID_TYPES as $type) {
            $template = template_service::get((int) $confcheckin->id, $type);
            $templates[$type] = array_intersect_key($template, array_flip(template_service::FIELDS));
        }

        return json_encode([
            'format'         => self::FORMAT,
            'formatversion'  => self::FORMAT_VERSION,
            'delimiterstart' => placeholder::delimiter_start(),
            'delimiterend'   => placeholder::delimiter_end(),
            'tickettypes'    => $types,
            'templates'      => $templates,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * The export file's name.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @return string
     */
    public static function filename(\stdClass $confcheckin): string {
        return clean_filename(format_string($confcheckin->name) . '-templates.json');
    }

    /**
     * Reads an export file, refusing anything that is not one.
     *
     * @param string $json The file's contents
     * @return array{templates: array<string, array>, tickettypes: array<int, array{name: string, markertext: string}>}
     *     The templates by type, cleaned and in this site's delimiters, still with the file's ticket type
     *     ids; and the ticket types they use, by that id
     * @throws \moodle_exception
     */
    public static function parse(string $json): array {
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT || !is_array($data['templates'] ?? null)) {
            throw new \moodle_exception('error:templatefile', 'confcheckin');
        }
        if (($data['formatversion'] ?? null) !== self::FORMAT_VERSION) {
            throw new \moodle_exception('error:templatefileversion', 'confcheckin');
        }

        $templates = [];
        $used = [];
        foreach (pdf_generator::VALID_TYPES as $type) {
            $template = $data['templates'][$type] ?? null;
            if ($template === null) {
                continue;
            }
            $template = is_array($template) ? $template : [];
            foreach (template_service::FIELDS as $field) {
                if (!is_scalar($template[$field] ?? null)) {
                    throw new \moodle_exception('error:templatefile', 'confcheckin');
                }
            }
            $errors = template_service::page_errors(
                (string) $template['pagesize'],
                $template['pagemargin'],
                $template['bleed']
            );
            if ($errors) {
                throw new \moodle_exception('error:templatesettings', 'confcheckin', '', implode(' ', $errors));
            }
            // Cleaned last: the file chooses its delimiters, and swapping them could take clean HTML apart.
            $content = template_service::clean_html(self::change_delimiters(
                (string) $template['content'],
                $data['delimiterstart'] ?? null,
                $data['delimiterend'] ?? null
            ));
            foreach (placeholder::names_in($content) as $name) {
                if (preg_match('/^ticket_symbol_([0-9]{1,18})$/', $name, $match)) {
                    $used[(int) $match[1]] = ['name' => '', 'markertext' => ''];
                }
            }
            $templates[$type] = [
                'content'                => $content,
                'presentationinfoformat' => clean_param((string) $template['presentationinfoformat'], PARAM_CLEANHTML),
                'pagesize'               => (string) $template['pagesize'],
                'pagemargin'             => (int) $template['pagemargin'],
                'bleed'                  => (int) $template['bleed'],
            ];
        }
        if (!$templates) {
            throw new \moodle_exception('error:templatefile', 'confcheckin');
        }

        foreach ((array) ($data['tickettypes'] ?? []) as $type) {
            $id = is_array($type) && is_int($type['id'] ?? null) ? $type['id'] : 0;
            if (isset($used[$id])) {
                foreach (['name', 'markertext'] as $field) {
                    $used[$id][$field] = is_string($type[$field] ?? null) ? clean_param($type[$field], PARAM_TEXT) : '';
                }
            }
        }

        return ['templates' => $templates, 'tickettypes' => $used];
    }

    /**
     * Which of an activity's ticket types each of a file's ticket types most likely is: the only
     * one with the same name, or else the only one with the same marker text.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param array[] $filetypes The ticket types from parse(), by the file's id
     * @return array<int, int> The file's id => the activity's id, 0 where there is no single match
     */
    public static function match_types(int $confcheckinid, array $filetypes): array {
        global $DB;

        $own = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckinid], '', 'id, name, markertext');
        $map = [];
        foreach ($filetypes as $id => $filetype) {
            $map[$id] = 0;
            foreach (['name', 'markertext'] as $field) {
                $wanted = trim($filetype[$field]);
                $same = $wanted === '' ? [] : array_filter(
                    $own,
                    static fn (\stdClass $type): bool => trim((string) $type->$field) === $wanted
                );
                if (count($same) === 1) {
                    $map[$id] = (int) reset($same)->id;
                    break;
                }
            }
        }
        return $map;
    }

    /**
     * Saves templates from a file into an activity, replacing its own.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param array $parsed From parse()
     * @param string[] $types The template types to import
     * @param int[] $map The file's ticket type ids => this activity's; a type that maps to
     *     nothing here loses its marker
     * @return string[] The template types saved
     * @throws \moodle_exception if a mapped ticket type is not this activity's
     */
    public static function import(\stdClass $confcheckin, array $parsed, array $types, array $map): array {
        global $DB;

        foreach (array_filter($map) as $id) {
            instance_helper::require_tickettype_in_instance((int) $confcheckin->id, (int) $id);
        }

        $pattern = '/' . preg_quote(placeholder::delimiter_start(), '/') . 'ticket_symbol_([0-9]+)'
            . preg_quote(placeholder::delimiter_end(), '/') . '/';
        $saved = array_values(array_intersect(array_keys($parsed['templates']), $types));
        $transaction = $DB->start_delegated_transaction();
        foreach ($saved as $type) {
            $template = $parsed['templates'][$type];
            $template['content'] = preg_replace_callback($pattern, static function (array $match) use ($map): string {
                $id = (int) ($map[(int) $match[1]] ?? 0);
                return $id ? placeholder::wrap(marker::placeholder_name($id)) : '';
            }, $template['content']);
            template_service::save((int) $confcheckin->id, $type, $template);
        }
        $transaction->allow_commit();

        return $saved;
    }

    /**
     * Rewrites placeholders from the file's delimiters to this site's.
     *
     * @param string $content Template HTML
     * @param mixed $start The file's opening delimiter
     * @param mixed $end The file's closing delimiter
     * @return string Not cleaned
     * @throws \moodle_exception for a delimiter this plugin's settings would not accept
     */
    private static function change_delimiters(string $content, $start, $end): string {
        if (!is_string($start) || !is_string($end) || $start === '' || $end === '') {
            return $content;
        }
        if (!preg_match(placeholder::DELIMITER_PATTERN, $start) || !preg_match(placeholder::DELIMITER_PATTERN, $end)) {
            throw new \moodle_exception('error:templatefile', 'confcheckin');
        }
        if ($start === placeholder::delimiter_start() && $end === placeholder::delimiter_end()) {
            return $content;
        }
        return preg_replace_callback(
            '/' . preg_quote($start, '/') . '(\/?\w+)' . preg_quote($end, '/') . '/',
            static fn (array $match): string => placeholder::wrap($match[1]),
            $content
        );
    }
}
