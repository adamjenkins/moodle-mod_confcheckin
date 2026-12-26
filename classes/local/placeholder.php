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
 * Placeholder substitution for organiser-authored badge/ticket/receipt/certificate
 * templates (Phase 4.4).
 *
 * A template's stored HTML (confcheckin_template.content) may contain any of the
 * placeholders build_context() populates, wrapped in the sitewide configured
 * delimiter pair (admin setting, Phase 4.5 follow-up: mod_confcheckin/delimiterstart
 * / mod_confcheckin/delimiterend, default `[[`/`]]`, e.g. `[[fullname]]`) --
 * render() replaces each with its value, and silently drops (replaces with '') any
 * placeholder the context does not recognise, rather than leaving the literal
 * delimited text in the rendered PDF -- e.g. a template authored before a given
 * ticket's origin/tickettype context existed, or a simple organiser typo.
 *
 * The delimiter pair is sitewide, not per-instance: see settings.php's own
 * docblock for why. Changing it after templates have already been authored means
 * those templates' existing delimited text (in the OLD delimiter) will no longer
 * be recognised and must be updated to the new delimiter manually -- this is an
 * inherent, accepted tradeoff of a configurable delimiter, not a bug.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class placeholder {
    /**
     * @var string What a placeholder delimiter setting accepts: one to six characters, no
     * spaces. Used as the settings' paramtype (a regex) instead of PARAM_RAW (preflight 6c,
     * 2026-12-05); a delimiter is preg_quote()d before use and s()-escaped where printed.
     */
    public const DELIMITER_PATTERN = '/(*UTF)^\S{1,6}$/';

    /**
     * @var int Size of [[qrcodesmall]] in px, about 20 mm in a PDF: a badge's QR code tucked into a
     * corner (owner, 2026-12-15: "the QR code doesn't need to be super prominent"), still read by a
     * phone camera at arm's length. It was 80 px, about 28 mm, from 2026-12-14.
     */
    public const QR_SMALL_PX = 56;

    /** @var string Fallback opening delimiter, used only if the admin setting is unset/blank. */
    private const DEFAULT_DELIMITER_START = '[[';

    /** @var string Fallback closing delimiter, used only if the admin setting is unset/blank. */
    private const DEFAULT_DELIMITER_END = ']]';

    /**
     * @var string Fallback per-presentation format for {{presentationinfo}}, used
     * when a template type's confcheckin_template.presentationinfoformat is unset
     * or blank. Deliberately just the title -- a default that also includes
     * {track} would render an ugly trailing "()" for the common case of a
     * submission with no track, and there is no per-mini-placeholder "omit if
     * blank" logic (see render_presentationinfo()'s docblock).
     */
    private const DEFAULT_PRESENTATIONINFO_FORMAT = '{title}';

    /**
     * @var string[] Conditional blocks render() knows, `[[if<name>]]...[[/if<name>]]`
     * (2026-12-14). A block's content stays when build_context() gives 'if<name>' a non-empty
     * value and goes otherwise. 'presenter': the holder presents at least one accepted
     * submission, the same test as [[presentationinfo]].
     */
    public const CONDITIONAL_BLOCKS = ['presenter'];

    /**
     * @var string[] Placeholders whose value is the same on every holder's page (2026-12-14, print
     * layers): they belong to the static art. Every other placeholder, every
     * ticket_symbol_<id> and every conditional block is the holder's own content.
     */
    public const SHARED_PLACEHOLDERS = ['confcheckinname', 'coursefullname', 'courseshortname'];

    /** @var string Attribute render() puts on the top-level elements of a holder's content (print layers). */
    public const LAYER_ATTRIBUTE = 'data-confcheckin-layer';

    /** @var string Attribute render() adds to the marks of ONE_LINE_PLACEHOLDERS. */
    public const ONE_LINE_ATTRIBUTE = 'data-confcheckin-oneline';

    /**
     * @var string[] Names, which a badge prints smaller rather than on two lines (owner, 2026-12-26:
     * "if the name is too long ... it shrinks the font so that it'll fit on the line").
     */
    public const ONE_LINE_PLACEHOLDERS = ['lastname', 'firstname', 'fullname'];

    /**
     * @var string Class that asks for the same on any element of a template of any type. A class,
     * because the cleaning of saved and imported templates keeps it.
     */
    public const ONE_LINE_CLASS = 'confcheckin-oneline';

    /** @var string LAYER_ATTRIBUTE's value on a holder's content. */
    public const LAYER_HOLDER = 'holder';

    /**
     * The sitewide configured opening delimiter (e.g. `[[`), falling back to
     * DEFAULT_DELIMITER_START if the admin setting is unset or blank.
     *
     * @return string
     */
    public static function delimiter_start(): string {
        $configured = get_config('mod_confcheckin', 'delimiterstart');

        return $configured !== false && trim((string) $configured) !== ''
            ? (string) $configured
            : self::DEFAULT_DELIMITER_START;
    }

    /**
     * The sitewide configured closing delimiter (e.g. `]]`), falling back to
     * DEFAULT_DELIMITER_END if the admin setting is unset or blank.
     *
     * @return string
     */
    public static function delimiter_end(): string {
        $configured = get_config('mod_confcheckin', 'delimiterend');

        return $configured !== false && trim((string) $configured) !== ''
            ? (string) $configured
            : self::DEFAULT_DELIMITER_END;
    }

    /**
     * Wraps a placeholder name in the currently-configured delimiter pair, e.g.
     * `fullname` -> `[[fullname]]` -- used to build example text in
     * templates.php's "available placeholders" help, so that text always matches
     * whatever delimiter is actually configured right now.
     *
     * @param string $name The placeholder name, e.g. 'fullname'
     * @return string
     */
    public static function wrap(string $name): string {
        return self::delimiter_start() . $name . self::delimiter_end();
    }

    /**
     * Builds the placeholder => replacement-HTML context for one ticket.
     *
     * Every value except 'qrcode' is plain text passed through s()/format_string()
     * (i.e. already HTML-escaped) before being placed here, since render() performs a
     * raw string substitution into the template's own HTML with no escaping of its
     * own -- 'qrcode' is the one deliberate exception, since its value is itself a
     * literal `<img>` tag meant to be inserted as markup, not escaped text.
     *
     * 'submissiontitle' and 'track' are only populated when the ticket holder is an
     * eligible presenter per classes/local/eligibility.php (an accepted-submission
     * speaker on the linked mod_confprogram instance); otherwise both are '', so a
     * template using them for a non-presenter simply renders those spots blank rather
     * than showing a stale/wrong presenter's details.
     *
     * 'coursefullname'/'courseshortname' (Phase 4.5 follow-up) are this instance's
     * own course's fullname/shortname -- get_course() is cached per-request by
     * Moodle's own request cache, so calling this per-ticket (e.g. once per
     * attendee in a bulk badges.php ZIP) does not mean one real DB query each.
     *
     * 'presentationinfo' lists EVERY accepted submission the ticket holder
     * presents (unlike 'submissiontitle'/'track' above, which only ever cover
     * the first) -- see render_presentationinfo()'s docblock for its own mini
     * placeholder syntax and per-template-type configurability.
     *
     * 'cost' (2026-07-10, user-requested) is the ticket type's price formatted via
     * \core_payment\helper::get_cost_as_string() -- the same formatter
     * tickettypes.php's Manage page uses -- so it renders correctly for free
     * tickets and respects the ticket type's own currency.
     *
     * 'lastname', 'firstname', 'lastnamephonetic' and 'firstnamephonetic' (2026-12-14) print
     * each profile name field alone, so a template can fix the order (family name first on a
     * Japanese badge) whatever language the PDF is generated in; fullname() follows the
     * generating user's language. Escaped like fullname.
     *
     * 'qrcodesmall' (2026-12-14) is the same QR code as 'qrcode', printed smaller (QR_SMALL_PX);
     * like 'qrcode' its value is an `<img>` tag, not escaped text.
     *
     * 'ticketid' and 'ticketdate' (2026-12-14, for receipts) are the ticket's id (a receipt
     * number) and the date it was issued (for a purchase, the payment date) as YYYY-MM-DD in
     * the site's time zone, a form that reads the same in English and Japanese.
     *
     * 'affiliation' (2026-12-14, MoodleMoot Japan 2027 badges) is the holder's profile
     * institution, with the department after it when that is set too (see affiliation());
     * 'institution' and 'department' print each field on its own. Escaped like fullname.
     *
     * 'ticket_symbol_<ticket type id>' (2026-12-05, MoodleMoot 2027 spec item 4) is one
     * placeholder per ticket type of this activity -- see marker::build_placeholders().
     * It depends on every ticket the HOLDER holds here, not only on $ticket.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @param \stdClass $ticket The confcheckin_ticket record
     * @param \stdClass $user The ticket holder's user record
     * @param string $templatetype One of \mod_confcheckin\local\pdf_generator::VALID_TYPES,
     *        used only to look up this template type's own presentationinfoformat
     * @param string|null $presentationinfoformat The talk format to use instead of the saved one (a
     *        preview); blank means the built-in format
     * @return array Placeholder name => replacement HTML
     */
    public static function build_context(
        \stdClass $confcheckin,
        \stdClass $tickettype,
        \stdClass $ticket,
        \stdClass $user,
        string $templatetype,
        ?string $presentationinfoformat = null
    ): array {
        $course = get_course((int) $confcheckin->course);

        // The QR code is the holder's pass in this activity, the same on every ticket they hold
        // (owner, 2026-12-15). A stand-in ticket with no holder (a preview) keeps its own token.
        $qrtoken = !empty($confcheckin->id) && !empty($ticket->userid) && !empty($ticket->id)
            ? pass_service::get_token((int) $confcheckin->id, (int) $ticket->userid)
            : (string) ($ticket->qrtoken ?? '');

        $context = [
            'fullname'          => s(fullname($user)),
            'email'             => s($user->email),
            'lastname'          => s(trim((string) ($user->lastname ?? ''))),
            'firstname'         => s(trim((string) ($user->firstname ?? ''))),
            'lastnamephonetic'  => s(trim((string) ($user->lastnamephonetic ?? ''))),
            'firstnamephonetic' => s(trim((string) ($user->firstnamephonetic ?? ''))),
            'affiliation'       => s(self::affiliation($user)),
            'institution'       => s(trim((string) ($user->institution ?? ''))),
            'department'        => s(trim((string) ($user->department ?? ''))),
            'tickettype'        => format_string($tickettype->name),
            'cost'              => s(receipt_service::cost_string($ticket, $tickettype)),
            'confcheckinname'   => format_string($confcheckin->name),
            'coursefullname'    => format_string($course->fullname),
            'courseshortname'   => format_string($course->shortname),
            'origin'            => s(get_string('origin:' . $ticket->origin, 'confcheckin')),
            'qrtoken'           => s($qrtoken),
            'ticketid'          => isset($ticket->id) ? (string) (int) $ticket->id : '',
            'ticketdate'        => !empty($ticket->timecreated)
                ? s(userdate((int) $ticket->timecreated, '%Y-%m-%d', self::site_timezone(), false))
                : '',
            'qrcode'            => self::qr_image_tag($qrtoken),
            'qrcodesmall'       => self::qr_image_tag($qrtoken, self::QR_SMALL_PX),
        ];

        $confprogramcmid = isset($confcheckin->confprogramcmid) ? (int) $confcheckin->confprogramcmid : null;
        $submissions = eligibility::find_presenter_submissions((int) $user->id, $confprogramcmid);

        // Presenter-typed text: escaped for attributes too (quotes included), not just
        // format_string()'d, so a template that puts [[submissiontitle]] or [[track]]
        // inside an attribute cannot be broken out of by a submission title.
        $context['submissiontitle'] = $submissions ? self::attribute_safe_text($submissions[0]->title) : '';
        $context['track'] = $submissions ? self::track_name($submissions[0]) : '';
        // Short-circuits before touching $confcheckin->id/looking up
        // presentationinfoformat at all for the common non-presenter ticket, not
        // just before rendering -- avoids an unnecessary confcheckin_template
        // query for every plain attendee.
        $context['presentationinfo'] = $submissions
            ? self::render_presentationinfo($submissions, (int) $confcheckin->id, $templatetype, $presentationinfoformat)
            : '';
        // The [[ifpresenter]] block's switch (render() never prints it: it removes every
        // [[ifpresenter]] tag before substituting placeholders).
        $context['ifpresenter'] = $submissions ? '1' : '';

        // One ticket_symbol_<id> per ticket type of this activity (MoodleMoot 2027 spec
        // item 4): the type's marker if this holder holds that type, '' otherwise.
        // Added last so a type can never shadow a built-in name (the prefix already
        // keeps them apart). Values are HTML built by marker::render(), text escaped.
        $context += marker::build_placeholders($confcheckin, (int) $user->id);

        return $context;
    }

    /**
     * A context like build_context()'s for a made-up holder with two talks, for previewing a template
     * without showing anyone's details. Its QR code is no one's pass.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param string $templatetype One of pdf_generator::VALID_TYPES
     * @param string|null $presentationinfoformat As in build_context()
     * @param \stdClass[] $tickettypes Ticket types of this activity the holder holds, the first being
     *        the ticket's own; none for the activity's first
     * @return array Placeholder name => replacement HTML
     */
    public static function sample_context(
        \stdClass $confcheckin,
        string $templatetype,
        ?string $presentationinfoformat = null,
        array $tickettypes = []
    ): array {
        global $DB;

        $tickettypes = array_values($tickettypes ?: $DB->get_records(
            'confcheckin_tickettype',
            ['confcheckin' => $confcheckin->id],
            'sortorder ASC, id ASC',
            '*',
            0,
            1
        ));
        $tickettype = $tickettypes[0]
            ?? (object) ['id' => 0, 'name' => get_string('sample:tickettype', 'confcheckin'), 'price' => 0, 'currency' => 'JPY'];

        $user = (object) (array_fill_keys(\core_user\fields::get_name_fields(), '') + ['id' => 0]);
        foreach (['firstname', 'lastname', 'institution', 'department'] as $field) {
            $user->$field = get_string('sample:' . $field, 'confcheckin');
        }
        $user->email = 'sample@example.com';
        $ticket = (object) ['userid' => 0, 'origin' => 'purchase', 'qrtoken' => str_repeat('0', 64), 'timecreated' => time()];

        $context = self::build_context($confcheckin, $tickettype, $ticket, $user, $templatetype);
        $context['ticketid'] = '0';
        $context['ifpresenter'] = '1';
        $context['submissiontitle'] = self::attribute_safe_text(get_string('sample:talk', 'confcheckin', 1));
        $context['track'] = self::attribute_safe_text(get_string('sample:track', 'confcheckin'));

        $format = $presentationinfoformat ?? self::get_presentationinfo_format((int) $confcheckin->id, $templatetype);
        $format = trim($format) === '' ? self::DEFAULT_PRESENTATIONINFO_FORMAT : $format;
        $start = usergetmidnight(time(), self::site_timezone()) + 10 * HOURSECS;
        $talks = [];
        foreach ([1, 2] as $number) {
            $talks[] = strtr($format, [
                '{title}' => self::attribute_safe_text(get_string('sample:talk', 'confcheckin', $number)),
                '{track}' => $context['track'],
            ] + self::schedule_tokens([
                'starttime' => $start + $number * HOURSECS,
                'endtime'   => $start + $number * HOURSECS + 30 * MINSECS,
                'room'      => get_string('sample:room', 'confcheckin', $number),
            ]));
        }
        $context['presentationinfo'] = implode('<br>', $talks);

        $held = array_map(static fn (\stdClass $type): int => (int) $type->id, $tickettypes);
        return marker::build_placeholders($confcheckin, 0, $held) + $context;
    }

    /**
     * The names of the placeholders a template uses, each once, conditional tags as "if" + name.
     *
     * @param string $content Template HTML
     * @return string[]
     */
    public static function names_in(string $content): array {
        $pattern = '/' . preg_quote(self::delimiter_start(), '/') . '\/?(\w+)' . preg_quote(self::delimiter_end(), '/') . '/';
        preg_match_all($pattern, $content, $matches);
        return array_values(array_unique($matches[1]));
    }

    /**
     * The holder's affiliation as plain text: the profile's institution, followed by the
     * department when the profile has one, joined by the affiliationformat lang string (so a
     * language pack can join them its own way). Either alone when only one is set; '' when
     * neither is.
     *
     * @param \stdClass $user The ticket holder's user record
     * @return string Plain text, not escaped
     */
    public static function affiliation(\stdClass $user): string {
        $institution = trim((string) ($user->institution ?? ''));
        $department = trim((string) ($user->department ?? ''));
        if ($institution !== '' && $department !== '') {
            return get_string('affiliationformat', 'confcheckin', (object) [
                'institution' => $institution,
                'department'  => $department,
            ]);
        }
        return $institution !== '' ? $institution : $department;
    }

    /**
     * Renders the {{presentationinfo}} placeholder: every submission in
     * $submissions run through a per-template-type mini format string (a
     * "template within a template" -- configured per templatetype on
     * templates.php, stored in confcheckin_template.presentationinfoformat),
     * joined with a line break.
     *
     * The mini format string has its OWN small, fixed placeholder syntax --
     * {title}/{track} -- deliberately distinct from the sitewide [[ ]] (or
     * whatever it's configured to) delimiter that wraps {{presentationinfo}}
     * itself, so the two nesting levels are never visually confusable and never
     * collide (this method's substitution runs and fully resolves before the
     * result is ever placed into the outer context array that render() consumes).
     * Substitution is a plain strtr() (not render()'s regex, and not gated on the
     * sitewide delimiter): a missing {track} on a submission with no track
     * becomes '' inline, same "drop what's not recognised/blank" philosophy as
     * everywhere else in this class, but there is no way to also drop
     * surrounding punctuation an organiser wrote around it -- documented, not
     * fixed, in RECOMMENDATIONS.md.
     *
     * @param \stdClass[] $submissions From eligibility::find_presenter_submissions(); the
     *        caller (build_context()) never calls this with an empty array
     * @param int $confcheckinid The confcheckin instance id
     * @param string $templatetype One of pdf_generator::VALID_TYPES
     * @param string|null $format The format to use instead of the saved one; blank means the default
     * @return string The joined, rendered HTML
     */
    private static function render_presentationinfo(
        array $submissions,
        int $confcheckinid,
        string $templatetype,
        ?string $format = null
    ): string {
        $format ??= self::get_presentationinfo_format($confcheckinid, $templatetype);
        $format = trim($format) === '' ? self::DEFAULT_PRESENTATIONINFO_FORMAT : $format;

        // Each talk's place in Conference scheduler, if any, and the list in start-time order:
        // scheduled talks first, earliest first; unscheduled ones after. Ties (unscheduled talks,
        // or two at the same time) go in submission order, by id: the order the submissions arrive
        // in has no tiebreak of its own (newest first, so talks made in the same second come in
        // whatever order the database returns), and a badge must list them the same way on every
        // print.
        $entries = [];
        foreach ($submissions as $submission) {
            $schedule = \mod_confprogram\local\schedule_info::get_for_submission((int) $submission->id);
            $entries[] = [
                'submission' => $submission,
                'schedule'   => !empty($schedule['starttime']) ? $schedule : null,
            ];
        }
        usort($entries, static function (array $a, array $b): int {
            $astart = $a['schedule'] ? (int) $a['schedule']['starttime'] : PHP_INT_MAX;
            $bstart = $b['schedule'] ? (int) $b['schedule']['starttime'] : PHP_INT_MAX;
            return [$astart, (int) $a['submission']->id] <=> [$bstart, (int) $b['submission']->id];
        });

        $rendered = array_map(
            static fn (array $entry): string => strtr((string) $format, [
                '{title}' => self::attribute_safe_text($entry['submission']->title),
                '{track}' => self::track_name($entry['submission']),
            ] + self::schedule_tokens($entry['schedule'])),
            $entries
        );

        return implode('<br>', $rendered);
    }

    /**
     * The time zone of every date and time printed on a PDF: the site's (the one forced on every
     * user, if the administrator forces one), never the zone of the user making the PDF. An
     * organiser abroad would otherwise print every talk at the wrong time (2026-12-24).
     *
     * @return string
     */
    private static function site_timezone(): string {
        return \core_date::get_user_timezone((object) ['timezone' => '99']);
    }

    /**
     * The {date}, {day}, {time} and {room} values of a presentationinfo line (2026-12-14), from
     * a talk's Conference scheduler slot, in the site's time zone, whoever makes the PDF (see
     * site_timezone()). All four are '' for a talk that is not scheduled, or when
     * mod_confscheduler is not installed. Formats are lang strings, so a Japanese PDF reads
     * "3月6日(土)" and an English one "Sat 6 Mar"; the time is "10:30–11:00".
     *
     * @param array|null $schedule From \mod_confprogram\local\schedule_info::get_for_submission()
     * @return array<string, string> Token => escaped text
     */
    private static function schedule_tokens(?array $schedule): array {
        if ($schedule === null) {
            return ['{date}' => '', '{day}' => '', '{time}' => '', '{room}' => ''];
        }

        $start = (int) $schedule['starttime'];
        $end = (int) ($schedule['endtime'] ?? 0);
        $timeformat = get_string('presentationtimeformat', 'confcheckin');
        $timezone = self::site_timezone();
        $time = userdate($start, $timeformat, $timezone, false);
        if ($end > $start) {
            $time = get_string('presentationtimerange', 'confcheckin', (object) [
                'start' => $time,
                'end'   => userdate($end, $timeformat, $timezone, false),
            ]);
        }

        return [
            '{date}' => s(userdate($start, get_string('presentationdateformat', 'confcheckin'), $timezone, true)),
            '{day}'  => s(userdate($start, get_string('presentationdayformat', 'confcheckin'), $timezone, false)),
            '{time}' => s($time),
            '{room}' => self::attribute_safe_text((string) ($schedule['room'] ?? '')),
        ];
    }

    /**
     * The configured presentationinfoformat for a (confcheckin, templatetype) pair, or
     * DEFAULT_PRESENTATIONINFO_FORMAT if unset/blank -- cached per request (moodle-reviewer
     * finding, Phase 4.6: a bulk badge/ticket ZIP export renders the SAME template type once
     * per ticket, which without this cache re-ran an identical confcheckin_template query for
     * every single ticket). Same `cache::MODE_REQUEST`, ad-hoc, no-db/caches.php-registration
     * pattern as \mod_confcheckin\local\eligibility::get_accepted_with_speakers() -- see that
     * method's docblock for why this is a real cache store, not a plain static array.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $templatetype One of pdf_generator::VALID_TYPES
     * @return string
     */
    private static function get_presentationinfo_format(int $confcheckinid, string $templatetype): string {
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_confcheckin', 'presentationinfoformat');
        $cachekey = $confcheckinid . ':' . $templatetype;

        $cached = $cache->get($cachekey);
        if ($cached !== false) {
            return $cached;
        }

        global $DB;
        $format = $DB->get_field('confcheckin_template', 'presentationinfoformat', [
            'confcheckin'  => $confcheckinid,
            'templatetype' => $templatetype,
        ]);
        if ($format === false || trim((string) $format) === '') {
            $format = self::DEFAULT_PRESENTATIONINFO_FORMAT;
        }

        $cache->set($cachekey, $format);

        return $format;
    }

    /**
     * Invalidates get_presentationinfo_format()'s per-request cache entry for one
     * (confcheckin, templatetype) pair -- must be called by templates.php immediately
     * after saving a confcheckin_template row, so that a save-then-render within the SAME
     * request (e.g. this is exercised directly by
     * tests/local/placeholder_test.php::test_build_context_presentationinfo_lists_every_presentation,
     * which asserts a freshly-saved format is picked up without a full new request) sees
     * the just-saved value rather than a stale cached default/older format.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $templatetype One of pdf_generator::VALID_TYPES
     */
    public static function forget_presentationinfo_format(int $confcheckinid, string $templatetype): void {
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_confcheckin', 'presentationinfoformat');
        $cache->delete($confcheckinid . ':' . $templatetype);
    }

    /**
     * Looks up a submission's track name, if it has one, via a course-module lookup
     * on its own confsubmissions instance id -- \mod_confsubmissions\api has no
     * single "track by id" accessor, only get_tracks(int $cmid) (all of an instance's
     * tracks, keyed by id), so this resolves the cmid first the same defensive way
     * classes/local/eligibility.php resolves its own course-module links.
     *
     * @param \stdClass $submission A confsubmissions_submission record
     * @return string The track name, or '' if the submission has no track or the
     *         track/course-module lookup fails (e.g. a stale/deleted link)
     */
    private static function track_name(\stdClass $submission): string {
        if (empty($submission->trackid)) {
            return '';
        }

        // Request-cached per confsubmissions instance, same MODE_REQUEST pattern
        // as get_accepted_with_speakers()/get_presentationinfo_format() above --
        // the bulk badge/certificate ZIP previously re-ran the cm lookup AND
        // get_tracks() per submission per ticket (FABLE.md review, 2026-07-09).
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_confcheckin', 'tracksbyinstance');
        $tracks = $cache->get((int) $submission->confsubmissions);
        if ($tracks === false) {
            $tracks = [];
            $cm = get_coursemodule_from_instance(
                'confsubmissions',
                $submission->confsubmissions,
                0,
                false,
                IGNORE_MISSING
            );
            if ($cm) {
                $tracks = \mod_confsubmissions\api::get_tracks($cm->id);
            }
            $cache->set((int) $submission->confsubmissions, $tracks);
        }

        return isset($tracks[$submission->trackid]) ? self::attribute_safe_text($tracks[$submission->trackid]->name) : '';
    }

    /**
     * format_string() without its own '&' escaping, then s(): plain text that is safe
     * both as element content and inside a double- or single-quoted attribute.
     * format_string() alone leaves quotes as they are.
     *
     * @param string|null $text Text a presenter (or a confsubmissions organiser) typed
     * @return string
     */
    private static function attribute_safe_text(?string $text): string {
        return s(format_string((string) $text, true, ['escape' => false]));
    }

    /**
     * Renders the QR code of a pass token (pass_service) as an inline base64 `<img>` tag,
     * suitable for direct embedding in HTML that will be passed to TCPDF's writeHTML()
     * (which supports `data:image/...;base64,` image sources directly -- no temp file
     * needed).
     *
     * @param string $qrtoken The confcheckin_pass.token value to encode
     * @param int $px Printed width and height in px (TCPDF: 120 px is about 42 mm)
     * @return string An `<img>` tag with the QR code as an inline base64 PNG
     */
    public static function qr_image_tag(string $qrtoken, int $px = 120): string {
        return '<img src="' . self::qr_data_uri($qrtoken) . '" alt="" style="width:' . $px . 'px;height:' . $px . 'px;" />';
    }

    /**
     * The QR code of a pass token as a PNG data: URI.
     *
     * @param string $qrtoken The confcheckin_pass.token value to encode
     * @param int $scale Pixels a module: 4 in the PDFs, more on a screen
     * @return string
     */
    public static function qr_data_uri(string $qrtoken, int $scale = 4): string {
        global $CFG;
        require_once($CFG->libdir . '/classes/qrcode.php');

        // TCPDF's QR encoder tries some of its eight masks in a random order (QR_FIND_FROM_RANDOM),
        // so the same token gave a different picture on every render. Seeded from the token, a
        // ticket's QR code is the same picture every time (2026-12-14): a reprint, the full badge
        // and the details print layer all match. Reseeded afterwards so nothing else is affected.
        mt_srand(crc32($qrtoken));

        // PHP 8.4 with opcache.jit=1235 miscompiles TCPDF's QR encoder, which then gives warnings and no
        // usable code (2026-12-26). It compiles the file when it is first loaded, which is in here, so
        // JIT is off until the code is drawn.
        $jit = (string) ini_get('opcache.jit');
        $pausejit = !in_array(strtolower($jit), ['', '0', 'off', 'no', 'false', 'disable'], true);
        if ($pausejit) {
            @ini_set('opcache.jit', 'off');
        }
        try {
            $qrcode = new \core_qrcode($qrtoken);
            $png = $qrcode->getBarcodePngData($scale, $scale);
        } finally {
            if ($pausejit) {
                @ini_set('opcache.jit', $jit);
            }
            mt_srand();
        }

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Marks HTML as the holder's own content for the print layers (2026-12-14). Each top-level
     * element gets LAYER_ATTRIBUTE (its whole subtree is the holder's), and each top-level run of
     * text is wrapped in a <span> with it; a top-level <br> paints nothing and is left alone.
     *
     * Marking element by element keeps TCPDF's layout as it was, which these did not: two empty
     * marks (an empty element takes the font size of where it stands, so one after a 7.5pt talk
     * list in a 12pt cell made that line taller), and one span around a whole [[ifpresenter]]
     * block (TCPDF stopped lining up the baselines of the lines inside it). HTML whose tags do not
     * pair up inside $html is wrapped in one span instead.
     *
     * @param string $html Rendered HTML of the holder's content
     * @return string
     */
    private static function mark_holder(string $html): string {
        $attribute = self::LAYER_ATTRIBUTE . '="' . self::LAYER_HOLDER . '"';
        $wrapped = '<span ' . $attribute . '>' . $html . '</span>';
        $out = '';
        $text = '';
        $depth = 0;
        // TCPDF turns a space just after an opening tag, or just before a closing one, into a
        // no-break space, which changes where a line wraps. So a run's span leaves the spaces at
        // its ends where TCPDF would have found them: a leading space goes inside only after an
        // opening tag (an <img>, a <br>), where it was going to be a no-break space anyway.
        $previous = '';
        $flush = static function () use (&$out, &$text, &$previous, $attribute): void {
            if (preg_match('/^(\s*)(.*?)(\s*)$/s', $text, $run) && trim(html_entity_decode($run[2])) !== '') {
                $inside = $previous !== '' && $previous[1] !== '/';
                $out .= ($inside ? '' : $run[1]) . '<span ' . $attribute . '>' . ($inside ? $run[1] : '') . $run[2]
                    . '</span>' . $run[3];
            } else {
                $out .= $text;
            }
            $text = '';
        };
        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if ($part[0] !== '<') {
                if ($depth === 0) {
                    $text .= $part;
                } else {
                    $out .= $part;
                }
                continue;
            }
            if ($depth === 0) {
                $flush();
            }
            if (preg_match('/^<\//', $part)) {
                if (--$depth < 0) {
                    return $wrapped;
                }
            } else if (preg_match('/^<([a-z][a-z0-9]*)\b/i', $part, $tag)) {
                $name = strtolower($tag[1]);
                if ($depth === 0 && $name !== 'br') {
                    $part = '<' . $tag[1] . ' ' . $attribute . substr($part, strlen($tag[1]) + 1);
                }
                if (!in_array($name, self::VOID_TAGS, true) && substr($part, -2) !== '/>') {
                    $depth++;
                }
            }
            $out .= $part;
            if ($depth === 0) {
                // The tag just before the next top-level run: an <img>, or the end of an element.
                $previous = $part;
            }
        }
        $flush();

        return $depth === 0 ? $out : $wrapped;
    }

    /** @var string[] Tags with no closing tag (TCPDF's own list of self-closing tags). */
    private const VOID_TAGS = ['area', 'base', 'basefont', 'br', 'hr', 'input', 'img', 'link', 'meta'];

    /**
     * Substitutes every delimited placeholder (e.g. `[[fullname]]`, using the
     * currently-configured sitewide delimiter pair -- see delimiter_start()/
     * delimiter_end()) in $content with its value in $context, or '' if $context
     * has no entry for that name.
     *
     * With $marklayers (2026-12-14, print layers), each holder placeholder's value and each
     * shown conditional block is marked as the holder's content (mark_holder()); pdf_document
     * turns the marks into boundaries in the content stream. A placeholder inside a tag (an
     * attribute value) is not marked: a tag cannot hold another.
     *
     * @param string $content The template's raw HTML content
     * @param array $context Placeholder name => replacement HTML, from build_context()
     * @param bool $marklayers Whether to mark the holder's content for the print layers
     * @return string The rendered HTML, ready for TCPDF's writeHTML()
     */
    public static function render(string $content, array $context, bool $marklayers = false): string {
        $start = preg_quote(self::delimiter_start(), '/');
        $end = preg_quote(self::delimiter_end(), '/');
        $wrap = static fn (string $html): string => $marklayers ? self::mark_holder($html) : $html;

        // Conditional blocks first (2026-12-14): [[ifpresenter]]...[[/ifpresenter]] keeps its
        // content when the context switch 'ifpresenter' is non-empty and drops it otherwise.
        // Blocks do not nest; a stray opening or closing tag is removed, its text kept.
        foreach (self::CONDITIONAL_BLOCKS as $name) {
            $open = $start . 'if' . $name . $end;
            $close = $start . '\/if' . $name . $end;
            $show = ($context['if' . $name] ?? '') !== '';
            $content = preg_replace_callback(
                '/' . $open . '(.*?)' . $close . '/s',
                static fn (array $matches): string => $show ? $wrap($matches[1]) : '',
                $content
            );
            $content = preg_replace('/' . $open . '|' . $close . '/', '', $content);
        }

        $pattern = '/' . $start . '(\w+)' . $end . '/';
        $subject = $content;

        return preg_replace_callback(
            $pattern,
            static function (array $matches) use ($context, $marklayers, $wrap, $subject): string {
                [$name, $offset] = [$matches[1][0], $matches[0][1]];
                $value = $context[$name] ?? '';
                if (!$marklayers || in_array($name, self::SHARED_PLACEHOLDERS, true)) {
                    return $value;
                }
                $before = substr($subject, 0, $offset);
                $lastopen = strrpos($before, '<');
                $lastclose = strrpos($before, '>');
                if ($lastopen !== false && ($lastclose === false || $lastopen > $lastclose)) {
                    return $value;
                }

                $marked = $wrap($value);
                if (in_array($name, self::ONE_LINE_PLACEHOLDERS, true)) {
                    $mark = self::LAYER_ATTRIBUTE . '="' . self::LAYER_HOLDER . '"';
                    $marked = str_replace($mark, $mark . ' ' . self::ONE_LINE_ATTRIBUTE . '="1"', $marked);
                }
                return $marked;
            },
            $content,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
    }
}
