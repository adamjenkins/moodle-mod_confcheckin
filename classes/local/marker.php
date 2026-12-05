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
 * Ticket type markers (MoodleMoot 2027 spec item 4, 2026-12-05).
 *
 * A ticket type may carry a marker: a short text code (confcheckin_tickettype.markertext)
 * and/or one small image (file area 'marker', itemid = the ticket type id). Every ticket
 * type gets its own template placeholder, ticket_symbol_<ticket type id>, which prints
 * that type's marker on a PDF whose holder holds a ticket of that type in the same
 * activity, and prints nothing otherwise. So a Conference badge carries the Banquet
 * marker only for someone who also holds a Banquet ticket.
 *
 * The placeholder is keyed by the type's id, not its name, so renaming a type never
 * breaks a template that already uses it (names may also hold spaces or Japanese text,
 * which the placeholder pattern, \w+, does not match).
 *
 * Image choice: PNG, JPEG or GIF only (the three formats TCPDF embeds from a data: URI
 * and pdf_generator::inline_images() lets through), one file, printed
 * 36 px high (about 12 mm) with its width kept in proportion. It is embedded as a data:
 * URI, never as a URL or a server path, so pdf_document's refusal to read URLs and files
 * is untouched.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class marker {
    /** @var string File area holding each ticket type's marker image (itemid = ticket type id). */
    public const FILEAREA = 'marker';

    /** @var string Placeholder name prefix; the full name is this plus the ticket type id. */
    public const PLACEHOLDER_PREFIX = 'ticket_symbol_';

    /** @var int Printed height of a marker image on a PDF, in px (TCPDF: about 12 mm). */
    public const IMAGE_HEIGHT_PX = 36;

    /** @var int Longest marker text, matching confcheckin_tickettype.markertext's char(32). */
    public const MAXTEXTLENGTH = 32;

    /** @var string[] Image MIME types a marker may have. */
    public const IMAGE_MIMETYPES = ['image/png', 'image/jpeg', 'image/gif'];

    /**
     * The placeholder name for a ticket type, e.g. ticket_symbol_12.
     *
     * @param int $tickettypeid The confcheckin_tickettype id
     * @return string
     */
    public static function placeholder_name(int $tickettypeid): string {
        return self::PLACEHOLDER_PREFIX . $tickettypeid;
    }

    /**
     * Options for the marker image filemanager on the ticket type form.
     *
     * @return array
     */
    public static function filemanager_options(): array {
        return [
            'subdirs'        => 0,
            'maxfiles'       => 1,
            // No cap of our own: the site and course upload limits apply. The image is
            // printed at a fixed height whatever its file size; a large file only makes
            // bigger PDFs, which the help text warns about.
            'maxbytes'       => 0,
            'accepted_types' => ['.png', '.jpg', '.jpeg', '.gif'],
        ];
    }

    /**
     * The marker image of a ticket type, if it has a usable one: the file at '/', of an
     * allowed image type.
     *
     * @param \context $context The activity's module context
     * @param int $tickettypeid The confcheckin_tickettype id
     * @return \stored_file|null
     */
    public static function get_image_file(\context $context, int $tickettypeid): ?\stored_file {
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'mod_confcheckin', self::FILEAREA, $tickettypeid, 'id', false);
        foreach ($files as $file) {
            if (
                $file->get_filepath() === '/'
                    && in_array($file->get_mimetype(), self::IMAGE_MIMETYPES, true)
            ) {
                return $file;
            }
        }

        return null;
    }

    /**
     * The HTML a ticket type's placeholder prints for a holder: the image (as an inline
     * data: URI) followed by the text. A type with neither prints its name, so a
     * placeholder for a type without a marker still shows what the holder holds.
     *
     * @param \context $context The activity's module context
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @return string HTML, every text part escaped
     */
    public static function render(\context $context, \stdClass $tickettype): string {
        $parts = [];

        $datauri = self::image_data_uri($context, $tickettype);
        if ($datauri !== null) {
            $parts[] = '<img src="' . $datauri . '" alt="' . s(format_string($tickettype->name, true, ['escape' => false]))
                . '" style="height:' . self::IMAGE_HEIGHT_PX . 'px;" />';
        }

        $text = trim((string) ($tickettype->markertext ?? ''));
        if ($text !== '') {
            $parts[] = s($text);
        }

        if (!$parts) {
            return format_string($tickettype->name);
        }

        return implode(' ', $parts);
    }

    /**
     * Every ticket_symbol_<id> placeholder of an activity, for one person: the type's
     * marker where the person holds a ticket of that type in this activity, '' where
     * they do not.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param int $userid The badge holder
     * @return array<string, string> Placeholder name => HTML
     */
    public static function build_placeholders(\stdClass $confcheckin, int $userid): array {
        global $DB;

        $tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder ASC, id ASC');
        if (!$tickettypes) {
            return [];
        }

        $held = array_flip(array_map('intval', $DB->get_fieldset_select(
            'confcheckin_ticket',
            'DISTINCT tickettypeid',
            'confcheckin = :confcheckin AND userid = :userid',
            ['confcheckin' => $confcheckin->id, 'userid' => $userid]
        )));

        $context = null;
        $placeholders = [];
        foreach ($tickettypes as $tickettype) {
            $html = '';
            if (isset($held[(int) $tickettype->id])) {
                if ($context === null) {
                    $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id, $confcheckin->course, false, MUST_EXIST);
                    $context = \context_module::instance($cm->id);
                }
                $html = self::render($context, $tickettype);
            }
            $placeholders[self::placeholder_name((int) $tickettype->id)] = $html;
        }

        return $placeholders;
    }

    /**
     * Deletes a ticket type's marker image (used when the type itself is deleted).
     *
     * @param \context $context The activity's module context
     * @param int $tickettypeid The confcheckin_tickettype id
     * @return void
     */
    public static function delete_image(\context $context, int $tickettypeid): void {
        get_file_storage()->delete_area_files($context->id, 'mod_confcheckin', self::FILEAREA, $tickettypeid);
    }

    /**
     * The marker image as a data: URI, or null if the type has none. Cached per request
     * by ticket type id and timemodified (tickettypes.php updates timemodified on every
     * save, image changes included): the bulk badge ZIP renders the same marker once per
     * holder.
     *
     * @param \context $context The activity's module context
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @return string|null
     */
    private static function image_data_uri(\context $context, \stdClass $tickettype): ?string {
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_confcheckin', 'markerimages');
        $key = (int) $tickettype->id . '_' . (int) ($tickettype->timemodified ?? 0);
        $cached = $cache->get($key);
        if ($cached !== false) {
            return $cached === '' ? null : $cached;
        }

        $datauri = '';
        $file = self::get_image_file($context, (int) $tickettype->id);
        if ($file) {
            $datauri = 'data:' . $file->get_mimetype() . ';base64,' . base64_encode($file->get_content());
        }
        $cache->set($key, $datauri);

        return $datauri === '' ? null : $datauri;
    }
}
