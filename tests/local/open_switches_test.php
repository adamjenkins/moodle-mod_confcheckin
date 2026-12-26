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
use mod_confcheckin\output\my_tickets;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the switches of a whole activity: ticket sales, and each document for its holders
 * (owner, 2026-12-26).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(documents::class)]
#[CoversClass(instance_helper::class)]
#[CoversClass(ticket_service::class)]
#[CoversClass(my_tickets::class)]
final class open_switches_test extends advanced_testcase {
    /**
     * An activity with a free and a paid type, a promo code, a student and a teacher.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        global $DB;
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('mod_confcheckin');
        $f = new \stdClass();
        $f->course = $generator->create_course(['summary' => '']);
        $f->confcheckin = $generator->create_module('confcheckin', ['course' => $f->course->id]);
        $f->id = (int) $f->confcheckin->id;
        $f->cm = get_coursemodule_from_instance('confcheckin', $f->id);
        $f->context = \context_module::instance($f->cm->id);
        // Read back, for the columns' defaults.
        foreach (['free' => ['Member', '0.00'], 'paid' => ['Banquet', '5000.00']] as $key => [$name, $price]) {
            $type = $plugin->create_tickettype(['confcheckin' => $f->id, 'name' => $name, 'price' => $price]);
            $f->$key = $DB->get_record('confcheckin_tickettype', ['id' => $type->id], '*', MUST_EXIST);
        }
        $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin' => $f->id, 'code' => 'MAJ', 'tickettypeid' => $f->free->id, 'timesused' => 0, 'timecreated' => time(),
        ]);
        $f->student = $generator->create_and_enrol($f->course, 'student');
        $f->teacher = $generator->create_and_enrol($f->course, 'editingteacher');
        return $f;
    }

    /**
     * Switches one of the activity's columns.
     *
     * @param \stdClass $f The fixture
     * @param string $field Column
     * @param int $value 1 open, 0 closed
     */
    private function switch_to(\stdClass $f, string $field, int $value): void {
        global $DB;
        $DB->set_field('confcheckin', $field, $value, ['id' => $f->id]);
        $f->confcheckin = $DB->get_record('confcheckin', ['id' => $f->id]);
    }

    /**
     * Asserts that something is refused with this error.
     *
     * @param string $errorcode
     * @param callable $action
     */
    private function assert_refused(string $errorcode, callable $action): void {
        try {
            $action();
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
            return;
        }
        $this->fail('Not refused: ' . $errorcode);
    }

    /**
     * Closed sales stop free tickets, promo codes and purchases, of this activity only. Tickets from
     * the organiser's side are still issued.
     */
    public function test_closed_sales(): void {
        global $DB;
        $this->resetAfterTest();
        // Refused tickets roll their transaction back.
        $this->preventResetByRollback();
        $f = $this->create_fixture();
        $other = $this->create_fixture();
        $userid = (int) $f->student->id;
        $this->switch_to($f, 'salesopen', 0);

        $this->assert_refused('error:salesclosed', fn() => ticket_service::issue_free_ticket($f->id, (int) $f->free->id, $userid));
        $this->assert_refused('error:salesclosed', fn() => ticket_service::redeem_promocode($f->id, 'MAJ', $userid));
        $this->assert_refused(
            'error:salesclosed',
            fn() => ticket_service::require_can_start_purchase($f->id, $f->paid, $userid)
        );
        $this->assertSame(0, $DB->count_records('confcheckin_ticket', ['confcheckin' => $f->id]));
        $this->assertEquals(0, $DB->get_field('confcheckin_promocode', 'timesused', ['confcheckin' => $f->id]));

        $this->assertSame('door', ticket_service::issue_special_ticket($f->id, (int) $f->paid->id, $userid, 'door')->origin);
        $this->assertSame('grant', ticket_service::issue_granted_ticket($f->id, (int) $f->free->id, $userid)->origin);
        ticket_service::issue_free_ticket($other->id, (int) $other->free->id, (int) $other->student->id);

        $this->switch_to($f, 'salesopen', 1);
        ticket_service::redeem_promocode($f->id, 'MAJ', (int) $f->teacher->id);
    }

    /**
     * Whoever was already paying when sales closed can finish, and gets the ticket.
     */
    public function test_a_payment_underway_is_finished_after_sales_close(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $userid = (int) $f->student->id;
        ticket_service::require_can_start_purchase($f->id, $f->paid, $userid);
        $this->switch_to($f, 'salesopen', 0);
        ticket_service::require_can_start_purchase($f->id, $f->paid, $userid);
        $ticket = ticket_service::issue_purchased_ticket($f->id, (int) $f->paid->id, $userid);
        $this->assertSame('purchase', $ticket->origin);
    }

    /**
     * A closed document is refused to its holder and has no link, on its own; the organiser gets it.
     */
    public function test_closed_documents(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $studentid = (int) $f->student->id;
        $teacherid = (int) $f->teacher->id;
        $ticket = ticket_service::issue_purchased_ticket($f->id, (int) $f->paid->id, $studentid);
        $own = ticket_service::issue_purchased_ticket($f->id, (int) $f->paid->id, $teacherid);
        foreach ([$ticket, $own] as $checkin) {
            checkin_service::record_checkin($f->id, pass_service::get_token($f->id, (int) $checkin->userid), $teacherid);
        }
        $get = fn(string $type, \stdClass $of, int $viewerid) =>
            instance_helper::require_ticket_download($f->cm, $f->context, $of, $type, $viewerid);
        $page = function (int $userid) use ($f): string {
            global $PAGE;
            $url = new \moodle_url('/mod/confcheckin/view.php', ['id' => $f->cm->id]);
            $PAGE->set_url($url);
            ob_start();
            my_tickets::display($f->confcheckin, $f->cm, $f->context, $userid, $url, 3);
            return ob_get_clean();
        };

        foreach (documents::OPEN_FIELDS as $type => $field) {
            $this->switch_to($f, $field, 0);
            $this->assert_refused('error:documentclosed', fn() => $get($type, $ticket, $studentid));
            $get($type, $ticket, $teacherid);
            if ($type !== 'certificate') {
                // A teacher has no certificate of their own.
                $get($type, $own, $teacherid);
                $this->assertStringContainsString('type=' . $type . '"', $page($teacherid));
            }
            $closedpage = $page($studentid);
            foreach (array_keys(documents::OPEN_FIELDS) as $each) {
                if ($each !== $type) {
                    $get($each, $ticket, $studentid);
                    $this->assertStringContainsString('type=' . $each . '"', $closedpage);
                }
            }
            $this->assertStringNotContainsString('type=' . $type . '"', $closedpage);
            $this->assertStringContainsString(
                get_string('documentsclosed', 'confcheckin', get_string($type, 'confcheckin')),
                $closedpage
            );
            $this->switch_to($f, $field, 1);
        }
        $this->assertStringNotContainsString('Not open for download', $page($studentid));
    }
}
