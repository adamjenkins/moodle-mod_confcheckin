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

namespace mod_confcheckin\local;

/**
 * Making many promo codes with little typing (owner, 2026-12-26): a new code starts with the last
 * one's settings, a code can be copied, and several can be changed at once.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class promocode_service {
    /**
     * The settings a new code starts with: those of the code added last, without the code itself and
     * without an expiry date that has passed.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return array Form field => value; empty for the first code
     */
    public static function defaults(int $confcheckinid): array {
        global $DB;
        $last = $DB->get_records('confcheckin_promocode', ['confcheckin' => $confcheckinid], 'id DESC', '*', 0, 1);
        return $last ? ['code' => ''] + self::form_values(reset($last)) : [];
    }

    /**
     * A code's settings for the form, as a new code would have them.
     *
     * @param \stdClass $promocode The confcheckin_promocode record
     * @return array Form field => value
     */
    public static function form_values(\stdClass $promocode): array {
        return [
            'code'         => $promocode->code,
            'tickettypeid' => $promocode->tickettypeid,
            'sponsor'      => $promocode->sponsor,
            'maxuses'      => $promocode->maxuses,
            'timeexpires'  => (int) $promocode->timeexpires > time() ? $promocode->timeexpires : 0,
        ];
    }

    /**
     * The codes of this activity with these ids, by code.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int[] $ids Promo code ids from the request
     * @return \stdClass[] confcheckin_promocode records, by id
     * @throws \moodle_exception when one of them is not a code of this activity
     */
    public static function get_many(int $confcheckinid, array $ids): array {
        global $DB;
        $ids = array_unique(array_map('intval', $ids));
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['confcheckin'] = $confcheckinid;
        $codes = $DB->get_records_select(
            'confcheckin_promocode',
            "id $insql AND confcheckin = :confcheckin",
            $params,
            'code ASC'
        );
        if (count($codes) !== count($ids)) {
            throw new \moodle_exception('error:invalidpromocode', 'confcheckin');
        }
        return $codes;
    }

    /**
     * Changes several codes at once. Tickets already issued with them stay as they are.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int[] $ids Promo code ids from the request
     * @param int|null $tickettypeid The ticket type they grant from now on; null to leave it
     * @param bool $setexpiry Whether to change when they expire
     * @param int|null $timeexpires When they expire; null for never
     * @return int How many codes were changed
     * @throws \moodle_exception for a code or a ticket type of another activity
     */
    public static function update_many(
        int $confcheckinid,
        array $ids,
        ?int $tickettypeid,
        bool $setexpiry,
        ?int $timeexpires
    ): int {
        global $DB;
        $codes = self::get_many($confcheckinid, $ids);
        $changes = [];
        if ($tickettypeid !== null) {
            $changes['tickettypeid'] = (int) instance_helper::require_tickettype_in_instance($confcheckinid, $tickettypeid)->id;
        }
        if ($setexpiry) {
            $changes['timeexpires'] = $timeexpires;
        }
        if (!$codes || !$changes) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($codes));
        foreach ($changes as $field => $value) {
            $DB->set_field_select('confcheckin_promocode', $field, $value, "id $insql", $params);
        }
        return count($codes);
    }
}
