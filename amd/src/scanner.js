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

import Ajax from 'core/ajax';
import {get_strings as getStrings} from 'core/str';
import {setUserPreference} from 'core_user/repository';

/**
 * QR check-in scanner (scan.php, camera-only rework 2026-07-09): submits a
 * scanned pass to mod_confcheckin_scan at the page's checkpoint and shows the
 * result inline.
 *
 * Since checkpoints (2026-12-15) the result is a big panel in one of three
 * colours, each with its own sound, so the door can read it at a glance:
 * green (admitted), amber (already admitted here), red (no ticket that admits
 * here, or not a pass of this event). After a red "no ticket" result, staff who
 * may admit walk-ins get "Let in anyway" and a door ticket for each ticket type
 * that admits here, with a note (mod_confcheckin_admit_walkin and
 * mod_confcheckin_issue_door_ticket, sent the token just scanned).
 *
 * On the sponsor page (sponsor.php) the same scanner gives the sponsor's guest
 * ticket instead (mod_confcheckin_sponsor_grant_ticket) and offers Undo
 * (mod_confcheckin_sponsor_undo_ticket) while the sponsor may still undo. It
 * shows only the person just scanned: no list (owner, 2026-12-15).
 *
 * Camera starts automatically on page load -- there is no manual/typed input
 * path any more. Two decode strategies are supported, chosen once per page
 * load (chooseDecodeStrategy()):
 * - The browser's native BarcodeDetector API, where available (Chromium-
 *   based browsers only).
 * - A fallback to the vendored jsQR pure-JS decoder (thirdparty/jsQR/,
 *   loaded as a plain global by scan.php) for every other browser, notably
 *   Safari/iPhone and Firefox, neither of which implement BarcodeDetector.
 *   Without this fallback "always a camera" would only actually work on
 *   Chromium.
 * Both strategies feed the same detectLoop()/submitToken() pipeline, so
 * nothing downstream of a decoded value differs between them.
 *
 * getUserMedia is requested with an "ideal" (not exact) environment-facing
 * constraint first, falling back to no constraint at all on failure -- a
 * bare/exact facingMode constraint can throw OverconstrainedError on a
 * desktop webcam with no facingMode metadata at all, which is believed to be
 * why desktop webcams previously failed to activate. When more than one
 * camera is available, enumerateDevices() populates a device-select control
 * so the operator can switch (e.g. front/back on a phone, or between
 * multiple webcams on a desktop).
 *
 * For attendee privacy, the result panel auto-clears a few seconds after being
 * shown (not while its walk-in actions wait for a choice), so a scanned name never stays on
 * screen indefinitely.
 *
 * @module     mod_confcheckin/scanner
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** How long a decoded value must go unseen before it can trigger another submit. */
const REDETECT_COOLDOWN_MS = 3000;

/** How long the result panel and each log entry stay visible before clearing, for privacy. */
const RESULT_HIDE_MS = 4000;

/**
 * The sound of each result colour: [frequency Hz, start s, length s] per tone. Green one high
 * tone, amber two middle ones, red a long low one -- told apart without looking.
 */
const TONES = {
    green: [[880, 0, 0.18]],
    amber: [[660, 0, 0.12], [660, 0.2, 0.12]],
    red: [[220, 0, 0.5]],
};

/** Decode-loop poll interval (~10fps): keeps pure-JS (jsQR) decoding from pegging the CPU. */
const FRAME_INTERVAL_MS = 100;

/** The user preference the mute checkbox's state is kept in (classes/output/scanner.php ticks the box from it). */
const MUTE_PREFERENCE = 'mod_confcheckin_scannermuted';

/**
 * Calls mod_confcheckin_scan at the page's checkpoint, or on the sponsor page
 * mod_confcheckin_sponsor_grant_ticket.
 *
 * @param {Object} state The module state object
 * @param {String} token The scanned pass token
 * @return {Promise}
 */
const scanPass = (state, token) => (state.sponsorid
    ? Ajax.call([{
        methodname: 'mod_confcheckin_sponsor_grant_ticket',
        args: {cmid: state.cmid, sponsorid: state.sponsorid, token},
    }])
    : Ajax.call([{
        methodname: 'mod_confcheckin_scan',
        args: {cmid: state.cmid, checkpointid: state.checkpointid, token},
    }]))[0];

