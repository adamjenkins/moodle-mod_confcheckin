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

use mod_confcheckin\local\ticket_category;

/**
 * The ticket categories of an activity (categories.php).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class categories_table extends array_table {
    /**
     * Defines the columns.
     *
     * @param \moodle_url $baseurl The categories page
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct(self::TABLES['categories'], $baseurl, [
            'name'         => get_string('category', 'confcheckin'),
            'maxperuser'   => get_string('categorymaxperuser', 'confcheckin'),
            'isconference' => get_string('categorychecksin', 'confcheckin'),
            'types'        => get_string('categorytypes', 'confcheckin'),
            'actions'      => '',
        ], ['actions']);
    }

    /**
     * Adds one category's row.
     *
     * @param \stdClass $category The confcheckin_category record
     * @param string[] $typenames The names of its ticket types, ready for HTML
     * @param string $actions The edit and delete icons
     * @return void
     */
    public function add_category(\stdClass $category, array $typenames, string $actions): void {
        $this->add_sortable_row([
            'name'         => ticket_category::name($category),
            'maxperuser'   => self::limit(null, $category->maxperuser),
            'isconference' => get_string($category->isconference ? 'yes' : 'no'),
            'types'        => $typenames ? implode('<br>', $typenames) : '-',
            'actions'      => $actions,
        ], [
            'maxperuser'   => $category->maxperuser === null ? PHP_INT_MAX : (int) $category->maxperuser,
            'isconference' => (int) $category->isconference,
        ]);
    }
}
