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
 * Capability definitions for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [

    // Required for teachers/managers to be able to add this activity to a course at all
    // (course_allowed_module() checks mod/<name>:addinstance). Same pattern as
    // mod_confsubmissions, mod_confprogram and mod_confscheduler.
    'mod/confcheckin:addinstance' => [
        'riskbitmask'  => RISK_XSS,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/course:manageactivities',
    ],

    // Buy/claim a ticket for this conference instance. A normal participant action, not
    // config/XSS/personal risk in itself. Organisers attend too (owner, 2026-12-29: "everybody can buy").
    'mod/confcheckin:purchase' => [
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'student'        => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Create/edit/delete ticket types and promo codes for this instance (pricing,
    // capacity, presenter-only flag, validity window).
    'mod/confcheckin:managetickettypes' => [
        'riskbitmask'  => RISK_CONFIG,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Use the QR scanner to record a check-in. Flagged RISK_PERSONAL (preflight 7j,
    // 2026-12-05): a scanner sees each holder's full name and changes their check-in state,
    // here and on the check-in report.
    'mod/confcheckin:scancheckin' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // At a checkpoint, let in a person whose badge shows no ticket that admits there (a
    // walk-in), or issue them a door ticket (owner, 2026-12-15: "Let in anyway, issue a free
    // door ticket also sounds pretty good"). Holders of scancheckin alone see the red result
    // without these buttons.
    'mod/confcheckin:admitwalkin' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Give a sponsor's guest tickets by scanning the guest's badge (owner, 2026-12-15). Only
    // the sponsor's staff list (sponsors.php) or managing ticket types lets it be used, so it is
    // allowed to students too: sponsor staff are usually enrolled as participants. Sponsor staff
    // see only the name of the person scanned and the result, never a list of attendees. Group mode
    // does not limit whom they may give a ticket (owner, 2026-12-24).
    'mod/confcheckin:grantsponsorticket' => [
        // RISK_PERSONAL (preflight 7j, 2026-12-16): the result names the person scanned.
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'student'        => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Bulk-download all attendees' badge/ticket PDFs. Flagged RISK_PERSONAL: unlike a
    // single-user download, this exposes other users' personal data in bulk.
    'mod/confcheckin:downloadbadges' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // View the check-in report (user request, 2026-07-08): every enrolled
    // participant's ticket-holding and check-in status, including who hasn't
    // checked in and who holds no ticket at all. Flagged RISK_PERSONAL like
    // downloadbadges above, for the same reason -- a bulk view of many other
    // users' personal data (name, check-in time, ticket-holding), not a
    // single-user self-view. editingteacher/manager only, matching every other
    // organiser-facing capability in this file -- deliberately not plain
    // teacher, same as managetickettypes/scancheckin/downloadbadges/
    // managetemplates.
    'mod/confcheckin:viewreport' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Download your own attendance certificate. A "view/download your own thing"
    // capability, no elevated risk.
    'mod/confcheckin:viewowncertificate' => [
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'student'        => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Edit the TinyMCE badge/ticket/receipt/certificate templates. Flagged RISK_XSS: this
    // is stored rich-text HTML rendered back out later (to PDF, but the same
    // stored-HTML-for-later-display risk class as any other TinyMCE-authored content
    // field, e.g. an intro or abstract).
    'mod/confcheckin:managetemplates' => [
        'riskbitmask'  => RISK_XSS,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // See and correct the amounts on the receipts of bought tickets. Managers only by default:
    // it changes what a document about money says.
    'mod/confcheckin:overridereceipt' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'manager' => CAP_ALLOW,
        ],
    ],
];
