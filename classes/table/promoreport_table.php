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

namespace mod_confcheckin\table;

/**
 * The promo code report's table (promocodereport.php): who redeemed which code, for which ticket
 * type, and which sponsor or company the code was given to.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class promoreport_table extends array_table {
    /** @var int The course id, for the profile links. */
    protected int $courseid;

    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The report page
     * @param int $courseid The course id
     */
    public function __construct(\moodle_url $baseurl, int $courseid) {
        parent::__construct(self::TABLES['promoreport'], $baseurl, self::columns());
        $this->courseid = $courseid;
    }

    /**
     * The columns, also those of the download.
     *
     * @return string[] Column => header
     */
    public static function columns(): array {
        return [
            'fullname'   => get_string('fullname'),
            'sponsor'    => get_string('promosponsor', 'confcheckin'),
            'code'       => get_string('promocode', 'confcheckin'),
            'tickettype' => get_string('tickettypename', 'confcheckin'),
            'redeemed'   => get_string('promoreport:redeemed', 'confcheckin'),
            'checkedin'  => get_string('checkedin', 'confcheckin'),
        ];
    }

    /**
     * Adds one redemption's row.
     *
     * @param \stdClass $user The person, with the name fields
     * @param string[] $cells The other columns' plain text
     * @param int $redeemed When the code was redeemed
     * @return void
     */
    public function add_redemption(\stdClass $user, array $cells, int $redeemed): void {
        $profileurl = new \moodle_url('/user/view.php', ['id' => $user->id, 'course' => $this->courseid]);
        $this->add_sortable_row(
            ['fullname' => \html_writer::link($profileurl, s(fullname($user)))] + array_map('s', $cells),
            self::name_sort_values($user) + ['redeemed' => $redeemed]
        );
    }
}
