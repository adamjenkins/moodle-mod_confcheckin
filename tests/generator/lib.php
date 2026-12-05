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
     * @return array{0: \cm_info, 1: \context_module, 2: \stdClass, 3: \stdClass, 4: \stdClass}
     *     [$cm, $context, $teacher, $ticketa, $ticketb]
     */
    public function create_separate_groups_fixture(string $capability): array {
        global $DB;

        $generator = $this->datagenerator;
        $course = $generator->create_course(['summary' => '']);
        $confcheckin = $generator->create_module('confcheckin', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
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
        $record->id = (int) $DB->insert_record('confcheckin_tickettype', $record);
        return $record;
    }

    /**
     * Creates a free ticket of a type for a user, checked in when checkedin is set
     * (Behat: "the following "mod_confcheckin > tickets" exist").
     *
     * @param array|\stdClass $record tickettypeid, userid and optionally checkedin (0/1)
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
            'origin'       => 'free',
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
}
