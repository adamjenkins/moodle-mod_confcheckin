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
 * Ticket purchase page for mod_confcheckin.
 *
 * Lists this instance's visible ticket types and offers three ways to obtain one:
 * - A price-zero ticket type is issued directly (origin = 'free'), bypassing
 *   core_payment entirely since there is nothing to actually pay.
 * - A promo code redemption issues a ticket directly (origin = 'promo') for
 *   whichever ticket type the code specifies, regardless of that type's own price.
 * - Any other (nonzero-price) ticket type goes through the real core_payment flow
 *   (origin = 'purchase', ticket created in classes/payment/service_provider.php's
 *   deliver_order() once payment succeeds).
 *
 * A ticket type with any eligibility requirement (presenteronly, and/or the
 * group/enrolment-method requirement added 2026-07-06 -- see
 * classes/local/eligibility.php::is_eligible_for_tickettype()) is hidden from the
 * list entirely for a user who does not meet it, UNLESS a promo code is used to
 * claim one directly -- see the 'promo' action handler below for why a promo code
 * is treated as its own, independent authorisation that bypasses eligibility
 * entirely (an organiser handing someone a specific code is itself the grant).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\conference_ticket;
use mod_confcheckin\local\documents;
use mod_confcheckin\local\eligibility;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\scan_service;
use mod_confcheckin\local\ticket_service;
use mod_confcheckin\table\mytickets_table;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

// The real login/capability/instance check happens inside require_purchase() below
// (mirroring mod_confscheduler's scheduler_context_trait pattern); this bare call
// exists only so a static "is there a login check in this file" scan does not flag a
// false positive.
require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_purchase($id);

