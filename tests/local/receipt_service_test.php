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
use mod_confcheckin\event\receipt_amount_changed;
use mod_confcheckin\table\receiptamounts_table;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the amount a receipt prints, and correcting it.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(receipt_service::class)]
#[CoversClass(receipt_amount_changed::class)]
#[CoversClass(receiptamounts_table::class)]
final class receipt_service_test extends advanced_testcase {
    /**
     * An activity with one ticket type of 5000 yen and a ticket.
     *
     * @param string $origin How the ticket was got
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass, 3: \context_module} [$course, $tickettype, $ticket, $context]
     */
    private function create_ticket(string $origin): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $module = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = $generator->create_tickettype(['confcheckin' => $module->id, 'name' => 'Full'])->id;
        $DB->set_field('confcheckin_tickettype', 'price', '5000.00', ['id' => $typeid]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ticketid = $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $user->id, 'origin' => $origin])->id;
        return [
            $course,
            $DB->get_record('confcheckin_tickettype', ['id' => $typeid], '*', MUST_EXIST),
            $DB->get_record('confcheckin_ticket', ['id' => $ticketid], '*', MUST_EXIST),
            \context_module::instance($module->cmid),
        ];
    }

    /**
     * A correction is what the receipt prints from then on, and the log keeps both amounts.
     */
    public function test_override(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        [, $type, $ticket, $context] = $this->create_ticket('purchase');
        $this->assertSame('price', receipt_service::source($ticket));
        $this->assertSame(1, receipt_service::count_unrecorded((int) $type->id));
        $this->assertStringContainsString('5,000', receipt_service::cost_string($ticket, $type));

        $sink = $this->redirectEvents();
        receipt_service::override($ticket, $context, '4500', 'JPY');
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn ($event): bool => $event instanceof receipt_amount_changed
        ));

        $ticket = $DB->get_record('confcheckin_ticket', ['id' => $ticket->id], '*', MUST_EXIST);
        $this->assertSame(['4500.00', 'JPY', 'manual'], [
            $ticket->paidamount, $ticket->paidcurrency, receipt_service::source($ticket),
        ]);
        $this->assertStringContainsString('4,500', receipt_service::cost_string($ticket, $type));
        $this->assertSame(0, receipt_service::count_unrecorded((int) $type->id));

        $this->assertCount(1, $events);
        $this->assertSame(['oldamount' => '', 'oldcurrency' => '', 'amount' => '4500.00', 'currency' => 'JPY'], $events[0]->other);
        $this->assertSame((int) $ticket->userid, (int) $events[0]->relateduserid);
        $this->assertStringContainsString('from no recorded amount to 4500.00 JPY', $events[0]->get_description());
        $this->assertStringContainsString('receiptamounts.php?id=' . $context->instanceid, $events[0]->get_url()->out(false));
    }

    /**
     * An amount that is none is refused.
     */
    public function test_override_refuses(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        [, , $bought, $context] = $this->create_ticket('purchase');

        $calls = [
            'error:receiptamount'    => [
                [$bought, $context, '-1', 'JPY'], [$bought, $context, 'abc', 'JPY'], [$bought, $context, '', 'JPY'],
                [$bought, $context, '1.5', 'JPY'], [$bought, $context, '5', 'ZZZ'], [$bought, $context, '1e300', 'USD'],
            ],
        ];
        foreach ($calls as $error => $arguments) {
            foreach ($arguments as $call) {
                try {
                    receipt_service::override(...$call);
                    $this->fail("Accepted {$call[2]} {$call[3]}.");
                } catch (\moodle_exception $e) {
                    $this->assertSame($error, $e->errorcode);
                }
            }
        }
        $this->assertSame(0, $DB->count_records_select('confcheckin_ticket', 'paidamount IS NOT NULL'));
    }

    /**
     * The ticket id in the request is bound to the activity, to bought tickets, and to the viewer's groups.
     */
    public function test_get_ticket_is_bound_to_the_activity(): void {
        global $DB;

        $this->resetAfterTest();
        [$course, , $ticket, $context] = $this->create_ticket('purchase');
        [, , $other] = $this->create_ticket('purchase');
        $cm = get_coursemodule_from_id('confcheckin', $context->instanceid, 0, false, MUST_EXIST);
        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);
        $manager = (int) $this->getDataGenerator()->create_and_enrol($course, 'manager')->id;

        $found = receipt_service::get_ticket($confcheckin, $cm, (int) $ticket->id, $manager);
        $this->assertSame((int) $ticket->id, (int) $found->id);

        // Someone who sees only their own groups cannot reach a holder outside them.
        $teacher = (int) $this->getDataGenerator()->create_and_enrol($course, 'teacher')->id;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $cm->id]);
        rebuild_course_cache((int) $course->id, true);
        $separate = get_coursemodule_from_id('confcheckin', $cm->id, 0, false, MUST_EXIST);
        foreach ([[$cm, (int) $other->id, $manager], [$separate, (int) $ticket->id, $teacher]] as [$module, $id, $viewer]) {
            try {
                receipt_service::get_ticket($confcheckin, $module, $id, $viewer);
                $this->fail('Another ticket was found.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidticket', $e->errorcode);
            }
        }
    }

    /**
     * Amounts keep a third decimal only when there is one.
     */
    public function test_format_amount(): void {
        $this->assertSame('5000.00', receipt_service::format_amount(5000.0));
        $this->assertSame('102.49', receipt_service::format_amount(102.49));
        $this->assertSame('10.125', receipt_service::format_amount(10.125));
    }

    /**
     * Only a manager can open the page, by default.
     */
    public function test_only_managers_by_default(): void {
        $this->resetAfterTest();
        [$course, , , $context] = $this->create_ticket('purchase');

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'manager'));
        $this->assertSame((int) $context->id, (int) instance_helper::require_overridereceipt((int) $context->instanceid)[2]->id);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->expectException(\required_capability_exception::class);
        instance_helper::require_overridereceipt((int) $context->instanceid);
    }

    /**
     * The table shows each amount and where it comes from, sorts amounts as numbers, and escapes names.
     */
    public function test_table(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $table = new receiptamounts_table(new \moodle_url('/mod/confcheckin/receiptamounts.php'));
        $table->set_sortdata([['sortby' => 'amount', 'sortorder' => SORT_ASC]]);
        $table->setup();
        $type = (object) ['name' => 'Full', 'price' => '9000.00', 'currency' => 'JPY'];
        $holder = $this->getDataGenerator()->create_user(['lastname' => 'Theo &amp; Co']);
        $ticket = static fn (?string $amount, int $manual): \stdClass => (object) [
            'timecreated' => time(), 'paidamount' => $amount, 'paidcurrency' => $amount === null ? null : 'JPY',
            'paidmanual' => $manual,
        ];
        $table->add_ticket($ticket('10000.00', 1), $type, $holder, '');
        $table->add_ticket($ticket(null, 0), $type, $holder, '');
        $table->add_ticket($ticket('800.00', 0), null, null, '');
        $table->add_ticket($ticket(null, 0), null, null, '');

        $rows = $table->get_sorted_rows();
        $this->assertSame(
            array_map(
                static fn (string $source): string => get_string('receiptamountsource:' . $source, 'confcheckin'),
                ['recorded', 'price', 'manual', 'price']
            ),
            array_column($rows, 'source')
        );
        $this->assertSame('-', $rows[3]['amount']);
        $this->assertStringContainsString('Theo &amp;amp; Co', $rows[1]['fullname']);
    }

    /**
     * The ticket type's switch alone decides (owner, 2026-12-27: "If the receipt's enabled, everyone who has that
     * ticket gets that receipt"): on the person's page, for the download, in the ZIP and on the amounts page.
     */
    public function test_every_holder_of_a_type_that_gives_receipts_has_one(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (ticket_service::ORIGINS as $origin) {
            [, $type, $ticket, $context] = $this->create_ticket($origin);
            $userid = (int) $ticket->userid;
            $confcheckin = $DB->get_record('confcheckin', ['id' => $ticket->confcheckin], '*', MUST_EXIST);
            $cm = get_coursemodule_from_id('confcheckin', $context->instanceid, 0, false, MUST_EXIST);
            $url = new \moodle_url('/mod/confcheckin/view.php', ['id' => $cm->id]);
            $PAGE = new \moodle_page();
            $PAGE->set_url($url);
            $PAGE->set_context($context);
            $page = function () use ($confcheckin, $cm, $context, $userid, $url): string {
                ob_start();
                \mod_confcheckin\output\my_tickets::display($confcheckin, $cm, $context, $userid, $url, 3);
                return ob_get_clean();
            };
            $zip = fn(): array => array_keys(
                ticket_service::get_download_tickets($confcheckin, 'receipt', $cm, (int) get_admin()->id)
            );

            $this->assertStringContainsString('type=receipt"', $page(), $origin);
            instance_helper::require_ticket_download($cm, $context, $ticket, 'receipt', $userid);
            $this->assertEquals([$ticket->id], $zip(), $origin);
            $this->assertStringContainsString('5,000', receipt_service::cost_string($ticket, $type), $origin);
            receipt_service::override($ticket, $context, '4500', 'JPY');
            $this->assertSame('4500.00', $DB->get_field('confcheckin_ticket', 'paidamount', ['id' => $ticket->id]), $origin);

            documents::set((int) $confcheckin->id, (int) $type->id, 'receipt', false);
            $this->assertStringNotContainsString('type=receipt"', $page(), $origin);
            $this->assertSame([], $zip(), $origin);
            try {
                instance_helper::require_ticket_download($cm, $context, $ticket, 'receipt', $userid);
                $this->fail('Accepted: ' . $origin);
            } catch (\moodle_exception $e) {
                $this->assertSame('error:documentnotgiven', $e->errorcode);
            }
        }
    }
}
