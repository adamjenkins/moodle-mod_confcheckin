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
 * Shared context/capability/instance-scoping helpers for this plugin's entry-point
 * pages (tickettypes.php, promocodes.php, purchase.php, view.php, scan.php).
 *
 * This is the plain-page equivalent of mod_confscheduler's
 * classes/external/scheduler_context_trait.php (that one is written as a trait for
 * classes extending \core_external\external_api; this class is a plain static-method
 * class instead, since it backs whole pages rather than AJAX external functions --
 * see classes/external/record_checkin.php for this plugin's own AJAX-side
 * equivalent, added Phase 4.5). The load-bearing property is the same: every
 * write/read entry point in this project re-derives the cm/context/instance from a
 * cmid and requires the matching capability BEFORE trusting any other
 * caller-supplied id, and every "does this id belong to this instance" lookup below
 * throws the SAME exception/message regardless of whether the id simply doesn't
 * exist or exists but belongs to a different confcheckin instance -- this avoids an
 * enumeration oracle, matching the pattern documented in the coordination repo's
 * RELATIONS.md.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instance_helper {
    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:managetickettypes.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_manage(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:managetickettypes');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:purchase.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_purchase(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:purchase');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:managetemplates.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_managetemplates(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:managetemplates');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:overridereceipt.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_overridereceipt(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:overridereceipt');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:downloadbadges.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_downloadbadges(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:downloadbadges');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:scancheckin.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_scancheckin(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:scancheckin');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:viewreport.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_viewreport(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:viewreport');
    }

    /**
     * Validates login/context/capability for a confcheckin cmid and requires
     * mod/confcheckin:grantsponsorticket (the sponsor page; the staff list is checked there).
     *
     * @param int $cmid The confcheckin course-module id
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    public static function require_grantsponsorticket(int $cmid): array {
        return self::require_capability_chain($cmid, 'mod/confcheckin:grantsponsorticket');
    }

    /**
     * Whether a viewer may see and act on one ticket holder (preflight 1c/7h, 2026-12-05).
     * In separate groups, a viewer without moodle/site:accessallgroups reaches only the
     * holders who share one of their groups in the activity, as in core reports; in any
     * other group mode, and for a viewer with accessallgroups, every holder. The check-in
     * report's toggle, the QR scanner, both reports, the orphaned tickets page and both badge
     * downloads all use this rule. The one exception is a sponsor's guest tickets
     * (sponsor_grant::grant() and undo(); owner, 2026-12-24: "obey groups everywhere except for
     * sponsors").
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \context_module $context The activity's context
     * @param int $holderid The ticket holder
     * @param int $viewerid The user acting
     * @return bool
     */
    public static function can_access_holder($cm, \context_module $context, int $holderid, int $viewerid): bool {
        $groupids = self::restricted_group_ids($cm, $context, $viewerid);
        if ($groupids === null) {
            return true;
        }
        foreach ($groupids as $groupid) {
            if (groups_is_member($groupid, $holderid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The groups a viewer is limited to in an activity, or null if they are not limited:
     * see can_access_holder().
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \context_module $context The activity's context
     * @param int $viewerid The user acting
     * @return int[]|null Group ids (possibly none), or null for no limit
     */
    public static function restricted_group_ids($cm, \context_module $context, int $viewerid): ?array {
        if (
            groups_get_activity_groupmode($cm) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context, $viewerid)
        ) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_activity_allowed_groups($cm, $viewerid)));
    }

    /**
     * The access check for one ticket's PDF (badge.php). The ticket's holder may download
     * their own badge, ticket and receipt; a certificate also needs
     * mod/confcheckin:viewowncertificate. Anyone else needs
     * mod/confcheckin:downloadbadges and, in separate groups, a holder they can reach
     * (can_access_holder()). A certificate needs a recorded check-in, a receipt a purchased
     * ticket, and every document a ticket type that gives it, whoever asks. While the organiser
     * has closed a document (documents::is_open()), only mod/confcheckin:downloadbadges gets it.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \context_module $context The activity's context
     * @param \stdClass $ticket The confcheckin_ticket record, already scoped to this activity
     * @param string $type badge, ticket, receipt or certificate
     * @param int $viewerid The user downloading
     * @return void
     * @throws \required_capability_exception|\moodle_exception when the download is refused
     */
    public static function require_ticket_download(
        $cm,
        \context_module $context,
        \stdClass $ticket,
        string $type,
        int $viewerid
    ): void {
        global $DB;

        $isowner = (int) $ticket->userid === $viewerid;
        if ($type === 'certificate') {
            if ($isowner) {
                require_capability('mod/confcheckin:viewowncertificate', $context, $viewerid);
            } else {
                require_capability('mod/confcheckin:downloadbadges', $context, $viewerid);
            }
            if (!checkin_service::has_checked_in((int) $ticket->id)) {
                throw new \moodle_exception('error:certificatenotready', 'confcheckin');
            }
        } else if (!$isowner) {
            require_capability('mod/confcheckin:downloadbadges', $context, $viewerid);
        }
        // Someone else's PDF only for a holder in the viewer's groups (preflight 7h): the
        // same error as a ticket of another activity, so it reveals nothing.
        if (!$isowner && !self::can_access_holder($cm, $context, (int) $ticket->userid, $viewerid)) {
            throw new \moodle_exception('error:invalidticket', 'confcheckin');
        }

        if ($type === 'receipt' && $ticket->origin !== 'purchase') {
            throw new \moodle_exception('error:noreceiptforfree', 'confcheckin');
        }

        // The badge is the person's, from whichever of their tickets gives one.
        $gives = $type === 'badge'
            ? ticket_service::get_badge_ticket((int) $ticket->confcheckin, (int) $ticket->userid) !== null
            : in_array((int) $ticket->tickettypeid, documents::type_ids((int) $ticket->confcheckin, $type), true);
        if (!$gives) {
            throw new \moodle_exception('error:documentnotgiven', 'confcheckin');
        }

        if (!has_capability('mod/confcheckin:downloadbadges', $context, $viewerid)) {
            $confcheckin = $DB->get_record('confcheckin', ['id' => $ticket->confcheckin], '*', MUST_EXIST);
            if (!documents::is_open($confcheckin, $type)) {
                throw new \moodle_exception('error:documentclosed', 'confcheckin');
            }
        }
    }

    /**
     * Common course/cm/context/capability/instance lookup shared by the require_*()
     * helpers above.
     *
     * @param int $cmid The confcheckin course-module id
     * @param string $capability The capability to require
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: \stdClass} [$course, $cm, $context, $confcheckin]
     */
    private static function require_capability_chain(int $cmid, string $capability): array {
        global $DB;

        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'confcheckin');
        require_login($course, true, $cm);

        $context = \context_module::instance($cm->id);
        require_capability($capability, $context);

        $confcheckin = $DB->get_record('confcheckin', ['id' => $cm->instance], '*', MUST_EXIST);

        return [$course, $cm, $context, $confcheckin];
    }

    /**
     * Scopes a ticket type id to a confcheckin instance. Throws (with the same message
     * regardless of whether the ticket type simply doesn't exist, or exists but belongs
     * to a different instance) if it does not belong.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The confcheckin_tickettype id
     * @return \stdClass The ticket type record
     * @throws \moodle_exception if the ticket type does not belong to this instance
     */
    public static function require_tickettype_in_instance(int $confcheckinid, int $tickettypeid): \stdClass {
        global $DB;

        $tickettype = $DB->get_record('confcheckin_tickettype', ['id' => $tickettypeid, 'confcheckin' => $confcheckinid]);
        if (!$tickettype) {
            throw new \moodle_exception('error:invalidtickettype', 'confcheckin');
        }

        return $tickettype;
    }

    /**
     * Scopes a promo code id to a confcheckin instance. Throws (with the same message
     * regardless of whether the code simply doesn't exist, or exists but belongs to a
     * different instance) if it does not belong.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $promocodeid The confcheckin_promocode id
     * @return \stdClass The promo code record
     * @throws \moodle_exception if the promo code does not belong to this instance
     */
    public static function require_promocode_in_instance(int $confcheckinid, int $promocodeid): \stdClass {
        global $DB;

        $promocode = $DB->get_record('confcheckin_promocode', ['id' => $promocodeid, 'confcheckin' => $confcheckinid]);
        if (!$promocode) {
            throw new \moodle_exception('error:invalidpromocode', 'confcheckin');
        }

        return $promocode;
    }
}