/**
 * Calls one of the red result's actions: mod_confcheckin_admit_walkin or
 * mod_confcheckin_issue_door_ticket, for the token just scanned.
 *
 * @param {String} methodname The web service
 * @param {Object} args Its arguments
 * @return {Promise}
 */
const callAction = (methodname, args) => Ajax.call([{methodname, args}])[0];

/**
 * Plays the result colour's sound (TONES) via the Web Audio API (user request,
 * 2026-07-08 -- feedback that a scan succeeded, distinct from the visual-only
 * border flash/checkmark, useful when not looking directly at the screen/camera
 * preview). Synthesised rather than an audio file asset: no third-party asset
 * to license, matching this module's own no-third-party-vendoring-unless-
 * necessary posture (jsQR being the one deliberate exception -- see the module
 * docblock above for why that one *is* vendored).
 *
 * Silently does nothing if muted, or if the Web Audio API is unavailable (e.g.
 * some older/embedded web views) -- an inability to beep must never break
 * scanning itself, matching submitToken()'s own "never throw" contract.
 *
 * @param {Object} state The module state object
 * @param {String} colour green, amber or red
 */
const playTone = (state, colour) => {
    if (state.muted) {
        return;
    }

    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) {
            return;
        }
        // Created lazily, on first actual use, and reused after that -- browsers
        // increasingly require an AudioContext to be created/resumed from within a
        // user-gesture-triggered call stack; the first successful scan (itself
        // downstream of the camera-permission gesture) satisfies that, whereas
        // creating it eagerly in init() would not.
        if (!state.audioContext) {
            state.audioContext = new AudioContextClass();
        }
        const ctx = state.audioContext;

        (TONES[colour] || TONES.red).forEach(([frequency, start, length]) => {
            const oscillator = ctx.createOscillator();
            const gain = ctx.createGain();
            const at = ctx.currentTime + start;
            oscillator.type = colour === 'red' ? 'square' : 'sine';
            oscillator.frequency.value = frequency;
            // Ramp rather than a hard on/off: avoids an audible click at the start/end
            // of the tone. Exponential ramps can't target exactly 0, hence 0.0001.
            gain.gain.setValueAtTime(0.0001, at);
            gain.gain.exponentialRampToValueAtTime(colour === 'red' ? 0.15 : 0.3, at + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, at + length);
            oscillator.connect(gain);
            gain.connect(ctx.destination);
            oscillator.start(at);
            oscillator.stop(at + length + 0.02);
        });
    } catch (exception) {
        window.console.warn(exception);
    }
};

/**
 * Triggers the camera preview's success flash: a green border pulse plus a
 * checkmark pop, both pure-CSS animations (see styles.css) restarted here by
 * removing and re-adding the class -- necessary so two successes in quick
 * succession (e.g. two attendees scanned back to back) each get their own full
 * animation instead of the second being a no-op because the class was already
 * present.
 *
 * @param {Object} state The module state object
 */
const flashCameraSuccess = (state) => {
    state.videoWrapEl.classList.remove('mod_confcheckin-scanner-flash');
    // Forces a reflow so the class removal above is actually applied before it's
    // added back, or the browser would coalesce the two into a no-op change.
    void state.videoWrapEl.offsetWidth;
    state.videoWrapEl.classList.add('mod_confcheckin-scanner-flash');
};

/**
 * Sets the result panel's content and schedules it to clear after
 * RESULT_HIDE_MS, for attendee privacy. A single shared timeout is correct
 * here (unlike the per-entry log timers): the panel only ever shows the most
 * recent result, so a newer call legitimately supersedes and reschedules any
 * pending hide from a previous one. Text only (textContent), never HTML.
 *
 * @param {Object} state The module state object
 * @param {String|null} colour green, amber, red, or null for a neutral line
 * @param {String} title The big line
 * @param {String} name The person's name, or ''
 * @param {String} detail A smaller line, or ''
 * @param {Boolean} keep Keep it shown (while its actions wait for a choice)
 */
const showResult = (state, colour, title, name = '', detail = '', keep = false) => {
    window.clearTimeout(state.resultHideTimeout);
    hideActions(state);
    state.resultEl.className = 'mod_confcheckin-scanner-result'
        + (colour ? ` mod_confcheckin-scanner-result-${colour}` : '');
    state.resultEl.replaceChildren();
    [[title, 'title'], [name, 'name'], [detail, 'detail']].forEach(([text, part]) => {
        if (text) {
            const line = document.createElement('div');
            line.className = `mod_confcheckin-scanner-result-${part}`;
            appendBilingual(line, text);
            state.resultEl.appendChild(line);
        }
    });
    // On a phone the panel may have been scrolled off; bring it back without jumping if it shows.
    state.resultEl.scrollIntoView({block: 'nearest'});
    if (!keep) {
        state.resultHideTimeout = window.setTimeout(() => resetResult(state), RESULT_HIDE_MS);
    }
};

