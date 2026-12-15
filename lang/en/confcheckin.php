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
 * Language strings for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addcheckpoint'] = 'Add checkpoint';
$string['addpromocode'] = 'Add promo code';
$string['addtickettype'] = 'Add ticket type';
$string['addtogroup'] = 'Add ticket holders to group';
$string['addtogroup_help'] = 'Every user issued a ticket of this type is added to the chosen course group.';
$string['addtogroupheader'] = 'Add to group';
$string['addtogroupheader_help'] = 'Automatically add a user to a course group the moment they are issued a ticket of this type (purchase, free, promo redemption, or auto-grant) -- the opposite direction from "Auto-grant" above, which grants a ticket FROM group membership. If they already belong to the group, nothing changes. Leaving a group afterwards does not revoke the ticket, and losing the ticket does not remove them from the group.';
$string['admittedcount'] = 'People admitted';
$string['affiliationformat'] = '{$a->institution}, {$a->department}';
$string['alreadycheckedin'] = 'Already checked in';
$string['autogrant'] = 'Auto-grant';
$string['autogrant_help'] = 'Automatically issue a free ticket of this type to a user the moment they join a specific course group, or are enrolled via a specific enrolment method -- useful for e.g. comping a ticket to a "Volunteers" group or a specific self-enrolment key. Choose at most one of the two below. Saving this also immediately grants a ticket to every CURRENT member/enrolled user, not just future ones. If someone later leaves the group or is unenrolled, their ticket is left alone -- see "Orphaned tickets" for a report of tickets whose granting condition no longer holds, with a manual revoke option.';
$string['autograntenrol'] = 'Auto-grant via enrolment method';
$string['autograntenrolvalue'] = 'Enrolment: {$a}';
$string['autograntgroup'] = 'Auto-grant via group';
$string['autograntgroupvalue'] = 'Group: {$a}';
$string['availabletickettypes'] = 'Available ticket types';
$string['badge'] = 'Badge';
$string['bleed'] = 'Bleed for print shops';
$string['bleed_help'] = 'How far the badge\'s artwork runs past the cut edge, on every side, for a print shop: printers trim the sheet after printing, and art that stops exactly at the edge can leave a white sliver. With a bleed, design the template for the cut size plus the bleed on every side (a 100 × 148 mm card with a 5 mm bleed is 110 × 158 mm; the margin counts from that outer edge), let backgrounds and bands run to its edge, and keep text, logos and the QR code at least 5 mm inside the cut edge (bleed + 5 mm from the template\'s edge). "Print all badges (one PDF ...)" and the blank badge stock then come on the print shop\'s sheet: the cut size plus the bleed, with crop marks outside the bleed, and the PDF\'s trim and bleed boxes set. A single badge or ticket, and the details-only overprint, are the cut size. None keeps every PDF the cut size, as before.';
$string['bleedmm'] = '{$a} mm';
$string['bleednone'] = 'None';
$string['buyticket'] = 'Buy ticket';
$string['cachedef_promoattempts'] = 'Wrong promo code attempts per user and activity';
$string['cameraerror'] = 'Could not access the camera.';
$string['cameraerror_denied'] = 'Camera access was denied. Check this browser/site\'s camera permission setting and reload the page.';
$string['cameraerror_insecurecontext'] = 'The camera scanner requires a secure (HTTPS) connection.';
$string['cameraerror_notfound'] = 'No camera could be found on this device.';
$string['cameraerror_notsupported'] = 'This browser does not support camera access.';
$string['capacity'] = 'Capacity';
$string['capacity_help'] = 'The maximum number of tickets of this type that can ever be issued. Leave blank for no limit.';
$string['certificate'] = 'Certificate';
$string['changecheckpoint'] = 'Change checkpoint';
$string['checkedin'] = 'Checked in';
$string['checkin'] = 'Check in';
$string['checkinreport'] = 'Check-in report';
$string['checkinreport_help'] = 'Every participant enrolled in this course, showing whether they hold a ticket for this activity and whether they have checked in. People who have not checked in yet, and people with no ticket, are listed too.';
$string['checkintime'] = 'Check-in time';
$string['checkpointalltypes'] = 'Any ticket of this activity';
$string['checkpointalltypes_help'] = 'Any ticket of this activity admits here, including ticket types added later. Untick to choose the ticket types that admit.';
$string['checkpointdeleted'] = 'Checkpoint deleted.';
$string['checkpointmode'] = 'Admits a person';
$string['checkpointmode:daily'] = 'Once a day';
$string['checkpointmode:once'] = 'Once';
$string['checkpointmode_help'] = 'Once: the second scan of the same person shows amber, already admitted. Once a day: each day of the event starts afresh (days in the site\'s time zone).';
$string['checkpointname'] = 'Checkpoint';
$string['checkpointreport'] = 'Checkpoint report';
$string['checkpointsaved'] = 'Checkpoint saved.';
$string['checkpointtypes'] = 'Ticket types that admit';
$string['choosecheckpoint'] = 'Where is this device scanning?';
$string['confcheckin:addinstance'] = 'Add a new Conference check-in activity';
$string['confcheckin:admitwalkin'] = 'Let people in without a ticket, or issue door tickets, at a checkpoint';
$string['confcheckin:downloadbadges'] = 'Bulk-download all attendees\' badge/ticket PDFs';
$string['confcheckin:managetemplates'] = 'Edit badge/ticket/receipt/certificate templates';
$string['confcheckin:managetickettypes'] = 'Manage ticket types and promo codes';
$string['confcheckin:purchase'] = 'Buy or claim a ticket';
$string['confcheckin:scancheckin'] = 'Use the QR scanner to record a check-in';
$string['confcheckin:viewowncertificate'] = 'Download your own attendance certificate';
$string['confcheckin:viewreport'] = 'View the check-in report';
$string['confirmdeletecheckpoint'] = 'Delete the checkpoint "{$a->name}"? Its {$a->scans} recorded scans are deleted with it, including the check-ins that earn certificates if it counts for attendance.';
$string['confirmdeletepromocode'] = 'Delete the promo code "{$a}"? Tickets already issued with it are not affected.';
$string['confirmdeletetickettype'] = 'Delete the ticket type "{$a->name}"? Its {$a->promocodes} promo code(s) will be deleted with it; the {$a->tickets} ticket(s) already issued for it are not affected.';
$string['confirmrevoketicket'] = 'Revoke {$a}\'s ticket? This permanently deletes it (and any recorded check-in); their QR code will stop working.';
$string['confprogramcmid'] = 'Conference program activity';
$string['confprogramcmid_help'] = 'The Conference program activity to check presenter-ticket eligibility against: a user is eligible for a "presenter only" ticket type if they are a listed speaker (by their Moodle account, not a manually-entered co-presenter) on at least one submission that activity has accepted. Optional -- if left unset, "presenter only" ticket types can never be bought or claimed by anyone.';
$string['countsforattendance'] = 'Counts for attendance';
$string['countsforattendance_help'] = 'Being admitted here proves the person attended in person, which earns their certificate. Usually the conference entry, not a reception.';
$string['currency'] = 'Currency';
$string['defaultcheckpoint'] = 'Check-in';
$string['defaulttemplate:attended'] = 'attended {$a}';
$string['defaulttemplate:certificatetitle'] = 'Certificate of Attendance';
$string['defaulttemplate:certifiesthat'] = 'This certifies that';
$string['defaulttemplate:cost'] = 'Amount: {$a}';
$string['defaulttemplate:origin'] = 'How obtained: {$a}';
$string['defaulttemplate:receiptfor'] = 'Receipt for: {$a}';
$string['defaulttemplate:tickettype'] = 'Ticket type: {$a}';
$string['deletedgroup'] = '(deleted group)';
$string['delimiterend'] = 'Closing delimiter';
$string['delimiterend_desc'] = 'The closing delimiter for a template placeholder, e.g. the `]]` in `[[fullname]]`. Changing this after templates have already been authored requires updating those templates to use the new delimiter -- their existing placeholders (in the old delimiter) will otherwise simply stop being recognised.';
$string['delimiterstart'] = 'Opening delimiter';
$string['delimiterstart_desc'] = 'The opening delimiter for a template placeholder, e.g. the `[[` in `[[fullname]]`.';
$string['doornote'] = 'Note for a door ticket (optional)';
$string['downloadall'] = 'Download all {$a}s';
$string['editcheckpoint'] = 'Edit checkpoint';
$string['editpromocode'] = 'Edit promo code';
$string['edittickettype'] = 'Edit ticket type';
$string['eligibilityenrol'] = 'Require enrolment method';
$string['eligibilityenrol_help'] = 'Restrict this ticket type so only a user enrolled in this course via the chosen enrolment method may purchase or claim it. Choose at most one of this or "Require group membership" below.';
$string['eligibilityenrolvalue'] = 'Enrolment: {$a}';
$string['eligibilitygroup'] = 'Require group membership';
$string['eligibilitygroup_help'] = 'Restrict this ticket type so only a member of the chosen course group may purchase or claim it. Choose at most one of this or "Require enrolment method" below.';
$string['eligibilitygroupvalue'] = 'Group: {$a}';
$string['eligibilityheader'] = 'Eligibility';
$string['eligibilityheader_help'] = 'Optionally restrict who may purchase or claim this ticket type to members of a specific course group, or users enrolled via a specific enrolment method -- distinct from "Auto-grant" above, which issues a ticket automatically rather than gating self-service purchase. A promo code redemption bypasses this restriction entirely, same as "Presenter-only" above.';
$string['error:autograntexclusive'] = 'Choose auto-grant via a group OR an enrolment method, not both.';
$string['error:certificatenotready'] = 'This ticket has not been checked in yet, so no certificate is available.';
$string['error:checkpointnotypes'] = 'Choose at least one ticket type, or tick "Any ticket of this activity".';
$string['error:eligibilityexclusive'] = 'Choose an eligibility requirement via a group OR an enrolment method, not both.';
$string['error:fractionalzerodecimal'] = 'This currency does not use decimal places -- enter a whole number (e.g. 500, not 500.50).';
$string['error:invalidautogrant'] = 'That group or enrolment method does not belong to this course.';
$string['error:invalidcapacity'] = 'Capacity must be a whole number of 1 or more, or left blank for unlimited.';
$string['error:invalidcheckpoint'] = 'That checkpoint is not part of this activity.';
$string['error:invalidconfprogramcmid'] = 'That is not a Conference program activity in this course.';
$string['error:invalidcurrency'] = 'Choose a valid currency.';
$string['error:invalidmaxperuser'] = 'Max tickets per user must be a whole number of 1 or more, or left blank for unlimited.';
$string['error:invalidmaxuses'] = 'Maximum uses must be a whole number of 1 or more, or left blank for unlimited.';
$string['error:invalidpaymentaccount'] = 'Choose a payment account that is available in this course.';
$string['error:invalidprice'] = 'Enter a valid, non-negative price, e.g. 0.00 or 49.99.';
$string['error:invalidpromocode'] = 'That promo code is not valid.';
$string['error:invalidqrtoken'] = 'That QR code was not recognised.';
$string['error:invalidtemplatetype'] = 'That is not a recognised template type.';
$string['error:invalidticket'] = 'That ticket could not be found.';
$string['error:invalidtickettype'] = 'That ticket type could not be found.';
$string['error:layersmove'] = 'The badges cannot be split into print layers: the badges of {$a->names} would move the template\'s static content (a long name or talk list pushes it down, or holder text shares a line with static text). Give the holder\'s content fixed-height areas in the badge template, or print these badges in full.';
$string['error:layersmovemore'] = 'The badges cannot be split into print layers: the badges of {$a->names} and {$a->more} more would move the template\'s static content (a long name or talk list pushes it down, or holder text shares a line with static text). Give the holder\'s content fixed-height areas in the badge template, or print these badges in full.';
$string['error:layersplit'] = 'This badge template cannot be split into print layers. Print the badges in full.';
$string['error:maxperuserexceeded'] = 'You already hold the maximum number of tickets of this type.';
$string['error:noattendancecheckpoint'] = 'No checkpoint of this activity counts for attendance. Mark one on the Checkpoints page.';
$string['error:nopaymentaccount'] = 'This activity has no payment account configured yet, so paid ticket types cannot currently be purchased. Contact the course organiser.';
$string['error:noreceiptforfree'] = 'No receipt is generated for a free or promo-code ticket, since nothing was paid.';
$string['error:notavailable'] = 'This ticket type is not currently available.';
$string['error:noteligible'] = 'You are not eligible to purchase or claim this ticket type.';
$string['error:pagemargin'] = 'Enter a margin from 0 to {$a} mm for this page size.';
$string['error:promocodeexhausted'] = 'That promo code has already been used the maximum number of times.';
$string['error:promocodeexpired'] = 'That promo code has expired.';
$string['error:promocodelocked'] = 'Too many wrong promo codes. Try again in {$a} minutes.';
$string['error:promocodenotunique'] = 'That code is already in use for this activity. Choose a different code.';
$string['error:promocodetooshort'] = 'A promo code must be at least {$a} characters long.';
$string['error:qrtokenwrongevent'] = 'That badge is not for this event.';
$string['error:tickettypenotfree'] = 'That ticket type is not free.';
$string['error:tickettypesoldout'] = 'That ticket type has no tickets remaining.';
$string['error:validtobeforevalidfrom'] = '"Valid to" cannot be before "Valid from".';
$string['free'] = 'Free';
$string['getfreeticket'] = 'Get free ticket';
$string['grantsticketype'] = 'Grants ticket type';
$string['imagehosts'] = 'Template image hosts';
$string['imagehosts_desc'] = 'Hosts that images in badge, ticket, receipt and certificate templates may be loaded from, one per line, as exact host names (for example cdn.example.org). Images on this site are always allowed. An image on any other host is left out of the PDF, so that a template cannot make the server request an address of its author\'s choosing. The site\'s proxy and blocked hosts settings still apply.';
$string['issuedoorticket'] = 'Issue door ticket';
$string['letinanyway'] = 'Let in anyway';
$string['managecheckpoints'] = 'Checkpoints';
$string['managecheckpoints_help'] = 'Where badges are scanned, such as the conference entry and the reception. Each says which tickets admit there. Open a checkpoint\'s name to scan at it.';
$string['managepromocodes'] = 'Manage promo codes';
$string['managetemplates'] = 'Manage badge/ticket/receipt/certificate templates';
$string['managetickettypes'] = 'Manage ticket types';
$string['markerheader'] = 'Badge marker';
$string['markerheader_help'] = 'A marker shows on a badge that its holder also holds this ticket type, for example a small reception symbol on a conference badge. Each ticket type has its own placeholder, shown on the templates page and in the Badge marker column of the ticket type list. It prints the marker when the holder holds this ticket type and nothing when they do not.';
$string['markerimage'] = 'Marker image';
$string['markerimage_help'] = 'Optional. One PNG, JPEG or GIF image. It is printed 12 mm high on PDFs, with its width in proportion, so a simple square symbol works best. Keep the file under 100 KB (a few tens of KB is plenty): the whole file is embedded in every badge, so a bigger image makes the badge export huge and slow. A bigger file is still accepted, with a warning.';
$string['markerimagetoolarge'] = 'Warning: the marker image of "{$a->name}" is {$a->size}, over the {$a->limit} limit. It has been saved, but the whole image is embedded in every badge PDF, so it makes each badge and the bulk badge export huge and slow, and the export could time out or run out of memory. Upload a smaller logo: a few tens of KB is plenty for a 12 mm marker.';
$string['markerimagetoolargeshort'] = 'Image too large ({$a}): badge exports will be huge';
$string['markershrink'] = 'Shrink this image';
$string['markershrinkconfirm'] = 'Shrink the marker image of "{$a->name}" ({$a->size})? The stored image will be replaced by a resized copy about {$a->height} px high, in the same format. That is still sharp at the 12 mm print size. The original file is not kept. Do you wish to continue?';
$string['markershrinknoimage'] = 'This ticket type has no marker image, so there is nothing to shrink.';
$string['markershrinknotlarge'] = 'The marker image of "{$a->name}" is not over {$a->limit}, so it was left as it is.';
$string['markershrinknotsmaller'] = 'The marker image of "{$a->name}" was left as it is: a resized copy would not have been smaller than the original ({$a->oldsize}).';
$string['markershrinktitle'] = 'Shrink marker image';
$string['markershrinktoobig'] = 'The marker image of "{$a->name}" was left as it is: at {$a->width} × {$a->height} pixels it is too large to shrink on this site. Make it smaller in an image editor and upload it again.';
$string['markershrinkunreadable'] = 'The marker image of "{$a->name}" could not be read as an image, so it was left as it is.';
$string['markershrunk'] = 'The marker image of "{$a->name}" was shrunk from {$a->oldsize} to {$a->newsize} ({$a->width} × {$a->height} px).';
$string['markertext'] = 'Marker text';
$string['markertext_help'] = 'Optional. A short code of up to 32 characters, for example "R" or "Reception", printed after the marker image. A ticket type with neither text nor image prints its name instead.';
$string['maxperuser'] = 'Max tickets per user';
$string['maxperuser_help'] = 'The maximum number of tickets of this type a single user may hold at once. Leave blank for no limit.';
$string['maxperuserreached'] = 'Limit reached';
$string['maxuses'] = 'Maximum uses';
$string['maxuses_help'] = 'The maximum number of times this code can be redeemed in total. Leave blank for no limit.';
$string['modulename'] = 'Conference check-in';
$string['modulename_help'] = 'The Conference check-in activity sells or issues tickets for a conference, generates QR-coded badges, and records attendance via a QR scanner. Ticket types can be restricted to accepted-submission presenters (via the Conference program activity), sold with promo codes, and configured with organiser-edited badge/ticket/receipt/certificate templates. Attendees can download an attendance certificate once checked in.';
$string['modulenameplural'] = 'Conference check-ins';
$string['mutescansound'] = 'Mute sound';
$string['mytickets'] = 'Your tickets';
$string['nocheckpoints'] = 'This activity has no checkpoints yet. Someone who manages ticket types can add them on the Checkpoints page.';
$string['noenrolledusers'] = 'No enrolled users found.';
$string['noinstances'] = 'There are no Conference check-in activities in this course yet.';
$string['noorphanedtickets'] = 'No orphaned tickets found.';
$string['nopromocodes'] = 'No promo codes have been added yet.';
$string['noqrdecodersupport'] = 'This browser has a camera, but no way to decode QR codes from it.';
$string['noticketheld'] = 'No ticket';
$string['notickets'] = 'No tickets have been issued yet.';
$string['notickettypes'] = 'No ticket types have been added yet.';
$string['notickettypesyet'] = 'No ticket types have been added yet. Add one first.';
$string['origin'] = 'How obtained';
$string['origin:door'] = 'Issued at the door';
$string['origin:free'] = 'Free';
$string['origin:grant'] = 'Auto-granted';
$string['origin:promo'] = 'Promo code';
$string['origin:purchase'] = 'Purchased';
$string['origin:sponsor'] = 'Sponsor\'s guest';
$string['orphanedreason'] = 'Why orphaned';
$string['orphanedreason:enrol'] = 'No longer enrolled via the linked enrolment method';
$string['orphanedreason:group'] = 'No longer a member of the linked group';
$string['orphanedtickets'] = 'Orphaned tickets';
$string['orphanedtickets_help'] = 'Tickets that were auto-granted via a linked group or enrolment method (see "Auto-grant" when adding/editing a ticket type), but whose holder is no longer a member of that group or enrolled via that method. The ticket is NOT automatically revoked when this happens -- review each one here and revoke it manually if appropriate.';
$string['pagemargin'] = 'Page margin (mm)';
$string['pagemargin_help'] = 'The blank space left on every side of the page, in millimetres. The largest margin allowed is a third of the page\'s shorter side.';
$string['pagesize'] = 'Page size';
$string['pagesize:a4'] = 'A4, 210 × 297 mm (portrait)';
$string['pagesize:a6'] = 'A6, 105 × 148 mm (portrait)';
$string['pagesize:businesscard'] = 'Business card, 91 × 55 mm (landscape)';
$string['pagesize:hagaki'] = 'Japanese postcard (hagaki), 100 × 148 mm (portrait)';
$string['pagesize:postcard'] = 'Postcard, 100 × 150 mm (portrait)';
$string['pagesize_help'] = 'The paper these PDFs print on, as cut. A new badge template starts on a 100 × 148 mm Japanese postcard, which fits A6 badge card holders; tickets, receipts and certificates start on A4. Templates saved before page sizes existed keep A4. Changing the size does not change the margin: check it too.';
$string['passreissued'] = '{$a} has a new pass. Their old badge no longer scans: print their badge again.';
$string['paymentaccountid'] = 'Payment account';
$string['paymentaccountid_help'] = 'The payment account paid ticket types in this instance are payable to. Only needed if you plan to sell a ticket type with a nonzero price; free and promo-code ticket types never use this.';
$string['placeholderheading'] = 'Template placeholders';
$string['placeholderheading_desc'] = 'Controls the delimiter organisers use to mark a placeholder field (e.g. attendee name, QR code) inside a badge/ticket/receipt/certificate template.';
$string['pluginadministration'] = 'Conference check-in administration';
$string['pluginname'] = 'Conference check-in';
$string['presentationdateformat'] = '%a %d %b';
$string['presentationdayformat'] = '%a';
$string['presentationinfoformat'] = 'Presentation info format';
$string['presentationinfoformat_help'] = 'Controls what [[presentationinfo]] shows for this template type, and how: this format is applied once per accepted submission an eligible presenter is presenting, then joined with a line break. Use {title} and/or {track} (note the single braces -- different from the [[ ]] placeholder delimiter above) inside it, e.g. "<strong>{title}</strong> ({track})". Leave blank to just show the title. A submission with no track leaves {track} blank, so a fixed "(...)" you type around it will still show as empty parentheses.

