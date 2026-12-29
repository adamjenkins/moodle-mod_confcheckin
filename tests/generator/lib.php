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
 * Test data generator for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Test data generator for mod_confcheckin.
 *
 * create_module('confcheckin', ...) delegates to confcheckin_add_instance() via the
 * parent class; create_separate_groups_fixture() builds the group-mode fixture the
 * check-in, report and badge download tests share.
 */
class mod_confcheckin_generator extends testing_module_generator {
    /**
     * Builds an activity in separate groups with groups A and B, a holder in each with a
     * ticket, and a non-editing teacher in group A only, granted $capability. The teacher
     * role lacks moodle/site:accessallgroups by default, so the group mode applies.
     *
     * @param string $capability The capability the teacher is given in the activity
     * @param bool $forced Whether the course forces separate groups on its activities, instead of
     *     the activity choosing them itself
     * @return array{0: \cm_info, 1: \context_module, 2: \stdClass, 3: \stdClass, 4: \stdClass}
     *     [$cm, $context, $teacher, $ticketa, $ticketb]
     */
    public function create_separate_groups_fixture(string $capability, bool $forced = false): array {
        global $DB;

        $generator = $this->datagenerator;
        $course = $generator->create_course(
            ['summary' => ''] + ($forced ? ['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1] : [])
        );
        $confcheckin = $generator->create_module('confcheckin', [
            'course'    => $course->id,
            'groupmode' => $forced ? NOGROUPS : SEPARATEGROUPS,
        ]);
        $cm = get_fast_modinfo($course)->get_cm($confcheckin->cmid);
        $context = \context_module::instance($cm->id);

        $groupa = $generator->create_group(['courseid' => $course->id]);
        $groupb = $generator->create_group(['courseid' => $course->id]);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $holdera = $generator->create_and_enrol($course, 'student');
        $holderb = $generator->create_and_enrol($course, 'student');
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $holdera->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $holderb->id]);

        $teacherrole = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability($capability, CAP_ALLOW, $teacherrole, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $tickettypeid = $DB->insert_record('confcheckin_tickettype', (object) [
            'confcheckin'  => $confcheckin->id,
            'name'         => 'Conference',
            'price'        => '0.00',
            'currency'     => 'JPY',
            'sortorder'    => 0,
            'visible'      => 1,
            'soldcount'    => 2,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        $tickets = [];
        foreach ([$holdera, $holderb] as $holder) {
            $ticket = (object) [
                'confcheckin'  => $confcheckin->id,
                'tickettypeid' => $tickettypeid,
                'userid'       => $holder->id,
                'origin'       => 'free',
                'promocodeid'  => null,
                'qrtoken'      => \mod_confcheckin\local\ticket_service::generate_qrtoken(),
                'timecreated'  => time(),
                'timemodified' => time(),
            ];
            $ticket->id = (int) $DB->insert_record('confcheckin_ticket', $ticket);
            $tickets[] = $ticket;
        }

        return [$cm, $context, $teacher, $tickets[0], $tickets[1]];
    }

    /**
     * Creates a ticket type (Behat: "the following "mod_confcheckin > ticket types" exist").
     *
     * @param array|\stdClass $record At least confcheckin (instance id) and name
     * @return \stdClass The ticket type record
     */
    public function create_tickettype($record): \stdClass {
        global $DB;

        $record = (object) array_merge([
            'price'         => '0.00',
            'currency'      => 'JPY',
            'capacity'      => null,
            'maxperuser'    => null,
            'presenteronly' => 0,
            'sortorder'     => 0,
            'visible'       => 1,
            'soldcount'     => 0,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ], (array) $record);
        // For tests: isconference puts it in the built-in category, category names another, made if new.
        if (!empty($record->isconference)) {
            $record->categoryid = \mod_confcheckin\local\ticket_category::conference_id((int) $record->confcheckin);
        } else if (!empty($record->category)) {
            $params = ['confcheckin' => $record->confcheckin, 'name' => $record->category];
            $record->categoryid = $DB->get_field('confcheckin_category', 'id', $params)
                ?: \mod_confcheckin\local\ticket_category::save((int) $record->confcheckin, 0, $record->category, 1);
        }
        unset($record->isconference, $record->category);
        $record->id = (int) $DB->insert_record('confcheckin_tickettype', $record);
        return $record;
    }

    /**
     * Creates a ticket of a type for a user, free unless origin says otherwise, checked in when checkedin is set
     * (Behat: "the following "mod_confcheckin > tickets" exist").
     *
     * @param array|\stdClass $record tickettypeid, userid and optionally origin and checkedin (0/1)
     * @return \stdClass The ticket record
     */
    public function create_ticket($record): \stdClass {
        global $DB;

        $record = (array) $record;
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $record['tickettypeid']], '*', MUST_EXIST);
        $ticket = (object) [
            'confcheckin'  => $tickettype->confcheckin,
            'tickettypeid' => $tickettype->id,
            'userid'       => (int) $record['userid'],
            'origin'       => $record['origin'] ?? 'free',
            'promocodeid'  => null,
            'qrtoken'      => \mod_confcheckin\local\ticket_service::generate_qrtoken(),
            'timecreated'  => time(),
            'timemodified' => time(),
        ];
        $ticket->id = (int) $DB->insert_record('confcheckin_ticket', $ticket);
        if (!empty($record['checkedin'])) {
            \mod_confcheckin\local\checkin_service::set_checkin((int) $ticket->id, true, (int) $ticket->userid);
        }
        return $ticket;
    }

    /**
     * Creates a checkpoint (Behat: "the following "mod_confcheckin > checkpoints" exist"). With a
     * ticket type, only that type admits there; without one, any ticket does.
     *
     * @param array|\stdClass $record confcheckin (instance id), name and optionally mode,
     *     countsforattendance and tickettypeid
     * @return \stdClass The checkpoint record
     */
    public function create_checkpoint($record): \stdClass {
        $record = (array) $record;
        $tickettypeids = empty($record['tickettypeid']) ? [] : [(int) $record['tickettypeid']];
        return \mod_confcheckin\local\checkpoint_service::save((int) $record['confcheckin'], (object) [
            'name'                => $record['name'],
            'mode'                => $record['mode'] ?? 'once',
            'alltypes'            => $tickettypeids ? 0 : 1,
            'countsforattendance' => $record['countsforattendance'] ?? 0,
        ], $tickettypeids);
    }

    /**
     * Creates a sponsor (Behat: "the following "mod_confcheckin > sponsors" exist").
     *
     * @param array|\stdClass $record confcheckin (instance id), name, tickettypeid and optionally
     *     allowance and staffid (one user on its staff)
     * @return \stdClass The sponsor record
     */
    public function create_sponsor($record): \stdClass {
        global $DB;

        $record = (array) $record;
        $sponsor = (object) [
            'confcheckin'  => (int) $record['confcheckin'],
            'name'         => $record['name'],
            'tickettypeid' => (int) $record['tickettypeid'],
            'allowance'    => ($record['allowance'] ?? '') === '' ? null : (int) $record['allowance'],
            'timecreated'  => time(),
            'timemodified' => time(),
        ];
        $sponsor->id = (int) $DB->insert_record('confcheckin_sponsor', $sponsor);
        if (!empty($record['staffid'])) {
            $DB->insert_record('confcheckin_sponsor_staff', (object) [
                'sponsorid' => $sponsor->id,
                'userid'    => (int) $record['staffid'],
            ]);
        }
        return $sponsor;
    }

    /**
     * Gives a sponsor's guest ticket (Behat: "the following "mod_confcheckin > guest tickets" exist").
     *
     * @param array|\stdClass $record sponsorid and userid
     * @return \stdClass The ticket record
     */
    public function create_guest_ticket($record): \stdClass {
        global $DB;

        $record = (array) $record;
        $sponsor = $DB->get_record('confcheckin_sponsor', ['id' => $record['sponsorid']], '*', MUST_EXIST);
        return \mod_confcheckin\local\ticket_service::issue_special_ticket(
            (int) $sponsor->confcheckin,
            (int) $sponsor->tickettypeid,
            (int) $record['userid'],
            'sponsor',
            ['sponsorid' => (int) $sponsor->id, 'grantedby' => (int) get_admin()->id]
        );
    }

    /**
     * Scans a person's pass at a checkpoint as the site administrator, with whatever outcome that
     * has (Behat: "the following "mod_confcheckin > scans" exist").
     *
     * @param array|\stdClass $record checkpointid and userid
     * @return \stdClass The scan record
     */
    public function create_scan($record): \stdClass {
        global $DB;

        $record = (array) $record;
        $confcheckinid = (int) $DB->get_field(
            'confcheckin_checkpoint',
            'confcheckin',
            ['id' => $record['checkpointid']],
            MUST_EXIST
        );
        $result = \mod_confcheckin\local\scan_service::scan(
            get_coursemodule_from_instance('confcheckin', $confcheckinid, 0, false, MUST_EXIST),
            $DB->get_record('confcheckin', ['id' => $confcheckinid], '*', MUST_EXIST),
            (int) $record['checkpointid'],
            \mod_confcheckin\local\pass_service::get_token($confcheckinid, (int) $record['userid']),
            (int) get_admin()->id
        );
        return $DB->get_record('confcheckin_scan', ['id' => $result['scanid']], '*', MUST_EXIST);
    }

    /**
     * Saves a template with a picture inside it
     * (Behat: "the following "mod_confcheckin > picture templates" exist").
     *
     * @param array|\stdClass $record confcheckin (instance id) and templatetype; optional content (HTML) in
     *     place of the picture
     * @return \stdClass The template record
     */
    public function create_picture_template($record): \stdClass {
        global $DB;

        $record = (array) $record;
        $template = (object) [
            'confcheckin'   => (int) $record['confcheckin'],
            'templatetype'  => $record['templatetype'],
            'content'       => $record['content'] ?? '<div><img src="data:image/png;base64,'
                . 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQV'
                . 'R42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==" width="20mm" height="10mm" alt=""></div><p>[[fullname]]</p>',
            'contentformat' => FORMAT_HTML,
            'pagesize'      => 'hagaki',
            'pagemargin'    => 0,
            'bleed'         => 0,
            'timecreated'   => time(),
            'timemodified'  => time(),
        ];
        $template->id = (int) $DB->insert_record('confcheckin_template', $template);
        return $template;
    }
}
