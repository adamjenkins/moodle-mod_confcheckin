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

    /**
     * @var int Marker images bigger than this (100 KB) are saved but warned about: each one is
     * embedded whole in every badge PDF, so a big one makes the bulk badge export huge and slow.
     */
    public const WARN_IMAGE_BYTES = 102400;

    /**
     * @var int Height the optional "Shrink this image" action resizes a marker image to, in px:
     * about 400 dpi at the 12 mm print height, so still sharp on the badge.
     */
    public const SHRINK_HEIGHT_PX = 200;

    /**
     * @var int The most pixels "Shrink this image" decodes (40 megapixels, 8000 x 5000). GD holds
     * the whole image in memory at about 4 bytes a pixel, so a small but huge-dimensioned
     * file would end the request with a fatal out-of-memory error; above this the shrink
     * is refused with a message instead (preflight 7i, 2026-12-05). A safety limit only:
     * such an image can still be uploaded and used.
     */
    public const MAX_SHRINK_PIXELS = 40000000;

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
     * Whether a marker image is over the warning size (WARN_IMAGE_BYTES). Exactly 100 KB is
     * not over. Used only to warn: a large image is never refused or resized.
     *
     * @param \stored_file $file The marker image
     * @return bool
     */
    public static function is_image_too_large(\stored_file $file): bool {
        return (int) $file->get_filesize() > self::WARN_IMAGE_BYTES;
    }

    /**
     * The warning shown for a marker image over the warning size.
     *
     * @param \stored_file $file The marker image
     * @param string $tickettypename The ticket type's name as stored
     * @return string HTML-safe text (the name is formatted and escaped)
     */
    public static function large_image_warning(\stored_file $file, string $tickettypename): string {
        return get_string('markerimagetoolarge', 'mod_confcheckin', (object) [
            'name'  => s(format_string($tickettypename, true, ['escape' => false])),
            'size'  => display_size((int) $file->get_filesize()),
            'limit' => display_size(self::WARN_IMAGE_BYTES, 0),
        ]);
    }

    /**
     * The optional "Shrink this image" action (owner, 2026-12-05: offered with the size
     * warning, never automatic): replaces a ticket type's marker image, when it is over the
     * warning size, by a copy at most SHRINK_HEIGHT_PX high, in the same format (PNG, JPEG or
     * GIF) and under the same name. The original is not kept. If the copy would not be
     * smaller, the original stays.
     *
     * Core's resize_image_from_image() always writes PNG, which would turn a JPEG photo into
     * a bigger PNG, so GD is called directly to keep the format.
     *
     * @param \context $context The activity's module context
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @return \stdClass status ('shrunk', 'notsmaller', 'notlarge', 'toobig', 'unreadable', 'noimage'),
     *     oldsize, newsize, width, height (the new size and dimensions when shrunk, else the old)
     */
    public static function shrink_image(\context $context, \stdClass $tickettype): \stdClass {
        global $DB;

        require_capability('mod/confcheckin:managetickettypes', $context);

        $result = (object) ['status' => 'noimage', 'oldsize' => 0, 'newsize' => 0, 'width' => 0, 'height' => 0];
        $file = self::get_image_file($context, (int) $tickettype->id);
        if (!$file) {
            return $result;
        }
        $result->oldsize = $result->newsize = (int) $file->get_filesize();

        $content = $file->get_content();
        $info = @getimagesizefromstring($content);
        if ($info) {
            [$result->width, $result->height] = [(int) $info[0], (int) $info[1]];
        }
        if (!self::is_image_too_large($file)) {
            $result->status = 'notlarge';
            return $result;
        }

        if ($info && $result->width * $result->height > self::MAX_SHRINK_PIXELS) {
            $result->status = 'toobig';
            return $result;
        }

        $data = $info ? self::resize_image_data($content, $file->get_mimetype(), (int) $info[0], (int) $info[1]) : null;
        if ($data === null) {
            $result->status = 'unreadable';
            return $result;
        }
        if (strlen($data['content']) >= $result->oldsize) {
            $result->status = 'notsmaller';
            return $result;
        }

        $record = [
            'contextid' => $file->get_contextid(),
            'component' => $file->get_component(),
            'filearea'  => $file->get_filearea(),
            'itemid'    => $file->get_itemid(),
            'filepath'  => $file->get_filepath(),
            'filename'  => $file->get_filename(),
            'userid'    => $file->get_userid(),
            'author'    => $file->get_author(),
            'license'   => $file->get_license(),
        ];
        $file->delete();
        get_file_storage()->create_file_from_string($record, $data['content']);

        // The data: URI cache is keyed by timemodified; move it on and drop this request's copy.
        $DB->set_field('confcheckin_tickettype', 'timemodified', time(), ['id' => $tickettype->id]);
        \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_confcheckin', 'markerimages')->purge();

        $result->status = 'shrunk';
        $result->newsize = strlen($data['content']);
        $result->width = $data['width'];
        $result->height = $data['height'];

        return $result;
    }

    /**
     * Resizes image data to at most SHRINK_HEIGHT_PX high (never enlarging), keeping its
     * format and, for PNG and GIF, its transparency.
     *
     * @param string $content The image file's bytes
     * @param string $mimetype image/png, image/jpeg or image/gif
     * @param int $width The image's width in px
     * @param int $height The image's height in px
     * @return array{content: string, width: int, height: int}|null Null if GD cannot read or write it
     */
    private static function resize_image_data(string $content, string $mimetype, int $width, int $height): ?array {
        if ($width < 1 || $height < 1 || !function_exists('imagecreatefromstring')) {
            return null;
        }
        // Up to MAX_SHRINK_PIXELS at 4 bytes a pixel, plus the copy being written.
        raise_memory_limit(MEMORY_EXTRA);
        $source = @imagecreatefromstring($content);
        if (!$source) {
            return null;
        }

        $newheight = min($height, self::SHRINK_HEIGHT_PX);
        $newwidth = max(1, (int) round($width * $newheight / $height));
        $image = imagecreatetruecolor($newwidth, $newheight);
        if ($mimetype === 'image/jpeg') {
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        } else {
            imagealphablending($image, false);
            $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
            imagefill($image, 0, 0, $transparent);
            imagesavealpha($image, true);
            if ($mimetype === 'image/gif') {
                imagecolortransparent($image, $transparent);
            }
        }
        imagecopyresampled($image, $source, 0, 0, 0, 0, $newwidth, $newheight, $width, $height);

        ob_start();
        $written = match ($mimetype) {
            'image/png'  => imagepng($image, null, 9),
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/gif'  => imagegif($image),
            default      => false,
        };
        $data = ob_get_clean();

        return ($written && $data !== false && $data !== '')
            ? ['content' => $data, 'width' => $newwidth, 'height' => $newheight]
            : null;
    }

    /**
     * The "Shrink this image" button shown with the size warning. Its link opens the
     * confirm page (shrinkmarker.php), which works without JavaScript; the
     * mod_confcheckin/shrinkmarker module shows the same question in a dialogue instead
     * and goes straight to the confirmed action URL.
     *
     * @param \stored_file $file The marker image
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @return string HTML
     */
    public static function shrink_button(\stored_file $file, \stdClass $tickettype): string {
        $url = new \moodle_url('/mod/confcheckin/shrinkmarker.php', ['tickettypeid' => (int) $tickettype->id]);
        $confirmurl = new \moodle_url($url, ['confirm' => 1, 'sesskey' => sesskey()]);

        return \html_writer::link($url, get_string('markershrink', 'confcheckin'), [
            'class'           => 'btn btn-sm btn-secondary mod_confcheckin-shrinkmarker',
            'data-action'     => 'mod_confcheckin-shrinkmarker',
            'data-confirmurl' => $confirmurl->out(false),
            'data-title'      => get_string('markershrinktitle', 'confcheckin'),
            'data-question'   => self::shrink_question($file, (string) $tickettype->name),
            'data-continue'   => get_string('continue'),
        ]);
    }

    /**
     * The confirm question for shrinking a marker image: what will happen, then
     * "Do you wish to continue?".
     *
     * @param \stored_file $file The marker image
     * @param string $tickettypename The ticket type's name as stored
     * @return string HTML-safe text
     */
    public static function shrink_question(\stored_file $file, string $tickettypename): string {
        return get_string('markershrinkconfirm', 'confcheckin', (object) [
            'name'   => s(format_string($tickettypename, true, ['escape' => false])),
            'size'   => display_size((int) $file->get_filesize()),
            'height' => self::SHRINK_HEIGHT_PX,
        ]);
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
     * The URL of a marker image's preview on the ticket type page, served by
     * confcheckin_pluginfile(), with a revision so a changed image is never shown stale.
     *
     * @param \context $context The activity's module context
     * @param \stored_file $file The marker image, from get_image_file()
     * @return \moodle_url
     */
    public static function preview_url(\context $context, \stored_file $file): \moodle_url {
        $url = \moodle_url::make_pluginfile_url(
            $context->id,
            'mod_confcheckin',
            self::FILEAREA,
            (int) $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
        // The file is served with a one-day browser cache under the same name after
        // "Shrink this image" or a re-upload, so the URL names the content: a changed image
        // is a new URL. pluginfile.php ignores the parameter.
        $url->param('rev', substr($file->get_contenthash(), 0, 12));
        return $url;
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
     * @param int[]|null $heldtypeids The ticket types to show as held, for a made-up holder; null to
     *     read the holder's tickets
     * @return array<string, string> Placeholder name => HTML
     */
    public static function build_placeholders(\stdClass $confcheckin, int $userid, ?array $heldtypeids = null): array {
        global $DB;

        $tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder ASC, id ASC');
        if (!$tickettypes) {
            return [];
        }

        $held = array_flip($heldtypeids ?? array_map('intval', $DB->get_fieldset_select(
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