When Conference scheduler has the talk scheduled, {date} (e.g. Sat 6 Mar), {day} (Sat), {time} (10:30–11:00) and {room} print its date, weekday, time and room, in the time zone of whoever makes the PDF; for an unscheduled talk they are blank. The list runs in start-time order, unscheduled talks last.';
$string['presentationtimeformat'] = '%H:%M';
$string['presentationtimerange'] = '{$a->start}–{$a->end}';
$string['presenteronly'] = 'Presenter-only';
$string['presenteronly_help'] = 'Restrict this ticket type to users who are a listed speaker (by their Moodle account) on at least one submission accepted by the linked Conference program activity.';
$string['price'] = 'Price';
$string['price_help'] = 'The ticket price as a decimal amount, e.g. 49.99. Use 0.00 for a free ticket type, which is issued directly without going through the payment system.';
$string['printallbadgesfirstname'] = 'Print all badges (one PDF, by first name)';
$string['printallbadgeslastname'] = 'Print all badges (one PDF, by last name)';
$string['printbadgelayerblank'] = 'Print blank badge stock (static content only, one page)';
$string['printbadgelayerdetails'] = 'Print badge details only (to overprint on the stock, by last name)';
$string['printbadgelayers'] = 'Printing badges in two layers';
$string['printbadgelayers_help'] = 'For bulk printing, a badge can be printed in two passes. The blank stock is one page with the template\'s static content only (artwork, logos, sponsors, fixed text): a print shop can print as many as you need. The details print has one page per badge with only the holder\'s own content (name, affiliation, ticket type, ticket markers, presenter block, talk list, QR code), in exactly the position it has on the full badge; print it on top of the blank stock. Both come from the same layout, so printed one on the other they give the full badge.

