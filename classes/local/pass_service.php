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
 * The attendee pass: one QR code per person per check-in activity (owner, 2026-12-15: "one QR
 * code ... associated with that user for that conference ... and that gets them in everywhere").
 *
 * The badge prints the pass ([[qrcode]], [[qrcodesmall]], [[qrtoken]]); a scan looks up the
 * person by it and then their tickets. A pass is made with a person's first ticket in the
 * activity (ticket_service::insert_ticket()), by the upgrade for people who already held one,
 * and after a restore, always with a fresh token. Reissuing replaces the token, so a lost or
 * photographed badge stops working at once (it then scans as unknown).
 *
 * Every lookup that comes from a request is bound to the activity whose capability was checked:
 * find_for_instance() takes the instance id and refuses a token of another activity.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pass_service {
    /**
     * A new random token: 64 hex characters from a CSPRNG, as ticket_service::generate_qrtoken().
     *
     * @return string
     */
    public static function generate_token(): string {
        return bin2hex(random_bytes(32));
    }

    /**
     * Returns the person's pass in this activity, making it if they have none yet.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The pass holder
     * @return \stdClass The confcheckin_pass record
     */
    public static function ensure(int $confcheckinid, int $userid): \stdClass {
        global $DB;

        $pass = $DB->get_record('confcheckin_pass', ['confcheckin' => $confcheckinid, 'userid' => $userid]);
        if ($pass) {
            return $pass;
        }
        $now = time();
        $pass = (object) [
            'confcheckin'  => $confcheckinid,
            'userid'       => $userid,
            'token'        => self::generate_token(),
            'timecreated'  => $now,
            'timemodified' => $now,
        ];
        try {
            $pass->id = $DB->insert_record('confcheckin_pass', $pass);
        } catch (\dml_write_exception $e) {
            // Two requests made the same person's pass at once (a purchase and a group grant):
            // the unique (confcheckin, userid) index kept one; use it.
            // Inside a transaction the failed insert has spoilt it on PostgreSQL: let the caller roll back.
            if ($DB->is_transaction_started()) {
                throw $e;
            }
            $existing = $DB->get_record('confcheckin_pass', ['confcheckin' => $confcheckinid, 'userid' => $userid]);
            if (!$existing) {
                throw $e;
            }
            return $existing;
        }
        return $pass;
    }

    /**
     * The person's pass token in this activity, made if needed: what the badge prints.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The pass holder
     * @return string
     */
    public static function get_token(int $confcheckinid, int $userid): string {
        return self::ensure($confcheckinid, $userid)->token;
    }

    /**
     * Looks up a scanned token in this activity.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param string $token The scanned token
     * @return \stdClass The pass
     * @throws \moodle_exception error:invalidqrtoken when no pass has this token,
     *     error:qrtokenwrongevent when it is another activity's pass
     */
    public static function find_for_instance(int $confcheckinid, string $token): \stdClass {
        global $DB;

        $token = trim($token);
        $pass = $token === '' ? false : $DB->get_record('confcheckin_pass', ['token' => $token]);
        if (!$pass) {
            throw new \moodle_exception('error:invalidqrtoken', 'confcheckin');
        }
        if ((int) $pass->confcheckin !== $confcheckinid) {
            throw new \moodle_exception('error:qrtokenwrongevent', 'confcheckin');
        }
        return $pass;
    }

    /**
     * Gives the person a new token, so a lost or copied badge no longer scans. The badge must be
     * printed again.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The pass holder
     * @return \stdClass The pass with its new token
     */
    public static function reissue(int $confcheckinid, int $userid): \stdClass {
        global $DB;

        $pass = self::ensure($confcheckinid, $userid);
        $pass->token = self::generate_token();
        $pass->timemodified = time();
        $DB->update_record('confcheckin_pass', $pass);
        return $pass;
    }

    /**
     * The pass a manager may reissue from the tickets and check-in report: this person's in this activity,
     * and only for a holder in the manager's groups.
     *
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \context_module $context The activity context, where the caller checked the capability
     * @param int $confcheckinid The activity
     * @param int $userid The user id from the request
     * @param int $by The manager
     * @return \stdClass The pass
     * @throws \moodle_exception error:invalidticket for anyone else
     */
    public static function get_for_reissue(
        $cm,
        \context_module $context,
        int $confcheckinid,
        int $userid,
        int $by
    ): \stdClass {
        global $DB;
        $pass = $DB->get_record('confcheckin_pass', ['confcheckin' => $confcheckinid, 'userid' => $userid]);
        if (!$pass || !instance_helper::can_access_holder($cm, $context, (int) $pass->userid, $by)) {
            throw new \moodle_exception('error:invalidticket', 'confcheckin');
        }
        return $pass;
    }

    /**
     * Makes a pass, with a fresh token, for every ticket holder of the activity who has none:
     * after a restore, whose backup never carries tokens (owner, 2026-12-15: "after copying a
     * course, QR codes are both made fresh, so the badges must be reprinted").
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return void
     */
    public static function ensure_for_ticket_holders(int $confcheckinid): void {
        global $DB;

        $userids = $DB->get_fieldset_sql(
            'SELECT DISTINCT userid FROM {confcheckin_ticket} WHERE confcheckin = ?',
            [$confcheckinid]
        );
        foreach ($userids as $userid) {
            self::ensure($confcheckinid, (int) $userid);
        }
    }
}
