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

/**
 * External functions and service definitions for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_confcheckin_record_checkin' => [
        'classname'    => 'mod_confcheckin\external\record_checkin',
        'description'  => 'Records a check-in for the ticket identified by a scanned/typed QR token.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:scancheckin',
    ],
    'mod_confcheckin_scan' => [
        'classname'    => 'mod_confcheckin\external\scan',
        'description'  => 'Scans a pass at a checkpoint: admitted, already admitted, or no ticket that admits there.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:scancheckin',
    ],
    'mod_confcheckin_admit_walkin' => [
        'classname'    => 'mod_confcheckin\external\admit_walkin',
        'description'  => 'Lets the person whose pass was just scanned in without a ticket that admits at the checkpoint.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:scancheckin, mod/confcheckin:admitwalkin',
    ],
    'mod_confcheckin_issue_door_ticket' => [
        'classname'    => 'mod_confcheckin\external\issue_door_ticket',
        'description'  => 'Issues a door ticket to the person whose pass was just scanned, and admits them.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:scancheckin, mod/confcheckin:admitwalkin',
    ],
    'mod_confcheckin_sponsor_grant_ticket' => [
        'classname'    => 'mod_confcheckin\external\sponsor_grant_ticket',
        'description'  => 'Gives the sponsor\'s guest ticket to the person whose badge was just scanned.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:grantsponsorticket',
    ],
    'mod_confcheckin_sponsor_undo_ticket' => [
        'classname'    => 'mod_confcheckin\external\sponsor_undo_ticket',
        'description'  => 'Takes back the sponsor\'s guest ticket of the person whose badge was just scanned.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:grantsponsorticket',
    ],
    'mod_confcheckin_toggle_tickettype_visible' => [
        'classname'    => 'mod_confcheckin\external\toggle_tickettype_visible',
        'description'  => 'Sets a ticket type\'s visible flag, for the quick-toggle switch on the Manage ticket types page.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'mod/confcheckin:managetickettypes',
    ],
    'mod_confcheckin_get_templates' => [
        'classname'    => 'mod_confcheckin\external\get_templates',
        'description'  => 'Reads the badge, ticket, receipt and certificate templates of an activity.',
        'type'         => 'read',
        'capabilities' => 'mod/confcheckin:managetemplates',
    ],
    'mod_confcheckin_save_template' => [
        'classname'    => 'mod_confcheckin\external\save_template',
        'description'  => 'Saves one badge, ticket, receipt or certificate template, unless it changed since it was read.',
        'type'         => 'write',
        'capabilities' => 'mod/confcheckin:managetemplates',
    ],
    'mod_confcheckin_preview_template' => [
        'classname'    => 'mod_confcheckin\external\preview_template',
        'description'  => 'Makes the PDF of a template, saved or not, without saving anything.',
        'type'         => 'read',
        'capabilities' => 'mod/confcheckin:managetemplates',
    ],
    'mod_confcheckin_get_tickettypes' => [
        'classname'    => 'mod_confcheckin\external\get_tickettypes',
        'description'  => 'Reads the ticket types of an activity.',
        'type'         => 'read',
        'capabilities' => 'mod/confcheckin:managetickettypes',
    ],
];
