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
 * The data of the promo code report: every ticket issued for a promo code, with the code and the
 * sponsor or company it was given to (owner, 2026-12-26).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class promo_report {
    /**
     * The redemptions in an activity that the viewer may see (in separate groups, those of the
     * people in their groups), latest first.
     *
     * @param \cm_info|\stdClass $cm The activity's course module, where the caller checked the capability
     * @param int $viewerid The viewer
     * @return \stdClass[] Tickets keyed by id: id, userid, timecreated, promocodeid, code and
     *     sponsor (null when the code was deleted), typename, and the holder's name fields
     */
    public static function redemptions($cm, int $viewerid): array {
        global $DB;
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $tickets = $DB->get_records_sql(
            "SELECT t.id, t.userid, t.timecreated, pc.id AS promocodeid, pc.code, pc.sponsor, tt.name AS typename, $names
               FROM {confcheckin_ticket} t
               JOIN {user} u ON u.id = t.userid AND u.deleted = 0
          LEFT JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
          LEFT JOIN {confcheckin_promocode} pc ON pc.id = t.promocodeid AND pc.confcheckin = t.confcheckin
              WHERE t.confcheckin = :confcheckin AND t.origin = 'promo'
           ORDER BY t.timecreated DESC, t.id DESC",
            ['confcheckin' => $cm->instance]
        );
        $groupids = instance_helper::restricted_group_ids($cm, \context_module::instance($cm->id), $viewerid);
        if ($groupids === null) {
            return $tickets;
        }
        $members = [];
        foreach ($groupids as $groupid) {
            $members += groups_get_members($groupid, 'u.id');
        }
        return array_filter($tickets, fn(\stdClass $ticket): bool => isset($members[(int) $ticket->userid]));
    }
}
