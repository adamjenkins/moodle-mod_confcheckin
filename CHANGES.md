# Changes

## v0.4.1

- **Promo codes can be edited.** Saving a changed promo code was refused with "That code is already in use for this
  activity". Now you can correct its ticket type, sponsor, uses and expiry date.
- **Less typing for promo codes.** A new code starts with the settings of the one you added last. Each code has a
  *Copy* button. Tick several codes, or all of them, to change their ticket type or expiry date together. Codes can
  now have any length; the minimum of 6 characters is gone.
- **The ticket type decides who gets a receipt.** If a type's *Receipt* switch is on, everyone with that ticket can get
  a receipt, also for automatic, free, promo code, door and sponsors' tickets. It prints the amount paid here, or
  else the ticket type's price. **After the upgrade, switch *Receipt* off on *Manage ticket types* for the types that
  should not give one.**
- **Your tickets on the activity page.** People see their tickets and downloads right under their QR code, also for
  ticket types that are hidden.
- **Open or closed.** New switches in the activity settings: one closes ticket sales (buying, free tickets and promo
  codes), and one each closes badges, tickets, receipts and certificates to their holders. Automatic, door and
  sponsors' tickets are still issued, and organisers can always download. Everything is open after the upgrade.
- **Badges fit one page.** A long name is made smaller to stay on one line, and a badge with too much text, such as
  many presentations, gets smaller text instead of a second page. If one still does not fit, a page names the person
  and the other badges download without it. For other template text, use the class `confcheckin-oneline`.
- **Crop marks only on blank badge stock.** *Print all badges (one PDF)* now comes at the cut size, without crop
  marks.

See `changelog.md` for the full development history.