/**
 * Empties the result panel back to its "ready" line.
 *
 * @param {Object} state The module state object
 */
const resetResult = (state) => {
    hideActions(state);
    state.resultEl.className = 'mod_confcheckin-scanner-result';
    state.resultEl.replaceChildren();
    const line = document.createElement('div');
    line.className = 'mod_confcheckin-scanner-result-detail';
    line.textContent = state.strings.scanready;
    state.resultEl.appendChild(line);
};

/**
 * Appends text to an element, breaking the line after each " / " so a bilingual name
 * ("Individual participant / 一般参加") breaks between its languages, not inside a word.
 *
 * @param {HTMLElement} element The element
 * @param {String} text Plain text
 */
const appendBilingual = (element, text) => {
    text.split(' / ').forEach((part, index, parts) => {
        element.appendChild(document.createTextNode(index < parts.length - 1 ? `${part} /` : part));
        if (index < parts.length - 1) {
            element.appendChild(document.createElement('br'));
        }
    });
};

/**
 * Hides the red result's actions.
 *
 * @param {Object} state The module state object
 */
const hideActions = (state) => {
    state.actionsEl.hidden = true;
    state.actionsEl.replaceChildren();
};

/**
 * Shows the scanner's result: the panel, its sound, the camera flash for a new admission, and
 * after a red "no ticket" result the actions the staff may take.
 *
 * @param {Object} state The module state object
 * @param {Object} result The web service's result
 * @param {String} token The pass token the result is for
 */
const presentResult = (state, result, token) => {
    const withActions = result.canwalkin || result.canundo;
    showResult(state, result.colour, result.title, result.name, result.detail, withActions);
    playTone(state, result.colour);
    if (result.colour === 'green') {
        flashCameraSuccess(state);
    }
    if (withActions) {
        showActions(state, result, token);
    }
};

/**
 * Builds a result's actions: after a red "no ticket", a note, "Let in anyway", a door ticket
 * per type and Cancel; after a sponsor's grant, Undo and Done.
 *
 * @param {Object} state The module state object
 * @param {Object} result The web service's result
 * @param {String} token The pass token the actions are for
 */
const showActions = (state, result, token) => {
    const args = state.sponsorid
        ? {cmid: state.cmid, sponsorid: state.sponsorid, token}
        : {cmid: state.cmid, checkpointid: state.checkpointid, token};
    const run = async(methodname, extra) => {
        state.actionsEl.querySelectorAll('button, input').forEach((el) => {
            el.disabled = true;
        });
        try {
            const actionResult = await callAction(methodname, {...args, ...extra});
            if (methodname === 'mod_confcheckin_sponsor_undo_ticket' && actionResult.outcome !== 'confirmundo') {
                // The badge is often still in view: scanning it again would grant the ticket back.
                state.heldToken = token;
                state.heldTokenTime = Date.now();
            }
            presentResult(state, actionResult, token);
        } catch (exception) {
            showResult(state, 'red', exception.message || String(exception));
            playTone(state, 'red');
        }
    };
    const button = (text, className, handler) => {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = `btn ${className}`;
        el.textContent = text;
        el.addEventListener('click', handler);
        state.actionsEl.appendChild(el);
        return el;
    };

    if (result.canundo) {
        // An organiser undoing the ticket of a guest who is already in is warned first (outcome
        // confirmundo); Undo on that warning confirms it.
        button(state.strings.undo, 'btn-outline-danger', () => run(
            'mod_confcheckin_sponsor_undo_ticket',
            {confirmed: result.outcome === 'confirmundo'}
        ));
        button(state.strings.done, 'btn-secondary', () => resetResult(state));
        state.actionsEl.hidden = false;
        return;
    }

    const label = document.createElement('label');
    label.className = 'mod_confcheckin-scanner-note';
    label.textContent = state.strings.doornote;
    const note = document.createElement('input');
    note.type = 'text';
    note.maxLength = 255;
    note.className = 'form-control';
    label.appendChild(note);
    state.actionsEl.appendChild(label);

    button(state.strings.letinanyway, 'btn-warning', () => run('mod_confcheckin_admit_walkin', {}));
    result.doortypes.forEach((type) => {
        button(`${state.strings.issuedoorticket}: ${type.name}`, 'btn-primary',
            () => run('mod_confcheckin_issue_door_ticket', {tickettypeid: type.id, note: note.value}));
    });
    button(state.strings.cancel, 'btn-secondary', () => resetResult(state));
    state.actionsEl.hidden = false;
};

