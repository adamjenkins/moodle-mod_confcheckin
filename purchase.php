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

use mod_confcheckin\local\eligibility;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\ticket_service;
use mod_confcheckin\output\my_tickets;
use mod_confcheckin\output\ticket_shop;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
// The page whose button was pressed, to go back to: the activity page shows the same tickets.
$from = optional_param('from', 'purchase', PARAM_ALPHA);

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

$returnurl = $from === 'view' ? new moodle_url('/mod/confcheckin/view.php', ['id' => $cm->id]) : $pageurl;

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

        redirect($returnurl, get_string('ticketissued', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (\moodle_exception $e) {
        redirect($returnurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

// Handle a promo code redemption.
if ($action === 'promo') {
    require_sesskey();
    $code = trim(required_param('code', PARAM_ALPHANUMEXT));

    try {
        ticket_service::redeem_promocode($confcheckin->id, $code, (int) $USER->id);

        redirect($returnurl, get_string('ticketissued', 'confcheckin'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (\moodle_exception $e) {
        redirect($returnurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

// The activity name is already shown by core's page/activity header (see view.php).
$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('purchaseticket', 'confcheckin'), $headinglevel);

// This user's existing tickets for this instance, shown so a repeat visit does not
// look like nothing happened after a successful purchase/claim.
my_tickets::display($confcheckin, $cm, $context, (int) $USER->id, $pageurl, $headinglevel + 1);

ticket_shop::display($confcheckin, (int) $cm->id, (int) $USER->id, 'purchase', $headinglevel + 1);

echo $OUTPUT->footer();
