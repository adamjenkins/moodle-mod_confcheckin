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
 * Bulk badge/ticket/receipt/certificate PDF download for mod_confcheckin (Phase 4.4;
 * certificate added Phase 4.5), gated on mod/confcheckin:downloadbadges (RISK_PERSONAL --
 * see db/access.php): a ZIP of one PDF per issued ticket (format=zip, the default), or
 * one PDF with a page per ticket for printing (format=pdf, 2026-12-14), sorted by the
 * holders' last names (sort=lastname, the default) or first names (sort=firstname).
 * The one PDF can also be cut into print layers (layer=blank: the template's static art once,
 * for pre-printed stock; layer=details: each holder's own content alone, to overprint on it;
 * layer=full, the default, is the whole page) -- see pdf_generator::build_layer().
 *
 * A deleted user's ticket is silently skipped (there is no profile data left to
 * render), rather than failing the whole download. A certificate bulk download
 * only ever includes tickets with a recorded check-in -- see
 * classes/local/checkin_service.php's docblock for why a certificate has no
 * meaning before then.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

use mod_confcheckin\local\instance_helper;
use mod_confcheckin\local\pdf_generator;
use mod_confcheckin\local\ticket_service;

$id = required_param('id', PARAM_INT);
$type = optional_param('type', 'badge', PARAM_ALPHA);
$format = optional_param('format', 'zip', PARAM_ALPHA);
$sort = optional_param('sort', 'lastname', PARAM_ALPHA);
$layer = optional_param('layer', 'full', PARAM_ALPHA);

require_login();

[$course, $cm, $context, $confcheckin] = instance_helper::require_downloadbadges($id);
// Building the ZIP renders a PDF per holder (and may fetch template images), so a
// link elsewhere must not be able to start it: the links on view.php carry the sesskey
// (preflight 7i, 2026-12-05).
require_sesskey();

if (!in_array($type, ['badge', 'ticket', 'receipt', 'certificate'], true)) {
    throw new \moodle_exception('error:invalidtemplatetype', 'confcheckin');
}
if (
    !in_array($format, ['zip', 'pdf'], true) || !in_array($sort, pdf_generator::SORT_ORDERS, true)
    || !in_array($layer, pdf_generator::PRINT_LAYERS, true) || ($layer !== 'full' && $format !== 'pdf')
) {
    throw new \moodle_exception('invalidparameter', 'debug');
}

$viewurl = new moodle_url('/mod/confcheckin/view.php', ['id' => $cm->id]);

$tickets = ticket_service::get_download_tickets($confcheckin, $type, $cm, (int) $USER->id);
if (!$tickets) {
    redirect($viewurl, get_string('notickets', 'confcheckin'), null, \core\output\notification::NOTIFY_INFO);
}

// Every holder's page is rendered in this one request.
core_php_time_limit::raise();
raise_memory_limit(MEMORY_EXTRA);

if ($format === 'pdf') {
    $tickets = ticket_service::sort_tickets_by_holder($tickets, $sort);
    if ($layer === 'full') {
        $pdf = pdf_generator::build_combined($confcheckin, $tickets, $type);
    } else {
        try {
            $pdf = pdf_generator::build_layer($confcheckin, $tickets, $type, $layer);
        } catch (\moodle_exception $e) {
            if (!in_array($e->errorcode, ['error:layersmove', 'error:layersmovemore', 'error:layersplit'], true)) {
                throw $e;
            }
            redirect($viewurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
    }
    if (!$pdf) {
        redirect($viewurl, get_string('notickets', 'confcheckin'), null, \core\output\notification::NOTIFY_INFO);
    }
    $pdf->Output(pdf_generator::combined_filename($confcheckin, $type, $layer), 'D');
    die();
}

$tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id]);

$tmpdir = make_request_directory();
$zippath = $tmpdir . '/badges.zip';

$zip = new ZipArchive();
$zip->open($zippath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

$added = 0;
foreach ($tickets as $ticket) {
    $tickettype = $tickettypes[$ticket->tickettypeid] ?? null;
    if (!$tickettype) {
        // The ticket type was deleted after this ticket was issued -- there is no
        // longer a name/price to render; skip rather than fail the whole download.
        continue;
    }

    $ticketuser = \core_user::get_user((int) $ticket->userid);
    if (!$ticketuser || $ticketuser->deleted) {
        continue;
    }

    $pdf = pdf_generator::build($confcheckin, $tickettype, $ticket, $ticketuser, $type);
    $zip->addFromString(pdf_generator::filename($confcheckin, $type, $ticket), $pdf->Output('', 'S'));
    $added++;
}

$zip->close();

if ($added === 0) {
    redirect($viewurl, get_string('notickets', 'confcheckin'), null, \core\output\notification::NOTIFY_INFO);
}

$zipfilename = clean_filename(format_string($confcheckin->name) . '-' . $type . 's.zip');

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipfilename . '"');
header('Content-Length: ' . filesize($zippath));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: no-cache');

readfile($zippath);
