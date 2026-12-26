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
 * Which documents a ticket type gives its holders (owner, 2026-12-26): a dinner ticket gives a
 * receipt, but no badge and no certificate of attendance.
 *
 * Which types are conference tickets is another switch, see conference_ticket, and so is
 * whether tickets of the type can be issued now, see ticket_service::require_issuable().
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class documents {
    /** @var string[] Document type => its confcheckin_tickettype column. */
    public const FIELDS = [
        'badge'       => 'givesbadge',
        'ticket'      => 'givesticket',
        'receipt'     => 'givesreceipt',
        'certificate' => 'givescertificate',
    ];

    /** @var string[] Document type => the confcheckin column that opens it to holders in the whole activity. */
    public const OPEN_FIELDS = [
        'badge'       => 'badgeopen',
        'ticket'      => 'ticketopen',
        'receipt'     => 'receiptopen',
        'certificate' => 'certificateopen',
    ];

    /** @var string[] Every switch of a ticket type that set() flips => its column. */
    public const SWITCHES = self::FIELDS + ['conference' => 'isconference', 'issuable' => 'issuable'];

    /**
     * Whether tickets of a type give a document.
     *
     * @param \stdClass $tickettype The confcheckin_tickettype record
     * @param string $document A key of FIELDS
     * @return bool
     */
    public static function gives(\stdClass $tickettype, string $document): bool {
        return !empty($tickettype->{self::FIELDS[$document]});
    }

    /**
     * Whether holders can download a document in this activity now, whatever their ticket type gives
     * (owner, 2026-12-26: "a master switch for them, open or closed"). Organisers always can.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param string $document A key of OPEN_FIELDS
     * @return bool
     */
    public static function is_open(\stdClass $confcheckin, string $document): bool {
        return !empty($confcheckin->{self::OPEN_FIELDS[$document]});
    }

    /**
     * The ids of an activity's ticket types that give a document.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $document A key of FIELDS
     * @return int[]
     */
    public static function type_ids(int $confcheckinid, string $document): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'confcheckin_tickettype',
            'id',
            'confcheckin = ? AND ' . self::FIELDS[$document] . ' = 1',
            [$confcheckinid]
        ));
    }

    /**
     * Flips a document switch, the conference ticket switch or the issuing switch, of a ticket type of this
     * activity. A type that stops being a conference ticket no longer holds back automatic tickets, so those
     * are issued.
     *
     * @param int $confcheckinid The instance whose capability the caller checked
     * @param int $tickettypeid The ticket type id from the request
     * @param string $document A key of SWITCHES, from the request
     * @param bool $gives On or off
     * @return \stdClass The ticket type, as it was
     * @throws \moodle_exception for a type of another activity or an unknown document
     */
    public static function set(int $confcheckinid, int $tickettypeid, string $document, bool $gives): \stdClass {
        global $DB;
        if (!isset(self::SWITCHES[$document])) {
            throw new \moodle_exception('error:invalidtemplatetype', 'confcheckin');
        }
        $tickettype = instance_helper::require_tickettype_in_instance($confcheckinid, $tickettypeid);
        $unmarked = $document === 'conference' && !$gives && $tickettype->isconference;
        $skipped = $unmarked ? conference_ticket::skipped_grants($confcheckinid) : [];
        $DB->update_record('confcheckin_tickettype', (object) [
            'id'                     => $tickettype->id,
            self::SWITCHES[$document] => (int) $gives,
            'timemodified'           => time(),
        ]);
        conference_ticket::issue_held_back($confcheckinid, $skipped);
        return $tickettype;
    }
}
