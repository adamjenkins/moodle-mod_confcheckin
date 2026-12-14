# mod_confcheckin

**Conference check-in** — a Moodle activity for issuing and selling conference tickets, printing QR-coded badges, recording attendance, and issuing certificates.

*Documentation: English (this file) · [日本語](README.ja.md)*

Part of the [Conference Tools](https://github.com/adamjenkins/moodle-conference-tools) suite:

- [mod_confsubmissions](https://github.com/adamjenkins/moodle-mod_confsubmissions) — call for abstracts
- [mod_confprogram](https://github.com/adamjenkins/moodle-mod_confprogram) — reviewer vetting + public program
- [mod_confscheduler](https://github.com/adamjenkins/moodle-mod_confscheduler) — drag-and-drop block schedule
- **mod_confcheckin** (this plugin) — tickets, badges, QR check-in

## What it does

- **Ticket types** — define any number per instance (e.g. 1-day/3-day, student, presenter), each with a price (defaults to JPY, any ISO 4217 currency — zero-decimal currencies such as JPY only accept whole-number prices), capacity, an optional *availability window* (when it can be purchased or claimed — e.g. an early-bird period — enforced server-side; a checkbox controls whether the actual dates are shown to users or just a generic "not currently available" message), and an optional cap on how many of that type a single user may hold (new types default to 1; blank means unlimited). The Manage ticket types page's Visible column is a switch, so a type can be shown/hidden instantly without opening the edit form. Deleting a ticket type also deletes its promo codes (issued tickets are unaffected). A type can be *presenter only* (checked against Conference program — an accepted submission you speak on), or gated on membership of a course group or an enrolment method.
- **Several tickets per person, with badge markers** — a person can hold tickets of several types at once (for example Conference and Banquet), by any route: purchase, free claim, promo code or auto-grant; each type's own per-user cap still applies. Each ticket type can have a *marker*: a short text code (up to 32 characters) and/or one small image. Each ticket type gets its own template placeholder, `[[ticket_symbol_ID]]` (ID = the ticket type's id, shown in the ticket type list and on the templates page), which prints that type's marker when the badge holder holds that type and nothing when they do not; a type with no marker prints its name. The placeholder uses the id, not the name, so renaming a type never breaks a template. Each person gets **one badge**, printed from their ticket whose type comes first in the display order (put Conference first); its QR code checks in that ticket. Every other ticket keeps its own QR code on its own ticket PDF, so the banquet can be checked in separately.
- **Purchase & free tickets** — priced tickets are bought through Moodle's `core_payment` (any installed gateway). Price-zero types, promo codes, and group/enrolment auto-grants issue a ticket directly, with no payment or receipt.
- **Auto-grant** — link a ticket type to a course group or enrolment method to issue a free ticket automatically on join/enrol, kept in sync. An **Orphaned tickets** report lists auto-granted tickets whose link no longer holds, for manual revocation.
- **Badges, tickets, receipts & certificates** — organiser-edited templates (with placeholder fields drawn from the program, course, user profile and ticket cost) render to PDF, each badge carrying a unique QR code. PDFs embed a bundled Japanese-capable font (Noto Sans JP, regular and bold) so Japanese (and other non-Latin-script) template content renders correctly instead of as mojibake, and bold text and headings print in bold. Each template has its own page size and margin: a 100 × 150 mm postcard (the default for badges), A6, A4 (the default for the others) or a 91 × 55 mm business card. `[[affiliation]]` prints the holder's institution and department from their profile (`[[institution]]` and `[[department]]` print each alone). Download per-attendee, as a bulk ZIP, or every badge in one PDF, a page each, sorted by last or first name (by the phonetic name where a profile has one), for printing. A template image is included only from this site or from a host listed in the *Template image hosts* setting; any other is left out, so a template cannot make the server fetch an address of its author's choosing.
- **Check-in** — a camera-only web QR scanner (native `BarcodeDetector` where supported, falling back to a vendored jsQR decoder elsewhere, e.g. Safari/Firefox) records attendance. A Moodle-app view is also provided, but it has not been tested in a real app build yet (see Notes). A successful scan flashes the preview green with a checkmark and plays a short (mutable) beep; the scanned name auto-clears after 3 seconds for privacy. Attendance certificates unlock once a check-in is recorded.
- **Check-in report** — a list, sortable by any column, of every enrolled participant showing ticket-holding and check-in status/time, including who hasn't checked in yet and who holds no ticket at all, with a manual check-in/remove-check-in toggle. Visible to editing teachers and managers. In separate groups, a staff member without *Access all groups* sees, scans in and downloads badges for only the holders in their own groups.

## Requirements

- Moodle 5.2 (`2026042000`) or later; supported on Moodle 5.2–5.3 (`$plugin->supported = [502, 503]`).
- mod_confprogram installed in the same course (its only hard dependency, for presenter-ticket eligibility). It does **not** depend on mod_confsubmissions directly.

## Installation

```
git clone https://github.com/adamjenkins/moodle-mod_confcheckin.git mod/confcheckin
php admin/cli/upgrade.php
```

## Notes

- Ticket QR tokens are cryptographically random and globally unique; a restored ticket always gets a fresh token, and each ticket type's sold count is recomputed from the tickets that actually exist.
- The badge/ticket placeholder delimiter is a site-wide admin setting (default `[[ ]]`).
- Marker images: PNG, JPEG or GIF, one per ticket type (the site's upload limit applies; keep it under 100 KB, as the whole file is embedded in every badge: a bigger one is saved, but with a warning that the badge export will be huge and slow, and the ticket type list keeps flagging it; both offer an optional *Shrink this image* button which, after a confirm, replaces it with a copy about 200 px high in the same format), uploaded in the ticket type form's *Badge marker* section. They are printed 36 px high (about 12 mm) with the width in proportion, which suits a small symbol beside a name, and are embedded in the PDF as inline data (no URL or server path is ever read). These are the three formats TCPDF embeds from inline data; SVG is not accepted for that reason.
- The Moodle-app view uses the `<core-iframe>` site-plugins pattern and has not been verified against a real app build in this environment.

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Adam Jenkins <adam@wisecat.net>
