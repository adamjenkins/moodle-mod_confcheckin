# Changelog

## [0.4.2] - 2026-12-29

### Security

- Nobody can pay for a ticket of an activity they cannot open. A suspended participant, or anyone after the activity was
  hidden or restricted, could still start a payment with a crafted request; the ticket page itself refused them.

### Fixed

- Editing a ticket type no longer lifts its requirement for a group or an enrolment method when that has been deleted or
  switched off. The form left it out, so saving opened the type to everybody. It now stays, marked as deleted.
- A ticket type restored without the group or enrolment method it requires is hidden, so that it is not open to
  everybody until an organiser has looked at it.
- Two tickets issued at the same moment can no longer block each other when a type adds its holders to a group that gets
  another ticket automatically. One of the two could fail, in the worst case one that had been paid for.

### Added

- *Manage ticket categories*: a category is what a ticket is for, such as the built-in *Conference* or your own
  *Banquet*, and says how many of its tickets one person can have, whatever their types and however they get them. It
  replaces the *Conference ticket* switch: the upgrade puts the types marked with it in *Conference*, one per person as
  before. Automatic tickets held back by a limit are issued when the limit is raised or a ticket is revoked. New table
  `confcheckin_category`, and `categoryid` in place of `isconference` in `confcheckin_tickettype`, kept in backups;
  older backups still restore. `mod_confcheckin_get_tickettypes` also returns the category and its limit.
- Each ticket type can have a *description*, and switches for what its card shows: the price (on at first), how many are
  left (the last fifth stands out), and how many one person can have.

### Changed

- Everybody can buy or claim a ticket: teachers, non-editing teachers and managers as well as students. The upgrade gives
  those roles `mod/confcheckin:purchase` on existing sites, also where it had been taken away. The limits per person apply
  to everybody, administrators included.
- *Manage ticket types* has a section per category, each with its limit.
- The activity page now also sells and gives tickets: after the description come the QR code, your tickets, and *Buy or
  claim a ticket*, by category. The separate ticket page stays. After paying, people return to the activity page.
- The links for organisers on the activity page are a *Management* section with large buttons in four groups, marked as
  shown only to the people who run the event.
- Teachers, non-editing teachers and managers can download their own certificate once they are checked in, like other
  participants. On existing sites a role with a setting of its own for `mod/confcheckin:viewowncertificate` keeps it.
- Moving a ticket type to another category, or deleting a category, asks first when automatic tickets may be issued by
  it, and says how many were.
- Someone who has their ticket is told what it is good for and which others they do not need because of it, such as "You
  already have your ticket for the conference. Your "Member" ticket gets you in. These tickets are for the same thing, so
  you do not need them: Student.", as good news and before "Sold out". It said "Limit reached".
  *Show my ticket* beside it scrolls up to the ticket in *Your tickets* and makes it flash. Thanks to the member of the
  Moodle Association of Japan who reported it.
- The scanner's instructions say that one QR code stands for the person, whichever badge or ticket it is on.
- The report's filter for more than one conference ticket now finds people over any category's limit.

## [0.4.1] - 2026-12-27

No reported issues or pull requests went into these changes.

### Added

- *Open or closed* in the activity settings: one switch for ticket sales (buying, free tickets and promo codes) and
  one each for badges, tickets, receipts and certificates, for the whole activity. All are open by default, also
  after the upgrade. Organisers can always download, automatic, door and sponsors' tickets are still issued, and
  someone who is already paying still gets the ticket. New columns `salesopen`, `badgeopen`, `ticketopen`,
  `receiptopen` and `certificateopen` in `confcheckin`, kept in backups.
- *Manage promo codes*: a copy button per code; several codes can be ticked, or all of them, to change their ticket
  type or expiry date together; and a new code starts with the settings of the code added last.
- *Your tickets*, with the downloads, on the activity page under the QR code. It stays on the purchase page.

### Changed

- Everyone who holds a ticket of a type that gives receipts can get the receipt, however they got the ticket: bought,
  automatic, free, with a promo code, at the door or from a sponsor. Before, only tickets bought in the activity had
  one. The receipt prints the amount stored for the ticket (bought here, or corrected by hand on *Receipt amounts*),
  otherwise the ticket type's price. Switch *Receipt* off on *Manage ticket types* for a type that should give none.
- A promo code can have any length; the minimum of 6 characters is gone. Ten wrong codes still lock a person out of
  promo codes for 15 minutes.
- *Print all badges (one PDF)*, by first and by last name, is the cut size without crop marks for a template with a
  bleed, like a single badge. Only *Print blank badge stock* comes with the bleed and crop marks. Before, both did.
- A long name on a badge is printed smaller, so that it stays on one line: `[[lastname]]`, `[[firstname]]` and
  `[[fullname]]`, down to 40% of the template's size and never below 5 points; a name too long for that wraps.
  Names that fit are printed as before. Any other element of any template does the same when it has the class
  `confcheckin-oneline`, for example `<span class="confcheckin-oneline">[[institution]]</span>`.
- A badge whose text is too long for one page is printed with smaller text: that holder's own text only, down
  to 60% and never below 5 points. Every way of printing the badge gives the same result. Before, it ran onto
  a second page.
- A badge that still does not fit no longer stops *Print badge details only* and *Print blank badge stock* for
  everybody. A page names the people whose badges are left out, then downloads the rest. All badges in one
  PDF does the same, where such a badge took two pages.

### Fixed

- A promo code can be edited. Saving one without changing the code itself was refused with "That code is already in
  use for this activity", so its ticket type, uses, sponsor and expiry date could not be corrected.

## [0.4.0] - 2026-12-26

No reported issues or pull requests went into these changes.

### Added

- Four switches per ticket type for the documents it gives: `givesbadge`, `givesticket`, `givesreceipt`
  and `givescertificate` in `confcheckin_tickettype`, all on by default. They are in the ticket type
  form, in the list on *Manage ticket types*, in backups, and in the output of
  `mod_confcheckin_get_tickettypes`. They apply to the holder's links, single downloads, the
  organiser's downloads and the *Receipt amounts* page.
- *Tickets and check-in* report: tickets issued per type and per way of getting them, filters by ticket
  type (or no ticket), way of getting it and check-in, and a download. Ticket holders who are no longer
  active participants are listed and counted too.
- *Conference ticket* setting per ticket type (`isconference`, off by default, also after the upgrade).
  A person can hold one conference ticket in an activity, whatever its type. It applies to free tickets,
  promo codes, purchases (before the payment starts), auto-grants, door tickets and sponsors' scans. A
  payment that completes after the person got another conference ticket is still delivered, and the
  report warns about people who hold more than one.
- *Manage ticket types* lists people whose auto-granted ticket was held back by that rule. Revoking the
  ticket they hold, or deleting or unmarking its type, issues the automatic one.
- *Revoke* for every ticket in the *Tickets and check-in* report.
- Promo codes have a *Sponsor or company* field, and a promo code report shows who redeemed each code. The
  field is in backups and the privacy export.
- Auto-grant from several groups or several enrolment methods, in the new table `confcheckin_autogrant`. The
  upgrade moves the `groupid` and `enrolid` columns of `confcheckin_tickettype` into it. A type still uses
  either groups or methods. *Orphaned tickets* lists a holder who is in none of them.
- *Can be issued* switch per ticket type (`issuable`, on by default). Off stops free tickets, promo codes,
  purchases (before the payment starts), auto-grants, door tickets and sponsors' scans. Switching it on
  gives the automatic tickets that were due.
- `mod_confcheckin_get_tickettypes` also returns `isconference`, `issuable`, `groupids` and `enrolids`.
  `groupid` and `enrolid` stay, as the first of each list.

### Changed

- The check-in report is now called *Tickets and check-in* and is linked right after *Manage ticket types*.
- A checkpoint that counts for attendance and takes any ticket takes only conference tickets,
  or every type when none is marked. A checkpoint with chosen types is unchanged.
- *Check in* in the report is offered only to people with a ticket that checks in to the conference, and
  the server refuses it for anyone else.
- *Your tickets* shows the check-in of each ticket, not of the person.
- Management pages no longer show the activity's description.
- *Manage ticket types* shows the tickets issued also for a type without a capacity, and "no limit" is
  shown as ∞ there, in promo code uses and in sponsors' allowances. The column sorts by tickets issued.

### Fixed

- Saving a ticket type with auto-grant stopped with an error page when the type had fewer places left than
  people to give a ticket. Those who fit now get one, and a message counts the rest.
- A ticket whose type adds its holder to a group was not issued, even when it was paid for, if that group
  gives another type automatically and that type is sold out. The ticket is now issued without the other one.
- Editing a ticket type while its auto-grant enrolment method was disabled removed the method from the type
  without a message.
- A ticket whose type has been deleted can be revoked. It stopped with an error page.
- Two organisers revoking the same ticket at the same moment lowered the number of tickets issued twice.

## [0.3.0] - 2026-12-26

No reported issues or pull requests went into these changes.

### Added

- The activity page shows a ticket holder their QR code first, right after the description. It is the
  same code as on the badge.
- *Receipt amounts* page (`receiptamounts.php`): the amount on each bought ticket's receipt, where it
  comes from, and a form to correct it. New capability `mod/confcheckin:overridereceipt` (managers by
  default) and event `receipt_amount_changed`, which logs the old and the new amount.
- `confcheckin_ticket` has the new fields `paidamount`, `paidcurrency`, `paymentid` and `paidmanual`.
  The upgrade fills them in for tickets already bought where exactly one payment fits the ticket. They
  are in the privacy export; a backup carries all but the payment id.
- The ticket type form warns when bought tickets of the type have no stored amount.
- *Export all templates* and *Import templates*: the four templates, with pictures and page settings,
  in one JSON file. Imported HTML is cleaned as restored HTML is, and badge markers are matched to
  the activity's own ticket types.
- Web services `mod_confcheckin_get_templates`, `mod_confcheckin_save_template` (refuses a change based
  on an outdated copy), `mod_confcheckin_preview_template` and `mod_confcheckin_get_tickettypes`.

### Changed

- `[[cost]]` prints what was paid for a bought ticket. For any other ticket it still prints the ticket
  type's price.
- A picture added in the template editor is stored inside the template. A file that is not a PNG, JPEG
  or GIF image is left out, with a message.

### Fixed

- A receipt printed the ticket type's current price, so a price change altered old receipts.
- *Save changes* on the templates page stayed disabled when a template held embedded pictures.
- A restore removed sizes in millimetres, and rounded down fractional percentages, on template tables.
- A backup with two templates of one type, or one of an unknown type, stopped the restore.
- QR codes failed on PHP 8.4 with `opcache.jit=1235`, which miscompiles TCPDF's QR encoder. JIT is now
  off while a code is drawn.
- The privacy export left out the promo code a ticket was got with.

### Security

- An embedded image inside another tag's attribute got past the cleaning of restored template HTML and
  could add an event handler. Needs a crafted backup.
- A restored ticket's origin was not checked and was printed unescaped on the holder's ticket page.
  Needs a crafted backup restored with user data.
