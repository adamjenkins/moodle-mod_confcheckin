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
 * Check-in by person, as the tickets and check-in report, the certificate downloads and the original scanner
 * web service (mod_confcheckin_record_checkin) use it. Since checkpoints (2026-12-15) a check-in
 * is attendance in person: an admitted scan at a checkpoint that counts for attendance
 * (scan_service). This class keeps the per-ticket calls those callers make, answered for the
 * ticket's holder.
 *
 * record_checkin() scans at the first checkpoint that counts for attendance. A pass of another
 * activity is reported with its own message ("not for this event"): the caller holds
 * mod/confcheckin:scancheckin and is scanning a badge someone handed them, so a clear message is
 * more useful at the door than an obscured one.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkin_service {
    /**
     * Records a check-in for the person whose pass was scanned, at the first checkpoint that
     * counts for attendance.
     *
     * @param int $confcheckinid The confcheckin instance id the scan happened in
     * @param string $qrtoken The scanned pass token (confcheckin_pass.token)
     * @param int $scannedby The user id performing the scan
     * @param \cm_info|\stdClass|null $cm The activity's course module, to apply the group rule
     *     (instance_helper::can_access_holder()); the scanner web service always passes it
     * @return array{ticketid: int, fullname: string, tickettype: string, alreadycheckedin: bool}
     * @throws \moodle_exception if no pass has this token, it belongs to a different instance,
     *     its holder holds no ticket that admits there, or is outside the scanner's groups
     */
    public static function record_checkin(int $confcheckinid, string $qrtoken, int $scannedby, $cm = null): array {
        global $DB;

        $confcheckin = $DB->get_record('confcheckin', ['id' => $confcheckinid], '*', MUST_EXIST);
        $cm = $cm ?? get_coursemodule_from_instance('confcheckin', $confcheckinid, 0, false, MUST_EXIST);
        $checkpoint = scan_service::attendance_checkpoint($confcheckinid);
        if (!$checkpoint) {
            throw new \moodle_exception('error:noattendancecheckpoint', 'confcheckin');
        }
        $result = scan_service::scan($cm, $confcheckin, (int) $checkpoint->id, $qrtoken, $scannedby);
        if ($result['outcome'] === 'wrongevent') {
            throw new \moodle_exception('error:qrtokenwrongevent', 'confcheckin');
        }
        if (!in_array($result['outcome'], ['admitted', 'repeat'], true)) {
            throw new \moodle_exception('error:invalidqrtoken', 'confcheckin');
        }
        $scan = $DB->get_record('confcheckin_scan', ['id' => $result['scanid']], '*', MUST_EXIST);
        $ticket = $DB->get_record('confcheckin_ticket', ['id' => $scan->ticketid], '*', MUST_EXIST);
        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $ticket->tickettypeid]);

        return [
            'ticketid'         => (int) $ticket->id,
            'fullname'         => $result['name'],
            'tickettype'       => $tickettype ? format_string($tickettype->name) : '',
            'alreadycheckedin' => $result['outcome'] === 'repeat',
        ];
    }

    /**
     * Whether a ticket's holder attended in person -- gates certificate downloads
     * (badge.php/badges.php).
     *
     * @param int $ticketid The confcheckin_ticket id
     * @return bool
     */
    public static function has_checked_in(int $ticketid): bool {
        global $DB;

        $ticket = $DB->get_record('confcheckin_ticket', ['id' => $ticketid], 'id, confcheckin, userid');
        return $ticket && scan_service::has_attended((int) $ticket->confcheckin, (int) $ticket->userid);
    }

    /**
     * Records or removes the attendance of a ticket's holder by hand (the tickets and check-in report's
     * toggle, for someone without their badge to hand, or to undo a mistaken scan). Idempotent
     * both ways.
     *
     * @param int $ticketid The confcheckin_ticket id, already bound to the caller's instance
     * @param bool $checkedin The desired state
     * @param int $scannedby The user id performing this action
     * @return void
     */
    public static function set_checkin(int $ticketid, bool $checkedin, int $scannedby): void {
        global $DB;

        $ticket = $DB->get_record('confcheckin_ticket', ['id' => $ticketid], 'id, confcheckin, userid', MUST_EXIST);
        scan_service::set_attendance((int) $ticket->confcheckin, (int) $ticket->userid, $checkedin, $scannedby);
    }

    /**
     * Returns every confcheckin_ticket row for an instance, decorated with its ticket type name
     * and its holder's attendance time -- the data report.php needs, keyed by userid.
     *
     * A user may hold more than one ticket for the same instance (Participant and Reception),
     * so each value is an array of ticket rows, never a single one.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return array<int, \stdClass[]> Ticket rows (each with 'tickettypename' and
     *     'checkedintime', the holder's first attendance, null if they have not attended), keyed by userid
     */
    public static function get_tickets_by_user(int $confcheckinid): array {
        global $DB;

        $sql = "SELECT t.id, t.userid, t.tickettypeid, t.origin, t.timecreated, tt.name AS tickettypename
                  FROM {confcheckin_ticket} t
                  JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
                 WHERE t.confcheckin = :confcheckin
              ORDER BY t.userid, tt.sortorder, tt.name, t.id";
        $records = $DB->get_records_sql($sql, ['confcheckin' => $confcheckinid]);
        $attended = scan_service::attendance_times($confcheckinid);

        $byuser = [];
        foreach ($records as $record) {
            $record->checkedintime = $attended[(int) $record->userid] ?? null;
            $byuser[(int) $record->userid][] = $record;
        }

        return $byuser;
    }
}
