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

/**
 * Auto-grant: the course groups, or the enrolment methods, whose members get a ticket of a type
 * automatically. A type can have several (owner, 2026-12-26: "select all of the groups for the
 * banquets"); being in more than one of them, or moving between them, still gives one ticket.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class autogrant {
    /** @var string[] The two kinds of source. A type uses one kind (tickettype_form). */
    public const FIELDS = ['groupid', 'enrolid'];

    /**
     * The groups and enrolment methods a ticket type is granted from.
     *
     * @param int $tickettypeid The ticket type
     * @return array<string, int[]> 'groupid' and 'enrolid', each a list of ids, possibly empty
     */
    public static function sources(int $tickettypeid): array {
        global $DB;
        $sources = array_fill_keys(self::FIELDS, []);
        foreach ($DB->get_records('confcheckin_autogrant', ['tickettypeid' => $tickettypeid], 'id') as $row) {
            foreach (self::FIELDS as $field) {
                if ($row->$field && !in_array((int) $row->$field, $sources[$field], true)) {
                    $sources[$field][] = (int) $row->$field;
                }
            }
        }
        return $sources;
    }

    /**
     * Replaces a ticket type's sources. The caller has bound the type to its activity and every id
     * to the course.
     *
     * @param int $tickettypeid The ticket type
     * @param int[] $groupids Course groups
     * @param int[] $enrolids Enrolment method instances
     * @return void
     */
    public static function save(int $tickettypeid, array $groupids, array $enrolids): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('confcheckin_autogrant', ['tickettypeid' => $tickettypeid]);
        foreach (['groupid' => $groupids, 'enrolid' => $enrolids] as $field => $ids) {
            foreach (array_unique(array_map('intval', $ids)) as $id) {
                $DB->insert_record('confcheckin_autogrant', (object) ['tickettypeid' => $tickettypeid, $field => $id]);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * The ticket types, of any activity, that a group or an enrolment method gives.
     *
     * @param string $field One of FIELDS
     * @param int $id The group or enrolment method instance
     * @return \stdClass[] confcheckin_tickettype records
     */
    public static function types_from(string $field, int $id): array {
        global $DB;
        if (!in_array($field, self::FIELDS, true)) {
            throw new \coding_exception('Unknown auto-grant source: ' . $field);
        }
        return $DB->get_records_select(
            'confcheckin_tickettype',
            "id IN (SELECT tickettypeid FROM {confcheckin_autogrant} WHERE $field = ?)",
            [$id],
            'id'
        );
    }

    /**
     * Everyone who is now in at least one of a ticket type's sources.
     *
     * @param int $tickettypeid The ticket type
     * @return int[] User ids, each once
     */
    public static function user_ids(int $tickettypeid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            'SELECT gm.userid
               FROM {groups_members} gm
               JOIN {confcheckin_autogrant} ga ON ga.groupid = gm.groupid
              WHERE ga.tickettypeid = ?
              UNION
             SELECT ue.userid
               FROM {user_enrolments} ue
               JOIN {confcheckin_autogrant} ea ON ea.enrolid = ue.enrolid
              WHERE ea.tickettypeid = ?',
            [$tickettypeid, $tickettypeid]
        ));
    }

    /**
     * Gives the ticket to everyone who should have it and does not: after an organiser changes the
     * sources, or starts issuing the type again. The observer handles people who join later.
     *
     * @param int $confcheckinid The activity
     * @param int $tickettypeid The ticket type, of this activity
     * @return array{issued: int, missed: int} New tickets, and people left without one because the
     *     type is full
     */
    public static function sync(int $confcheckinid, int $tickettypeid): array {
        global $DB;
        $userids = self::user_ids($tickettypeid);
        $holders = $DB->get_fieldset_select('confcheckin_ticket', 'userid', 'tickettypeid = ?', [$tickettypeid]);
        $result = ['issued' => 0, 'missed' => 0];
        foreach (array_diff($userids, array_map('intval', $holders)) as $userid) {
            try {
                $result['issued'] += ticket_service::issue_granted_ticket($confcheckinid, $tickettypeid, $userid) ? 1 : 0;
            } catch (\moodle_exception $e) {
                if ($e->errorcode !== 'error:tickettypesoldout') {
                    throw $e;
                }
                $result['missed']++;
            }
        }
        return $result;
    }
}