- A template image is no longer fetched through a redirect to a host that is not allowed.

## [0.2.1] - 2026-12-24

No reported issues or pull requests went into these changes.

### Added

- The activity has a *Group mode* setting (`FEATURE_GROUPS`), which every page obeys except the
  sponsors' pages. Existing activities keep "No groups", unless their course
  forces a group mode (see Fixed).
- Tests: Behat features for the Checkpoints page and checkpoint report, the scanner page, the
  sponsor pages and separate groups, with data generators for checkpoints, sponsors, guest
  tickets and scans; PHPUnit tests that a reset and a deleted activity remove sponsor staff, that
  "Walk-ins earn the certificate" and a door ticket's note are restored, and that a backup made
  before checkpoints restores its check-ins.

### Changed

- A sponsor's staff can no longer undo a guest ticket once the guest has been let in with it:
  the undo also erased the entry, and the certificate it earned. An organiser still can, after a
  warning, on the Sponsors page and in the scanner.
  `mod_confcheckin_sponsor_undo_ticket` has a new optional
  parameter `confirmed` and the new outcomes `alreadyin` and `confirmundo`.
- The Orphaned tickets page tells an organiser limited to their groups that people who left those
  groups are not listed.

### Fixed

- In a course that forces separate groups, the reports and badge downloads showed every
  attendee to staff limited to their own groups, while the scanner refused the same people as
  "not recognised". Both now obey the course's group mode, so such staff see fewer people than
  before.
- The Orphaned tickets page, and the number admitted on the Checkpoints page, ignored separate
  groups; an organiser limited to their groups could revoke another group's ticket.
- The checkpoint report's "Turned away" tab showed staff limited to their groups the refusals of
  other groups' scanners. Of the scans that matched no one, they now see only their own.
- Talk dates and times on badges, and the ticket date, print in the site's time zone. They were in
  the zone of whoever made the PDF, so an organiser abroad printed wrong times.
- The scanner read a badge held in front of the camera again every three seconds, which replaced the
  buttons of its last result and, after an undo, granted the guest ticket straight back. It now
  waits while the buttons are shown, and after an undo until the badge has left the picture.
- The scanner's *Mute sound* choice is kept with the user's account. It was in the browser's
  storage, which a cache purge or a new login empties. The privacy provider exports the
  preference, and uninstalling the plugin removes it.

## [0.2.0] - 2026-12-16