/**
 * Submits one decoded token: calls the AJAX endpoint, shows the result
 * (green/amber/red) in the result panel with its sound, and logs it. Never
 * throws -- an AJAX exception (capability loss mid-session, a network error)
 * is caught and shown as a red result like any other outcome, so one bad scan
 * never breaks the scanning session.
 *
 * @param {Object} state The module state object
 * @param {String} token The scanned pass token
 * @return {Promise}
 */
const submitToken = async(state, token) => {
    const trimmed = token.trim();
    if (!trimmed) {
        return null;
    }

    showResult(state, null, state.strings.scanning);

    try {
        const result = await scanPass(state, trimmed);
        // The border flash and checkmark only for a new admission (presentResult()): a
        // re-scan of a still-visible badge must not look like "this just worked" again.
        presentResult(state, result, trimmed);

        return result;
    } catch (exception) {
        const message = exception.message || String(exception);
        showResult(state, 'red', message);
        playTone(state, 'red');

        return null;
    }
};

/**
 * Maps a getUserMedia failure to one of this module's specific cameraerror*
 * lang strings, so the operator sees an actionable message rather than one
 * generic catch-all -- there is no fallback UI left to point them at instead.
 *
 * @param {DOMException|Error} exception The rejected/thrown getUserMedia error
 * @return {String} A key into state.strings
 */
const cameraErrorKeyFor = (exception) => {
    const name = exception && exception.name;
    if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
        return 'cameraerrorDenied';
    }
    if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
        return 'cameraerrorNotfound';
    }
    return 'cameraerror';
};

/**
 * Shows the page-level camera-error banner. Distinct from showResult() above:
 * this is a blocking "the page can't work at all" state, not a routine scan
 * outcome, so it's a separate element (role="alert") that isn't subject to the
 * 3-second auto-hide.
 *
 * @param {Object} state The module state object
 * @param {String} key A key into state.strings (typically from cameraErrorKeyFor())
 */
const showCameraError = (state, key) => {
    state.errorEl.textContent = state.strings[key] || state.strings.cameraerror;
    state.errorEl.hidden = false;
};

/**
 * Hides the page-level camera-error banner, e.g. once a retry (switching
 * camera) succeeds after an earlier failure.
 *
 * @param {Object} state The module state object
 */
const hideCameraError = (state) => {
    state.errorEl.hidden = true;
    state.errorEl.textContent = '';
};

/**
 * Stops every track on the current media stream, if any. Must happen before
 * requesting a new stream (e.g. switching camera) rather than after -- some
 * browsers/OSes refuse a second concurrent open of a device that's still
 * held, and holding two camera handles open is a resource leak regardless.
 *
 * @param {Object} state The module state object
 */
const stopMediaTracks = (state) => {
    if (state.mediaStream) {
        state.mediaStream.getTracks().forEach((track) => track.stop());
        state.mediaStream = null;
    }
};

/**
 * Attaches a newly acquired media stream to the <video> element and starts
 * playback, revealing the video/videowrap (both start hidden in scan.php's
 * markup so nothing shows before a stream is actually live).
 *
 * @param {Object} state The module state object
 * @param {MediaStream} stream The acquired camera stream
 * @return {Promise}
 */
const attachStream = async(state, stream) => {
    state.mediaStream = stream;
    state.videoEl.srcObject = stream;
    state.videoEl.hidden = false;
    state.videoWrapEl.hidden = false;
    // On a phone, the heading and help text above would push the result panel and the camera
    // off the screen: start with the scanner at the top, so both show without scrolling.
    state.rootEl.scrollIntoView({block: 'start'});
    // Belt-and-suspenders alongside the playsinline/muted/autoplay attributes
    // already in scan.php's markup -- iOS Safari is known to be picky about
    // whether these are present in the initial HTML vs. only set later via JS.
    state.videoEl.muted = true;
    state.videoEl.playsInline = true;
    await state.videoEl.play();
};

