# Changes

## v0.4.0

- **Choose what each ticket type gives.** Four new switches on *Manage ticket types* say whether a type gives a
  badge, a ticket, a receipt and a certificate. A dinner ticket can give a receipt, but no badge and no
  certificate. All switches start on, so nothing changes until you flip one.
- **One conference ticket per person.** Switch on *Conference ticket* for the types that are for attending the
  conference. A person can then hold only one of them, whichever way they get it. Extras such as a banquet are not
  limited. A refused promo code is not used up, and a purchase is refused before the payment. People whose automatic
  ticket was held back are listed on *Manage ticket types*.
- **Only conference tickets check in to the conference.** A checkpoint that counts for attendance and takes "any
  ticket" then takes only conference tickets. Give the banquet its own checkpoint.
- **After the upgrade, mark your conference ticket types.** None is marked at first, and until you mark one,
  everything works as before.
- **Automatic tickets from several groups.** Auto-grant now takes any number of course groups, or any number of
  enrolment methods. A person in more than one of them still gets one ticket.
- **Stop issuing a ticket type at once.** The new *Can be issued* switch stops every way to get a ticket, even
  between the type's dates, while the type stays on the purchase page. *Visible* still decides whether it is listed.
- **Tickets issued out of how many.** *Manage ticket types* shows the number issued for every type, such as 23 / 50,
  or 23 / ∞ for a type without a limit.
- **Promo code report.** Each promo code can carry the name of a sponsor or company. The new report shows who
  redeemed which code, for which ticket and sponsor, with filters and a download.
- **Tickets and check-in report.** The check-in report has a new name and now sits right under *Manage ticket
  types*. It counts the tickets of each type and how people got them, shows each person's tickets, and can be
  filtered by ticket type (or no ticket), by how the ticket was obtained and by check-in. It can be downloaded. Its
  *Check in* button appears only for people with a conference ticket, and organisers can revoke a ticket there.
- On *Your tickets*, each ticket shows its own check-in: a dinner ticket is checked in at the dinner.
- Saving a ticket type with auto-grant no longer ends in an error when there are more people than places. A message
  says how many people did not get a ticket.
- A paid ticket is no longer lost when its type adds people to a group whose automatic ticket is sold out.
- Editing a ticket type no longer drops an auto-grant enrolment method that is disabled at the time.
- The activity's description no longer appears on the management pages, only on the activity's own page.

See `changelog.md` for the full development history.
