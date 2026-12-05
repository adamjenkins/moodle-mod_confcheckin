# Changes

## v0.1.5

- A person can hold several ticket types at once, for example a Conference ticket and a Banquet
  ticket, whichever way each was issued (purchase, free, promo code or automatic).
- Each ticket type can have a badge marker: a short text code and/or a small image (PNG, JPEG or
  GIF, printed about 12 mm high).
- Each ticket type has its own template placeholder, `ticket_symbol_` followed by the ticket
  type's id, which prints that type's marker on the PDF of someone who holds that type and
  nothing for anyone else. The placeholders are listed on the templates page.
- Each person gets one badge, printed from their ticket whose type comes first in the display
  order, carrying the markers of their other tickets. "Download all badges" now gives one badge
  per person instead of one per ticket.
- A marker image over 100 KB is still saved, but saving it shows a warning that it will make
  every badge and the badge export huge and slow, and the ticket type list flags it until a
  smaller image replaces it. Both offer an optional "Shrink this image" button: after a confirm,
  it replaces the image with a copy about 200 px high in the same format (the original is not
  kept). Nothing is shrunk unless the organiser chooses it.
- Backups of the activity include each ticket type's marker text and image, and a user's data
  export names the ticket types they hold.

See `changelog.md` for the full development history.
