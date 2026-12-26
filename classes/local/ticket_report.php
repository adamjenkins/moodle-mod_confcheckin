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
 * The data of the "Tickets and check-in" report (report.php): how many tickets of each type were
 * issued and how people got them, and who holds what.
 *
 * It works on the people the page was allowed to load, so the counts and the list always agree,
 * also when the viewer sees only their own groups.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticket_report {
    /** @var int The "No ticket" choice of the ticket type filter. */
    public const NO_TICKET = -1;

    /** @var int The "More than one conference ticket" choice of the ticket type filter. */
    public const SEVERAL = -2;

    /** @var string[] The choices of the check-in filter. */
    public const STATUSES = ['in', 'out'];

    /** @var int The confcheckin instance id. */
    protected int $confcheckinid;

    /** @var \stdClass[] The people of the report, keyed by user id. */
    protected array $users;

    /** @var array<int, \stdClass[]> Their tickets, keyed by user id. */
    protected array $tickets;

    /** @var int[] How many conference tickets each person holds, keyed by user id. */
    protected array $conferencetickets;

    /** @var int[] When each person checked in to the conference, keyed by user id. */
    protected array $attended;

    /**
     * Loads the tickets of the given people.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param \stdClass[] $users The people the viewer may see
     */
    public function __construct(int $confcheckinid, array $users) {
        $this->confcheckinid = $confcheckinid;
        $this->users = [];
        foreach ($users as $user) {
            $this->users[(int) $user->id] = $user;
        }
        $this->tickets = array_intersect_key(checkin_service::get_tickets_by_user($confcheckinid), $this->users);
        $this->conferencetickets = array_map('count', conference_ticket::held($confcheckinid));
        $this->attended = scan_service::attendance_times($confcheckinid);
    }

    /**
     * The tickets of one person.
     *
     * @param int $userid The person
     * @return \stdClass[]
     */
    public function tickets_of(int $userid): array {
        return $this->tickets[$userid] ?? [];
    }

    /**
     * When a person checked in to the conference.
     *
     * @param int $userid The person
     * @return int|null
     */
    public function attended(int $userid): ?int {
        return $this->attended[$userid] ?? null;
    }

    /**
     * The people who match the filters. A ticket type and a way of getting it must match on the
     * same ticket.
     *
     * @param int $tickettypeid A ticket type, NO_TICKET, SEVERAL, or 0 for everyone
     * @param string $origin One of ticket_service::ORIGINS, or ''
     * @param string $status One of STATUSES, or ''
     * @return \stdClass[] Keyed by user id, in the order given
     */
    public function people(int $tickettypeid = 0, string $origin = '', string $status = ''): array {
        return array_filter($this->users, function (\stdClass $user) use ($tickettypeid, $origin, $status): bool {
            $userid = (int) $user->id;
            if ($status !== '' && ($status === 'in') !== isset($this->attended[$userid])) {
                return false;
            }
            $tickets = $this->tickets_of($userid);
            if ($tickettypeid === self::NO_TICKET) {
                return !$tickets && $origin === '';
            }
            if ($tickettypeid === self::SEVERAL) {
                return ($this->conferencetickets[$userid] ?? 0) > 1;
            }
            if (!$tickettypeid && $origin === '') {
                return true;
            }
            foreach ($tickets as $ticket) {
                if (
                    (!$tickettypeid || (int) $ticket->tickettypeid === $tickettypeid)
                        && ($origin === '' || $ticket->origin === $origin)
                ) {
                    return true;
                }
            }
            return false;
        });
    }

    /**
     * How many tickets of each type were issued, by how people got them, and how many of them
     * were used to come in.
     *
     * @return \stdClass[] One per ticket type, in the types' order: id, name, issued, origins
     *     (origin => count), camein
     */
    public function summary(): array {
        global $DB;
        $rows = [];
        $types = $DB->get_records(
            'confcheckin_tickettype',
            ['confcheckin' => $this->confcheckinid],
            'sortorder, id',
            'id, name'
        );
        foreach ($types as $type) {
            $rows[(int) $type->id] = (object) [
                'id'      => (int) $type->id,
                'name'    => $type->name,
                'issued'  => 0,
                'origins' => array_fill_keys(ticket_service::ORIGINS, 0),
                'camein'  => 0,
            ];
        }
        $checkins = scan_service::ticket_checkin_times($this->confcheckinid);
        foreach ($this->tickets as $tickets) {
            foreach ($tickets as $ticket) {
                $row = $rows[(int) $ticket->tickettypeid];
                $row->issued++;
                $row->origins[$ticket->origin] = ($row->origins[$ticket->origin] ?? 0) + 1;
                $row->camein += (int) isset($checkins[(int) $ticket->id]);
            }
        }
        return $rows;
    }
}
