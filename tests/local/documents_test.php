<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_confcheckin\local;

use advanced_testcase;
use core_courseformat\formatactions;
use mod_confcheckin\output\pass_card;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the documents a ticket type gives, and for the conference tickets being the only ones
 * that check a person in to the conference (owner, 2026-12-26).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(documents::class)]
#[CoversClass(checkpoint_service::class)]
#[CoversClass(scan_service::class)]
#[CoversClass(ticket_service::class)]
#[CoversClass(instance_helper::class)]
final class documents_test extends advanced_testcase {
    /**
     * An activity with its default entry checkpoint, a Dinner type (ticket and receipt only, first
     * in the order), a Conference type (everything), a Dinner checkpoint, and two people: one with
     * both tickets, one with the dinner ticket only.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('mod_confcheckin');
        $course = $generator->create_course(['summary' => '']);
        $f = new \stdClass();
        $f->confcheckin = $generator->create_module('confcheckin', ['course' => $course->id]);
        $f->cm = get_coursemodule_from_instance('confcheckin', $f->confcheckin->id);
        $f->id = (int) $f->confcheckin->id;
        $f->dinner = $plugin->create_tickettype([
            'confcheckin' => $f->id, 'name' => 'Dinner', 'givesbadge' => 0, 'givescertificate' => 0, 'sortorder' => 0,
        ]);
        $f->conference = $plugin->create_tickettype([
            'confcheckin' => $f->id, 'name' => 'Conference', 'isconference' => 1, 'sortorder' => 1,
        ]);
        $entries = checkpoint_service::get_checkpoints($f->id);
        $f->entry = reset($entries);
        $f->dinnerpoint = $plugin->create_checkpoint([
            'confcheckin' => $f->id, 'name' => 'Dinner', 'tickettypeid' => $f->dinner->id,
        ]);
        $f->both = $generator->create_and_enrol($course, 'student');
        $f->guest = $generator->create_and_enrol($course, 'student');
        $ticket = fn(\stdClass $type, \stdClass $user): \stdClass => $plugin->create_ticket([
            'tickettypeid' => $type->id, 'userid' => $user->id, 'origin' => 'purchase',
        ]);
        $f->bothdinner = $ticket($f->dinner, $f->both);
        $f->bothconference = $ticket($f->conference, $f->both);
        $f->guestdinner = $ticket($f->dinner, $f->guest);
        return $f;
    }

    /**
     * Scans a person's pass as the administrator.
     *
     * @param \stdClass $f The fixture
     * @param \stdClass $checkpoint The checkpoint
     * @param \stdClass $user The person
     * @return string The outcome
     */
    private function scan(\stdClass $f, \stdClass $checkpoint, \stdClass $user): string {
        return scan_service::scan(
            $f->cm,
            $f->confcheckin,
            (int) $checkpoint->id,
            pass_service::get_token($f->id, (int) $user->id),
            (int) get_admin()->id
        )['outcome'];
    }

    /**
     * Which documents a person may download for a ticket.
     *
     * @param \stdClass $f The fixture
     * @param \stdClass $ticket The ticket
     * @return string[]
     */
    private function allowed(\stdClass $f, \stdClass $ticket): array {
        $allowed = [];
        foreach (array_keys(documents::FIELDS) as $type) {
            try {
                instance_helper::require_ticket_download(
                    $f->cm,
                    \context_module::instance($f->cm->id),
                    $ticket,
                    $type,
                    (int) $ticket->userid
                );
                $allowed[] = $type;
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error:documentnotgiven', 'error:certificatenotready']);
            }
        }
        return $allowed;
    }

    /**
     * A dinner ticket gives its ticket and receipt; no badge and no certificate, for the holder
     * and in the organiser's downloads.
     */
    public function test_documents_follow_the_ticket_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        $this->scan($f, $f->entry, $f->both);

        $this->assertSame(['ticket', 'receipt'], $this->allowed($f, $f->guestdinner));
        // The badge is the person's, whichever of their tickets the link names.
        $this->assertSame(['badge', 'ticket', 'receipt'], $this->allowed($f, $f->bothdinner));
        $this->assertSame(['badge', 'ticket', 'receipt', 'certificate'], $this->allowed($f, $f->bothconference));
        $this->assertSame(
            (int) $f->bothconference->id,
            (int) ticket_service::get_badge_ticket($f->id, (int) $f->both->id)->id
        );

        $downloads = fn(string $type): array => array_map('intval', array_keys(
            ticket_service::get_download_tickets($f->confcheckin, $type, $f->cm, (int) get_admin()->id)
        ));
        $this->assertSame([(int) $f->bothconference->id], $downloads('badge'));
        $this->assertSame([(int) $f->bothconference->id], $downloads('certificate'));
        $this->assertCount(3, $downloads('ticket'));
        $this->assertCount(3, $downloads('receipt'));

