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

use mod_confcheckin\local\sponsor_grant;

/**
 * The management menu on the activity page: large buttons in sections, for the people who run the event (owner,
 * 2026-12-29). Each button shows only to those who can use its page, and each page checks that again.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class management_menu {
    /**
     * The menu, or an empty string for a participant.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $cmid The course module id
     * @param \context_module $context The activity's context
     * @param int $userid The person looking at the page
     * @param int $headinglevel The level of its heading
     * @return string HTML
     */
    public static function html(
        int $confcheckinid,
        int $cmid,
        \context_module $context,
        int $userid,
        int $headinglevel
    ): string {
        global $OUTPUT;
        $can = static fn(string $name): bool => has_capability("mod/confcheckin:$name", $context, $userid);
        $types = $can('managetickettypes');
        $report = $can('viewreport');
        $print = $can('downloadbadges');
        $guests = self::gives_guest_tickets($confcheckinid, $context, $userid);
        $url = static fn(string $page, array $params = []): string =>
            (new \moodle_url("/mod/confcheckin/$page.php", ['id' => $cmid] + $params))->out(false);
        $item = static fn(bool $show, string $label, string $icon, string $url): ?array =>
            $show ? ['label' => $label, 'icon' => $icon, 'url' => $url] : null;
        $page = static fn(bool $show, string $string, string $icon, string $file): ?array =>
            $item($show, get_string($string, 'confcheckin'), $icon, $url($file));
        $badges = static fn(string $string, string $icon, array $params, $a = null): ?array =>
            $item($print, get_string($string, 'confcheckin', $a), $icon, $url('badges', $params + ['sesskey' => sesskey()]));

        $documents = [$page($can('managetemplates'), 'managetemplates', 'i/edit', 'templates')];
        foreach (['badge', 'ticket', 'receipt', 'certificate'] as $type) {
            $documents[] = $badges('downloadall', 't/download', ['type' => $type], get_string($type, 'confcheckin'));
        }
        // Every badge in one PDF, a page each, and the same in two layers for pre-printed stock (2026-12-14).
        $pdf = ['type' => 'badge', 'format' => 'pdf'];
        foreach (['lastname', 'firstname'] as $sort) {
            $documents[] = $badges('printallbadges' . $sort, 't/print', $pdf + ['sort' => $sort]);
        }
        foreach (['blank', 'details'] as $layer) {
            $documents[] = $badges('printbadgelayer' . $layer, 't/print', $pdf + ['layer' => $layer]);
        }

        $sections = [
            'menutickets'   => [
                $page($types, 'managetickettypes', 't/tags', 'tickettypes'),
                $page($types, 'managecategories', 'i/folder', 'categories'),
                $page($types, 'managepromocodes', 'i/star', 'promocodes'),
                $page($types && $can('purchase'), 'purchasepage', 'i/payment', 'purchase'),
            ],
            'menudoor'      => [
                $page($can('scancheckin'), 'scancheckin', 'i/completion_self', 'scan'),
                $page($types, 'managecheckpoints', 'i/location', 'checkpoints'),
                $page($types, 'managesponsors', 'i/cohort', 'sponsors'),
                $page($types && $guests, 'sponsorguests', 'i/group', 'sponsor'),
            ],
            'menureports'   => [
                $page($report, 'ticketreport', 'i/report', 'report'),
                $page($report, 'promoreport', 'i/stats', 'promocodereport'),
                $page($report, 'checkpointreport', 'i/checkedcircle', 'checkpointreport'),
                $page($can('overridereceipt'), 'receiptamounts', 'i/calc', 'receiptamounts'),
            ],
            'menudocuments' => $documents,
        ];
        $data = [];
        foreach ($sections as $name => $items) {
            $items = array_values(array_filter($items));
            if ($items) {
                $help = $name === 'menudocuments' && $print ? $OUTPUT->help_icon('printbadgelayers', 'confcheckin') : '';
                $data[] = ['title' => get_string($name, 'confcheckin'), 'help' => $help, 'items' => $items];
            }
        }
        if (!$data) {
            return '';
        }
        $title = get_string('management', 'confcheckin');
        return $OUTPUT->render_from_template('mod_confcheckin/management_menu', [
            'heading'  => $OUTPUT->heading($title, $headinglevel, 'mb-1', 'confcheckin-management'),
            'level'    => min($headinglevel + 1, 6),
            'sections' => $data,
        ]);
    }

    /**
     * Whether the person can give a sponsor's guests their tickets.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param \context_module $context The activity's context
     * @param int $userid The person
     * @return bool
     */
    private static function gives_guest_tickets(int $confcheckinid, \context_module $context, int $userid): bool {
        return (bool) sponsor_grant::sponsors_for($context, $confcheckinid, $userid);
    }

    /**
     * The button for a sponsor's own staff, who are participants and have no management menu; or an empty string.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param int $cmid The course module id
     * @param \context_module $context The activity's context
     * @param int $userid The person looking at the page
     * @return string HTML
     */
    public static function sponsor_button(int $confcheckinid, int $cmid, \context_module $context, int $userid): string {
        if (
            has_capability('mod/confcheckin:managetickettypes', $context, $userid)
                || !self::gives_guest_tickets($confcheckinid, $context, $userid)
        ) {
            return '';
        }
        return \html_writer::div(\html_writer::link(
            new \moodle_url('/mod/confcheckin/sponsor.php', ['id' => $cmid]),
            get_string('sponsorguests', 'confcheckin'),
            ['class' => 'btn btn-secondary btn-lg']
        ), 'my-4');
    }
}
