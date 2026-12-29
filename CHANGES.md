# Changes

## v0.4.2

- **Ticket categories.** Say what each ticket is for: *Conference* is built in, and you add your own, such as *Banquet*.
  Each category has its own limit per person, so someone with a paid banquet ticket does not also get the free one.
  This replaces the *Conference ticket* switch: **types marked with it move to *Conference* in the upgrade**, one per
  person as before. Put your other types in categories on *Manage ticket types*. Tickets already issued do not change.
- **Everything on one page.** The activity page shows the QR code, your tickets, and the tickets to buy or claim.
  Organisers also get a *Management* section with large buttons.
- **Clear reasons.** Instead of "Limit reached", people read which ticket they already have and which ones they do not
  need because of it. *Show my ticket* takes them to it. Thanks to the member of the Moodle Association of Japan who
  reported it.
- **More on the ticket cards.** A ticket type can have a description, and you choose whether its card shows the price,
  how many are left and how many one person can have.
- **Everybody can buy.** Teachers and managers can buy and claim tickets, and download their own certificate. **The
  upgrade allows buying for these roles on existing sites, also where it had been taken away.** The limits per person
  apply to everybody, administrators included.
- **Security:** nobody can pay for a ticket of an activity they cannot open, such as a hidden one or after being
  suspended from the course.
- **Fixed:** a ticket type limited to a group or an enrolment method stays limited when that is deleted or switched off
  and the type is then edited, or when it is restored without it.

See `changelog.md` for the full development history.