/**
 * Acquires the initial camera stream. Requests an "ideal" (not exact)
 * environment-facing camera first -- a bare/exact facingMode constraint can
 * throw OverconstrainedError on a webcam with no facingMode metadata at all,
 * which is believed to be why desktop webcams previously never activated --
 * and falls back to no constraint whatsoever (any camera at all) if that
 * first attempt fails for any reason.
 *
 * @return {Promise<MediaStream>}
 */
const acquireInitialStream = async() => {
    try {
        return await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}}});
    } catch (exception) {
        return await navigator.mediaDevices.getUserMedia({video: true});
    }
};

/**
 * Enumerates available cameras and populates the device-select control, only
 * revealing it when there's more than one (avoids UI clutter on the common
 * single-camera-phone case). Device labels are blank until permission has
 * been granted at least once, which by this point it has -- but a device can
 * still report a blank label in some browsers, hence the numbered fallback.
 *
 * @param {Object} state The module state object
 * @return {Promise}
 */
const populateCameraSelect = async(state) => {
    let devices;
    try {
        devices = await navigator.mediaDevices.enumerateDevices();
    } catch (exception) {
        return;
    }

    const videoInputs = devices.filter((device) => device.kind === 'videoinput');
    if (videoInputs.length < 2) {
        return;
    }

    state.cameraSelectEl.innerHTML = '';
    videoInputs.forEach((device, index) => {
        const option = document.createElement('option');
        option.value = device.deviceId;
        option.textContent = device.label || `${state.strings.scanwithcamera} ${index + 1}`;
        state.cameraSelectEl.appendChild(option);
    });

    const activeTrack = state.mediaStream && state.mediaStream.getVideoTracks()[0];
    const activeDeviceId = activeTrack && activeTrack.getSettings ? activeTrack.getSettings().deviceId : null;
    if (activeDeviceId) {
        state.cameraSelectEl.value = activeDeviceId;
    }

    state.cameraSelectLabelEl.hidden = false;
};

/**
 * Switches to the camera chosen in the device-select control. Keeps the
 * existing detect loop running (it reads state.videoEl on every tick, whose
 * srcObject this swaps) rather than tearing it down and restarting it, to
 * avoid a flash/gap in scanning.
 *
 * @param {Object} state The module state object
 * @return {Promise}
 */
const switchCamera = async(state) => {
    const deviceId = state.cameraSelectEl.value;
    if (!deviceId) {
        return;
    }

    stopMediaTracks(state);
    try {
        const stream = await navigator.mediaDevices.getUserMedia({video: {deviceId: {exact: deviceId}}});
        await attachStream(state, stream);
        hideCameraError(state);
    } catch (exception) {
        showCameraError(state, cameraErrorKeyFor(exception));
    }
};

/**
 * Decodes one frame via the native BarcodeDetector API.
 *
 * @param {Object} state The module state object
 * @return {Promise<?String>} The decoded value, or null if nothing was found
 */
const detectWithBarcodeDetector = async(state) => {
    const barcodes = await state.detector.detect(state.videoEl);
    return barcodes.length ? barcodes[0].rawValue : null;
};

/**
 * Decodes one frame via the vendored jsQR fallback: draws the current video
 * frame to an offscreen canvas (created once, resized only when the video's
 * own dimensions change) and feeds its pixel data to jsQR().
 *
 * @param {Object} state The module state object
 * @return {Promise<?String>} The decoded value, or null if nothing was found
 */
const decodeWithJsQR = async(state) => {
    const {videoEl, jsQRCanvas: canvas, jsQRCtx: ctx} = state;
    if (!videoEl.videoWidth || !videoEl.videoHeight) {
        return null;
    }

    if (canvas.width !== videoEl.videoWidth || canvas.height !== videoEl.videoHeight) {
        canvas.width = videoEl.videoWidth;
        canvas.height = videoEl.videoHeight;
    }

    ctx.drawImage(videoEl, 0, 0, canvas.width, canvas.height);
    const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const result = window.jsQR(imageData.data, imageData.width, imageData.height);
    return result ? result.data : null;
};

