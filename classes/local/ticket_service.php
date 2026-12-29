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
 * Ticket issuance: capacity-safe, concurrency-safe creation of confcheckin_ticket
 * rows for all four origins (purchase, free, promo, grant).
 *
 * ** Capacity race-condition design (read this before changing anything here) **
 *
 * Buying the last available seat of a capacity-limited ticket type must not
 * oversell under concurrent purchases. A naive "COUNT(*) existing tickets, then
 * INSERT if under capacity" is NOT safe: two concurrent requests can both pass
 * the COUNT(*) check before either INSERTs, both then insert, and the type is
 * oversold by one.
 *
 * The obvious Moodle-native alternative -- a single conditional
 * `UPDATE ... SET soldcount = soldcount + 1 WHERE soldcount < capacity` and then
 * checking "did it affect a row" -- turns out not to be available: Moodle's DML
 * API (moodle_database::execute()) does not expose an affected-row count to
 * callers on any driver (checked in this checkout's
 * lib/dml/mysqli_native_moodle_database.php::execute(), which always returns
 * bool true regardless of whether any row matched the WHERE clause).
 *
 * Instead, this uses row-level locking: `SELECT ... FOR UPDATE` on the
 * confcheckin_tickettype row, inside a Moodle delegated transaction
 * ($DB->start_delegated_transaction()). On mysql/postgres this makes a second
 * concurrent caller's SELECT ... FOR UPDATE block until the first transaction
 * commits or rolls back, at which point it sees the updated soldcount and can
 * correctly decide reject/accept -- the read-check-write becomes indivisible
 * because no other transaction can even READ the row (for locking purposes)
 * while the first is still deciding. SQLite has no FOR UPDATE syntax (used by
 * PHPUnit in some configurations), so it is skipped there via
 * $DB->get_dbfamily(); this is safe because SQLite's own transaction model
 * already serialises writers at the whole-database level, and because this
 * project's PHPUnit tests exercise the boundary logic (capacity N succeeds,
 * N+1 cleanly fails) rather than genuine multi-connection concurrency, which
 * PHPUnit cannot exercise anyway. The real concurrency guarantee is verified
 * live against this checkout's actual mariadb backend (see this plugin's
 * changelog.md for the live verification notes).
 *
 * The same locking pattern is used for confcheckin_promocode.timesused, for
 * the identical reason (two simultaneous redemptions of the last remaining use
 * of a promo code must not both succeed).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticket_service {
    /** @var string[] How a ticket can be got (confcheckin_ticket.origin). */
    public const ORIGINS = ['purchase', 'free', 'promo', 'grant', 'door', 'sponsor'];

    /**
     * Database families that support `SELECT ... FOR UPDATE` row locking, which is
     * the mechanism this class relies on for capacity/redemption-count safety.
     */
    private const LOCKING_DBFAMILIES = ['mysql', 'postgres'];

    /**
     * Number of wrong promo codes one user may enter for one activity before
     * redemption is locked for that user and activity.
     */
    public const PROMO_MAX_FAILURES = 10;

    /**
     * How long (seconds) the failure count is kept, and how long a lockout lasts.
     */
    public const PROMO_LOCKOUT_SECONDS = 900;

    /**
     * Generates a unique, cryptographically-random qrtoken for a new ticket.
     *
     * Uses random_bytes() (a CSPRNG) hex-encoded to exactly 64 characters, matching
     * confcheckin_ticket.qrtoken's char(64) column and its unique index. A guessable
     * token would let anyone forge/scan another attendee's check-in (see this
     * plugin's db/install.xml table comment), so this must never be a sequential id,
     * timestamp, or non-CSPRNG source. bin2hex(random_bytes(32)) is used directly
     * rather than core's random_string()/complex_random_string() helpers: both of
     * those select each output character via `ord($randombytes[$i]) % poollen`,
     * which is CSPRNG-seeded but introduces a slight modulo bias in the character
     * distribution; hex-encoding sidesteps that entirely since 256 evenly divides
     * into two hex nibbles with zero bias, at the cost of a smaller (but still
     * enormous, 32 bytes = 256 bits of entropy) alphabet.
     *
     * @return string A 64-character lowercase hex string
     */
    public static function generate_qrtoken(): string {
        return bin2hex(random_bytes(32));
    }

    /**
     * Issues a free ticket (origin = 'free') for a price-zero ticket type.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The confcheckin_tickettype id (must belong to $confcheckinid)
     * @param int $userid The user id the ticket is issued to
     * @return \stdClass The newly-inserted confcheckin_ticket record
     * @throws \moodle_exception if the ticket type does not belong to this instance, is not
     *         actually price-zero, has no remaining capacity, or $userid is not eligible
     *         (presenteronly / group / enrolment-method requirement)
     */
    public static function issue_free_ticket(int $confcheckinid, int $tickettypeid, int $userid): \stdClass {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $tickettype = self::lock_tickettype($confcheckinid, $tickettypeid);

            if (abs((float) $tickettype->price) >= 0.005) {
                // Rounds to a non-zero price at 2dp; this path is only for genuinely
                // free ticket types (see purchase.php, which only offers this path
                // for price === '0.00' ticket types in the first place -- this is a
                // defence-in-depth re-check, not the only gate).
                throw new \moodle_exception('error:tickettypenotfree', 'confcheckin');
            }

            self::require_sales_open($confcheckinid);
            self::require_issuable($tickettype);
            self::require_eligible($confcheckinid, $tickettype, $userid);
            self::require_within_maxperuser($tickettype, $userid);
            self::require_within_category($tickettype, $userid);

            self::reserve_capacity_locked($tickettype);

            $ticket = self::insert_ticket(
                $confcheckinid,
                $tickettype->id,
                $userid,
                'free',
                null,
                $tickettype->addtogroupid !== null ? (int) $tickettype->addtogroupid : null
            );

            $transaction->allow_commit();

            return $ticket;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Redeems a promo code, issuing a ticket (origin = 'promo') for the ticket type it
     * grants, and atomically incrementing the code's timesused.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $code The promo code string, as entered by the user
     * @param int $userid The user id the ticket is issued to
     * @return \stdClass The newly-inserted confcheckin_ticket record
     * @throws \moodle_exception if the code does not exist (scoped to this instance), has
     *         expired, has no remaining uses, or its ticket type has no remaining capacity
     */
    public static function redeem_promocode(int $confcheckinid, string $code, int $userid): \stdClass {
        global $DB;

        self::require_sales_open($confcheckinid);

        // Attempt throttle (security audit 2026-10-28, F4): organiser-chosen codes
        // can be short, so unlimited guesses could find one. After
        // PROMO_MAX_FAILURES wrong codes this user is locked out of redemption in
        // this activity for PROMO_LOCKOUT_SECONDS, valid codes included.
        $remaining = self::get_promo_lockout_remaining($confcheckinid, $userid);
        if ($remaining > 0) {
            throw new \moodle_exception('error:promocodelocked', 'confcheckin', '', (int) ceil($remaining / 60));
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $promocode = self::lock_promocode_by_code($confcheckinid, $code);
            if ($promocode === null) {
                // The cache is not part of the DB transaction, so recording the
                // failure here survives the rollback below.
                self::record_failed_promo_attempt($confcheckinid, $userid);
                // Same message whether the code plainly doesn't exist or belongs to a
                // different instance -- no enumeration oracle for guessing codes across
                // instances.
                throw new \moodle_exception('error:invalidpromocode', 'confcheckin');
            }

            if ($promocode->timeexpires !== null && (int) $promocode->timeexpires < time()) {
                throw new \moodle_exception('error:promocodeexpired', 'confcheckin');
            }

            if ($promocode->maxuses !== null && (int) $promocode->timesused >= (int) $promocode->maxuses) {
                throw new \moodle_exception('error:promocodeexhausted', 'confcheckin');
            }

            // Re-scope the ticket type to this instance even though promocode.tickettypeid
            // was itself already instance-scoped at creation time (promocodes.php) -- never
            // trust a stored id transitively without re-verifying at the point of use.
            $tickettype = self::lock_tickettype($confcheckinid, (int) $promocode->tickettypeid);

            self::require_issuable($tickettype);

            // Unlike require_eligible() (deliberately skipped here -- see that
            // method's own docblock: a promo code is its own authorisation), the
            // maxperuser cap IS still enforced for a promo redemption: a code is
            // meant to unlock eligibility, not to bypass a hard per-user ticket
            // limit on the type it grants.
            self::require_within_maxperuser($tickettype, $userid);
            self::require_within_category($tickettype, $userid);

            self::reserve_capacity_locked($tickettype);

            $DB->set_field('confcheckin_promocode', 'timesused', (int) $promocode->timesused + 1, ['id' => $promocode->id]);

            $ticket = self::insert_ticket(
                $confcheckinid,
                $tickettype->id,
                $userid,
                'promo',
                (int) $promocode->id,
                $tickettype->addtogroupid !== null ? (int) $tickettype->addtogroupid : null
            );

            $transaction->allow_commit();

            return $ticket;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Refuses while the organiser has closed ticket sales in the whole activity: buying, free
     * tickets and promo codes. Tickets given by the organiser's side (the door, sponsors, automatic
     * tickets) do not ask, and neither does the delivery of a ticket that is already paid.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return void
     * @throws \moodle_exception error:salesclosed
     */
    private static function require_sales_open(int $confcheckinid): void {
        global $DB;
        if (!$DB->get_field('confcheckin', 'salesopen', ['id' => $confcheckinid], MUST_EXIST)) {
            throw new \moodle_exception('error:salesclosed', 'confcheckin');
        }
    }

    /**
     * How many seconds remain of this user's promo-code lockout in this activity,
     * or 0 if they are not locked out.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The user id
     * @param int|null $now Unix timestamp to check against; null means the real current time
     * @return int Seconds remaining, 0 when not locked out
     */
    public static function get_promo_lockout_remaining(int $confcheckinid, int $userid, ?int $now = null): int {
        $now = $now ?? time();
        $entry = self::promo_attempts_cache()->get(self::promo_attempts_key($confcheckinid, $userid));
        if (!is_array($entry) || empty($entry['lockeduntil']) || (int) $entry['lockeduntil'] <= $now) {
            return 0;
        }

        return (int) $entry['lockeduntil'] - $now;
    }

    /**
     * Counts one wrong promo code for this user in this activity, and starts a
     * lockout once PROMO_MAX_FAILURES is reached. The count starts again when the
     * previous window (or lockout) has ended.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The user id
     * @param int|null $now Unix timestamp; null means the real current time
     * @return void
     */
    public static function record_failed_promo_attempt(int $confcheckinid, int $userid, ?int $now = null): void {
        $now = $now ?? time();
        $cache = self::promo_attempts_cache();
        $key = self::promo_attempts_key($confcheckinid, $userid);

        $entry = $cache->get($key);
        $expired = !is_array($entry)
            || (!empty($entry['lockeduntil']) && (int) $entry['lockeduntil'] <= $now)
            || (empty($entry['lockeduntil']) && $now - (int) $entry['since'] >= self::PROMO_LOCKOUT_SECONDS);
        if ($expired) {
            $entry = ['count' => 0, 'since' => $now, 'lockeduntil' => 0];
        }

        $entry['count'] = (int) $entry['count'] + 1;
        if ($entry['count'] >= self::PROMO_MAX_FAILURES && empty($entry['lockeduntil'])) {
            $entry['lockeduntil'] = $now + self::PROMO_LOCKOUT_SECONDS;
        }

        $cache->set($key, $entry);
    }

    /**
     * The application cache holding the wrong-promo-code counts (db/caches.php).
     *
     * @return \cache
     */
    private static function promo_attempts_cache(): \cache {
        return \cache::make('mod_confcheckin', 'promoattempts');
    }

    /**
     * Cache key for one user in one activity (simplekeys: a-z, 0-9 and _ only).
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The user id
     * @return string
     */
    private static function promo_attempts_key(int $confcheckinid, int $userid): string {
        return 'u' . $userid . '_c' . $confcheckinid;
    }

    /**
     * Runs the delivery-time gates of issue_purchased_ticket() BEFORE a checkout
     * starts (security audit 2026-10-28, F3), so a buyer is not charged for a ticket
     * that deliver_order() would then refuse. Called from
     * \mod_confcheckin\payment\service_provider::get_payable(). Unlocked and
     * read-only: issue_purchased_ticket() repeats every check under the row lock
     * at delivery time, which still covers the case where the last seat sells
     * while the buyer is paying.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param \stdClass $tickettype The confcheckin_tickettype record being bought
     * @param int $userid The paying user
     * @return void
     * @throws \moodle_exception if the type is hidden or in another instance, the user is
     *         not eligible, the availability window is closed, the user already holds
     *         maxperuser tickets of this type or as many as its category allows, or the type is sold out
     */
    public static function require_can_start_purchase(int $confcheckinid, \stdClass $tickettype, int $userid): void {
        if ((int) $tickettype->confcheckin !== $confcheckinid || empty($tickettype->visible)) {
            throw new \moodle_exception('error:invalidtickettype', 'confcheckin');
        }

        // The gateway asks again when the buyer has approved the payment (PayPal, just before it takes
        // the money). A purchase that could start is not stopped then by the organiser's switch or by
        // a ticket of the same category the buyer got meanwhile.
        $underway = self::checkout_cache()->get(self::checkout_key($tickettype, $userid));
        if (!$underway) {
            self::require_sales_open($confcheckinid);
            self::require_issuable($tickettype);
        }
        self::require_eligible($confcheckinid, $tickettype, $userid);

        if (self::has_reached_maxperuser_for_display($tickettype, $userid)) {
            throw new \moodle_exception('error:maxperuserexceeded', 'confcheckin');
        }

        if (!$underway) {
            self::refuse_over_category(ticket_category::blocking($tickettype, $userid));
        }

        if (!self::has_capacity_for_display($tickettype)) {
            throw new \moodle_exception('error:tickettypesoldout', 'confcheckin');
        }
        if (!$underway) {
            self::checkout_cache()->set(self::checkout_key($tickettype, $userid), 1);
        }
    }

    /**
     * Forgets that a user was paying for a ticket type: the ticket is delivered.
     *
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @param int $userid The buyer
     * @return void
     */
    public static function end_checkout(\stdClass $tickettype, int $userid): void {
        self::checkout_cache()->delete(self::checkout_key($tickettype, $userid));
    }

    /**
     * Who is paying for what now (db/caches.php: kept for an hour).
     *
     * @return \cache
     */
    private static function checkout_cache(): \cache {
        return \cache::make('mod_confcheckin', 'checkouts');
    }

    /**
     * Cache key for one user buying one ticket type (simplekeys: a-z, 0-9 and _ only).
     *
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @param int $userid The buyer
     * @return string
     */
    private static function checkout_key(\stdClass $tickettype, int $userid): string {
        return 'u' . $userid . '_t' . $tickettype->id;
    }

    /**
     * Issues a paid ticket (origin = 'purchase'). Called only from
     * classes/payment/service_provider.php::deliver_order(), after core_payment has
     * already collected a successful payment -- see that class's docblock for what
     * happens if capacity has been exhausted by the time this runs (a rare race
     * between initiating and completing a real gateway checkout).
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The confcheckin_tickettype id (must belong to $confcheckinid)
     * @param int $userid The user id the ticket is issued to
     * @param int $paymentid The payment core_payment recorded; its amount is stored for the receipt
     * @return \stdClass The newly-inserted confcheckin_ticket record
     * @throws \moodle_exception if the ticket type does not belong to this instance, has no
     *         remaining capacity, or $userid is not eligible (presenteronly / group /
     *         enrolment-method requirement) -- this is the only place a paid ticket is
     *         actually created, so this re-check (added 2026-07-06 alongside the new
     *         group/enrolment eligibility requirement) is what stops a crafted direct
     *         core_payment request from buying an ineligible ticket type that
     *         purchase.php merely hides from the UI
     */
    public static function issue_purchased_ticket(
        int $confcheckinid,
        int $tickettypeid,
        int $userid,
        int $paymentid = 0
    ): \stdClass {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $tickettype = self::lock_tickettype($confcheckinid, $tickettypeid);

            // Visibility is part of the same defence-in-depth re-check as
            // eligibility below: purchase.php merely HIDES an invisible type from
            // the list, but core_payment itemids are guessable sequential ints, so
            // without this a direct gateway request could buy a hidden ("Staff",
            // draft next-year early-bird) paid type never offered to the buyer
            // (FABLE.md review, 2026-07-09). get_payable() additionally blocks the
            // checkout from even starting for users without mod/confcheckin:purchase.
            if (empty($tickettype->visible)) {
                throw new \moodle_exception('error:invalidtickettype', 'confcheckin');
            }

            self::require_eligible($confcheckinid, $tickettype, $userid);
            self::require_within_maxperuser($tickettype, $userid);
            // Not require_issuable() or require_within_category(): require_can_start_purchase()
            // refused before the payment. Whoever was paying when issuing stopped, or got another
            // ticket of the category meanwhile, has paid for this one, so they get it. The report
            // shows the organiser who is over a limit.

            self::reserve_capacity_locked($tickettype);

            $ticket = self::insert_ticket(
                $confcheckinid,
                $tickettype->id,
                $userid,
                'purchase',
                null,
                $tickettype->addtogroupid !== null ? (int) $tickettype->addtogroupid : null,
                receipt_service::paid_fields($tickettype, $paymentid, $userid)
            );

            $transaction->allow_commit();

            return $ticket;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Issues a "granted" ticket (origin = 'grant') for a ticket type linked to a
     * course group or enrolment method (Phase 4.5 follow-up), called from
     * classes/observer.php on group join/enrolment, and from autogrant::sync()
     * when an organiser links (or re-syncs) a ticket type.
     *
     * Idempotent: if this exact user already holds a ticket of this exact type
     * (regardless of origin -- e.g. they already purchased one before joining the
     * group), the existing ticket is returned unchanged rather than issuing a
     * second one. This is different from issue_free_ticket()/issue_purchased_ticket(),
     * which have no such check, because THIS method's callers (an event observer, a
     * bulk sync loop) can legitimately be invoked more than once for the same
     * user/type pair (e.g. re-running "sync now", or a user leaving and rejoining a
     * group) and must not create duplicates each time.
     *
     * Unlike issue_free_ticket(), this does NOT require the ticket type's price to
     * be zero: a group/enrolment grant is a deliberate complimentary allocation
     * regardless of the type's normal price (e.g. a "VIP" paid ticket type an
     * organiser also wants to comp to a "Volunteers" group).
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The confcheckin_tickettype id (must belong to $confcheckinid)
     * @param int $userid The user id to grant a ticket to
     * @return \stdClass|null The (possibly pre-existing) confcheckin_ticket record; null when the
     *         person has as many tickets as the category allows (ticket_category::skipped_grants()), or while
     *         the organiser has stopped issuing the type
     * @throws \moodle_exception if the ticket type does not belong to this instance, or is sold out
     */
    public static function issue_granted_ticket(int $confcheckinid, int $tickettypeid, int $userid): ?\stdClass {
        global $DB;

        // Capped fetch, not get_record(): with maxperuser > 1 (or unlimited) a user
        // can legitimately hold several tickets of one type, and get_record() on a
        // non-unique pair fires Moodle's "found more than one record" developer
        // warning on every observer event/sync for such users (FABLE.md review,
        // 2026-07-09). This method only needs "does one exist" -- any one will do.
        $existing = $DB->get_records(
            'confcheckin_ticket',
            ['tickettypeid' => $tickettypeid, 'userid' => $userid],
            'id ASC',
            '*',
            0,
            1
        );
        if ($existing) {
            return reset($existing);
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $tickettype = self::lock_tickettype($confcheckinid, $tickettypeid);

            // Re-check for a race: another request may have inserted a ticket for
            // this user/type between the unlocked check above and this locked one.
            // Same capped fetch as above.
            $racedtickets = $DB->get_records(
                'confcheckin_ticket',
                ['tickettypeid' => $tickettypeid, 'userid' => $userid],
                'id ASC',
                '*',
                0,
                1
            );
            if ($racedtickets) {
                $transaction->allow_commit();
                return reset($racedtickets);
            }

            if (empty($tickettype->issuable) || self::lock_and_find_blocking($tickettype, $userid)) {
                // Not issued now: turning issuing on again runs autogrant::sync().
                $transaction->allow_commit();
                return null;
            }

            $ticket = null;
            if (self::has_capacity_for_display($tickettype)) {
                self::reserve_capacity_locked($tickettype);
                $ticket = self::insert_ticket(
                    $confcheckinid,
                    $tickettype->id,
                    $userid,
                    'grant',
                    null,
                    $tickettype->addtogroupid !== null ? (int) $tickettype->addtogroupid : null
                );
            }

            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        if (!$ticket) {
            // Thrown with the transaction closed, not rolled back: the grant can come from inside another
            // ticket's issue (its type adds the holder to a group), which a rollback here would undo too.
            throw new \moodle_exception('error:tickettypesoldout', 'confcheckin');
        }
        return $ticket;
    }

    /**
     * Issues a ticket at a checkpoint (origin door, with the door staff's note), or a sponsor's
     * guest ticket (origin sponsor). Capacity is reserved as for any other ticket; the price and
     * eligibility are not applied: someone with the right to do this decided it. The limits per person,
     * the type's and the category's, apply to everybody (owner, 2026-12-29), and so does the organiser's
     * switch to stop issuing the type. The caller has bound the ticket type to the instance and checked the right.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The ticket type, of this instance
     * @param int $userid The holder
     * @param string $origin door or sponsor
     * @param array $extra More ticket fields: note, sponsorid, grantedby
     * @return \stdClass The new ticket
     * @throws \moodle_exception error:tickettypesoldout when the type is full, error:maxperuserexceeded,
     *     error:hasconferenceticket or error:hascategoryticket(s) when the person has as many tickets as the category allows,
     *     error:notissuable while the organiser has stopped issuing it
     */
    public static function issue_special_ticket(
        int $confcheckinid,
        int $tickettypeid,
        int $userid,
        string $origin,
        array $extra = []
    ): \stdClass {
        global $DB;

        if (!in_array($origin, ['door', 'sponsor'], true)) {
            throw new \coding_exception('Unknown special ticket origin: ' . $origin);
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $tickettype = self::lock_tickettype($confcheckinid, $tickettypeid);
            self::require_issuable($tickettype);
            self::require_within_maxperuser($tickettype, $userid);
            self::require_within_category($tickettype, $userid);
            self::reserve_capacity_locked($tickettype);
            $ticket = self::insert_ticket(
                $confcheckinid,
                (int) $tickettype->id,
                $userid,
                $origin,
                null,
                $tickettype->addtogroupid !== null ? (int) $tickettype->addtogroupid : null,
                $extra
            );
            $transaction->allow_commit();
            return $ticket;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Revokes (permanently deletes) an issued ticket and its check-in record, if
     * any, decrementing the ticket type's soldcount so the freed capacity becomes
     * available again. This is the only way a confcheckin_ticket row is ever
     * removed after issuance -- see db/install.xml's own soldcount field comment.
     *
     * Used by orphanedtickets.php to let an organiser manually revoke an
     * auto-granted ticket whose granting group membership/enrolment no longer
     * holds (Phase 4.5 follow-up, user feedback, 2026-07-05: "add a report for
     * orphaned tickets that allows editingteachers to manually revoke tickets" --
     * auto-revoking on group/enrolment removal was explicitly rejected in favour of
     * this manual report, to avoid surprising an attendee by yanking a ticket
     * over an unrelated group change).
     *
     * @param int $ticketid The confcheckin_ticket id to revoke
     * @return void
     */
    public static function revoke_ticket(int $ticketid): void {
        global $DB;

        $ticket = $DB->get_record('confcheckin_ticket', ['id' => $ticketid]);
        if (!$ticket) {
            return;
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            // Locked the same way as every issuance path in this class: two concurrent
            // revokes of tickets of the SAME ticket type must not both read the same
            // soldcount. Of the same ticket, only the first one counts. A ticket outlives
            // its type, and then has no count to correct.
            $typekey = ['id' => $ticket->tickettypeid, 'confcheckin' => $ticket->confcheckin];
            $tickettype = $DB->record_exists('confcheckin_tickettype', $typekey)
                ? self::lock_tickettype((int) $ticket->confcheckin, (int) $ticket->tickettypeid) : null;
            if (!$DB->record_exists('confcheckin_ticket', ['id' => $ticketid])) {
                $transaction->allow_commit();
                return;
            }

            $DB->delete_records('confcheckin_checkin', ['ticketid' => $ticketid]);
            // The admissions this ticket gave go with it, as its check-in always did.
            $DB->delete_records('confcheckin_scan', ['ticketid' => $ticketid, 'confcheckin' => $ticket->confcheckin]);
            $DB->delete_records('confcheckin_ticket', ['id' => $ticketid]);
            if ($tickettype) {
                $DB->set_field(
                    'confcheckin_tickettype',
                    'soldcount',
                    max(0, (int) $tickettype->soldcount - 1),
                    ['id' => $tickettype->id]
                );
            }

            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * Recomputes every ticket type's soldcount for an instance from the actual
     * confcheckin_ticket rows -- the same recovery backup/restore's
     * after_restore() performs. Needed by any deletion path that removes ticket
     * rows WITHOUT going through revoke_ticket()'s per-ticket decrement: the
     * privacy provider's three delete methods were exactly such a path, leaving
     * soldcount permanently overstated (a sold-out type whose buyers were
     * GDPR-erased stayed "sold out" forever with no UI recourse -- FABLE.md
     * review, 2026-07-09).
     *
     * Deliberately does NOT touch confcheckin_promocode.timesused: a promo
     * code's use count is treated as an audit record of redemptions that
     * happened (same posture as the provider's documented scannedby retention),
     * not a live capacity counter -- reducing it would let a capped code be
     * redeemed again because a past redeemer was erased.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return void
     */
    public static function recount_soldcount(int $confcheckinid): void {
        global $DB;

        foreach ($DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckinid], '', 'id') as $type) {
            $DB->set_field(
                'confcheckin_tickettype',
                'soldcount',
                $DB->count_records('confcheckin_ticket', ['tickettypeid' => $type->id]),
                ['id' => $type->id]
            );
        }
    }

    /**
     * Finds every "orphaned" granted ticket in a confcheckin instance: a ticket
     * with origin = 'grant' whose ticket type is still linked to groups the holder is
     * no longer in any of, or enrolment method instances none of which enrols the
     * holder any more. Powers orphanedtickets.php's report -- see
     * revoke_ticket()'s docblock for why this is a manual report rather than an
     * automatic revocation.
     *
     * Given the course module and a viewer, only the tickets of holders the viewer can reach
     * (instance_helper::can_access_holder()): in separate groups, those of their own groups.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param \cm_info|\stdClass|null $cm The activity's course module, to apply the viewer's groups
     * @param int $viewerid The viewer, when $cm is given
     * @return array{ticket: \stdClass, tickettype: \stdClass, reason: string}[] Keyed by ticket id
     */
    public static function find_orphaned_tickets(int $confcheckinid, $cm = null, int $viewerid = 0): array {
        global $DB;

        $tickets = $DB->get_records('confcheckin_ticket', ['confcheckin' => $confcheckinid, 'origin' => 'grant']);
        if (!$tickets) {
            return [];
        }

        $tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckinid]);

        $orphaned = [];
        $sources = [];
        $entitled = [];
        foreach ($tickets as $ticket) {
            $tickettype = $tickettypes[$ticket->tickettypeid] ?? null;
            if (!$tickettype) {
                // The ticket type itself was deleted entirely; nothing left to
                // re-check membership against, but the ticket is still real and
                // still checked-in-able, so it is not reported as orphaned here.
                continue;
            }

            $typeid = (int) $tickettype->id;
            $sources[$typeid] ??= autogrant::sources($typeid);
            $entitled[$typeid] ??= array_flip(autogrant::user_ids($typeid));
            $reason = null;
            if (array_filter($sources[$typeid]) && !isset($entitled[$typeid][(int) $ticket->userid])) {
                // In none of the chosen groups, or enrolled by none of the chosen methods.
                $reason = $sources[$typeid]['groupid'] ? 'group' : 'enrol';
            }

            if (
                $reason !== null && $cm !== null
                && !instance_helper::can_access_holder($cm, \context_module::instance($cm->id), (int) $ticket->userid, $viewerid)
            ) {
                continue;
            }

            if ($reason !== null) {
                $orphaned[$ticket->id] = ['ticket' => $ticket, 'tickettype' => $tickettype, 'reason' => $reason];
            }
        }

        return $orphaned;
    }

    /**
     * The ticket whose badge a person wears (MoodleMoot 2027 spec item 4, 2026-12-05).
     *
     * A person may hold tickets of several types (e.g. Conference and Banquet) but
     * wears ONE badge. It is printed from the ticket whose type comes first in the
     * ticket type order (sortorder, then type id), the earliest such ticket if they
     * hold several of that type. Its QR code checks in that ticket; the other tickets
     * keep their own QR codes on their own ticket PDFs. The badge shows the other
     * types through their ticket_symbol_<id> placeholders (see marker.php).
     * Tickets whose type was deleted are left out, as badges.php already skips them.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $userid The ticket holder
     * @return \stdClass|null The confcheckin_ticket record, or null if they hold none
     */
    public static function get_badge_ticket(int $confcheckinid, int $userid): ?\stdClass {
        $tickets = self::query_badge_tickets($confcheckinid, $userid);

        return $tickets ? reset($tickets) : null;
    }

    /**
     * Every holder's badge ticket in an activity (see get_badge_ticket()), for the
     * bulk badge download.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @return \stdClass[] confcheckin_ticket records keyed by ticket id, in holder order
     */
    public static function get_badge_tickets(int $confcheckinid): array {
        return self::query_badge_tickets($confcheckinid, null);
    }

    /**
     * The tickets one bulk download (badges.php) puts in its ZIP: one badge ticket per
     * holder for badges, one ticket per person who attended for certificates, every ticket for
     * tickets and receipts, each from the ticket types that give the document; in separate groups,
     * only holders the viewer can reach.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param string $type badge, ticket, receipt or certificate
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param int $viewerid The user downloading
     * @return \stdClass[] confcheckin_ticket records keyed by ticket id
     */
    public static function get_download_tickets(\stdClass $confcheckin, string $type, $cm, int $viewerid): array {
        global $DB;

        $tickets = $DB->get_records('confcheckin_ticket', ['confcheckin' => $confcheckin->id], 'id ASC');
        if ($type === 'badge') {
            // One badge per person, not per ticket (MoodleMoot 2027 spec item 4): someone
            // holding Conference and Banquet tickets gets one badge, carrying the Banquet
            // marker through its placeholder -- see get_badge_ticket().
            $tickets = self::get_badge_tickets((int) $confcheckin->id);
        } else if ($type === 'ticket' || $type === 'receipt') {
            // Every ticket whose type gives it, however it was got (owner, 2026-12-27: "they get the ticket,
            // they get the receipt").
            $gives = array_flip(documents::type_ids((int) $confcheckin->id, $type));
            $tickets = array_filter($tickets, static fn (\stdClass $ticket): bool => isset($gives[(int) $ticket->tickettypeid]));
        } else if ($type === 'certificate') {
            // One certificate per person who attended in person (checkpoints, 2026-12-15), on
            // their first ticket that gives one; one query for the whole set (FABLE.md review, 2026-07-09).
            $attended = scan_service::attendance_times((int) $confcheckin->id);
            $gives = array_flip(documents::type_ids((int) $confcheckin->id, 'certificate'));
            $first = [];
            foreach ($tickets as $ticket) {
                $userid = (int) $ticket->userid;
                if (!isset($gives[(int) $ticket->tickettypeid])) {
                    continue;
                }
                if (isset($attended[$userid]) && (!isset($first[$userid]) || (int) $ticket->id < $first[$userid])) {
                    $first[$userid] = (int) $ticket->id;
                }
            }
            $keep = array_flip($first);
            $tickets = array_filter(
                $tickets,
                static fn (\stdClass $ticket): bool => isset($keep[(int) $ticket->id])
            );
        }

        // In separate groups, only the holders the viewer can reach (preflight 7h,
        // 2026-12-05): see instance_helper::can_access_holder().
        $groupids = instance_helper::restricted_group_ids($cm, \context_module::instance($cm->id), $viewerid);
        if ($groupids !== null) {
            $memberids = [];
            foreach ($groupids as $groupid) {
                $memberids += groups_get_members($groupid, 'u.id');
            }
            $tickets = array_filter($tickets, static fn (\stdClass $ticket): bool => isset($memberids[(int) $ticket->userid]));
        }

        return $tickets;
    }

    /**
     * Sorts tickets by their holders' names, for printing (the one-PDF download, 2026-12-14).
     *
     * 'lastname' sorts by last name, then first name; 'firstname' the other way round. Each
     * name is read as its phonetic form when the profile has one (lastnamephonetic,
     * firstnamephonetic), so Japanese names written in kanji sort by their reading (the
     * kana a Japanese site keeps there) and not by kanji code point. Names compare with
     * the current language's ICU collation (\Collator); ties keep ticket id order.
     *
     * @param \stdClass[] $tickets confcheckin_ticket records, keyed by id
     * @param string $order One of pdf_generator::SORT_ORDERS
     * @return \stdClass[] The same tickets, keyed by id, in the new order
     */
    public static function sort_tickets_by_holder(array $tickets, string $order): array {
        global $DB;

        if (!$tickets) {
            return [];
        }
        $userids = array_unique(array_map(static fn (\stdClass $ticket): int => (int) $ticket->userid, $tickets));
        $users = $DB->get_records_list(
            'user',
            'id',
            $userids,
            '',
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic'
        );

        $names = [];
        foreach ($tickets as $ticketid => $ticket) {
            $user = $users[$ticket->userid] ?? null;
            $last = $user ? trim((string) ($user->lastnamephonetic ?: $user->lastname)) : '';
            $first = $user ? trim((string) ($user->firstnamephonetic ?: $user->firstname)) : '';
            $names[$ticketid] = $order === 'firstname' ? [$first, $last] : [$last, $first];
        }

        // Compared field by field: a joined key would not do, as ICU collation ignores
        // control characters, so a separator could not keep the fields apart.
        $locale = explode('.', (string) get_string('locale', 'langconfig'))[0];
        $collator = new \Collator($locale !== '' ? $locale : 'root');
        // Letter case alone does not order two names; the next field does.
        $collator->setStrength(\Collator::SECONDARY);
        uksort($tickets, static function ($a, $b) use ($names, $collator): int {
            foreach ([0, 1] as $field) {
                $cmp = (int) $collator->compare($names[$a][$field], $names[$b][$field]);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }
            return (int) $a <=> (int) $b;
        });

        return $tickets;
    }

    /**
     * Shared query for get_badge_ticket()/get_badge_tickets(): the first ticket per
     * user in ticket type order, of the types that give a badge.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int|null $userid One holder, or null for all
     * @return \stdClass[] Keyed by ticket id
     */
    private static function query_badge_tickets(int $confcheckinid, ?int $userid): array {
        global $DB;

        $params = ['confcheckin' => $confcheckinid];
        $userwhere = '';
        if ($userid !== null) {
            $userwhere = ' AND t.userid = :userid';
            $params['userid'] = $userid;
        }

        $sql = "SELECT t.*
                  FROM {confcheckin_ticket} t
                  JOIN {confcheckin_tickettype} tt ON tt.id = t.tickettypeid AND tt.givesbadge = 1
                 WHERE t.confcheckin = :confcheckin{$userwhere}
              ORDER BY t.userid ASC, tt.sortorder ASC, tt.id ASC, t.id ASC";

        $badges = [];
        $seen = [];
        foreach ($DB->get_records_sql($sql, $params) as $ticket) {
            if (isset($seen[(int) $ticket->userid])) {
                continue;
            }
            $seen[(int) $ticket->userid] = true;
            $badges[(int) $ticket->id] = $ticket;
        }

        return $badges;
    }

    /**
     * Whether a ticket type currently has remaining capacity, WITHOUT locking or
     * reserving a seat. Suitable only for read/display purposes (e.g. purchase.php
     * deciding whether to show a "sold out" label) -- never for a purchase decision,
     * since the answer can be stale the instant after it is returned. Use
     * reserve_capacity_locked() (via one of the issue_*() methods above) for any
     * actual reservation.
     *
     * @param \stdClass $tickettype A confcheckin_tickettype record
     * @return bool
     */
    public static function has_capacity_for_display(\stdClass $tickettype): bool {
        return $tickettype->capacity === null || (int) $tickettype->soldcount < (int) $tickettype->capacity;
    }

    /**
     * Whether a given user has already reached (or, in principle, exceeded) a
     * ticket type's maxperuser cap -- for display purposes only (user request,
     * 2026-07-08: purchase.php deciding whether to show a "Get ticket"/"Buy"
     * button at all, so a user who is already at their limit sees a clear reason
     * instead of a confusing failed-purchase error after clicking). Same
     * "read-only, can go stale the instant after it's returned, never for the
     * actual purchase decision" caveat as has_capacity_for_display() above --
     * require_within_maxperuser() (called inside each issue_*() method's own
     * locked transaction) is the real enforcement.
     *
     * @param \stdClass $tickettype A confcheckin_tickettype record
     * @param int $userid The user id to check
     * @return bool
     */
    public static function has_reached_maxperuser_for_display(\stdClass $tickettype, int $userid): bool {
        global $DB;

        if ($tickettype->maxperuser === null) {
            return false;
        }

        $existingcount = $DB->count_records('confcheckin_ticket', [
            'tickettypeid' => $tickettype->id,
            'userid'       => $userid,
        ]);

        return $existingcount >= (int) $tickettype->maxperuser;
    }

    /**
     * Whether a ticket type is currently within its acquisition (availability)
     * window -- validfrom/validto now mean "when this ticket type may be
     * purchased/claimed", not ticket validity/admission (user request,
     * 2026-07-10; useful for early-bird-style campaigns). Both null (the common
     * case) means no restriction. Used both for real enforcement
     * (require_eligible() below) and for display (purchase.php deciding whether
     * to show/disable the acquisition button and what message to show).
     *
     * @param \stdClass $tickettype A confcheckin_tickettype record
     * @param int|null $now Unix timestamp to check against; null means the real current time (a fixed value is used by tests)
     * @return bool
     */
    public static function is_within_availability_window(\stdClass $tickettype, ?int $now = null): bool {
        $now = $now ?? time();

        if (!empty($tickettype->validfrom) && $now < (int) $tickettype->validfrom) {
            return false;
        }
        if (!empty($tickettype->validto) && $now > (int) $tickettype->validto) {
            return false;
        }

        return true;
    }

    /**
     * Locks a confcheckin_tickettype row (see this class's docblock) and re-verifies it
     * belongs to the given confcheckin instance.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The confcheckin_tickettype id
     * @return \stdClass The locked ticket type record
     * @throws \moodle_exception if the ticket type does not belong to this instance
     */
    private static function lock_tickettype(int $confcheckinid, int $tickettypeid): \stdClass {
        global $DB;

        $sql = 'SELECT * FROM {confcheckin_tickettype} WHERE id = :id AND confcheckin = :confcheckin';
        if (in_array($DB->get_dbfamily(), self::LOCKING_DBFAMILIES, true)) {
            $sql .= ' FOR UPDATE';
        }

        $tickettype = $DB->get_record_sql($sql, ['id' => $tickettypeid, 'confcheckin' => $confcheckinid]);
        if (!$tickettype) {
            throw new \moodle_exception('error:invalidtickettype', 'confcheckin');
        }

        return $tickettype;
    }

    /**
     * Locks a confcheckin_promocode row by its code string, scoped to a confcheckin
     * instance (codes are only unique per instance, not globally -- see
     * db/install.xml's confcheckincode index).
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $code The promo code string
     * @return \stdClass|null The locked promo code record, or null if not found
     */
    private static function lock_promocode_by_code(int $confcheckinid, string $code): ?\stdClass {
        global $DB;

        $sql = 'SELECT * FROM {confcheckin_promocode} WHERE confcheckin = :confcheckin AND code = :code';
        if (in_array($DB->get_dbfamily(), self::LOCKING_DBFAMILIES, true)) {
            $sql .= ' FOR UPDATE';
        }

        $promocode = $DB->get_record_sql($sql, ['confcheckin' => $confcheckinid, 'code' => $code]);

        return $promocode ?: null;
    }

    /**
     * Re-checks (server-side, defence-in-depth) that a user is eligible for a ticket
     * type before it is actually issued -- see eligibility::is_eligible_for_tickettype()
     * for what "eligible" covers (presenteronly, and the group/enrolment-method
     * requirement added 2026-07-06). Called from issue_free_ticket() and
     * issue_purchased_ticket(); deliberately NOT called from redeem_promocode() or
     * issue_granted_ticket() -- a promo code redemption is its own independent
     * authorisation that bypasses eligibility entirely (same precedent purchase.php's
     * docblock already documents for presenteronly), and a granted ticket's whole
     * premise IS the (different) auto-grant condition (autogrant), not this gate.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param \stdClass $tickettype A confcheckin_tickettype record (already locked by the caller)
     * @param int $userid The user id the ticket would be issued to
     * @return void
     * @throws \moodle_exception if $userid does not meet the ticket type's eligibility requirements
     */
    private static function require_eligible(int $confcheckinid, \stdClass $tickettype, int $userid): void {
        global $DB;

        $confcheckin = $DB->get_record('confcheckin', ['id' => $confcheckinid]);
        $confprogramcmid = ($confcheckin && !empty($confcheckin->confprogramcmid))
            ? (int) $confcheckin->confprogramcmid
            : null;

        if (!eligibility::is_eligible_for_tickettype($userid, $tickettype, $confprogramcmid)) {
            throw new \moodle_exception('error:noteligible', 'confcheckin');
        }

        // Availability window (user request, 2026-07-10): validfrom/validto are the
        // acquisition window, enforced here the same way as the eligibility check
        // above. Deliberately NOT checked in redeem_promocode() -- same precedent as
        // presenteronly/eligibilitygroupid above: a promo code redemption bypasses
        // eligibility checks entirely, since an organiser handing someone a code is
        // itself the authorisation.
        if (!self::is_within_availability_window($tickettype)) {
            throw new \moodle_exception('error:notavailable', 'confcheckin');
        }
    }

    /**
     * Re-checks (server-side, defence-in-depth) that issuing one more ticket of
     * this type to this user would not exceed the ticket type's configured
     * maxperuser cap (user request, 2026-07-08; default 1, null means unlimited --
     * see db/install.xml's own field comment). Called from issue_free_ticket(),
     * issue_purchased_ticket(), redeem_promocode() and issue_special_ticket(), but deliberately NOT from issue_granted_ticket(),
     * whose own idempotency (see that method's docblock) already caps a single
     * user at exactly one ticket per type regardless of this setting, and whose
     * whole premise (a group/enrolment-triggered comp) is orthogonal to a
     * self-service purchase limit.
     *
     * Must be called on an ALREADY-LOCKED ticket type (see lock_tickettype())
     * within the same still-open transaction: locking the ticket type row also
     * serialises concurrent issuance attempts for that type, which is what stops
     * two rapid double-submits from the same user both passing this count check
     * before either has actually inserted its row.
     *
     * @param \stdClass $tickettype A ticket type record already locked by lock_tickettype()
     * @param int $userid The user id a new ticket would be issued to
     * @return void
     * @throws \moodle_exception if the user already holds maxperuser (or more) tickets of this type
     */
    private static function require_within_maxperuser(\stdClass $tickettype, int $userid): void {
        global $DB;

        if ($tickettype->maxperuser === null) {
            return;
        }

        $existingcount = $DB->count_records('confcheckin_ticket', [
            'tickettypeid' => $tickettype->id,
            'userid'       => $userid,
        ]);

        if ($existingcount >= (int) $tickettype->maxperuser) {
            throw new \moodle_exception('error:maxperuserexceeded', 'confcheckin');
        }
    }

    /**
     * Checks a LOCKED ticket type's remaining capacity and, if available, increments
     * its soldcount in place. Must only be called on a row already locked by
     * lock_tickettype() within the same still-open transaction -- calling this on an
     * unlocked row reintroduces the exact race this class exists to prevent.
     *
     * @param \stdClass $tickettype A ticket type record already locked by lock_tickettype()
     * @return void
     * @throws \moodle_exception if the ticket type has no remaining capacity
     */
    private static function reserve_capacity_locked(\stdClass $tickettype): void {
        global $DB;

        if ($tickettype->capacity !== null && (int) $tickettype->soldcount >= (int) $tickettype->capacity) {
            throw new \moodle_exception('error:tickettypesoldout', 'confcheckin');
        }

        $DB->set_field('confcheckin_tickettype', 'soldcount', (int) $tickettype->soldcount + 1, ['id' => $tickettype->id]);
    }

    /**
     * Finds what in the category stops this person getting a ticket of this type, after locking
     * the activity's row: two requests for two different types lock two different type rows, so
     * without it both could pass. Call it inside the transaction, after lock_tickettype().
     *
     * @param \stdClass $tickettype The locked confcheckin_tickettype record
     * @param int $userid The person
     * @return \stdClass|null As ticket_category::blocking()
     */
    private static function lock_and_find_blocking(\stdClass $tickettype, int $userid): ?\stdClass {
        global $DB;

        if (empty($tickettype->categoryid)) {
            return null;
        }
        if (in_array($DB->get_dbfamily(), self::LOCKING_DBFAMILIES, true)) {
            $DB->get_record_sql('SELECT id FROM {confcheckin} WHERE id = ? FOR UPDATE', [$tickettype->confcheckin]);
        }
        return ticket_category::blocking($tickettype, $userid);
    }

    /**
     * Refuses a type the organiser has stopped issuing by its "Can be issued" switch (owner,
     * 2026-12-26), whatever its dates.
     *
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @return void
     * @throws \moodle_exception error:notissuable
     */
    private static function require_issuable(\stdClass $tickettype): void {
        if (empty($tickettype->issuable)) {
            throw new \moodle_exception('error:notissuable', 'confcheckin');
        }
    }

    /**
     * Refuses a ticket over the category's limit.
     *
     * @param \stdClass $tickettype The locked confcheckin_tickettype record
     * @param int $userid The person
     * @return void
     * @throws \moodle_exception error:hasconferenceticket, error:hascategoryticket or error:hascategorytickets
     */
    private static function require_within_category(\stdClass $tickettype, int $userid): void {
        self::refuse_over_category(self::lock_and_find_blocking($tickettype, $userid));
    }

    /**
     * Throws when something in the category stops the person getting the ticket.
     *
     * @param \stdClass|null $held What ticket_category::blocking() returned
     * @return void
     * @throws \moodle_exception error:hasconferenceticket, error:hascategoryticket or error:hascategorytickets
     */
    private static function refuse_over_category(?\stdClass $held): void {
        if ($held) {
            [$key, $a] = ticket_category::refusal($held);
            throw new \moodle_exception($key, 'confcheckin', '', $a);
        }
    }

    /**
     * Inserts a confcheckin_ticket row with a freshly-generated qrtoken.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $tickettypeid The confcheckin_tickettype id
     * @param int $userid The user id the ticket is issued to
     * @param string $origin One of purchase, free, promo or grant
     * @param int|null $promocodeid The confcheckin_promocode id, when $origin is promo; else null
     * @param int|null $addtogroupid The ticket type's addtogroupid (user request, 2026-07-07),
     *        or null for no auto-add. Every caller already has the locked ticket type record
     *        in scope, so this is passed rather than re-fetched here.
     * @param array $extra More fields: note (door tickets), sponsorid and grantedby (guest tickets),
     *        paidamount, paidcurrency and paymentid (bought tickets)
     * @return \stdClass The newly-inserted confcheckin_ticket record
     */
    private static function insert_ticket(
        int $confcheckinid,
        int $tickettypeid,
        int $userid,
        string $origin,
        ?int $promocodeid,
        ?int $addtogroupid = null,
        array $extra = []
    ): \stdClass {
        global $DB;

        $now = time();
        $record = (object) [
            'confcheckin'   => $confcheckinid,
            'tickettypeid'  => $tickettypeid,
            'userid'        => $userid,
            'origin'        => $origin,
            'promocodeid'   => $promocodeid,
            'qrtoken'       => self::generate_qrtoken(),
            'timecreated'   => $now,
            'timemodified'  => $now,
        ];
        $extrafields = ['note', 'sponsorid', 'grantedby', 'paidamount', 'paidcurrency', 'paymentid'];
        foreach (array_intersect_key($extra, array_flip($extrafields)) as $field => $value) {
            $record->$field = $value;
        }

        $record->id = $DB->insert_record('confcheckin_ticket', $record);
        // The person's pass, the QR code their badge prints, comes with their first ticket here.
        pass_service::ensure($confcheckinid, $userid);

        if ($addtogroupid) {
            // Best-effort: a stale group id (deleted after the ticket type was
            // configured) must never break the ticket issuance a buyer is actively
            // waiting on -- same "side effect failure must not break the primary
            // action" posture as notifier.php's message_send() try/catch elsewhere in
            // this project. groups_add_member() is itself idempotent (a no-op if
            // already a member), so this is also safe to call on every issuance
            // without an existing-membership check first.
            //
            // Note: groups_add_member() (Moodle core) itself silently no-ops -- no
            // exception, just a false return this method does not check -- for a user
            // not enrolled in the group's course. That is expected here, not a bug in
            // this feature: a real ticket buyer must already hold
            // mod/confcheckin:purchase in this course context to have reached the
            // purchase flow at all, so is virtually always already enrolled.
            try {
                groups_add_member($addtogroupid, $userid);
            } catch (\Throwable $e) {
                debugging('mod_confcheckin addtogroupid group-add failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        return $record;
    }
}
