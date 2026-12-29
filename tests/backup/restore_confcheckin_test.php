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

namespace mod_confcheckin\backup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/phpunit/classes/restore_date_testcase.php');
require_once($CFG->dirroot . '/mod/confcheckin/backup/moodle2/restore_confcheckin_stepslib.php');

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Backup/restore tests for mod_confcheckin (user request, 2026-07-06: "Also make sure
 * backup/restore/reset all works fine with all plugins").
 *
 * The critical things this exercises: same-plugin foreign keys (tickettypeid,
 * promocodeid) correctly remapped; a ticket's qrtoken is regenerated (never carried
 * over, since it carries a sitewide UNIQUE constraint and reusing the same secret would
 * let an original printed badge check in against the restored copy too); and
 * soldcount is recomputed from the actually-restored tickets rather than carried over
 * verbatim.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\restore_confcheckin_activity_structure_step::class)]
final class restore_confcheckin_test extends \restore_date_testcase {
    /**
     * A full backup/restore round-trip correctly reconstructs a confcheckin instance's
     * ticket types, promo codes, templates, tickets and check-ins, with same-plugin
     * foreign keys remapped, a fresh qrtoken issued per restored ticket, and soldcount
     * recomputed from the restored tickets.
     */
    public function test_backup_and_restore_remaps_and_regenerates(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');

        $now = time();
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Standard',
            'price'        => '0.00',
            'currency'     => 'USD',
            'capacity'     => null,
            'maxperuser'   => 4,
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 999, // Deliberately wrong -- must be recomputed, not carried over.
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        $promocodeid = (int) $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin'  => $confcheckin->id,
            'code'         => 'FREEBIE',
            'tickettypeid' => $tickettypeid,
            'maxuses'      => 10,
            'timesused'    => 1,
            'timecreated'  => $now,
        ]);
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'  => $confcheckin->id,
            'templatetype' => 'badge',
            'content'      => '<p>[[fullname]]</p>',
            'contentformat' => FORMAT_HTML,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);

        $attendee = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();

        $ticket = \mod_confcheckin\local\ticket_service::redeem_promocode(
            (int) $confcheckin->id,
            'FREEBIE',
            (int) $attendee->id
        );
        $oldqrtoken = $ticket->qrtoken;
        $oldpass = \mod_confcheckin\local\pass_service::get_token((int) $confcheckin->id, (int) $attendee->id);

        \mod_confcheckin\local\checkin_service::record_checkin((int) $confcheckin->id, $oldpass, (int) $staff->id);
        // A second checkpoint admitting only this type, daily (2026-12-15).
        \mod_confcheckin\local\checkpoint_service::save((int) $confcheckin->id, (object) [
            'name' => 'Reception', 'mode' => 'daily', 'alltypes' => 0, 'countsforattendance' => 0,
        ], [$tickettypeid]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);

        $newtickettype = $DB->get_record(
            'confcheckin_tickettype',
            ['confcheckin' => $newconfcheckin->id],
            '*',
            MUST_EXIST
        );
        $this->assertSame('Standard', $newtickettype->name);
        // The maxperuser value must round-trip: it was missing from the backup field list, so
        // every restore silently converted custom caps (and "unlimited") to the
        // column default of 1 (FABLE.md review, 2026-07-09).
        $this->assertSame(4, (int) $newtickettype->maxperuser);
        // The critical soldcount check: recomputed from the restored ticket, not the
        // deliberately-wrong 999 carried over from the backup.
        $this->assertSame(1, (int) $newtickettype->soldcount);

        $newpromocode = $DB->get_record('confcheckin_promocode', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame((int) $newtickettype->id, (int) $newpromocode->tickettypeid);

        // The checkpoints come back in order with their settings, the reception's type mapped.
        $newcheckpoints = array_values(\mod_confcheckin\local\checkpoint_service::get_checkpoints((int) $newconfcheckin->id));
        $this->assertSame(['Check-in', 'Reception'], array_column($newcheckpoints, 'name'));
        $this->assertSame('daily', $newcheckpoints[1]->mode);
        $this->assertSame(
            [(int) $newtickettype->id],
            \mod_confcheckin\local\checkpoint_service::get_type_ids((int) $newcheckpoints[1]->id)
        );
        $this->assertTrue(\mod_confcheckin\local\scan_service::has_attended((int) $newconfcheckin->id, (int) $attendee->id));
        $this->assertNotSame($promocodeid, (int) $newpromocode->id);

        $newticket = $DB->get_record('confcheckin_ticket', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame((int) $newtickettype->id, (int) $newticket->tickettypeid);
        $this->assertSame((int) $newpromocode->id, (int) $newticket->promocodeid);

        // The critical qrtoken check: regenerated, never the original value.
        $this->assertNotSame($oldqrtoken, $newticket->qrtoken);
        $this->assertSame(64, strlen($newticket->qrtoken));
        // The pass, the badge's QR code, is made fresh too (owner, 2026-12-15): the old badge
        // does not scan in the copy.
        $newpass = $DB->get_record('confcheckin_pass', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame((int) $newticket->userid, (int) $newpass->userid);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $newpass->token);
        $this->assertNotSame($oldpass, $newpass->token);
        try {
            \mod_confcheckin\local\pass_service::find_for_instance((int) $newconfcheckin->id, $oldpass);
            $this->fail('The original badge scanned in the restored activity.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:qrtokenwrongevent', $e->errorcode);
        }

        $newcheckin = $DB->get_record('confcheckin_scan', ['ticketid' => $newticket->id, 'outcome' => 'admitted'], '*', MUST_EXIST);
        $this->assertSame((int) $staff->id, (int) $newcheckin->scannedby);

        $newtemplate = $DB->get_record('confcheckin_template', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame('<p>[[fullname]]</p>', $newtemplate->content);
    }

    /**
     * Sponsors come back with their ticket type and staff mapped, and a guest ticket keeps its
     * sponsor and giver (2026-12-15).
     */
    public function test_sponsors_are_restored(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Guest', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 0, 'visible' => 0, 'soldcount' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $sponsorid = (int) $DB->insert_record('confcheckin_sponsor', (object) [
            'confcheckin' => $confcheckin->id, 'name' => 'Acme', 'tickettypeid' => $tickettypeid,
            'allowance' => 5, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $staff = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $guest = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $DB->insert_record('confcheckin_sponsor_staff', (object) ['sponsorid' => $sponsorid, 'userid' => $staff->id]);
        \mod_confcheckin\local\ticket_service::issue_special_ticket(
            (int) $confcheckin->id,
            $tickettypeid,
            (int) $guest->id,
            'sponsor',
            ['sponsorid' => $sponsorid, 'grantedby' => (int) $staff->id]
        );

        $newcourseid = $this->backup_and_restore($course);
        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newsponsor = $DB->get_record('confcheckin_sponsor', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $newtype = $DB->get_record('confcheckin_tickettype', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame(['Acme', (int) $newtype->id, 5], [
            $newsponsor->name, (int) $newsponsor->tickettypeid, (int) $newsponsor->allowance,
        ]);
        $this->assertTrue($DB->record_exists(
            'confcheckin_sponsor_staff',
            ['sponsorid' => $newsponsor->id, 'userid' => $staff->id]
        ));
        $newticket = $DB->get_record('confcheckin_ticket', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame([(int) $newsponsor->id, (int) $staff->id, 'sponsor'], [
            (int) $newticket->sponsorid, (int) $newticket->grantedby, $newticket->origin,
        ]);
    }

    /**
     * addtogroupid (user request, 2026-07-07) is a course-level group reference, same
     * remapping class as groupid/eligibilitygroupid -- must be resolved to the
     * RESTORED copy of the group in after_restore(), never left pointing at the
     * original course's group id.
     */
    public function test_addtogroupid_is_remapped(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Volunteers']);

        $now = time();
        $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'   => $confcheckin->id,
            'name'          => 'Standard',
            'price'         => '0.00',
            'currency'      => 'USD',
            'sortorder'     => 0,
            'visible'       => 1,
            'soldcount'     => 0,
            'addtogroupid'  => $group->id,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newtickettype = $DB->get_record(
            'confcheckin_tickettype',
            ['confcheckin' => $newconfcheckin->id],
            '*',
            MUST_EXIST
        );
        $newgroup = $DB->get_record('groups', ['courseid' => $newcourseid, 'name' => 'Volunteers'], '*', MUST_EXIST);

        $this->assertSame((int) $newgroup->id, (int) $newtickettype->addtogroupid);
        $this->assertNotSame((int) $group->id, (int) $newtickettype->addtogroupid);
    }

    /**
     * A type for members of a group that is not in the backup is restored hidden, not open to everybody
     * (0.4.2 audit). Its group was deleted, so the backup names one that cannot be found again.
     */
    public function test_type_without_its_required_group_is_restored_hidden(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        foreach (['Members' => 987654, 'Everybody' => null] as $name => $groupid) {
            $DB->insert_record('confcheckin_tickettype', (object) [
                'confcheckin' => $confcheckin->id, 'name' => $name, 'price' => '0.00', 'currency' => 'JPY', 'visible' => 1,
                'eligibilitygroupid' => $groupid, 'timecreated' => time(), 'timemodified' => time(),
            ]);
        }

        $newcourseid = $this->backup_and_restore($course);

        $newid = $DB->get_field('confcheckin', 'id', ['course' => $newcourseid], MUST_EXIST);
        $this->assertEquals(
            ['Members' => 0, 'Everybody' => 1],
            $DB->get_records_menu('confcheckin_tickettype', ['confcheckin' => $newid], 'id', 'name, visible')
        );
    }

    /**
     * A ticket type's marker text and marker image survive backup and restore, the
     * image moved to the restored type's id (MoodleMoot 2027 spec item 4).
     */
    public function test_marker_text_and_image_are_restored(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $cm = get_coursemodule_from_instance('confcheckin', $confcheckin->id);
        $context = \context_module::instance($cm->id);

        $now = time();
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Banquet',
            'price'        => '0.00',
            'currency'     => 'JPY',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'markertext'   => 'B',
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_confcheckin',
            'filearea'  => \mod_confcheckin\local\marker::FILEAREA,
            'itemid'    => $tickettypeid,
            'filepath'  => '/',
            'filename'  => 'banquet.png',
        ], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newcm = get_coursemodule_from_instance('confcheckin', $newconfcheckin->id);
        $newcontext = \context_module::instance($newcm->id);
        $newtickettype = $DB->get_record('confcheckin_tickettype', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);

        $this->assertSame('B', $newtickettype->markertext);
        $file = \mod_confcheckin\local\marker::get_image_file($newcontext, (int) $newtickettype->id);
        $this->assertNotNull($file);
        $this->assertSame('banquet.png', $file->get_filename());
    }

    /**
     * A template's ticket_symbol_<id> placeholders name the RESTORED ticket types after a
     * restore, so the markers still print (bug, 2026-12-14: the template kept the old
     * ids, which name no ticket type of the restored activity, so the markers printed nothing).
     */
    public function test_template_ticket_symbol_placeholders_are_remapped(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $typeids = [];
        foreach (['Conference' => 'C', 'Dinner' => 'DINNER'] as $name => $markertext) {
            $typeids[$name] = (int) $DB->insert_record('confcheckin_tickettype', (object) [
                'confcheckin'  => $confcheckin->id,
                'name'         => $name,
                'price'        => '0.00',
                'currency'     => 'JPY',
                'sortorder'    => count($typeids),
                'visible'      => 1,
                'soldcount'    => 0,
                'markertext'   => $markertext,
                'timecreated'  => $now,
                'timemodified' => $now,
            ]);
        }
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'badge',
            'content'       => '<p>[[fullname]] [[ticket_symbol_' . $typeids['Dinner'] . ']]'
                . ' [[ticket_symbol_' . $typeids['Conference'] . ']]</p>',
            'contentformat' => FORMAT_HTML,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);
        $attendee = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($attendee->id, $course->id);
        \mod_confcheckin\local\ticket_service::issue_free_ticket(
            (int) $confcheckin->id,
            $typeids['Dinner'],
            (int) $attendee->id
        );

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newtypeids = $DB->get_records_menu('confcheckin_tickettype', ['confcheckin' => $newconfcheckin->id], '', 'name, id');
        $newtemplate = $DB->get_record('confcheckin_template', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);

        $this->assertSame(
            '<p>[[fullname]] [[ticket_symbol_' . $newtypeids['Dinner'] . ']]'
                . ' [[ticket_symbol_' . $newtypeids['Conference'] . ']]</p>',
            $newtemplate->content
        );

        // And the marker itself prints for the restored holder of the Dinner ticket.
        $rendered = \mod_confcheckin\local\placeholder::render(
            $newtemplate->content,
            \mod_confcheckin\local\marker::build_placeholders($newconfcheckin, (int) $attendee->id)
        );
        // Only markers are in this context, so fullname prints '' and the Conference
        // marker '' (the holder has no Conference ticket).
        $this->assertSame('<p> DINNER </p>', $rendered);
    }

    /**
     * A same-site restore keeps a system-level payment account, which the restored
     * course can use (security audit 2026-10-28, F2).
     */
    public function test_restore_keeps_usable_payment_account(): void {
        global $DB;

        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        [$course] = $this->create_course_and_module('confcheckin', ['paymentaccountid' => $account->get('id')]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame((int) $account->get('id'), (int) $newconfcheckin->paymentaccountid);
    }

    /**
     * A restore clears a payment account the target course cannot use, such as one
     * that belongs to an unrelated category (security audit 2026-10-28, F2).
     */
    public function test_restore_clears_unusable_payment_account(): void {
        global $DB;

        $othercategory = $this->getDataGenerator()->create_category();
        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account([
            'contextid' => \context_coursecat::instance($othercategory->id)->id,
        ]);
        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        // Set directly: mod_form would refuse this account for this course.
        $DB->set_field('confcheckin', 'paymentaccountid', $account->get('id'), ['id' => $confcheckin->id]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertNull($newconfcheckin->paymentaccountid);
    }

    /**
     * Restored promo codes are held to PARAM_ALPHANUMEXT, and a code that is empty
     * after cleaning is dropped (security audit 2026-10-28, F6).
     */
    public function test_restore_cleans_promocodes(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Standard',
            'price'        => '0.00',
            'currency'     => 'USD',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        foreach (['GOOD-CODE', 'BAD CODE!', '!!!'] as $code) {
            $DB->insert_record('confcheckin_promocode', (object) [
                'confcheckin'  => $confcheckin->id,
                'code'         => $code,
                'tickettypeid' => $tickettypeid,
                'maxuses'      => null,
                'timesused'    => 0,
                'timecreated'  => $now,
            ]);
        }

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $codes = $DB->get_fieldset_select('confcheckin_promocode', 'code', 'confcheckin = ?', [$newconfcheckin->id]);
        sort($codes);
        $this->assertSame(['BADCODE', 'GOOD-CODE'], $codes);
    }

    /**
     * sanitise_restored_tickettype() repairs values tickettype_form would refuse,
     * and hides the type whenever the repair could change what a buyer pays
     * (security audit 2026-10-28, F6).
     */
    public function test_sanitise_restored_tickettype(): void {
        $this->resetAfterTest();

        $valid = (object) [
            'price' => '1500', 'currency' => 'JPY', 'capacity' => '100', 'maxperuser' => '2', 'visible' => 1,
        ];
        \restore_confcheckin_activity_structure_step::sanitise_restored_tickettype($valid);
        $this->assertSame('1500', $valid->price);
        $this->assertSame('JPY', $valid->currency);
        $this->assertSame(1, $valid->visible);

        $badprice = (object) ['price' => '-5', 'currency' => 'USD', 'capacity' => null, 'maxperuser' => null, 'visible' => 1];
        \restore_confcheckin_activity_structure_step::sanitise_restored_tickettype($badprice);
        $this->assertSame('0.00', $badprice->price);
        $this->assertSame(0, $badprice->visible);

        $badcurrency = (object) ['price' => '10', 'currency' => 'ZZZ', 'capacity' => null, 'maxperuser' => null, 'visible' => 1];
        \restore_confcheckin_activity_structure_step::sanitise_restored_tickettype($badcurrency);
        $this->assertSame('JPY', $badcurrency->currency);
        $this->assertSame(0, $badcurrency->visible);

        $fractional = (object) ['price' => '500.5', 'currency' => 'JPY', 'capacity' => null, 'maxperuser' => null, 'visible' => 1];
        \restore_confcheckin_activity_structure_step::sanitise_restored_tickettype($fractional);
        $this->assertSame(0, $fractional->visible);

        $badcounts = (object) ['price' => '10', 'currency' => 'USD', 'capacity' => '-3', 'maxperuser' => '-1', 'visible' => 1];
        \restore_confcheckin_activity_structure_step::sanitise_restored_tickettype($badcounts);
        $this->assertSame(0, $badcounts->capacity);
        $this->assertSame(1, $badcounts->maxperuser);
        $this->assertSame(0, $badcounts->visible);
    }

    /**
     * A ticket type whose availability window is hidden stays hidden after backup and
     * restore (preflight 4d, 2026-12-05: showavailability was missing from the backup,
     * so a restore set it to the column default and showed the dates on the purchase page).
     */
    public function test_showavailability_is_restored(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'      => $confcheckin->id,
            'name'             => 'Announced later',
            'price'            => '0.00',
            'currency'         => 'JPY',
            'sortorder'        => 0,
            'visible'          => 1,
            'soldcount'        => 0,
            'validfrom'        => $now + WEEKSECS,
            'showavailability' => 0,
            'description' => 'All sessions',
            'showprice' => 0,
            'showleft' => 1,
            'showmaxperuser' => 1,
            'timecreated'      => $now,
            'timemodified'     => $now,
        ]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newtickettype = $DB->get_record('confcheckin_tickettype', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $newtickettype->showavailability);
        $this->assertEquals(['All sessions', 0, 1, 1], [$newtickettype->description, $newtickettype->showprice,
            $newtickettype->showleft, $newtickettype->showmaxperuser]);
    }

    /**
     * Restore cleans text the forms would have cleaned (preflight 3a, 2026-12-05): a ticket
     * type's name and marker text as PARAM_TEXT, a template's HTML and presentation info
     * format through clean_text(), so markup the forms never accept cannot arrive by backup.
     */
    public function test_restore_cleans_text_fields(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $name = 'Gala<script>alert(1)</script> <b>dinner</b>';
        $markertext = '<i onclick="x()">VIP</i>';
        $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => $name,
            'price'        => '0.00',
            'currency'     => 'JPY',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 0,
            'markertext'   => $markertext,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'            => $confcheckin->id,
            'templatetype'           => 'badge',
            'content'                => '<p>[[fullname]]</p><script>alert(1)</script><img src="x" onerror="alert(1)">',
            'contentformat'          => FORMAT_HTML,
            'presentationinfoformat' => '<strong>{title}</strong><script>alert(2)</script>',
            'timecreated'            => $now,
            'timemodified'           => $now,
        ]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newtickettype = $DB->get_record('confcheckin_tickettype', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame(clean_param($name, PARAM_TEXT), $newtickettype->name);
        $this->assertStringNotContainsString('<script', $newtickettype->name);
        $this->assertSame('VIP', $newtickettype->markertext);

        $newtemplate = $DB->get_record('confcheckin_template', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertStringContainsString('<p>[[fullname]]</p>', $newtemplate->content);
        $this->assertStringNotContainsString('<script', $newtemplate->content);
        $this->assertStringNotContainsString('onerror', $newtemplate->content);
        $this->assertSame('<strong>{title}</strong>', $newtemplate->presentationinfoformat);
    }

    /**
     * A crafted backup's checkpoint name, sponsor name and allowance, door note and scan outcome
     * are cleaned as the forms and the scanner clean them (preflight 3a, 2026-12-16): plain text,
     * an allowance of none or at least 0, and only the outcomes the scanner writes.
     */
    public function test_restore_cleans_checkpoint_sponsor_and_scan_fields(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $id = (int) $confcheckin->id;
        $hostile = 'Gala<script>alert(1)</script> <b>dinner</b>';
        $tickettypeid = (int) $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin' => $id, 'name' => 'Guest', 'price' => '0.00', 'currency' => 'JPY',
            'sortorder' => 0, 'visible' => 0, 'soldcount' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $DB->insert_record('confcheckin_sponsor', (object) [
            'confcheckin' => $id, 'name' => $hostile, 'tickettypeid' => $tickettypeid,
            'allowance' => -3, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $checkpointid = (int) $DB->insert_record('confcheckin_checkpoint', (object) [
            'confcheckin' => $id, 'name' => $hostile, 'mode' => 'once', 'alltypes' => 1,
            'countsforattendance' => 0, 'sortorder' => 9, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $guest = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ticket = \mod_confcheckin\local\ticket_service::issue_special_ticket(
            $id,
            $tickettypeid,
            (int) $guest->id,
            'door',
            ['note' => '<img src="http://example.invalid/x.png">Paid cash']
        );
        foreach (['admitted', 'bogus<b>'] as $outcome) {
            $DB->insert_record('confcheckin_scan', (object) [
                'confcheckin' => $id, 'checkpointid' => $checkpointid, 'userid' => $guest->id,
                'ticketid' => $ticket->id, 'scannedby' => get_admin()->id, 'outcome' => $outcome,
                'day' => 0, 'timecreated' => $now,
            ]);
        }

        $newcourseid = $this->backup_and_restore($course);
        $newid = (int) $DB->get_field('confcheckin', 'id', ['course' => $newcourseid], MUST_EXIST);
        $sponsor = $DB->get_record('confcheckin_sponsor', ['confcheckin' => $newid], '*', MUST_EXIST);
        $this->assertSame([clean_param($hostile, PARAM_TEXT), 0], [$sponsor->name, (int) $sponsor->allowance]);
        $checkpoint = $DB->get_record('confcheckin_checkpoint', ['confcheckin' => $newid, 'sortorder' => 9], '*', MUST_EXIST);
        $this->assertSame(clean_param($hostile, PARAM_TEXT), $checkpoint->name);
        $note = $DB->get_field('confcheckin_ticket', 'note', ['confcheckin' => $newid, 'userid' => $guest->id], MUST_EXIST);
        $this->assertStringNotContainsString('<img', $note);
        $this->assertSame(['admitted'], array_values($DB->get_fieldset_select(
            'confcheckin_scan',
            'outcome',
            'confcheckin = ? AND checkpointid = ?',
            [$newid, $checkpoint->id]
        )));
    }

    /**
     * A template's page size and margin survive backup and restore (2026-12-14).
     */
    public function test_template_page_size_is_restored(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'badge',
            'content'       => '<p>[[fullname]]</p>',
            'contentformat' => FORMAT_HTML,
            'pagesize'      => 'businesscard',
            'pagemargin'    => 4,
            'bleed'         => 5,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $newtemplate = $DB->get_record('confcheckin_template', ['confcheckin' => $newconfcheckin->id], '*', MUST_EXIST);
        $this->assertSame('businesscard', $newtemplate->pagesize);
        $this->assertSame(4, (int) $newtemplate->pagemargin);
        $this->assertSame(5, (int) $newtemplate->bleed);
    }

    /**
     * A template's embedded raster images (data:image/png, jpeg, gif) and TCPDF page breaks
     * survive restore; other data: URIs, and anything else HTMLPurifier refuses, still go
     * (bug, 2026-12-14: the MoodleMoot Japan 2027 badge, built on a test site to be restored
     * on production, arrived with every image stripped by clean_text()).
     */
    public function test_template_embedded_images_survive_restore(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQ'
            . 'AAAABJRU5ErkJggg==';
        $jpeg = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP////8=';
        $now = time();
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'badge',
            'content'       => '<div><img src="' . $png . '" width="100mm" height="42mm" alt="Header"></div>'
                . '<p>[[lastname]]</p><img src="' . $jpeg . '" style="width:20px;height:10px;" onerror="alert(1)">'
                . '<img src="data:image/svg+xml;base64,PHN2Zy8+" width="5mm">'
                . '<img src="data:text/html;base64,PHNjcmlwdD4=">'
                . '<br pagebreak="true" /><p>Back</p>',
            'contentformat' => FORMAT_HTML,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $content = $DB->get_field('confcheckin_template', 'content', ['confcheckin' => $newconfcheckin->id], MUST_EXIST);
        $this->assertStringContainsString('<img src="' . $png . '" width="100mm" height="42mm" alt="" />', $content);
        $this->assertStringContainsString('<img src="' . $jpeg . '" style="width:20px;height:10px;" alt="" />', $content);
        $this->assertStringContainsString('<br pagebreak="true" />', $content);
        $this->assertStringContainsString('<p>[[lastname]]</p>', $content);
        $this->assertStringContainsString('<p>Back</p>', $content);
        $this->assertStringNotContainsString('svg', $content);
        $this->assertStringNotContainsString('text/html', $content);
        $this->assertStringNotContainsString('onerror', $content);
    }

    /**
     * A ticket keeps the amount on its receipt, and that it was corrected by hand, but not the payment's
     * number, which means nothing in the copy; an amount no form would accept is left out.
     */
    public function test_amount_paid_survives_restore(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = (int) $generator->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => 'Full'])->id;
        $rows = [
            'purchase'  => ['paidamount' => '5000.00', 'paidcurrency' => 'JPY', 'paidmanual' => 1, 'paymentid' => 12],
            'grant'     => ['paidamount' => '8000.00', 'paidcurrency' => 'JPY', 'paidmanual' => 1],
            'badamount' => ['paidamount' => '<b>1</b>', 'paidcurrency' => 'JPY'],
            'badmoney'  => ['paidamount' => '5', 'paidcurrency' => 'ZZZ'],
        ];
        foreach ($rows as $lastname => $fields) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => $lastname]);
            $origin = $lastname === 'grant' ? 'grant' : 'purchase';
            $ticket = $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $user->id, 'origin' => $origin]);
            $DB->update_record('confcheckin_ticket', (object) (['id' => $ticket->id] + $fields));
        }

        $newcourseid = $this->backup_and_restore($course);

        $restored = $DB->get_records_sql(
            "SELECT u.lastname, t.paidamount, t.paidcurrency, t.paidmanual, t.paymentid
               FROM {confcheckin_ticket} t
               JOIN {confcheckin} c ON c.id = t.confcheckin
               JOIN {user} u ON u.id = t.userid
              WHERE c.course = ?",
            [$newcourseid]
        );
        $values = static fn (string $name): array => [
            $restored[$name]->paidamount, $restored[$name]->paidcurrency, (int) $restored[$name]->paidmanual,
            $restored[$name]->paymentid,
        ];
        $this->assertSame(['5000.00', 'JPY', 1, null], $values('purchase'));
        $this->assertSame(['8000.00', 'JPY', 1, null], $values('grant'));
        $this->assertSame([null, null, 0, null], $values('badamount'));
        $this->assertSame([null, null, 0, null], $values('badmoney'));
    }

    /**
     * A ticket's origin is printed, so only the ones the plugin writes are restored (security review,
     * 2026-12-26). Any other becomes free.
     */
    public function test_restore_checks_ticket_origin(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $typeid = (int) $generator->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => 'Full'])->id;
        foreach (['<script src=//a.bc>', 'door'] as $origin) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $generator->create_ticket(['tickettypeid' => $typeid, 'userid' => $user->id, 'origin' => $origin]);
        }

        $newcourseid = $this->backup_and_restore($course);

        $newid = $DB->get_field('confcheckin', 'id', ['course' => $newcourseid], MUST_EXIST);
        $origins = $DB->get_fieldset('confcheckin_ticket', 'origin', ['confcheckin' => $newid]);
        sort($origins);
        $this->assertSame(['door', 'free'], $origins);
    }

    /**
     * Restore keeps only templates of a type the plugin has, and cleans the activity's name and its
     * certificate setting as the form does (pre-flight 3a, 2026-12-26).
     */
    public function test_restore_checks_template_type_and_activity_fields(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $DB->update_record('confcheckin', (object) [
            'id' => $confcheckin->id, 'name' => 'Moot <script>alert(1)</script>tickets', 'walkincertificate' => 7,
        ]);
        foreach (['badge', 'nosuchtype'] as $type) {
            $DB->insert_record('confcheckin_template', (object) [
                'confcheckin' => $confcheckin->id, 'templatetype' => $type, 'content' => '<p>x</p>',
                'contentformat' => FORMAT_HTML, 'timecreated' => time(), 'timemodified' => time(),
            ]);
        }

        $newcourseid = $this->backup_and_restore($course);

        $new = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame(['badge'], $DB->get_fieldset('confcheckin_template', 'templatetype', ['confcheckin' => $new->id]));
        $this->assertStringNotContainsString('<script', $new->name);
        $this->assertSame(1, (int) $new->walkincertificate);
    }

    /**
     * Table and cell sizes in mm, or in part per cents, come back as they were (bug, 2026-12-26:
     * a restored badge lost its fixed-height areas, and its 9.09% margins became 9%).
     */
    public function test_template_sizes_survive_restore(): void {
        global $DB;

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $now = time();
        $DB->insert_record('confcheckin_template', (object) [
            'confcheckin'   => $confcheckin->id,
            'templatetype'  => 'badge',
            'content'       => '<table cellpadding="0" cellspacing="0" width="100%"><tr><td height="80.7mm" width="81.82%">'
                . '<table width="50mm"><tr><td height="22mm" onclick="alert(1)">[[lastname]]</td></tr></table></td>'
                . '<td width="9.09%"></td></tr></table>',
            'contentformat' => FORMAT_HTML,
            'timecreated'   => $now,
            'timemodified'  => $now,
        ]);

        $newcourseid = $this->backup_and_restore($course);

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $content = $DB->get_field('confcheckin_template', 'content', ['confcheckin' => $newconfcheckin->id], MUST_EXIST);
        foreach (['height="80.7mm"', 'width="81.82%"', 'width="50mm"', 'height="22mm"', 'width="9.09%"'] as $size) {
            $this->assertStringContainsString($size, $content);
        }
        $this->assertStringNotContainsString('onclick', $content);
    }

    /**
     * Backups of this version and of versions before 0.4.0.
     *
     * @return array[]
     */
    public static function activity_backup_provider(): array {
        return [
            'this version' => [false, ['MAJ members', 'Moot hosts']],
            'before 0.4.0' => [true, ['MAJ members']],
        ];
    }

    /**
     * An activity-level backup (not the whole course) carries the groups its ticket types
     * name, so the group auto-grant still works after restoring only the activity into
     * another course (bug, 2026-12-14: the MoodleMoot Japan 2027 registration activity,
     * backed up alone, restored with every groupid cleared). A backup made before 0.4.0 has one
     * group in the ticket type itself.
     *
     * @param bool $old Whether to restore such an older backup
     * @param string[] $expected The groups the Member type is then granted from
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('activity_backup_provider')]
    public function test_activity_backup_keeps_ticket_type_groups(bool $old, array $expected): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $members = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'MAJ members']);
        $hosts = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Moot hosts']);
        $now = time();
        $conferenceid = \mod_confcheckin\local\ticket_category::conference_id((int) $confcheckin->id);
        \mod_confcheckin\local\ticket_category::save((int) $confcheckin->id, $conferenceid, 'Conference', 2);
        $banquetid = \mod_confcheckin\local\ticket_category::save((int) $confcheckin->id, 0, 'Banquet', null);
        foreach (
            ['Member' => ['categoryid' => $conferenceid], 'Host' => ['categoryid' => $banquetid, 'eligibilitygroupid' => $hosts->id,
                'addtogroupid' => $members->id]] as $name => $fields
        ) {
            $typeid = $DB->insert_record('confcheckin_tickettype', (object) ([
                'confcheckin'  => $confcheckin->id,
                'name'         => $name,
                'price'        => '0.00',
                'currency'     => 'JPY',
                'sortorder'    => 0,
                'visible'      => 1,
                'issuable'     => 0,
                'soldcount'    => 0,
                'timecreated'  => $now,
                'timemodified' => $now,
            ] + $fields));
            if ($name === 'Member') {
                \mod_confcheckin\local\autogrant::save((int) $typeid, [(int) $members->id, (int) $hosts->id], []);
            }
        }

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $confcheckin->cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'confcheckin_activity_groups';
        $dir = make_backup_temp_directory($backupid);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $dir);
        if ($old) {
            $xmlfile = $dir . '/activities/confcheckin_' . $confcheckin->cmid . '/confcheckin.xml';
            $xml = preg_replace(
                '~<autogrants>\s*<autogrant .*?</autogrants>~s',
                '<groupid>' . $members->id . '</groupid><enrolid>$@NULL@$</enrolid>',
                file_get_contents($xmlfile),
                1,
                $count
            );
            $this->assertSame(1, $count);
            $xml = preg_replace('~<categories>.*?</categories>~s', '', $xml, 1, $count);
            $this->assertSame(1, $count);
            foreach ([$conferenceid => 1, $banquetid => 0] as $categoryid => $isconference) {
                $new = "<isconference>$isconference</isconference>";
                $xml = str_replace("<categoryid>$categoryid</categoryid>", $new, $xml, $count);
                $this->assertSame(1, $count);
            }
            file_put_contents($xmlfile, $xml);
        }

        $target = $this->getDataGenerator()->create_course();
        $rc = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newconfcheckin = $DB->get_record('confcheckin', ['course' => $target->id], '*', MUST_EXIST);
        // The categories come along; an older backup says only which types are conference tickets.
        $names = $DB->get_records_sql_menu(
            'SELECT tt.name, c.name AS category
               FROM {confcheckin_tickettype} tt
               JOIN {confcheckin_category} c ON c.id = tt.categoryid AND c.confcheckin = tt.confcheckin
              WHERE tt.confcheckin = ?',
            [$newconfcheckin->id]
        );
        ksort($names);
        $this->assertSame($old ? ['Member' => ''] : ['Host' => 'Banquet', 'Member' => ''], $names);
        $limits = $DB->get_records_menu(
            'confcheckin_category',
            ['confcheckin' => $newconfcheckin->id],
            'id',
            'isconference, maxperuser'
        );
        $this->assertEquals($old ? [1 => 1] : [1 => 2, 0 => null], $limits);
        $types = $DB->get_records(
            'confcheckin_tickettype',
            ['confcheckin' => $newconfcheckin->id],
            '',
            'name, id, issuable, eligibilitygroupid, addtogroupid'
        );
        $groupnames = $DB->get_records_menu('groups', ['courseid' => $target->id], '', 'id, name');
        $sources = \mod_confcheckin\local\autogrant::sources((int) $types['Member']->id);
        $this->assertSame(
            $expected,
            array_map(fn(int $groupid): string => $groupnames[$groupid], $sources['groupid'])
        );
        $this->assertEquals(0, $types['Member']->issuable);
        $this->assertSame('Moot hosts', $groupnames[$types['Host']->eligibilitygroupid] ?? null);
        $this->assertSame('MAJ members', $groupnames[$types['Host']->addtogroupid] ?? null);
    }

    /**
     * The activity's switches are restored, and are open from a backup made before they existed.
     */
    public function test_open_switches_are_restored(): void {
        global $CFG, $DB, $USER;

        $fields = ['salesopen', 'badgeopen', 'ticketopen', 'receiptopen', 'certificateopen'];
        [$course] = $this->create_course_and_module('confcheckin', array_fill_keys($fields, 0));
        $new = $DB->get_record('confcheckin', ['course' => $this->backup_and_restore($course)], '*', MUST_EXIST);
        foreach ($fields as $field) {
            $this->assertEquals(0, $new->$field, $field);
        }

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $files = glob($CFG->tempdir . '/backup/' . $backupid . '/activities/confcheckin_*/confcheckin.xml');
        $this->assertCount(1, $files);
        $xml = preg_replace('~<(salesopen|[a-z]+open)>0</\\1>~', '', file_get_contents($files[0]), -1, $removed);
        $this->assertSame(5, $removed);
        file_put_contents($files[0], $xml);

        $newcourse = $this->getDataGenerator()->create_course(['summary' => '']);
        $rc = new \restore_controller(
            $backupid,
            $newcourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        $old = $DB->get_record('confcheckin', ['course' => $newcourse->id], '*', MUST_EXIST);
        foreach ($fields as $field) {
            $this->assertEquals(1, $old->$field, $field);
        }
    }

    /**
     * "Walk-ins earn the certificate" and a door ticket's note survive backup and restore.
     */
    public function test_walkincertificate_and_door_note_are_restored(): void {
        global $DB;

        // Off, because the column's default is on.
        [$course, $confcheckin] = $this->create_course_and_module('confcheckin', ['walkincertificate' => 0]);
        $type = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => 'Day ticket']);
        $guest = $this->getDataGenerator()->create_and_enrol($course, 'student');
        \mod_confcheckin\local\ticket_service::issue_special_ticket(
            (int) $confcheckin->id,
            (int) $type->id,
            (int) $guest->id,
            'door',
            ['note' => 'Paid cash']
        );

        $newcourseid = $this->backup_and_restore($course);
        $new = $DB->get_record('confcheckin', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame(0, (int) $new->walkincertificate);
        $ticket = $DB->get_record('confcheckin_ticket', ['confcheckin' => $new->id], '*', MUST_EXIST);
        $this->assertSame(['door', 'Paid cash'], [$ticket->origin, $ticket->note]);
    }

    /**
     * A backup made before checkpoints has per-ticket check-ins and no checkpoints: restoring it
     * gives the activity its default checkpoint, with each check-in an admission there at its
     * original time, so an earned certificate stays earned.
     */
    public function test_check_ins_of_a_backup_from_before_checkpoints_are_restored(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        [$course, $confcheckin] = $this->create_course_and_module('confcheckin');
        $type = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin')
            ->create_tickettype(['confcheckin' => $confcheckin->id, 'name' => 'Standard']);
        $attendee = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $staff = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        \mod_confcheckin\local\ticket_service::issue_free_ticket((int) $confcheckin->id, (int) $type->id, (int) $attendee->id);

        set_config('backup_general_users', 1, 'backup');
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'confcheckin_before_checkpoints';
        $path = make_backup_temp_directory($backupid);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $path);

        // Make the activity's file what 0.1.x wrote: a check-in inside the ticket, no checkpoints.
        $xmlpath = $path . '/activities/confcheckin_' . $confcheckin->cmid . '/confcheckin.xml';
        $xml = new \DOMDocument();
        $this->assertTrue($xml->load($xmlpath));
        $checkpoints = $xml->getElementsByTagName('checkpoints')->item(0);
        $checkpoints->parentNode->removeChild($checkpoints);
        $time = 1767225600;
        $checkins = $xml->createElement('checkins');
        $checkin = $xml->createElement('checkin');
        $checkin->setAttribute('id', '1');
        $checkin->appendChild($xml->createElement('scannedby', (string) $staff->id));
        $checkin->appendChild($xml->createElement('timecreated', (string) $time));
        $checkins->appendChild($checkin);
        $xml->getElementsByTagName('ticket')->item(0)->appendChild($checkins);
        $this->assertNotFalse($xml->save($xmlpath));

        $newcourseid = \restore_dbops::create_new_course('Restored', 'RESTORED', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newid = (int) $DB->get_field('confcheckin', 'id', ['course' => $newcourseid], MUST_EXIST);
        $newcheckpoints = \mod_confcheckin\local\checkpoint_service::get_checkpoints($newid);
        $this->assertSame(['Check-in'], array_values(array_column($newcheckpoints, 'name')));
        $scan = $DB->get_record('confcheckin_scan', ['confcheckin' => $newid], '*', MUST_EXIST);
        $this->assertSame(
            [(int) $attendee->id, (int) $staff->id, 'admitted', $time, (int) array_key_first($newcheckpoints)],
            [(int) $scan->userid, (int) $scan->scannedby, $scan->outcome, (int) $scan->timecreated, (int) $scan->checkpointid]
        );
        $this->assertTrue($DB->record_exists('confcheckin_ticket', ['id' => $scan->ticketid, 'confcheckin' => $newid]));
        $this->assertTrue(\mod_confcheckin\local\scan_service::has_attended($newid, (int) $attendee->id));
    }
}
