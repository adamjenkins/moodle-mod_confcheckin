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

namespace mod_confcheckin\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_confcheckin\local\autogrant;
use mod_confcheckin\local\documents;
use mod_confcheckin\local\marker;
use mod_confcheckin\local\placeholder;
use mod_confcheckin\local\ticket_category;

/**
 * Web service: an activity's ticket types, for reading only.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_tickettypes extends external_api {
    /** @var string[] Whole-number columns returned as they are. */
    private const NUMBERS = ['sortorder', 'soldcount'];

    /** @var string[] Columns that are empty when they set no limit or link. */
    private const OPTIONAL = [
        'capacity', 'maxperuser', 'validfrom', 'validto', 'eligibilitygroupid', 'eligibilityenrolid', 'addtogroupid',
    ];

    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The confcheckin course-module id'),
        ]);
    }

    /**
     * Reads the ticket types, in display order.
     *
     * @param int $cmid The confcheckin course-module id
     * @return array[]
     */
    public static function execute(int $cmid): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        $cm = get_coursemodule_from_id('confcheckin', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/confcheckin:managetickettypes', $context);

        $result = [];
        $categories = ticket_category::get_all((int) $cm->instance);
        $types = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $cm->instance], 'sortorder ASC, id ASC');
        foreach ($types as $type) {
            $category = $categories[(int) $type->categoryid] ?? null;
            $row = [
                'id'             => (int) $type->id,
                'name'           => \core_external\util::format_string($type->name, $context),
                'price'          => (string) $type->price,
                'currency'       => $type->currency,
                'visible'        => (bool) $type->visible,
                'presenteronly'  => (bool) $type->presenteronly,
                'categoryid'     => $category ? (int) $category->id : null,
                'category'       => $category ? ticket_category::name($category) : '',
                'categorymaxperuser' => $category && $category->maxperuser !== null ? (int) $category->maxperuser : null,
                'isconference'   => $category && $category->isconference,
                'markertext'     => (string) $type->markertext,
                'hasmarkerimage' => (bool) marker::get_image_file($context, (int) $type->id),
                'placeholder'    => placeholder::wrap(marker::placeholder_name((int) $type->id)),
            ];
            foreach (documents::SWITCHES as $field) {
                $row[$field] = (bool) $type->$field;
            }
            foreach (self::NUMBERS as $field) {
                $row[$field] = (int) $type->$field;
            }
            foreach (self::OPTIONAL as $field) {
                // A capacity of 0 is sold out, not unlimited.
                $row[$field] = $type->$field === null ? null : (int) $type->$field;
            }
            // The lists, and the first of each, which is all that 0.3.0 had.
            foreach (autogrant::sources((int) $type->id) as $field => $ids) {
                $row[$field] = $ids[0] ?? null;
                $row[$field . 's'] = $ids;
            }
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Returns description of method result value.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        $optional = static fn (string $text): external_value
            => new external_value(PARAM_INT, $text, VALUE_REQUIRED, null, NULL_ALLOWED);

        return new external_multiple_structure(new external_single_structure([
            'id'                 => new external_value(PARAM_INT, 'The ticket type id'),
            'name'               => new external_value(PARAM_TEXT, 'Its name'),
            'price'              => new external_value(PARAM_RAW, 'The price now, as a decimal number'),
            'currency'           => new external_value(PARAM_ALPHA, 'The currency code'),
            'visible'            => new external_value(PARAM_BOOL, 'Whether buyers see it'),
            'presenteronly'      => new external_value(PARAM_BOOL, 'Whether only presenters may get it'),
            'sortorder'          => new external_value(PARAM_INT, 'The display order'),
            'soldcount'          => new external_value(PARAM_INT, 'How many tickets of it exist'),
            'capacity'           => $optional('How many there can be; 0 for sold out, null for no limit'),
            'maxperuser'         => $optional('How many one person can hold; null for no limit'),
            'validfrom'          => $optional('Available from this time; null for no start'),
            'validto'            => $optional('Available until this time; null for no end'),
            'issuable'           => new external_value(PARAM_BOOL, 'Whether tickets can be issued now, whatever the dates'),
            'categoryid'         => $optional('Its ticket category; null for none'),
            'category'           => new external_value(PARAM_TEXT, 'The name of its category, or empty'),
            'categorymaxperuser' => $optional('How many tickets of the category one person can have; null for no limit'),
            'isconference'       => new external_value(PARAM_BOOL, 'Whether its category is Conference: it checks people in'),
            'givesbadge'         => new external_value(PARAM_BOOL, 'Whether it gives a badge'),
            'givesticket'        => new external_value(PARAM_BOOL, 'Whether it gives a ticket PDF'),
            'givesreceipt'       => new external_value(PARAM_BOOL, 'Whether it gives a receipt when bought'),
            'givescertificate'   => new external_value(PARAM_BOOL, 'Whether it gives the certificate after check-in'),
            'markertext'         => new external_value(PARAM_TEXT, 'The text of its badge marker, or empty'),
            'hasmarkerimage'     => new external_value(PARAM_BOOL, 'Whether its badge marker has an image'),
            'placeholder'        => new external_value(PARAM_RAW, 'What prints its badge marker in a template'),
            'groupid'            => $optional('The first of groupids'),
            'groupids'           => new external_multiple_structure(
                new external_value(PARAM_INT, 'Group id'),
                'Given to the members of these groups'
            ),
            'enrolid'            => $optional('The first of enrolids'),
            'enrolids'           => new external_multiple_structure(
                new external_value(PARAM_INT, 'Enrolment method instance id'),
                'Given to users of these enrolment methods'
            ),
            'eligibilitygroupid' => $optional('Only members of this group may get it'),
            'eligibilityenrolid' => $optional('Only users of this enrolment method may get it'),
            'addtogroupid'       => $optional('Holders are added to this group'),
        ]));
    }
}
