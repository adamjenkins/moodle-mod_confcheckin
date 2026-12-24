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

namespace mod_confcheckin\output;

use html_writer;

/**
 * The camera scanner's page parts, shared by the checkpoint scanner (scan.php) and the sponsor
 * page (sponsor.php): the markup amd/src/scanner.js fills, and the scripts it needs.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scanner {
    /** @var string The user preference that keeps the "Mute sound" choice on every device. */
    public const MUTE_PREFERENCE = 'mod_confcheckin_scannermuted';

    /**
     * Loads the scanner: at a checkpoint, or for a sponsor.
     *
     * @param int $cmid The course module
     * @param int $checkpointid The checkpoint scanned at, or 0 on the sponsor page
     * @param int $sponsorid The sponsor whose guest tickets are given, or 0
     * @return void
     */
    public static function require_js(int $cmid, int $checkpointid, int $sponsorid): void {
        global $PAGE;
        // Plain script tag, not an AMD module: jsQR is a vendored third-party global,
        // not something written for/shimmed into Moodle's RequireJS -- see
        // thirdparty/jsQR/readme_moodle.txt for why its UMD wrapper needed a small,
        // documented local change to make this work.
        $PAGE->requires->js(new \moodle_url('/mod/confcheckin/thirdparty/jsQR/jsQR.js'), true);
        $PAGE->requires->js_call_amd('mod_confcheckin/scanner', 'init', [$cmid, $checkpointid, $sponsorid]);
    }

    /**
     * The scanner's markup.
     *
     * @return string HTML
     */
    public static function markup(): string {
        $html = '';
        $html .= html_writer::tag(
            'noscript',
            html_writer::div(get_string('scannoscript', 'confcheckin'), 'alert alert-warning')
        );

        $html .= html_writer::start_div('mod_confcheckin-scanner', ['id' => 'mod_confcheckin-scanner-root']);

        // Mutes the result sounds (user request, 2026-07-08); the visual flash/checkmark below
        // are silent regardless, so nothing else needs to respect this. The choice is a user
        // preference, ticked here and saved by amd/src/scanner.js: kept in the browser it was
        // lost at every cache purge and login (2026-12-24). autocomplete=off: Firefox would
        // otherwise put back the box's state from before a reload.
        $html .= html_writer::start_tag('label', ['class' => 'mod_confcheckin-scanner-mutelabel']);
        $html .= html_writer::empty_tag('input', [
            'type'  => 'checkbox',
            'class' => 'mod_confcheckin-scanner-mute',
            'autocomplete' => 'off',
        ] + (get_user_preferences(self::MUTE_PREFERENCE, 0) ? ['checked' => 'checked'] : []));
        $html .= ' ' . get_string('mutescansound', 'confcheckin');
        $html .= html_writer::end_tag('label');

        // Only revealed by JS (amd/src/scanner.js) once enumerateDevices() finds more
        // than one camera -- kept out of the way entirely on the common single-camera
        // phone case.
        $html .= html_writer::start_tag('label', ['class' => 'mod_confcheckin-scanner-cameraselectlabel', 'hidden' => 'hidden']);
        $html .= get_string('selectcamera', 'confcheckin');
        $html .= html_writer::start_tag('select', ['class' => 'form-control mod_confcheckin-scanner-cameraselect']);
        $html .= html_writer::end_tag('select');
        $html .= html_writer::end_tag('label');

        // A page-level blocking error state (permission denied, no camera, insecure
        // context, unsupported browser, or no decoder available at all) -- there is no
        // fallback UI left to degrade to, so this needs to be obvious rather than
        // treated like a routine scan-outcome message (contrast with the polite-live
        // result banner below).
        $html .= html_writer::div(
            '',
            'mod_confcheckin-scanner-error alert alert-danger',
            ['hidden' => 'hidden', 'role' => 'alert']
        );

        // The result, ABOVE the camera so a phone shows it without scrolling (2026-12-15): a big green,
        // amber or red panel with a title, the person's name and a detail line, filled by
        // amd/src/scanner.js; its space is kept while empty so the camera does not jump. It is the only
        // place a result shows: aria-live reads it to screen readers, and there is no second list.
        $html .= html_writer::div(
            html_writer::div(get_string('scanready', 'confcheckin'), 'mod_confcheckin-scanner-result-detail'),
            'mod_confcheckin-scanner-result',
            ['aria-live' => 'polite']
        );
        // After a red "no ticket" result, for staff with mod/confcheckin:admitwalkin: "Let in anyway"
        // and a door ticket of each type that admits here, with a note (filled by the scanner).
        $html .= html_writer::div('', 'mod_confcheckin-scanner-actions', ['hidden' => 'hidden']);

        // A wrapper around <video> (user request, 2026-07-08): gives the border-flash-green
        // success cue somewhere to paint (a border directly on <video> would be clipped/replaced
        // oddly across browsers when the element's own aspect ratio changes), and somewhere to
        // absolutely-position the checkmark overlay centred over the live camera image. Hidden
        // alongside the video itself (see amd/src/scanner.js's start/stopCameraScanning()) so
        // nothing -- not even an empty bordered box -- shows before the camera is actually on.
        $html .= html_writer::start_div('mod_confcheckin-scanner-videowrap', ['hidden' => 'hidden']);
        // Set playsinline/muted/autoplay as literal attributes (not just JS properties set
        // later): iOS Safari is known to require playsinline present in the initial
        // HTML for a custom camera UI to render inline instead of going fullscreen/
        // failing outright.
        $html .= html_writer::empty_tag('video', [
            'class'       => 'mod_confcheckin-scanner-video',
            'hidden'      => 'hidden',
            'playsinline' => 'playsinline',
            'muted'       => 'muted',
            'autoplay'    => 'autoplay',
            'aria-label'  => get_string('scanwithcamera', 'confcheckin'),
        ]);
        $html .= html_writer::tag('i', '', [
            'class'       => 'mod_confcheckin-scanner-checkmark fa fa-check-circle',
            'aria-hidden' => 'true',
        ]);
        $html .= html_writer::end_div();

        $html .= html_writer::end_div();

        return $html;
    }
}
