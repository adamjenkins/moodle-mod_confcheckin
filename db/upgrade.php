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

/**
 * Upgrade steps for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs upgrade steps between versions.
 *
 * @param int $oldversion Plugin version being upgraded from
 * @return bool
 */
function xmldb_confcheckin_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026070401) {
        // Phase 4.3: link to a mod_confprogram instance for presenter-ticket eligibility
        // (nullable soft-link, same pattern as mod_confscheduler's confprogramcmid), and
        // a nullable core_payment account id for paid ticket types.
        $table = new xmldb_table('confcheckin');

        $field = new xmldb_field('confprogramcmid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'introformat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('paymentaccountid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'confprogramcmid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Phase 4.3: atomic capacity-tracking counter for confcheckin_tickettype. See
        // db/install.xml's table comment and classes/local/ticket_service.php for why
        // this is a maintained counter, not a COUNT(*) over confcheckin_ticket.
        $table = new xmldb_table('confcheckin_tickettype');

        $field = new xmldb_field('soldcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'visible');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026070401, 'confcheckin');
    }

    if ($oldversion < 2026070503) {
        // Phase 4.5 follow-up: a ticket type can be linked to a course group or
        // enrolment method so that joining/enrolling automatically grants a free
        // ticket (origin 'grant'), kept in sync by classes/observer.php. Mutually
        // exclusive (enforced in classes/form/tickettype_form.php's validation, not
        // here) -- see db/install.xml's own field comments.
        $table = new xmldb_table('confcheckin_tickettype');

        $field = new xmldb_field('groupid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'soldcount');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('enrolid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'groupid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026070503, 'confcheckin');
    }

    if ($oldversion < 2026070504) {
        // Unified [[presentationinfo]] placeholder (user feedback, 2026-07-05): lists
        // every accepted submission a ticket holder presents, rendered once per
        // submission via a per-template-type "template within a template" format
        // string, instead of the older single-submission {{submissiontitle}}/{{track}}
        // pair (both kept for backwards compatibility -- see README.md).
        $table = new xmldb_table('confcheckin_template');

        $field = new xmldb_field('presentationinfoformat', XMLDB_TYPE_TEXT, null, null, null, null, null, 'contentformat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026070504, 'confcheckin');
    }

    if ($oldversion < 2026070601) {
        // Group/enrolment-method eligibility requirement (user request, 2026-07-06):
        // distinct from groupid/enrolid above (which auto-grant a ticket), these gate
        // whether a user may purchase/claim this ticket type at all via the
        // self-service purchase.php flow -- see classes/local/eligibility.php.
        $table = new xmldb_table('confcheckin_tickettype');

        $field = new xmldb_field('eligibilitygroupid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'enrolid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('eligibilityenrolid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'eligibilitygroupid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026070601, 'confcheckin');
    }

    if ($oldversion < 2026070701) {
        // The "Add to group" feature (user request, 2026-07-07): the OPPOSITE direction from
        // groupid above -- a user issued a ticket of this type is automatically added
        // to this group, instead of group membership auto-granting a ticket. See
        // db/install.xml's field comment.
        $table = new xmldb_table('confcheckin_tickettype');

        $field = new xmldb_field('addtogroupid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'eligibilityenrolid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026070701, 'confcheckin');
    }

    if ($oldversion < 2026070801) {
        // User request (2026-07-08): default currency changed from USD to JPY for
        // NEW ticket types -- existing rows keep whatever currency they already
        // have, since every row was written with an explicit currency value (the
        // column default only ever applied to a direct insert that omitted it).
        $table = new xmldb_table('confcheckin_tickettype');

        $field = new xmldb_field('currency', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, 'JPY', 'price');
        if ($dbman->field_exists($table, $field)) {
            $dbman->change_field_default($table, $field);
        }

        // The "Max tickets per user" feature (user request, 2026-07-08): a per-ticket-type cap
        // on how many a single user may hold, default 1, null means unlimited --
        // see db/install.xml's field comment and
        // classes/local/ticket_service.php's require_within_maxperuser().
        $field = new xmldb_field('maxperuser', XMLDB_TYPE_INTEGER, '10', null, null, null, '1', 'capacity');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            // Existing rows keep their pre-feature behaviour (no cap): add_field()
            // backfills the column default ('1') into every existing row, which
            // would silently change mid-sale policy -- the OPPOSITE choice from
            // the currency default just above (FABLE.md review, 2026-07-09). The
            // '1' default is for genuinely NEW ticket types only.
            $DB->set_field_select('confcheckin_tickettype', 'maxperuser', null, '1 = 1');
        }

        upgrade_mod_savepoint(true, 2026070801, 'confcheckin');
    }

    if ($oldversion < 2026070901) {
        // Repair for sites that ran the ORIGINAL 2026070801 step before the fix
        // above existed (FABLE.md review, 2026-07-09): add_field() had backfilled
        // maxperuser = 1 into every pre-existing ticket type, retroactively
        // capping previously-unlimited types at 1 per user. A backfilled row is
        // indistinguishable from an organiser genuinely choosing 1 in the single
        // day the feature has existed, so this uses timecreated as the heuristic:
        // only types CREATED BEFORE the feature landed (2026-07-08) are reset to
        // unlimited -- a type created after it carries whatever the organiser
        // actually saved. Runs only when upgrading THROUGH the broken step
        // (fresh installs and post-fix upgraders have nothing backfilled).
        $featurelanded = make_timestamp(2026, 7, 8, 0, 0, 0);
        $DB->set_field_select(
            'confcheckin_tickettype',
            'maxperuser',
            null,
            'maxperuser = 1 AND timecreated < :featurelanded',
            ['featurelanded' => $featurelanded]
        );

        upgrade_mod_savepoint(true, 2026070901, 'confcheckin');
    }

    if ($oldversion < 2026071001) {
        // Validfrom/validto are repurposed from (never-enforced) ticket admission
        // validity to an acquisition/availability window (user request, 2026-07-10,
        // e.g. early-bird campaigns) -- see those fields' own install.xml comments.
        // showavailability controls whether the window is shown to users; existing
        // ticket types default to shown (1), matching validfrom/validto's previous
        // always-shown-when-set display behaviour on purchase.php.
        $table = new xmldb_table('confcheckin_tickettype');
        $field = new xmldb_field('showavailability', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'validto');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026071001, 'confcheckin');
    }

    if ($oldversion < 2026120500) {
        // Ticket type markers (MoodleMoot 2027 spec item 4): a short text code a
        // badge prints through the type's own ticket_symbol_<id> placeholder. The
        // marker image needs no column (it is a file in the 'marker' area).
        $table = new xmldb_table('confcheckin_tickettype');
        $field = new xmldb_field('markertext', XMLDB_TYPE_CHAR, '32', null, null, null, null, 'addtogroupid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026120500, 'confcheckin');
    }

    if ($oldversion < 2026121400) {
        // Page size and margin per template (MoodleMoot 2027 badges, 2026-12-14). A new
        // template defaults to its type's page size (a badge: a 100 x 150 mm postcard),
        // but every template an organiser already saved keeps the A4 page and 15 mm
        // margin it has always printed on, so no existing PDF changes unexpectedly.
        $table = new xmldb_table('confcheckin_template');
        $field = new xmldb_field('pagesize', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'presentationinfoformat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('pagemargin', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'pagesize');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Re-runnable: only rows not yet given a page size.
        $DB->set_field_select('confcheckin_template', 'pagesize', 'a4', 'pagesize IS NULL');
        $DB->set_field_select('confcheckin_template', 'pagemargin', 15, 'pagemargin IS NULL');

        upgrade_mod_savepoint(true, 2026121400, 'confcheckin');
    }

    if ($oldversion < 2026121500) {
        // A bleed per template, for print shops (owner, 2026-12-15). 0, no bleed, keeps every
        // template's PDFs as they were.
        $table = new xmldb_table('confcheckin_template');
        $field = new xmldb_field('bleed', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'pagemargin');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121500, 'confcheckin');
    }

    if ($oldversion < 2026121501) {
        // One pass per person per activity (owner, 2026-12-15): the QR code on the badge.
        $table = new xmldb_table('confcheckin_pass');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('confcheckin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('token', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('confcheckin', XMLDB_KEY_FOREIGN, ['confcheckin'], 'confcheckin', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('token', XMLDB_INDEX_UNIQUE, ['token']);
        $table->add_index('confcheckinuser', XMLDB_INDEX_UNIQUE, ['confcheckin', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // A pass for everyone who already holds a ticket; re-runnable (an existing pass is kept).
        // Written out here, not through pass_service, so later changes to that class cannot change this step.
        $now = time();
        $holders = $DB->get_recordset_sql('SELECT DISTINCT confcheckin, userid FROM {confcheckin_ticket}');
        foreach ($holders as $holder) {
            if (!$DB->record_exists('confcheckin_pass', ['confcheckin' => $holder->confcheckin, 'userid' => $holder->userid])) {
                $DB->insert_record('confcheckin_pass', (object) [
                    'confcheckin'  => $holder->confcheckin,
                    'userid'       => $holder->userid,
                    'token'        => bin2hex(random_bytes(32)),
                    'timecreated'  => $now,
                    'timemodified' => $now,
                ]);
            }
        }
        $holders->close();

        upgrade_mod_savepoint(true, 2026121501, 'confcheckin');
    }

    if ($oldversion < 2026121502) {
        // Checkpoints and the scan log (owner, 2026-12-15).
        $table = new xmldb_table('confcheckin_checkpoint');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('confcheckin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('mode', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'once');
        $table->add_field('alltypes', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('countsforattendance', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('confcheckin', XMLDB_KEY_FOREIGN, ['confcheckin'], 'confcheckin', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('confcheckin_checkpoint_type');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('checkpointid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tickettypeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('checkpointid', XMLDB_KEY_FOREIGN, ['checkpointid'], 'confcheckin_checkpoint', ['id']);
        $table->add_key('tickettypeid', XMLDB_KEY_FOREIGN, ['tickettypeid'], 'confcheckin_tickettype', ['id']);
        $table->add_index('checkpointtype', XMLDB_INDEX_UNIQUE, ['checkpointid', 'tickettypeid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('confcheckin_scan');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('confcheckin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('checkpointid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ticketid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('scannedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('outcome', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'admitted');
        $table->add_field('day', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('confcheckin', XMLDB_KEY_FOREIGN, ['confcheckin'], 'confcheckin', ['id']);
        $table->add_key('checkpointid', XMLDB_KEY_FOREIGN, ['checkpointid'], 'confcheckin_checkpoint', ['id']);
        $table->add_key('scannedby', XMLDB_KEY_FOREIGN, ['scannedby'], 'user', ['id']);
        $table->add_index('checkpointuserday', XMLDB_INDEX_NOTUNIQUE, ['checkpointid', 'userid', 'day']);
        $table->add_index('confcheckinuser', XMLDB_INDEX_NOTUNIQUE, ['confcheckin', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Every activity gets the check-in point it had: any ticket admits, once, and it proves
        // attendance. Its check-ins become admitted scans there. Re-runnable: an activity that
        // has a checkpoint already is left alone. Written out here, not through the services.
        $now = time();
        $timezone = \core_date::get_server_timezone();
        $instances = $DB->get_recordset('confcheckin', null, 'id', 'id');
        foreach ($instances as $instance) {
            if ($DB->record_exists('confcheckin_checkpoint', ['confcheckin' => $instance->id])) {
                continue;
            }
            $checkpointid = $DB->insert_record('confcheckin_checkpoint', (object) [
                'confcheckin'         => $instance->id,
                'name'                => get_string('defaultcheckpoint', 'confcheckin'),
                'sortorder'           => 0,
                'mode'                => 'once',
                'alltypes'            => 1,
                'countsforattendance' => 1,
                'timecreated'         => $now,
                'timemodified'        => $now,
            ]);
            $checkins = $DB->get_recordset_sql(
                'SELECT c.id, c.ticketid, c.scannedby, c.timecreated, t.userid
                   FROM {confcheckin_checkin} c
                   JOIN {confcheckin_ticket} t ON t.id = c.ticketid
                  WHERE t.confcheckin = ?
               ORDER BY c.id',
                [$instance->id]
            );
            foreach ($checkins as $checkin) {
                $DB->insert_record('confcheckin_scan', (object) [
                    'confcheckin'  => $instance->id,
                    'checkpointid' => $checkpointid,
                    'userid'       => $checkin->userid,
                    'ticketid'     => $checkin->ticketid,
                    'scannedby'    => $checkin->scannedby,
                    'outcome'      => 'admitted',
                    'day'          => (int) userdate((int) $checkin->timecreated, '%Y%m%d', $timezone, false),
                    'timecreated'  => $checkin->timecreated,
                ]);
            }
            $checkins->close();
        }
        $instances->close();

        upgrade_mod_savepoint(true, 2026121502, 'confcheckin');
    }

    if ($oldversion < 2026121503) {
        // Walk-ins and door tickets (owner, 2026-12-15): whether a walk-in earns the certificate,
        // default yes, and the door staff's note on a door ticket.
        $table = new xmldb_table('confcheckin');
        $field = new xmldb_field('walkincertificate', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'paymentaccountid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('confcheckin_ticket');
        $field = new xmldb_field('note', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'qrtoken');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121503, 'confcheckin');
    }

    if ($oldversion < 2026121504) {
        // Sponsors and their guest tickets (owner, 2026-12-15).
        $table = new xmldb_table('confcheckin_sponsor');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('confcheckin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('tickettypeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('allowance', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('confcheckin', XMLDB_KEY_FOREIGN, ['confcheckin'], 'confcheckin', ['id']);
        $table->add_key('tickettypeid', XMLDB_KEY_FOREIGN, ['tickettypeid'], 'confcheckin_tickettype', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('confcheckin_sponsor_staff');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sponsorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sponsorid', XMLDB_KEY_FOREIGN, ['sponsorid'], 'confcheckin_sponsor', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('sponsoruser', XMLDB_INDEX_UNIQUE, ['sponsorid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('confcheckin_ticket');
        foreach (['sponsorid' => 'note', 'grantedby' => 'sponsorid'] as $name => $previous) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '10', null, null, null, null, $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_mod_savepoint(true, 2026121504, 'confcheckin');
    }

    if ($oldversion < 2026122601) {
        // What was paid for a bought ticket, so that a price change does not change old receipts.
        $table = new xmldb_table('confcheckin_ticket');
        $fields = [
            new xmldb_field('paidamount', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'grantedby'),
            new xmldb_field('paidcurrency', XMLDB_TYPE_CHAR, '3', null, null, null, null, 'paidamount'),
            new xmldb_field('paymentid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'paidcurrency'),
            new xmldb_field('paidmanual', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'paymentid'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        require_once(__DIR__ . '/upgradelib.php');
        mod_confcheckin_upgrade_store_paid_amounts();
        upgrade_mod_savepoint(true, 2026122601, 'confcheckin');
    }

    if ($oldversion < 2026122602) {
        // Which documents a ticket type gives. All on, so existing activities work as before.
        $table = new xmldb_table('confcheckin_tickettype');
        $previous = 'markertext';
        foreach (['givesbadge', 'givesticket', 'givesreceipt', 'givescertificate'] as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
            $previous = $name;
        }
        upgrade_mod_savepoint(true, 2026122602, 'confcheckin');
    }

    if ($oldversion < 2026122603) {
        // Which ticket types are for attending the conference: none until the organiser says so,
        // because marking a banquet type by guess would stop conference ticket holders buying it.
        $table = new xmldb_table('confcheckin_tickettype');
        $field = new xmldb_field('isconference', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'markertext');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Who a promo code was given to, for the promo code report.
        $table = new xmldb_table('confcheckin_promocode');
        $field = new xmldb_field('sponsor', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'tickettypeid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026122603, 'confcheckin');
    }

    if ($oldversion < 2026122604) {
        // The organiser's switch to stop issuing a type. On, so existing activities work as before.
        $types = new xmldb_table('confcheckin_tickettype');
        $field = new xmldb_field('issuable', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'isconference');
        if (!$dbman->field_exists($types, $field)) {
            $dbman->add_field($types, $field);
        }

        // Auto-grant from several groups or enrolment methods: the two columns become a table.
        $table = new xmldb_table('confcheckin_autogrant');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('tickettypeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('enrolid', XMLDB_TYPE_INTEGER, '10');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('tickettypeid', XMLDB_KEY_FOREIGN, ['tickettypeid'], 'confcheckin_tickettype', ['id']);
        $table->add_index('groupid', XMLDB_INDEX_NOTUNIQUE, ['groupid']);
        $table->add_index('enrolid', XMLDB_INDEX_NOTUNIQUE, ['enrolid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        foreach (['groupid', 'enrolid'] as $name) {
            $field = new xmldb_field($name);
            if (!$dbman->field_exists($types, $field)) {
                continue;
            }
            // Cleared first: an upgrade that stopped half way may have copied some already.
            $DB->delete_records_select('confcheckin_autogrant', "$name IS NOT NULL");
            $DB->execute(
                "INSERT INTO {confcheckin_autogrant} (tickettypeid, $name)
                      SELECT id, $name FROM {confcheckin_tickettype} WHERE $name > 0"
            );
            $dbman->drop_field($types, $field);
        }
        upgrade_mod_savepoint(true, 2026122604, 'confcheckin');
    }

    if ($oldversion < 2026122606) {
        // The activity's own switches: ticket sales, and each document for its holders. All open, so
        // existing activities work as before.
        $table = new xmldb_table('confcheckin');
        $previous = 'walkincertificate';
        foreach (['salesopen', 'badgeopen', 'ticketopen', 'receiptopen', 'certificateopen'] as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
            $previous = $name;
        }
        upgrade_mod_savepoint(true, 2026122606, 'confcheckin');
    }

    if ($oldversion < 2026122900) {
        // Ticket categories: "Conference ticket" was a yes or no, and becomes the built-in category.
        $table = new xmldb_table('confcheckin_category');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('confcheckin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('maxperuser', XMLDB_TYPE_INTEGER, '10', null, null, null, '1');
        $table->add_field('isconference', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('confcheckin', XMLDB_KEY_FOREIGN, ['confcheckin'], 'confcheckin', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $types = new xmldb_table('confcheckin_tickettype');
        $field = new xmldb_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'markertext');
        if (!$dbman->field_exists($types, $field)) {
            $dbman->add_field($types, $field);
        }
        // Checked apart from the column, for an upgrade that was stopped between the two.
        if (!$dbman->index_exists($types, new xmldb_index('categoryid', XMLDB_INDEX_NOTUNIQUE, ['categoryid']))) {
            $dbman->add_key($types, new xmldb_key('categoryid', XMLDB_KEY_FOREIGN, ['categoryid'], 'confcheckin_category', ['id']));
        }

        $old = new xmldb_field('isconference');
        $hasold = $dbman->field_exists($types, $old);
        foreach ($DB->get_fieldset_select('confcheckin', 'id', '') as $confcheckinid) {
            $params = ['confcheckin' => $confcheckinid, 'isconference' => 1];
            $categoryid = $DB->get_field('confcheckin_category', 'id', $params)
                ?: $DB->insert_record('confcheckin_category', (object) ($params + ['name' => '', 'maxperuser' => 1]));
            if ($hasold) {
                $DB->set_field('confcheckin_tickettype', 'categoryid', $categoryid, $params);
            }
        }
        if ($hasold) {
            $dbman->drop_field($types, $old);
        }
        upgrade_mod_savepoint(true, 2026122900, 'confcheckin');
    }

    if ($oldversion < 2026122901) {
        // What a ticket type's card shows: a description, and switches that keep the cards as they were.
        $types = new xmldb_table('confcheckin_tickettype');
        $fields = [new xmldb_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'categoryid')];
        $previous = 'description';
        foreach (['showprice' => '1', 'showleft' => '0', 'showmaxperuser' => '0'] as $name => $default) {
            $fields[] = new xmldb_field($name, XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, $default, $previous);
            $previous = $name;
        }
        foreach ($fields as $field) {
            if (!$dbman->field_exists($types, $field)) {
                $dbman->add_field($types, $field);
            }
        }
        upgrade_mod_savepoint(true, 2026122901, 'confcheckin');
    }

    if ($oldversion < 2026122902) {
        // Everybody can buy a ticket, organisers included, wherever a role was kept from it (owner, 2026-12-29).
        // Moodle applies changed role defaults to new sites only.
        foreach (['student', 'teacher', 'editingteacher', 'manager'] as $archetype) {
            foreach (get_archetype_roles($archetype) as $role) {
                unassign_capability('mod/confcheckin:purchase', $role->id);
                assign_capability('mod/confcheckin:purchase', CAP_ALLOW, $role->id, context_system::instance()->id, true);
            }
        }
        upgrade_mod_savepoint(true, 2026122902, 'confcheckin');
    }

    if ($oldversion < 2026122903) {
        // Organisers who hold a ticket can download their own certificate, as participants can. A role that
        // has a setting of its own for this keeps it.
        foreach (['teacher', 'editingteacher', 'manager'] as $archetype) {
            foreach (get_archetype_roles($archetype) as $role) {
                assign_capability('mod/confcheckin:viewowncertificate', CAP_ALLOW, $role->id, context_system::instance()->id);
            }
        }
        upgrade_mod_savepoint(true, 2026122903, 'confcheckin');
    }

    return true;
}
