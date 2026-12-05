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
 * The confirm dialogue of the "Shrink this image" buttons on the ticket type page
 * (owner, 2026-12-05). Each button links to shrinkmarker.php's confirm page, which is
 * the path without JavaScript; this module asks the same question in a dialogue instead
 * and, on Continue, goes to the button's confirmed action URL. Cancel changes nothing.
 * Click handling is delegated, so a button inside a notification shown after a save
 * works too. That copy loses its data-* attributes (a notification queued for the next
 * page is cleaned), so it borrows them from the same ticket type's button in the list,
 * found by its link; if there is none, the link opens the confirm page as without
 * JavaScript.
 *
 * @module     mod_confcheckin/shrinkmarker
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';

const SELECTOR = 'a.mod_confcheckin-shrinkmarker';
const FULLSELECTOR = '[data-action="mod_confcheckin-shrinkmarker"][data-confirmurl]';

/**
 * The button carrying the dialogue's data for a clicked button: itself, or the button
 * with the same link elsewhere on the page.
 *
 * @param {HTMLAnchorElement} button The clicked "Shrink this image" link
 * @return {HTMLElement|null}
 */
const findFullButton = (button) => {
    if (button.dataset.confirmurl) {
        return button;
    }
    return Array.from(document.querySelectorAll(FULLSELECTOR)).find((other) => other.href === button.href) || null;
};

/**
 * Shows the confirm dialogue for one button, and follows its action URL on Continue.
 *
 * @param {HTMLElement} button The "Shrink this image" link
 * @return {Promise<void>}
 */
const confirmShrink = async(button) => {
    try {
        await Notification.saveCancelPromise(
            button.dataset.title,
            button.dataset.question,
            button.dataset.continue
        );
    } catch (error) {
        // Cancel or closing the dialogue rejects: leave the image as it is.
        return;
    }
    window.location.href = button.dataset.confirmurl;
};

/**
 * Wires every "Shrink this image" button on the page.
 *
 * @return {void}
 */
export const init = () => {
    document.addEventListener('click', (event) => {
        const clicked = event.target.closest(SELECTOR);
        const button = clicked ? findFullButton(clicked) : null;
        if (!button) {
            return;
        }
        event.preventDefault();
        confirmShrink(button);
    });
};
