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

namespace mod_confcheckin\output;

use html_writer;
use mod_confcheckin\local\documents;
use mod_confcheckin\local\scan_service;
use mod_confcheckin\local\ticket_service;
use mod_confcheckin\table\mytickets_table;

/**
 * A person's own tickets in an activity with their downloads, on the activity page under the QR code
 * (owner, 2026-12-26) and on the purchase page. Hidden ticket types are listed too: the ticket is theirs.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class my_tickets {
    /**
     * Prints the heading and the table, or nothing for someone with no ticket.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param \cm_info|\stdClass $cm The activity's course module
     * @param \context_module $context The activity's context
     * @param int $userid The person looking at the page
     * @param \moodle_url $pageurl The page, for the sorting links
     * @param int $headinglevel The heading's level
     * @return void
     */
    public static function display(
        \stdClass $confcheckin,
        $cm,
        \context_module $context,
        int $userid,
        \moodle_url $pageurl,
        int $headinglevel
    ): void {
        global $DB, $OUTPUT;

        $id = (int) $confcheckin->id;
        $tickets = $DB->get_records('confcheckin_ticket', ['confcheckin' => $id, 'userid' => $userid], 'timecreated ASC');
        if (!$tickets) {
            return;
        }
        $types = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $id]);
        $cancertificate = has_capability('mod/confcheckin:viewowncertificate', $context, $userid);
        // An organiser's own documents are open to them, as everybody's are.
        $organiser = has_capability('mod/confcheckin:downloadbadges', $context, $userid);
        // One badge per person (MoodleMoot 2027 spec item 4): only the badge ticket's row
        // offers it; the badge shows the other tickets' markers.
        $badgeticket = ticket_service::get_badge_ticket($id, $userid);
        // Each ticket is checked in where it admits: the dinner ticket at the dinner.
        $checkins = scan_service::ticket_checkin_times($id, $userid);
        $attended = scan_service::has_attended($id, $userid);

        echo $OUTPUT->heading(get_string('mytickets', 'confcheckin'), $headinglevel);
        // Every data column sortable (owner, 2026-12-05): classes/table/mytickets_table.php.
        $table = new mytickets_table($pageurl);
        $table->setup();
        $closed = [];
        foreach ($tickets as $ticket) {
            $type = $types[$ticket->tickettypeid] ?? null;
            $gives = static fn (string $document): bool => $type && documents::gives($type, $document);
            $offered = array_keys(array_filter([
                'badge'       => $badgeticket && (int) $badgeticket->id === (int) $ticket->id,
                'ticket'      => $gives('ticket'),
                // No receipt for free/promo tickets -- Phase 4.3 decision, see badge.php.
                'receipt'     => $ticket->origin === 'purchase' && $gives('receipt'),
                'certificate' => $attended && $cancertificate && $gives('certificate'),
            ]));
            $links = [];
            foreach ($offered as $document) {
                $label = get_string($document, 'confcheckin');
                if (!$organiser && !documents::is_open($confcheckin, $document)) {
                    $closed[$document] = $label;
                    continue;
                }
                $links[] = html_writer::link(
                    new \moodle_url('/mod/confcheckin/badge.php', [
                        'id' => $cm->id, 'ticketid' => $ticket->id, 'type' => $document,
                    ]),
                    $label
                );
            }
            $table->add_ticket(
                $ticket,
                format_string($type->name ?? '?'),
                isset($checkins[(int) $ticket->id]),
                implode(' | ', $links)
            );
        }
        $table->print_table();
        if ($closed) {
            echo html_writer::tag('p', get_string('documentsclosed', 'confcheckin', implode(', ', $closed)));
        }
    }
}
