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

declare(strict_types=1);

namespace mod_confcheckin\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for several ticket types per person, ticket type markers and their
 * ticket_symbol_<id> placeholders, and the one-badge-per-person rule (MoodleMoot 2027
 * spec item 4, 2026-12-05).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(marker::class)]
#[CoversClass(ticket_service::class)]
#[CoversClass(placeholder::class)]
final class marker_test extends advanced_testcase {
    /** @var string A 1x1 transparent PNG. */
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /**
     * Creates an activity with a Conference and a Banquet ticket type, in that order.
     *
     * @param array $banquet Overrides for the Banquet type
     * @return array{0: \stdClass, 1: \context_module, 2: \stdClass, 3: \stdClass} [$confcheckin, $context, $conference, $banquet]
     */
    private function create_conference(array $banquet = []): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);
        $context = \context_module::instance($cm->id);

        $base = [
            'confcheckin'  => $confcheckin->id,
            'price'        => '0.00',
            'currency'     => 'JPY',
            'capacity'     => null,
            'maxperuser'   => 1,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ];
        $conferenceid = $DB->insert_record('confcheckin_tickettype', (object) array_merge($base, [
            'name' => 'Conference', 'sortorder' => 1, 'markertext' => 'C',
        ]));
        $banquetid = $DB->insert_record('confcheckin_tickettype', (object) array_merge($base, [
            'name' => 'Banquet', 'sortorder' => 2, 'markertext' => 'BANQUET',
        ], $banquet));

        return [
            $DB->get_record('confcheckin', ['id' => $confcheckin->id]),
            $context,
            $DB->get_record('confcheckin_tickettype', ['id' => $conferenceid]),
            $DB->get_record('confcheckin_tickettype', ['id' => $banquetid]),
        ];
    }

    /**
     * Stores a PNG marker image for a ticket type.
     *
     * @param \context $context
     * @param int $tickettypeid
     * @return void
     */
    private function add_marker_image(\context $context, int $tickettypeid): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_confcheckin',
            'filearea'  => marker::FILEAREA,
            'itemid'    => $tickettypeid,
            'filepath'  => '/',
            'filename'  => 'banquet.png',
        ], base64_decode(self::PNG_BASE64));
    }

    /**
     * A person can hold a Conference and a Banquet ticket at once by every issuing
     * route: free claim, purchase, promo code and auto-grant (the organiser's route).
     */
    public function test_one_person_holds_two_types_by_every_route(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, , $conference, $banquet] = $this->create_conference();
        $id = (int) $confcheckin->id;

        $free = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket($id, (int) $conference->id, (int) $free->id);
        ticket_service::issue_free_ticket($id, (int) $banquet->id, (int) $free->id);

        $bought = $this->getDataGenerator()->create_user();
        ticket_service::issue_purchased_ticket($id, (int) $conference->id, (int) $bought->id);
        ticket_service::issue_purchased_ticket($id, (int) $banquet->id, (int) $bought->id);

        $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin' => $id, 'code' => 'CONF2027', 'tickettypeid' => $conference->id, 'timecreated' => time(),
        ]);
        $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin' => $id, 'code' => 'FEAST2027', 'tickettypeid' => $banquet->id, 'timecreated' => time(),
        ]);
        $promo = $this->getDataGenerator()->create_user();
        ticket_service::redeem_promocode($id, 'CONF2027', (int) $promo->id);
        ticket_service::redeem_promocode($id, 'FEAST2027', (int) $promo->id);

        $granted = $this->getDataGenerator()->create_user();
        ticket_service::issue_granted_ticket($id, (int) $conference->id, (int) $granted->id);
        ticket_service::issue_granted_ticket($id, (int) $banquet->id, (int) $granted->id);

        // Mixed routes too: a granted Conference ticket plus a bought Banquet ticket.
        $mixed = $this->getDataGenerator()->create_user();
        ticket_service::issue_granted_ticket($id, (int) $conference->id, (int) $mixed->id);
        ticket_service::issue_purchased_ticket($id, (int) $banquet->id, (int) $mixed->id);

        foreach ([$free, $bought, $promo, $granted, $mixed] as $user) {
            $types = $DB->get_fieldset_select(
                'confcheckin_ticket',
                'tickettypeid',
                'confcheckin = ? AND userid = ?',
                [$id, $user->id]
            );
            sort($types);
            $this->assertSame([(int) $conference->id, (int) $banquet->id], array_map('intval', $types));
        }

        // The per-type limit still applies: a second Banquet ticket is refused.
        $this->expectException(\moodle_exception::class);
        ticket_service::issue_free_ticket($id, (int) $banquet->id, (int) $free->id);
    }

    /**
     * The Banquet placeholder prints the Banquet marker (image and text) on the badge
     * of someone holding both tickets, and nothing on the badge of someone holding
     * only a Conference ticket.
     */
    public function test_placeholder_prints_marker_only_for_holders(): void {
        $this->resetAfterTest();

        [$confcheckin, $context, $conference, $banquet] = $this->create_conference();
        $this->add_marker_image($context, (int) $banquet->id);
        $id = (int) $confcheckin->id;

        $both = $this->getDataGenerator()->create_user();
        $both->conferenceticket = ticket_service::issue_free_ticket($id, (int) $conference->id, (int) $both->id);
        ticket_service::issue_free_ticket($id, (int) $banquet->id, (int) $both->id);

        $only = $this->getDataGenerator()->create_user();
        $only->conferenceticket = ticket_service::issue_free_ticket($id, (int) $conference->id, (int) $only->id);

        $name = marker::placeholder_name((int) $banquet->id);
        $template = '<p>[[fullname]]</p><p>[[' . $name . ']]</p>';

        $bothcontext = placeholder::build_context($confcheckin, $conference, $both->conferenceticket, $both, 'badge');
        $this->assertStringContainsString('BANQUET', $bothcontext[$name]);
        $this->assertStringContainsString('src="data:image/png;base64,' . self::PNG_BASE64 . '"', $bothcontext[$name]);
        $this->assertStringContainsString('BANQUET', placeholder::render($template, $bothcontext));

        $onlycontext = placeholder::build_context($confcheckin, $conference, $only->conferenceticket, $only, 'badge');
        $this->assertArrayHasKey($name, $onlycontext);
        $this->assertSame('', $onlycontext[$name]);
        $this->assertSame('<p>' . fullname($only) . '</p><p></p>', placeholder::render($template, $onlycontext));

        // Both holders' own Conference placeholder prints the Conference marker.
        $conferencename = marker::placeholder_name((int) $conference->id);
        $this->assertSame('C', $bothcontext[$conferencename]);
        $this->assertSame('C', $onlycontext[$conferencename]);
    }

    /**
     * Renaming a ticket type does not change its placeholder: a template written
     * before the rename keeps printing the marker. A type with no marker prints its
     * (escaped) name, and marker text is escaped.
     */
    public function test_placeholder_survives_rename_and_escapes(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, , $conference, $banquet] = $this->create_conference(['markertext' => '<b>B</b>']);
        $id = (int) $confcheckin->id;
        $user = $this->getDataGenerator()->create_user();
        $ticket = ticket_service::issue_free_ticket($id, (int) $conference->id, (int) $user->id);
        ticket_service::issue_free_ticket($id, (int) $banquet->id, (int) $user->id);

        $name = marker::placeholder_name((int) $banquet->id);
        $before = placeholder::build_context($confcheckin, $conference, $ticket, $user, 'badge');
        $this->assertSame('&lt;b&gt;B&lt;/b&gt;', $before[$name]);

        $DB->update_record('confcheckin_tickettype', (object) [
            'id' => $banquet->id, 'name' => 'Gala dinner & party', 'markertext' => null, 'timemodified' => time() + 1,
        ]);
        $after = placeholder::build_context($confcheckin, $conference, $ticket, $user, 'badge');
        $this->assertSame('ticket_symbol_' . $banquet->id, $name);
        $this->assertSame('Gala dinner &amp; party', $after[$name]);
    }

    /**
     * A person holding both tickets gets ONE badge, printed from the ticket whose type
     * comes first in the ticket type order; a Banquet-only holder still gets a badge.
     */
    public function test_one_badge_per_person(): void {
        $this->resetAfterTest();

        [$confcheckin, , $conference, $banquet] = $this->create_conference();
        $id = (int) $confcheckin->id;

        $both = $this->getDataGenerator()->create_user();
        // Banquet first, so issue order cannot decide which ticket is the badge.
        $banquetticket = ticket_service::issue_free_ticket($id, (int) $banquet->id, (int) $both->id);
        $conferenceticket = ticket_service::issue_free_ticket($id, (int) $conference->id, (int) $both->id);

        $guest = $this->getDataGenerator()->create_user();
        $guestticket = ticket_service::issue_free_ticket($id, (int) $banquet->id, (int) $guest->id);

        $nobody = $this->getDataGenerator()->create_user();

        $this->assertSame((int) $conferenceticket->id, (int) ticket_service::get_badge_ticket($id, (int) $both->id)->id);
        $this->assertSame((int) $guestticket->id, (int) ticket_service::get_badge_ticket($id, (int) $guest->id)->id);
        $this->assertNull(ticket_service::get_badge_ticket($id, (int) $nobody->id));

        $badges = ticket_service::get_badge_tickets($id);
        $this->assertEqualsCanonicalizing([(int) $conferenceticket->id, (int) $guestticket->id], array_keys($badges));
        $this->assertArrayNotHasKey((int) $banquetticket->id, $badges);
    }

    /**
     * Only a PNG, JPEG or GIF at the top of the area counts as a marker image.
     */
    public function test_get_image_file_ignores_other_files(): void {
        $this->resetAfterTest();

        [, $context, , $banquet] = $this->create_conference();
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_confcheckin', 'filearea' => marker::FILEAREA,
            'itemid' => $banquet->id, 'filepath' => '/', 'filename' => 'marker.svg',
        ], '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->assertNull(marker::get_image_file($context, (int) $banquet->id));

        $this->add_marker_image($context, (int) $banquet->id);
        $this->assertSame('banquet.png', marker::get_image_file($context, (int) $banquet->id)->get_filename());
    }

    /**
     * The badge PDF of someone holding both tickets is built without error from a
     * template using the placeholder (TCPDF accepts the data: URI image).
     */
    public function test_badge_pdf_builds_with_marker_image(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $context, $conference, $banquet] = $this->create_conference();
        $this->add_marker_image($context, (int) $banquet->id);
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin' => $confcheckin->id, 'templatetype' => 'badge', 'contentformat' => FORMAT_HTML,
            'content' => '<h2>[[fullname]]</h2><p>[[' . marker::placeholder_name((int) $banquet->id) . ']]</p>',
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $user = $this->getDataGenerator()->create_user();
        $ticket = ticket_service::issue_free_ticket((int) $confcheckin->id, (int) $conference->id, (int) $user->id);
        ticket_service::issue_free_ticket((int) $confcheckin->id, (int) $banquet->id, (int) $user->id);

        $pdf = pdf_generator::build($confcheckin, $conference, $ticket, $user, 'badge')->Output('', 'S');
        $this->assertStringStartsWith('%PDF-', $pdf);
        // TCPDF writes an embedded image as an /XObject /Image.
        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    /**
     * A marker image over 100 KB is flagged, one of exactly 100 KB or less is not (owner,
     * 2026-12-05: warn, never block). The warning names the type, escaped, and both sizes.
     */
    public function test_large_image_warning_threshold(): void {
        $this->resetAfterTest();

        [, $context, , $banquet] = $this->create_conference();
        $fs = get_file_storage();
        $cases = [
            'under' => [marker::WARN_IMAGE_BYTES - 1, false],
            'at'    => [marker::WARN_IMAGE_BYTES, false],
            'over'  => [marker::WARN_IMAGE_BYTES + 1, true],
        ];
        foreach ($cases as $label => [$bytes, $expected]) {
            $fs->delete_area_files($context->id, 'mod_confcheckin', marker::FILEAREA, (int) $banquet->id);
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_confcheckin',
                'filearea'  => marker::FILEAREA,
                'itemid'    => (int) $banquet->id,
                'filepath'  => '/',
                'filename'  => 'banquet.png',
            ], str_repeat('x', $bytes));

            $file = marker::get_image_file($context, (int) $banquet->id);
            $this->assertNotNull($file, $label);
            $this->assertSame($bytes, (int) $file->get_filesize(), $label);
            $this->assertSame($expected, marker::is_image_too_large($file), $label);
        }

        $warning = marker::large_image_warning($file, 'Banquet & dinner');
        $this->assertStringContainsString('"Banquet &amp; dinner"', $warning);
        $this->assertStringContainsString(display_size(marker::WARN_IMAGE_BYTES + 1), $warning);
        $this->assertStringContainsString(display_size(marker::WARN_IMAGE_BYTES, 0), $warning);
        // The limit reads as 100 KB (display_size() joins number and unit with a non-breaking space).
        $this->assertMatchesRegularExpression('/^100\\s?KB$/u', display_size(marker::WARN_IMAGE_BYTES, 0));
        $this->assertStringNotContainsString('[[', $warning);
        $this->assertStringNotContainsString('[[', get_string('markerimagetoolargeshort', 'confcheckin', '1 MB'));
    }

    /**
     * Noise image data (which compresses badly, so it is big) in a given format.
     *
     * @param string $format png or jpeg
     * @param int $width Width in px
     * @param int $height Height in px
     * @return string The image file's bytes
     */
    private function noise_image(string $format, int $width, int $height): string {
        mt_srand(42);
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        ob_start();
        $format === 'png' ? imagepng($image) : imagejpeg($image, null, 95);
        return (string) ob_get_clean();
    }

    /**
     * Stores a marker image with the given bytes for a ticket type, replacing any other.
     *
     * @param \context $context The activity's module context
     * @param int $tickettypeid The ticket type id
     * @param string $filename The file name (its extension sets the MIME type)
     * @param string $content The file's bytes
     * @return void
     */
    private function store_marker(\context $context, int $tickettypeid, string $filename, string $content): void {
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_confcheckin', marker::FILEAREA, $tickettypeid);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_confcheckin',
            'filearea'  => marker::FILEAREA,
            'itemid'    => $tickettypeid,
            'filepath'  => '/',
            'filename'  => $filename,
        ], $content);
    }

    /**
     * "Shrink this image" on a marker over 100 KB replaces it with a smaller copy at most
     * 200 px high, in the same format and under the same name, and the next badge
     * renders the new image (the data: URI cache is not stale).
     */
    public function test_shrink_image_over_limit(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [, $context, , $banquet] = $this->create_conference();
        $before = marker::render($context, $banquet);

        foreach (['png' => 'image/png', 'jpeg' => 'image/jpeg'] as $format => $mimetype) {
            $content = $this->noise_image($format, 400, 300);
            $this->assertGreaterThan(marker::WARN_IMAGE_BYTES, strlen($content), $format);
            $this->store_marker($context, (int) $banquet->id, 'banquet.' . $format, $content);

            $result = marker::shrink_image($context, $DB->get_record('confcheckin_tickettype', ['id' => $banquet->id]));

            $this->assertSame('shrunk', $result->status, $format);
            $this->assertSame(strlen($content), $result->oldsize, $format);
            $this->assertLessThan($result->oldsize, $result->newsize, $format);
            $this->assertSame(marker::SHRINK_HEIGHT_PX, $result->height, $format);
            $this->assertSame(267, $result->width, $format);

            $file = marker::get_image_file($context, (int) $banquet->id);
            $this->assertSame('banquet.' . $format, $file->get_filename(), $format);
            $this->assertSame($mimetype, $file->get_mimetype(), $format);
            $this->assertSame($result->newsize, (int) $file->get_filesize(), $format);
            $info = getimagesizefromstring($file->get_content());
            $this->assertSame([267, 200], [$info[0], $info[1]], $format);
            $this->assertSame($mimetype, $info['mime'], $format);
            $this->assertCount(1, get_file_storage()->get_area_files(
                $context->id,
                'mod_confcheckin',
                marker::FILEAREA,
                (int) $banquet->id,
                'id',
                false
            ), $format);

            $after = marker::render($context, $DB->get_record('confcheckin_tickettype', ['id' => $banquet->id]));
            $this->assertStringContainsString(base64_encode($file->get_content()), $after, $format);
            $this->assertNotSame($before, $after, $format);
        }
    }

    /**
     * An image of 100 KB or less is left exactly as it is, as is a missing one.
     */
    public function test_shrink_image_under_limit_is_untouched(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        [, $context, $conference, $banquet] = $this->create_conference();
        $this->assertSame('noimage', marker::shrink_image($context, $conference)->status);

        $content = $this->noise_image('png', 120, 90);
        $this->assertLessThanOrEqual(marker::WARN_IMAGE_BYTES, strlen($content));
        $this->store_marker($context, (int) $banquet->id, 'banquet.png', $content);
        $hash = marker::get_image_file($context, (int) $banquet->id)->get_contenthash();

        $result = marker::shrink_image($context, $banquet);

        $this->assertSame('notlarge', $result->status);
        $this->assertSame($hash, marker::get_image_file($context, (int) $banquet->id)->get_contenthash());
    }

    /**
     * Shrinking needs mod/confcheckin:managetickettypes in the activity: a student is
     * refused and the image is not changed.
     */
    public function test_shrink_image_requires_capability(): void {
        $this->resetAfterTest();

        [, $context, , $banquet] = $this->create_conference();
        $this->store_marker($context, (int) $banquet->id, 'banquet.png', $this->noise_image('png', 400, 300));
        $hash = marker::get_image_file($context, (int) $banquet->id)->get_contenthash();

        $student = $this->getDataGenerator()->create_and_enrol(get_course($context->get_course_context()->instanceid), 'student');
        $this->setUser($student);
        $this->assertFalse(has_capability('mod/confcheckin:managetickettypes', $context));

        try {
            marker::shrink_image($context, $banquet);
            $this->fail('A student must not be able to shrink a marker image.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
            $this->assertStringContainsString(get_capability_string('mod/confcheckin:managetickettypes'), $e->getMessage());
        }
        $this->assertSame($hash, marker::get_image_file($context, (int) $banquet->id)->get_contenthash());
    }

    /**
     * The shrink button opens the confirm page and carries the dialogue's question and the
     * confirmed action URL (with sesskey); the question says what will happen.
     */
    public function test_shrink_button(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        [, $context, , $banquet] = $this->create_conference();
        $this->store_marker($context, (int) $banquet->id, 'banquet.png', $this->noise_image('png', 400, 300));
        $file = marker::get_image_file($context, (int) $banquet->id);

        $html = marker::shrink_button($file, $banquet);

        $this->assertStringContainsString('href="https://www.example.com/moodle/mod/confcheckin/shrinkmarker.php?tickettypeid='
            . $banquet->id . '"', $html);
        $this->assertStringContainsString('confirm=1&amp;sesskey=' . sesskey(), $html);
        $this->assertStringContainsString('>' . get_string('markershrink', 'confcheckin') . '</a>', $html);
        $question = marker::shrink_question($file, (string) $banquet->name);
        $this->assertStringContainsString('200 px', $question);
        $this->assertStringContainsString('not kept', $question);
        $this->assertStringNotContainsString('[[', $question . $html);
    }

    /**
     * A PNG whose header claims more pixels than MAX_SHRINK_PIXELS: a small file (here
     * padded past the 100 KB warning with a text chunk) that GD would need gigabytes to
     * decode. The pixel data is not valid; the header alone decides.
     *
     * @param int $width Claimed width in px
     * @param int $height Claimed height in px
     * @return string PNG bytes
     */
    private function huge_png_header(int $width, int $height): string {
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };
        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0))
            . $chunk('tEXt', "Comment\0" . str_repeat('x', 110 * 1024))
            . $chunk('IDAT', gzcompress(''))
            . $chunk('IEND', '');
    }

    /**
     * Shrinking refuses an image whose pixel count would exhaust memory when decoded,
     * leaving it as it is, instead of a fatal out-of-memory error (preflight 7i,
     * 2026-12-05: imagecreatefromstring() was called on any size).
     */
    public function test_shrink_image_refuses_huge_pixel_count(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [, $context, , $banquet] = $this->create_conference();
        $content = $this->huge_png_header(8000, 8000);
        $this->store_marker($context, (int) $banquet->id, 'banquet.png', $content);
        $before = marker::get_image_file($context, (int) $banquet->id)->get_contenthash();

        $result = marker::shrink_image($context, $DB->get_record('confcheckin_tickettype', ['id' => $banquet->id]));

        $this->assertSame('toobig', $result->status);
        $this->assertSame([8000, 8000], [$result->width, $result->height]);
        $this->assertSame($before, marker::get_image_file($context, (int) $banquet->id)->get_contenthash());
    }

    /**
     * The preview URL on the ticket type page changes when the image does, so a browser
     * never keeps showing the old image from its cache after "Shrink this image"
     * (preflight note, 2026-12-05: the URL stayed the same under a one-day cache).
     */
    public function test_preview_url_changes_when_the_image_does(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [, $context, , $banquet] = $this->create_conference();
        $this->store_marker($context, (int) $banquet->id, 'banquet.png', $this->noise_image('png', 400, 300));
        $before = marker::preview_url($context, marker::get_image_file($context, (int) $banquet->id))->out(false);

        $result = marker::shrink_image($context, $DB->get_record('confcheckin_tickettype', ['id' => $banquet->id]));
        $this->assertSame('shrunk', $result->status);

        $after = marker::preview_url($context, marker::get_image_file($context, (int) $banquet->id))->out(false);
        $this->assertNotSame($before, $after);
        $this->assertStringContainsString('/mod_confcheckin/marker/' . $banquet->id . '/', $after);
    }
}