This only works when the holder\'s content never moves the static content: give names and talk lists fixed-height areas in the template. If someone\'s badge would move it, nothing is printed and their names are shown. Office printers can shift the paper by 1-2 mm, so keep the holder\'s content about 2 mm clear of static artwork. A printer only adds ink, so white or light holder text on a dark pre-printed background will not show: use those designs for full printing only. With a bleed (see the template\'s Bleed setting), the blank stock comes on the print shop\'s sheet, with the bleed and crop marks, and the details print is the cut size, for printing on the cards once they are cut.';
$string['privacy:metadata'] = 'The Conference check-in plugin stores personal data about issued tickets and recorded check-ins in its own tables. Ticket type, template and promo code configuration hold no personal data. Payment amount/status are not stored by this plugin at all; they live in core_payment\'s own tables.';
$string['privacy:metadata:confcheckin_checkin'] = 'A recorded check-in event for an issued ticket.';
$string['privacy:metadata:confcheckin_checkin:scannedby'] = 'The ID of the user who performed the QR scan that recorded this check-in. Retained as an operational audit record of who performed the check-in, and not removed or anonymised even if that scanning staff member later requests deletion of their own personal data.';
$string['privacy:metadata:confcheckin_checkin:timecreated'] = 'The time the check-in was recorded.';
$string['privacy:metadata:confcheckin_pass'] = 'The person\'s pass in this activity: the QR code printed on their badge, which every check-in point scans.';
$string['privacy:metadata:confcheckin_pass:timecreated'] = 'When the pass was made.';
$string['privacy:metadata:confcheckin_pass:timemodified'] = 'When the pass\'s token was last made (made or reissued).';
$string['privacy:metadata:confcheckin_pass:token'] = 'The random token the QR code holds.';
$string['privacy:metadata:confcheckin_pass:userid'] = 'The person the pass belongs to.';
$string['privacy:metadata:confcheckin_scan'] = 'Every scan of a badge at a checkpoint: who was scanned, where, by whom, when, and the outcome.';
$string['privacy:metadata:confcheckin_scan:checkpointid'] = 'The checkpoint where the badge was scanned.';
$string['privacy:metadata:confcheckin_scan:outcome'] = 'The outcome: admitted, already admitted, no ticket that admits there, or not recognised.';
$string['privacy:metadata:confcheckin_scan:scannedby'] = 'The user who scanned the badge.';
$string['privacy:metadata:confcheckin_scan:ticketid'] = 'The ticket that admitted the person.';
$string['privacy:metadata:confcheckin_scan:timecreated'] = 'When the badge was scanned.';
$string['privacy:metadata:confcheckin_scan:userid'] = 'The person whose badge was scanned.';
$string['privacy:metadata:confcheckin_ticket'] = 'An issued ticket, one row per attendee per Conference check-in instance.';
$string['privacy:metadata:confcheckin_ticket:note'] = 'A note the door staff wrote when they issued the ticket at a checkpoint.';
$string['privacy:metadata:confcheckin_ticket:origin'] = 'How the ticket was obtained: purchase, free, promo, grant, at the door, or from a sponsor.';
$string['privacy:metadata:confcheckin_ticket:promocodeid'] = 'The promo code redeemed for this ticket, if any.';
$string['privacy:metadata:confcheckin_ticket:qrtoken'] = 'The unique token identifying this ticket\'s QR code.';
$string['privacy:metadata:confcheckin_ticket:tickettypeid'] = 'The ticket type this ticket was issued for.';
$string['privacy:metadata:confcheckin_ticket:timecreated'] = 'The time the ticket was issued.';
$string['privacy:metadata:confcheckin_ticket:timemodified'] = 'The time the ticket was last modified.';
$string['privacy:metadata:confcheckin_ticket:userid'] = 'The ID of the user the ticket was issued to.';
$string['privacy:metadata:core_payment'] = 'Paid tickets are bought through the payment subsystem, which keeps the payment records.';
$string['privacy:metadata:preference:tablesort'] = 'The columns, and the direction, the user last sorted one of the plugin\'s tables by, by clicking its headers. There is one preference for each table: check-in report, ticket types, promo codes, orphaned tickets, my tickets and the list of activities.';
$string['privacy:path:payments'] = 'Ticket payments';
$string['privacy:scansmade'] = 'Scans you made';
$string['privacy:tablesort'] = '{$a->table}: {$a->sort}';
$string['privacy:tablesort:asc'] = '{$a} ascending';
$string['privacy:tablesort:desc'] = '{$a} descending';
$string['privacy:tablesort:none'] = 'default order';
$string['promocode'] = 'Promo code';
$string['promocodeadded'] = 'Promo code added.';
$string['promocodedeleted'] = 'Promo code deleted.';
$string['promocodeupdated'] = 'Promo code updated.';
$string['purchased'] = 'Date';
$string['purchasedescription'] = 'Ticket: {$a}';
$string['purchaseticket'] = 'Buy or claim a ticket';
$string['receipt'] = 'Receipt';
$string['redeem'] = 'Redeem';
$string['redeempromocode'] = 'Have a promo code?';
$string['reissuepass'] = 'Reissue pass';
$string['reissuepassconfirm'] = 'Give {$a} a new pass? Their badge\'s QR code stops working at once, so print their badge again. Use this for a lost badge, or one whose QR code was photographed or shared.';
$string['removecheckin'] = 'Remove check-in';
$string['removetickets'] = 'Delete all issued tickets and check-ins';
$string['report:admission'] = 'Came in with';
$string['report:admittingtickets'] = 'Tickets that admit here';
$string['report:download'] = 'Download this tab';
$string['report:empty:admitted'] = 'Nobody has come in here yet.';
$string['report:empty:notyet'] = 'Everyone holding a ticket that admits here has come in.';
$string['report:empty:turnedaway'] = 'Nobody has been turned away here.';
$string['report:latercame'] = 'Came in later';
$string['report:nobody'] = '(not recognised)';
$string['report:note'] = 'Door note';
$string['report:reason'] = 'Reason';
$string['report:reason:noticket'] = 'No ticket that admits here';
$string['report:reason:unknown'] = 'Badge not recognised';
$string['report:reason:wrongevent'] = 'Badge for another event';
$string['report:scannedby'] = 'Scanned by';
$string['report:tab:admitted'] = 'Came in';
$string['report:tab:notyet'] = 'Not yet';
$string['report:tab:turnedaway'] = 'Turned away';
$string['report:time'] = 'Time';
$string['report:walkin'] = 'Walk-in (no ticket)';
$string['revoke'] = 'Revoke';
$string['scaffoldnotice'] = 'Ticket purchase is not yet available: no capability lets you view any part of this activity yet.';
$string['scan:admitted'] = 'Admitted: {$a}';
$string['scan:doorticket'] = 'Admitted with a door ticket: {$a}';
$string['scan:holds'] = 'Holds: {$a}';
$string['scan:holdsnone'] = 'Holds no ticket for this event.';
$string['scan:noticket'] = 'No ticket for {$a}';
$string['scan:repeat'] = 'Already admitted: {$a}';
$string['scan:repeatdetail'] = 'First admitted at {$a->time} by {$a->by}.';
$string['scan:unknown'] = 'Badge not recognised';
$string['scan:walkin'] = 'Let in without a ticket: {$a}';
$string['scan:walkinlabel'] = 'walk-in';
$string['scan:wrongevent'] = 'This badge is for another event';
$string['scancheckin'] = 'Scan check-in';
$string['scancheckin_help'] = 'Point the camera at the QR code on the attendee\'s badge: one code per person, for every ticket they hold. If more than one camera is available on this device, a dropdown lets you choose which one to use.';
$string['scanning'] = 'Checking...';
$string['scanningat'] = 'Scanning at';
$string['scannoscript'] = 'This page needs JavaScript enabled to scan QR codes.';
$string['scanready'] = 'Ready: show a badge to the camera.';
$string['scanwithcamera'] = 'Camera';
$string['selectcamera'] = 'Select camera';
$string['showavailability'] = 'Show availability window to users';
$string['showavailability_help'] = 'Whether the "Available from"/"Available until" dates below are shown to users on the purchase page. When off, a ticket type outside its availability window simply shows as "not currently available", without revealing the actual dates -- useful for a surprise/announced-later campaign window.';
$string['soldout'] = 'Sold out';
$string['sortorder'] = 'Display order';
$string['sortorder_help'] = 'Ticket types are listed in this order, lowest first. A person holding several ticket types gets one badge, printed from their ticket whose type comes first in this order, so put the main ticket (for example Conference) first. The other types show on that badge through their marker placeholders.';
$string['templatecontent'] = 'Template content';
$string['templatecontent_help'] = 'See the list of available placeholders shown above this form. Any placeholder not recognised is simply removed when the PDF is generated.