        documents::set($f->id, (int) $f->dinner->id, 'receipt', false);
        documents::set($f->id, (int) $f->dinner->id, 'ticket', false);
        $this->assertSame([], $this->allowed($f, $f->guestdinner));
        $this->assertSame([(int) $f->bothconference->id], $downloads('ticket'));
        $this->assertSame([(int) $f->bothconference->id], $downloads('receipt'));
    }

    /**
     * Only a conference ticket checks a person in to the conference, by scan and by hand; the
     * dinner is checked in at its own checkpoint and leaves the conference alone.
     */
    public function test_a_dinner_ticket_does_not_check_in_to_the_conference(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();

        $this->assertSame([(int) $f->conference->id], scan_service::attendance_type_ids($f->id));
        $this->assertSame('noticket', $this->scan($f, $f->entry, $f->guest));
        $this->assertSame('admitted', $this->scan($f, $f->dinnerpoint, $f->guest));
        $this->assertSame('admitted', $this->scan($f, $f->dinnerpoint, $f->both));
        $this->assertSame([], scan_service::attendance_times($f->id));
        $this->assertEqualsCanonicalizing(
            [(int) $f->bothdinner->id, (int) $f->guestdinner->id],
            array_keys(scan_service::ticket_checkin_times($f->id))
        );

        $this->assertSame('admitted', $this->scan($f, $f->entry, $f->both));
        $this->assertSame([(int) $f->both->id], array_keys(scan_service::attendance_times($f->id)));
        $this->assertCount(2, scan_service::ticket_checkin_times($f->id, (int) $f->both->id));

        try {
            checkin_service::set_checkin((int) $f->guestdinner->id, true, (int) get_admin()->id);
            $this->fail('A dinner ticket checked someone in to the conference');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:notconferenceticket', $e->errorcode);
        }
        $this->assertFalse(scan_service::has_attended($f->id, (int) $f->guest->id));
    }

    /**
     * An activity with no type marked as conference ticket checks everyone in at its entry, and a
     * type chosen by hand at a checkpoint admits there without giving a certificate.
     */
    public function test_entry_without_conference_types(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        ticket_category::set_type($f->id, (int) $f->conference->id, 0);
        $this->assertSame('admitted', $this->scan($f, $f->entry, $f->guest));

        $f = $this->create_fixture();
        checkpoint_service::save($f->id, (object) [
            'id' => $f->entry->id, 'name' => 'Entry', 'mode' => 'once', 'alltypes' => 0, 'countsforattendance' => 1,
        ], [(int) $f->dinner->id]);
        $this->assertSame('admitted', $this->scan($f, $f->entry, $f->guest));
        $this->assertSame(['ticket', 'receipt'], $this->allowed($f, $f->guestdinner));
    }

    /**
     * A switch only reaches the ticket types of the activity whose capability was checked.
     */
    public function test_set_is_bound_to_the_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $other = $this->create_fixture();
        foreach ([[(int) $other->conference->id, 'badge'], [(int) $f->conference->id, 'price']] as [$typeid, $document]) {
            try {
                documents::set($f->id, $typeid, $document, false);
                $this->fail('Accepted');
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error:invalidtickettype', 'error:invalidtemplatetype']);
            }
        }
        $this->assertEquals(1, $DB->get_field('confcheckin_tickettype', 'givesbadge', ['id' => $other->conference->id]));
    }

    /**
     * One QR code for a person in an activity, wherever it is printed: every document of every
     * ticket, and the activity page (owner, 2026-12-26: "it should be the same QR code always").
     */
    public function test_one_qr_code_everywhere(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        $token = pass_service::get_token($f->id, (int) $f->both->id);
        $image = placeholder::qr_data_uri($token);

        foreach ([[$f->dinner, $f->bothdinner], [$f->conference, $f->bothconference]] as [$type, $ticket]) {
            foreach (array_keys(documents::FIELDS) as $document) {
                $values = placeholder::build_context($f->confcheckin, $type, $ticket, $f->both, $document);
                $this->assertSame($token, $values['qrtoken']);
                $this->assertStringContainsString($image, $values['qrcode']);
                $this->assertStringContainsString($image, $values['qrcodesmall']);
            }
        }
        // The activity page draws the same code larger.
        $this->assertStringContainsString(placeholder::qr_data_uri($token, 8), pass_card::html($f->id, $f->both));
        $this->assertNotSame($token, pass_service::get_token($f->id, (int) $f->guest->id));
    }

    /**
     * Copying the activity keeps the switches.
     */
    public function test_backup_keeps_the_switches(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        documents::set($f->id, (int) $f->dinner->id, 'issuable', false);
        $course = get_course($f->confcheckin->course);
        $copy = formatactions::cm($course)->duplicate((int) $f->cm->id);
        $types = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $copy->instance], 'sortorder');
        $switches = array_map(
            fn(\stdClass $type): array => array_map(fn(string $field): int => (int) $type->$field, documents::SWITCHES),
            array_values($types)
        );
        $this->assertSame([
            ['badge' => 0, 'ticket' => 1, 'receipt' => 1, 'certificate' => 0, 'issuable' => 0],
            ['badge' => 1, 'ticket' => 1, 'receipt' => 1, 'certificate' => 1, 'issuable' => 1],
        ], $switches);
        $this->assertCount(1, ticket_category::conference_type_ids((int) $copy->instance));
    }
}
