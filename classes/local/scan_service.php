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
 * counts for attendance, or a walk-in there when the activity's walkincertificate is on.
 *
 * On a "noticket" result, a scanner who holds mod/confcheckin:admitwalkin is offered "Let in
 * anyway" (admit_walkin(): outcome walkin) and a door ticket of each type that admits there
 * (issue_door_ticket(): a ticket of origin door with a note, then an admission).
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
    public const ENTERED = ['admitted', 'walkin'];

    /** @var string[] Every outcome a scan row can have (confcheckin_scan.outcome). */
    public const OUTCOMES = ['admitted', 'repeat', 'noticket', 'walkin', 'unknown', 'wrongevent'];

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

        $earlier = self::earlier_entry($checkpoint, (int) $pass->userid, $now);
        if (!$admitting && $earlier) {
            // Let in here before without a ticket (a walk-in): amber, as any second scan.
            $scanid = self::record($confcheckinid, $checkpoint, (int) $pass->userid, 0, $scannedby, 'repeat', $now);
            $title = get_string('scan:repeat', 'confcheckin', get_string('scan:walkinlabel', 'confcheckin'));
            return self::result('repeat', $title, $name, self::repeat_detail($earlier), 0, $scanid);
        }

        if (!$admitting) {
            $held = array_unique(array_map(fn($t) => self::type_name($t->typename, $context), $tickets));
            $detail = $held
                ? get_string('scan:holds', 'confcheckin', implode(', ', $held))
                : get_string('scan:holdsnone', 'confcheckin');
            $scanid = self::record($confcheckinid, $checkpoint, (int) $pass->userid, 0, $scannedby, 'noticket', $now);
            $title = get_string('scan:noticket', 'confcheckin', self::checkpoint_name($checkpoint, $context));
            $result = self::result('noticket', $title, $name, $detail, (int) $pass->id, $scanid);
            if (has_capability('mod/confcheckin:admitwalkin', $context, $scannedby)) {
                $result['canwalkin'] = true;
                $result['doortypes'] = self::door_types($checkpoint, $context);
            }
            return $result;
        }

        $typename = self::type_name($admitting->typename, $context);
        if ($earlier) {
            $detail = self::repeat_detail($earlier);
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
        // A sponsor's guest (owner, 2026-12-15: "this is a guest of so-and-so").
        $detail = $admitting->sponsorname !== null
            ? get_string('scan:guestof', 'confcheckin', self::type_name($admitting->sponsorname, $context))
            : '';
        return self::result('admitted', get_string('scan:admitted', 'confcheckin', $typename), $name, $detail, 0, $scanid);
    }

    /**
     * When and by whom a person was first let in: the amber result's detail line.
     *
     * @param \stdClass $earlier The earlier scan
     * @return string
     */
    protected static function repeat_detail(\stdClass $earlier): string {
        $scanner = \core_user::get_user((int) $earlier->scannedby);
        return get_string('scan:repeatdetail', 'confcheckin', (object) [
            'time' => userdate((int) $earlier->timecreated, get_string('strftimetime', 'langconfig')),
            'by'   => $scanner ? fullname($scanner) : '-',
        ]);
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
            'SELECT t.id, t.tickettypeid, t.origin, tt.name AS typename, sp.name AS sponsorname
               FROM {confcheckin_ticket} t
               JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
          LEFT JOIN {confcheckin_sponsor} sp ON sp.id = t.sponsorid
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
     * The outcomes that prove attendance at a checkpoint that counts for it: an admission, and a
     * walk-in when the activity's walkincertificate is on (owner, 2026-12-15: "Walk in at the
     * entry point still earns a certificate").
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return string[]
     */
    protected static function attendance_outcomes(int $confcheckinid): array {
        global $DB;
        $walkin = (int) $DB->get_field('confcheckin', 'walkincertificate', ['id' => $confcheckinid]);
        return $walkin ? ['admitted', 'walkin'] : ['admitted'];
    }

    /**
     * The ticket types a door ticket can be issued for at a checkpoint: those that admit there and that
     * the organiser has not stopped issuing.
     *
     * @param \stdClass $checkpoint The checkpoint
     * @param \context $context The activity context
     * @return array[] Each ['id' => int, 'name' => string], in the types' order
     */
    public static function door_types(\stdClass $checkpoint, \context $context): array {
        global $DB;
        $types = $DB->get_records(
            'confcheckin_tickettype',
            ['confcheckin' => $checkpoint->confcheckin, 'issuable' => 1],
            'sortorder, id',
            'id, name'
        );
        $result = [];
        foreach ($types as $type) {
            if (checkpoint_service::admits($checkpoint, (int) $type->id)) {
                $result[] = ['id' => (int) $type->id, 'name' => self::type_name($type->name, $context)];
            }
        }
        return $result;
    }

    /**
     * Finds the pass holder for an action after a scan (walk-in, door ticket): the same binding
     * as scan(), to the activity and the scanner's groups.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $confcheckin The instance whose capability the caller checked
     * @param string $token The scanned pass token
     * @param int $by The scanner
     * @return \stdClass The pass
     * @throws \moodle_exception error:invalidqrtoken or error:qrtokenwrongevent
     */
    protected static function holder_pass($cm, \stdClass $confcheckin, string $token, int $by): \stdClass {
        $pass = pass_service::find_for_instance((int) $confcheckin->id, $token);
        $context = \context_module::instance($cm->id);
        if (!instance_helper::can_access_holder($cm, $context, (int) $pass->userid, $by)) {
            throw new \moodle_exception('error:invalidqrtoken', 'confcheckin');
        }
        return $pass;
    }

    /**
     * Lets a person in without a ticket that admits at the checkpoint (a walk-in). Already in
     * here: the amber result, nothing recorded twice.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $confcheckin The instance whose capability the caller checked
     * @param int $checkpointid The checkpoint, bound to $confcheckin here
     * @param string $token The scanned pass token
     * @param int $by The door staff, who holds mod/confcheckin:admitwalkin
     * @return array The scanner's result, as scan()
     */
    public static function admit_walkin($cm, \stdClass $confcheckin, int $checkpointid, string $token, int $by): array {
        $context = \context_module::instance($cm->id);
        require_capability('mod/confcheckin:admitwalkin', $context, $by);
        $checkpoint = checkpoint_service::get_in_instance((int) $confcheckin->id, $checkpointid);
        $pass = self::holder_pass($cm, $confcheckin, $token, $by);
        $user = \core_user::get_user((int) $pass->userid);
        $name = $user ? fullname($user) : '';
        $now = time();
        if (self::earlier_entry($checkpoint, (int) $pass->userid, $now)) {
            return self::scan($cm, $confcheckin, $checkpointid, $token, $by);
        }
        $scanid = self::record((int) $confcheckin->id, $checkpoint, (int) $pass->userid, 0, $by, 'walkin', $now);
        $title = get_string('scan:walkin', 'confcheckin', self::checkpoint_name($checkpoint, $context));
        return self::result('walkin', $title, $name, '', 0, $scanid);
    }

    /**
     * Issues a door ticket of a type that admits at the checkpoint, with the door staff's note,
     * and admits the person with it.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $confcheckin The instance whose capability the caller checked
     * @param int $checkpointid The checkpoint, bound to $confcheckin here
     * @param string $token The scanned pass token
     * @param int $tickettypeid The ticket type, bound to $confcheckin and to the checkpoint here
     * @param string $note The door staff's note (plain text, up to 255 characters)
     * @param int $by The door staff, who holds mod/confcheckin:admitwalkin
     * @return array The scanner's result, as scan()
     * @throws \moodle_exception error:invalidtickettype for a type of another activity or one
     *     that does not admit here; error:tickettypesoldout when it is full
     */
    public static function issue_door_ticket(
        $cm,
        \stdClass $confcheckin,
        int $checkpointid,
        string $token,
        int $tickettypeid,
        string $note,
        int $by
    ): array {
        global $DB;
        $context = \context_module::instance($cm->id);
        require_capability('mod/confcheckin:admitwalkin', $context, $by);
        $checkpoint = checkpoint_service::get_in_instance((int) $confcheckin->id, $checkpointid);
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid, 'confcheckin' => $confcheckin->id]);
        if (!$tickettype || !checkpoint_service::admits($checkpoint, (int) $tickettype->id)) {
            throw new \moodle_exception('error:invalidtickettype', 'confcheckin');
        }
        $pass = self::holder_pass($cm, $confcheckin, $token, $by);
        // A door ticket is for someone the scan turned away. Already in here, or already holding a
        // ticket that admits here (a second phone, a repeated request): the normal scan result,
        // and no second ticket taking a place.
        if (self::earlier_entry($checkpoint, (int) $pass->userid, time())) {
            return self::scan($cm, $confcheckin, $checkpointid, $token, $by);
        }
        foreach (self::tickets_of((int) $confcheckin->id, (int) $pass->userid) as $held) {
            if (checkpoint_service::admits($checkpoint, (int) $held->tickettypeid)) {
                return self::scan($cm, $confcheckin, $checkpointid, $token, $by);
            }
        }
        $user = \core_user::get_user((int) $pass->userid);
        if (empty($tickettype->issuable)) {
            // Stopped since the scan that offered it.
            return self::result('noticket', get_string('error:notissuable', 'confcheckin'), $user ? fullname($user) : '', '', 0, 0);
        }
        $heldticket = conference_ticket::blocking($tickettype, (int) $pass->userid);
        if ($heldticket) {
            // One conference ticket each: the door staff are told which one the person holds.
            $title = get_string('scan:hasconference', 'confcheckin');
            $detail = get_string('scan:holds', 'confcheckin', self::type_name($heldticket->typename, $context));
            return self::result('noticket', $title, $user ? fullname($user) : '', $detail, 0, 0);
        }
        $note = \core_text::substr(trim(clean_param($note, PARAM_TEXT)), 0, 255);
        $ticket = ticket_service::issue_special_ticket(
            (int) $confcheckin->id,
            (int) $tickettype->id,
            (int) $pass->userid,
            'door',
            ['note' => $note === '' ? null : $note]
        );
        $scanid = self::record(
            (int) $confcheckin->id,
            $checkpoint,
            (int) $pass->userid,
            (int) $ticket->id,
            $by,
            'admitted',
            time()
        );
        $title = get_string('scan:doorticket', 'confcheckin', self::type_name($tickettype->name, $context));
        return self::result('admitted', $title, $user ? fullname($user) : '', '', 0, $scanid);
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
        [$insql, $params] = $DB->get_in_or_equal(static::attendance_outcomes($confcheckinid), SQL_PARAMS_NAMED);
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
     * When each ticket was used to come in: the holder's first entry at a checkpoint that this
     * ticket admits at. A dinner ticket is used at the dinner, not at the conference entry.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid Only this person's tickets, or everyone's
     * @return int[] ticket id => timestamp; a ticket not used yet is left out
     */
    public static function ticket_checkin_times(int $confcheckinid, ?int $userid = null): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(static::entered_outcomes($confcheckinid), SQL_PARAMS_NAMED);
        $params['confcheckin'] = $confcheckinid;
        $conditions = ['confcheckin' => $confcheckinid];
        $where = 'userid > 0';
        if ($userid !== null) {
            $where = 'userid = :userid';
            $params['userid'] = $userid;
            $conditions['userid'] = $userid;
        }
        $entries = [];
        $scans = $DB->get_recordset_sql(
            "SELECT checkpointid, userid, MIN(timecreated) AS entered
               FROM {confcheckin_scan}
              WHERE confcheckin = :confcheckin AND $where AND outcome $insql
           GROUP BY checkpointid, userid",
            $params
        );
        foreach ($scans as $scan) {
            $entries[(int) $scan->userid][(int) $scan->checkpointid] = (int) $scan->entered;
        }
        $scans->close();
        if (!$entries) {
            return [];
        }

        $admitting = [];
        foreach (checkpoint_service::get_checkpoints($confcheckinid) as $checkpoint) {
            $admitting[(int) $checkpoint->id] = checkpoint_service::admitting_type_ids($checkpoint);
        }
        $times = [];
        foreach ($DB->get_records('confcheckin_ticket', $conditions, '', 'id, userid, tickettypeid') as $ticket) {
            foreach ($entries[(int) $ticket->userid] ?? [] as $checkpointid => $entered) {
                if (in_array((int) $ticket->tickettypeid, $admitting[$checkpointid] ?? [], true)) {
                    $times[(int) $ticket->id] = min($entered, $times[(int) $ticket->id] ?? $entered);
                }
            }
        }
        return $times;
    }

    /**
     * The ticket types that check a person in to the conference: those that admit at a
     * checkpoint that counts for attendance.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return int[]
     */
    public static function attendance_type_ids(int $confcheckinid): array {
        $typeids = [];
        foreach (checkpoint_service::get_checkpoints($confcheckinid) as $checkpoint) {
            if (!empty($checkpoint->countsforattendance)) {
                $typeids = array_merge($typeids, checkpoint_service::admitting_type_ids($checkpoint));
            }
        }
        return array_values(array_unique($typeids));
    }

    /**
     * The first checkpoint that counts for attendance.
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
     * Records or removes a person's attendance by hand (the report): an admission at the first
     * checkpoint that counts for attendance and takes one of their tickets, or the removal of
     * every such admission. Idempotent both ways.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The person, who holds a ticket here
     * @param bool $attended Attended or not
     * @param int $by Who records it
     * @return void
     * @throws \moodle_exception error:noattendancecheckpoint when no checkpoint counts for
     *     attendance, error:notconferenceticket when none of them takes the person's tickets
     */
    public static function set_attendance(int $confcheckinid, int $userid, bool $attended, int $by): void {
        global $DB;

        if ($attended) {
            if (self::has_attended($confcheckinid, $userid)) {
                return;
            }
            if (!self::attendance_checkpoint($confcheckinid)) {
                throw new \moodle_exception('error:noattendancecheckpoint', 'confcheckin');
            }
            $tickets = self::tickets_of($confcheckinid, $userid);
            foreach (checkpoint_service::get_checkpoints($confcheckinid) as $checkpoint) {
                if (empty($checkpoint->countsforattendance)) {
                    continue;
                }
                $typeids = checkpoint_service::admitting_type_ids($checkpoint);
                foreach ($tickets as $ticket) {
                    if (in_array((int) $ticket->tickettypeid, $typeids, true)) {
                        self::record($confcheckinid, $checkpoint, $userid, (int) $ticket->id, $by, 'admitted', time());
                        return;
                    }
                }
            }
            throw new \moodle_exception('error:notconferenceticket', 'confcheckin');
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
        $colours = ['admitted' => 'green', 'walkin' => 'green', 'repeat' => 'amber'];
        return [
            'canwalkin' => false,
            'doortypes' => [],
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
