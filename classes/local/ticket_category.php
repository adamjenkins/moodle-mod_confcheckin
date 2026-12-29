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
 * Ticket categories: the kinds of ticket in an activity, such as Conference, Banquet or Workshop, and how
 * many tickets of each kind one person can have (owner, 2026-12-29: "You can only ever have one of each
 * style, and have the limits be able to be configured as well").
 *
 * The limit counts every ticket in the category, whatever its type and however the person got it. Only a
 * payment that was already under way is delivered anyway: the money has been taken, so the person gets the
 * ticket, and the report lists who is over a limit. A type without a category has only its own limit.
 *
 * Every activity has one built-in category, Conference: its tickets check people in to the conference. An
 * empty name means the built-in name, in the reader's language.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticket_category {
    /**
     * The id of an activity's built-in Conference category, made now if it is missing.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return int
     */
    public static function conference_id(int $confcheckinid): int {
        global $DB;
        $ids = $DB->get_fieldset_select('confcheckin_category', 'id', 'confcheckin = ? AND isconference = 1', [$confcheckinid]);
        return (int) ($ids[0] ?? $DB->insert_record('confcheckin_category', (object) [
            'confcheckin' => $confcheckinid, 'name' => '', 'maxperuser' => 1, 'isconference' => 1,
        ]));
    }

    /**
     * An activity's categories, Conference first.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return \stdClass[] The confcheckin_category records, keyed by id
     */
    public static function get_all(int $confcheckinid): array {
        global $DB;
        return $DB->get_records('confcheckin_category', ['confcheckin' => $confcheckinid], 'isconference DESC, id ASC');
    }

    /**
     * The categories to choose from for a ticket type.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return string[] Category id => name, with 0 for none
     */
    public static function options(int $confcheckinid): array {
        return [0 => get_string('none')] + array_map([self::class, 'name'], self::get_all($confcheckinid));
    }

    /**
     * A category's name.
     *
     * @param \stdClass $category The confcheckin_category record
     * @param bool $escape Whether it goes into HTML; false for text a script shows
     * @return string
     */
    public static function name(\stdClass $category, bool $escape = true): string {
        return (string) $category->name === ''
            ? get_string('categoryconference', 'confcheckin')
            : format_string($category->name, true, ['escape' => $escape]);
    }

    /**
     * Loads a category of this activity.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $categoryid The id from the request
     * @return \stdClass
     * @throws \moodle_exception for a category of another activity
     */
    public static function require_in_instance(int $confcheckinid, int $categoryid): \stdClass {
        global $DB;
        $category = $DB->get_record('confcheckin_category', ['id' => $categoryid, 'confcheckin' => $confcheckinid]);
        if (!$category) {
            throw new \moodle_exception('error:invalidcategory', 'confcheckin');
        }
        return $category;
    }

    /**
     * Adds or changes a category. Automatic tickets that the old limit held back are issued.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $categoryid The category to change, or 0 to add one
     * @param string $name Its name
     * @param int|null $maxperuser How many tickets of the category one person can have; null for no limit
     * @return int The category id
     */
    public static function save(int $confcheckinid, int $categoryid, string $name, ?int $maxperuser): int {
        global $DB;
        $name = trim($name);
        if (!$categoryid) {
            return (int) $DB->insert_record('confcheckin_category', (object) [
                'confcheckin' => $confcheckinid, 'name' => $name, 'maxperuser' => $maxperuser, 'isconference' => 0,
            ]);
        }
        $category = self::require_in_instance($confcheckinid, $categoryid);
        if ($category->isconference && $name === get_string('categoryconference', 'confcheckin')) {
            // Not renamed: it stays in each reader's language.
            $name = '';
        }
        $skipped = self::skipped_grants($confcheckinid);
        $DB->update_record('confcheckin_category', (object) [
            'id' => $category->id, 'name' => $name, 'maxperuser' => $maxperuser,
        ]);
        self::release($confcheckinid, $skipped);
        return (int) $category->id;
    }

    /**
     * Deletes a category. Its ticket types stay, without one, and automatic tickets it held back are issued.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $categoryid The id from the request
     * @return void
     * @throws \moodle_exception for the built-in category or one of another activity
     */
    public static function delete(int $confcheckinid, int $categoryid): void {
        global $DB;
        $category = self::require_in_instance($confcheckinid, $categoryid);
        if ($category->isconference) {
            throw new \moodle_exception('error:conferencecategory', 'confcheckin');
        }
        $skipped = self::skipped_grants($confcheckinid);
        $DB->set_field('confcheckin_tickettype', 'categoryid', null, ['categoryid' => $category->id]);
        $DB->delete_records('confcheckin_category', ['id' => $category->id]);
        self::release($confcheckinid, $skipped);
    }

    /**
     * Puts a ticket type in a category. Automatic tickets that its old category held back are issued.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $tickettypeid The ticket type id from the request
     * @param int $categoryid The category id from the request, or 0 for none
     * @return void
     * @throws \moodle_exception for a type or category of another activity
     */
    public static function set_type(int $confcheckinid, int $tickettypeid, int $categoryid): void {
        global $DB;
        $tickettype = instance_helper::require_tickettype_in_instance($confcheckinid, $tickettypeid);
        $skipped = self::skipped_grants($confcheckinid);
        $DB->update_record('confcheckin_tickettype', (object) [
            'id'           => $tickettype->id,
            'categoryid'   => $categoryid ? self::require_in_instance($confcheckinid, $categoryid)->id : null,
            'timemodified' => time(),
        ]);
        self::release($confcheckinid, $skipped);
    }

    /**
     * The ids of an activity's conference ticket types.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return int[]
     */
    public static function conference_type_ids(int $confcheckinid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'confcheckin_tickettype',
            'id',
            'confcheckin = ? AND categoryid IN (SELECT id FROM {confcheckin_category} WHERE isconference = 1)',
            [$confcheckinid]
        ));
    }

    /**
     * The tickets that people hold in an activity's categories, earliest first.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid Only this person's, or everyone's
     * @return array<int, array<int, \stdClass[]>> user id => category id => tickets (id, userid,
     *     tickettypeid, categoryid, typename)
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
            "SELECT t.id, t.userid, t.tickettypeid, tt.categoryid, tt.name AS typename
               FROM {confcheckin_ticket} t
               JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid AND tt.categoryid IS NOT NULL
              WHERE t.confcheckin = :confcheckin $where
           ORDER BY t.id",
            $params
        );
        $held = [];
        foreach ($tickets as $ticket) {
            $held[(int) $ticket->userid][(int) $ticket->categoryid][] = $ticket;
        }
        return $held;
    }

    /**
     * What stops a person getting a ticket of this type: as many tickets as its category allows.
     *
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @param int $userid The person
     * @return \stdClass|null category (the record), count, typename of the first ticket they hold, and ticketids
     *     and typeids of them all; null when nothing stops them
     */
    public static function blocking(\stdClass $tickettype, int $userid): ?\stdClass {
        global $DB;
        if (empty($tickettype->categoryid)) {
            return null;
        }
        $category = $DB->get_record('confcheckin_category', ['id' => $tickettype->categoryid]);
        if (!$category || $category->maxperuser === null) {
            return null;
        }
        $tickets = self::held((int) $tickettype->confcheckin, $userid)[$userid][(int) $category->id] ?? [];
        if (count($tickets) < (int) $category->maxperuser) {
            return null;
        }
        return (object) [
            'category'  => $category,
            'count'     => count($tickets),
            'typename'  => $tickets[0]->typename,
            'ticketids' => array_map(static fn(\stdClass $ticket): int => (int) $ticket->id, $tickets),
            'typeids'   => array_map(static fn(\stdClass $ticket): int => (int) $ticket->tickettypeid, $tickets),
        ];
    }

    /**
     * The string that tells the person themselves why they cannot have another ticket.
     *
     * @param \stdClass $held What blocking() returned
     * @return array{0: string, 1: \stdClass} The string's key in this plugin, and its values
     */
    public static function refusal(\stdClass $held): array {
        $limit = (int) $held->category->maxperuser;
        $key = match (true) {
            $limit > 1 => 'error:hascategorytickets',
            (bool) $held->category->isconference => 'error:hasconferenceticket',
            default => 'error:hascategoryticket',
        };
        return [$key, (object) [
            'category' => self::name($held->category),
            'ticket'   => format_string($held->typename),
            'count'    => $held->count,
        ]];
    }

    /**
     * What someone with all the tickets a category allows reads in place of its ticket types: the ticket they
     * have, what it is good for, and the ones they do not need because of it (owner, 2026-12-29).
     *
     * @param \stdClass $held What blocking() returned
     * @param string[] $others The formatted names of the category's other types on offer
     * @param string $link The link that shows the ticket
     * @return string HTML
     */
    public static function covered_message(\stdClass $held, array $others, string $link = ''): string {
        [$key, $a] = self::refusal($held);
        $kind = ['error:hascategorytickets' => 'many', 'error:hasconferenceticket' => 'conference'][$key] ?? '';
        $lines = [\html_writer::tag('strong', get_string('covered' . $kind, 'confcheckin', $a)) . ' ' . $link];
        if ($others) {
            $lines[] = get_string($kind === 'many' ? 'coveredothersmany' : 'coveredothers', 'confcheckin', implode(', ', $others));
        }
        $lines[] = get_string('coveredwrong', 'confcheckin');
        return implode('<br>', $lines);
    }

    /**
     * The heading that tells whoever scans a badge why the person cannot have another ticket, as plain text.
     *
     * @param \stdClass $held What blocking() returned
     * @return string
     */
    public static function scan_title(\stdClass $held): string {
        return get_string(
            (int) $held->category->maxperuser > 1 ? 'scan:hascategorytickets' : 'scan:hascategoryticket',
            'confcheckin',
            self::name($held->category, false)
        );
    }

    /**
     * The people with more tickets in some category than it allows: paid twice, or got them before the limit.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return int[] User ids
     */
    public static function over_limit(int $confcheckinid): array {
        $categories = self::get_all($confcheckinid);
        $over = [];
        foreach (self::held($confcheckinid) as $userid => $bycategory) {
            foreach ($bycategory as $categoryid => $tickets) {
                $limit = $categories[$categoryid]->maxperuser ?? null;
                if ($limit !== null && count($tickets) > (int) $limit) {
                    $over[] = $userid;
                    break;
                }
            }
        }
        return $over;
    }

    /**
     * The people whose auto-granted ticket was not issued because they have as many tickets as its category
     * allows: in one of the type's groups, or enrolled by one of its methods, without a ticket of the type.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid Only this person, or everyone
     * @return \stdClass[] Each userid, tickettypeid, categoryid, typename (not issued) and heldname
     */
    public static function skipped_grants(int $confcheckinid, ?int $userid = null): array {
        global $DB;
        $types = $DB->get_records_sql(
            'SELECT tt.*, c.maxperuser AS categorymax
               FROM {confcheckin_tickettype} tt
               JOIN {confcheckin_category} c ON c.id = tt.categoryid AND c.maxperuser IS NOT NULL
              WHERE tt.confcheckin = ? AND tt.issuable = 1
                    AND tt.id IN (SELECT tickettypeid FROM {confcheckin_autogrant})
           ORDER BY tt.sortorder, tt.id',
            [$confcheckinid]
        );
        $held = $types ? self::held($confcheckinid, $userid) : [];
        if (!$held) {
            return [];
        }
        $skipped = [];
        foreach ($types as $type) {
            foreach (autogrant::user_ids((int) $type->id) as $memberid) {
                $tickets = $held[$memberid][(int) $type->categoryid] ?? [];
                if (
                    count($tickets) < (int) $type->categorymax
                        || in_array((int) $type->id, array_map(fn($t) => (int) $t->tickettypeid, $tickets), true)
                ) {
                    continue;
                }
                $skipped[] = (object) [
                    'userid'       => $memberid,
                    'tickettypeid' => (int) $type->id,
                    'categoryid'   => (int) $type->categoryid,
                    'typename'     => $type->name,
                    'heldname'     => implode(', ', array_unique(array_column($tickets, 'typename'))),
                ];
            }
        }
        return $skipped;
    }

    /**
     * Takes back a ticket for an organiser. If it was what kept the person from an auto-granted
     * ticket, they get that one now.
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
     * ticket revoked, a type deleted or moved, or a category's limit changed. Whoever still has as many tickets as
     * the category allows, or has left the groups and methods of the type, gets none.
     *
     * @param int $confcheckinid The activity
     * @param \stdClass[] $skipped skipped_grants() from before the change
     * @param int $missed Set to how many were not issued because the type is sold out
     * @return \stdClass[] The tickets issued
     */
    public static function issue_held_back(int $confcheckinid, array $skipped, int &$missed = 0): array {
        $issued = [];
        $missed = 0;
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
                $missed++;
            }
        }
        return array_values(array_filter($issued));
    }

    /**
     * As issue_held_back(), after a change that can affect many people: tells the organiser on the next page
     * how many automatic tickets it issued, and how many people got none because the type is sold out.
     *
     * @param int $confcheckinid The activity
     * @param \stdClass[] $skipped skipped_grants() from before the change
     * @return void
     */
    public static function release(int $confcheckinid, array $skipped): void {
        $missed = 0;
        $issued = count(self::issue_held_back($confcheckinid, $skipped, $missed));
        if ($issued) {
            \core\notification::info(get_string('heldbackissued', 'confcheckin', $issued));
        }
        if ($missed) {
            \core\notification::warning(get_string('heldbackmissed', 'confcheckin', $missed));
        }
    }

    /**
     * How many automatic tickets a category's limit holds back now. Moving a type out of the category, or
     * deleting the category, can issue them.
     *
     * @param int $confcheckinid The activity
     * @param int $categoryid The category, or 0 for none
     * @return int
     */
    public static function count_held_back(int $confcheckinid, int $categoryid): int {
        return count(array_filter(self::skipped_grants($confcheckinid), fn($grant) => $grant->categoryid === $categoryid));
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
