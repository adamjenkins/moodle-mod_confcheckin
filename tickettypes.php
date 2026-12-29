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
 * Ticket type management screen for mod_confcheckin.
 *
 * Ticket types are managed on their own screen, separate from the activity settings
 * form, the same way mod_confsubmissions's tracks.php and mod_confscheduler's room
 * management are.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');
require_once($CFG->libdir . '/filelib.php');

use mod_confcheckin\form\tickettype_form;
use mod_confcheckin\local\autogrant;
use mod_confcheckin\local\documents;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\marker;
use mod_confcheckin\local\placeholder;
use mod_confcheckin\local\receipt_service;
use mod_confcheckin\local\ticket_category;
use mod_confcheckin\table\skippedgrants_table;
use mod_confcheckin\table\tickettypes_table;

$id = required_param('id', PARAM_INT);
$deleteid = optional_param('delete', 0, PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

// The real login/capability/instance check happens inside require_manage() below
// (mirroring mod_confscheduler's scheduler_context_trait pattern); this bare call
// exists only so a static "is there a login check in this file" scan does not flag a
// false positive.
require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_manage($id);

$pageurl = new moodle_url('/mod/confcheckin/tickettypes.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('managetickettypes', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

// Handle deletion, confirmed via sesskey on every state-changing request.
if ($deleteid) {
    require_sesskey();

    $tickettype = instance_helper::require_tickettype_in_instance($confcheckin->id, $deleteid);

    if (!$confirm) {
        echo $OUTPUT->header();
        // The confirmation states what the delete actually affects: issued tickets
        // survive (unchanged behaviour), but the type's promo codes are now
        // cascade-deleted with it -- they previously dangled and failed at
        // redemption with a misleading wrong-entity error (FABLE.md review,
        // 2026-07-09).
        $confirmcontext = (object) [
            'name'       => format_string($tickettype->name),
            'tickets'    => $DB->count_records('confcheckin_ticket', ['tickettypeid' => $tickettype->id]),
            'promocodes' => $DB->count_records('confcheckin_promocode', ['tickettypeid' => $tickettype->id]),
        ];
        echo $OUTPUT->confirm(
            get_string('confirmdeletetickettype', 'confcheckin', $confirmcontext),
            new moodle_url($pageurl, ['delete' => $deleteid, 'confirm' => 1, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    $skipped = ticket_category::skipped_grants((int) $confcheckin->id);
    // Cascade the type's promo codes: a code whose ticket type is gone can never
    // be redeemed again and previously failed with the wrong-entity
    // error:invalidtickettype message (FABLE.md review, 2026-07-09).
    $DB->delete_records('confcheckin_promocode', ['tickettypeid' => $deleteid, 'confcheckin' => $confcheckin->id]);
    // A checkpoint that listed the type no longer does.
    $DB->delete_records('confcheckin_checkpoint_type', ['tickettypeid' => $tickettype->id]);
    autogrant::save((int) $tickettype->id, [], []);
    // A sponsor that gave this type goes with it; its guest tickets stay, as all issued tickets do.
    $sponsors = $DB->get_records('confcheckin_sponsor', ['tickettypeid' => $tickettype->id, 'confcheckin' => $confcheckin->id]);
    foreach ($sponsors as $sponsor) {
        $DB->set_field('confcheckin_ticket', 'sponsorid', null, ['sponsorid' => $sponsor->id]);
        $DB->delete_records('confcheckin_sponsor_staff', ['sponsorid' => $sponsor->id]);
        $DB->delete_records('confcheckin_sponsor', ['id' => $sponsor->id]);
    }
    $DB->delete_records('confcheckin_tickettype', ['id' => $deleteid, 'confcheckin' => $confcheckin->id]);
    marker::delete_image($context, (int) $deleteid);
    // A ticket of the deleted type no longer counts towards its category's limit.
    ticket_category::release((int) $confcheckin->id, $skipped);
    redirect(
        $pageurl,
        get_string('tickettypedeleted', 'confcheckin'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// A switch in the list: can be issued, or a document. A form post and not a web
// service: no web service creates or changes ticket types (owner, 2026-12-26).
$setdocument = optional_param('setdocument', '', PARAM_ALPHA);
if ($setdocument !== '') {
    require_sesskey();
    $typeid = required_param('type', PARAM_INT);
    $on = required_param('gives', PARAM_BOOL);
    documents::set((int) $confcheckin->id, $typeid, $setdocument, $on);
    if ($setdocument === 'issuable' && $on) {
        // Whoever joined a linked group or enrolled while it was off gets their ticket now.
        confcheckin_sync_autogrant((int) $confcheckin->id, $typeid);
    }
    redirect($pageurl);
}

// The category chosen in the list.
$settype = optional_param('settype', 0, PARAM_INT);
if ($settype) {
    require_sesskey();
    $newcategoryid = required_param('category', PARAM_INT);
    $settypenow = instance_helper::require_tickettype_in_instance((int) $confcheckin->id, $settype);
    $heldback = (int) $settypenow->categoryid === $newcategoryid
        ? 0 : ticket_category::count_held_back((int) $confcheckin->id, (int) $settypenow->categoryid);
    if ($heldback && !$confirm) {
        // The menu in the list saves at once, and tickets once issued are taken back one by one.
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmmovetype', 'confcheckin', (object) [
                'name'  => format_string($settypenow->name),
                'count' => $heldback,
            ]),
            new moodle_url($pageurl, [
                'settype' => $settype, 'category' => $newcategoryid, 'confirm' => 1, 'sesskey' => sesskey(),
            ]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    ticket_category::set_type((int) $confcheckin->id, $settype, $newcategoryid);
    redirect($pageurl);
}

// When editing, the ticket type must belong to this instance -- the same
// instance-scoping IDOR check already applied to deletion above.
$edittickettype = null;
if ($editid) {
    $edittickettype = instance_helper::require_tickettype_in_instance($confcheckin->id, $editid);
}

$enroloptions = confcheckin_enrol_options((int) $course->id);
$sources = autogrant::sources($edittickettype ? (int) $edittickettype->id : 0);
foreach (array_diff($sources['enrolid'], array_keys($enroloptions)) as $linkedid) {
    // A chosen method that is disabled now stays selectable, so that saving does not drop it.
    $linked = $DB->get_record('enrol', ['id' => $linkedid, 'courseid' => $course->id]);
    $enrolplugin = $linked ? enrol_get_plugin($linked->enrol) : null;
    if ($enrolplugin) {
        $enroloptions[$linkedid] = $enrolplugin->get_instance_name($linked);
    }
}

$categoryoptions = ticket_category::options((int) $confcheckin->id);

// The posted form names the type too: the options above must be the same when it is saved.
$tickettypeform = new tickettype_form(new moodle_url($pageurl, $editid ? ['edit' => $editid] : []), [
    'editing'      => (bool) $editid,
    'categoryoptions' => $categoryoptions,
    'groupoptions' => confcheckin_group_options((int) $course->id),
    'enroloptions' => $enroloptions,
    'eligibilitygroupoptions' => confcheckin_group_options((int) $course->id, (int) ($edittickettype->eligibilitygroupid ?? 0)),
    'eligibilityenroloptions' => confcheckin_enrol_options((int) $course->id, (int) ($edittickettype->eligibilityenrolid ?? 0)),
]);

// Marker image draft area (MoodleMoot 2027 spec item 4): prepared for a new type
// too, so an image uploaded before a validation error is kept on the re-shown form.
$markerdraftitemid = file_get_submitted_draft_itemid('markerimage_filemanager');
file_prepare_draft_area(
    $markerdraftitemid,
    $context->id,
    'mod_confcheckin',
    marker::FILEAREA,
    $edittickettype ? (int) $edittickettype->id : null,
    marker::filemanager_options()
);
$tickettypeform->set_data((object) ['markerimage_filemanager' => $markerdraftitemid]);

if ($edittickettype) {
    $tickettypeform->set_data((object) [
        'markertext'    => $edittickettype->markertext ?? '',
        'markerimage_filemanager' => $markerdraftitemid,
        'tickettypeid'  => $edittickettype->id,
        'name'          => $edittickettype->name,
        'price'         => $edittickettype->price,
        'currency'      => $edittickettype->currency,
        'capacity'      => $edittickettype->capacity,
        'maxperuser'    => $edittickettype->maxperuser,
        'presenteronly' => $edittickettype->presenteronly,
        'validfrom'     => $edittickettype->validfrom,
        'validto'       => $edittickettype->validto,
        'showavailability' => $edittickettype->showavailability,
        'description'    => $edittickettype->description,
        'showprice'      => $edittickettype->showprice,
        'showleft'       => $edittickettype->showleft,
        'showmaxperuser' => $edittickettype->showmaxperuser,
        'sortorder'     => $edittickettype->sortorder,
        'visible'       => $edittickettype->visible,
        'issuable'            => $edittickettype->issuable,
        'categoryid'          => $edittickettype->categoryid ?? 0,
        'givesbadge'          => $edittickettype->givesbadge,
        'givesticket'         => $edittickettype->givesticket,
        'givesreceipt'        => $edittickettype->givesreceipt,
        'givescertificate'    => $edittickettype->givescertificate,
        'groupids'            => $sources['groupid'],
        'enrolids'            => $sources['enrolid'],
        'eligibilitygroupid'  => $edittickettype->eligibilitygroupid ?? 0,
        'eligibilityenrolid'  => $edittickettype->eligibilityenrolid ?? 0,
        'addtogroupid'        => $edittickettype->addtogroupid ?? 0,
    ]);
}

if ($tickettypeform->is_cancelled()) {
    redirect($pageurl);
} else if ($formdata = $tickettypeform->get_data()) {
    $tickettypeid = (int) ($formdata->tickettypeid ?? 0);

    $price = confcheckin_parse_price((string) $formdata->price);
    $capacityraw = trim((string) $formdata->capacity);
    $maxperuserraw = trim((string) $formdata->maxperuser);

    $groupids = tickettype_form::selected_ids($formdata->groupids ?? []);
    $enrolids = tickettype_form::selected_ids($formdata->enrolids ?? []);
    $eligibilitygroupid = !empty($formdata->eligibilitygroupid) ? (int) $formdata->eligibilitygroupid : null;
    $eligibilityenrolid = !empty($formdata->eligibilityenrolid) ? (int) $formdata->eligibilityenrolid : null;
    $addtogroupid = !empty($formdata->addtogroupid) ? (int) $formdata->addtogroupid : null;

    // Re-verify server-side that groupids/enrolids/eligibilitygroupid/eligibilityenrolid/
    // addtogroupid belong to this course, even though tickettype_form::validation()
    // already checked them against the rendered select options -- the same "never
    // trust a stored/submitted id transitively without re-verifying" rule this file
    // already applies to tickettypeid above.
    foreach (['groups' => $groupids, 'enrol' => $enrolids] as $sourcetable => $sourceids) {
        foreach ($sourceids as $sourceid) {
            if (!$DB->record_exists($sourcetable, ['id' => $sourceid, 'courseid' => $course->id])) {
                throw new \moodle_exception('error:invalidautogrant', 'confcheckin');
            }
        }
    }
    // A requirement the type has now may name a group or method that is gone: it stays as it is.
    $current = $edittickettype && (int) $edittickettype->id === $tickettypeid ? $edittickettype : null;
    if (
        $eligibilitygroupid !== null && $eligibilitygroupid !== (int) ($current->eligibilitygroupid ?? 0)
            && !$DB->record_exists('groups', ['id' => $eligibilitygroupid, 'courseid' => $course->id])
    ) {
        throw new \moodle_exception('error:invalidautogrant', 'confcheckin');
    }
    if (
        $eligibilityenrolid !== null && $eligibilityenrolid !== (int) ($current->eligibilityenrolid ?? 0)
            && !$DB->record_exists('enrol', ['id' => $eligibilityenrolid, 'courseid' => $course->id])
    ) {
        throw new \moodle_exception('error:invalidautogrant', 'confcheckin');
    }
    if ($addtogroupid !== null && !$DB->record_exists('groups', ['id' => $addtogroupid, 'courseid' => $course->id])) {
        throw new \moodle_exception('error:invalidautogrant', 'confcheckin');
    }

    $categoryid = !empty($formdata->categoryid)
        ? (int) ticket_category::require_in_instance((int) $confcheckin->id, (int) $formdata->categoryid)->id
        : null;

    $record = (object) [
        'confcheckin'         => $confcheckin->id,
        'name'                => $formdata->name,
        'price'               => number_format($price, 2, '.', ''),
        'currency'            => $formdata->currency,
        'capacity'            => $capacityraw === '' ? null : (int) $capacityraw,
        'maxperuser'          => $maxperuserraw === '' ? null : (int) $maxperuserraw,
        'presenteronly'       => (int) $formdata->presenteronly,
        'validfrom'           => !empty($formdata->validfrom) ? (int) $formdata->validfrom : null,
        'validto'             => !empty($formdata->validto) ? (int) $formdata->validto : null,
        'showavailability'    => (int) $formdata->showavailability,
        'description'         => trim($formdata->description) === '' ? null : trim($formdata->description),
        'showprice'           => (int) $formdata->showprice,
        'showleft'            => (int) !empty($formdata->showleft),
        'showmaxperuser'      => (int) $formdata->showmaxperuser,
        'sortorder'           => (int) $formdata->sortorder,
        'visible'             => (int) $formdata->visible,
        'issuable'            => (int) $formdata->issuable,
        'categoryid'          => $categoryid,
        'givesbadge'          => (int) $formdata->givesbadge,
        'givesticket'         => (int) $formdata->givesticket,
        'givesreceipt'        => (int) $formdata->givesreceipt,
        'givescertificate'    => (int) $formdata->givescertificate,
        'eligibilitygroupid'  => $eligibilitygroupid,
        'eligibilityenrolid'  => $eligibilityenrolid,
        'addtogroupid'        => $addtogroupid,
        'markertext'          => trim((string) ($formdata->markertext ?? '')) !== '' ? trim((string) $formdata->markertext) : null,
        'timemodified'        => time(),
    ];

    $wasediting = (bool) $tickettypeid;
    $skipped = [];

    if ($wasediting) {
        // Re-verify server-side that the submitted id still belongs to this instance,
        // even though the hidden field was originally populated from a checked lookup:
        // it is client-supplied and must never be trusted on its own.
        $before = instance_helper::require_tickettype_in_instance($confcheckin->id, $tickettypeid);
        if ((int) $before->categoryid !== (int) $categoryid) {
            $skipped = ticket_category::skipped_grants((int) $confcheckin->id);
        }
        $record->id = $tickettypeid;
        $DB->update_record('confcheckin_tickettype', $record);
    } else {
        $record->timecreated = time();
        $record->soldcount = 0;
        $tickettypeid = $DB->insert_record('confcheckin_tickettype', $record);
    }

    autogrant::save((int) $tickettypeid, $groupids, $enrolids);
    ticket_category::release((int) $confcheckin->id, $skipped);

    file_save_draft_area_files(
        $formdata->markerimage_filemanager,
        $context->id,
        'mod_confcheckin',
        marker::FILEAREA,
        (int) $tickettypeid,
        marker::filemanager_options()
    );

    // A big marker image is saved as uploaded, never refused or resized (owner,
    // 2026-12-05), but it is embedded in every badge PDF, so warn about it now and offer
    // the optional "Shrink this image" action; the ticket type list keeps showing both
    // while it stays.
    $markerfile = marker::get_image_file($context, (int) $tickettypeid);
    if ($markerfile && marker::is_image_too_large($markerfile)) {
        $record->id = (int) $tickettypeid;
        \core\notification::warning(
            marker::large_image_warning($markerfile, (string) $record->name) . ' '
                . marker::shrink_button($markerfile, $record)
        );
    }

    // Retroactively grant to CURRENT group members/enrolled users -- without this,
    // only someone who joins/enrols AFTER this save would ever receive a ticket via
    // classes/observer.php's real-time handlers (Phase 4.5 follow-up).
    confcheckin_sync_autogrant((int) $confcheckin->id, (int) $tickettypeid);

    redirect(
        $pageurl,
        get_string($wasediting ? 'tickettypeupdated' : 'tickettypeadded', 'confcheckin'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// The confirm dialogue of the "Shrink this image" buttons (in the list and in a queued
// size warning, whose copy is cleaned of its data-* attributes and borrows them from the
// list's button); without JavaScript each button opens shrinkmarker.php's confirm page.
$PAGE->requires->js_call_amd('mod_confcheckin/shrinkmarker', 'init');

// The activity name is already shown by core's page/activity header (see view.php).
$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managetickettypes', 'confcheckin'), $headinglevel);
echo html_writer::tag(
    'p',
    html_writer::link(
        new moodle_url('/mod/confcheckin/orphanedtickets.php', ['id' => $cm->id]),
        get_string('orphanedtickets', 'confcheckin')
    ) . ' | ' . html_writer::link(
        new moodle_url('/mod/confcheckin/categories.php', ['id' => $cm->id]),
        get_string('managecategories', 'confcheckin')
    ) . (has_capability('mod/confcheckin:viewreport', $context) ? ' | ' . html_writer::link(
        new moodle_url('/mod/confcheckin/report.php', ['id' => $cm->id]),
        get_string('ticketreport', 'confcheckin')
    ) : '')
);

$tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id], 'sortorder ASC, id ASC');

if ($tickettypes) {
    if (!ticket_category::conference_type_ids((int) $confcheckin->id)) {
        echo $OUTPUT->notification(get_string('noconferencetypes', 'confcheckin'), 'info');
    }
    $groupnames = groups_get_all_groups($course->id, 0, 0, 'g.id, g.name');

    // A table per category (owner, 2026-12-29), Conference first; types without one come last.
    // Every data column sortable (owner, 2026-12-05); the manual sortorder stays the
    // default view and header sorting never changes it: classes/table/tickettypes_table.php.
    $categories = ticket_category::get_all((int) $confcheckin->id);
    $tables = [];
    foreach (array_unique(array_map('intval', array_column($tickettypes, 'categoryid'))) as $categoryid) {
        $tables[$categoryid] = new tickettypes_table($pageurl);
        $tables[$categoryid]->setup_section($categoryid);
    }

    foreach ($tickettypes as $tickettype) {
        // Issued so far, out of how many (owner, 2026-12-26).
        $capacitylabel = tickettypes_table::limit((int) $tickettype->soldcount, $tickettype->capacity);
        $maxperuserlabel = tickettypes_table::limit(null, $tickettype->maxperuser);

        // One line per group or enrolment method.
        $autogrants = [];
        $sources = autogrant::sources((int) $tickettype->id);
        foreach ($sources['groupid'] as $groupid) {
            $groupname = $groupnames[$groupid]->name ?? null;
            $autogrants[] = get_string(
                'autograntgroupvalue',
                'confcheckin',
                $groupname !== null ? format_string($groupname) : get_string('deletedgroup', 'confcheckin')
            );
        }
        foreach ($sources['enrolid'] as $enrolid) {
            $enrolinstance = $DB->get_record('enrol', ['id' => $enrolid]);
            $enrolplugin = $enrolinstance ? enrol_get_plugin($enrolinstance->enrol) : null;
            $enrolname = $enrolplugin ? $enrolplugin->get_instance_name($enrolinstance) : null;
            $autogrants[] = get_string('autograntenrolvalue', 'confcheckin', $enrolname ?? '?');
        }
        $autograntlabel = $autogrants ? implode('<br>', $autogrants) : '-';

        $eligibilitylabel = '-';
        if (!empty($tickettype->eligibilitygroupid)) {
            $groupname = $groupnames[$tickettype->eligibilitygroupid]->name ?? null;
            $eligibilitylabel = get_string(
                'eligibilitygroupvalue',
                'confcheckin',
                $groupname !== null ? format_string($groupname) : get_string('deletedgroup', 'confcheckin')
            );
        } else if (!empty($tickettype->eligibilityenrolid)) {
            $enrolinstance = $DB->get_record('enrol', ['id' => $tickettype->eligibilityenrolid]);
            $enrolplugin = $enrolinstance ? enrol_get_plugin($enrolinstance->enrol) : null;
            $enrolname = $enrolplugin ? $enrolplugin->get_instance_name($enrolinstance) : null;
            $eligibilitylabel = get_string('eligibilityenrolvalue', 'confcheckin', $enrolname ?? '?');
        }

        $addtogrouplabel = '-';
        if (!empty($tickettype->addtogroupid)) {
            $groupname = $groupnames[$tickettype->addtogroupid]->name ?? null;
            $addtogrouplabel = $groupname !== null
                ? format_string($groupname)
                : get_string('deletedgroup', 'confcheckin');
        }

        $editurl = new moodle_url($pageurl, ['edit' => $tickettype->id]);
        $editlink = $OUTPUT->action_icon(
            $editurl,
            new pix_icon('t/edit', get_string('edit')),
            null,
            ['title' => get_string('edit')]
        );

        $deleteurl = new moodle_url($pageurl, ['delete' => $tickettype->id, 'sesskey' => sesskey()]);
        $deletelink = $OUTPUT->action_icon(
            $deleteurl,
            new pix_icon('t/delete', get_string('delete')),
            null,
            ['title' => get_string('delete')]
        );

        // A switch, not a static Yes/No, so visibility can be toggled without leaving
        // this page (user request, 2026-07-10) -- wired by amd/src/tickettype_toggle.js
        // via the mod_confcheckin_toggle_tickettype_visible AJAX external function.
        $visibleswitch = html_writer::div(
            html_writer::empty_tag('input', [
                'type'                => 'checkbox',
                'class'               => 'form-check-input mod_confcheckin-tickettype-visible-toggle',
                'id'                  => 'mod_confcheckin-tickettype-visible-' . $tickettype->id,
                'data-cmid'           => $cm->id,
                'data-tickettypeid'   => $tickettype->id,
                'checked'             => $tickettype->visible ? 'checked' : null,
            ]) . html_writer::tag(
                'label',
                html_writer::span(get_string('visible', 'confcheckin'), 'visually-hidden'),
                ['class' => 'form-check-label', 'for' => 'mod_confcheckin-tickettype-visible-' . $tickettype->id]
            ),
            'form-check form-switch'
        );

        $tables[(int) $tickettype->categoryid]->add_tickettype($tickettype, [
            'name'          => format_string($tickettype->name),
            'price'         => \core_payment\helper::get_cost_as_string((float) $tickettype->price, $tickettype->currency),
            'capacity'      => $capacitylabel,
            'maxperuser'    => $maxperuserlabel,
            'presenteronly' => $tickettype->presenteronly ? get_string('yes') : get_string('no'),
            'visible'       => $visibleswitch,
            'issuable'      => confcheckin_type_switch(
                $pageurl,
                $tickettype,
                'issuable',
                get_string('issuable', 'confcheckin'),
                true
            ),
            'category'      => confcheckin_category_select($pageurl, $tickettype, $categoryoptions),
            'documents'     => implode('', array_map(
                fn(string $document): string => confcheckin_type_switch(
                    $pageurl,
                    $tickettype,
                    $document,
                    get_string($document, 'confcheckin')
                ),
                array_keys(documents::FIELDS)
            )),
            'autogrant'     => $autograntlabel,
            'eligibility'   => $eligibilitylabel,
            'addtogroup'    => $addtogrouplabel,
            'marker'        => confcheckin_marker_cell($context, $tickettype),
            'actions'       => $editlink . ' ' . $deletelink,
        ]);
    }

    $PAGE->requires->js_call_amd('mod_confcheckin/tickettype_toggle', 'init');
    foreach ($categories + [0 => null] as $categoryid => $category) {
        if (!$category && !isset($tables[0])) {
            continue;
        }
        echo $OUTPUT->heading(
            $category ? ticket_category::name($category) : get_string('categorynone', 'confcheckin'),
            $headinglevel + 1,
            'mt-5'
        );
        if (!$category) {
            $limit = get_string('categorynone_desc', 'confcheckin');
        } else if ($category->maxperuser === null) {
            $limit = get_string('categorylimitnone', 'confcheckin');
        } else {
            $limit = get_string('categorylimit', 'confcheckin', (int) $category->maxperuser);
        }
        echo html_writer::tag('p', $limit);
        if (isset($tables[$categoryid])) {
            $tables[$categoryid]->print_table();
        } else {
            echo html_writer::tag('p', get_string('categoryempty', 'confcheckin'), ['class' => 'text-muted']);
        }
    }

    // Auto-grants held back by a category's limit, for the organiser to see.
    $skippedtable = new skippedgrants_table($pageurl);
    $skippedtable->setup();
    $skipped = 0;
    foreach (ticket_category::skipped_grants((int) $confcheckin->id) as $grant) {
        $person = core_user::get_user($grant->userid);
        if (
            $person && !$person->deleted
                && instance_helper::can_access_holder($cm, $context, $grant->userid, (int) $USER->id)
        ) {
            $skippedtable->add_grant($person, $grant, (int) $course->id);
            $skipped++;
        }
    }
    if ($skipped) {
        echo $OUTPUT->heading(get_string('skippedgrants', 'confcheckin'), $headinglevel + 1);
        echo html_writer::tag('p', get_string('skippedgrants_desc', 'confcheckin'));
        $skippedtable->print_table();
    }
} else {
    echo $OUTPUT->notification(get_string('notickettypes', 'confcheckin'), 'info');
}

echo $OUTPUT->heading(
    $editid ? get_string('edittickettype', 'confcheckin') : get_string('addtickettype', 'confcheckin'),
    $headinglevel + 1
);
$unrecorded = $edittickettype && $edittickettype->givesreceipt ? receipt_service::count_unrecorded((int) $edittickettype->id) : 0;
if ($unrecorded) {
    // Not bought here, or before amounts were stored: these receipts follow the price below.
    echo $OUTPUT->notification(get_string('unrecordedamounts', 'confcheckin', $unrecorded), 'warning');
}
$tickettypeform->display();

echo $OUTPUT->footer();

/**
 * Gives a ticket type's automatic tickets to everyone who should have one, and warns when the type
 * is too full for all of them.
 *
 * @param int $confcheckinid The activity
 * @param int $tickettypeid The ticket type, of this activity
 * @return void
 */
function confcheckin_sync_autogrant(int $confcheckinid, int $tickettypeid): void {
    $missed = autogrant::sync($confcheckinid, $tickettypeid)['missed'];
    if ($missed) {
        \core\notification::warning(get_string('autograntmissed', 'confcheckin', $missed));
    }
}

/**
 * One switch of a ticket type in the list: a small form, sent when the switch is flipped
 * (amd/src/tickettype_toggle.js), or by its button without JavaScript.
 *
 * @param moodle_url $pageurl The ticket type page
 * @param stdClass $tickettype The confcheckin_tickettype record
 * @param string $switch A key of documents::SWITCHES
 * @param string $label The switch's name
 * @param bool $hidelabel Whether only screen readers get the name (the column header shows it)
 * @return string HTML
 */
function confcheckin_type_switch(
    moodle_url $pageurl,
    stdClass $tickettype,
    string $switch,
    string $label,
    bool $hidelabel = false
): string {
    $on = !empty($tickettype->{documents::SWITCHES[$switch]});
    $id = 'mod_confcheckin-switch-' . $switch . '-' . $tickettype->id;
    $fields = ['setdocument' => $switch, 'type' => $tickettype->id, 'gives' => (int) !$on, 'sesskey' => sesskey()];
    $content = '';
    foreach ($fields as $name => $value) {
        $content .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    $content .= html_writer::empty_tag('input', [
        'type'         => 'checkbox',
        'role'         => 'switch',
        'class'        => 'form-check-input mod_confcheckin-document-toggle',
        'id'           => $id,
        'checked'      => $on ? 'checked' : null,
        // Firefox would keep a flipped switch over a reload.
        'autocomplete' => 'off',
    ]);
    $typename = ' (' . format_string($tickettype->name) . ')';
    $content .= html_writer::tag(
        'label',
        $hidelabel
            ? html_writer::span($label . $typename, 'visually-hidden')
            : $label . html_writer::span($typename, 'visually-hidden'),
        ['class' => 'form-check-label', 'for' => $id]
    );
    $content .= html_writer::tag(
        'noscript',
        html_writer::tag('button', get_string('update'), ['type' => 'submit', 'class' => 'btn btn-link btn-sm p-0 ms-1'])
    );
    return html_writer::tag('form', $content, [
        'method' => 'post',
        'action' => $pageurl->out(false),
        'class'  => 'form-check form-switch text-nowrap mb-1',
    ]);
}

/**
 * The category menu of a ticket type in the list: a small form, sent when another one is chosen.
 *
 * @param moodle_url $pageurl The ticket type page
 * @param stdClass $tickettype The confcheckin_tickettype record
 * @param string[] $options Category id => name, with 0 for none
 * @return string HTML
 */
function confcheckin_category_select(moodle_url $pageurl, stdClass $tickettype, array $options): string {
    global $OUTPUT;
    $select = new single_select(
        new moodle_url($pageurl, ['settype' => $tickettype->id, 'sesskey' => sesskey()]),
        'category',
        $options,
        (int) $tickettype->categoryid,
        null,
        'mod_confcheckin-category-' . $tickettype->id
    );
    $select->method = 'post';
    $select->set_label(
        get_string('category', 'confcheckin') . ' (' . format_string($tickettype->name) . ')',
        ['class' => 'visually-hidden']
    );
    return $OUTPUT->render($select);
}

/**
 * The "Badge marker" cell of the ticket type table: the marker image (served by
 * confcheckin_pluginfile()), the marker text and the placeholder that prints them.
 *
 * @param context_module $context The activity's module context
 * @param stdClass $tickettype The confcheckin_tickettype record
 * @return string HTML
 */
function confcheckin_marker_cell(context_module $context, stdClass $tickettype): string {
    $parts = [];
    $file = marker::get_image_file($context, (int) $tickettype->id);
    if ($file) {
        $url = marker::preview_url($context, $file);
        $parts[] = html_writer::empty_tag('img', [
            'src'   => $url->out(false),
            'alt'   => get_string('markerimage', 'confcheckin'),
            'class' => 'mod_confcheckin-marker-preview',
        ]);
        if (marker::is_image_too_large($file)) {
            $parts[] = html_writer::span(
                get_string('markerimagetoolargeshort', 'confcheckin', display_size((int) $file->get_filesize())),
                'badge bg-warning text-dark mod_confcheckin-marker-toolarge'
            );
            $parts[] = marker::shrink_button($file, $tickettype);
        }
    }
    if (trim((string) ($tickettype->markertext ?? '')) !== '') {
        $parts[] = html_writer::span(s($tickettype->markertext), 'mod_confcheckin-marker-text');
    }
    $parts[] = html_writer::tag('code', s(placeholder::wrap(marker::placeholder_name((int) $tickettype->id))));

    return implode(' ', $parts);
}