`$plugin->version` 2026120600 -> 2026121600 (schema changes: three columns on
`confcheckin_template`; the new tables `confcheckin_pass`, `confcheckin_checkpoint`,
`confcheckin_checkpoint_type`, `confcheckin_scan`, `confcheckin_sponsor` and
`confcheckin_sponsor_staff`; `confcheckin.walkincertificate`, `confcheckin_ticket.note`,
`.sponsorid` and `.grantedby`; the risk flag of `mod/confcheckin:grantsponsorticket`). For the
MoodleMoot Japan 2027 badges (owner, 2026-12-14: "the badges are going to be Japanese postcard
style size. That means 100 millimeters wide by 150 millimeters tall ... Affiliation on the badge
would definitely be a plus ... Bold would probably be better ... Definitely need the ability to
print all the badges at once"). No reported issues or pull requests went into this release.

### Added

- Moodle Plugins directory release workflow (`.github/workflows/moodle-release.yml`): pushing a
  `v*` tag publishes that release to the Plugins directory. It needs the repository secret
  `MOODLE_MARKETPLACE_TOKEN`.
- One pass per person per check-in activity (`confcheckin_pass`; owner, 2026-12-15: "one QR
  code ... associated with that user for that conference ... and that gets them in
  everywhere"). `[[qrcode]]`, `[[qrcodesmall]]` and `[[qrtoken]]` print the holder's pass, the
  same on every ticket they hold, and the scanner finds the person by it; a ticket's own token
  is no longer printed or scanned. A pass is made with a person's first ticket; the upgrade
  makes one for everyone who already holds a ticket. A pass of another activity is refused as
  "not for this event". A restore gives every ticket holder a new pass, so badges printed for
  the original activity do not scan in the copy (owner: "after copying a course, QR codes are
  both made fresh, so the badges must be reprinted"). Deleting the activity, a course reset of
  tickets and the privacy API delete passes; a privacy export says the pass exists and when it
  was made, never its token.
- Checkpoints (owner, 2026-12-15: "we should have a second check-in where we can check them
  into the banquet and just scan the same QR code"): scan points such as "Conference entry" and
  "Reception", on a new Checkpoints page for whoever manages ticket types. Each says which
  ticket types admit there (any, or a chosen list), whether a person is admitted once or once a
  day, and whether being admitted there proves attendance. Every activity starts with one,
  "Check-in" (any ticket, once, counts), and the upgrade gives each existing activity that one
  with its check-ins as admissions, so earned certificates stay earned.
- The scanner asks where it is scanning (when there is more than one checkpoint) and shows each
  result as a large panel with its own sound: green "Admitted" with the ticket type, amber
  "Already admitted" with when and by whom, red "No ticket for <checkpoint>" naming the tickets
  the person does hold, red "Badge not recognised" (also for a holder outside the scanner's
  groups), red "This badge is for another event". New web service `mod_confcheckin_scan`.
- Walk-ins and door tickets (owner, 2026-12-15: "Let in anyway, issue a free door ticket also
  sounds pretty good"). After a red "no ticket" result, staff with the new capability
  `mod/confcheckin:admitwalkin` (editing teachers and managers) get "Let in anyway" and a door
  ticket for each ticket type that admits at the checkpoint, with an optional note. A walk-in is
  logged as such and shows amber when scanned again; a door ticket has origin "Issued at the
  door", keeps the note, takes a place like any ticket, and admits the person at once. New web
  services `mod_confcheckin_admit_walkin` and `mod_confcheckin_issue_door_ticket`.
- Activity setting "Walk-ins earn the certificate" (`walkincertificate`, on by default and for
  existing activities): a walk-in at a checkpoint that counts for attendance earns the
  certificate (owner: "Walk in at the entry point still earns a certificate").
- The scanner page: the result panel is now above the camera, so a phone shows it without
  scrolling, with its space kept while empty; the separate scan log under it, which repeated
  each result, is gone (the panel is read out to screen readers); bilingual names break at
  " / " ("Individual participant /" then "一般参加"); the help text speaks of the badge's QR code.
- Checkpoint report (owner, 2026-12-15: "We want to find out who actually showed up for the
  party"), for viewers of the check-in report, linked from the activity page and from each
  checkpoint's count: three sortable tabs for one checkpoint (came in, with the ticket type, a
  door ticket and its note, or as a walk-in, the time and who scanned; not yet, today at a daily
  checkpoint; turned away, with the reason and whether they came in later) and a download of the
  tab shown in any data format. The group rule applies.
- Sponsors' guest tickets (owner, 2026-12-15: "when the sponsor opens it and scans their
  guest's QR code, then that gives the sponsor guest ticket to that member"). A Sponsors page,
  for whoever manages ticket types, sets each sponsor's name, the ticket type its guests get, an
  optional allowance and its staff (enrolled users). The staff open "Give guest tickets" on a
  phone and scan a guest's badge: they see that person's name and the result, and can undo it for
  30 minutes, from the result or by scanning the person again. Organisers see every guest ticket
  given on the Sponsors page and can undo any at any time. A guest's scan at a checkpoint says
  "Guest of <sponsor>". Sponsors never get a list of attendees or of their guests (owner: "we
  don't give lists to sponsors, ever"); a test checks that sponsor staff reach no page or web
  service with one. New capability `mod/confcheckin:grantsponsorticket` (allowed to students,
  since staff are usually participants; only a place on a sponsor's staff lets it be used), web
  services `mod_confcheckin_sponsor_grant_ticket` and `mod_confcheckin_sponsor_undo_ticket`, and
  the class `\mod_confcheckin\local\sponsor_grant` for a later sponsor plugin to call. Backups,
  privacy, course reset and activity deletion cover sponsors.
- Every scan is logged (`confcheckin_scan`), the refused ones too: where, who, by whom, when
  and the outcome. Backups carry checkpoints, and the scans with user data; a backup from
  before checkpoints restores with the default checkpoint and its check-ins as admissions.
  Privacy export, deletion, course reset and activity deletion cover scans.

- "Reissue pass" on the check-in report (ticket type managers), for a lost badge or one whose
  QR code was photographed: a new token at once, and the old badge scans as unknown.

- Page size and margin per template: `confcheckin_template.pagesize` and `.pagemargin`, set on
  the templates page. Sizes (`pdf_generator::PAGE_SIZES`): hagaki 100 × 148 mm and postcard
  100 × 150 mm portrait, A6 105 × 148 mm, A4 210 × 297 mm, business card 91 × 55 mm landscape.
  A badge template not yet saved prints on the hagaki; the other types on A4. The upgrade step gives every template
  already saved A4 with a 15 mm margin, what it printed on before, and a backup made before
  this restores the same way. The margin is limited to a third of the page's shorter side.
- Japanese postcard (hagaki) page size, 100 × 148 mm portrait, the size A6 card holders take; a
  badge template not yet saved now starts on it. The 100 × 150 mm postcard stays a choice (owner,
  2026-12-15: "the 100 by 150 or the 100 by 148 A6 size style stuff").
- Bleed per template for print shops (`confcheckin_template.bleed`: none, 3 or 5 mm; owner,
  2026-12-15: "we're going to need, say, a 5 mil bleed"). With a bleed the template is designed
  for the cut size plus the bleed on every side (110 × 158 mm for hagaki with 5 mm) and its
  margin counts from that outer edge. "Print all badges (one PDF ...)" and the blank-stock layer
  come on the print shop's sheet: the bleed plus 5 mm more for corner crop marks, with the
  TrimBox and BleedBox set. A single badge or ticket, the ZIP and the details overprint come at
  cut size, the bleed cut away, so the details still register on the trimmed stock. With no
  bleed (the default, and every template saved before) the PDFs are as before.
- `[[affiliation]]`: the holder's profile institution, followed by the department when that is
  set too (joined by the new `affiliationformat` string, "institution, department").
  `[[institution]]` and `[[department]]` print each alone. All three are escaped like
  `[[fullname]]` and listed on the templates page.
- `[[lastname]]`, `[[firstname]]`, `[[lastnamephonetic]]` and `[[firstnamephonetic]]`: one
  profile name field each, escaped like `[[fullname]]`, so a template can print the family name
  first whatever language the PDF is made in (`fullname()` follows that language, so a badge
  made in an English session printed "花子 山田"). Listed on the templates page and in the help.
- `[[qrcodesmall]]`: the ticket's QR code at about 20 mm instead of `[[qrcode]]`'s 42 mm, so a
  postcard badge has room for its artwork (owner, 2026-12-15: "the QR code doesn't need to be
  super prominent"); it still reads from a phone at arm's length.
- `[[ticketid]]` and `[[ticketdate]]`, for receipts: the ticket's id as a receipt number, and the
  date it was issued (for a purchase, the payment date) as YYYY-MM-DD in the site's time zone.
- `[[ifpresenter]] ... [[/ifpresenter]]`: a block printed only for a holder who presents at least one
  accepted submission (the same test as `[[presentationinfo]]`), so a badge can carry a presenter
  mark, image and talk list; for anyone else it prints nothing. Holder data inside is escaped as
  everywhere else. Owner, 2026-12-14: "is somebody a presenter or not? So is there a way of
  labeling, presenter and whatever presentation they have?"
- `{date}`, `{day}`, `{time}` and `{room}` in the presentation info format, from Conference
  scheduler (through `\mod_confprogram\local\schedule_info`, so nothing is needed when the
  scheduler is not installed): "Sat 6 Mar", "Sat", "10:30–11:00" and the room, in the time zone
  of whoever makes the PDF; blank for a talk not scheduled. Formats are lang strings
  (`presentationdateformat`, `presentationdayformat`, `presentationtimeformat`,
  `presentationtimerange`). `[[presentationinfo]]` now lists talks in start-time order,
  unscheduled ones last in their previous order.
- Bold: Noto Sans JP Bold (wght=700, SIL Open Font License 1.1, same source and conversion as
  the Regular) in `thirdparty/notosansjp/notosansjpb.*`, registered as the B and BI styles, so
  `<strong>`, `<b>` and headings print truly bold. `thirdpartylibs.xml` now names the whole
  `thirdparty/notosansjp` folder.
- Every badge in one PDF, a page each, for printing: `badges.php?format=pdf`, with
  `sort=lastname` (the default) or `sort=firstname`, linked from the activity page as "Print
  all badges (one PDF, by last name)" and "... by first name". The same capability
  (`mod/confcheckin:downloadbadges`), sesskey and separate-groups filtering as the ZIP. Names
  sort by their phonetic form where the profile has one (`lastnamephonetic`,
  `firstnamephonetic`), with the language's collation; ties in ticket order.
  `pdf_generator::new_document()`, `add_ticket_page()`, `build_combined()`,
  `combined_filename()`; `ticket_service::sort_tickets_by_holder()`.
- Badge print layers, for bulk printing on pre-printed stock (owner, 2026-12-14: "download a
  copy of, first of all, the blanks ... And then a separate PDF that only has those dynamic
  details, so that the static content could be, in theory, printed out or sent to a printer for
  bulk printing"). Two more links on the activity page, next to the one-PDF print, for users
  with `mod/confcheckin:downloadbadges`: "Print blank badge stock" (one page of the template's
  static art: no name, affiliation, ticket type, ticket markers, presenter block, talk list or
  QR code) and "Print badge details only" (a page per badge with only the holder's content, by
  last name). `badges.php?format=pdf&layer=blank|details`; `layer=full`, the whole page, stays
  the default. Each page is laid out once with the holder's content marked
  (`placeholder::render($content, $context, true)`), and the two layers are cut from that one
  layout by `pdf_document::layer_content()`, so printed one on the other they give the full
  badge. Every badge's static art is compared with the layout most badges share
  (`pdf_document::static_fingerprint()`); if a long name or talk list would move it, neither
  layer is made and the activity page names those holders (`error:layersmove`). The blank stock
  is cut from a badge with the shared layout, its holder's content hidden, so empty name lines
  keep their height; that holder's images are swapped for blank ones of the same size and links
  for plain text first, so the file carries no one's QR code, picture or link. Help:
  `printbadgelayers_help`. `pdf_generator::build_layer()`, `PRINT_LAYERS`. Tests:
  `tests/local/print_layers_test.php`.

### Changed

- A certificate is earned by being admitted at a checkpoint that counts for attendance, not by
  a ticket's check-in: one per person, on their first ticket. Being admitted at the reception
  alone earns none. The check-in report's toggle records or removes that attendance.
- `mod_confcheckin_record_checkin` scans at the first checkpoint that counts for attendance.
- A ticket's QR code is now the same picture every time it is printed. TCPDF's QR encoder tried
  some of its masks in a random order, so the same ticket printed a different (equally valid)
  code each time; `placeholder::qr_image_tag()` now seeds that choice from the token. A reprint,
  the full badge and the details print layer match.

### Fixed

- Release pre-flight (2026-12-16, `2026-12-16-release-preflight-0.2.0.md` in the project notes),
  each with a test that failed on the unfixed code:
  - A door ticket could be issued to someone already in at the checkpoint, or already holding a
    ticket that admits there (a second phone, a repeated request), taking an extra place. They
    now get the normal scan result and no ticket
    (`scan_service_test::test_door_ticket_is_not_issued_twice`).
  - The organiser's undo on the Sponsors page did not apply the group rule its own list applies:
    in separate groups an organiser without "Access all groups" could take back the guest ticket
    of someone outside their groups (`sponsor_grant::guest_ticket_for_organiser()`;
    `sponsor_grant_test::test_organiser_undo_is_bound_to_the_activity_and_groups`).
  - The Sponsors page's staff picker printed names unescaped (formslib prints option texts as
    HTML) (`sponsor_grant::staff_options()`; `sponsor_grant_test::test_staff_options_are_escaped`).
  - The checkpoint report's download printed names and door notes as HTML in the HTML and PDF
    formats, where a tag in a note was markup and, in the PDF, an image the server fetched; the
    cells are now escaped for those formats (`checkpoint_report::download_record()`;
    `checkpoint_report_test::test_download_escapes_cells_for_html_formats`).
  - The print-layer error ("these badges move the static art") put holders' names into a
    redirect message unescaped (`print_layers_test::test_layers_refused_names_are_escaped`).
  - Restore wrote a backup's checkpoint and sponsor names, door notes, sponsor allowance and scan
    outcomes as stored; they are now cleaned as the forms and the scanner clean them, and a scan
    with an outcome the scanner never writes is dropped
    (`restore_confcheckin_test::test_restore_cleans_checkpoint_sponsor_and_scan_fields`).
  - A guest's privacy export did not name the sponsor who gave their guest ticket
    (`provider_test::test_guest_ticket_export_names_the_sponsor`).
  - `mod/confcheckin:grantsponsorticket` had no risk flag although its result names the person
    scanned; it is now `RISK_PERSONAL`
    (`sponsor_grant_test::test_grant_capability_is_flagged_personal`).
- `[[presentationinfo]]` could list a presenter's unscheduled talks (or two at the same time) in a
  different order on two prints: ties kept the order the accepted submissions arrived in, which is
  newest first with no tiebreak, so talks submitted in the same second came in the database's
  order (CI run 49681895710 printed "Second Talk" first on one MariaDB row). Ties now go in
  submission order, by submission id (`placeholder::render_presentationinfo()`). Test:
  `placeholder_test::test_presentationinfo_ties_are_in_submission_order`, which feeds the talks
  newest first and failed on the unfixed code with "Three<br>Two<br>One".
- Two sponsor staff phones scanning the same guest at once could each give a guest ticket: the
  "already given" and "already holds that type" checks ran before the sponsor's lock was taken.
  Every check now runs under the lock. No test: PHPUnit runs one request at a time, so the race
  cannot be reproduced there; the sequential cases are covered by `sponsor_grant_test`.
- `checkpoint_service::save()` checked a checkpoint id of another activity inside its
  transaction, so refusing one rolled a transaction back; under PHPUnit on PostgreSQL that made
  the test's next write fail ("Transactions already disposed"). The id is now bound before the
  transaction opens, as `delete()` already did. Reproduced first on PostgreSQL 17.
- The Behat feature still expected the 100 × 150 mm postcard as a new badge template's page size.
- The cross-course binding of the check-in report's "Reissue pass" is now in
  `pass_service::get_for_reissue()`, with its own test
  (`pass_service_test::test_reissue_is_bound_to_the_activity`).

- Restore left the ticket type ids in a template's `[[ticket_symbol_<id>]]` placeholders
  pointing at the original activity's ticket types, so after a backup and restore the badge
  markers printed nothing. `restore_confcheckin_activity_structure_step::remap_template_ticket_symbols()`
  rewrites them to the restored types' ids. Test:
  `restore_confcheckin_test::test_template_ticket_symbol_placeholders_are_remapped`, which
  failed on the unfixed code with the old ids left in the restored template.
- Restore stripped every image embedded in a template (`<img src="data:image/...">`), because
  the restored HTML goes through `clean_text()` and HTMLPurifier allows no `data:` URIs; it also
  dropped TCPDF's `<br pagebreak="true" />`. A designed badge made on one site arrived on
  another with no artwork. `restore_confcheckin_activity_structure_step::clean_template_html()`
  keeps embedded PNG, JPEG and GIF images (no SVG), rebuilt from their src, width, height and a
  width/height-only style, and the page break; everything else is cleaned as before. Test:
  `restore_confcheckin_test::test_template_embedded_images_survive_restore`, which failed on the
  unfixed code with the restored template reduced to `<div></div><p>[[lastname]]</p>...`.
- A backup of the activity alone (not the whole course) did not carry the groups its ticket
  types use (`groupid`, `eligibilitygroupid`, `addtogroupid`), so after restoring it into
  another course every group auto-grant and eligibility link was cleared. The backup now
  annotates those groups, and restore creates or maps them. Test:
  `restore_confcheckin_test::test_activity_backup_keeps_ticket_type_groups`, which failed on the
  unfixed code with the restored `groupid` null.

## [0.1.7] - 2026-12-06

`$plugin->version` 2026120502 -> 2026120600 (no schema change), `release` 0.1.6 -> 0.1.7.

### Fixed

- Preflight 4a and 7j: the table sort preferences (`flextable_mod_confcheckin-*`, one per
  table) were not declared by the privacy provider. It now declares them, and implements
  `user_preference_provider::export_user_preferences()`, describing each table's sort by
  its header text and direction. New strings `privacy:metadata:preference:tablesort`,
  `privacy:tablesort`, `privacy:tablesort:asc`, `privacy:tablesort:desc`,
  `privacy:tablesort:none`.
- Preflight 4c: uninstalling the plugin left those preferences behind; core's
  `uninstall_plugin()` does not delete a plugin's user preferences. New `db/uninstall.php`.
- `array_table::TABLES`, `preference_names()`, `create()` and `get_column_headers()`: one
  list of the plugin's tables, which the provider and the uninstall hook share.

### Changed

- Plugin names in sentence case (owner, 2026-12-06: "let's change the plugin names to sentence
  case"; preflight C12): `modulename` "Conference check-in", `modulenameplural` "Conference
  check-ins", `pluginname` "Conference check-in", `pluginadministration` "Conference check-in
  administration". The sibling activities are named "Conference program", "Conference
  submissions" and "Conference scheduler" in this plugin's strings, README, `.camp/listing.yml`,
  `composer.json`, comments and `tests/behat/view.feature`'s title.
- Bootstrap 5 classes (owner, 2026-12-06: "let's change those styles to Bootstrap 5"):
  `tickettypes.php`'s visible switch `custom-control custom-switch` / `custom-control-input` /
  `custom-control-label` -> `form-check form-switch` / `form-check-input` / `form-check-label`,
  `sr-only` -> `visually-hidden`; `purchase.php`'s promo code form `form-inline` -> `d-flex
  flex-wrap align-items-center gap-2`, `sr-only` -> `visually-hidden`, `mr-2` -> `w-auto` (the
  gap replaces the margin), `font-weight-bold` -> `fw-bold`. No test checks a class name; the
  switch is shown in a screenshot.
- Every table is sortable by clicking its column headers, ascending and descending, with core's
  `flexible_table` (owner, 2026-12-05: "If I don't ask and it's got a table, make the table
  sortable"). The sort is kept as the user's preference (`flextable_<uniqueid>`), and core's
  "Reset table preferences" returns to the page's default order. New `classes/table/`:
  `array_table` (rows built and sorted in PHP: numbers, times and yes/no by their raw value,
  text in natural order ignoring case, empty values last) and one class per table:
  - `report_table`, the check-in report: name (first or last), ticket type, checked in,
    check-in time. Replaces the client-side sorting of 2026-07-08, so the sort now survives a
    reload and the check-in toggle. The toggle column is not sortable.
  - `tickettypes_table`: name, price, capacity (unlimited last), max per user, presenter only,
    visible, auto-grant, eligibility, add to group. The manual sort order stays the default
    view, and header sorting never writes `sortorder`. The badge marker preview and the
    edit/delete icons are not sortable.
  - `promocodes_table` (code, ticket type, uses, expiry with "never" last),
    `orphanedtickets_table` (holder, ticket type, purchased, checked in, reason),
    `mytickets_table` on the purchase page (ticket type, origin, purchased, checked in) and
    `index_table` (name).

### Removed

- `amd/src/report_table.js`, its build, and its header styles in `styles.css`.

### Tests

- `tests/privacy/provider_test.php::test_table_sort_preferences_are_declared_and_exported`
  and `tests/uninstall_test.php` (the two fixes above; each failed against the unfixed code).
- `tests/table/tables_test.php`: a sort test per table, the preference kept across visits,
  and ticket type `sortorder` left unchanged by a header sort.
- `tests/behat/report.feature`: sorting the check-in report by ticket type, both ways, and the
  sort kept after a check-in toggle. The plugin generator gains `create_tickettype()` and
  `create_ticket()`, with a Behat generator for `ticket types` and `tickets`.

## [0.1.6] - 2026-12-05

Fixes from a release preflight audit of 0.1.5.
`$plugin->version` 2026120501 -> 2026120502 (capability and settings change, no schema change),
`release` 0.1.5 -> 0.1.6.

### Added

- `instance_helper::can_access_holder()` / `restricted_group_ids()`: one group rule (separate
  groups, no `moodle/site:accessallgroups`: only holders sharing one of the viewer's groups in
  the activity) for the check-in report's toggle, the QR scanner and both badge downloads.
- Admin setting `mod_confcheckin/imagehosts` (empty by default) and
  `pdf_generator::is_allowed_image_host()`: template images are fetched only from the site's own
  host or a listed one.
- `marker::MAX_SHRINK_PIXELS` (40 MP): `shrink_image()` returns status `toobig` above it
  (string `markershrinktoobig`) and raises the memory limit before decoding.
- `marker::preview_url()`, carrying a `rev` parameter from the file's content hash.
- `ticket_service::get_download_tickets()` and `instance_helper::require_ticket_download()`,
  moved out of `badges.php` and `badge.php` so they can be tested.
- `placeholder::DELIMITER_PATTERN`, the delimiter settings' paramtype.
- Tests: `tests/access_test.php`, `tests/lib_test.php` (`confcheckin_pluginfile()` refusals), the
  group rule, restore, image host, pixel cap and preview URL tests; the plugin generator's
  `create_separate_groups_fixture()`; the first Behat feature, `tests/behat/view.feature`.

### Fixed

- Preflight 4d: `confcheckin_tickettype.showavailability` was missing from the backup, so a
  restore reset it to 1; it is backed up, and restored as 0 or 1.
- Preflight 3a/7f: restore cleans `name` and `markertext` with `PARAM_TEXT` and template
  `content` and `presentationinfoformat` with `clean_text()`.
- Preflight 1c: `record_checkin` checked in holders outside the scanner's groups;
  `checkin_service::record_checkin()` takes the course module and refuses them with
  `error:invalidqrtoken`.
- Preflight 7h: `badges.php` and `badge.php` ignored separate groups.
- Preflight 7g: any http(s) template image URL was fetched by the server.
- Preflight 7i: `shrink_image()` decoded any pixel count; `badges.php` built its ZIP without a
  sesskey (the view page's links now carry it).
- Preflight 7j: `mod/confcheckin:scancheckin` has `RISK_PERSONAL`.
- Preflight 6c: no `PARAM_RAW` without a reason. Price, capacity, maxperuser and maxuses are
  `PARAM_NOTAGS` (blank still means unlimited, `validation()` parses them), the presentation
  info format is `PARAM_CLEANHTML`, the delimiter settings use `DELIMITER_PATTERN`, and the
  template editor's `PARAM_RAW` carries its reason.
- The marker preview kept the old image for up to a day after a shrink (one-day cache, same URL).
- `templates.php` printed the placeholder list without escaping the admin-set delimiters.

## [0.1.5] - 2026-12-05

### Added

- `confcheckin_tickettype.markertext` (char 32, nullable) and the `marker` file area (itemid =
  ticket type id); upgrade step 2026120500. `$plugin->version` 2026111001 -> 2026120501,
  `release` 0.1.4 -> 0.1.5.
- `\mod_confcheckin\local\marker`: marker image lookup (PNG/JPEG/GIF at `/`; no size cap of its own, the site upload limit applies), the
  `ticket_symbol_<id>` placeholders (`build_placeholders()`, merged into
  `placeholder::build_context()`), request-cached data: URIs.
- `ticket_service::get_badge_ticket()` / `get_badge_tickets()`: one badge ticket per holder, the
  first by ticket type `sortorder`, type id, ticket id.
- `confcheckin_pluginfile()` serving marker images to ticket type managers.
- Ticket type form: Badge marker section (text, image), help on Display order.
- Marker images over `marker::WARN_IMAGE_BYTES` (100 KB) are saved unchanged but warned about:
  a warning notification after saving (`markerimagetoolarge`) and a badge in the ticket type
  list's Badge marker column (`markerimagetoolargeshort`). `marker::is_image_too_large()`,
  `marker::large_image_warning()`.
- Optional "Shrink this image" with both warnings: `shrinkmarker.php` (confirm page without
  JavaScript; sesskey and `mod/confcheckin:managetickettypes`, activity taken from the ticket
  type record), AMD `mod_confcheckin/shrinkmarker` (confirm dialogue), `marker::shrink_image()`
  (GD, at most `marker::SHRINK_HEIGHT_PX` = 200 px high, same format and file name, kept only if
  smaller; bumps the type's `timemodified` and clears the marker image request cache).

### Changed

- `badges.php?type=badge` zips one badge per person; `badge.php?type=badge` prints the holder's
  badge ticket whatever ticket id it is given; "Your tickets" offers the badge on that ticket only.
- Privacy export names each ticket type held (`tickettype`) beside `tickettypeid`.
- Backup/restore carries `markertext` and the marker images; deleting a ticket type deletes its
  marker image.

### Fixed

- `lang/en/confcheckin.php`: a blank line after the file's header comment. The current Moodle
  code checker (moodle-cs 3.9) requires it (PSR12.Files.FileHeader.SpacingAfterDocblockBlock),
  and GitHub CI's "Moodle Code Checker" step failed on it for 4b29dd8 on every matrix row.

## [0.1.4] - 2026-11-10

### Added

- `db/caches.php` with the `promoattempts` application cache (string `cachedef_promoattempts`),
  counting wrong promo codes per user and activity.
- `\mod_confcheckin\local\pdf_document`, a `\pdf` subclass whose `fileExists()` and
  `getCachedFileContents()` refuse everything except the document's own TCPDF temp files.
- `pdf_generator::inline_images()`: before rendering, every `<img>` in template HTML is rewritten
  so TCPDF only sees inline data. `data:image/(png|jpeg|gif);base64` sources are kept; http(s)
  sources are fetched through Moodle's `\curl` (10 s timeout, 5 MB limit, request-cached) and
  inlined when they are PNG, JPEG or GIF; all other `<img>` tags are dropped.
- `ticket_service::require_can_start_purchase()`, called from
  `service_provider::get_payable()`, runs the delivery gates (visibility and instance, eligibility
  and availability window, `maxperuser`, capacity) before checkout.
- `service_provider::is_account_usable_in_context()`: a payment account must exist, not be
  archived, and belong to the activity's context or a parent of it.
- Promo code lockout: `ticket_service::PROMO_MAX_FAILURES` (10) wrong codes lock redemption for
  that user and activity for `PROMO_LOCKOUT_SECONDS` (900); new methods
  `get_promo_lockout_remaining()` and `record_failed_promo_attempt()`, new string
  `error:promocodelocked`.
- `promocode_form::MIN_CODE_LENGTH` (6), with the new string `error:promocodetooshort`.
  Codes saved earlier still redeem.
- Privacy: the provider implements `\core_payment\privacy\consumer_provider`
  (`get_contextid_for_payment()`, payment area `tickettype`) and links the `core_payment`
  subsystem, so ticket payments are exported (under "Ticket payments") and deleted with the
  user's data, following the pattern of core's enrol_fee. New strings
  `privacy:metadata:core_payment` and `privacy:path:payments`. The provider's header gains a
  `2020 Shamim Rezaie` copyright line for the adapted code.
- New and extended PHPUnit tests for restore, the promo code form, PDF generation, placeholders,
  `ticket_service`, the payment service provider and the privacy provider.

### Changed

- `mod_form.php` accepts only a payment account that `get_payment_accounts_menu()` offered for
  the context (new string `error:invalidpaymentaccount`), and pins the hidden
  `paymentaccountid` to 0 when no account is offered.
- Restore: `paymentaccountid` is kept only on a same-site restore into a course that can use the
  account, and cleared otherwise. The new
  `restore_confcheckin_activity_structure_step::sanitise_restored_tickettype()` fixes an invalid
  price (0.00), unknown currency (JPY), bad capacity (0) or bad `maxperuser` (1) and hides the
  type when it had to change price, currency or capacity, or when a zero-decimal currency has a
  fractional price. Restored promo codes are cleaned to `PARAM_ALPHANUMEXT`; empty or duplicate
  codes, or codes whose ticket type did not restore, are skipped; an invalid `maxuses` becomes 0.
- Check-in report: honours separate groups (group menu, enrolled users limited to the current
  group; viewers without `moodle/site:accessallgroups` can only toggle check-in for members of
  their group and see a "not in a group" notice otherwise). Reworded `checkinreport_help`.
- `error_log()` on a failed `addtogroupid` group add replaced with `debugging()`.
- README (English and Japanese): the Moodle-app view is described as not yet tested in a real
  app build.

### Fixed

- A presenter submissions test no longer depends on database row order.

### Security

- TCPDF no longer fetches template URLs with its own raw curl (bypassing
  `curlsecurityblockedhosts`/`curlsecurityallowedport`) or reads absolute local paths from the
  server's disk.
- `[[submissiontitle]]`, `[[track]]` and the `{title}`/`{track}` list placeholders are escaped
  for attributes (`format_string()` without escaping, then `s()`).
- Payments can only be routed to a payment account usable in the course (form, checkout and
  restore), and checkout cannot start for a ticket that delivery would refuse.
- Promo code guessing is throttled, and new codes have a minimum length.
- User names in the check-in report and the orphaned tickets page are escaped with `s()`.

## [0.1.3] - 2026-10-21

### Added

- The camp listing now has screenshots with captions and links to the user manuals and the issue
  tracker.

### Changed

- Colours follow the Moodle Design System tokens, falling back to the Bootstrap variables and then
  the previous colours, so the scan result boxes follow Moodle 5.3's dark colour mode while Moodle 5.2 looks
  unchanged.

### Fixed

- Pages no longer repeat the activity name (and, where Moodle's activity header already shows it,
  the description) under Moodle's own page header; page headings follow the activity header's
  heading level.

## [0.1.2] - 2026-10-04

### Changed

- Maturity raised from `MATURITY_ALPHA` to `MATURITY_BETA`.
- The Japanese language pack (lang/ja) is no longer included: releases ship the English strings
  only, as the Moodle Plugins directory expects. Japanese is provided through Moodle's language
  packs.
- CI: the non-blocking moodle.git `main` jobs become blocking `MOODLE_503_STABLE` jobs now that
  Moodle 5.3 is released (PHP 8.3-8.4, PostgreSQL 17, MariaDB 11.4).

## [0.1.1] - 2026-10-04

First tagged release: the in-development 0.1.0 was never tagged, so every
entry in this section ships together.

- Composer: `composer.json` now requires `moodle/composer-installer` `^1.0`
  (was `*`) and `adamjenkins/moodle-mod_confprogram` `^0.1`, matching the
  `mod_confprogram` dependency in `version.php`, so `composer require` pulls in
  the dependency too. The `moodle/moodle` constraint stays `^5.2`.
- Release infrastructure: releases are published to the camp registry by a new
  tag-triggered workflow (replacing the retired moodle.org Plugins directory
  workflow), and `.gitattributes` keeps `.github`, `.camp` and other dev files
  out of the distribution ZIP.

- Declare Moodle 5.3 support (2026-09-27): `version.php` gains
  `$plugin->supported = [502, 503]` (`requires` stays at 5.2); README
  Requirements updated to match. Audited against the 5.3beta UPGRADING.md
  checklist with no code changes needed. CI gains two non-blocking
  moodle.git `main` (5.3beta) jobs.

- validfrom/validto repurposed as an enforced availability window
  (2026-07-10, user-requested): previously informational-only (lang strings
  said so explicitly; nothing in the purchase/free-claim flow actually read
  them). Now genuinely enforced in `ticket_service::require_eligible()`
  (called from `issue_free_ticket()`/`issue_purchased_ticket()`, same as the
  existing eligibility checks) -- useful for early-bird-style campaigns.
  `redeem_promocode()` deliberately still bypasses it, same precedent as it
  already bypassing eligibility checks entirely. New `showavailability`
  column/checkbox controls whether the actual dates are shown to users on
  the purchase page; when off, a ticket type outside its window shows a
  generic "not currently available" message instead (no date leak). New
  `ticket_service::is_within_availability_window()` display helper backs
  both the enforcement and purchase.php's display logic.

- Ticket type visible quick-toggle (2026-07-10, user-requested): the
  "Manage ticket types" page's Visible column is now a switch
  (`amd/src/tickettype_toggle.js` + new `mod_confcheckin_toggle_tickettype_visible`
  AJAX external function, following `mod_confscheduler`'s `toggle_favourite`
  pattern) instead of static Yes/No text, so an organiser can enable/disable
  a ticket type without opening the edit form.

- Receipt cost placeholder + Japanese PDF mojibake fix (2026-07-10,
  user-reported):
  - **New `[[cost]]` placeholder**, added to `placeholder::build_context()`
    and the built-in default receipt template — formatted via
    `\core_payment\helper::get_cost_as_string()`, the same formatter
    tickettypes.php's Manage page already uses.
  - **Fixed: Japanese (and any other non-Latin-script) template text
    rendered as mojibake on every generated PDF** (badge/ticket/receipt/
    certificate) — `pdf_generator::build()` never called `SetFont()`, so
    every PDF silently used TCPDF's Latin-only default (Helvetica). Now
    bundles and embeds Noto Sans JP Regular (SIL OFL 1.1 — see
    `fonts/README.md` for the license/sourcing/conversion details) via
    TCPDF's custom-font mechanism, registered under all four styles
    (Regular/Bold/Italic/BoldItalic all point at the same Regular-only file,
    since bold/italic markup would otherwise fail outright rather than
    degrade gracefully).

- Camera-only QR scanner rework (2026-07-09) — `scan.php` no longer has a
  manual text-entry field or "Check in" button (and, with it, no more
  USB/Bluetooth barcode-scanner-gun support): the camera now starts
  automatically and is the only way to check an attendee in.
  - **Cross-browser decoding**: the native `BarcodeDetector` API only works
    in Chromium-based browsers, which is why Safari/iPhone and Firefox never
    showed a working camera option before. Vendored **jsQR**
    (`thirdparty/jsQR/`, Apache-2.0) as a pure-JS fallback decoder for every
    browser without `BarcodeDetector` support — its distributed UMD wrapper
    needed a small, documented local change (see
    `thirdparty/jsQR/readme_moodle.txt`) so it sets a global instead of
    silently registering as an anonymous AMD module under Moodle's RequireJS.
  - **More robust camera acquisition**: `getUserMedia` now requests an
    "ideal" (not exact) environment-facing camera first, falling back to no
    constraint at all if that fails — believed to fix desktop webcams that
    previously never activated (a bare/exact `facingMode` constraint can
    throw `OverconstrainedError` on hardware with no such metadata).
  - **Camera selection**: when more than one camera is available,
    `enumerateDevices()` populates a dropdown so the operator can switch
    (front/back on a phone, or between multiple webcams on a desktop).
  - **Specific error messages** for permission denied, no camera found,
    insecure (non-HTTPS) context, and unsupported browser — there is no
    fallback UI left to point the operator at otherwise.
  - **Privacy**: the scanned attendee's name in the result banner, and each
    entry in the running scan log, now auto-clears 3 seconds after appearing
    instead of persisting on screen indefinitely.
  - `playsinline`/`muted`/`autoplay` added to the `<video>` element,
    addressing a known iOS Safari requirement for inline (non-fullscreen)
    custom camera UIs.
  - Not yet verified: camera-permission delegation inside the Moodle app's
    embedded `<core-iframe>` view of this page (see `db/mobile.php`) — no
    fallback exists there any more either if that turns out not to work;
    flagged for a follow-up check on a real device.
- Review fixes (2026-07-09, from the four-plugin FABLE.md review — see the
  coordination repo):
  - **Backup no longer loses `maxperuser`** — it was missing from the tickettype
    backup element, so every restore silently converted "unlimited" (and any
    custom cap) to the column default of 1; the first symptom would have been
    attendees hitting `error:maxperuserexceeded` at next year's sales desk. The
    restore step also treats a pre-feature backup's missing value as NULL
    (unlimited), and the restore test asserts the round-trip.
  - **Direct core_payment requests can no longer buy hidden ticket types** —
    itemids are guessable sequential ints, and neither the checkout nor delivery
    checked `visible` or course access. `get_payable()` now requires
    `mod/confcheckin:purchase` in the module context (stopping the checkout
    before money moves), and `issue_purchased_ticket()` re-checks `visible`
    alongside its existing eligibility re-check (defence in depth, new test).
  - **Privacy deletions no longer overstate `soldcount` forever** — the three
    privacy delete paths removed tickets without `revoke_ticket()`'s decrement,
    so a sold-out type whose buyers were GDPR-erased stayed "sold out" with no
    recourse. A new `ticket_service::recount_soldcount()` recomputes from the
    surviving rows (promo `timesused` is deliberately NOT recomputed — it's an
    audit count, documented on the method).
  - **Upgrading no longer retroactively caps existing ticket types at 1 per
    user** — the `maxperuser` `add_field()` backfilled its default into every
    pre-existing row, silently changing mid-sale policy. The step now resets
    existing rows to unlimited, and a repair step (`2026070901`) un-caps types
    created before the feature landed on sites that already ran the original
    step.
  - **Built-in badge/receipt/certificate fallback templates are translatable** —
    their human-readable fragments were hard-coded English, so a Japanese site
    that never customised templates handed out English certificates. Now lang
    strings (en/ja).
  - **Zero-decimal currencies reject fractional prices** — "¥500.50" with the
    default JPY saved fine and then failed at every buyer's gateway checkout;
    `tickettype_form` now validates against a fixed ISO 4217 zero-decimal list
    (new `confcheckin_is_zero_decimal_currency()`, new error string, new tests).
  - **Deleting a ticket type now cascades its promo codes** (they previously
    dangled and failed at redemption with a misleading wrong-entity error), and
    the confirmation dialog states the affected promo-code/ticket counts.
  - **Performance**: the check-in report selects only id/name/email instead of
    `u.*` for every enrolled user; the bulk certificate ZIP checks check-in
    state in one query instead of one per ticket; `placeholder::track_name()`
    request-caches tracks per instance instead of re-fetching per ticket;
    `issue_granted_ticket()` no longer fires the "found more than one record"
    developer warning for multi-ticket holders under `maxperuser > 1`.
  - **Test backfill for the 2026-07-08 features** (they shipped untested):
    maxperuser boundary (N allowed, N+1 rejected, NULL unlimited, per-user
    isolation), form validation for maxperuser and zero-decimal prices,
    `set_checkin()` idempotency in both directions, `get_tickets_by_user()`
    grouping/decoration/instance-scoping, plus the restore and invisible-type
    tests above.
  - **Smaller items**: privacy metadata now declares `tickettypeid`/
    `promocodeid` (both were exported but undeclared); the ticket `origin`
    metadata string mentions `grant`; a deleted linked group is labelled
    "(deleted group)" instead of the wrong-entity error string; the promo-code
    input has a real (sr-only) label; the payment-account help icon renders in
    the no-accounts branch; stale XMLDB VERSION comment and `lib.php` backup
    docblock corrected; `record_checkin_test` validates its return structure
    via `clean_returnvalue()`.
- User request (2026-07-08): two changes to ticket types.
  1. **Default currency changed from USD to JPY** for new ticket types (both the
     `confcheckin_tickettype.currency` column default and `tickettype_form`'s own
     default). Existing ticket types keep whatever currency they already have --
     every row was written with an explicit currency value, so this only affects
     what a NEW ticket type starts with.
  2. **New "Max tickets per user" setting** (`maxperuser`, default 1, blank means
     unlimited -- the same "blank = unlimited" convention `capacity` already
     uses): caps how many tickets of a type a single user may hold at once.
     Enforced server-side in `classes/local/ticket_service.php`'s
     `require_within_maxperuser()`, called from the three user-initiated "claim a
     ticket" paths (`issue_free_ticket()`, `issue_purchased_ticket()`,
     `redeem_promocode()`) inside each one's existing locked-tickettype
     transaction, so a race between two rapid claims from the same user is still
     safe. Deliberately NOT enforced in `issue_granted_ticket()`, whose own
     idempotency already caps a user at one ticket per type regardless of this
     setting. `purchase.php` also gained a `has_reached_maxperuser_for_display()`
     pre-check (mirroring the existing sold-out capacity check) so a user who has
     already hit their limit sees a clear "Limit reached" notice instead of a
     confusing failed-purchase error after clicking.

- User request (2026-07-08): two enhancements to the check-in report added the same
  day.
  1. **Sortable columns** (`amd/src/report_table.js`): clicking a column header
     re-orders the already-rendered rows client-side (ascending, then descending on
     a second click; `aria-sort` kept in sync for accessibility) -- no page reload,
     no new server-side sorting logic. The Checked in and Check-in time columns sort
     by a normalised `data-sort-value` (a 1/0 boolean and a raw unix timestamp
     respectively), not their displayed, translated/locale-formatted text, so
     sorting stays correct in any language and sorts check-in time chronologically
     rather than alphabetically.
  2. **Manual check-in/remove-check-in toggle**: a "Check in"/"Remove check-in"
     button per row, visible only to holders of `mod/confcheckin:scancheckin` (a
     separate capability check from the report's own `viewreport`, even though
     today's archetype defaults grant both to the same roles) and only for a user
     who holds at least one ticket (nothing to attach a check-in to otherwise, and
     this does not issue a new ticket). Implemented as a plain GET link + sesskey +
     redirect -- the same pattern `orphanedtickets.php`'s own revoke-ticket action
     already uses -- rather than a new AJAX external function. A new
     `checkin_service::set_checkin()` does the actual insert/delete, idempotent in
     both directions like `record_checkin()` already is. A user holding more than
     one ticket (rare -- see `get_tickets_by_user()`'s docblock) has the toggle act
     on their earliest-issued ticket only.
- User request (2026-07-08): two changes.
  1. **QR scanner success feedback**: scanning a QR code with the camera (a genuinely
     new check-in, not a re-scan of an already-checked-in ticket) now flashes the
     camera preview's border green, pops a green checkmark over the centre of the
     video, and plays a short synthesised beep (`amd/src/scanner.js`'s
     `playSuccessBeep()`, Web Audio API, no audio-file asset). A new "Mute sound"
     checkbox (persisted in `localStorage` across page loads) mutes the beep only --
     the visual flash/checkmark are silent regardless. The beep plays for any
     successful scan path (camera, typed, or a USB/Bluetooth hardware scanner
     acting as a keyboard); the border flash/checkmark are camera-only, since
     there's no video preview to overlay them on for the other paths.
  2. **New check-in report** (`report.php`, `mod/confcheckin:viewreport`,
     editingteacher/manager only, `RISK_PERSONAL`): lists every user enrolled in
     the course (not just ticket holders, so people with no ticket and people who
     haven't checked in yet are both visible), each row showing their name (linked
     to their course profile), ticket type(s) held (or "No ticket"), and check-in
     status/time (or "-" if not checked in). Linked from `view.php` alongside the
     existing organiser-facing links.
- User request (2026-07-06): added `composer.json` so the plugin can be
  published on Packagist per the
  [Moodle Composer guide](https://moodledev.io/docs/5.2/guides/composer) --
  `moodle-mod` type, requires `moodle/moodle:^5.2` (matching this plugin's own
  `version.php` floor) and `moodle/composer-installer`. Also fixed the CI
  matrix: the push-triggered job was testing `MOODLE_500_STABLE`/
  `MOODLE_501_STABLE` alongside `MOODLE_502_STABLE`, but `version.php` has
  always required 5.2, so those older branches could never actually install
  the plugin -- narrowed to `MOODLE_502_STABLE` only, matching the PR matrix.
- User request (2026-07-06): "Also make sure backup/restore/reset all works fine
  with all plugins." `FEATURE_BACKUP_MOODLE2` flipped to true; new
  `backup/moodle2/*.php` step classes cover every table (ticket types, promo
  codes, and templates as instance configuration -- included regardless of the
  "include user info" setting; tickets and check-ins as user data). Two
  deliberate correctness decisions, not simple carry-over: a restored ticket's
  `qrtoken` is always regenerated (it carries a sitewide UNIQUE constraint, and
  reusing the same secret would let an original printed badge check in against
  the restored copy too); each ticket type's `soldcount`/promo code's
  `timesused` are recomputed from the actually-restored rows, not carried over
  verbatim (which would be wrong whenever "include user info" was off).
  `confprogramcmid` and `tickettype.groupid`/`enrolid`/`eligibilitygroupid`/
  `eligibilityenrolid` are resolved in `after_restore()`, since restore order
  across activities in the same course backup is not guaranteed until every
  activity's main structure step has completed. New
  `confcheckin_reset_userdata()`/`_reset_course_form_definition()`/
  `_defaults()`: course reset deletes all tickets and check-ins and resets
  those same two running counts back to 0; ticket types, promo codes, and
  templates survive a reset unchanged. Verified with a real
  `backup_controller`/`restore_controller` cycle (`tests/backup/
  restore_confcheckin_test.php`), not just a unit test of the stepslib classes.
  96/96 PHPUnit passing (was 94, +2 new), phpcs/moodlecheck clean, EN/JA lang
  parity verified (163/163 keys).
- Cross-plugin backup/restore integration coverage added
  (`tests/backup/restore_full_chain_test.php`, no production code change):
  verifies all four Conference Tools activities together, in one course, still
  resolve every cross-activity reference correctly when restored as a whole --
  including a restored presenter ticket type's eligibility check, which itself
  depends on mod_confcheckin -> mod_confprogram -> mod_confsubmissions all
  resolving correctly. Also verifies a course backup that only includes a
  subset of the four activities (deliberately excluding mod_confprogram)
  restores without error, with `confcheckin.confprogramcmid` left `null`
  rather than crashing or pointing at an unrelated activity. 98/98 PHPUnit
  passing (was 96, +2 new).
- User request (2026-07-05/06): "In confcheckin, add the ability to require a
  group/enrolment method as an eligibility requirement for a ticket."
  `confcheckin_tickettype` gains `eligibilitygroupid`/`eligibilityenrolid`
  (mutually exclusive, editable in a new "Eligibility" section of the ticket
  type form) -- distinct from the existing `groupid`/`enrolid` auto-grant
  fields, which issue a ticket automatically rather than gate self-service
  purchase. `\mod_confcheckin\local\eligibility::is_eligible_for_tickettype()`
  is the single combined gate (ANDing this new requirement with the existing
  `presenteronly` check) consumed by both `purchase.php` (hides an ineligible
  ticket type from the list/free-claim entirely) and, new here,
  `ticket_service::issue_free_ticket()`/`issue_purchased_ticket()` themselves
  -- the latter closes a pre-existing gap where a paid `presenteronly` ticket
  type had no server-side re-check at the actual payment-delivery layer, only
  UI-hiding in `purchase.php`. A promo code redemption still bypasses every
  eligibility check entirely (presenteronly and the new requirement alike),
  same precedent as before: an organiser handing someone a code is itself the
  authorisation. 94/94 PHPUnit passing, phpcs/moodlecheck clean, EN/JA lang
  parity verified (162/162 keys).
- Added a Japanese (`lang/ja/confcheckin.php`) language pack, translating every
  string in `lang/en/confcheckin.php` (verified live: every key present in both,
  no extras or omissions on either side).
- Initial scaffold (Phases 4.1-4.2): plugin skeleton (`version.php`,
  `lib.php`, minimal `mod_form.php`/`view.php`), full schema (`confcheckin`,
  `confcheckin_tickettype`, `confcheckin_ticket`, `confcheckin_checkin`,
  `confcheckin_template`, `confcheckin_promocode`), capabilities
  (`:addinstance`, `:purchase`, `:managetickettypes`, `:scancheckin`,
  `:downloadbadges`, `:viewowncertificate`, `:managetemplates`), and a real
  (non-null) privacy provider — unlike `mod_confscheduler`, this plugin does
  store personal data (ticket ownership, check-in timestamps), so
  `get_metadata()` is fully implemented, while the request-side methods
  (`get_contexts_for_userid`, `export_user_data`, `delete_data_for_user`,
  `delete_data_for_all_users_in_context`, and the `core_userlist_provider`
  methods) return honest empty/no-op results rather than throwing —
  correct at scaffold time since no code path yet wrote to
  `confcheckin_ticket`/`confcheckin_checkin` (a `moodle-reviewer` pass on a
  sibling plugin's near-identical scaffold decision established that
  throwing here would only generate false-positive Data Protection Officer
  alerts on every unrelated GDPR request site-wide, with zero correctness
  benefit over returning empty directly — see `mod_confscheduler`'s
  `SUMMARY.md` entry in the coordination repo for the full reasoning this
  plugin followed from the start). Phase 4.3 below replaces these stubs
  with real implementations now that ticket issuance gives
  `confcheckin_ticket.userid` actual rows to report.
- `$plugin->dependencies` on `mod_confprogram` only (presenter-ticket
  eligibility, via its public API in a later phase) — deliberately not on
  `mod_confsubmissions`/`mod_confscheduler` directly, per the coordination
  repo's `RELATIONS.md` dependency graph.
- `confcheckin_tickettype.price`/`.currency` are `char(20)`/`char(3)`
  fields, not integer minor-unit cents as originally sketched: verified
  against this Moodle checkout's own `{payments}.amount`/`{payments}.currency`
  (core_payment) and `{enrol}.cost`/`{enrol}.currency` (enrol_fee) columns,
  both of which store a decimal-string amount plus an ISO 4217 currency
  code in exactly that shape. Matching it now means Phase 4.3's
  `core_payment` integration needs no schema change.
- No cross-plugin table references in this schema at all (unlike
  `mod_confprogram`/`mod_confscheduler`'s `submissionid` columns): the only
  planned cross-plugin coupling is a future PHP-level call into
  `mod_confprogram\api::get_decision()`/`mod_confsubmissions\api::get_speakers()`
  for presenter-ticket eligibility, not a schema-level reference.
- No ticket purchase flow, payment integration, PDF/badge generation, QR
  scanning, or check-in logic yet — `view.php` renders only the activity
  intro plus a "still under construction" notice. See `README.md`'s
  "Current status" section.

- Phase 4.3: ticket types, presenter-ticket eligibility, promo codes, and
  the `core_payment` purchase flow. Schema bumped once (`2026070401`,
  adding `confcheckin.confprogramcmid`/`.paymentaccountid` and
  `confcheckin_tickettype.soldcount`); see `db/upgrade.php`.
  - `confprogramcmid` (nullable, unlike `mod_confscheduler`'s hard
    requirement — a confcheckin instance with no link simply has no usable
    `presenteronly` ticket types) and `paymentaccountid` (nullable — an
    instance selling only free/promo ticket types never needs one) are
    now settable in `mod_form.php`'s General section, both server-validated
    (`confprogramcmid` against a course-scoped option set, matching
    `mod_confscheduler`'s established pattern).
  - `tickettypes.php`/`promocodes.php` (both gated on
    `mod/confcheckin:managetickettypes`) give organisers full CRUD over
    ticket types and promo codes, following the shared
    `classes/local/instance_helper.php` IDOR-scoping pattern (the
    plain-page equivalent of `mod_confscheduler`'s
    `scheduler_context_trait`) every entry point in this plugin now uses.
  - `classes/local/eligibility.php::is_presenter()` checks whether a user
    is a speaker (by userid — a manual-entry co-presenter never matches)
    on an accepted submission in the linked `mod_confprogram` instance.
    Deliberately does NOT respect the Display-phase embargo — a presenter
    can claim their ticket the moment they're accepted, a deliberate
    product decision documented in that class's docblock, not an
    oversight.
  - `classes/local/ticket_service.php` issues tickets for all three
    origins (`free`, `promo`, `purchase`) with genuine concurrency safety:
    a capacity check-and-increment (and a promo code's `timesused`
    check-and-increment) is made atomic via `SELECT ... FOR UPDATE` row
    locking inside a Moodle delegated transaction, since Moodle's DML API
    exposes no affected-row count from a conditional `UPDATE` to build the
    more obvious single-statement version. QR tokens are generated via
    `bin2hex(random_bytes(32))`, a genuine CSPRNG.
  - `classes/payment/service_provider.php` (modeled on `enrol_fee`'s
    implementation) integrates with `core_payment`: `paymentarea` is
    always `'tickettype'`, `itemid` is a `confcheckin_tickettype.id`, and
    nothing is inserted into `confcheckin_ticket` until `deliver_order()`
    runs after a successful payment. `deliver_order()` still re-checks
    capacity via `ticket_service` even though `purchase.php` only offers a
    pay button when capacity looked available at render time, since a real
    gateway checkout can take long enough for that to change; if capacity
    fills before payment completes, `core_payment`'s own payment record
    still exists (the gateway already captured the money) but no ticket is
    created — there is no automated refund path yet, a documented,
    deliberate tradeoff rather than risking an oversold ticket type.
  - `purchase.php` (gated on `mod/confcheckin:purchase`) lists visible
    ticket types, hides a `presenteronly` type entirely (not merely
    disables it) for an ineligible user, and offers three claim paths: a
    price-zero type issues directly (`origin = 'free'`), a promo code
    issues directly for whichever type it grants regardless of that
    type's own price (`origin = 'promo'`) — treated as its own
    independent authorisation that deliberately bypasses the presenter
    check, since an organiser handing someone a specific code is itself
    the grant — and any other type goes through a real `core_payment`
    checkout (`origin = 'purchase'`).
  - `classes/privacy/provider.php`'s six request-side methods are now
    implemented for real for `confcheckin_ticket` (module context, keyed
    by `userid`); `confcheckin_checkin.scannedby` remains an honest,
    documented no-op until check-in recording exists.
  - 42/42 PHPUnit passing (was 5), phpcs/moodlecheck clean. Independently
    verified live: a genuinely eligible presenter (a real accepted
    submission's userid-speaker) saw and claimed a `presenteronly` ticket
    type; a non-presenter neither saw it nor could claim it via a crafted
    direct POST (both the UI-hiding and the server-side re-check
    confirmed); two simultaneous claims of a capacity-1 ticket type
    correctly resulted in exactly one issued ticket; a promo code
    redemption correctly issued a ticket with `origin = 'promo'` and
    incremented `timesused`. The paid `core_payment`/`paygw_paypal` path
    has code review + unit test coverage only — no sandbox credentials
    are available in this environment to live-test an actual gateway
    checkout, a limitation documented since this project's Plugin 4
    planning stage.

- Phase 4.4: TinyMCE badge/ticket/receipt/certificate templates, QR-coded PDFs,
  and per-user/bulk downloads. No schema change (`confcheckin_template` already
  existed from Phase 4.2) — version bumped (`2026070501`) purely to register
  this release.
  - `classes/local/placeholder.php`: `build_context()` produces one text/HTML
    replacement per recognised `{{name}}` placeholder (`fullname`, `email`,
    `tickettype`, `confcheckinname`, `origin`, `qrtoken`, `qrcode`, and, for
    an eligible presenter only, `submissiontitle`/`track` — both `''` for
    anyone else) for a ticket; every value except `qrcode` is HTML-escaped
    (`s()`/`format_string()`) since `render()` performs a raw string
    substitution with no escaping of its own. `qrcode` is rendered via
    `qr_image_tag()`: `core_qrcode` (`lib/classes/qrcode.php`, a thin TCPDF
    wrapper already in Moodle core) generates a PNG, embedded directly as a
    `data:image/png;base64,...` `<img>` tag — TCPDF's `writeHTML()` supports
    base64 data-URI images natively, so no temp file is needed. `render()`
    silently drops (replaces with `''`) any placeholder the context has no
    entry for, rather than leaving the literal `{{name}}` text in the
    rendered PDF. `classes/local/eligibility.php::is_presenter()` was
    refactored into a new `find_presenter_submission()` (returning the
    accepted submission itself, not just a bool) that both `is_presenter()`
    and `build_context()`'s presenter-only placeholders now share, so this
    doesn't duplicate that class's own cross-plugin lookup chain.
  - `classes/local/pdf_generator.php`: renders a template (or, until an
    organiser configures one, a simple built-in fallback per type) to a real
    PDF via Moodle's own `pdf` wrapper (`lib/pdflib.php`, TCPDF). `build()`
    returns the constructed `\pdf` object rather than already-`Output()`'d
    bytes, so a caller chooses delivery mode itself: `'D'` (direct download,
    `badge.php`), `'S'` (raw string, bundled into a ZIP by `badges.php`), or
    `'I'` (inline). A real bug caught by `test_get_template_content_blank_row_falls_back_to_default`:
    `get_template_content()`'s original blank-check (`trim(strip_tags(...))`)
    treated a template containing only a lone `&nbsp;` (which TinyMCE
    routinely leaves in an otherwise-empty paragraph, so the editor doesn't
    collapse it) as "configured" content, rendering it verbatim instead of
    falling back to the built-in default — `strip_tags()` does not decode
    HTML entities and `trim()` does not strip a decoded non-breaking space
    either. Fixed by decoding entities and stripping U+00A0 before the
    blank check.
  - `classes/form/template_form.php` + `templates.php` (gated on
    `mod/confcheckin:managetemplates`): one TinyMCE `editor` element per
    template type, pre-filled with the built-in fallback content until an
    organiser saves their own.
  - `badge.php` (single-ticket download) and `badges.php` (bulk ZIP,
    gated on `mod/confcheckin:downloadbadges`, `RISK_PERSONAL`): a
    ticket's own holder can always download it; no receipt is offered for a
    free/promo-origin ticket (nothing was paid, matching Phase 4.3's "no
    receipt generated for free tickets" decision) — enforced in both the
    single-ticket and bulk paths, not just hidden client-side. A deleted
    user's ticket, or one whose ticket type was itself later deleted, is
    silently skipped in the bulk ZIP rather than failing the whole download.
  - `purchase.php`'s "Your tickets" table and `view.php` now link to these
    new screens/downloads.
  - 52/52 PHPUnit passing (was 42), phpcs/moodlecheck clean. Independently
    verified live via a CLI harness (no browser tool available this
    session): placeholder substitution, QR-per-token uniqueness, default and
    organiser-customised template rendering, and real PDF byte output
    (`%PDF` magic bytes) for every template type, using a real issued ticket
    on this checkout.

- Phase 4.5: QR check-in scanner, attendance certificates, and a Moodle app
  webview addon. No schema change for this part — version bumped
  (`2026070502`) to register the new `db/services.php` AJAX function and
  `db/mobile.php` addon.
  - `scan.php` (gated on `mod/confcheckin:scancheckin`) + `amd/src/scanner.js`:
    a dual-path scanner design, since no JS QR-decoding library ships in
    Moodle core. Path 1 (always available): a plain, always-focused text
    input that auto-submits on Enter — reliable because USB/Bluetooth badge
    scanners emulate keyboard input, zero dependency. Path 2 (progressive
    enhancement): the native browser `BarcodeDetector` API, feature-detected
    (`'BarcodeDetector' in window`) since it is not universally supported
    (notably absent in Safari/WebKit) — a bonus, never a requirement.
  - `classes/local/checkin_service.php::record_checkin()` (called via a new
    `mod_confcheckin_record_checkin` AJAX external function,
    `classes/external/record_checkin.php`) looks up a ticket by its globally
    unique `qrtoken` with no instance filter (the index really is
    global), then explicitly re-checks the found ticket's own `confcheckin`
    field against the instance the scan happened in, throwing a distinct
    `error:qrtokenwrongevent` if it doesn't match — a deliberate departure
    from this project's usual "same message regardless" IDOR pattern,
    justified because the caller already holds `scancheckin` and is
    scanning a badge an attendee physically handed them, not guessing ids.
    Idempotent: re-scanning an already-checked-in ticket returns
    `alreadycheckedin = true` rather than erroring or duplicating.
  - `badge.php`/`badges.php`: a `certificate` template type is now valid,
    gated on `mod/confcheckin:viewowncertificate` (ticket holder) or
    `:downloadbadges` (organiser bulk download), and additionally requires
    `checkin_service::has_checked_in()` to be true — an attendee cannot
    download a certificate before actually checking in. `purchase.php`'s
    "Your tickets" table gained a "Checked in" column and only offers the
    certificate download once checked in.
  - `db/mobile.php` + `classes/output/mobile.php`: a `CoreCourseModuleDelegate`
    addon using the documented `<core-iframe>` site-plugins pattern (rather
    than a fully custom Ionic-JS addon) to reuse `scan.php`/`view.php`
    inside the Moodle app's webview, resolved by capability. **Unverified
    against a real Moodle app client** — no mobile emulator/build tooling
    available in this environment, matching this project's established
    "known limitation, no test environment" pattern.
  - `classes/privacy/provider.php`: `confcheckin_checkin` rows are
    two-person records (an attendee via `ticketid`, and a `scannedby` staff
    member) — both are now covered by `get_contexts_for_userid`/
    `get_users_in_context`/`export_user_data`, but `delete_data_for_user`
    only ever removes a user's own ticket+check-in (as attendee);
    `scannedby` references are deliberately preserved on delete (no
    nullable/anonymisation slot exists for that `NOT NULL` column, and it is
    treated as an audit record, akin to Moodle's own grade history) — a
    documented, accepted limitation, not an oversight.
  - 64/64 PHPUnit passing (was 52), phpcs/moodlecheck clean.

- Phase 4.5 follow-up (user feedback): a sitewide template placeholder
  delimiter setting, two new placeholders, and group/enrolment-linked
  auto-grant tickets with a manual "orphaned tickets" report. Schema bumped
  (`2026070503`, adding `confcheckin_tickettype.groupid`/`.enrolid`).
  - `settings.php` (new): `mod_confcheckin/delimiterstart`/`delimiterend`
    admin settings, defaulting to `[[`/`]]` (not the double-curly-brace
    convention this feature originally shipped with — curly braces can
    visually collide with TinyMCE's own HTML/CSS authoring context).
    Sitewide, not per-instance: organisers across a site share one
    convention to learn, and changing it after templates are authored means
    updating those templates regardless of scope, so a per-instance setting
    would only multiply that maintenance burden.
    `classes/local/placeholder.php::render()`/`wrap()` now build their regex
    /example text from the configured pair (falling back to `[[`/`]]` if
    unset/blank) instead of a hardcoded `{{...}}`; `pdf_generator.php`'s
    built-in fallback templates and `templates.php`'s "available
    placeholders" help text are both built dynamically from the current
    setting, so they always match what `render()` actually recognises.
  - Two new placeholders: `coursefullname`/`courseshortname`, resolved via
    `get_course($confcheckin->course)` in `build_context()`.
  - `confcheckin_tickettype.groupid`/`.enrolid` (mutually exclusive,
    validated in `classes/form/tickettype_form.php`): a ticket type can be
    linked to a course group or a specific enrolment method instance, so
    that joining the group / enrolling via that method automatically issues
    a free ticket (`origin = 'grant'`) — kept in sync in real time by two
    new event observers (`classes/observer.php`,
    `\core\event\group_member_added`/`\core\event\user_enrolment_created`,
    registered in the new `db/events.php`). Matched by the specific `{enrol}.id`
    instance, not merely the enrol plugin name, since a course can have
    several instances of the same method (e.g. two self-enrolment keys).
    `ticket_service::issue_granted_ticket()` is idempotent (a user who
    already holds a ticket of that type, of ANY origin, is never issued a
    duplicate) and still capacity-checked, but unlike `issue_free_ticket()`
    does not require the type's own price to be zero (a grant is a
    deliberate complimentary allocation regardless of nominal price).
    Saving a group/enrolment link on `tickettypes.php` also immediately
    calls `sync_group_grants()`/`sync_enrol_grants()` to retroactively grant
    to every CURRENT member/enrolled user, not just future ones.
  - User feedback, 2026-07-05, on what happens when a granted ticket's
    membership is later revoked: "leave the ticket alone, but add a report
    for orphaned tickets that allows editingteachers to manually revoke
    tickets" — explicitly rejecting auto-revocation, to avoid surprising an
    attendee by yanking a ticket over an unrelated group change.
    `ticket_service::find_orphaned_tickets()` + new `orphanedtickets.php`
    (gated on `mod/confcheckin:managetickettypes`) implement exactly that:
    a `grant`-origin ticket whose holder is no longer a group
    member/enrolled via the linking method is listed with a manual "Revoke"
    action. `ticket_service::revoke_ticket()` (the first ticket-removal path
    this plugin has ever had) deletes the ticket and any check-in row, and
    decrements `soldcount` to free the capacity — `soldcount`'s own
    docblock in `db/install.xml` updated accordingly (previously "never
    decremented, no refund/cancellation flow exists yet").
  - 82/82 PHPUnit passing (was 64), phpcs/moodlecheck clean. Live-verified
    via CLI: `confcheckin_group_options()`/`confcheckin_enrol_options()`
    against a real course's groups/enrolment methods, and the configured
    delimiter round-tripping through `placeholder::wrap()` and
    `pdf_generator::default_template()`.

- Phase 4.5 follow-up, `moodle-reviewer` pass fixes: a `moodle-reviewer` pass
  over both Phase 4.5 and its same-day follow-up found one critical, two high,
  and two medium findings, all fixed here. No schema change.
  - **Critical**: neither `classes/form/tickettype_form.php::validation()` nor
    `tickettypes.php` re-checked that a submitted `groupid`/`enrolid` actually
    belonged to the confcheckin's own course — only the rendered `<select>`
    options were course-scoped (`lib.php`'s `confcheckin_group_options()`/
    `confcheckin_enrol_options()`), so a crafted POST from an editingteacher in
    one course could link a ticket type to another course's group or
    enrolment method, letting unrelated cross-course membership churn
    silently consume capacity and leak that course's users' names/emails via
    bulk badge downloads. Fixed with a form-level check (`array_key_exists()`
    against the offered options) and a page-level `record_exists()` recheck
    scoped to `courseid`, matching this file's existing "never trust a
    submitted id transitively" pattern already applied to `tickettypeid`.
  - **High**: `ticket_service::revoke_ticket()` decremented `soldcount` via a
    plain `get_record()`/`set_field()` pair with no row locking, unlike every
    other method in this class — two concurrent revokes of different tickets
    of the same type could both read the same stale `soldcount` and
    under-decrement. Fixed by locking via the existing `lock_tickettype()` and
    wrapping the whole method in the class's usual try/catch/rollback.
  - **High**: `classes/output/mobile.php::mobile_course_view()` never called
    `require_login()`, relying on `has_capability()` alone — core's own
    `tool_mobile\external::get_content()` docblock states mobile callbacks are
    responsible for their own security checks, and `has_capability()` does not
    enforce course visibility/start-date/enrolment-suspension the way
    `require_login()` does. Fixed to match `view.php`/`badge.php`'s identical
    `require_login($course, true, $cm)` call.
  - **Medium**: the `confcheckin_checkin:scannedby` retention rationale (an
    operational audit record, never anonymised even on the scanning staff
    member's own deletion request) previously lived only in code
    docblocks/`changelog.md`, not anywhere a DPO reviewing a privacy request
    would see it. The `privacy:metadata:confcheckin_checkin:scannedby` lang
    string (EN+JA) now states the retention rationale directly.
  - **Medium**: `revoke_ticket()` had no `try`/`catch`/rollback around its
    transaction, unlike every sibling method — folded into the locking fix
    above.
  - Two low-severity/style items were also addressed: a new
    `tests/observer_test.php` case proves a capacity-exhausted linked ticket
    type does not let `issue_granted_ticket()`'s exception escape the event
    observer (asserted via `assertDebuggingCalled()`); a new
    `tests/form/tickettype_form_test.php` case proves an out-of-course
    `groupid`/`enrolid` is rejected. A third low item (no settings-page
    validation preventing a degenerate delimiter configuration) was left as
    documented, non-blocking UX polish — not a security issue, since
    `preg_quote()` is already applied before any regex is built from it.
- User feedback (2026-07-05): "the templates should have a single field for
  presenters called `[[presentationinfo]]`. This field should list all the
  presentations a presenter is presenting. What information is included
  should be configurable as a setting on the template editing page (sort of a
  template within a template)." Added the `[[presentationinfo]]` placeholder,
  listing EVERY accepted submission the ticket holder presents (unlike the
  existing `[[submissiontitle]]`/`[[track]]`, which only ever covered the
  first — both kept, unchanged, for backwards compatibility with
  already-authored templates). `classes/local/eligibility.php` gained
  `find_presenter_submissions()` (plural), returning all matches;
  `find_presenter_submission()` (singular) is now a thin wrapper around it.
  Each template TYPE (badge/ticket/receipt/certificate) has its own
  configurable per-presentation mini format string
  (`confcheckin_template.presentationinfoformat`, a new nullable text column,
  editable via a new "Presentation info format" textarea on `templates.php`'s
  form) — a genuine "template within a template": every accepted submission
  is run through it and the results joined with a line break. The mini format
  has its own small, fixed placeholder syntax (`{title}`/`{track}`,
  deliberately single-braced and NOT the sitewide `[[ ]]`/configured
  delimiter, so the two nesting levels can never be confused or collide) --
  see `classes/local/placeholder.php::render_presentationinfo()`. Left unset,
  a template type falls back to a built-in default of just `{title}` (not
  `{title} ({track})`, which would show an ugly empty `()` for the common
  case of a submission with no track). New tests:
  `eligibility_test::test_find_presenter_submissions_returns_every_accepted_submission()`,
  `placeholder_test::test_build_context_presentationinfo_lists_every_presentation()`
  (default format, a custom per-type format, and confirming a DIFFERENT
  template type with no format row of its own still falls back to the
  default rather than inheriting another type's setting). 86/86 PHPUnit
  passing (was 82), phpcs/moodlecheck clean, EN/JA lang parity verified
  (153/153 keys), live-verified: the new form field renders, saves, and
  persists correctly on reload.
  - 84/84 PHPUnit passing (was 82), phpcs/moodlecheck clean.
- Phase 4.6 (final cross-cutting pass): a `moodle-reviewer` pass over the
  whole plugin, focused especially on the new `[[presentationinfo]]` feature,
  came back APPROVE with 0 critical/high findings. One **medium** finding
  fixed: `eligibility::find_presenter_submissions()` re-resolved the whole
  `mod_confprogram`/`mod_confsubmissions` chain and re-queried every accepted
  submission's speakers from scratch on every call, with no memoization --
  for a bulk badge/ticket ZIP export (`badges.php`, one call per ticket, all
  against the same `confprogramcmid`), this was effectively
  O(tickets × accepted submissions) repeated identical queries within a
  single request. Fixed by caching the resolved accepted-submissions-with-
  speakers list per `confprogramcmid` (`eligibility::get_accepted_with_speakers()`)
  and, similarly, `placeholder.php`'s per-(confcheckin, templatetype)
  `presentationinfoformat` lookup (`placeholder::get_presentationinfo_format()`)
  -- both via a `cache::MODE_REQUEST` store (the same ad-hoc,
  no-`db/caches.php`-registration pattern `tool_usertours\local\filter\role`
  already uses), not a plain static array, specifically so Moodle's own
  PHPUnit test-reset machinery clears them between tests. Caching a
  DB-backed value this way needs explicit invalidation on write: added
  `placeholder::forget_presentationinfo_format()`, called by `templates.php`
  immediately after saving a template, so a save-then-render within the same
  request sees the just-saved format rather than a stale cached one --
  caught live by `tests/local/placeholder_test.php`'s own
  save-then-read-again assertion, which failed the moment the cache was
  introduced until this invalidation call was added. Two **low** findings
  also fixed: `templates.php`'s "available placeholders" help text was
  missing `[[qrtoken]]` (added); everything else (capability enforcement on
  the new `presentationinfoformat` field, no cross-user data leak via
  `[[presentationinfo]]`, escaping discipline, DB migration correctness,
  privacy classification, EN/JA lang parity, and all Phase 4.5 fixes) was
  confirmed already correct with no changes needed. Added `.github/workflows/ci.yml`/
  `moodle-release.yml` (copied from `mod_confprogram`'s, fully plugin-agnostic
  bar the release workflow's `PLUGIN` env var). Live-verified the complete
  ticket lifecycle end-to-end on the demo site: purchase/claim a ticket,
  download the badge (with `[[presentationinfo]]` listing multiple
  presentations), scan its real QR token to record a check-in, download the
  resulting certificate. 86/86 PHPUnit passing, phpcs/moodlecheck clean,
  deployed copy byte-identical to source.
