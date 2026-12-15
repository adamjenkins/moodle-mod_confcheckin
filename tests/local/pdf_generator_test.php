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
 * Tests for \mod_confcheckin\local\pdf_generator: falling back to built-in template
 * content until an organiser configures their own, and producing a real PDF byte
 * stream for every template type.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pdf_generator::class)]
final class pdf_generator_test extends advanced_testcase {
    /**
     * Creates a confcheckin instance and a ticket type/ticket for it, returning
     * [$confcheckin, $tickettype, $ticket, $user].
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass, 3: \stdClass}
     */
    private function create_fixture(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);

        $tickettypeid = $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'   => $confcheckin->id,
            'name'          => 'General',
            'price'         => '0.00',
            'currency'      => 'USD',
            'sortorder'     => 0,
            'visible'       => 1,
            'soldcount'     => 0,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid], '*', MUST_EXIST);

        $user = $this->getDataGenerator()->create_user();
        $ticket = ticket_service::issue_free_ticket((int) $confcheckin->id, $tickettypeid, (int) $user->id);

        return [$confcheckin, $tickettype, $ticket, $user];
    }

    /**
     * get_template_content() returns the built-in fallback when no confcheckin_template
     * row exists yet for a type, and the organiser's own content once one is saved.
     */
    public function test_get_template_content_falls_back_to_default(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin] = $this->create_fixture();

        $fallback = pdf_generator::get_template_content((int) $confcheckin->id, 'badge');
        $this->assertSame(pdf_generator::default_template('badge'), $fallback);
        $this->assertNotSame('', trim($fallback));

        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'badge',
            'content'       => '<p>Custom {{fullname}}</p>',
            'contentformat' => FORMAT_HTML,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        $custom = pdf_generator::get_template_content((int) $confcheckin->id, 'badge');
        $this->assertSame('<p>Custom {{fullname}}</p>', $custom);
    }

    /**
     * A confcheckin_template row whose content is blank (e.g. only whitespace/empty
     * tags after strip_tags()) is treated the same as no row at all -- the built-in
     * fallback is used, not an empty PDF.
     */
    public function test_get_template_content_blank_row_falls_back_to_default(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin] = $this->create_fixture();

        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'ticket',
            'content'       => '<p>&nbsp;</p>',
            'contentformat' => FORMAT_HTML,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        $content = pdf_generator::get_template_content((int) $confcheckin->id, 'ticket');
        $this->assertSame(pdf_generator::default_template('ticket'), $content);
    }

    /**
     * build() produces a real PDF (starting with the %PDF magic bytes) for every
     * valid template type, and rejects an unrecognised one.
     */
    public function test_build_produces_a_real_pdf_for_every_valid_type(): void {
        $this->resetAfterTest();

        [$confcheckin, $tickettype, $ticket, $user] = $this->create_fixture();

        foreach (pdf_generator::VALID_TYPES as $type) {
            $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $user, $type);
            $bytes = $pdf->Output('', 'S');
            $this->assertStringStartsWith('%PDF', $bytes, "Template type '$type' did not produce a PDF");
        }

        $this->expectException(\coding_exception::class);
        pdf_generator::build($confcheckin, $tickettype, $ticket, $user, 'not-a-real-type');
    }

    /**
     * filename() produces a distinct, filesystem-safe name per ticket, so two
     * attendees' badges never collide inside the same ZIP (badges.php).
     */
    public function test_filename_is_distinct_per_ticket(): void {
        $this->resetAfterTest();

        [$confcheckin, , $ticket] = $this->create_fixture();
        $otherticket = (object) ['id' => $ticket->id + 1];

        $name1 = pdf_generator::filename($confcheckin, 'badge', $ticket);
        $name2 = pdf_generator::filename($confcheckin, 'badge', $otherticket);

        $this->assertStringEndsWith('.pdf', $name1);
        $this->assertNotSame($name1, $name2);
    }

    /**
     * inline_images() keeps inline PNG/JPEG/GIF data, inlines a fetched remote image,
     * and drops every <img> TCPDF would otherwise fetch or read off the server's disk:
     * local paths, file://, '@' streams, SVG data (which can carry its own <image href>)
     * and a URL Moodle's curl security settings block.
     */
    public function test_inline_images_keeps_only_inline_image_data(): void {
        $this->resetAfterTest();

        // A valid 1x1 PNG.
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $keep = '<img src="data:image/png;base64,' . $png . '" alt="" />';
        $this->assertSame('<p>' . $keep . '</p>', pdf_generator::inline_images('<p>' . $keep . '</p>'));

        $dropped = [
            '<img src="/etc/hostname.png">',
            '<IMG SRC=\'file:///etc/hostname.png\'>',
            '<img src="@' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>') . '">',
            '<img src="data:image/svg+xml;base64,' . base64_encode('<svg/>') . '">',
            '<img src="relative/logo.png">',
            '<img src="data:image/png;base64,' . $png . '" src="/etc/hostname.png">',
        ];
        foreach ($dropped as $tag) {
            $this->assertSame('<p>ok</p>', pdf_generator::inline_images('<p>' . $tag . 'ok</p>'), $tag);
        }

        // Blocked before any connection is made, so no network is needed. The host is listed
        // as an image host, so this shows the site's blocked hosts still apply to listed hosts.
        set_config('imagehosts', '127.0.0.1', 'mod_confcheckin');
        set_config('curlsecurityblockedhosts', "127.0.0.1\nlocalhost");
        $this->assertSame('<p></p>', pdf_generator::inline_images('<p><img src="http://127.0.0.1:8080/logo.png"></p>'));
        // The core url_blocked event reports the block through debugging().
        $this->assertDebuggingCalled();

        // A remote image that comes back as a real PNG is inlined as a data: URI (from a
        // host the administrator listed: test_inline_images_fetches_only_allowed_hosts()).
        set_config('imagehosts', 'example.com', 'mod_confcheckin');
        \curl::mock_response(base64_decode($png));
        $inlined = pdf_generator::inline_images('<p><img src="https://example.com/logo.png" alt="logo"></p>');
        $this->assertSame('<p><img src="data:image/png;base64,' . $png . '" alt="logo"></p>', $inlined);

        // A remote response that is not an image is dropped.
        \curl::mock_response('{"secret": "metadata"}');
        $this->assertSame('<p></p>', pdf_generator::inline_images('<p><img src="https://example.com/meta.png"></p>'));
    }

    /**
     * build() renders through pdf_document, whose file helpers refuse every URL and
     * every server file except the document's own TCPDF temp files, so template HTML
     * that slips an <img> past inline_images() (or a <link> stylesheet, an "img|" list
     * bullet or an SVG <image>) still cannot make the server fetch or read anything.
     */
    public function test_build_uses_a_pdf_document_that_refuses_external_files(): void {
        $this->resetAfterTest();

        [$confcheckin, $tickettype, $ticket, $user] = $this->create_fixture();
        $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $user, 'badge');
        $this->assertInstanceOf(pdf_document::class, $pdf);

        // The overrides only work while TCPDF still routes its reads through these names.
        $this->assertTrue(method_exists(\TCPDF::class, 'fileExists'));
        $this->assertTrue(method_exists(\TCPDF::class, 'getCachedFileContents'));

        $fileexists = new \ReflectionMethod($pdf, 'fileExists');
        $getcontents = new \ReflectionMethod($pdf, 'getCachedFileContents');
        foreach (['http://127.0.0.1:8080/x.png', 'https://example.com/x.css', __FILE__, 'file://' . __FILE__] as $file) {
            $this->assertFalse($fileexists->invoke($pdf, $file), $file);
            $this->assertFalse($getcontents->invoke($pdf, $file), $file);
        }

        // A temp file named like another document's (different file_id) is refused too.
        make_writable_directory(K_PATH_CACHE);
        $other = K_PATH_CACHE . '__tcpdf_' . md5('someone-else') . '_img_x';
        file_put_contents($other, 'x');
        $this->assertFalse($fileexists->invoke($pdf, $other));
        $this->assertFalse($getcontents->invoke($pdf, $other));
        unlink($other);
    }

    /**
     * Template images are fetched only from this site or from the hosts an administrator
     * lists (preflight 7g, 2026-12-05: any http(s) URL a template author wrote was
     * fetched by the server).
     */
    public function test_inline_images_fetches_only_allowed_hosts(): void {
        global $CFG;
        $this->resetAfterTest();
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $inlined = '<p><img src="data:image/png;base64,' . $png . '"></p>';

        // Not listed: dropped, and never requested (the mock response stays queued).
        \curl::mock_response(base64_decode($png));
        $this->assertSame('<p></p>', pdf_generator::inline_images('<p><img src="https://images.example.org/logo.png"></p>'));

        // Listed by the administrator (one host per line, case ignored).
        set_config('imagehosts', "cdn.example.net\nIMAGES.example.org", 'mod_confcheckin');
        $this->assertSame($inlined, pdf_generator::inline_images('<p><img src="https://images.example.org/logo.png"></p>'));

        // A subdomain of a listed host is not the host.
        \curl::mock_response(base64_decode($png));
        $this->assertSame('<p></p>', pdf_generator::inline_images('<p><img src="https://evil.images.example.org/x.png"></p>'));

        // This site's own address is always allowed.
        $this->assertSame($inlined, pdf_generator::inline_images('<p><img src="' . $CFG->wwwroot . '/logo.png"></p>'));
    }

    /**
     * get_page_setup(): a type with no saved template uses its default page (badge: the
     * 100 x 150 mm postcard; the rest A4); a saved template its own size and margin, the
     * margin held to a third of the shorter side; a saved template with no size A4 (2026-12-14).
     */
    public function test_get_page_setup(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin] = $this->create_fixture();
        $id = (int) $confcheckin->id;

        $this->assertSame(
            ['pagesize' => 'hagaki', 'width' => 100, 'height' => 148, 'margin' => 6, 'bleed' => 0],
            pdf_generator::get_page_setup($id, 'badge')
        );
        foreach (['ticket', 'receipt', 'certificate'] as $type) {
            $this->assertSame(
                ['pagesize' => 'a4', 'width' => 210, 'height' => 297, 'margin' => 15, 'bleed' => 0],
                pdf_generator::get_page_setup($id, $type),
                $type
            );
        }

        $template = (object) [
            'confcheckin'   => $id,
            'templatetype'  => 'badge',
            'content'       => '<p>[[fullname]]</p>',
            'contentformat' => FORMAT_HTML,
            'pagesize'      => 'businesscard',
            'pagemargin'    => 99,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ];
        $template->id = $DB->insert_record('confcheckin_template', $template);
        $this->assertSame(
            ['pagesize' => 'businesscard', 'width' => 91, 'height' => 55, 'margin' => 18, 'bleed' => 0],
            pdf_generator::get_page_setup($id, 'badge')
        );

        $DB->update_record('confcheckin_template', (object) ['id' => $template->id, 'pagesize' => null, 'pagemargin' => null]);
        $this->assertSame(
            ['pagesize' => 'a4', 'width' => 210, 'height' => 297, 'margin' => 15, 'bleed' => 0],
            pdf_generator::get_page_setup($id, 'badge')
        );
    }

    /**
     * build() prints on the template's page: a badge is a 100 x 148 mm hagaki, portrait, a
     * business card 91 x 55 mm landscape, a ticket A4.
     */
    public function test_build_uses_the_page_size(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $tickettype, $ticket, $user] = $this->create_fixture();

        $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $user, 'badge');
        $this->assertEqualsWithDelta(100, $pdf->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(148, $pdf->getPageHeight(), 0.01);
        $this->assertEqualsWithDelta(6, $pdf->getMargins()['left'], 0.01);

        $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $user, 'ticket');
        $this->assertEqualsWithDelta(210, $pdf->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(297, $pdf->getPageHeight(), 0.01);

        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'certificate',
            'content'       => '<p>[[fullname]]</p>',
            'contentformat' => FORMAT_HTML,
            'pagesize'      => 'businesscard',
            'pagemargin'    => 3,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);
        $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $user, 'certificate');
        $this->assertEqualsWithDelta(91, $pdf->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(55, $pdf->getPageHeight(), 0.01);
        $this->assertEqualsWithDelta(3, $pdf->getMargins()['top'], 0.01);
    }

    /**
     * Bold markup prints with the bundled Noto Sans JP Bold: the bold font's glyph set gets
     * the bold characters, and the regular font's the plain ones. (What the page looks like
     * is checked by rendering a sample PDF to an image; see the dev-docs note of 2026-12-14.)
     */
    public function test_bold_markup_uses_the_bold_font(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $tickettype, $ticket, $user] = $this->create_fixture();
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'badge',
            'content'       => '<p><strong>太</strong>細</p><h2>見</h2>',
            'contentformat' => FORMAT_HTML,
            'pagesize'      => 'postcard',
            'pagemargin'    => 6,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $user, 'badge');
        $fontbuffer = new \ReflectionMethod(\TCPDF::class, 'getFontBuffer');
        $bold = $fontbuffer->invoke($pdf, 'notosansjpB');
        $regular = $fontbuffer->invoke($pdf, 'notosansjp');

        $this->assertSame('NotoSansJP-Bold', $bold['name']);
        $this->assertSame('NotoSansJP-Regular', $regular['name']);
        $this->assertArrayHasKey(mb_ord('太'), $bold['subsetchars']);
        $this->assertArrayHasKey(mb_ord('見'), $bold['subsetchars']);
        $this->assertArrayHasKey(mb_ord('細'), $regular['subsetchars']);
        // No "not in the other font" checks: TCPDF also adds a character to a font's subset
        // when it measures text in that font, which writeHTML() does around style changes.
        $this->assertStringContainsString('NotoSansJP-Bold', $pdf->Output('', 'S'));
    }

    /**
     * build_combined() makes one PDF with a page per ticket, on the template's page size,
     * skipping a deleted holder and a ticket of another activity; null when none is left.
     */
    public function test_build_combined_one_page_per_ticket(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $tickettype, $ticket, $user] = $this->create_fixture();
        $tickets = [$ticket->id => $ticket];
        foreach (['moot27cc_b', 'moot27cc_c', 'moot27cc_gone'] as $username) {
            $holder = $this->getDataGenerator()->create_user(['username' => $username]);
            $issued = ticket_service::issue_free_ticket((int) $confcheckin->id, (int) $tickettype->id, (int) $holder->id);
            $tickets[$issued->id] = $issued;
            if ($username === 'moot27cc_gone') {
                delete_user($holder);
            }
        }
        [$other, $othertype, $otherticket] = $this->create_fixture();
        $tickets[$otherticket->id] = $otherticket;

        $pdf = pdf_generator::build_combined($confcheckin, $tickets, 'badge');
        $this->assertNotNull($pdf);
        $this->assertSame(3, $pdf->getNumPages());
        $this->assertEqualsWithDelta(100, $pdf->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(148, $pdf->getPageHeight(), 0.01);
        $this->assertStringStartsWith('%PDF', $pdf->Output('', 'S'));

        $this->assertNull(pdf_generator::build_combined($confcheckin, [$otherticket->id => $otherticket], 'badge'));
        $this->assertNull(pdf_generator::build_combined($confcheckin, [], 'badge'));
        $this->assertSame('My Conference-badges.pdf', pdf_generator::combined_filename(
            (object) ['name' => 'My Conference'],
            'badge'
        ));
    }

    /**
     * The one-PDF download is gated like the ZIP: mod/confcheckin:downloadbadges (a
     * student is refused), and in separate groups a teacher without accessallgroups gets
     * their own group's holders only, an editing teacher everyone (badges.php's path).
     */
    public function test_combined_download_capability_and_groups(): void {
        global $DB;
        $this->resetAfterTest();

        [$cm, $context, $teacher, $ticketa, $ticketb] = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_separate_groups_fixture('mod/confcheckin:downloadbadges');
        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $context, $teacher));

        $student = $this->getDataGenerator()->create_and_enrol($cm->get_course(), 'student');
        $this->setUser($student);
        try {
            instance_helper::require_downloadbadges((int) $cm->id);
            $this->fail('A student must not download every badge');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
            $this->assertStringContainsString(get_string('confcheckin:downloadbadges', 'confcheckin'), $e->getMessage());
        }

        $this->setUser($teacher);
        $this->assertTrue(has_capability('mod/confcheckin:downloadbadges', $context, $teacher));
        $tickets = ticket_service::sort_tickets_by_holder(
            ticket_service::get_download_tickets($confcheckin, 'badge', $cm, (int) $teacher->id),
            'lastname'
        );
        $this->assertSame([(int) $ticketa->id], array_map('intval', array_keys($tickets)));
        $this->assertSame(1, pdf_generator::build_combined($confcheckin, $tickets, 'badge')->getNumPages());

        $editor = $this->getDataGenerator()->create_and_enrol($cm->get_course(), 'editingteacher');
        $this->setUser($editor);
        $tickets = ticket_service::get_download_tickets($confcheckin, 'badge', $cm, (int) $editor->id);
        $this->assertSame(2, pdf_generator::build_combined($confcheckin, $tickets, 'badge')->getNumPages());
    }
}
