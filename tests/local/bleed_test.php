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
 * Tests for a template's bleed (2026-12-15): the print shop's sheet with crop marks for the
 * blank stock, the trim for everything else, both from one layout; and no change at all without a bleed.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pdf_generator::class)]
#[CoversClass(pdf_document::class)]
final class bleed_test extends advanced_testcase {
    /** @var string A badge with a band across the top, the holder's name and QR code under it. */
    private const TEMPLATE = '<table cellpadding="0" cellspacing="0" width="100%"><tr>'
        . '<td bgcolor="#f98012" height="20mm">STATICBAND</td></tr>'
        . '<tr><td height="60mm"><span style="font-size:20pt;">[[lastname]]</span><br>[[qrcodesmall]]</td></tr></table>';

    /**
     * An activity with a hagaki badge template with this bleed and margin, and a ticket each for two holders.
     *
     * @param int $bleed Bleed in mm
     * @param int $margin Margin in mm
     * @return array{0: \stdClass, 1: \stdClass[], 2: \stdClass, 3: \stdClass[]} [$confcheckin, $tickets, $tickettype, $users]
     */
    private function create_activity(int $bleed, int $margin = 0): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id, 'name' => 'Moot']);
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin' => $confcheckin->id, 'templatetype' => 'badge', 'content' => self::TEMPLATE,
            'contentformat' => FORMAT_HTML, 'pagesize' => 'hagaki', 'pagemargin' => $margin, 'bleed' => $bleed,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $typeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'General', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 0, 'visible' => 1, 'soldcount' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $tickets = [];
        $users = [];
        foreach (['Quinton', 'Lee'] as $lastname) {
            $user = $this->getDataGenerator()->create_user(['firstname' => 'Ann', 'lastname' => $lastname]);
            $ticket = ticket_service::issue_free_ticket((int) $confcheckin->id, $typeid, (int) $user->id);
            $tickets[$ticket->id] = $ticket;
            $users[] = $user;
        }

        return [$confcheckin, $tickets, $DB->get_record('confcheckin_tickettype', ['id' => $typeid]), $users];
    }

    /**
     * A page box as TCPDF writes it, from a rectangle in mm measured from the sheet's lower left.
     *
     * @param string $name Box name
     * @param float $x0 mm
     * @param float $y0 mm
     * @param float $x1 mm
     * @param float $y1 mm
     * @return string
     */
    private function box(string $name, float $x0, float $y0, float $x1, float $y1): string {
        $k = 72 / 25.4;
        return sprintf('/%s [%F %F %F %F]', $name, $x0 * $k, $y0 * $k, $x1 * $k, $y1 * $k);
    }

    /**
     * Without a bleed a badge is the trim size, every box the page, with no crop marks: as before
     * bleeds existed. get_page_setup() reports bleed 0, and an unknown saved bleed counts as none.
     */
    public function test_no_bleed_is_the_trim_page(): void {
        global $DB;
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity(0, 6);

        $setup = pdf_generator::get_page_setup((int) $confcheckin->id, 'badge');
        $this->assertSame(0, $setup['bleed']);
        $pdf = pdf_generator::build_combined($confcheckin, $tickets, 'badge');
        $this->assertEqualsWithDelta(100, $pdf->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(148, $pdf->getPageHeight(), 0.01);
        $this->assertEqualsWithDelta(6, $pdf->getMargins()['left'], 0.01);
        $bytes = $pdf->Output('', 'S');
        foreach (['MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox'] as $name) {
            $this->assertSame(2, substr_count($bytes, $this->box($name, 0, 0, 100, 148)), $name);
        }
        $this->assertStringNotContainsString('1 1 1 1 K', $bytes);

        $DB->set_field('confcheckin_template', 'bleed', 4, ['confcheckin' => $confcheckin->id]);
        $this->assertSame(0, pdf_generator::get_page_setup((int) $confcheckin->id, 'badge')['bleed']);
    }

    /**
     * Every badge in one PDF is the cut size, by last and by first name: no crop marks and no bleed,
     * which only the blank stock has (owner, 2026-12-26: "the print blank badge stock, that's the one
     * that should have printer marks").
     */
    public function test_all_badges_in_one_pdf_have_no_printer_marks(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets] = $this->create_activity(5);
        foreach ([$tickets, array_reverse($tickets, true)] as $sorted) {
            $pdf = pdf_generator::build_combined($confcheckin, $sorted, 'badge');
            $pdf->setCompression(false);
            $bytes = $pdf->Output('', 'S');
            foreach (['MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox'] as $name) {
                $this->assertSame(2, substr_count($bytes, $this->box($name, 10, 10, 110, 158)), $name);
            }
            $this->assertStringNotContainsString('1 1 1 1 K', $bytes);
        }

        $blank = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'blank');
        $blank->setCompression(false);
        $bytes = $blank->Output('', 'S');
        $this->assertSame(1, substr_count($bytes, $this->box('MediaBox', 0, 0, 120, 168)));
        $this->assertSame(1, substr_count($bytes, '1 1 1 1 K 0.3 w'));
    }

    /**
     * With a 5 mm bleed every page is laid out once on the print shop's sheet, 100 + 2 x (5 + 5) by
     * 148 + 2 x (5 + 5) mm, the template starting at the bleed's edge. The blank stock shows the
     * whole sheet, with the bleed and trim boxes and 8 crop mark lines; a single badge and the details
     * print show the trim alone, with the same layout.
     */
    public function test_bleed_gives_the_shop_sheet_and_the_trim_from_one_layout(): void {
        $this->resetAfterTest();
        [$confcheckin, $tickets, $tickettype, $users] = $this->create_activity(5);
        $this->assertSame(5, pdf_generator::get_page_setup((int) $confcheckin->id, 'badge')['bleed']);

        $combined = pdf_generator::build_combined($confcheckin, $tickets, 'badge');
        $this->assertEqualsWithDelta(120, $combined->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(168, $combined->getPageHeight(), 0.01);
        $this->assertEqualsWithDelta(5, $combined->getMargins()['left'], 0.01);
        $this->assertEqualsWithDelta(5, $combined->getMargins()['top'], 0.01);
        $page1 = $combined->layer_content(1, 'full');

        $single = pdf_generator::build($confcheckin, $tickettype, reset($tickets), $users[0], 'badge');
        // The same drawing: the combined page 1 only adds the graphics state TCPDF sets for the next page.
        $alone = rtrim($single->layer_content(1, 'full'));
        $this->assertStringStartsWith($alone, $page1);
        $statetail = '/^\s*([0-9.]+ w 0 J 0 j \[\] 0 d 0 G 0 g\s*BT \/F\d+ [0-9.]+ Tf ET\s*)?$/';
        $this->assertMatchesRegularExpression($statetail, substr($page1, strlen($alone)));
        $single->setCompression(false);
        $bytes = $single->Output('', 'S');
        foreach (['MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox'] as $name) {
            $this->assertSame(1, substr_count($bytes, $this->box($name, 10, 10, 110, 158)), $name);
        }
        $this->assertStringNotContainsString('1 1 1 1 K', $bytes);

        $blank = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'blank');
        $blank->setCompression(false);
        $bytes = $blank->Output('', 'S');
        $this->assertSame(1, substr_count($bytes, $this->box('BleedBox', 5, 5, 115, 163)));
        $this->assertSame(1, substr_count($bytes, $this->box('TrimBox', 10, 10, 110, 158)));
        // Two marks at each corner, one along each trim line.
        $this->assertSame(8, preg_match_all('/^[0-9.]+ [0-9.]+ m [0-9.]+ [0-9.]+ l S$/m', $bytes));
        $this->assertSame(1, substr_count($bytes, $this->box('MediaBox', 0, 0, 120, 168)));
        $this->assertSame(1, substr_count($bytes, '1 1 1 1 K 0.3 w'));

        $details = pdf_generator::build_layer($confcheckin, $tickets, 'badge', 'details');
        $details->setCompression(false);
        $bytes = $details->Output('', 'S');
        $this->assertSame(2, substr_count($bytes, $this->box('MediaBox', 10, 10, 110, 158)));
        $this->assertStringNotContainsString('1 1 1 1 K', $bytes);
    }
}
