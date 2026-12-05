# Changes

## v0.1.7

Every table is sortable, and the activity's name is in sentence case. No database change.

- Click any column header to sort a table by that column; click it again for the other
  direction. This works on the check-in report, ticket types, promo codes, orphaned tickets,
  "My tickets" on the purchase page, and the list of activities. Each user's choice is kept
  for their next visit, and "Reset table preferences" returns to the page's usual order.
- The ticket types keep their own order (their "Sort order" setting) until a header is
  clicked, and sorting never changes that setting.
- Columns of buttons, links and images (check in, edit, delete, revoke, downloads, the badge
  marker) are not sortable.
- The check-in report's sort now survives a reload and a check-in or remove-check-in.
- The privacy export lists each user's table sorting, and uninstalling the plugin removes it.
- The activity is now called "Conference check-in" (plural "Conference check-ins"), in
  sentence case like Moodle's own activity names. The other Conference Tools activities are
  named the same way: Conference submissions, Conference program, Conference scheduler.
- The ticket type "Visible" switch and the purchase page's promo code box use Bootstrap 5
  classes; the old Bootstrap 4 class names are gone.

See `changelog.md` for the full development history.
