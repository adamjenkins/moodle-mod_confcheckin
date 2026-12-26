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
 * Sponsors' guest tickets (owner, 2026-12-15: "when the sponsor opens it and scans their guest's
 * QR code, then that gives the sponsor guest ticket to that member"). The API a later
 * sponsor-facing plugin calls: grant() and undo() check the right themselves (capability
 * mod/confcheckin:grantsponsorticket, and being on the sponsor's staff or managing ticket
 * types), bind the sponsor and the pass to the activity, and answer about one person only.
 *
 * Hard rule (owner, 2026-12-15: "we don't give lists to sponsors, ever"): nothing here, and no
 * page or web service sponsor staff can reach, lists attendees or grants. After a scan they see
 * the name of the person in front of them and the result. A grant can be undone by the sponsor's
 * staff within UNDO_SECONDS (from the result, or by scanning the same person again) until the guest
 * has been let in with the ticket, because undoing removes that entry too; by an organiser at any
 * time, after a warning when the guest is in (owner, 2026-12-24: "let only an organizer undo a
 * ticket once the guest is in"). Organisers see every grant on sponsors.php.
 *
 * Group mode does not apply to grant() and undo() (owner, 2026-12-24: "obey groups everywhere
 * except for sponsors"): a sponsor's guest may be in any group, and staff see only the person in
 * front of them. The organisers' list and undo on sponsors.php do obey groups
 * (guest_ticket_for_organiser()).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sponsor_grant {
    /** @var int How long sponsor staff may undo a grant (owner: "within 30 minutes"). */
    public const UNDO_SECONDS = 30 * MINSECS;

    /**
     * A sponsor of this activity.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $sponsorid The sponsor id from the request
     * @return \stdClass
     * @throws \moodle_exception error:invalidsponsor for an id of another activity, or none
     */
    public static function get_in_instance(int $confcheckinid, int $sponsorid): \stdClass {
        global $DB;
        $sponsor = $DB->get_record('confcheckin_sponsor', ['id' => $sponsorid, 'confcheckin' => $confcheckinid]);
        if (!$sponsor) {
            throw new \moodle_exception('error:invalidsponsor', 'confcheckin');
        }
        return $sponsor;
    }

    /**
     * Whether a user may give this sponsor's guest tickets: the capability, and on the sponsor's
     * staff or managing ticket types (an organiser).
     *
     * @param \context_module $context The activity context
     * @param \stdClass $sponsor The sponsor
     * @param int $userid The user
     * @return bool
     */
    public static function can_grant(\context_module $context, \stdClass $sponsor, int $userid): bool {
        global $DB;
        if (!has_capability('mod/confcheckin:grantsponsorticket', $context, $userid)) {
            return false;
        }
        return self::is_organiser($context, $userid)
            || $DB->record_exists('confcheckin_sponsor_staff', ['sponsorid' => $sponsor->id, 'userid' => $userid]);
    }

    /**
     * The sponsors of an activity a user may give tickets for (their names only, for the page's
     * chooser).
     *
     * @param \context_module $context The activity context
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The user
     * @return \stdClass[] Keyed by id
     */
    public static function sponsors_for(\context_module $context, int $confcheckinid, int $userid): array {
        global $DB;
        $sponsors = $DB->get_records('confcheckin_sponsor', ['confcheckin' => $confcheckinid], 'name, id');
        return array_filter($sponsors, fn($sponsor) => self::can_grant($context, $sponsor, $userid));
    }

    /**
     * A guest ticket an organiser may take back on the Sponsors page: of this activity, given by a
     * sponsor, and held by someone in the organiser's groups (the rule the page's list applies).
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \context_module $context The activity context, where the caller checked the capability
     * @param int $confcheckinid The activity
     * @param int $ticketid The ticket id from the request
     * @param int $by The organiser
     * @return \stdClass The ticket
     * @throws \moodle_exception error:invalidticket for any other ticket
     */
    public static function guest_ticket_for_organiser(
        $cm,
        \context_module $context,
        int $confcheckinid,
        int $ticketid,
        int $by
    ): \stdClass {
        global $DB;
        $ticket = $DB->get_record_select(
            'confcheckin_ticket',
            'id = ? AND confcheckin = ? AND sponsorid IS NOT NULL',
            [$ticketid, $confcheckinid]
        );
        if (!$ticket || !instance_helper::can_access_holder($cm, $context, (int) $ticket->userid, $by)) {
            throw new \moodle_exception('error:invalidticket', 'confcheckin');
        }
        return $ticket;
    }

    /**
     * The people who can be put on a sponsor's staff: the course's enrolled users, by name, each
     * escaped for the form's autocomplete (formslib prints option texts as HTML).
     *
     * @param int $courseid The course
     * @return string[] userid => escaped full name
     */
    public static function staff_options(int $courseid): array {
        return array_map(
            fn($user) => s(fullname($user)),
            get_enrolled_users(\context_course::instance($courseid), '', 0, 'u.*', 'u.lastname, u.firstname')
        );
    }

    /**
     * Gives the sponsor's guest ticket to the person whose pass was scanned.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $confcheckin The activity
     * @param int $sponsorid The sponsor, bound to the activity here
     * @param string $token The scanned pass token
     * @param int $by The sponsor's staff member (or an organiser)
     * @return array The result: outcome, colour, title, name, detail, canundo
     */
    public static function grant($cm, \stdClass $confcheckin, int $sponsorid, string $token, int $by): array {
        global $DB;

        [$context, $sponsor, $tickettype] = self::require_access($cm, $confcheckin, $sponsorid, $by);
        try {
            $pass = pass_service::find_for_instance((int) $confcheckin->id, $token);
        } catch (\moodle_exception $e) {
            $outcome = $e->errorcode === 'error:qrtokenwrongevent' ? 'wrongevent' : 'unknown';
            return self::result($outcome, get_string('scan:' . $outcome, 'confcheckin'));
        }
        $user = \core_user::get_user((int) $pass->userid);
        $name = $user ? fullname($user) : '';
        $typename = format_string($tickettype->name, true, ['context' => $context, 'escape' => false]);

        // One grant at a time per sponsor, and every check made under the lock, so two phones
        // scanning the same guest give one ticket and cannot overrun the allowance.
        $lock = self::lock($sponsor);
        try {
            $existing = self::guest_ticket($sponsor, (int) $pass->userid);
            if ($existing) {
                return self::result(
                    'already',
                    get_string('sponsor:already', 'confcheckin', $typename),
                    $name,
                    '',
                    self::may_undo($context, $existing, $by)
                );
            }
            if ($DB->record_exists('confcheckin_ticket', ['tickettypeid' => $tickettype->id, 'userid' => $pass->userid])) {
                return self::result('hasticket', get_string('sponsor:hasticket', 'confcheckin', $typename), $name);
            }
            if (empty($tickettype->issuable)) {
                return self::result('notissuable', get_string('error:notissuable', 'confcheckin'), $name);
            }
            $held = conference_ticket::blocking($tickettype, (int) $pass->userid);
            if ($held) {
                $heldname = format_string($held->typename, true, ['context' => $context, 'escape' => false]);
                return self::result(
                    'hasconference',
                    get_string('scan:hasconference', 'confcheckin'),
                    $name,
                    get_string('scan:holds', 'confcheckin', $heldname)
                );
            }
            $given = $DB->count_records('confcheckin_ticket', ['sponsorid' => $sponsor->id]);
            if ($sponsor->allowance !== null && $given >= (int) $sponsor->allowance) {
                return self::result('allowanceused', get_string('sponsor:allowanceused', 'confcheckin'), $name);
            }
            ticket_service::issue_special_ticket(
                (int) $confcheckin->id,
                (int) $tickettype->id,
                (int) $pass->userid,
                'sponsor',
                ['sponsorid' => (int) $sponsor->id, 'grantedby' => $by]
            );
        } finally {
            $lock->release();
        }
        return self::result('granted', get_string('sponsor:granted', 'confcheckin', $typename), $name, '', true);
    }

    /**
     * Takes back the sponsor's guest ticket of the person whose pass was scanned: sponsor staff
     * within UNDO_SECONDS of the grant and only while the guest has not been let in with it, an
     * organiser at any time. When the guest is in, the organiser first gets the outcome
     * "confirmundo", a warning that the entry goes too, and undoes by calling again confirmed.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $confcheckin The activity
     * @param int $sponsorid The sponsor, bound to the activity here
     * @param string $token The scanned pass token
     * @param int $by The sponsor's staff member (or an organiser)
     * @param bool $confirmed Whether an organiser has seen the warning that the entry goes too
     * @return array The result, as grant()
     */
    public static function undo(
        $cm,
        \stdClass $confcheckin,
        int $sponsorid,
        string $token,
        int $by,
        bool $confirmed = false
    ): array {
        [$context, $sponsor] = self::require_access($cm, $confcheckin, $sponsorid, $by);
        try {
            $pass = pass_service::find_for_instance((int) $confcheckin->id, $token);
        } catch (\moodle_exception $e) {
            return self::result('unknown', get_string('scan:unknown', 'confcheckin'));
        }
        $user = \core_user::get_user((int) $pass->userid);
        $name = $user ? fullname($user) : '';
        $lock = self::lock($sponsor);
        try {
            $ticket = self::guest_ticket($sponsor, (int) $pass->userid);
            if (!$ticket) {
                return self::result('nothingtoundo', get_string('sponsor:nothingtoundo', 'confcheckin'), $name);
            }
            $isin = self::let_in_with((int) $ticket->id);
            if ($isin && !self::is_organiser($context, $by)) {
                return self::result('alreadyin', get_string('sponsor:alreadyin', 'confcheckin'), $name);
            }
            if ($isin && !$confirmed) {
                return self::result(
                    'confirmundo',
                    get_string('sponsor:confirmundo', 'confcheckin'),
                    $name,
                    get_string('sponsor:confirmundodetail', 'confcheckin'),
                    true
                );
            }
            if (!self::may_undo($context, $ticket, $by)) {
                return self::result('toolate', get_string('sponsor:toolate', 'confcheckin'), $name);
            }
            $issued = conference_ticket::revoke($ticket);
        } finally {
            $lock->release();
        }
        return self::result(
            'undone',
            get_string('sponsor:undone', 'confcheckin'),
            $name,
            conference_ticket::granted_message($issued)
        );
    }

    /**
     * Whether someone has been let in with a ticket: an admission at any checkpoint, or a check-in
     * recorded before checkpoints. Undoing the ticket deletes these.
     *
     * @param int $ticketid The ticket
     * @return bool
     */
    public static function let_in_with(int $ticketid): bool {
        global $DB;
        return $DB->record_exists('confcheckin_scan', ['ticketid' => $ticketid, 'outcome' => 'admitted'])
            || $DB->record_exists('confcheckin_checkin', ['ticketid' => $ticketid]);
    }

    /**
     * Takes the sponsor's lock, held while its guest tickets are checked and changed.
     *
     * @param \stdClass $sponsor The sponsor
     * @return \core\lock\lock The lock, for the caller to release
     * @throws \moodle_exception error:sponsorbusy when it stays taken
     */
    protected static function lock(\stdClass $sponsor): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_confcheckin')->get_lock('sponsor_' . $sponsor->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error:sponsorbusy', 'confcheckin');
        }
        return $lock;
    }

    /**
     * Checks the right to act for a sponsor, and binds it to the activity.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \stdClass $confcheckin The activity
     * @param int $sponsorid The sponsor id from the request
     * @param int $by The user
     * @return array [context, sponsor, its ticket type]
     * @throws \moodle_exception error:invalidsponsor, error:notsponsorstaff, or the capability
     */
    protected static function require_access($cm, \stdClass $confcheckin, int $sponsorid, int $by): array {
        global $DB;
        $context = \context_module::instance($cm->id);
        require_capability('mod/confcheckin:grantsponsorticket', $context, $by);
        $sponsor = self::get_in_instance((int) $confcheckin->id, $sponsorid);
        if (!self::can_grant($context, $sponsor, $by)) {
            throw new \moodle_exception('error:notsponsorstaff', 'confcheckin');
        }
        $tickettype = $DB->get_record(
            'confcheckin_tickettype',
            ['id' => $sponsor->tickettypeid, 'confcheckin' => $confcheckin->id],
            '*',
            MUST_EXIST
        );
        return [$context, $sponsor, $tickettype];
    }

    /**
     * The person's guest ticket from this sponsor, if any.
     *
     * @param \stdClass $sponsor The sponsor
     * @param int $userid The person
     * @return \stdClass|null
     */
    protected static function guest_ticket(\stdClass $sponsor, int $userid): ?\stdClass {
        global $DB;
        $tickets = $DB->get_records('confcheckin_ticket', ['sponsorid' => $sponsor->id, 'userid' => $userid], 'id', '*', 0, 1);
        return $tickets ? reset($tickets) : null;
    }

    /**
     * Whether a user may undo a grant now: an organiser always, sponsor staff within the window
     * and only while nobody has been let in with the ticket.
     *
     * @param \context_module $context The activity context
     * @param \stdClass $ticket The guest ticket
     * @param int $userid The user
     * @return bool
     */
    protected static function may_undo(\context_module $context, \stdClass $ticket, int $userid): bool {
        return self::is_organiser($context, $userid)
            || ((int) $ticket->timecreated >= time() - self::UNDO_SECONDS && !self::let_in_with((int) $ticket->id));
    }

    /**
     * Whether a user manages the activity's ticket types (and so its sponsors).
     *
     * @param \context_module $context The activity context
     * @param int $userid The user
     * @return bool
     */
    protected static function is_organiser(\context_module $context, int $userid): bool {
        return has_capability('mod/confcheckin:managetickettypes', $context, $userid);
    }

    /**
     * A result about one person: never a list.
     *
     * @param string $outcome granted, already, hasticket, allowanceused, undone, nothingtoundo,
     *     toolate, alreadyin, confirmundo, unknown or wrongevent
     * @param string $title The big line
     * @param string $name The person's name, or ''
     * @param string $detail A smaller line, or ''
     * @param bool $canundo Whether an Undo is offered
     * @return array
     */
    protected static function result(
        string $outcome,
        string $title,
        string $name = '',
        string $detail = '',
        bool $canundo = false
    ): array {
        $colours = [
            'granted'       => 'green',
            'undone'        => 'green',
            'already'       => 'amber',
            'hasticket'     => 'amber',
            'hasconference' => 'amber',
            'nothingtoundo' => 'amber',
            'confirmundo'   => 'amber',
        ];
        return [
            'outcome' => $outcome,
            'colour'  => $colours[$outcome] ?? 'red',
            'title'   => $title,
            'name'    => $name,
            'detail'  => $detail,
            'canundo' => $canundo,
        ];
    }
}
