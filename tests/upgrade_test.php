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

namespace mod_confcheckin;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Tests for mod_confcheckin's upgrade steps, run against a site that has rows.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('xmldb_confcheckin_upgrade')]
final class upgrade_test extends advanced_testcase {
    /**
     * The 2026121400 step gives every template saved before page sizes existed A4 with a
     * 15 mm margin, what it printed on before, and leaves a template that has a page size
     * alone; run twice, it changes nothing more.
     */
    public function test_2026121400_keeps_saved_templates_on_a4(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $template = static fn (string $type, ?string $pagesize, ?int $margin): int => (int) $DB->insert_record(
            'confcheckin_template',
            (object) [
                'confcheckin'   => $confcheckin->id,
                'templatetype'  => $type,
                'content'       => '<p>[[fullname]]</p>',
                'contentformat' => FORMAT_HTML,
                'pagesize'      => $pagesize,
                'pagemargin'    => $margin,
                'timecreated'   => time(),
                'timemodified'  => time(),
            ]
        );
        $legacybadge = $template('badge', null, null);
        $legacycertificate = $template('certificate', null, null);
        $set = $template('ticket', 'a6', 5);

        foreach ([1, 2] as $run) {
            set_config('version', 2026120600, 'mod_confcheckin');
            $this->assertTrue(xmldb_confcheckin_upgrade(2026120600));

            foreach ([$legacybadge, $legacycertificate] as $id) {
                $row = $DB->get_record('confcheckin_template', ['id' => $id], '*', MUST_EXIST);
                $this->assertSame('a4', $row->pagesize, "Run $run");
                $this->assertSame(15, (int) $row->pagemargin, "Run $run");
            }
            $row = $DB->get_record('confcheckin_template', ['id' => $set], '*', MUST_EXIST);
            $this->assertSame('a6', $row->pagesize, "Run $run");
            $this->assertSame(5, (int) $row->pagemargin, "Run $run");
            // The 2026121500 step's bleed: none for every template saved before it (the PDFs stay as they were).
            $this->assertSame(0, (int) $row->bleed, "Run $run");
        }
        // The upgrade ran to its last step: past the version it started from, and not beyond
        // version.php (a version bump with no schema change, such as 2026121600's capability risk
        // flag, has no step of its own).
        $plugin = new \stdClass();
        require($CFG->dirroot . '/mod/confcheckin/version.php');
        $reached = (int) get_config('mod_confcheckin', 'version');
        $this->assertGreaterThan(2026120600, $reached);
        $this->assertLessThanOrEqual((int) $plugin->version, $reached);
    }

    /**
     * The 2026121501 step makes one pass per ticket holder per activity, and a second run keeps
     * the passes it made.
     */
    public function test_2026121501_makes_a_pass_per_ticket_holder(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $holders = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        // Two tickets for the first holder, one for the second, written as an older version did.
        foreach ([$holders[0], $holders[0], $holders[1]] as $i => $holder) {
            $DB->insert_record('confcheckin_ticket', (object) [
                'confcheckin'  => $confcheckin->id,
                'tickettypeid' => 1,
                'userid'       => $holder->id,
                'origin'       => 'free',
                'qrtoken'      => str_repeat((string) $i, 64),
                'timecreated'  => time(),
                'timemodified' => time(),
            ]);
        }
        $this->assertSame(0, $DB->count_records('confcheckin_pass'));

        $tokens = [];
        foreach ([1, 2] as $run) {
            set_config('version', 2026121500, 'mod_confcheckin');
            $this->assertTrue(xmldb_confcheckin_upgrade(2026121500));
            $passes = $DB->get_records_menu('confcheckin_pass', ['confcheckin' => $confcheckin->id], '', 'userid, token');
            $this->assertEqualsCanonicalizing([$holders[0]->id, $holders[1]->id], array_keys($passes), "Run $run");
            foreach ($passes as $token) {
                $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
            }
            $tokens[$run] = $passes;
        }
        $this->assertSame($tokens[1], $tokens[2]);
    }

