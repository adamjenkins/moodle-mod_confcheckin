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

namespace mod_confcheckin\table;

/**
 * The promo code table (promocodes.php): sortable by code, ticket type, sponsor, uses and expiry;
 * the checkboxes and the edit/copy/delete icons are not. Default order: by code.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class promocodes_table extends array_table {
    /** @var string The checkboxes that "select all" and the button belong to. */
    public const TOGGLEGROUP = 'confcheckin-promocodes';

    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The promo code page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['promocodes'], $baseurl, [
            'select'      => get_string('select'),
            'code'        => get_string('promocode', 'confcheckin'),
            'tickettype'  => get_string('grantsticketype', 'confcheckin'),
            'sponsor'     => get_string('promosponsor', 'confcheckin'),
            'uses'        => get_string('uses', 'confcheckin'),
            'timeexpires' => get_string('timeexpires', 'confcheckin'),
            'actions'     => '',
        ], ['select', 'actions']);
    }

    /**
     * Puts "select all" at the head of the checkboxes, for the page with the form round the table.
     *
     * @return void
     */
    public function choose_rows(): void {
        global $OUTPUT;
        $this->headers[0] = $OUTPUT->render(new \core\output\checkbox_toggleall(self::TOGGLEGROUP, true, [
            'id'           => 'confcheckin-promocodes-all',
            'name'         => 'confcheckin-promocodes-all',
            'label'        => get_string('selectall'),
            'labelclasses' => 'visually-hidden',
        ]));
    }

    /**
     * Adds one promo code's row.
     *
     * @param \stdClass $promocode The promo code record
     * @param string $tickettypename The formatted name of the type it grants
     * @param string $actionshtml The edit, copy and delete icons
     * @param \moodle_url|null $reporturl The promo code report, for a viewer who may see it
     * @return void
     */
    public function add_promocode(
        \stdClass $promocode,
        string $tickettypename,
        string $actionshtml,
        ?\moodle_url $reporturl = null
    ): void {
        global $OUTPUT;

        $uses = self::limit((int) $promocode->timesused, $promocode->maxuses);
        if ($reporturl && $promocode->timesused) {
            $uses = \html_writer::link(new \moodle_url($reporturl, ['code' => $promocode->id]), $uses);
        }
        $this->add_sortable_row(
            [
                'select'      => $OUTPUT->render(new \core\output\checkbox_toggleall(self::TOGGLEGROUP, false, [
                    'id'           => 'confcheckin-promocode-' . $promocode->id,
                    'name'         => 'promocodeids[]',
                    'value'        => $promocode->id,
                    'label'        => get_string('selectpromocode', 'confcheckin', s($promocode->code)),
                    'labelclasses' => 'visually-hidden',
                ])),
                'code'        => s($promocode->code),
                'tickettype'  => $tickettypename,
                'sponsor'     => s((string) $promocode->sponsor),
                'uses'        => $uses,
                'timeexpires' => $promocode->timeexpires ? userdate($promocode->timeexpires) : get_string('never'),
                'actions'     => $actionshtml,
            ],
            [
                'code'        => (string) $promocode->code,
                // Times used; "never expires" sorts after every date.
                'uses'        => (int) $promocode->timesused,
                'timeexpires' => $promocode->timeexpires ? (int) $promocode->timeexpires : PHP_INT_MAX,
            ]
        );
    }
}
