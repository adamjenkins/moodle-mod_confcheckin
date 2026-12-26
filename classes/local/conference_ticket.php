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
 * Conference tickets: the ticket types for attending the conference (owner, 2026-12-26: "you can
 * only have one ticket for attending the conference each", and extras such as a banquet "on top of
 * the conference tickets").
 *
 * A person can hold one conference ticket in an activity, whatever its type and however they get
 * it. Only a payment that was already under way is delivered anyway: the money has been taken, so
 * the person gets the ticket, and the report lists people with more than one. Types that are not
 * marked are never limited by this. While no type is marked, there is no limit.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conference_ticket {
    /**
     * The ids of an activity's conference ticket types.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return int[]
     */
    public static function type_ids(int $confcheckinid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'confcheckin_tickettype',
            'id',
            'confcheckin = ? AND isconference = 1',
            [$confcheckinid]
        ));
    }

    /**
     * The conference tickets that people hold in an activity, earliest first.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid Only this person's, or everyone's
     * @return array<int, \stdClass[]> user id => tickets (id, userid, tickettypeid, typename)
     */
    public static function held(int $confcheckinid, ?int $userid = null): array {
        global $DB;
        $params = ['confcheckin' => $confcheckinid];
        $where = '';
        if ($userid !== null) {
            $where = ' AND t.userid = :userid';
            $params['userid'] = $userid;
        }
        $tickets = $DB->get_records_sql(
            "SELECT t.id, t.userid, t.tickettypeid, tt.name AS typename
               FROM {confcheckin_ticket} t
               JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid AND tt.isconference = 1
              WHERE t.confcheckin = :confcheckin $where
           ORDER BY t.id",
            $params
        );
        $held = [];
        foreach ($tickets as $ticket) {
            $held[(int) $ticket->userid][] = $ticket;
        }
        return $held;
    }

    /**
     * The conference ticket that stops a person getting a ticket of this type, if any.
     *
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @param int $userid The person
     * @return \stdClass|null The ticket they hold (with typename), or null when nothing does
     */
    public static function blocking(\stdClass $tickettype, int $userid): ?\stdClass {
        if (empty($tickettype->isconference)) {
            return null;
        }
        return self::held((int) $tickettype->confcheckin, $userid)[$userid][0] ?? null;
    }

    /**
     * The people whose auto-granted ticket was not issued because they hold another conference
     * ticket: in one of the type's groups, or enrolled by one of its methods, without a ticket of the type.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid Only this person, or everyone
     * @return \stdClass[] Each userid, tickettypeid, typename (not issued) and heldname
     */
    public static function skipped_grants(int $confcheckinid, ?int $userid = null): array {
        global $DB;
        $types = $DB->get_records_select(
            'confcheckin_tickettype',
            'confcheckin = ? AND isconference = 1 AND issuable = 1
                AND id IN (SELECT tickettypeid FROM {confcheckin_autogrant})',
            [$confcheckinid],
            'sortorder, id'
        );
        $held = $types ? self::held($confcheckinid, $userid) : [];
        if (!$held) {
            return [];
        }
        $skipped = [];
        foreach ($types as $type) {
            foreach (autogrant::user_ids((int) $type->id) as $memberid) {
                $tickets = $held[$memberid] ?? [];
                if (!$tickets || in_array((int) $type->id, array_map(fn($t) => (int) $t->tickettypeid, $tickets), true)) {
                    continue;
                }
                $skipped[] = (object) [
                    'userid'       => $memberid,
                    'tickettypeid' => (int) $type->id,
                    'typename'     => $type->name,
                    'heldname'     => $tickets[0]->typename,
                ];
            }
        }
        return $skipped;
    }

    /**
     * Takes back a ticket for an organiser. If it was what kept the person from an auto-granted
     * conference ticket, they get that one now.
     *
     * @param \stdClass $ticket The confcheckin_ticket record, already bound to the caller's activity
     * @return \stdClass|null The auto-granted ticket issued in its place, if any
     */
    public static function revoke(\stdClass $ticket): ?\stdClass {
        $skipped = self::skipped_grants((int) $ticket->confcheckin, (int) $ticket->userid);
        ticket_service::revoke_ticket((int) $ticket->id);
        return self::issue_held_back((int) $ticket->confcheckin, $skipped)[0] ?? null;
    }

    /**
     * Issues the auto-granted tickets that were held back, after what held them back has changed: a
     * ticket revoked, or a type deleted or no longer a conference ticket. Whoever still holds another
     * conference ticket, or has left the groups and methods of the type, gets none.
     *
     * @param int $confcheckinid The activity
     * @param \stdClass[] $skipped skipped_grants() from before the change
     * @return \stdClass[] The tickets issued
     */
    public static function issue_held_back(int $confcheckinid, array $skipped): array {
        $issued = [];
        $userids = [];
        foreach ($skipped as $grant) {
            $userids[$grant->tickettypeid] ??= autogrant::user_ids($grant->tickettypeid);
            if (!in_array($grant->userid, $userids[$grant->tickettypeid], true)) {
                continue;
            }
            try {
                $issued[] = ticket_service::issue_granted_ticket($confcheckinid, $grant->tickettypeid, $grant->userid);
            } catch (\moodle_exception $e) {
                if ($e->errorcode !== 'error:tickettypesoldout') {
                    throw $e;
                }
            }
        }
        return array_values(array_filter($issued));
    }

    /**
     * The sentence that tells an organiser which ticket a revoked one made way for.
     *
     * @param \stdClass|null $issued What revoke() returned
     * @return string Empty when there is none
     */
    public static function granted_message(?\stdClass $issued): string {
        global $DB;
        if (!$issued) {
            return '';
        }
        $typename = $DB->get_field('confcheckin_tickettype', 'name', ['id' => $issued->tickettypeid]);
        return get_string('grantedinstead', 'confcheckin', format_string($typename));
    }
}
