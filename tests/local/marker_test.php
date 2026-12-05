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
}
