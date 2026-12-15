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
 * Scanning a pass at a checkpoint, the scan log, and attendance (owner, 2026-12-15: "a machine
 * would be able to know from the same QR code whether this person had a ticket or not").
 *
 * A scan finds the person by their pass, then a ticket of theirs that admits at the checkpoint:
 * - admitted (green): recorded with the ticket that admitted;
 * - repeat (amber): admitted here before (today, at a daily checkpoint), with when and by whom;
 * - noticket (red): they hold no ticket that admits here; the result names what they do hold;
 * - unknown (red): not a pass of this activity, or the holder is outside the scanner's groups
 *   (the same answer, so a scan reveals nothing about people the scanner may not see);
 * - wrongevent (red): a pass of another activity.
 * Every scan is a row of confcheckin_scan, the refused ones too: who, where, when, by whom, with
 * what outcome. A scan that is not this activity's pass records no person.
 *
 * Attendance in person, which earns the certificate, is an admitted scan at a checkpoint that
 * counts for attendance.
 *
 * The scanner sees only what the door needs: the name, the admitting ticket type, the types held
 * on a red result, and the time and scanner of an earlier admission.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scan_service {
    /** @var string[] Outcomes that mean the person came in. */
    public const ENTERED = ['admitted'];

    /**
     * The scan day, YYYYMMDD in the site's time zone, for daily checkpoints.
     *
     * @param int $time A timestamp
     * @return int
     */
    public static function day(int $time): int {
        return (int) userdate($time, '%Y%m%d', \core_date::get_server_timezone(), false);
    }

    /**
     * Scans a pass at a checkpoint and records the scan.
     *
     * @param \cm_info|\stdClass $cm The activity's course module (for the group rule)
     * @param \stdClass $confcheckin The instance whose capability the caller checked
     * @param int $checkpointid The checkpoint, from the request: bound to $confcheckin here
     * @param string $token The scanned code
     * @param int $scannedby The scanner
     * @return array{outcome: string, colour: string, title: string, name: string, detail: string,
     *     passid: int, scanid: int} Plain text, for the scanner to show
     */
    public static function scan($cm, \stdClass $confcheckin, int $checkpointid, string $token, int $scannedby): array {
        global $DB;

        $confcheckinid = (int) $confcheckin->id;
        $checkpoint = checkpoint_service::get_in_instance($confcheckinid, $checkpointid);
        $context = \context_module::instance($cm->id);
        $now = time();

        try {
            $pass = pass_service::find_for_instance($confcheckinid, $token);
            if (!instance_helper::can_access_holder($cm, $context, (int) $pass->userid, $scannedby)) {
                throw new \moodle_exception('error:invalidqrtoken', 'confcheckin');
            }
        } catch (\moodle_exception $e) {
            $outcome = $e->errorcode === 'error:qrtokenwrongevent' ? 'wrongevent' : 'unknown';
            $scanid = self::record($confcheckinid, $checkpoint, 0, 0, $scannedby, $outcome, $now);
            return self::result($outcome, get_string('scan:' . $outcome, 'confcheckin'), '', '', 0, $scanid);
        }

        $user = \core_user::get_user((int) $pass->userid);
        $name = $user ? fullname($user) : '';
        $tickets = self::tickets_of((int) $confcheckinid, (int) $pass->userid);
        $admitting = null;
        foreach ($tickets as $ticket) {
            if (checkpoint_service::admits($checkpoint, (int) $ticket->tickettypeid)) {
                $admitting = $ticket;
                break;
            }
        }

        if (!$admitting) {
            $held = array_unique(array_map(fn($t) => self::type_name($t->typename, $context), $tickets));
            $detail = $held
                ? get_string('scan:holds', 'confcheckin', implode(', ', $held))
                : get_string('scan:holdsnone', 'confcheckin');
            $scanid = self::record($confcheckinid, $checkpoint, (int) $pass->userid, 0, $scannedby, 'noticket', $now);
            $title = get_string('scan:noticket', 'confcheckin', self::checkpoint_name($checkpoint, $context));
            return self::result('noticket', $title, $name, $detail, (int) $pass->id, $scanid);
        }

        $typename = self::type_name($admitting->typename, $context);
        $earlier = self::earlier_entry($checkpoint, (int) $pass->userid, $now);
        if ($earlier) {
            $scanner = \core_user::get_user((int) $earlier->scannedby);
            $detail = get_string('scan:repeatdetail', 'confcheckin', (object) [
                'time' => userdate((int) $earlier->timecreated, get_string('strftimetime', 'langconfig')),
                'by'   => $scanner ? fullname($scanner) : '-',
            ]);
            $scanid = self::record(
                $confcheckinid,
                $checkpoint,
                (int) $pass->userid,
                (int) $admitting->id,
                $scannedby,
                'repeat',
                $now
            );
            return self::result('repeat', get_string('scan:repeat', 'confcheckin', $typename), $name, $detail, 0, $scanid);
        }

        $userid = (int) $pass->userid;
        $scanid = self::record($confcheckinid, $checkpoint, $userid, (int) $admitting->id, $scannedby, 'admitted', $now);
        return self::result('admitted', get_string('scan:admitted', 'confcheckin', $typename), $name, '', 0, $scanid);
    }

    /**
     * The person's tickets in the activity with their type names, ticket types in their order.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The holder
     * @return \stdClass[]
     */
    public static function tickets_of(int $confcheckinid, int $userid): array {
        global $DB;
        return array_values($DB->get_records_sql(
            'SELECT t.id, t.tickettypeid, t.origin, tt.name AS typename
               FROM {confcheckin_ticket} t
               JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
              WHERE t.confcheckin = ? AND t.userid = ?
           ORDER BY tt.sortorder, t.id',
            [$confcheckinid, $userid]
        ));
    }

    /**
     * The person's first admission at this checkpoint (today's, at a daily one), if any.
     *
     * @param \stdClass $checkpoint The checkpoint
     * @param int $userid The person
     * @param int $now The time of the scan
     * @return \stdClass|null The scan
     */
    protected static function earlier_entry(\stdClass $checkpoint, int $userid, int $now): ?\stdClass {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(static::entered_outcomes((int) $checkpoint->confcheckin), SQL_PARAMS_NAMED);
        $params += ['checkpointid' => $checkpoint->id, 'userid' => $userid];
        $where = "checkpointid = :checkpointid AND userid = :userid AND outcome $insql";
        if ($checkpoint->mode === 'daily') {
            $where .= ' AND day = :day';
            $params['day'] = self::day($now);
        }
        $scans = $DB->get_records_select('confcheckin_scan', $where, $params, 'timecreated, id', '*', 0, 1);
        return $scans ? reset($scans) : null;
    }

    /**
     * The outcomes that count as coming in at a checkpoint (a walk-in, once that exists, too).
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return string[]
     */
    protected static function entered_outcomes(int $confcheckinid): array {
        return self::ENTERED;
    }

    /**
     * Writes one scan row.
     *
     * @param int $confcheckinid The activity
     * @param \stdClass $checkpoint Where
     * @param int $userid Who, or 0
     * @param int $ticketid The ticket that admitted, or 0
     * @param int $scannedby By whom
     * @param string $outcome The outcome
     * @param int $time When
     * @return int The scan id
     */
    public static function record(
        int $confcheckinid,
        \stdClass $checkpoint,
        int $userid,
        int $ticketid,
        int $scannedby,
        string $outcome,
        int $time
    ): int {
        global $DB;
        return (int) $DB->insert_record('confcheckin_scan', (object) [
            'confcheckin'  => $confcheckinid,
            'checkpointid' => $checkpoint->id,
            'userid'       => $userid,
            'ticketid'     => $ticketid,
            'scannedby'    => $scannedby,
            'outcome'      => $outcome,
            'day'          => self::day($time),
            'timecreated'  => $time,
        ]);
    }

    /**
     * Whether the person was admitted at a checkpoint that counts for attendance: they were there
     * in person, which earns the certificate.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The person
     * @return bool
     */
    public static function has_attended(int $confcheckinid, int $userid): bool {
        return isset(self::attendance_times($confcheckinid, $userid)[$userid]);
    }

    /**
     * When each person first came in at a checkpoint that counts for attendance.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid Only this person, or everyone
     * @return int[] userid => timestamp
     */
    public static function attendance_times(int $confcheckinid, ?int $userid = null): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(static::entered_outcomes($confcheckinid), SQL_PARAMS_NAMED);
        $params['confcheckin'] = $confcheckinid;
        $where = '';
        if ($userid !== null) {
            $where = ' AND s.userid = :userid';
            $params['userid'] = $userid;
        }
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT s.userid, MIN(s.timecreated)
               FROM {confcheckin_scan} s
               JOIN {confcheckin_checkpoint} cp ON cp.id = s.checkpointid AND cp.countsforattendance = 1
              WHERE s.confcheckin = :confcheckin AND s.userid > 0 AND s.outcome $insql $where
           GROUP BY s.userid",
            $params
        ));
    }

    /**
     * The first checkpoint that counts for attendance: where the report records attendance by hand.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return \stdClass|null
     */
    public static function attendance_checkpoint(int $confcheckinid): ?\stdClass {
        foreach (checkpoint_service::get_checkpoints($confcheckinid) as $checkpoint) {
            if (!empty($checkpoint->countsforattendance)) {
                return $checkpoint;
            }
        }
        return null;
    }

    /**
     * Records or removes a person's attendance by hand (the check-in report): an admission at the
     * first checkpoint that counts for attendance, or the removal of every such admission.
     * Idempotent both ways.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The person, who holds a ticket here
     * @param bool $attended Attended or not
     * @param int $by Who records it
     * @return void
     * @throws \moodle_exception error:noattendancecheckpoint when no checkpoint counts for attendance
     */
    public static function set_attendance(int $confcheckinid, int $userid, bool $attended, int $by): void {
        global $DB;

        if ($attended) {
            if (self::has_attended($confcheckinid, $userid)) {
                return;
            }
            $checkpoint = self::attendance_checkpoint($confcheckinid);
            if (!$checkpoint) {
                throw new \moodle_exception('error:noattendancecheckpoint', 'confcheckin');
            }
            $tickets = self::tickets_of($confcheckinid, $userid);
            $ticketid = 0;
            foreach ($tickets as $ticket) {
                if (checkpoint_service::admits($checkpoint, (int) $ticket->tickettypeid)) {
                    $ticketid = (int) $ticket->id;
                    break;
                }
            }
            self::record($confcheckinid, $checkpoint, $userid, $ticketid, $by, 'admitted', time());
            return;
        }

        $checkpointids = $DB->get_fieldset_select(
            'confcheckin_checkpoint',
            'id',
            'confcheckin = ? AND countsforattendance = 1',
            [$confcheckinid]
        );
        if (!$checkpointids) {
            return;
        }
        [$cpsql, $cpparams] = $DB->get_in_or_equal($checkpointids, SQL_PARAMS_NAMED, 'cp');
        [$outsql, $outparams] = $DB->get_in_or_equal(static::entered_outcomes($confcheckinid), SQL_PARAMS_NAMED, 'out');
        $DB->delete_records_select(
            'confcheckin_scan',
            "checkpointid $cpsql AND userid = :userid AND outcome $outsql",
            $cpparams + $outparams + ['userid' => $userid]
        );
    }

    /**
     * A checkpoint's name as plain text, for the scanner.
     *
     * @param \stdClass $checkpoint The checkpoint
     * @param \context $context The activity context
     * @return string
     */
    public static function checkpoint_name(\stdClass $checkpoint, \context $context): string {
        return format_string($checkpoint->name, true, ['context' => $context, 'escape' => false]);
    }

    /**
     * A ticket type's name as plain text, for the scanner.
     *
     * @param string $name The stored name
     * @param \context $context The activity context
     * @return string
     */
    protected static function type_name(string $name, \context $context): string {
        return format_string($name, true, ['context' => $context, 'escape' => false]);
    }

    /**
     * The scanner's result.
     *
     * @param string $outcome The outcome
     * @param string $title The big line
     * @param string $name The person's name, or ''
     * @param string $detail A smaller line, or ''
     * @param int $passid The pass, for the actions a red result offers, or 0
     * @param int $scanid The scan recorded
     * @return array
     */
    protected static function result(
        string $outcome,
        string $title,
        string $name,
        string $detail,
        int $passid,
        int $scanid
    ): array {
        $colours = ['admitted' => 'green', 'repeat' => 'amber'];
        return [
            'outcome' => $outcome,
            'colour'  => $colours[$outcome] ?? 'red',
            'title'   => $title,
            'name'    => $name,
            'detail'  => $detail,
            'passid'  => $passid,
            'scanid'  => $scanid,
        ];
    }
}
