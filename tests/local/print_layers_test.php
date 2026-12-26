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
 * Tests for the badge print layers (2026-12-14): the blank stock (static art only, one page) and
 * the details print (each holder's own content only), cut from one layout
 * (pdf_generator::build_layer(), pdf_document::layer_content(), placeholder::render()'s marks).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pdf_generator::class)]
#[CoversClass(pdf_document::class)]
#[CoversClass(placeholder::class)]
final class print_layers_test extends advanced_testcase {
    /** @var string A badge whose holder content sits in a fixed-height cell, between two static lines. */
    private const FIXED_TEMPLATE = '<p>STATICHEAD</p><table cellpadding="0" cellspacing="0"><tr>'
        . '<td height="70mm"><span style="font-size:20pt;">[[lastname]]</span><br>'
        . '<span style="font-size:7pt;">[[firstname]] [[institution]]</span><br>[[qrtoken]]'
        . '<table cellpadding="0" cellspacing="0" width="100%"><tr><td align="right">[[qrcodesmall]]</td></tr></table>'
        . '</td></tr><tr><td>STATICFOOT [[confcheckinname]]</td></tr></table>';

    /**
     * An activity with a badge template, a ticket type and a ticket for each named holder.
     *
     * @param string $template Badge template content
     * @param array[] $holders Profile fields of each holder
     * @return array{0: \stdClass, 1: \stdClass[], 2: \stdClass[], 3: \stdClass} [$confcheckin, $tickets, $users, $course]
     */
    private function create_activity(string $template, array $holders): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id, 'name' => 'Moot']);
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin' => $confcheckin->id, 'templatetype' => 'badge', 'content' => $template,
            'contentformat' => FORMAT_HTML, 'pagesize' => 'postcard', 'pagemargin' => 6,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $typeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'General', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 0, 'visible' => 1, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $tickets = [];
        $users = [];
        foreach ($holders as $fields) {
            $user = $this->getDataGenerator()->create_user($fields);
            $ticket = ticket_service::issue_free_ticket((int) $confcheckin->id, $typeid, (int) $user->id);
            $tickets[$ticket->id] = $ticket;
            $users[] = $user;
        }

        return [$confcheckin, $tickets, $users, $course];
    }

    /**
     * A PDF's bytes with its streams left uncompressed, so text can be looked for.
     *
     * @param \pdf $pdf
     * @return string
     */
    private function bytes(\pdf $pdf): string {
        $pdf->setCompression(false);
        return $pdf->Output('', 'S');
    }

    /**
     * Text as the bundled Unicode font writes it into a content stream (UTF-16BE).
     *
     * @param string $text Plain ASCII text
     * @return string
     */
    private function utf16(string $text): string {
        return mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
    }

    /**
     * The lines of a content stream that draw text or an image, with image names numbered out.
     *
     * @param string $stream
     * @param bool $spaces Whether to keep text of spaces, which leaves no ink (pdf_document
     *        keeps it in both layers)
     * @return string[] Sorted
     */
    private function painting(string $stream, bool $spaces = false): array {
        preg_match_all('/^.*(?: TJ ET Q| Do Q)$/m', $stream, $lines);
        $lines = $spaces ? $lines[0] : preg_grep('/\[\((?:\x00\x20)+\)\] TJ ET Q$/', $lines[0], PREG_GREP_INVERT);
        $lines = preg_replace('#/I\d+#', '/I', $lines);
        sort($lines);
        return $lines;
    }

    /**
     * Where a content stream puts its ink: each image placement, and for each line of text its
     * height on the page, where it starts and what it says. A run of text the marks split into
     * pieces (at a span) draws the same ink, so pieces on one line are put back together.
     *
     * @param string $stream
     * @return string[] Sorted
     */
    private function ink(string $stream): array {
        $ink = [];
        $text = [];
        foreach ($this->painting($stream, true) as $line) {
            if (preg_match('/BT ([0-9.]+) ([0-9.]+) Td \[\((.*)\)\] TJ ET Q$/s', $line, $m)) {
                $text[$m[2]][] = [(float) $m[1], $m[3]];
            } else {
                $ink[] = $line;
            }
        }
        foreach ($text as $y => $pieces) {
            usort($pieces, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $ink[] = sprintf('text at %s from %.3F: %s', $y, $pieces[0][0], bin2hex(implode('', array_column($pieces, 1))));
        }
        sort($ink);
        return $ink;
    }

    /**
     * The blank stock is one page of the template's static art: no holder's name, institution,
     * QR token or QR image; the details print has a page per holder with only their content.
     */
    public function test_blank_has_no_holder_content_and_details_no_static_content(): void {
        $this->resetAfterTest();
        $holders = [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton', 'institution' => 'Xylo College'],
            ['firstname' => 'Ottilie', 'lastname' => 'Vandermeer', 'institution' => 'Wyvern Institute'],
        ];
        [$confcheckin, $tickets] = $this->create_activity(self::FIXED_TEMPLATE, $holders);

        $blank = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'blank');
        $this->assertSame(1, $blank->getNumPages());
        $bytes = $this->bytes($blank);
        $this->assertStringContainsString($this->utf16('STATICHEAD'), $bytes);
        $this->assertStringContainsString($this->utf16('STATICFOOT'), $bytes);
        $this->assertStringContainsString($this->utf16('Moot'), $bytes);
        foreach (['Zebedee', 'Quinton', 'Xylo', 'Ottilie', 'Vandermeer', 'Wyvern'] as $text) {
            $this->assertStringNotContainsString($this->utf16($text), $bytes);
        }
        foreach ($tickets as $ticket) {
            // The 64-character token wraps across lines in a narrow cell: look for its start.
            $token = \mod_confcheckin\local\pass_service::get_token((int) $confcheckin->id, (int) $ticket->userid);
            $this->assertStringNotContainsString($this->utf16(substr($token, 0, 12)), $bytes);
        }
        // The holders' QR images are not in the file: the template has no images of its own, so
        // the only images are the blank stand-ins the layout was made with (one colour, white).
        $images = substr_count($bytes, '/Subtype /Image');
        $this->assertGreaterThanOrEqual(1, $images);
        $this->assertSame($images, preg_match_all('~/Subtype /Image [^>]*/ColorSpace \[/Indexed /DeviceRGB 0 ~', $bytes));

        $details = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'details');
        $this->assertSame(2, $details->getNumPages());
        $bytes = $this->bytes($details);
        foreach (['Zebedee', 'Quinton', 'Xylo', 'Ottilie', 'Vandermeer', 'Wyvern'] as $text) {
            $this->assertStringContainsString($this->utf16($text), $bytes);
        }
        foreach ($tickets as $ticket) {
            // The [[qrtoken]] placeholder prints the holder's pass (2026-12-15).
            $token = \mod_confcheckin\local\pass_service::get_token((int) $confcheckin->id, (int) $ticket->userid);
            $this->assertStringContainsString($this->utf16(substr($token, 0, 12)), $bytes);
        }
        $this->assertStringNotContainsString($this->utf16('STATICHEAD'), $bytes);
        $this->assertStringNotContainsString($this->utf16('STATICFOOT'), $bytes);
        $this->assertGreaterThanOrEqual(1, substr_count($bytes, '/Subtype /Image'));
        $this->assertSame('Moot-badges-details.pdf', pdf_generator::combined_filename($confcheckin, 'badge', 'details'));
    }

    /**
     * The layers come from one layout that is the full badge's: marking the holder's content
     * moves nothing (the same images in the same places, the same text on the same lines from the
     * same starting points as the unmarked full print), and each drawing line goes to exactly one
     * layer.
     */
    public function test_layers_split_the_full_badge_layout(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity(self::FIXED_TEMPLATE, [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton', 'institution' => 'Xylo College'],
        ]);

        $full = pdf_generator::build_combined($confcheckin, $tickets, 'badge');
        $marked = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'details');
        $this->assertSame($this->ink($full->layer_content(1, 'full')), $this->ink($marked->layer_content(1, 'full')));
        $drawn = $this->painting($marked->layer_content(1, 'full'));
        $this->assertNotEmpty($drawn);

        $blank = $this->painting($marked->layer_content(1, 'blank'));
        $details = $this->painting($marked->layer_content(1, 'details'));
        $this->assertNotEmpty($blank);
        $this->assertNotEmpty($details);
        $both = array_merge($blank, $details);
        sort($both);
        $this->assertSame($drawn, $both);
    }

    /** @var string A badge that fills its page: a cell for the holder, and static text at the foot. */
    private const FULL_TEMPLATE = '<table cellpadding="0" cellspacing="0" width="100%"><tr><td height="110mm">'
        . '<span style="font-size:20pt;">[[lastname]]</span><br><span style="font-size:28pt;">[[institution]]</span>'
        . '</td></tr><tr><td height="24mm">STATICFOOT</td></tr></table>';

    /**
     * The font sizes a page's holder text is set in.
     *
     * @param \pdf $pdf
     * @param int $page
     * @return float[] Descending, each once
     */
    private function holder_sizes(\pdf $pdf, int $page): array {
        // Only the sizes in force when text is drawn: other lines just restore the state.
        $sizes = [];
        $size = 0.0;
        foreach (explode("\n", $pdf->layer_content($page, 'details')) as $line) {
            if (preg_match_all('/\/F\d+ ([0-9.]+) Tf/', $line, $m)) {
                $size = (float) end($m[1]);
            }
            if (str_ends_with($line, 'TJ ET Q')) {
                $sizes[] = round($size, 2);
            }
        }
        $sizes = array_unique($sizes);
        rsort($sizes);
        return $sizes;
    }

    /**
     * A holder whose text is too long for the badge gets smaller text, not a second page: the same
     * in one badge, in all badges in one PDF and in both print layers. Nobody else's text changes.
     */
    public function test_too_much_text_is_made_smaller(): void {
        global $DB;
        $this->resetAfterTest();
        $long = trim(str_repeat('Institute ', 25));
        [$confcheckin, $tickets, $users] = $this->create_activity(self::FULL_TEMPLATE, [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton', 'institution' => $long],
            ['firstname' => 'Ann', 'lastname' => 'Lee', 'institution' => 'Xylo'],
        ]);

        $leftout = null;
        $full = pdf_generator::build_combined($confcheckin, $tickets, 'badge', $leftout);
        $this->assertSame(2, $full->getNumPages());
        $this->assertSame([], $leftout);
        $details = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'details', $leftout);
        $this->assertSame(2, $details->getNumPages());
        $this->assertSame([], $leftout);
        foreach ([1, 2] as $page) {
            $this->assertSame($this->ink($full->layer_content($page, 'full')), $this->ink($details->layer_content($page, 'full')));
        }
        [$size] = $this->holder_sizes($full, 1);
        $this->assertLessThan(28, $size);
        $this->assertGreaterThanOrEqual(16.8, $size);
        $this->assertSame([28.0, 20.0], $this->holder_sizes($full, 2));

        $tickettype = $DB->get_record('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], '*', MUST_EXIST);
        $single = pdf_generator::build($confcheckin, $tickettype, reset($tickets), $users[0], 'badge');
        $this->assertSame(1, $single->getNumPages());
        $this->assertSame($this->ink($full->layer_content(1, 'full')), $this->ink($single->layer_content(1, 'full')));

        // The static art is where the blank stock has it, on both.
        $blank = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'blank');
        $this->assertSame($blank->static_fingerprint(1), $full->static_fingerprint(1));
        $this->assertSame($blank->static_fingerprint(1), $full->static_fingerprint(2));
    }

    /**
     * Small text stops at a size that can be read; text the template sets smaller stays as it is.
     */
    public function test_text_is_not_made_unreadable(): void {
        $this->resetAfterTest();
        $template = '<table cellpadding="0" cellspacing="0" width="100%"><tr><td height="110mm">'
            . '<span style="font-size:28pt;">[[institution]]</span>'
            . '<br><span style="font-size:6pt;">[[firstname]]</span><br><span style="font-size:4pt;">[[lastname]]</span>'
            . '</td></tr><tr><td height="24mm">STATICFOOT</td></tr></table>';
        [$confcheckin, $tickets] = $this->create_activity($template, [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton', 'institution' => trim(str_repeat('Institute ', 25))],
        ]);
        $sizes = $this->holder_sizes(pdf_generator::build_combined($confcheckin, $tickets, 'badge'), 1);
        $this->assertCount(3, $sizes);
        $this->assertLessThan(28, $sizes[0]);
        $this->assertGreaterThanOrEqual(5, $sizes[1]);
        $this->assertLessThan(6, $sizes[1]);
        $this->assertSame(4.0, $sizes[2]);
    }

    /** @var string A name block as on the MoodleMoot badge: each field on a line of its own, in a narrow cell. */
    private const NAME_TEMPLATE = '<table cellpadding="0" cellspacing="0" width="100%"><tr><td width="74%" height="110mm" '
        . 'style="font-size:4pt;"><span style="font-size:23pt;font-weight:bold;">[[lastname]]</span><br>'
        . '<span style="font-size:15pt;">[[firstname]]</span><br>'
        . '<span class="confcheckin-oneline" style="font-size:9pt;">[[institution]]</span><br>'
        . '<span style="font-size:7.5pt;">[[department]]</span></td><td width="26%"></td></tr>'
        . '<tr><td height="24mm">STATICFOOT</td></tr></table>';

    /**
     * The lines of holder text on a page, from the top: the sizes and the text of each.
     *
     * @param \pdf $pdf
     * @param int $page
     * @return array[] [size, text] of each line
     */
    private function holder_lines(\pdf $pdf, int $page): array {
        $lines = [];
        $size = 0.0;
        foreach (explode("\n", $pdf->layer_content($page, 'details')) as $line) {
            if (preg_match_all('/\/F\d+ ([0-9.]+) Tf/', $line, $m)) {
                $size = round((float) end($m[1]), 2);
            }
            if (preg_match('/BT [0-9.]+ ([0-9.]+) Td \[\((.*)\)\] TJ ET Q$/s', $line, $m)) {
                $text = mb_convert_encoding(stripcslashes($m[2]), 'UTF-8', 'UTF-16BE');
                $lines[$m[1]] = [$size, ($lines[$m[1]][1] ?? '') . $text];
            }
        }
        krsort($lines, SORT_NUMERIC);
        return array_values($lines);
    }

    /**
     * A long name is made smaller to stay on one line, before anything else is, and so is any
     * element with the class confcheckin-oneline. Names that fit keep the template's size, and
     * other text still wraps. Every way of printing gives the same badge.
     */
    public function test_long_names_stay_on_one_line(): void {
        $this->resetAfterTest();
        $department = 'Department of Creative Engineering and Information Systems';
        [$confcheckin, $tickets] = $this->create_activity(self::NAME_TEMPLATE, [
            ['lastname' => 'Featherstonehaugh-Montgomery', 'firstname' => 'Maximiliana Peggy',
                'institution' => 'National Institute of Technology, Kitakyushu College', 'department' => $department],
            ['lastname' => 'Lee', 'firstname' => 'Ann', 'institution' => 'Xylo', 'department' => 'Xy'],
        ]);
        $leftout = null;
        $full = pdf_generator::build_combined($confcheckin, $tickets, 'badge', $leftout);
        $lines = $this->holder_lines($full, 1);
        $this->assertSame('Featherstonehaugh-Montgomery', $lines[0][1]);
        $this->assertGreaterThanOrEqual(9.2, $lines[0][0]);
        $this->assertLessThan(23, $lines[0][0]);
        $this->assertSame('Maximiliana Peggy', str_replace("\u{a0}", ' ', $lines[1][1]));
        $this->assertSame('National Institute of Technology, Kitakyushu College', str_replace("\u{a0}", ' ', $lines[2][1]));
        $this->assertLessThan(9, $lines[2][0]);
        // The department did not ask for one line: it wraps at its own size.
        $this->assertCount(5, $lines);
        $this->assertSame([7.5, 7.5], [$lines[3][0], $lines[4][0]]);
        $this->assertSame([[23.0, 'Lee'], [15.0, 'Ann'], [9.0, 'Xylo'], [7.5, 'Xy']], $this->holder_lines($full, 2));
        $this->assertSame([], $leftout);

        $details = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'details');
        $this->assertSame($this->ink($full->layer_content(1, 'full')), $this->ink($details->layer_content(1, 'full')));
    }

    /**
     * A name too long for one line at 40% of its size wraps, at that size.
     */
    public function test_a_name_too_long_for_one_line_wraps(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity(self::NAME_TEMPLATE, [
            ['lastname' => trim(str_repeat('Featherstonehaugh ', 5)), 'firstname' => 'Ann', 'institution' => 'Xy',
                'department' => 'Xy'],
        ]);
        $lines = $this->holder_lines(pdf_generator::build_combined($confcheckin, $tickets, 'badge'), 1);
        $this->assertSame([9.2, 9.2], [$lines[0][0], $lines[1][0]]);
        $this->assertSame([15.0, 'Ann'], $lines[count($lines) - 3]);
    }

    /**
     * The class that asks for one line survives the cleaning of a template saved by web service.
     */
    public function test_oneline_class_survives_cleaning(): void {
        $this->resetAfterTest();
        $html = '<span class="confcheckin-oneline" style="font-size:9pt;">[[institution]]</span>';
        $this->assertStringContainsString('class="confcheckin-oneline"', template_service::clean_html($html));
    }

    /**
     * Too many talks make the small text smaller and leave the name as it is, at the same place on
     * the badge: the template's element around a placeholder shrinks with it.
     */
    public function test_the_name_stays_when_smaller_talks_are_enough(): void {
        $this->resetAfterTest();
        $template = '<table cellpadding="0" cellspacing="0" width="100%"><tr><td height="110mm" style="font-size:4pt;">'
            . '<span style="font-size:24pt;">[[lastname]]</span><br>'
            . str_repeat('<span style="font-size:11pt;">[[institution]]</span><br>', 5)
            . '<span style="font-size:11pt;">[[department]]</span></td></tr><tr><td height="24mm">STATICFOOT</td></tr></table>';
        [$confcheckin, $tickets] = $this->create_activity($template, [
            ['lastname' => 'Quinton', 'institution' => trim(str_repeat('Institutionally ', 15)), 'department' => 'Xy'],
            ['lastname' => 'Quinton', 'institution' => 'Xylo', 'department' => 'Xy'],
        ]);
        $leftout = null;
        $pdf = pdf_generator::build_combined($confcheckin, $tickets, 'badge', $leftout);
        $this->assertSame([], $leftout);
        $sizes = $this->holder_sizes($pdf, 1);
        $this->assertSame(24.0, $sizes[0]);
        $this->assertCount(2, $sizes);
        $this->assertLessThan(11, $sizes[1]);
        $name = fn (int $page): array => array_values(preg_grep(
            '/' . bin2hex($this->utf16('Quinton')) . '/',
            $this->ink($pdf->layer_content($page, 'full'))
        ));
        $this->assertCount(1, $name(1));
        $this->assertSame($name(2), $name(1));
    }

    /**
     * The holder's text is made smaller once, also inside a table of their own, where TCPDF lays
     * each cell out as a document of its own; the template's text keeps its size.
     */
    public function test_text_in_a_nested_table_is_made_smaller_once(): void {
        $this->resetAfterTest();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', [
            'course' => $this->getDataGenerator()->create_course(['summary' => ''])->id,
        ]);
        $mark = placeholder::LAYER_ATTRIBUTE . '="' . placeholder::LAYER_HOLDER . '"';
        $pdf = pdf_generator::new_document($confcheckin, 'badge');
        $pdf->set_holder_scale(0.5, 5);
        $pdf->AddPage();
        $pdf->mark_layers_start();
        $pdf->writeHTML('<table><tr><td><span style="font-size:20pt;">STATIC</span>'
            . '<table ' . $mark . ' style="font-size:16pt;"><tr><td>Inherited '
            . '<span style="font-size:24pt;">own</span></td></tr></table>'
            . '</td></tr></table>', true, false, true, false, '');
        $this->assertSame([12.0, 8.0], $this->holder_sizes($pdf, 1));
        $this->assertStringContainsString(' 20.000000 Tf', $pdf->layer_content(1, 'blank'));
    }

    /**
     * A holder whose text does not fit at any size is left out and named; the others are printed.
     */
    public function test_a_badge_that_cannot_fit_does_not_stop_the_others(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity(str_replace('28pt', '60pt', self::FULL_TEMPLATE), [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton', 'institution' => trim(str_repeat('Institute ', 25))],
            ['firstname' => 'Ann', 'lastname' => 'Lee', 'institution' => 'Xy'],
            ['firstname' => 'Bo', 'lastname' => 'Ng', 'institution' => 'Xy'],
        ]);
        foreach (['full' => 2, 'details' => 2, 'blank' => 1] as $layer => $pages) {
            $leftout = null;
            $pdf = $layer === 'full' ? pdf_generator::build_combined($confcheckin, $tickets, 'badge', $leftout)
                : pdf_generator::build_layer($confcheckin, $tickets, 'badge', $layer, $leftout);
            $this->assertSame($pages, $pdf->getNumPages(), $layer);
            $this->assertSame(['Zebedee Quinton'], $leftout, $layer);
            $this->assertStringNotContainsString($this->utf16('Quinton'), $this->bytes($pdf));
        }
        $leftout = null;
        $this->assertNull(pdf_generator::build_combined($confcheckin, array_slice($tickets, 0, 1, true), 'badge', $leftout));
        $this->assertSame(['Zebedee Quinton'], $leftout);
    }

    /**
     * A template that needs two pages for anybody is printed as it is, not made smaller.
     */
    public function test_a_two_page_template_is_left_alone(): void {
        $this->resetAfterTest();
        $template = '<p><span style="font-size:20pt;">[[lastname]]</span></p><br pagebreak="true"><p>STATICBACK</p>';
        [$confcheckin, $tickets] = $this->create_activity($template, [['firstname' => 'Ann', 'lastname' => 'Lee']]);
        $leftout = null;
        $pdf = pdf_generator::build_combined($confcheckin, $tickets, 'badge', $leftout);
        $this->assertSame(2, $pdf->getNumPages());
        $this->assertSame([], $leftout);
        $this->assertSame([20.0], $this->holder_sizes($pdf, 1));
    }

    /**
     * When a holder's content moves the static art (here static text on the same line as a
     * longer name), that badge is left out of both layers: the badges are compared with the layout
     * most of them share (here the two Lees').
     */
    public function test_badge_that_moves_the_static_art_is_left_out(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity('<p>[[lastname]] STATICTAIL</p>', [
            ['firstname' => 'Ann', 'lastname' => 'Lee'],
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton-Smythe'],
            ['firstname' => 'Bo', 'lastname' => 'Lee'],
        ]);
        foreach (['blank' => 1, 'details' => 2] as $layer => $pages) {
            $leftout = null;
            $pdf = pdf_generator::build_layer($confcheckin, $tickets, 'badge', $layer, $leftout);
            $this->assertSame($pages, $pdf->getNumPages());
            $this->assertSame(['Zebedee Quinton-Smythe'], $leftout);
        }
    }

    /**
     * A template of plain paragraphs, the holder's name first: the blank stock keeps the name's
     * line height, so the static text below it prints where it does on every badge. (Laid out
     * from empty values, the empty name paragraph collapsed and every badge was refused.)
     */
    public function test_flowing_template_blank_keeps_the_holder_line_heights(): void {
        $this->resetAfterTest();
        $template = '<p style="text-align:center;"><span style="font-size:26pt;">[[fullname]]</span></p>'
            . '<p style="text-align:center;"><span style="font-size:14pt;">[[tickettype]]</span></p>'
            . '<p style="text-align:center;">STATICCOURSE</p><p style="text-align:center;">[[qrcode]]</p>';
        [$confcheckin, $tickets] = $this->create_activity($template, [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton'],
            ['firstname' => 'Ann', 'lastname' => 'Lee'],
        ]);

        $full = pdf_generator::build_combined($confcheckin, $tickets, 'badge');
        $blank = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'blank');
        $static = fn (\pdf $pdf): array => array_values(preg_grep(
            '/' . preg_quote(bin2hex($this->utf16('STATICCOURSE')), '/') . '/',
            $this->ink($pdf->layer_content(1, 'full'))
        ));
        $this->assertCount(1, $static($full));
        $this->assertSame($static($full), $static($blank));
        $this->assertSame(2, pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'details')->getNumPages());
    }

    /**
     * The request carries one id, the cmid; tickets and the template are the ones of that
     * cmid's activity. A ticket of an activity in another course is skipped, and the other
     * activity's template is never used.
     */
    public function test_layers_only_use_the_activity_tickets_and_template(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity(self::FIXED_TEMPLATE, [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton'],
        ]);
        [$other, $othertickets] = $this->create_activity('<p>OTHERTEMPLATE</p>' . self::FIXED_TEMPLATE, [
            ['firstname' => 'Ottilie', 'lastname' => 'Vandermeer'],
        ]);

        foreach (['blank', 'details'] as $layer) {
            $this->assertNull(pdf_generator::build_layer($confcheckin, $othertickets, 'badge', $layer));
        }
        $details = pdf_generator::build_layer($confcheckin, $tickets + $othertickets, 'badge', 'details');
        $this->assertSame(1, $details->getNumPages());
        $bytes = $this->bytes($details);
        $this->assertStringContainsString($this->utf16('Quinton'), $bytes);
        $this->assertStringNotContainsString($this->utf16('Vandermeer'), $bytes);

        $blank = $this->bytes(pdf_generator::build_layer($confcheckin, $tickets + $othertickets, 'badge', 'blank'));
        $this->assertStringContainsString($this->utf16('STATICHEAD'), $blank);
        $this->assertStringNotContainsString($this->utf16('OTHERTEMPLATE'), $blank);
        $this->assertStringContainsString(
            $this->utf16('OTHERTEMPLATE'),
            $this->bytes(pdf_generator::build_layer($other, $othertickets, 'badge', 'blank'))
        );
    }

    /**
     * badges.php checks mod/confcheckin:downloadbadges for the layer prints as for every other
     * download: a student is refused, a teacher with the capability is not.
     */
    public function test_layer_download_needs_downloadbadges(): void {
        $this->resetAfterTest();
        [$confcheckin, , , $course] = $this->create_activity(self::FIXED_TEMPLATE, [
            ['firstname' => 'Zebedee', 'lastname' => 'Quinton'],
        ]);
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id, $course->id, false, MUST_EXIST);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        try {
            instance_helper::require_downloadbadges((int) $cm->id);
            $this->fail('A student must not print the badge layers');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        [, $checkedcm] = instance_helper::require_downloadbadges((int) $cm->id);
        $this->assertSame((int) $cm->id, (int) $checkedcm->id);

        $this->expectException(\coding_exception::class);
        pdf_generator::build_layer($confcheckin, [], 'badge', 'full');
    }

    /**
     * render() with marks: holder placeholders and shown conditional blocks are marked element
     * by element (text runs in a span, spaces at the ends left where TCPDF expects them, an image
     * carrying the attribute itself); shared placeholders and placeholders inside a tag are not.
     */
    public function test_render_marks_holder_content(): void {
        $this->resetAfterTest();
        $attr = placeholder::LAYER_ATTRIBUTE . '="' . placeholder::LAYER_HOLDER . '"';
        $context = ['lastname' => 'Quinton', 'confcheckinname' => 'Moot', 'qrcode' => '<img src="data:image/png;base64,AA">',
            'presentationinfo' => '<b>Sat</b> Talk title', 'ifpresenter' => '1'];

        $this->assertSame(
            '<p><span ' . $attr . ' ' . placeholder::ONE_LINE_ATTRIBUTE . '="1">Quinton</span> at Moot</p>'
                . '<img ' . $attr . ' src="data:image/png;base64,AA">'
                . '<i title="Quinton"></i>',
            placeholder::render('<p>[[lastname]] at [[confcheckinname]]</p>[[qrcode]]<i title="[[lastname]]"></i>', $context, true)
        );
        // The block is marked first, then the talk list inside it; the space after </b> stays outside.
        $this->assertSame(
            '<span ' . $attr . '><b ' . $attr . '>Sat</b> <span ' . $attr . '>Talk title</span></span>'
                . '<br><span ' . $attr . '>x</span>',
            placeholder::render('[[ifpresenter]][[presentationinfo]]<br>x[[/ifpresenter]]', $context, true)
        );
        $this->assertSame('', placeholder::render('[[ifpresenter]]x[[/ifpresenter]]', ['ifpresenter' => ''], true));
        $this->assertSame('<p>Quinton at Moot</p>', placeholder::render('<p>[[lastname]] at [[confcheckinname]]</p>', $context));
    }

    /**
     * A ticket's QR code is the same picture every time it is printed (TCPDF tries its masks in
     * a random order otherwise), so a reprint, the full badge and the details print match.
     */
    public function test_qr_code_is_the_same_every_time(): void {
        $token = 'e0bb207877383a5889d27d7219a9dff0ffc65c41ed1831aeda23e996079eeaff';
        $first = placeholder::qr_image_tag($token);
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame($first, placeholder::qr_image_tag($token));
        }
        $this->assertNotSame($first, placeholder::qr_image_tag('another token'));
    }

    /**
     * filter_layer() knows three layers and keeps the stream valid: a painting line that is
     * not self-contained cannot be given to one layer, so the split is refused.
     */
    public function test_filter_layer_checks(): void {
        $stream = "0 g\nq 1 0 0 1 5 5 cm\n10 10 m 20 20 l S\nQ";
        $this->assertSame($stream, pdf_document::filter_layer($stream, 'full'));
        $this->assertSame("0 g\nq 1 0 0 1 5 5 cm\n10 10 m 20 20 l S\nQ", pdf_document::filter_layer($stream, 'blank'));
        $this->assertSame("0 g\nq 1 0 0 1 5 5 cm\nQ", pdf_document::filter_layer($stream, 'details'));

        try {
            pdf_document::filter_layer("q 0 g 10 10 5 5 re f\nQ", 'details');
            $this->fail('An unbalanced painting line cannot be split');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:layersplit', $e->errorcode);
        }

        $this->expectException(\coding_exception::class);
        pdf_document::filter_layer($stream, 'top');
    }
}
