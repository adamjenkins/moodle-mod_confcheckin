# mod_confcheckin

**Conference check-in** — a Moodle activity for issuing and selling conference tickets, printing QR-coded badges, recording attendance, and issuing certificates.

*Documentation: English (this file) · [日本語](README.ja.md)*

Part of the [Conference Tools](https://github.com/adamjenkins/moodle-conference-tools) suite:

- [mod_confsubmissions](https://github.com/adamjenkins/moodle-mod_confsubmissions) — call for abstracts
- [mod_confprogram](https://github.com/adamjenkins/moodle-mod_confprogram) — reviewer vetting + public program
- [mod_confscheduler](https://github.com/adamjenkins/moodle-mod_confscheduler) — drag-and-drop block schedule
- **mod_confcheckin** (this plugin) — tickets, badges, QR check-in

## What it does

- **Ticket types** — define any number per instance (e.g. 1-day/3-day, student, presenter), each with a price (defaults to JPY, any ISO 4217 currency — zero-decimal currencies such as JPY only accept whole-number prices), capacity, an optional *availability window* (when it can be purchased or claimed — e.g. an early-bird period — enforced server-side; a checkbox controls whether the actual dates are shown to users or just a generic "not currently available" message), and an optional cap on how many of that type a single user may hold (new types default to 1; blank means unlimited). On the Manage ticket types page, *Visible* (is it listed?) and *Can be issued* (can anyone get one now, whatever the dates?) are switches, and each type shows how many tickets are issued out of how many. Deleting a ticket type also deletes its promo codes (issued tickets are unaffected). A type can be *presenter only* (checked against Conference program — an accepted submission you speak on), or gated on membership of a course group or an enrolment method.
- **One conference ticket each** — mark the ticket types that are for attending the conference (member, student, staff, sponsor and so on). A person can then hold one of them, however they get it: bought, free, promo code, auto-granted, at the door or from a sponsor. Extras such as a banquet are never limited by this. A refused promo code is not used up, and a purchase is refused before the payment. While no type is marked, there is no limit.
- **Promo code report** — give each promo code the name of the sponsor or company it is for, and see who redeemed it. Filter it by sponsor or code, sort it and download it.
- **Documents per ticket type** — four switches on each ticket type say whether it gives a badge, a ticket, a receipt and a certificate. A dinner ticket can give a receipt without giving a badge or a certificate of attendance. The person's QR code is the same everywhere, whatever the switches say.
- **Several tickets per person, with badge markers** — a person can hold tickets of several types at once (for example Conference and Banquet), by any route: purchase, free claim, promo code or auto-grant; each type's own per-user cap still applies. Each ticket type can have a *marker*: a short text code (up to 32 characters) and/or one small image. Each ticket type gets its own template placeholder, `[[ticket_symbol_ID]]` (ID = the ticket type's id, shown in the ticket type list and on the templates page), which prints that type's marker when the badge holder holds that type and nothing when they do not; a type with no marker prints its name. The placeholder uses the id, not the name, so renaming a type never breaks a template. Each person gets **one badge**, printed from their ticket whose type comes first in the display order (put Conference first).
- **One pass per person** — every person holding a ticket has one pass, and every badge and ticket they hold prints the same QR code. Scanning it at a checkpoint finds the person and checks the tickets they hold. A lost or photographed badge can be given a new pass from the tickets and check-in report; the old one then scans as unknown.
- **Purchase & free tickets** — priced tickets are bought through Moodle's `core_payment` (any installed gateway). Price-zero types, promo codes, and group/enrolment auto-grants issue a ticket directly, with no payment or receipt.
- **Auto-grant** — link a ticket type to any number of course groups, or enrolment methods, to issue a free ticket automatically on join/enrol. Someone in several of them gets one ticket. An **Orphaned tickets** report lists auto-granted tickets whose link no longer holds, for manual revocation.
- **Badges, tickets, receipts & certificates** — organiser-edited templates (with placeholder fields drawn from the program, course, user profile and ticket cost) render to PDF, each badge carrying a unique QR code. PDFs embed a bundled Japanese-capable font (Noto Sans JP, regular and bold) so Japanese (and other non-Latin-script) template content renders correctly instead of as mojibake, and bold text and headings print in bold. Each template has its own page size, margin and bleed: the Japanese postcard (hagaki, 100 × 148 mm, the default for badges), a 100 × 150 mm postcard, A6, A4 (the default for the others) or a 91 × 55 mm business card, with an optional 3 or 5 mm bleed and crop marks for a print shop. `[[affiliation]]` prints the holder's institution and department from their profile (`[[institution]]` and `[[department]]` print each alone). Download per-attendee, as a bulk ZIP, or every badge in one PDF, a page each, sorted by last or first name (by the phonetic name where a profile has one), for printing. For pre-printed stock, the badges can also be printed as two layers: the blank stock (the template's static art once) and the holders' details only. A template image is included only from this site or from a host listed in the *Template image hosts* setting; any other is left out, so a template cannot make the server fetch an address of its author's choosing.
- **QR code first** — a ticket holder who opens the activity sees their own QR code at the top, right after the description: the same code as on the badge.
- **Receipts** — a receipt prints what was paid, stored from Moodle's payment record when the ticket is bought, so a later price change does not alter it. On the *Receipt amounts* page a manager can correct an amount (`mod/confcheckin:overridereceipt`); the log keeps the old and the new one.
- **Moving templates** — *Export all templates* saves the four templates, with their pictures and page settings, as one file; *Import templates* brings them into another activity, on this site or another, and asks which ticket type is which.
- **Template web services** — `mod_confcheckin_get_templates`, `mod_confcheckin_save_template` and `mod_confcheckin_preview_template` read, save and preview the templates (`mod/confcheckin:managetemplates`), and `mod_confcheckin_get_tickettypes` lists the ticket types, for reading only (`mod/confcheckin:managetickettypes`). None is in a web service until an administrator adds it to one.
- **Checkpoints and scanning** — scan points such as "Conference entry" and "Reception", each saying which ticket types admit there, whether a person is admitted once or once a day, and whether being admitted there proves attendance. A camera-only web QR scanner (native `BarcodeDetector` where supported, falling back to a vendored jsQR decoder elsewhere, e.g. Safari/Firefox) shows each result as a large panel above the camera with its own sound (*Mute sound* is remembered for your account): green "Admitted", amber "Already admitted", red for no ticket, an unknown badge or another event's badge. The result clears after 4 seconds for privacy. Every scan is logged. A Moodle-app view is also provided, but it has not been tested in a real app build yet (see Notes). A checkpoint that counts for attendance and takes any ticket takes only conference tickets, so a dinner ticket cannot check anyone in to the conference; the dinner gets a checkpoint of its own. Certificates unlock once a person is admitted at a checkpoint that counts for attendance.
- **Walk-ins and door tickets** — after a red "no ticket" result, staff allowed to can let the person in anyway or issue a door ticket on the spot, with an optional note. A setting decides whether walk-ins earn the certificate (on by default).
- **Sponsors' guest tickets** — organisers set up sponsors, each with the ticket type its guests get, an optional allowance and its staff. Sponsor staff scan a guest's badge on a phone to give them the ticket, and can undo it for 30 minutes, until the guest has been let in with it. An organiser can undo it at any time, after a warning when the guest is in, because their entry is removed too. Sponsors never see a list of attendees or of their guests.
- **Tickets and check-in report** — how many tickets of each type were issued and how people got them (purchased, free, promo code, auto-granted, at the door, sponsor's guest), and everyone enrolled with their tickets and check-in to the conference, including those with no ticket. Filter it by ticket type (or no ticket), by how the ticket was obtained and by check-in, sort it by any column, and download it. Staff can check someone in, or undo it, by hand; the *Check in* button is offered only for conference tickets. Visible to editing teachers and managers. A **checkpoint report** shows, for one checkpoint, who came in (and how), who has not come yet and who was turned away, each sortable and downloadable. In separate groups, a staff member without *Access all groups* sees, scans in and downloads badges for only the holders in their own groups. Set *Group mode* in the activity settings, or let the course force it. Sponsors are the exception: their staff can give a guest ticket to someone of any group.

## Requirements

- Moodle 5.2 (`2026042000`) or later; supported on Moodle 5.2–5.3 (`$plugin->supported = [502, 503]`).
- mod_confprogram installed in the same course (its only hard dependency, for presenter-ticket eligibility). It does **not** depend on mod_confsubmissions directly.

## Installation

```
git clone https://github.com/adamjenkins/moodle-mod_confcheckin.git mod/confcheckin
php admin/cli/upgrade.php
```

## Notes

- Pass QR tokens are cryptographically random and globally unique; a restore gives every ticket holder a fresh pass (badges printed for the original activity must be reprinted), and each ticket type's sold count is recomputed from the tickets that actually exist.
- The badge/ticket placeholder delimiter is a site-wide admin setting (default `[[ ]]`).
- Marker images: PNG, JPEG or GIF, one per ticket type (the site's upload limit applies; keep it under 100 KB, as the whole file is embedded in every badge: a bigger one is saved, but with a warning that the badge export will be huge and slow, and the ticket type list keeps flagging it; both offer an optional *Shrink this image* button which, after a confirm, replaces it with a copy about 200 px high in the same format), uploaded in the ticket type form's *Badge marker* section. They are printed 36 px high (about 12 mm) with the width in proportion, which suits a small symbol beside a name, and are embedded in the PDF as inline data (no URL or server path is ever read). These are the three formats TCPDF embeds from inline data; SVG is not accepted for that reason.
- The Moodle-app view uses the `<core-iframe>` site-plugins pattern and has not been verified against a real app build in this environment.

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Adam Jenkins <adam@wisecat.net>
