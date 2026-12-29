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

use mod_confcheckin\local\documents;

/**
 * The ticket types of one category (tickettypes.php shows a table per category, owner, 2026-12-29).
 * The tables share one sort: a click on a header sorts every section.
 *
 * The rows are added in the types' manual sort order (sortorder, then id), which decides
 * the "first type" a badge is printed for, and that stays the order shown until a header
 * is clicked, and again after core's "Reset table preferences". Sorting by a header only
 * changes the view: it never writes sortorder. The category menu (the same in the whole
 * table), the badge marker preview and the edit/delete icons are not sortable.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tickettypes_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The ticket type page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['tickettypes'], $baseurl, [
            'name'          => get_string('tickettypename', 'confcheckin'),
            'category'      => get_string('category', 'confcheckin'),
            'price'         => get_string('price', 'confcheckin'),
            'capacity'      => get_string('issuedcapacity', 'confcheckin'),
            'maxperuser'    => get_string('maxperuser', 'confcheckin'),
            'presenteronly' => get_string('presenteronly', 'confcheckin'),
            'visible'       => get_string('visible', 'confcheckin'),
            'issuable'      => get_string('issuable', 'confcheckin'),
            'documents'     => get_string('documents', 'confcheckin'),
            'autogrant'     => get_string('autogrant', 'confcheckin'),
            'eligibility'   => get_string('eligibilityheader', 'confcheckin'),
            'addtogroup'    => get_string('addtogroupheader', 'confcheckin'),
            'marker'        => get_string('markerheader', 'confcheckin'),
            'actions'       => '',
        ], ['category', 'marker', 'actions']);
    }

    /**
     * Prepares the table of one category. The sort preference is read and saved under the shared id
     * first; the rows then get HTML ids of their own.
     *
     * @param int $categoryid The category, or 0 for none
     * @return void
     */
    public function setup_section(int $categoryid): void {
        $this->setup();
        $this->uniqueid .= '-' . $categoryid;
    }

    /**
     * Adds one ticket type's row. Add them in sortorder: that is the default order.
     *
     * @param \stdClass $tickettype The ticket type record
     * @param array $cells Column name => cell HTML, for every column
     * @return void
     */
    public function add_tickettype(\stdClass $tickettype, array $cells): void {
        // Unlimited sorts as more than any number.
        $unlimited = PHP_INT_MAX;
        $this->add_sortable_row($cells, [
            'price'         => (float) $tickettype->price,
            // The number the cell starts with.
            'capacity'      => (int) $tickettype->soldcount,
            'maxperuser'    => $tickettype->maxperuser === null ? $unlimited : (int) $tickettype->maxperuser,
            'presenteronly' => (int) $tickettype->presenteronly,
            'visible'       => (int) $tickettype->visible,
            'issuable'      => (int) $tickettype->issuable,
            // By how many documents the type gives.
            'documents'     => count(array_filter(
                array_keys(documents::FIELDS),
                static fn (string $document): bool => documents::gives($tickettype, $document)
            )),
        ]);
    }
}