    /**
     * 2026121502 gives every activity the check-in point it had (any ticket, once, counts for
     * attendance) and makes its check-ins admitted scans there, so certificates stay earned. A
     * second run changes nothing.
     */
    public function test_2026121502_makes_checkpoints_and_scans_from_checkins(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        // As before checkpoints: none, and a check-in on the ticket.
        $DB->delete_records('confcheckin_checkpoint', ['confcheckin' => $confcheckin->id]);
        $holder = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $ticketid = $DB->insert_record('confcheckin_ticket', (object) [
            'confcheckin'  => $confcheckin->id,
            'tickettypeid' => 1,
            'userid'       => $holder->id,
            'origin'       => 'free',
            'qrtoken'      => str_repeat('a', 64),
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('confcheckin_checkin', (object) [
            'ticketid' => $ticketid, 'scannedby' => $staff->id, 'timecreated' => 1800000000,
        ]);

        foreach ([1, 2] as $run) {
            set_config('version', 2026121501, 'mod_confcheckin');
            $this->assertTrue(xmldb_confcheckin_upgrade(2026121501));
            $checkpoints = $DB->get_records('confcheckin_checkpoint', ['confcheckin' => $confcheckin->id]);
            $this->assertCount(1, $checkpoints, "Run $run");
            $checkpoint = reset($checkpoints);
            $this->assertEquals([1, 1, 'once'], [$checkpoint->alltypes, $checkpoint->countsforattendance, $checkpoint->mode]);
            $scans = $DB->get_records('confcheckin_scan', ['confcheckin' => $confcheckin->id]);
            $this->assertCount(1, $scans, "Run $run");
            $scan = reset($scans);
            $this->assertEquals(
                [$checkpoint->id, $holder->id, $ticketid, $staff->id, 'admitted', 1800000000],
                [$scan->checkpointid, $scan->userid, $scan->ticketid, $scan->scannedby, $scan->outcome, $scan->timecreated]
            );
        }
        $this->assertTrue(\mod_confcheckin\local\scan_service::has_attended((int) $confcheckin->id, (int) $holder->id));
    }

    /**
     * 2026121503 adds walkincertificate, on for existing activities, and the door ticket note.
     */
    public function test_2026121503_adds_walkincertificate_and_note(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        set_config('version', 2026121502, 'mod_confcheckin');
        $this->assertTrue(xmldb_confcheckin_upgrade(2026121502));
        $this->assertEquals(1, $DB->get_field('confcheckin', 'walkincertificate', ['id' => $confcheckin->id]));
        $this->assertArrayHasKey('note', $DB->get_columns('confcheckin_ticket'));
    }

    /**
     * 2026122606 adds the activity's switches, open for existing activities.
     */
    public function test_2026122606_adds_open_switches(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $fields = ['salesopen', 'badgeopen', 'ticketopen', 'receiptopen', 'certificateopen'];
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        foreach ($fields as $field) {
            $DB->get_manager()->drop_field(new \xmldb_table('confcheckin'), new \xmldb_field($field));
        }
        set_config('version', 2026122605, 'mod_confcheckin');
        $this->assertTrue(xmldb_confcheckin_upgrade(2026122605));
        $record = $DB->get_record('confcheckin', ['id' => $confcheckin->id]);
        foreach ($fields as $field) {
            $this->assertEquals(1, $record->$field, $field);
        }
    }

    /**
     * 2026121504 has the sponsor tables and the guest ticket fields, and runs again safely.
     */
    public function test_2026121504_adds_sponsors(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        set_config('version', 2026121503, 'mod_confcheckin');
        $this->assertTrue(xmldb_confcheckin_upgrade(2026121503));
        $dbman = $DB->get_manager();
        $this->assertTrue($dbman->table_exists('confcheckin_sponsor'));
        $this->assertTrue($dbman->table_exists('confcheckin_sponsor_staff'));
        $columns = $DB->get_columns('confcheckin_ticket');
        $this->assertArrayHasKey('sponsorid', $columns);
        $this->assertArrayHasKey('grantedby', $columns);
    }

    /**
     * 2026122601 stores what was paid on tickets bought before, where one payment fits one ticket;
     * where it is not clear, nothing is stored. A second run changes nothing.
     */
    public function test_2026122601_stores_what_was_paid(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = (int) $generator->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => 'Full'])->id;
        $payments = $this->getDataGenerator()->get_plugin_generator('core_payment');
        $accountid = $payments->create_payment_account(['gateways' => 'paypal'])->get('id');
        $now = time() - DAYSECS;

        $buy = function (
            array $paytimes,
            array $tickettimes,
            string $origin = 'purchase'
        ) use (
            $generator,
            $payments,
            $accountid,
            $typeid,
            $DB
        ): array {
            $userid = $this->getDataGenerator()->create_user()->id;
            foreach ($paytimes as $i => $time) {
                $payments->create_payment([
                    'accountid' => $accountid, 'component' => 'mod_confcheckin', 'paymentarea' => 'tickettype',
                    'itemid' => $typeid, 'userid' => $userid, 'amount' => (string) (5000 + $i), 'currency' => 'JPY',
                    'timecreated' => $time, 'timemodified' => $time,
                ]);
            }
            $ids = [];
            foreach ($tickettimes as $time) {
                $ticket = $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $userid, 'origin' => $origin]);
                $DB->set_field('confcheckin_ticket', 'timecreated', $time, ['id' => $ticket->id]);
                $ids[] = (int) $ticket->id;
            }
            return $ids;
        };
        $expected = [
            $buy([$now], [$now + 2])[0]                 => '5000.00',
            $buy([$now, $now + 60], [$now + 61])[0]     => null, // Two payments could be this ticket's.
            $buy([$now - DAYSECS], [$now])[0]           => null, // Too long before.
            $buy([$now + 5], [$now])[0]                 => null, // Paid after it was made.
            $buy([], [$now])[0]                         => null,
            $buy([$now], [$now], 'grant')[0]            => null,
        ];
        // Bought twice, a day apart: each its own payment.
        [$first, $second] = $buy([$now, $now + DAYSECS], [$now + 1, $now + DAYSECS + 1]);
        $expected += [$first => '5000.00', $second => '5001.00'];

        foreach ([1, 2] as $run) {
            set_config('version', 2026122600, 'mod_confcheckin');
            $this->assertTrue(xmldb_confcheckin_upgrade(2026122600));
            $stored = $DB->get_records_menu('confcheckin_ticket', ['tickettypeid' => $typeid], 'id', 'id, paidamount');
            ksort($expected);
            $this->assertSame($expected, $stored, "Run $run");
        }
        $this->assertNotNull($DB->get_field('confcheckin_ticket', 'paymentid', ['id' => $first]));
    }

    /**
     * 2026122900 gives every activity the Conference category, puts the types marked as conference tickets
     * in it, and drops the old column. A second run changes nothing.
     */
    public function test_2026122900_makes_the_conference_category(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();
        $this->preventResetByRollback();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $types = [];
        foreach ([1, 2] as $n) {
            $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
            $types[$n] = $generator->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => "Member $n"]);
            $types["b$n"] = $generator->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => "Banquet $n"]);
        }
        $DB->delete_records('confcheckin_category');
        $dbman = $DB->get_manager();
        $dbman->add_field(
            new \xmldb_table('confcheckin_tickettype'),
            new \xmldb_field('isconference', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0')
        );
        $DB->set_field_select('confcheckin_tickettype', 'isconference', 1, $DB->sql_like('name', '?'), ['Member%']);
        // As after an upgrade stopped between adding the column and its key; the card columns are not there yet.
        $table = new \xmldb_table('confcheckin_tickettype');
        $dbman->drop_key($table, new \xmldb_key('categoryid', XMLDB_KEY_FOREIGN, ['categoryid'], 'confcheckin_category', ['id']));
        $cardfields = ['description', 'showprice', 'showleft', 'showmaxperuser'];
        foreach ($cardfields as $name) {
            $dbman->drop_field($table, new \xmldb_field($name));
        }

        foreach ([1, 2] as $run) {
            set_config('version', 2026122701, 'mod_confcheckin');
            $this->assertTrue(xmldb_confcheckin_upgrade(2026122701));
            $this->assertArrayNotHasKey('isconference', $DB->get_columns('confcheckin_tickettype', false));
            $this->assertEmpty(array_diff($cardfields, array_keys($DB->get_columns('confcheckin_tickettype', false))));
            $this->assertTrue($dbman->index_exists($table, new \xmldb_index('cat', XMLDB_INDEX_NOTUNIQUE, ['categoryid'])));
            $categories = $DB->get_records('confcheckin_category', null, '', 'confcheckin, id, name, maxperuser, isconference');
            $this->assertCount(2, $categories, "Run $run");
            foreach ([1, 2] as $n) {
                $category = $categories[$types[$n]->confcheckin];
                $this->assertEquals(['', 1, 1], [$category->name, $category->maxperuser, $category->isconference]);
                $categoryid = $DB->get_field('confcheckin_tickettype', 'categoryid', ['id' => $types[$n]->id]);
                $this->assertEquals($category->id, $categoryid);
                $this->assertNull($DB->get_field('confcheckin_tickettype', 'categoryid', ['id' => $types["b$n"]->id]));
            }
        }
    }

    /**
     * 2026122902 lets every course role buy tickets, also where one was kept from it.
     */
    public function test_2026122902_lets_everybody_buy(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $capability = 'mod/confcheckin:purchase';
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confcheckin = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $context = \context_module::instance($confcheckin->cmid);
        $roles = $DB->get_records_menu('role', null, '', 'shortname, id');
        $users = [];
        foreach (['student', 'teacher', 'editingteacher', 'manager'] as $role) {
            $users[$role] = $this->getDataGenerator()->create_and_enrol($course, $role);
            $this->assertTrue(has_capability($capability, $context, $users[$role]), "$role on a new site");
            unassign_capability($capability, $roles[$role]);
        }
        assign_capability($capability, CAP_PROHIBIT, $roles['teacher'], \context_system::instance()->id);
        assign_capability($capability, CAP_PREVENT, $roles['manager'], $context->id);
        foreach ($users as $role => $user) {
            $this->assertFalse(has_capability($capability, $context, $user), "$role before");
        }

        set_config('version', 2026122901, 'mod_confcheckin');
        $this->assertTrue(xmldb_confcheckin_upgrade(2026122901));
        foreach ($users as $role => $user) {
            $this->assertTrue(has_capability($capability, $context, $user), "$role after");
        }
        $this->assertFalse(has_capability($capability, $context, guest_user()));
    }

    /**
     * 2026122903 lets organisers download their own certificate, except a role that was kept from it.
     */
    public function test_2026122903_lets_organisers_get_their_certificate(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/confcheckin/db/upgrade.php');
        $this->resetAfterTest();

        $capability = 'mod/confcheckin:viewowncertificate';
        $system = \context_system::instance();
        $roles = $DB->get_records_menu('role', null, '', 'shortname, id');
        foreach (['teacher', 'editingteacher', 'manager'] as $role) {
            $this->assertArrayHasKey($roles[$role], get_roles_with_capability($capability, CAP_ALLOW), "$role on a new site");
            unassign_capability($capability, $roles[$role]);
        }
        assign_capability($capability, CAP_PREVENT, $roles['manager'], $system->id);

        set_config('version', 2026122902, 'mod_confcheckin');
        $this->assertTrue(xmldb_confcheckin_upgrade(2026122902));
        $allowed = get_roles_with_capability($capability, CAP_ALLOW);
        $this->assertArrayHasKey($roles['teacher'], $allowed);
        $this->assertArrayHasKey($roles['editingteacher'], $allowed);
        $this->assertArrayNotHasKey($roles['manager'], $allowed);
    }
}