/**
 * Chooses which decode strategy to use for this page load: the native
 * BarcodeDetector API where it genuinely supports the 'qr_code' format, else
 * the vendored jsQR fallback, else a page-level error (effectively
 * unreachable once jsQR is vendored, but a defined state rather than an
 * undefined one).
 *
 * 'BarcodeDetector' in window alone is not enough (bug report, 2026-07-07:
 * "QR scanner when tried on Android didn't recognise/process QR codes. Camera
 * activated, but no QR code was read"): some Android browsers expose the
 * BarcodeDetector constructor without actually supporting the 'qr_code'
 * format, in which case getSupportedFormats() (or, defensively, the
 * constructor itself) can fail to confirm support -- checked here up front
 * so this falls through to jsQR instead of silently never detecting anything.
 *
 * @param {Object} state The module state object
 * @return {Promise}
 */
const chooseDecodeStrategy = async(state) => {
    if ('BarcodeDetector' in window) {
        try {
            const formats = await window.BarcodeDetector.getSupportedFormats();
            if (formats.includes('qr_code')) {
                state.detector = new window.BarcodeDetector({formats: ['qr_code']});
                state.decodeFrame = detectWithBarcodeDetector;
                return;
            }
        } catch (exception) {
            window.console.warn(exception);
        }
    }

    if (typeof window.jsQR === 'function') {
        state.jsQRCanvas = document.createElement('canvas');
        state.jsQRCtx = state.jsQRCanvas.getContext('2d', {willReadFrequently: true});
        state.decodeFrame = decodeWithJsQR;
        return;
    }

    showCameraError(state, 'noqrdecodersupport');
};

/**
 * Runs the decode loop via requestAnimationFrame, throttled to roughly
 * FRAME_INTERVAL_MS between actual decode attempts (scheduling every frame
 * regardless would peg the CPU unnecessarily, especially for the pure-JS
 * jsQR path). A detected value is fed into submitToken(), with a cooldown so
 * the same still-visible QR code is not resubmitted on every poll. While a
 * code's action buttons are on screen it is not resubmitted at all (that would
 * replace them, or the warning before an undo), and after an undo only once it
 * has left the camera's view.
 *
 * @param {Object} state The module state object
 */
const detectLoop = (state) => {
    const tick = async(timestamp) => {
        if (!state.cameraActive) {
            return;
        }

        if (!state.lastFrameTime || (timestamp - state.lastFrameTime) >= FRAME_INTERVAL_MS) {
            state.lastFrameTime = timestamp;
            try {
                const value = await state.decodeFrame(state);
                const now = Date.now();
                const isHeld = value && state.heldToken !== null && value.trim() === state.heldToken;
                if (isHeld) {
                    state.heldTokenTime = now;
                } else if (value || (now - state.heldTokenTime) > REDETECT_COOLDOWN_MS) {
                    state.heldToken = null;
                }
                const isWaiting = value === state.lastDetected && !state.actionsEl.hidden;
                if (value && !isHeld && !isWaiting) {
                    if (value !== state.lastDetected || (now - state.lastDetectedTime) > REDETECT_COOLDOWN_MS) {
                        state.lastDetected = value;
                        state.lastDetectedTime = now;
                        await submitToken(state, value);
                    }
                }
            } catch (exception) {
                // A transient decode error on one frame is not worth surfacing; the
                // loop simply tries again on the next frame.
                window.console.warn(exception);
            }
        }

        window.requestAnimationFrame(tick);
    };

    window.requestAnimationFrame(tick);
};

/**
 * Stops scanning entirely (page unload only -- there is no manual "stop"
 * control any more, camera runs for the page's whole lifetime).
 *
 * @param {Object} state The module state object
 */
const stopCameraScanning = (state) => {
    state.cameraActive = false;
    stopMediaTracks(state);
};

/**
 * Starts the camera and, once a stream is live, the decode loop. Runs the
 * pre-flight guards first (secure context, getUserMedia existing at all)
 * since there is no fallback UI left to degrade to -- each failure mode gets
 * its own specific on-page message instead.
 *
 * @param {Object} state The module state object
 * @return {Promise}
 */
const startScanning = async(state) => {
    if (!window.isSecureContext) {
        showCameraError(state, 'cameraerrorInsecurecontext');
        return;
    }
    if (!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
        showCameraError(state, 'cameraerrorNotsupported');
        return;
    }

    let stream;
    try {
        stream = await acquireInitialStream();
    } catch (exception) {
        showCameraError(state, cameraErrorKeyFor(exception));
        return;
    }

    await attachStream(state, stream);
    hideCameraError(state);
    state.cameraActive = true;

    await populateCameraSelect(state);
    await chooseDecodeStrategy(state);

    if (state.decodeFrame) {
        detectLoop(state);
    }
};