$pageurl = new moodle_url('/mod/confcheckin/purchase.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('purchaseticket', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$confprogramcmid = isset($confcheckin->confprogramcmid) ? (int) $confcheckin->confprogramcmid : null;

// Handle a direct free-ticket claim.
if ($action === 'free') {
    require_sesskey();
    $tickettypeid = required_param('tickettypeid', PARAM_INT);

    try {
        $tickettype = instance_helper::require_tickettype_in_instance($confcheckin->id, $tickettypeid);

        if (!$tickettype->visible) {
            throw new \moodle_exception('error:invalidtickettype', 'confcheckin');
        }
        if (!eligibility::is_eligible_for_tickettype((int) $USER->id, $tickettype, $confprogramcmid)) {
            // Defence-in-depth: the UI already hides this ticket type's "Get ticket"
            // button for an ineligible user, but a crafted POST must be rejected here
            // too -- never trust that hiding a control server-side-enforces anything.
            // ticket_service::issue_free_ticket() re-checks this again itself.
            throw new \moodle_exception('error:noteligible', 'confcheckin');
        }
        if (!ticket_service::is_within_availability_window($tickettype)) {
            // Same defence-in-depth reasoning as the eligibility check above, for the
            // acquisition window (user request, 2026-07-10) -- issue_free_ticket()'s
            // own require_eligible() re-checks this again itself.
            throw new \moodle_exception('error:notavailable', 'confcheckin');
        }

        ticket_service::issue_free_ticket($confcheckin->id, $tickettypeid, (int) $USER->id);

        redirect($pageurl, get_string('ticketissued', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (\moodle_exception $e) {
        redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

// Handle a promo code redemption.
if ($action === 'promo') {
    require_sesskey();
    $code = trim(required_param('code', PARAM_ALPHANUMEXT));

    try {
        ticket_service::redeem_promocode($confcheckin->id, $code, (int) $USER->id);

        redirect($pageurl, get_string('ticketissued', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (\moodle_exception $e) {
        redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

// The activity name is already shown by core's page/activity header (see view.php).
$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('purchaseticket', 'confcheckin'), $headinglevel);

// This user's existing tickets for this instance, shown so a repeat visit does not
// look like nothing happened after a successful purchase/claim.
$mytickets = $DB->get_records(
    'confcheckin_ticket',
    ['confcheckin' => $confcheckin->id, 'userid' => $USER->id],
    'timecreated ASC'
);
if ($mytickets) {
    $mytickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id]);
    $canviewowncertificate = has_capability('mod/confcheckin:viewowncertificate', $context);
    echo $OUTPUT->heading(get_string('mytickets', 'confcheckin'), $headinglevel + 1);
    // Every data column sortable (owner, 2026-12-05): classes/table/mytickets_table.php.
    $mytable = new mytickets_table($pageurl);
    $mytable->setup();
    // One badge per person (MoodleMoot 2027 spec item 4): only the badge ticket's row
    // offers it; the badge shows the other tickets' markers.
    $mybadgeticket = ticket_service::get_badge_ticket((int) $confcheckin->id, (int) $USER->id);
    // Each ticket is checked in where it admits: the dinner ticket at the dinner.
    $checkins = scan_service::ticket_checkin_times((int) $confcheckin->id, (int) $USER->id);
    $attended = scan_service::has_attended((int) $confcheckin->id, (int) $USER->id);
    foreach ($mytickets as $ticket) {
        $tickettype = $mytickettypes[$ticket->tickettypeid] ?? null;
        $gives = static fn (string $document): bool => $tickettype && documents::gives($tickettype, $document);
        $downloadtypes = ($mybadgeticket && (int) $mybadgeticket->id === (int) $ticket->id) ? ['badge'] : [];
        if ($gives('ticket')) {
            $downloadtypes[] = 'ticket';
        }
        if ($ticket->origin === 'purchase' && $gives('receipt')) {
            // No receipt for free/promo tickets -- Phase 4.3 decision, see badge.php.
            $downloadtypes[] = 'receipt';
        }
        if ($attended && $canviewowncertificate && $gives('certificate')) {
            $downloadtypes[] = 'certificate';
        }
        $downloadlinks = [];
        foreach ($downloadtypes as $type) {
            $downloadlinks[] = html_writer::link(
                new moodle_url('/mod/confcheckin/badge.php', ['id' => $cm->id, 'ticketid' => $ticket->id, 'type' => $type]),
                get_string($type, 'confcheckin')
            );
        }

        $mytable->add_ticket(
            $ticket,
            format_string($tickettype->name ?? '?'),
            isset($checkins[(int) $ticket->id]),
            implode(' | ', $downloadlinks)
        );
    }
    $mytable->print_table();
}

// Promo code redemption box.
echo $OUTPUT->heading(get_string('redeempromocode', 'confcheckin'), $headinglevel + 1);
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $pageurl->out(false),
    'class'  => 'd-flex flex-wrap align-items-center gap-2 mb-4',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'promo']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
// A real (visually hidden) label, not just the placeholder: placeholders are
// not labels (WCAG 3.3.2) -- same pattern scan.php's token input already uses.
echo html_writer::label(get_string('promocode', 'confcheckin'), 'confcheckin-promocode', true, ['class' => 'visually-hidden']);
echo html_writer::empty_tag('input', [
    'type'        => 'text',
    'id'          => 'confcheckin-promocode',
    'name'        => 'code',
    'class'       => 'form-control w-auto',
    'placeholder' => get_string('promocode', 'confcheckin'),
    'required'    => 'required',
]);
echo html_writer::empty_tag('input', [
    'type'  => 'submit',
    'class' => 'btn btn-secondary',
    'value' => get_string('redeem', 'confcheckin'),
]);
echo html_writer::end_tag('form');

// Ticket type list.
$tickettypes = $DB->get_records_select(
    'confcheckin_tickettype',
    'confcheckin = :confcheckin AND visible = 1',
    ['confcheckin' => $confcheckin->id],
    'sortorder ASC, id ASC'
);

echo $OUTPUT->heading(get_string('availabletickettypes', 'confcheckin'), $headinglevel + 1);

if (!$tickettypes) {
    echo $OUTPUT->notification(get_string('notickettypesyet', 'confcheckin'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$paymentjsloaded = false;

foreach ($tickettypes as $tickettype) {
    if (!eligibility::is_eligible_for_tickettype((int) $USER->id, $tickettype, $confprogramcmid)) {
        // Hidden entirely (not merely disabled) for an ineligible user: this ticket
        // type simply isn't an option for them, per the spec.
        continue;
    }

    $haspcapacity = ticket_service::has_capacity_for_display($tickettype);
    $reachedmaxperuser = ticket_service::has_reached_maxperuser_for_display($tickettype, (int) $USER->id);
    $withinwindow = ticket_service::is_within_availability_window($tickettype);
    $isfree = confcheckin_parse_price((string) $tickettype->price) !== false
        && abs((float) $tickettype->price) < 0.005;

    echo html_writer::start_div('card mb-3');
    echo html_writer::start_div('card-body');
    echo html_writer::tag('h' . ($headinglevel + 2), format_string($tickettype->name), ['class' => 'card-title h5']);

    // The actual dates are only ever shown when showavailability is on -- when it's
    // off, a ticket type outside its window falls through to the generic
    // "not currently available" notification below instead (no date leak).
    if ($tickettype->showavailability) {
        $validitybits = [];
        if ($tickettype->validfrom) {
            $validitybits[] = get_string(
                'validfromdate',
                'confcheckin',
                userdate($tickettype->validfrom, get_string('strftimedate'))
            );
        }
        if ($tickettype->validto) {
            $validitybits[] = get_string('validtodate', 'confcheckin', userdate($tickettype->validto, get_string('strftimedate')));
        }
        if ($validitybits) {
            echo html_writer::tag('p', implode(' ', $validitybits), ['class' => 'text-muted small']);
        }
    }

    if (!$tickettype->issuable) {
        echo $OUTPUT->notification(get_string('error:notissuable', 'confcheckin'), 'warning');
    } else if (!$withinwindow) {
        echo $OUTPUT->notification(get_string('error:notavailable', 'confcheckin'), 'warning');
    } else if (!$haspcapacity) {
        echo $OUTPUT->notification(get_string('soldout', 'confcheckin'), 'warning');
    } else if ($reachedmaxperuser) {
        echo $OUTPUT->notification(get_string('maxperuserreached', 'confcheckin'), 'warning');
    } else if ($heldticket = conference_ticket::blocking($tickettype, (int) $USER->id)) {
        echo $OUTPUT->notification(
            get_string('error:hasconferenceticket', 'confcheckin', format_string($heldticket->typename)),
            'info'
        );
    } else if ($isfree) {
        echo html_writer::tag('p', get_string('free', 'confcheckin'), ['class' => 'fw-bold']);
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false)]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'free']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'tickettypeid', 'value' => $tickettype->id]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', [
            'type'  => 'submit',
            'class' => 'btn btn-primary',
            'value' => get_string('getfreeticket', 'confcheckin'),
        ]);
        echo html_writer::end_tag('form');
    } else {
        echo html_writer::tag(
            'p',
            \core_payment\helper::get_cost_as_string((float) $tickettype->price, $tickettype->currency),
            ['class' => 'fw-bold']
        );

        if (empty($confcheckin->paymentaccountid)) {
            // No payment account configured on this instance yet -- see mod_form.php.
            // Refusing to render a broken payment button is safer than letting a user
            // hit get_payable()'s eventual failure partway through a gateway flow.
            echo $OUTPUT->notification(get_string('error:nopaymentaccount', 'confcheckin'), 'warning');
        } else {
            if (!$paymentjsloaded) {
                $PAGE->requires->js_call_amd('core_payment/gateways_modal', 'init');
                $paymentjsloaded = true;
            }

            $costlabel = \core_payment\helper::get_cost_as_string((float) $tickettype->price, $tickettype->currency);
            $successurl = \mod_confcheckin\payment\service_provider::get_success_url('tickettype', $tickettype->id);
            $description = get_string('purchasedescription', 'confcheckin', format_string($tickettype->name));

            $button = new single_button(
                $pageurl,
                get_string('buyticket', 'confcheckin'),
                'post',
                single_button::BUTTON_PRIMARY,
                [
                    'data-action'      => 'core_payment/triggerPayment',
                    'data-component'   => 'mod_confcheckin',
                    'data-paymentarea' => 'tickettype',
                    'data-itemid'      => $tickettype->id,
                    'data-cost'        => $costlabel,
                    'data-successurl'  => $successurl->out(false),
                    'data-description' => $description,
                ]
            );
            echo $OUTPUT->render($button);
        }
    }

    echo html_writer::end_div();
    echo html_writer::end_div();
}

echo $OUTPUT->footer();
