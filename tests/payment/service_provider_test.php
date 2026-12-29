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

namespace mod_confcheckin\payment;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confcheckin\payment\service_provider, modeled on enrol_fee's own
 * tests/payment/service_provider_test.php.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(service_provider::class)]
final class service_provider_test extends advanced_testcase {
    /**
     * Creates a confcheckin instance with a payment account and one paid ticket type.
     *
     * @return array{0: \stdClass, 1: int, 2: \core_payment\account} [$confcheckin, $tickettypeid, $account]
     */
    private function create_fixture(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $account = $generator->get_plugin_generator('core_payment')->create_payment_account(['gateways' => 'paypal']);
        $course = $generator->create_course();

        $confcheckinrecord = $generator->create_module('confcheckin', [
            'course'           => $course->id,
            'paymentaccountid' => $account->get('id'),
        ]);
        $confcheckin = $DB->get_record('confcheckin', ['id' => $confcheckinrecord->id], '*', MUST_EXIST);

        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'   => $confcheckin->id,
            'name'          => 'Full conference pass',
            'price'         => '99.50',
            'currency'      => 'USD',
            'presenteronly' => 0,
            'sortorder'     => 0,
            'visible'       => 1,
            'soldcount'     => 0,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ]);

        return [$confcheckin, $tickettypeid, $account];
    }

    /**
     * get_payable() returns the ticket type's own price/currency and the instance's
     * configured payment account id -- for a user who can actually purchase.
     * Since the 2026-07-09 review fix, get_payable() runs the
     * mod/confcheckin:purchase check itself (it executes as the paying user in
     * every gateway flow), so the test runs as an enrolled student.
     */
    public function test_get_payable(): void {
        $this->resetAfterTest();

        [$confcheckin, $tickettypeid, $account] = $this->create_fixture();

        $course = get_course($confcheckin->course);
        $buyer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($buyer);

        $payable = service_provider::get_payable('tickettype', $tickettypeid);

        $this->assertEqualsWithDelta(99.50, $payable->get_amount(), 0.001);
        $this->assertSame('USD', $payable->get_currency());
        $this->assertSame($account->get('id'), $payable->get_account_id());
    }

    /**
     * get_payable() refuses a user without mod/confcheckin:purchase -- itemids
     * are guessable sequential ints, so without this any logged-in site user
     * could start (and complete) a checkout for a course they cannot access
     * (FABLE.md review, 2026-07-09).
     */
    public function test_get_payable_requires_purchase_capability(): void {
        $this->resetAfterTest();

        [, $tickettypeid] = $this->create_fixture();

        // Logged in, but not enrolled anywhere near the course.
        $stranger = $this->getDataGenerator()->create_user();
        $this->setUser($stranger);

        $this->expectException(\required_capability_exception::class);
        service_provider::get_payable('tickettype', $tickettypeid);
    }

    /**
     * Nobody can pay for a ticket of an activity they cannot open: a hidden one, or as a suspended
     * participant, who keeps the role (0.4.2 audit).
     *
     * @param string $case hidden or suspended
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['hidden'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['suspended'])]
    public function test_get_payable_requires_access(string $case): void {
        $this->resetAfterTest();

        [$confcheckin, $tickettypeid] = $this->create_fixture();
        $course = get_course($confcheckin->course);
        $buyer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        if ($case === 'hidden') {
            set_coursemodule_visible(get_coursemodule_from_instance('confcheckin', $confcheckin->id)->id, 0);
        } else {
            $instance = array_values(array_filter(enrol_get_instances($course->id, true), fn($i) => $i->enrol === 'manual'))[0];
            enrol_get_plugin('manual')->update_user_enrol($instance, $buyer->id, ENROL_USER_SUSPENDED);
        }
        $this->setUser($buyer);

        $this->expectExceptionMessage(get_string('error:invalidtickettype', 'confcheckin'));
        service_provider::get_payable('tickettype', $tickettypeid);
    }

    /**
     * get_payable() refuses (rather than silently using accountid 0) when the
     * confcheckin instance has no payment account configured.
     */
    public function test_get_payable_without_account_throws(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);

        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Ticket',
            'price'        => '10.00',
            'currency'     => 'USD',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);

        $this->expectException(\moodle_exception::class);
        service_provider::get_payable('tickettype', $tickettypeid);
    }

    /**
     * get_success_url() points at this ticket type's activity page, with the QR code and the tickets.
     */
    public function test_get_success_url(): void {
        global $CFG, $DB;
        $this->resetAfterTest();

        [$confcheckin, $tickettypeid] = $this->create_fixture();
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);

        $url = service_provider::get_success_url('tickettype', $tickettypeid);

        $this->assertSame(
            $CFG->wwwroot . '/mod/confcheckin/view.php?id=' . $cm->id,
            $url->out(false)
        );
    }

    /**
     * deliver_order() creates exactly one confcheckin_ticket row with origin = 'purchase'
     * and a genuinely random-looking qrtoken.
     */
    public function test_deliver_order_creates_one_ticket(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin, $tickettypeid, $account] = $this->create_fixture();
        $user = $this->getDataGenerator()->create_user();

        $paymentid = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment([
            'accountid' => $account->get('id'),
            'amount'    => 99.50,
            'userid'    => $user->id,
        ]);

        $result = service_provider::deliver_order('tickettype', $tickettypeid, $paymentid, (int) $user->id);
        $this->assertTrue($result);

        $tickets = $DB->get_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]);
        $this->assertCount(1, $tickets);

        $ticket = reset($tickets);
        $this->assertSame('purchase', $ticket->origin);
        $this->assertSame((int) $user->id, (int) $ticket->userid);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $ticket->qrtoken);
    }

    /**
     * A receipt keeps printing what was paid after the ticket type's price changes (bug, 2026-12-26:
     * it printed the type's price of the day the PDF was made).
     */
    public function test_receipt_keeps_the_amount_paid(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin, $tickettypeid, $account] = $this->create_fixture();
        $user = $this->getDataGenerator()->create_user();
        // With the gateway's surcharge: what was paid is not the price.
        $paymentid = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment([
            'accountid'   => $account->get('id'),
            'component'   => 'mod_confcheckin',
            'paymentarea' => 'tickettype',
            'itemid'      => $tickettypeid,
            'amount'      => '102.49',
            'currency'    => 'USD',
            'userid'      => $user->id,
        ]);
        $this->assertTrue(service_provider::deliver_order('tickettype', $tickettypeid, $paymentid, (int) $user->id));
        $DB->set_field('confcheckin_tickettype', 'price', '150.00', ['id' => $tickettypeid]);

        $ticket = $DB->get_record('confcheckin_ticket', ['tickettypeid' => $tickettypeid], '*', MUST_EXIST);
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid], '*', MUST_EXIST);
        $context = \mod_confcheckin\local\placeholder::build_context($confcheckin, $tickettype, $ticket, $user, 'receipt');
        $this->assertStringContainsString('102.49', $context['cost']);
        $this->assertSame($paymentid, (int) $ticket->paymentid);
    }

    /**
     * A payment that is not this buyer's for this ticket type is not taken as what they paid.
     */
    public function test_another_payment_is_not_recorded(): void {
        $this->resetAfterTest();
        global $DB;

        [, $tickettypeid, $account] = $this->create_fixture();
        $user = $this->getDataGenerator()->create_user();
        $paymentid = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment([
            'accountid' => $account->get('id'), 'component' => 'mod_confcheckin', 'paymentarea' => 'tickettype',
            'itemid' => $tickettypeid, 'amount' => '1.00', 'currency' => 'USD',
            'userid' => $this->getDataGenerator()->create_user()->id,
        ]);
        $this->assertTrue(service_provider::deliver_order('tickettype', $tickettypeid, $paymentid, (int) $user->id));

        $ticket = $DB->get_record('confcheckin_ticket', ['tickettypeid' => $tickettypeid], '*', MUST_EXIST);
        $this->assertSame(['99.50', 'USD', null], [$ticket->paidamount, $ticket->paidcurrency, $ticket->paymentid]);
    }

    /**
     * deliver_order() returns false (rather than throwing or overselling) when the
     * ticket type's capacity has already been exhausted by the time it runs -- see this
     * class's own docblock for why a rare payment/capacity race degrades this way.
     */
    public function test_deliver_order_returns_false_when_sold_out(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin, $tickettypeid, $account] = $this->create_fixture();
        $DB->set_field('confcheckin_tickettype', 'capacity', 1, ['id' => $tickettypeid]);
        $DB->set_field('confcheckin_tickettype', 'soldcount', 1, ['id' => $tickettypeid]);

        $user = $this->getDataGenerator()->create_user();
        $paymentid = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment([
            'accountid' => $account->get('id'),
            'amount'    => 99.50,
            'userid'    => $user->id,
        ]);

        $result = service_provider::deliver_order('tickettype', $tickettypeid, $paymentid, (int) $user->id);
        $this->assertFalse($result);
        $this->assertEquals(0, $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettypeid]));
    }

    /**
     * get_payable() refuses to start a checkout that delivery would refuse
     * (security audit 2026-10-28, F3): a hidden type, and a sold-out type.
     */
    public function test_get_payable_refuses_before_checkout_when_delivery_would_fail(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin, $tickettypeid] = $this->create_fixture();
        $course = get_course($confcheckin->course);
        $buyer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($buyer);

        $DB->set_field('confcheckin_tickettype', 'visible', 0, ['id' => $tickettypeid]);
        try {
            service_provider::get_payable('tickettype', $tickettypeid);
            $this->fail('A hidden ticket type must not be payable');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidtickettype', $e->errorcode);
        }

        $DB->set_field('confcheckin_tickettype', 'visible', 1, ['id' => $tickettypeid]);
        $DB->set_field('confcheckin_tickettype', 'capacity', 1, ['id' => $tickettypeid]);
        $DB->set_field('confcheckin_tickettype', 'soldcount', 1, ['id' => $tickettypeid]);
        try {
            service_provider::get_payable('tickettype', $tickettypeid);
            $this->fail('A sold-out ticket type must not be payable');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:tickettypesoldout', $e->errorcode);
        }
    }

    /**
     * get_payable() refuses an account from a context this course is not under
     * (security audit 2026-10-28, F2), such as another category's account.
     */
    public function test_get_payable_refuses_account_from_other_category(): void {
        $this->resetAfterTest();
        global $DB;

        [$confcheckin, $tickettypeid] = $this->create_fixture();
        $othercategory = $this->getDataGenerator()->create_category();
        $otheraccount = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account([
            'gateways'  => 'paypal',
            'contextid' => \context_coursecat::instance($othercategory->id)->id,
        ]);
        $DB->set_field('confcheckin', 'paymentaccountid', $otheraccount->get('id'), ['id' => $confcheckin->id]);

        $course = get_course($confcheckin->course);
        $buyer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($buyer);

        try {
            service_provider::get_payable('tickettype', $tickettypeid);
            $this->fail('An account from another category must not be used');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:nopaymentaccount', $e->errorcode);
        }
    }

    /**
     * is_account_usable_in_context() accepts a system account and a parent-category
     * account, and refuses a missing account and another category's account.
     */
    public function test_is_account_usable_in_context(): void {
        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();
        $othercategory = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $context = \context_course::instance($course->id);
        $paymentgenerator = $this->getDataGenerator()->get_plugin_generator('core_payment');

        $systemaccount = $paymentgenerator->create_payment_account();
        $categoryaccount = $paymentgenerator->create_payment_account([
            'contextid' => \context_coursecat::instance($category->id)->id,
        ]);
        $otheraccount = $paymentgenerator->create_payment_account([
            'contextid' => \context_coursecat::instance($othercategory->id)->id,
        ]);

        $this->assertTrue(service_provider::is_account_usable_in_context((int) $systemaccount->get('id'), $context));
        $this->assertTrue(service_provider::is_account_usable_in_context((int) $categoryaccount->get('id'), $context));
        $this->assertFalse(service_provider::is_account_usable_in_context((int) $otheraccount->get('id'), $context));
        $this->assertFalse(service_provider::is_account_usable_in_context(0, $context));
        $this->assertFalse(service_provider::is_account_usable_in_context(999999, $context));
    }
}