/**
 * Initialises the scanner page.
 *
 * @param {Number} cmid The confcheckin course-module id
 * @param {Number} checkpointid The checkpoint this page scans at, or 0 on the sponsor page
 * @param {Number} sponsorid The sponsor whose guest tickets this page gives, or 0
 * @return {Promise}
 */
export const init = async(cmid, checkpointid, sponsorid = 0) => {
    const root = document.getElementById('mod_confcheckin-scanner-root');
    if (!root) {
        return;
    }

    const [
        scanning, scanwithcamera, cameraerror,
        cameraerrorDenied, cameraerrorNotfound, cameraerrorInsecurecontext,
        cameraerrorNotsupported, noqrdecodersupport,
        scanready, doornote, letinanyway, issuedoorticket, cancel, undo, done,
    ] = await getStrings([
        {key: 'scanning', component: 'mod_confcheckin'},
        {key: 'scanwithcamera', component: 'mod_confcheckin'},
        {key: 'cameraerror', component: 'mod_confcheckin'},
        {key: 'cameraerror_denied', component: 'mod_confcheckin'},
        {key: 'cameraerror_notfound', component: 'mod_confcheckin'},
        {key: 'cameraerror_insecurecontext', component: 'mod_confcheckin'},
        {key: 'cameraerror_notsupported', component: 'mod_confcheckin'},
        {key: 'noqrdecodersupport', component: 'mod_confcheckin'},
        {key: 'scanready', component: 'mod_confcheckin'},
        {key: 'doornote', component: 'mod_confcheckin'},
        {key: 'letinanyway', component: 'mod_confcheckin'},
        {key: 'issuedoorticket', component: 'mod_confcheckin'},
        {key: 'cancel', component: 'core'},
        {key: 'undo', component: 'mod_confcheckin'},
        {key: 'done', component: 'mod_confcheckin'},
    ]);

    // The camera error keys are the camelCase forms of their lang strings' keys
    // (cameraerror_denied is cameraerrorDenied): see cameraErrorKeyFor().
    const strings = {
        scanning, scanwithcamera, cameraerror, noqrdecodersupport,
        scanready, doornote, letinanyway, issuedoorticket, cancel, undo, done,
        cameraerrorDenied, cameraerrorNotfound, cameraerrorInsecurecontext, cameraerrorNotsupported,
    };

    const state = {
        cmid,
        checkpointid,
        sponsorid,
        rootEl: root,
        resultEl: root.querySelector('.mod_confcheckin-scanner-result'),
        errorEl: root.querySelector('.mod_confcheckin-scanner-error'),
        actionsEl: root.querySelector('.mod_confcheckin-scanner-actions'),
        videoEl: root.querySelector('.mod_confcheckin-scanner-video'),
        videoWrapEl: root.querySelector('.mod_confcheckin-scanner-videowrap'),
        cameraSelectEl: root.querySelector('.mod_confcheckin-scanner-cameraselect'),
        cameraSelectLabelEl: root.querySelector('.mod_confcheckin-scanner-cameraselectlabel'),
        muteToggleEl: root.querySelector('.mod_confcheckin-scanner-mute'),
        cameraActive: false,
        mediaStream: null,
        detector: null,
        decodeFrame: null,
        jsQRCanvas: null,
        jsQRCtx: null,
        lastDetected: null,
        lastDetectedTime: 0,
        // A code whose ticket was just undone, and when it was last in view.
        heldToken: null,
        heldTokenTime: 0,
        lastFrameTime: 0,
        resultHideTimeout: null,
        // Kept across page loads (user request, 2026-07-08): a browser refresh mid-event
        // shouldn't un-mute a choice already made for a noisy check-in desk. The server
        // ticks the box from the user preference; localStorage lost it at every cache
        // purge and login.
        muted: root.querySelector('.mod_confcheckin-scanner-mute').checked,
        audioContext: null,
        strings,
    };

    state.muteToggleEl.addEventListener('change', () => {
        state.muted = state.muteToggleEl.checked;
        // Not saving it must not stop the scanner: the choice still holds on this page.
        setUserPreference(MUTE_PREFERENCE, state.muted ? '1' : '0').catch((exception) => window.console.warn(exception));
    });

    state.cameraSelectEl.addEventListener('change', () => switchCamera(state));

    window.addEventListener('beforeunload', () => stopCameraScanning(state));

    await startScanning(state);
};
