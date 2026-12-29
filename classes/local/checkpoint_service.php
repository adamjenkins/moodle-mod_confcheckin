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
 * Checkpoints: the scan points an organiser defines, such as "Conference entry" and "Reception"
 * (owner, 2026-12-15: "we should have a second check-in where we can check them into the banquet
 * and just scan the same QR code").
 *
 * Each says which ticket types admit there (any ticket, or a chosen list), whether a person is
 * admitted once or once a day, and whether being admitted there proves attendance in person,
 * which earns the certificate. Every activity has a checkpoint from the start (create_default()):
 * any ticket, once, counting for attendance, so an activity that never sets one up works as it
 * did before checkpoints.
 *
 * Every id that comes from a request is bound here to the activity whose capability the caller
 * checked: get_in_instance() and the save and delete methods take the instance id.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkpoint_service {
    /** @var string[] The checkpoint modes. */
    public const MODES = ['once', 'daily'];

    /**
     * Makes an activity's first checkpoint: any ticket admits, once, and it proves attendance.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return \stdClass The checkpoint
     */
    public static function create_default(int $confcheckinid): \stdClass {
        return self::save($confcheckinid, (object) [
            'name'                => get_string('defaultcheckpoint', 'confcheckin'),
            'mode'                => 'once',
            'alltypes'            => 1,
            'countsforattendance' => 1,
        ], []);
    }

    /**
     * The activity's checkpoints in their order.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return \stdClass[] Keyed by id
     */
    public static function get_checkpoints(int $confcheckinid): array {
        global $DB;
        return $DB->get_records('confcheckin_checkpoint', ['confcheckin' => $confcheckinid], 'sortorder, id');
    }

    /**
     * A checkpoint of this activity.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $checkpointid The checkpoint id from the request
     * @return \stdClass
     * @throws \moodle_exception error:invalidcheckpoint for an id of another activity, or none
     */
    public static function get_in_instance(int $confcheckinid, int $checkpointid): \stdClass {
        global $DB;
        $checkpoint = $DB->get_record('confcheckin_checkpoint', ['id' => $checkpointid, 'confcheckin' => $confcheckinid]);
        if (!$checkpoint) {
            throw new \moodle_exception('error:invalidcheckpoint', 'confcheckin');
        }
        return $checkpoint;
    }

    /**
     * The ids of the ticket types listed for a checkpoint (used when its alltypes is 0).
     *
     * @param int $checkpointid The checkpoint id
     * @return int[]
     */
    public static function get_type_ids(int $checkpointid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'confcheckin_checkpoint_type',
            'tickettypeid',
            'checkpointid = ?',
            [$checkpointid]
        ));
    }

    /**
     * The ids of the ticket types that admit at a checkpoint.
     *
     * "Any ticket" at a checkpoint that counts for attendance means any conference ticket (owner,
     * 2026-12-26: a dinner ticket must not check anyone in to the conference). In an activity where
     * no type is in the Conference category, it means every ticket.
     *
     * @param \stdClass $checkpoint The checkpoint
     * @return int[]
     */
    public static function admitting_type_ids(\stdClass $checkpoint): array {
        global $DB;
        if (empty($checkpoint->alltypes)) {
            return self::get_type_ids((int) $checkpoint->id);
        }
        $confcheckinid = (int) $checkpoint->confcheckin;
        $typeids = empty($checkpoint->countsforattendance) ? [] : ticket_category::conference_type_ids($confcheckinid);
        return $typeids ?: array_map('intval', $DB->get_fieldset_select(
            'confcheckin_tickettype',
            'id',
            'confcheckin = ?',
            [$confcheckinid]
        ));
    }

    /**
     * Whether a ticket of this type admits at the checkpoint.
     *
     * @param \stdClass $checkpoint The checkpoint
     * @param int $tickettypeid The ticket's type
     * @return bool
     */
    public static function admits(\stdClass $checkpoint, int $tickettypeid): bool {
        return in_array($tickettypeid, self::admitting_type_ids($checkpoint), true);
    }

    /**
     * Adds or updates a checkpoint of this activity, with the ticket types that admit there.
     * Ticket type ids not of this activity are dropped.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param \stdClass $data name, mode, alltypes, countsforattendance; id to update one
     * @param int[] $tickettypeids The types that admit (when alltypes is 0)
     * @return \stdClass The saved checkpoint
     */
    public static function save(int $confcheckinid, \stdClass $data, array $tickettypeids): \stdClass {
        global $DB;

        $now = time();
        $record = (object) [
            'confcheckin'         => $confcheckinid,
            'name'                => \core_text::substr(trim((string) $data->name), 0, 255),
            'mode'                => in_array($data->mode ?? '', self::MODES, true) ? $data->mode : 'once',
            'alltypes'            => empty($data->alltypes) ? 0 : 1,
            'countsforattendance' => empty($data->countsforattendance) ? 0 : 1,
            'timemodified'        => $now,
        ];
        // The id is bound to this activity before the transaction opens, so a refused id
        // throws without rolling back a transaction (as in delete()).
        if (!empty($data->id)) {
            $record->id = self::get_in_instance($confcheckinid, (int) $data->id)->id;
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            if (!empty($record->id)) {
                $DB->update_record('confcheckin_checkpoint', $record);
            } else {
                $record->sortorder = (int) $DB->get_field_sql(
                    'SELECT COALESCE(MAX(sortorder), -1) + 1 FROM {confcheckin_checkpoint} WHERE confcheckin = ?',
                    [$confcheckinid]
                );
                $record->timecreated = $now;
                $record->id = $DB->insert_record('confcheckin_checkpoint', $record);
            }

            $valid = $DB->get_fieldset_select('confcheckin_tickettype', 'id', 'confcheckin = ?', [$confcheckinid]);
            $wanted = array_values(array_intersect(array_map('intval', $tickettypeids), array_map('intval', $valid)));
            $DB->delete_records('confcheckin_checkpoint_type', ['checkpointid' => $record->id]);
            foreach ($wanted as $tickettypeid) {
                $DB->insert_record('confcheckin_checkpoint_type', (object) [
                    'checkpointid' => $record->id,
                    'tickettypeid' => $tickettypeid,
                ]);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $DB->get_record('confcheckin_checkpoint', ['id' => $record->id], '*', MUST_EXIST);
    }

    /**
     * Deletes a checkpoint of this activity, with its ticket type list and its scans.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $checkpointid The checkpoint id from the request
     * @return void
     */
    public static function delete(int $confcheckinid, int $checkpointid): void {
        global $DB;

        $checkpoint = self::get_in_instance($confcheckinid, $checkpointid);
        $transaction = $DB->start_delegated_transaction();
        try {
            $DB->delete_records('confcheckin_scan', ['checkpointid' => $checkpoint->id]);
            $DB->delete_records('confcheckin_checkpoint_type', ['checkpointid' => $checkpoint->id]);
            $DB->delete_records('confcheckin_checkpoint', ['id' => $checkpoint->id]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Deletes every checkpoint of an activity with its ticket type lists (its scans are the
     * caller's to delete): for deleting the activity.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return void
     */
    public static function delete_all(int $confcheckinid): void {
        global $DB;
        $ids = $DB->get_fieldset_select('confcheckin_checkpoint', 'id', 'confcheckin = ?', [$confcheckinid]);
        if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids);
            $DB->delete_records_select('confcheckin_checkpoint_type', "checkpointid $insql", $params);
        }
        $DB->delete_records('confcheckin_checkpoint', ['confcheckin' => $confcheckinid]);
    }
}
