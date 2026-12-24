# Changes

## v0.2.1

- **Groups are obeyed everywhere except for sponsors.** In a course that forces separate groups, staff limited to
  their own groups now see only those people in the check-in report, badge downloads, Checkpoints counts, Orphaned
  tickets and the "Turned away" list. The scanner already worked this way. The activity has its own *Group mode*
  setting too; existing activities keep "No groups" unless their course forces a mode.
- **Only an organiser can undo a guest ticket once the guest is in.** Undoing also erases the guest's entry and the
  certificate it earned, so the organiser is warned first. A sponsor's staff can still undo it before that.
- The scanner no longer reads the same badge again while its buttons are shown, and no longer gives a ticket straight
  back after an undo while the badge is still in front of the camera.
- The scanner remembers *Mute sound* for your account, also after a new login. Please set it once more after
  upgrading.
- Talk times on badges and the ticket date use the site's time zone. They used the time zone of whoever made the PDF.

## v0.2.0

One pass per person, checkpoints with green, amber and red scanning, walk-ins and door tickets,
a checkpoint report, sponsors' guest tickets, and badges ready for a print shop. The database
gains new tables; upgrading keeps every ticket, check-in and earned certificate.

- **One pass per person.** Every badge and ticket a person holds prints the same QR code, and
  scanning it finds the person and the tickets they hold. "Reissue pass" on the check-in report
  replaces a lost or photographed badge's code. A restored copy of the activity gets new passes,
  so badges must be reprinted for it.
- **Checkpoints.** Scan points such as "Conference entry" and "Reception", each with the ticket
  types that admit there, once or once a day, and whether it proves attendance. Certificates
  follow admission at a checkpoint that counts. Every existing activity gets one "Check-in"
  checkpoint holding its existing check-ins.
- **The scanner** asks where it is scanning and shows each result as a large panel above the
  camera, with its own sound: green admitted, amber already admitted (when and by whom), red no
  ticket (naming the tickets the person does hold), badge not recognised, or another event's
  badge. Every scan is logged.
- **Walk-ins and door tickets.** After a red "no ticket", staff with the new capability
  `mod/confcheckin:admitwalkin` can let the person in anyway or issue a door ticket with a note.
  An activity setting decides whether walk-ins earn the certificate (on by default).
- **Checkpoint report:** who came in (and how), who has not come yet, and who was turned away,
  for one checkpoint, sortable and downloadable. The group rule applies.
- **Sponsors' guest tickets.** Organisers set up sponsors with the ticket type their guests get,
  an optional allowance and their staff. Sponsor staff scan a guest's badge on a phone to give
  the ticket, and can undo it for 30 minutes; organisers can undo any at any time. A guest's
  scan says "Guest of <sponsor>". Sponsors never get a list of attendees or of their guests.
  New capability `mod/confcheckin:grantsponsorticket`.
- **Badges.** Page size, margin and bleed per template, with the Japanese postcard (hagaki,
  100 × 148 mm) as the badge default; crop marks and print-shop boxes with a bleed; every badge
  in one PDF sorted by last or first name; blank-stock and details-only print layers for
  pre-printed stock; a bold Japanese font. New placeholders: `[[affiliation]]`,
  `[[institution]]`, `[[department]]`, the separate name fields, `[[qrcodesmall]]`,
  `[[ticketid]]`, `[[ticketdate]]`, a presenter-only block and the talk's date, time and room.
- **Fixes.** A backup and restore keeps a template's embedded images, its badge markers and its
  ticket types' groups. Before this release the code was audited, and these were fixed (each
  with a test, except the two-phone race, which a one-request-at-a-time test cannot reproduce):
  - a door ticket can no longer be issued twice;
  - two phones can no longer give the same guest two tickets;
  - an organiser's undo on the Sponsors page now applies the group rule;
  - names and notes are escaped in the staff picker, the report's HTML and PDF downloads and
    one error message;
  - restore cleans checkpoint and sponsor names, door notes and scan outcomes;
  - a guest's privacy export names their sponsor.
  - a presenter's talks that are not scheduled (or share a time) now always print in the order
    they were submitted, the same on every print.
- The release is published to the Moodle Plugins directory from its git tag.

See `changelog.md` for the full development history.
