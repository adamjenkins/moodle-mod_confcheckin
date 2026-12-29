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
use mod_confcheckin\local\eligibility;
use mod_confcheckin\local\ticket_category;
use mod_confcheckin\local\ticket_service;

/**
 * Buying or claiming a ticket: the promo code box and the ticket types on offer, a section per category. On the
 * activity page and on the purchase page (owner, 2026-12-29).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticket_shop {
    /**
     * Prints everything for buying or claiming a ticket. The forms post to purchase.php, which checks everything
     * again and comes back to the page they are on.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param int $cmid The course module id
     * @param int $userid The person looking at the page, who can buy tickets here
     * @param string $page The page it is on: view or purchase
     * @param int $headinglevel The level of its headings
     * @return void
     */
    public static function display(\stdClass $confcheckin, int $cmid, int $userid, string $page, int $headinglevel): void {
        global $CFG, $DB, $OUTPUT;
        require_once($CFG->dirroot . '/mod/confcheckin/lib.php');

        if (!$confcheckin->salesopen) {
            echo $OUTPUT->notification(get_string('error:salesclosed', 'confcheckin'), 'info', false);
            return;
        }
        $action = new \moodle_url('/mod/confcheckin/purchase.php', ['id' => $cmid, 'from' => $page]);
        self::promo_code_box($action, $headinglevel);

        echo $OUTPUT->heading(get_string('availabletickettypes', 'confcheckin'), $headinglevel);
        // An ineligible person does not see a type at all, per the spec.
        $confprogramcmid = isset($confcheckin->confprogramcmid) ? (int) $confcheckin->confprogramcmid : null;
        $types = array_filter(
            $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id, 'visible' => 1], 'sortorder, id'),
            static fn(\stdClass $type): bool => eligibility::is_eligible_for_tickettype($userid, $type, $confprogramcmid)
        );
        if (!$types) {
            echo $OUTPUT->notification(get_string('notickettypesyet', 'confcheckin'), 'info', false);
            return;
        }

        $sections = [];
        foreach ($types as $type) {
            $sections[(int) $type->categoryid][] = $type;
        }
        $categories = ticket_category::get_all((int) $confcheckin->id);
        foreach (array_intersect_key($categories, $sections) as $categoryid => $category) {
            echo $OUTPUT->heading(ticket_category::name($category), $headinglevel + 1);
            self::section($confcheckin, $sections[$categoryid], $userid, $action, $headinglevel + 2);
        }
        if (isset($sections[0])) {
            if (count($sections) > 1) {
                echo $OUTPUT->heading(get_string('othertickets', 'confcheckin'), $headinglevel + 1);
            }
            self::section($confcheckin, $sections[0], $userid, $action, $headinglevel + 2);
        }
    }

    /**
     * Prints the box for a promo code.
     *
     * @param \moodle_url $action Where it posts to
     * @param int $headinglevel The level of its heading
     * @return void
     */
    private static function promo_code_box(\moodle_url $action, int $headinglevel): void {
        global $OUTPUT;
        echo $OUTPUT->heading(get_string('redeempromocode', 'confcheckin'), $headinglevel);
        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $action->out(false),
            'class'  => 'd-flex flex-wrap align-items-center gap-2 mb-4',
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'promo']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        // A real (visually hidden) label: a placeholder is not a label (WCAG 3.3.2).
        echo html_writer::label(
            get_string('promocode', 'confcheckin'),
            'confcheckin-promocode',
            true,
            ['class' => 'visually-hidden']
        );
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
    }

    /**
     * Prints the ticket types of one category. Someone who has all the tickets it allows gets one message that says
     * which ticket they have and which ones that makes unnecessary, in place of the types.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param \stdClass[] $types The types the person can see
     * @param int $userid The person
     * @param \moodle_url $action Where the forms post to
     * @param int $headinglevel The level of each type's heading
     * @return void
     */
    private static function section(
        \stdClass $confcheckin,
        array $types,
        int $userid,
        \moodle_url $action,
        int $headinglevel
    ): void {
        global $OUTPUT;
        $held = ticket_category::blocking(reset($types), $userid);
        if ($held) {
            $others = array_filter($types, static fn($type): bool => !in_array((int) $type->id, $held->typeids, true));
            $names = array_map(static fn($type): string => format_string($type->name), $others);
            echo self::already(ticket_category::covered_message($held, $names, self::ticket_link($held->ticketids)));
            return;
        }
        echo html_writer::start_div('row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 mb-4');
        foreach ($types as $type) {
            echo html_writer::start_div('col') . html_writer::start_div('card h-100') . html_writer::start_div('card-body');
            self::card($confcheckin, $type, $userid, $action, $headinglevel);
            echo html_writer::end_div() . html_writer::end_div() . html_writer::end_div();
        }
        echo html_writer::end_div();
    }

    /**
     * A message for someone who has their ticket. Not core's notification, which strips what the link needs and is
     * announced as an alert.
     *
     * @param string $html The message
     * @return string HTML
     */
    private static function already(string $html): string {
        return html_writer::div($html, 'alert alert-success mb-4');
    }

    /**
     * The link that scrolls to tickets in the person's own list and makes them flash.
     *
     * @param int[] $ticketids The tickets; the page goes to the first
     * @return string HTML
     */
    private static function ticket_link(array $ticketids): string {
        global $PAGE;
        static $loaded = false;
        if (!$loaded) {
            $PAGE->requires->js_call_amd('mod_confcheckin/show_ticket', 'init');
            $loaded = true;
        }
        return html_writer::link(
            '#confcheckin-ticket-' . reset($ticketids),
            get_string(count($ticketids) > 1 ? 'showmytickets' : 'showmyticket', 'confcheckin'),
            [
                'class'        => 'alert-link text-decoration-underline',
                'data-action'  => 'mod_confcheckin-showticket',
                'data-tickets' => implode(',', $ticketids),
            ]
        );
    }

    /**
     * Prints one ticket type: its name, when it can be had, and its button or why there is none.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param \stdClass $type The confcheckin_tickettype record
     * @param int $userid The person
     * @param \moodle_url $action Where the forms post to
     * @param int $headinglevel The level of its heading
     * @return void
     */
    private static function card(
        \stdClass $confcheckin,
        \stdClass $type,
        int $userid,
        \moodle_url $action,
        int $headinglevel
    ): void {
        global $DB, $OUTPUT;
        echo html_writer::tag('h' . min($headinglevel, 6), format_string($type->name), ['class' => 'card-title h5']);

        if (trim((string) $type->description) !== '') {
            echo html_writer::tag('p', nl2br(format_string($type->description)));
        }

        // The dates are shown only when showavailability is on; otherwise a type outside them just says that it is
        // not available, without giving the dates away.
        if ($type->showavailability) {
            $dates = [];
            foreach (['validfrom' => 'validfromdate', 'validto' => 'validtodate'] as $field => $string) {
                if ($type->$field) {
                    $dates[] = get_string($string, 'confcheckin', userdate($type->$field, get_string('strftimedate')));
                }
            }
            if ($dates) {
                echo html_writer::tag('p', implode(' ', $dates), ['class' => 'text-muted small']);
            }
        }

        // Whoever has their ticket is told so first, and as good news: "Sold out" or "Limit reached" read as if
        // something was wrong (owner, 2026-12-29).
        if (ticket_service::has_reached_maxperuser_for_display($type, $userid)) {
            $limit = (int) $type->maxperuser;
            $message = get_string($limit > 1 ? 'alreadyhavemany' : 'alreadyhave', 'confcheckin', $limit);
            $ids = $DB->get_fieldset_select('confcheckin_ticket', 'id', 'tickettypeid = ? AND userid = ?', [$type->id, $userid]);
            echo self::already($message . ' ' . self::ticket_link($ids));
            return;
        }
        $problem = match (true) {
            !$type->issuable => 'error:notissuable',
            !ticket_service::is_within_availability_window($type) => 'error:notavailable',
            !ticket_service::has_capacity_for_display($type) => 'soldout',
            default => null,
        };
        if ($problem) {
            echo $OUTPUT->notification(get_string($problem, 'confcheckin'), 'warning', false);
            return;
        }

        $details = self::details($type);
        if ($details) {
            echo html_writer::alist($details, ['class' => 'list-unstyled']);
        }

        if (confcheckin_parse_price((string) $type->price) !== false && abs((float) $type->price) < 0.005) {
            echo html_writer::start_tag('form', ['method' => 'post', 'action' => $action->out(false)]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'free']);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'tickettypeid', 'value' => $type->id]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            echo html_writer::empty_tag('input', [
                'type'  => 'submit',
                'class' => 'btn btn-primary',
                'value' => get_string('getfreeticket', 'confcheckin'),
            ]);
            echo html_writer::end_tag('form');
            return;
        }
        self::pay_button($confcheckin, $type, $action);
    }

    /**
     * The details the organiser chose to show on a type's card: its price, how many are left and how many one
     * person can have. The payment window always shows the price.
     *
     * @param \stdClass $type The confcheckin_tickettype record
     * @return string[] HTML
     */
    public static function details(\stdClass $type): array {
        global $DB;
        $details = [];
        if ($type->showprice) {
            $price = abs((float) $type->price) < 0.005
                ? get_string('free', 'confcheckin')
                : \core_payment\helper::get_cost_as_string((float) $type->price, $type->currency);
            $details[] = html_writer::tag('strong', $price);
        }
        if ($type->showleft && $type->capacity !== null) {
            $left = max(0, (int) $type->capacity - (int) $type->soldcount);
            // The last fifth stands out.
            $few = $left * 5 <= (int) $type->capacity;
            $text = get_string($few ? 'fewleft' : 'someleft', 'confcheckin', $left);
            $details[] = $few ? html_writer::tag('strong', $text, ['class' => 'text-danger']) : $text;
        }
        if ($type->showmaxperuser) {
            // The category's limit counts as well, so the lower of the two is what one person can have.
            $limits = [$type->maxperuser];
            if ($type->categoryid) {
                $limits[] = $DB->get_field('confcheckin_category', 'maxperuser', ['id' => $type->categoryid]);
            }
            $limits = array_filter($limits, 'is_numeric');
            if ($limits) {
                $limit = (int) min($limits);
                $details[] = get_string($limit === 1 ? 'oneperperson' : 'maxperperson', 'confcheckin', $limit);
            }
        }
        return $details;
    }

    /**
     * Prints the button that opens core's payment window.
     *
     * @param \stdClass $confcheckin The confcheckin record
     * @param \stdClass $type The confcheckin_tickettype record
     * @param \moodle_url $action The button's own address, for a browser without JavaScript
     * @return void
     */
    private static function pay_button(\stdClass $confcheckin, \stdClass $type, \moodle_url $action): void {
        global $OUTPUT, $PAGE;
        $cost = \core_payment\helper::get_cost_as_string((float) $type->price, $type->currency);
        if (empty($confcheckin->paymentaccountid)) {
            // Better no button than one that fails partway through a payment.
            echo $OUTPUT->notification(get_string('error:nopaymentaccount', 'confcheckin'), 'warning', false);
            return;
        }
        static $loaded = false;
        if (!$loaded) {
            $PAGE->requires->js_call_amd('core_payment/gateways_modal', 'init');
            $loaded = true;
        }
        $successurl = \mod_confcheckin\payment\service_provider::get_success_url('tickettype', (int) $type->id);
        echo $OUTPUT->render(new \single_button(
            $action,
            get_string('buyticket', 'confcheckin'),
            'post',
            \single_button::BUTTON_PRIMARY,
            [
                'data-action'      => 'core_payment/triggerPayment',
                'data-component'   => 'mod_confcheckin',
                'data-paymentarea' => 'tickettype',
                'data-itemid'      => $type->id,
                'data-cost'        => $cost,
                'data-successurl'  => $successurl->out(false),
                'data-description' => get_string('purchasedescription', 'confcheckin', format_string($type->name)),
            ]
        ));
    }
}
