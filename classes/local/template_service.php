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
 * Reads, checks, cleans and saves an activity's four PDF templates.
 *
 * Shared by templates.php, the import page, restore and the template web services, so a template
 * is checked the same way whichever way it arrives. Capabilities are the caller's job, as in the
 * other classes here.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_service {
    /** @var string[] What makes up a template, besides its type. */
    public const FIELDS = ['content', 'presentationinfoformat', 'pagesize', 'pagemargin', 'bleed'];

    /**
     * One template as it prints now: the saved one, or the built-in default.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $type One of pdf_generator::VALID_TYPES
     * @return array{type: string, saved: bool, content: string, contentformat: int, presentationinfoformat: string,
     *     pagesize: string, pagemargin: int, bleed: int, timemodified: int, hash: string}
     * @throws \moodle_exception if the type is not a template type
     */
    public static function get(int $confcheckinid, string $type): array {
        global $DB;

        self::require_type($type);
        $record = $DB->get_record('confcheckin_template', ['confcheckin' => $confcheckinid, 'templatetype' => $type]);
        $setup = pdf_generator::get_page_setup($confcheckinid, $type);
        $template = [
            'type'                   => $type,
            'saved'                  => (bool) $record,
            'content'                => pdf_generator::get_template_content($confcheckinid, $type),
            'contentformat'          => (int) ($record->contentformat ?? FORMAT_HTML),
            'presentationinfoformat' => (string) ($record->presentationinfoformat ?? ''),
            'pagesize'               => $setup['pagesize'],
            'pagemargin'             => $setup['margin'],
            'bleed'                  => $setup['bleed'],
            'timemodified'           => (int) ($record->timemodified ?? 0),
        ];
        $template['hash'] = self::hash($template);

        return $template;
    }

    /**
     * A fingerprint of a template, to notice that it changed since it was read. timemodified has
     * only one-second steps, so two saves in the same second would look the same.
     *
     * @param array $template At least self::FIELDS
     * @return string
     */
    public static function hash(array $template): string {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[] = (string) $template[$field];
        }
        return sha1(json_encode($values, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Checks a template's page settings, for the form, an import and the web services alike.
     *
     * @param string $pagesize A key of pdf_generator::PAGE_SIZES
     * @param mixed $pagemargin The margin, in mm
     * @param mixed $bleed The bleed, in mm
     * @return array<string, string> Error messages keyed by field; empty when all is well
     */
    public static function page_errors(string $pagesize, $pagemargin, $bleed): array {
        if (!isset(pdf_generator::PAGE_SIZES[$pagesize])) {
            return ['pagesize' => get_string('error:pagesize', 'confcheckin')];
        }
        $errors = [];
        $max = pdf_generator::max_margin($pagesize);
        $margin = trim((string) $pagemargin);
        if (!ctype_digit($margin) || (int) $margin > $max) {
            $errors['pagemargin'] = get_string('error:pagemargin', 'confcheckin', $max);
        }
        if (!is_numeric($bleed) || !in_array((int) $bleed, pdf_generator::BLEEDS, true)) {
            $errors['bleed'] = get_string('error:bleed', 'confcheckin', implode(', ', pdf_generator::BLEEDS));
        }
        return $errors;
    }

    /**
     * Saves a template, replacing the one of its type.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $type One of pdf_generator::VALID_TYPES
     * @param array $fields All of self::FIELDS, and optionally contentformat
     * @param string|null $expectedhash The hash of the template the change was based on: when given and the
     *     template is no longer that one, nothing is saved
     * @return void
     * @throws \moodle_exception if a page setting is invalid or the template has changed
     */
    public static function save(int $confcheckinid, string $type, array $fields, ?string $expectedhash = null): void {
        global $DB;

        self::require_type($type);
        $errors = self::page_errors((string) $fields['pagesize'], $fields['pagemargin'], $fields['bleed']);
        if ($errors) {
            throw new \moodle_exception('error:templatesettings', 'confcheckin', '', implode(' ', $errors));
        }

        $lock = \core\lock\lock_config::get_lock_factory('mod_confcheckin')->get_lock("template_{$confcheckinid}_{$type}", 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            if ($expectedhash !== null && !hash_equals(self::get($confcheckinid, $type)['hash'], $expectedhash)) {
                throw new \moodle_exception('error:templatechanged', 'confcheckin');
            }
            $now = time();
            $record = (object) [
                'confcheckin'            => $confcheckinid,
                'templatetype'           => $type,
                'content'                => (string) $fields['content'],
                'contentformat'          => (int) ($fields['contentformat'] ?? FORMAT_HTML),
                'presentationinfoformat' => (string) $fields['presentationinfoformat'],
                'pagesize'               => (string) $fields['pagesize'],
                'pagemargin'             => (int) $fields['pagemargin'],
                'bleed'                  => (int) $fields['bleed'],
                'timemodified'           => $now,
            ];
            $id = $DB->get_field('confcheckin_template', 'id', ['confcheckin' => $confcheckinid, 'templatetype' => $type]);
            if ($id) {
                $record->id = $id;
                $DB->update_record('confcheckin_template', $record);
            } else {
                $record->timecreated = $now;
                $DB->insert_record('confcheckin_template', $record);
            }
        } finally {
            $lock->release();
        }
        // A preview later in this request must see the saved format, not a cached one.
        placeholder::forget_presentationinfo_format($confcheckinid, $type);
    }

    /**
     * Cleans template HTML that did not come from the editor (a backup, an imported file, a web
     * service) like clean_text(), but keeps what a designed template needs and HTMLPurifier would drop:
     *
     * - an `<img>` whose src is an embedded raster image, data:image/png, jpeg or gif in base64
     *   (no SVG, which can carry script). The tag is rebuilt from the checked parts only: the
     *   src, width and height when they are a number with a unit, and a style holding only
     *   width/height; alt is emptied and every other attribute dropped;
     * - TCPDF's page break `<br pagebreak="true" />` (a template with a front and a back);
     * - table and cell sizes in mm, or in part per cents: HTMLPurifier drops the first and cuts
     *   9.09% to 9%, which moves everything on a badge (2026-12-26).
     *
     * Each kept tag is swapped for a random token and each kept size for a whole number, the rest
     * goes through clean_text(), and they go back in place, but only in the text between tags: inside
     * an attribute a kept tag's quotes would end it and start a new one (security review, 2026-12-26).
     *
     * @param string $html Template HTML
     * @return string Clean HTML
     */
    public static function clean_html(string $html): string {
        $kept = [];
        $token = 'CONFCHECKINKEEP' . random_string(12) . 'N';
        $length = '[0-9]+(?:\.[0-9]+)?(?:mm|cm|pt|px|in|%)?';

        $html = preg_replace_callback('/<img\b[^>]*>/i', function (array $match) use (&$kept, $token, $length): string {
            $tag = $match[0];
            if (!preg_match('~\ssrc\s*=\s*"(data:image/(?:png|jpeg|gif);base64,[A-Za-z0-9+/=\s]+)"~i', $tag, $src)) {
                return $tag; // Not an embedded raster image: clean_text() decides.
            }
            $rebuilt = '<img src="' . preg_replace('/\s+/', '', $src[1]) . '"';
            foreach (['width', 'height'] as $attribute) {
                if (preg_match('/\s' . $attribute . '\s*=\s*"(' . $length . ')"/i', $tag, $value)) {
                    $rebuilt .= ' ' . $attribute . '="' . $value[1] . '"';
                }
            }
            if (preg_match('/\sstyle\s*=\s*"((?:\s*(?:width|height)\s*:\s*' . $length . '\s*;?)+)"/i', $tag, $style)) {
                $rebuilt .= ' style="' . preg_replace('/\s+/', '', $style[1]) . '"';
            }
            $key = $token . count($kept) . 'X';
            $kept[$key] = $rebuilt . ' alt="" />';
            return $key;
        }, $html);

        $html = preg_replace_callback('/<br\s+pagebreak\s*=\s*"true"\s*\/?>/i', function () use (&$kept, $token): string {
            $key = $token . count($kept) . 'X';
            $kept[$key] = '<br pagebreak="true" />';
            return $key;
        }, $html);

        $sizes = [];
        $html = preg_replace_callback('/<(?:table|td|th)\b[^>]*>/i', function (array $match) use (&$sizes, $length): string {
            return preg_replace_callback(
                '/(\s(?:width|height)\s*=\s*)"(' . $length . ')"/i',
                function (array $size) use (&$sizes): string {
                    $number = (string) (900000000 + count($sizes));
                    $sizes[$number] = $size[2];
                    return $size[1] . '"' . $number . '"';
                },
                $match[0]
            );
        }, $html);

        $html = preg_replace_callback(
            '/ (width|height)="(9[0-9]{8})"/',
            static fn (array $match): string => ' ' . $match[1] . '="' . ($sizes[$match[2]] ?? $match[2]) . '"',
            clean_text($html, FORMAT_HTML)
        );

        // HTMLPurifier writes a > inside an attribute as &gt;, so this matches whole tags.
        $html = preg_replace_callback(
            '/<[^>]*>/',
            static fn (array $match): string => str_replace(array_keys($kept), '', $match[0]),
            $html
        );
        return strtr($html, $kept);
    }

    /**
     * Puts the images of an editor's draft area into the template itself, as data: URIs, which is how
     * a template holds its images. TinyMCE uploads every embedded image it finds to the draft area and
     * points the HTML there, so they come back this way (2026-12-26).
     *
     * @param string $html The submitted template HTML
     * @param int $draftitemid The editor's draft item id; the current user's own draft area is read
     * @return array{0: string, 1: string[]} The HTML, and the names of files that are not PNG, JPEG or
     *     GIF images, whose tags stay as they were and print nothing
     */
    public static function embed_draft_images(string $html, int $draftitemid): array {
        global $CFG, $USER;
        require_once($CFG->libdir . '/filelib.php');

        $refused = [];
        $context = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $html = file_rewrite_urls_to_pluginfile($html, $draftitemid);
        $html = preg_replace_callback(
            '~(\ssrc\s*=\s*)"@@PLUGINFILE@@/([^"?]+)[^"]*"~i',
            function (array $match) use ($fs, $context, $draftitemid, &$refused): string {
                $name = rawurldecode(html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $file = $fs->get_file($context->id, 'user', 'draft', $draftitemid, '/', $name);
                $content = $file ? $file->get_content() : '';
                $info = $content !== '' ? @getimagesizefromstring($content) : false;
                if (!$info || !in_array($info['mime'], pdf_generator::INLINE_IMAGE_TYPES, true)) {
                    $refused[] = $name;
                    return $match[0];
                }
                return $match[1] . '"data:' . $info['mime'] . ';base64,' . base64_encode($content) . '"';
            },
            $html
        );

        return [$html, array_values(array_unique($refused))];
    }

    /**
     * What would not print in a template, in words: placeholders this activity does not have, and
     * images the PDF leaves out.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param string $content Template HTML
     * @return string[] Plain text messages
     */
    public static function warnings(\stdClass $confcheckin, string $content): array {
        $warnings = [];
        $known = array_merge(
            array_keys(placeholder::sample_context($confcheckin, 'badge')),
            array_map(static fn (string $name): string => 'if' . $name, placeholder::CONDITIONAL_BLOCKS)
        );
        $unknown = array_values(array_diff(placeholder::names_in($content), $known));
        if ($unknown) {
            $warnings[] = get_string('templatewarning:placeholders', 'confcheckin', implode(', ', $unknown));
        }
        $dropped = pdf_generator::count_dropped_images($content);
        if ($dropped) {
            $warnings[] = get_string('templatewarning:images', 'confcheckin', $dropped);
        }
        return $warnings;
    }

    /**
     * Throws unless $type is a template type.
     *
     * @param string $type A template type
     * @return void
     * @throws \moodle_exception
     */
    public static function require_type(string $type): void {
        if (!in_array($type, pdf_generator::VALID_TYPES, true)) {
            throw new \moodle_exception('error:invalidtemplatetype', 'confcheckin');
        }
    }
}
