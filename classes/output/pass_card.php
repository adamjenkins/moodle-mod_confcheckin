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
use mod_confcheckin\local\pass_service;
use mod_confcheckin\local\placeholder;

/**
 * A ticket holder's own QR code, for the top of the activity page (owner, 2026-12-26: "the first
 * thing that should appear in front of you after the description").
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pass_card {
    /**
     * The person's QR code with their name: the same code as on their badge.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param \stdClass $user The person looking at the page
     * @return string HTML, or '' for someone with no ticket
     */
    public static function html(int $confcheckinid, \stdClass $user): string {
        global $DB;

        if (!$DB->record_exists('confcheckin_ticket', ['confcheckin' => $confcheckinid, 'userid' => $user->id])) {
            return '';
        }

        $image = html_writer::empty_tag('img', [
            'src'   => placeholder::qr_data_uri(pass_service::get_token($confcheckinid, (int) $user->id), 8),
            'alt'   => get_string('yourqrcode', 'confcheckin'),
            'class' => 'mod_confcheckin-pass-qr',
        ]);
        return html_writer::div(
            $image
                . html_writer::div(s(fullname($user)), 'mod_confcheckin-pass-name')
                . html_writer::div(get_string('yourqrcode_desc', 'confcheckin')),
            'mod_confcheckin-pass'
        );
    }
}
