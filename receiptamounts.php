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
 * The amounts on the receipts of bought tickets, and correcting one (owner, 2026-12-26: "a way for an
 * admin to go in and override the price on a existing receipt").
 *
 * Needs mod/confcheckin:overridereceipt, which only managers have by default. In separate groups the
 * page lists, and changes, only the holders the viewer can reach.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\form\receipt_amount_form;
use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\receipt_service;
use mod_confcheckin\local\ticket_service;
use mod_confcheckin\table\receiptamounts_table;

$id = required_param('id', PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);

// The real check is in require_overridereceipt(); see tickettypes.php.
require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_overridereceipt($id);

$pageurl = new moodle_url('/mod/confcheckin/receiptamounts.php', ['id' => $cm->id]);
$PAGE->set_url($editid ? new moodle_url($pageurl, ['edit' => $editid]) : $pageurl);
$PAGE->set_title(format_string($confcheckin->name) . ': ' . get_string('receiptamounts', 'confcheckin'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
// The description belongs on the activity page; here it is in the way (owner, 2026-12-26).
$PAGE->activityheader->set_description('');

$tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id]);

$form = null;
if ($editid) {
    $ticket = receipt_service::get_ticket($confcheckin, $cm, $editid, (int) $USER->id);
    $tickettype = $tickettypes[$ticket->tickettypeid] ?? null;
    $holder = core_user::get_user((int) $ticket->userid);
    $payment = $ticket->paymentid ? $DB->get_record('payments', ['id' => $ticket->paymentid], 'id, amount, currency') : false;

    $form = new receipt_amount_form(new moodle_url($pageurl, ['edit' => $editid]), [
        'holder'     => $holder ? s(fullname($holder)) : '?',
        'tickettype' => $tickettype ? format_string($tickettype->name) : '?',
        'payment'    => $payment
            ? \core_payment\helper::get_cost_as_string((float) $payment->amount, $payment->currency)
            : '',
    ]);
    $form->set_data([
        'amount'   => $ticket->paidamount ?? $tickettype->price ?? '',
        'currency' => $ticket->paidcurrency ?? $tickettype->currency ?? 'JPY',
    ]);

    if ($form->is_cancelled()) {
        redirect($pageurl);
    } else if ($data = $form->get_data()) {
        receipt_service::override($ticket, $context, (string) $data->amount, $data->currency);
        redirect(
            $pageurl,
            get_string('receiptamountsaved', 'confcheckin'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(
    get_string($form ? 'editreceiptamount' : 'receiptamounts', 'confcheckin'),
    $PAGE->activityheader->get_heading_level()
);

if ($form) {
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('receiptamounts_desc', 'confcheckin'));

$tickets = ticket_service::get_download_tickets($confcheckin, 'receipt', $cm, (int) $USER->id);
if ($tickets) {
    $userfields = 'id, ' . implode(', ', \core_user\fields::get_name_fields());
    $holders = $DB->get_records_list('user', 'id', array_unique(array_column($tickets, 'userid')), '', $userfields);
    $table = new receiptamounts_table($pageurl);
    $table->setup();
    foreach ($tickets as $ticket) {
        $holder = $holders[$ticket->userid] ?? null;
        $label = get_string('editreceiptamountfor', 'confcheckin', $holder ? fullname($holder) : '?');
        $editlink = $OUTPUT->action_icon(
            new moodle_url($pageurl, ['edit' => $ticket->id]),
            new pix_icon('t/edit', $label),
            null,
            ['title' => $label]
        );
        $table->add_ticket($ticket, $tickettypes[$ticket->tickettypeid] ?? null, $holder, $editlink);
    }
    $table->print_table();
} else {
    echo $OUTPUT->notification(get_string('noreceipts', 'confcheckin'), 'info');
}

echo $OUTPUT->footer();
