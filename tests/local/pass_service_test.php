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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the attendee pass (owner, 2026-12-15: "one QR code ... associated with that user for
 * that conference"): one per person per activity, printed on every badge and ticket they hold,
 * scanned to find them, bound to its activity, replaced by Reissue.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pass_service::class)]
#[CoversClass(\mod_confcheckin\output\pass_card::class)]
final class pass_service_test extends advanced_testcase {
    /**
     * An activity with two free ticket types (the conference and the reception).
     *
     * @return array{0: \stdClass, 1: int, 2: int} The confcheckin record and the two type ids
     */
    private function create_activity(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $types = [];
        foreach (['Participant', 'Reception'] as $i => $name) {
            $types[] = (int) $DB->insert_record('confcheckin_tickettype', (object) [
                'confcheckin'  => $confcheckin->id,
                'name'         => $name,
                'price'        => '0.00',
                'currency'     => 'JPY',
                'sortorder'    => $i,
                'visible'      => 1,
                'soldcount'    => 0,
                'timecreated'  => time(),
                'timemodified' => time(),
            ]);
        }
        return [$confcheckin, $types[0], $types[1]];
    }

    /**
     * A person's first ticket makes their pass; a second ticket uses the same one.
     */
    public function test_one_pass_per_person_per_activity(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $participant, $reception] = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();

        ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $user->id);
        ticket_service::issue_free_ticket((int) $confcheckin->id, $reception, (int) $user->id);

        $passes = $DB->get_records('confcheckin_pass', ['confcheckin' => $confcheckin->id]);
        $this->assertCount(1, $passes);
        $pass = reset($passes);
        $this->assertSame((int) $user->id, (int) $pass->userid);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $pass->token);
        $this->assertSame($pass->token, pass_service::get_token((int) $confcheckin->id, (int) $user->id));
    }

    /**
     * Both of a person's tickets print the same QR code: their pass, not a ticket's own token.
     */
    public function test_every_ticket_prints_the_pass(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $participant, $reception] = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        $tickets = [
            ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $user->id),
            ticket_service::issue_free_ticket((int) $confcheckin->id, $reception, (int) $user->id),
        ];
        $token = pass_service::get_token((int) $confcheckin->id, (int) $user->id);

        foreach ($tickets as $ticket) {
            $type = $DB->get_record('confcheckin_tickettype', ['id' => $ticket->tickettypeid]);
            $context = placeholder::build_context($confcheckin, $type, $ticket, $user, 'badge');
            $this->assertSame($token, $context['qrtoken']);
            $this->assertNotSame($ticket->qrtoken, $context['qrtoken']);
            $this->assertSame(placeholder::qr_image_tag($token), $context['qrcode']);
            $this->assertSame(placeholder::qr_image_tag($token, placeholder::QR_SMALL_PX), $context['qrcodesmall']);
        }
    }

    /**
     * Scanning the pass checks the person in once, on their earliest ticket; a second scan says
     * so. A ticket's own token is no QR code any more: it scans as unknown.
     */
    public function test_scan_finds_the_person_by_their_pass(): void {
        global $DB;
        $this->resetAfterTest();

        [$confcheckin, $participant, $reception] = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $first = ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $user->id);
        $second = ticket_service::issue_free_ticket((int) $confcheckin->id, $reception, (int) $user->id);
        $token = pass_service::get_token((int) $confcheckin->id, (int) $user->id);

        $result = checkin_service::record_checkin((int) $confcheckin->id, $token, (int) $staff->id);
        $this->assertFalse($result['alreadycheckedin']);
        $this->assertSame((int) $first->id, $result['ticketid']);
        $this->assertTrue($DB->record_exists('confcheckin_scan', ['ticketid' => $first->id, 'outcome' => 'admitted']));
        $this->assertFalse($DB->record_exists('confcheckin_scan', ['ticketid' => $second->id]));

        $again = checkin_service::record_checkin((int) $confcheckin->id, $token, (int) $staff->id);
        $this->assertTrue($again['alreadycheckedin']);
        $this->assertSame(1, $DB->count_records('confcheckin_scan', ['outcome' => 'admitted']));

        try {
            checkin_service::record_checkin((int) $confcheckin->id, $second->qrtoken, (int) $staff->id);
            $this->fail('A ticket token scanned.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidqrtoken', $e->errorcode);
        }
    }

    /**
     * A pass of another course's activity is refused, by find_for_instance() and by the scan.
     */
    public function test_pass_of_another_course_is_refused(): void {
        $this->resetAfterTest();

        [$confcheckin, $participant] = $this->create_activity();
        [$other, $otherparticipant] = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $user->id);
        ticket_service::issue_free_ticket((int) $other->id, $otherparticipant, (int) $user->id);
        $othertoken = pass_service::get_token((int) $other->id, (int) $user->id);
        $this->assertNotSame($othertoken, pass_service::get_token((int) $confcheckin->id, (int) $user->id));

        foreach (
            [
                fn() => pass_service::find_for_instance((int) $confcheckin->id, $othertoken),
                fn() => checkin_service::record_checkin((int) $confcheckin->id, $othertoken, (int) $staff->id),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('Another course\'s pass was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:qrtokenwrongevent', $e->errorcode);
            }
        }
    }

    /**
     * Reissuing gives a new token at once, and the old one no longer scans.
     */
    public function test_reissue_replaces_the_token(): void {
        $this->resetAfterTest();

        [$confcheckin, $participant] = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $user->id);
        $old = pass_service::get_token((int) $confcheckin->id, (int) $user->id);

        $pass = pass_service::reissue((int) $confcheckin->id, (int) $user->id);

        $this->assertNotSame($old, $pass->token);
        $this->assertSame($pass->token, pass_service::get_token((int) $confcheckin->id, (int) $user->id));
        $this->assertSame((int) $user->id, (int) pass_service::find_for_instance((int) $confcheckin->id, $pass->token)->userid);
        $this->expectExceptionMessage(get_string('error:invalidqrtoken', 'confcheckin'));
        pass_service::find_for_instance((int) $confcheckin->id, $old);
    }

    /**
     * The pass the check-in report reissues is bound to the activity: a user id whose pass is in
     * another course's activity (cross-course id) is refused.
     */
    public function test_reissue_is_bound_to_the_activity(): void {
        $this->resetAfterTest();

        [$confcheckin, $participant] = $this->create_activity();
        [$other, $otherparticipant] = $this->create_activity();
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);
        $context = \context_module::instance($cm->id);
        $ours = $this->getDataGenerator()->create_user();
        $theirs = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $ours->id);
        ticket_service::issue_free_ticket((int) $other->id, $otherparticipant, (int) $theirs->id);
        $admin = (int) get_admin()->id;

        $pass = pass_service::get_for_reissue($cm, $context, (int) $confcheckin->id, (int) $ours->id, $admin);
        $this->assertSame((int) $ours->id, (int) $pass->userid);
        $this->expectExceptionMessage(get_string('error:invalidticket', 'confcheckin'));
        pass_service::get_for_reissue($cm, $context, (int) $confcheckin->id, (int) $theirs->id, $admin);
    }

    /**
     * Deleting the activity, and a course reset of its tickets, delete the passes too.
     */
    public function test_passes_go_with_the_activity_and_a_reset(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confcheckin/lib.php');
        $this->resetAfterTest();

        [$confcheckin, $participant] = $this->create_activity();
        [$other, $otherparticipant] = $this->create_activity();
        $user = $this->getDataGenerator()->create_user();
        ticket_service::issue_free_ticket((int) $confcheckin->id, $participant, (int) $user->id);
        ticket_service::issue_free_ticket((int) $other->id, $otherparticipant, (int) $user->id);

        confcheckin_reset_userdata((object) ['courseid' => $other->course, 'reset_confcheckin_tickets' => 1]);
        $this->assertFalse($DB->record_exists('confcheckin_pass', ['confcheckin' => $other->id]));
        $this->assertTrue($DB->record_exists('confcheckin_pass', ['confcheckin' => $confcheckin->id]));

        confcheckin_delete_instance((int) $confcheckin->id);
        $this->assertSame(0, $DB->count_records('confcheckin_pass'));
    }

    /**
     * The activity page shows ticket holders the QR code of their own pass, and nobody else one.
     */
    public function test_pass_card(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $module = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = $generator->create_tickettype(['confcheckin' => $module->id, 'name' => 'Full'])->id;
        $holder = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Theo &amp; Co']);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $holder->id]);

        $html = \mod_confcheckin\output\pass_card::html((int) $module->id, $holder);
        $token = pass_service::get_token((int) $module->id, (int) $holder->id);
        $this->assertStringContainsString(placeholder::qr_data_uri($token, 8), $html);
        $this->assertStringContainsString('Theo &amp;amp; Co', $html);
        $this->assertSame('', \mod_confcheckin\output\pass_card::html((int) $module->id, $other));
    }
}
