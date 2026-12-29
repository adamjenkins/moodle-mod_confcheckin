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
 * The "Show my ticket" links beside "You already have a ticket for this" (owner, 2026-12-29): each scrolls to the
 * ticket's row in "Your tickets" and makes it flash. Without JavaScript the link is an ordinary jump to the row.
 *
 * @module     mod_confcheckin/show_ticket
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTOR = '[data-action="mod_confcheckin-showticket"]';
const FLASH = 'mod_confcheckin-flash';

/**
 * Starts listening for the links.
 */
export const init = () => {
    document.addEventListener('click', (event) => {
        const link = event.target.closest(SELECTOR);
        if (!link) {
            return;
        }
        const rows = link.dataset.tickets.split(',')
            .map((id) => document.getElementById(`confcheckin-ticket-${id}`)?.closest('tr'))
            .filter(Boolean);
        if (!rows.length) {
            return;
        }
        event.preventDefault();
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        rows[0].scrollIntoView({behavior: still ? 'auto' : 'smooth', block: 'center'});
        rows.forEach((row) => {
            // Taken off and put back, so that a second click flashes again.
            row.classList.remove(FLASH);
            void row.offsetWidth;
            row.classList.add(FLASH);
        });
        // Keyboard and screen reader users arrive at the row too.
        rows[0].tabIndex = -1;
        rows[0].focus({preventScroll: true});
    });
};