The ticketid and ticketdate placeholders print the ticket\'s number and the date it was issued (for a bought ticket, the payment date) as YYYY-MM-DD, for receipts.

[[ifpresenter]] ... [[/ifpresenter]] prints what is between the two tags (text, HTML, images, placeholders) only for a holder who presents at least one accepted submission, and nothing for anyone else.

The lastname and firstname placeholders (and lastnamephonetic and firstnamephonetic) print one profile name field each, so a template can set the name order whatever language the PDF is made in; fullname follows that language.

The affiliation placeholder prints the holder\'s institution from their profile, followed by their department when that is set too; the institution and department placeholders print each on its own.

Bold text and headings print in bold, in Japanese too. Italic text prints upright.';
$string['templateplaceholders'] = 'Available placeholders: {$a->placeholders}, and, for an eligible presenter only, {$a->presenterplaceholders}.';
$string['templatesaved'] = 'Template saved.';
$string['ticket'] = 'Ticket';
$string['ticketissued'] = 'Your ticket has been issued.';
$string['ticketrevoked'] = 'Ticket revoked.';
$string['tickettypeadded'] = 'Ticket type added.';
$string['tickettypedeleted'] = 'Ticket type deleted.';
$string['tickettypemarkerfor'] = 'prints the marker of "{$a}" for people who hold that ticket type, and nothing for others';
$string['tickettypename'] = 'Ticket type name';
$string['tickettypeplaceholders'] = 'Ticket type markers: one placeholder per ticket type. A ticket type can be renamed without changing its placeholder.';
$string['tickettypeupdated'] = 'Ticket type updated.';
$string['timeexpires'] = 'Expires';
$string['timeexpires_help'] = 'The date after which this code can no longer be redeemed. Leave blank for a code that never expires.';
$string['unlimited'] = 'Unlimited';
$string['uses'] = 'Uses';
$string['validfrom'] = 'Available from';
$string['validfrom_help'] = 'The date this ticket type can first be purchased/claimed from. Leave blank for no start restriction. Useful for campaigns like early-bird tickets.';
$string['validfromdate'] = 'Available from {$a}.';
$string['validto'] = 'Available until';
$string['validto_help'] = 'The date after which this ticket type can no longer be purchased/claimed. Leave blank for no end restriction.';
$string['validtodate'] = 'Available until {$a}.';
$string['visible'] = 'Visible';
$string['visible_help'] = 'Whether this ticket type is offered on the purchase page. Hiding a ticket type does not delete it or affect tickets already issued.';
$string['walkincertificate'] = 'Walk-ins earn the certificate';
$string['walkincertificate_help'] = 'A person let in at the door without a ticket ("Let in anyway"), at a checkpoint that counts for attendance, earns the certificate as if they had been admitted with a ticket.';
