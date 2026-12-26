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
 * The checkpoint report (owner, 2026-12-15: "We want to find out who actually showed up for the
 * party"): for one checkpoint, who came in, who holds a ticket that admits there but has not
 * come in, and who was turned away. Rows are plain values, for the page's sortable tables and
 * for the download alike.
 *
 * Only organisers see it (mod/confcheckin:viewreport). In separate groups a viewer without
 * moodle/site:accessallgroups sees only the people of their groups
 * (instance_helper::can_access_holder()), and of the scans that matched no one only their own: a
 * badge from outside the scanner's groups is logged that way too, so another group's refusals
 * would show here (2026-12-24). Everyone else sees every such scan.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkpoint_report {
    /** @var string[] The report's tabs. */
    public const TABS = ['admitted', 'notyet', 'turnedaway'];

    /** @var string[] Outcomes of a person turned away. */
    public const TURNED_AWAY = ['noticket', 'unknown', 'wrongevent'];

    /** @var \cm_info|\stdClass */
    protected $cm;

    /** @var \context_module */
    protected \context_module $context;

    /** @var \stdClass The checkpoint. */
    protected \stdClass $checkpoint;

    /** @var int The viewer. */
    protected int $viewerid;

    /** @var \stdClass[] Users met so far, by id. */
    protected array $users = [];

    /**
     * Sets up the report of one checkpoint, bound to the activity by the caller.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $checkpoint A checkpoint of that activity
     * @param int $viewerid The viewer
     */
    public function __construct($cm, \stdClass $checkpoint, int $viewerid) {
        $this->cm = $cm;
        $this->context = \context_module::instance($cm->id);
        $this->checkpoint = $checkpoint;
        $this->viewerid = $viewerid;
    }

    /**
     * The column headers of a tab, in order.
     *
     * @param string $tab One of TABS
     * @return string[] Column => header
     */
    public static function columns(string $tab): array {
        return match ($tab) {
            'admitted' => [
                'fullname'  => get_string('fullname'),
                'admission' => get_string('report:admission', 'confcheckin'),
                'note'      => get_string('report:note', 'confcheckin'),
                'time'      => get_string('report:time', 'confcheckin'),
                'scannedby' => get_string('report:scannedby', 'confcheckin'),
            ],
            'notyet' => [
                'fullname' => get_string('fullname'),
                'tickets'  => get_string('report:admittingtickets', 'confcheckin'),
            ],
            'turnedaway' => [
                'time'      => get_string('report:time', 'confcheckin'),
                'fullname'  => get_string('fullname'),
                'reason'    => get_string('report:reason', 'confcheckin'),
                'scannedby' => get_string('report:scannedby', 'confcheckin'),
                'latercame' => get_string('report:latercame', 'confcheckin'),
            ],
        };
    }

    /**
     * How many people each checkpoint of an activity has admitted, for the Checkpoints page: only
     * the people the viewer can reach (the group rule), as in the report the count links to.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param int $confcheckinid The confcheckin instance id
     * @param int $viewerid The viewer
     * @return int[] Checkpoint id => people; a checkpoint with none is left out
     */
    public static function admitted_counts($cm, int $confcheckinid, int $viewerid): array {
        global $DB;
        $groupids = instance_helper::restricted_group_ids($cm, \context_module::instance($cm->id), $viewerid);
        $memberids = [];
        foreach ($groupids ?? [] as $groupid) {
            $memberids += groups_get_members($groupid, 'u.id');
        }
        $admissions = $DB->get_recordset_sql(
            "SELECT DISTINCT checkpointid, userid
               FROM {confcheckin_scan}
              WHERE confcheckin = ? AND outcome = 'admitted' AND userid > 0",
            [$confcheckinid]
        );
        $counts = [];
        foreach ($admissions as $admission) {
            if ($groupids === null || isset($memberids[(int) $admission->userid])) {
                $counts[(int) $admission->checkpointid] = ($counts[(int) $admission->checkpointid] ?? 0) + 1;
            }
        }
        $admissions->close();
        return $counts;
    }

    /**
     * The rows of a tab. Each row: 'userid' (0 for none), 'user' (record or null), 'cells'
     * (column => plain text) and 'sort' (column => raw value, for times and yes/no).
     *
     * @param string $tab One of TABS
     * @return array[]
     */
    public function rows(string $tab): array {
        return match ($tab) {
            'admitted'   => $this->admitted(),
            'notyet'     => $this->notyet(),
            'turnedaway' => $this->turnedaway(),
        };
    }

    /**
     * The day the "not yet" tab is about: today at a daily checkpoint, else any day.
     *
     * @return int|null YYYYMMDD, or null
     */
    protected function day(): ?int {
        return $this->checkpoint->mode === 'daily' ? scan_service::day(time()) : null;
    }

    /**
     * Everyone who came in here: one row per admission or walk-in.
     *
     * @return array[]
     */
    protected function admitted(): array {
        global $DB;
        $scans = $DB->get_records_sql(
            "SELECT s.*, t.origin, t.note, tt.name AS typename
               FROM {confcheckin_scan} s
          LEFT JOIN {confcheckin_ticket} t ON t.id = s.ticketid
          LEFT JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
              WHERE s.checkpointid = :checkpointid AND s.userid > 0 AND s.outcome IN ('admitted', 'walkin')
           ORDER BY s.timecreated, s.id",
            ['checkpointid' => $this->checkpoint->id]
        );
        $rows = [];
        foreach ($scans as $scan) {
            if (!$this->can_see((int) $scan->userid)) {
                continue;
            }
            if ($scan->outcome === 'walkin') {
                $admission = get_string('report:walkin', 'confcheckin');
            } else {
                $admission = $this->text($scan->typename ?? '');
                if (($scan->origin ?? '') === 'door') {
                    $admission .= ' (' . get_string('origin:door', 'confcheckin') . ')';
                }
            }
            $rows[] = $this->row((int) $scan->userid, [
                'admission' => $admission,
                'note'      => (string) ($scan->note ?? ''),
                'time'      => userdate((int) $scan->timecreated),
                'scannedby' => $this->name((int) $scan->scannedby),
            ], ['time' => (int) $scan->timecreated]);
        }
        return $rows;
    }

    /**
     * Holders of a ticket that admits here who have not come in (today, at a daily checkpoint).
     *
     * @return array[]
     */
    protected function notyet(): array {
        global $DB;
        $params = ['checkpointid' => $this->checkpoint->id];
        $daysql = '';
        if ($this->day() !== null) {
            $daysql = ' AND day = :day';
            $params['day'] = $this->day();
        }
        $entered = array_flip(array_map('intval', $DB->get_fieldset_select(
            'confcheckin_scan',
            'DISTINCT userid',
            "checkpointid = :checkpointid AND outcome IN ('admitted', 'walkin')" . $daysql,
            $params
        )));
        $tickets = $DB->get_records_sql(
            'SELECT t.id, t.userid, t.tickettypeid, tt.name AS typename
               FROM {confcheckin_ticket} t
               JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid
              WHERE t.confcheckin = ?
           ORDER BY tt.sortorder, t.id',
            [$this->checkpoint->confcheckin]
        );
        $admitting = array_flip(checkpoint_service::admitting_type_ids($this->checkpoint));
        $held = [];
        foreach ($tickets as $ticket) {
            $userid = (int) $ticket->userid;
            if (isset($entered[$userid]) || !isset($admitting[(int) $ticket->tickettypeid])) {
                continue;
            }
            $held[$userid][] = $this->text($ticket->typename);
        }
        $rows = [];
        foreach ($held as $userid => $names) {
            if ($this->can_see($userid)) {
                $rows[] = $this->row($userid, ['tickets' => implode(', ', array_unique($names))]);
            }
        }
        return $rows;
    }

    /**
     * Every scan here that turned someone away, and whether they came in afterwards.
     *
     * @return array[]
     */
    protected function turnedaway(): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::TURNED_AWAY, SQL_PARAMS_NAMED);
        $params['checkpointid'] = $this->checkpoint->id;
        $scans = $DB->get_records_select(
            'confcheckin_scan',
            "checkpointid = :checkpointid AND outcome $insql",
            $params,
            'timecreated, id'
        );
        $firstentry = $DB->get_records_sql_menu(
            "SELECT userid, MIN(timecreated)
               FROM {confcheckin_scan}
              WHERE checkpointid = ? AND userid > 0 AND outcome IN ('admitted', 'walkin')
           GROUP BY userid",
            [$this->checkpoint->id]
        );
        $limited = instance_helper::restricted_group_ids($this->cm, $this->context, $this->viewerid) !== null;
        $rows = [];
        foreach ($scans as $scan) {
            $userid = (int) $scan->userid;
            if ($userid ? !$this->can_see($userid) : ($limited && (int) $scan->scannedby !== $this->viewerid)) {
                continue;
            }
            $later = $userid && isset($firstentry[$userid]) && (int) $firstentry[$userid] >= (int) $scan->timecreated;
            $rows[] = $this->row($userid, [
                'time'      => userdate((int) $scan->timecreated),
                'reason'    => get_string('report:reason:' . $scan->outcome, 'confcheckin'),
                'scannedby' => $this->name((int) $scan->scannedby),
                'latercame' => $userid ? get_string($later ? 'yes' : 'no') : '-',
            ], ['time' => (int) $scan->timecreated, 'latercame' => $userid ? (int) $later : null]);
        }
        return $rows;
    }

    /**
     * Whether the viewer may see this person (the group rule).
     *
     * @param int $userid The person
     * @return bool
     */
    protected function can_see(int $userid): bool {
        return instance_helper::can_access_holder($this->cm, $this->context, $userid, $this->viewerid);
    }

    /**
     * A row for a person, or for no one.
     *
     * @param int $userid The person, or 0
     * @param array $cells The other cells
     * @param array $sort Raw sort values
     * @return array
     */
    protected function row(int $userid, array $cells, array $sort = []): array {
        $user = $userid ? $this->user($userid) : null;
        $cells['fullname'] = $user ? fullname($user) : get_string('report:nobody', 'confcheckin');
        return ['userid' => $userid, 'user' => $user, 'cells' => $cells, 'sort' => $sort];
    }

    /**
     * A user record with the name fields, fetched once.
     *
     * @param int $userid The user
     * @return \stdClass|null
     */
    protected function user(int $userid): ?\stdClass {
        if (!array_key_exists($userid, $this->users)) {
            $this->users[$userid] = \core_user::get_user($userid) ?: null;
        }
        return $this->users[$userid];
    }

    /**
     * A user's full name, or '-'.
     *
     * @param int $userid The user
     * @return string
     */
    protected function name(int $userid): string {
        $user = $userid ? $this->user($userid) : null;
        return $user ? fullname($user) : '-';
    }

    /**
     * One report row as a download record: its cells in the columns' order, each escaped when the
     * chosen format prints cells as HTML (core's HTML and PDF formats do; the cells hold plain
     * text such as names and door notes, and a tag in one would otherwise be markup there, an
     * image fetched by the server in the PDF).
     *
     * @param array $row A row from rows()
     * @param array $columns The columns, as columns()
     * @param bool $supportshtml Whether the format prints cells as HTML
     * @return string[]
     */
    public static function download_record(array $row, array $columns, bool $supportshtml): array {
        $record = [];
        foreach (array_keys($columns) as $column) {
            $cell = (string) ($row['cells'][$column] ?? '');
            $record[] = $supportshtml ? s($cell) : $cell;
        }
        return $record;
    }

    /**
     * A stored name as plain text.
     *
     * @param string $text The stored text
     * @return string
     */
    protected function text(string $text): string {
        return format_string($text, true, ['context' => $this->context, 'escape' => false]);
    }
}
