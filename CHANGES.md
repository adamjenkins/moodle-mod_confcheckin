# Changes

## v0.1.6

Security and robustness fixes from a pre-submission review. No new features and no database
change.

- In separate groups, a staff member without "Access all groups" can now scan in, download
  badges for and toggle check-in for only the ticket holders in their own groups. Before, the
  QR scanner and the badge downloads reached every holder in the activity.
- Images in badge, ticket, receipt and certificate templates are loaded only from this site or
  from the hosts listed in the new *Template image hosts* setting (empty by default). Before, the
  server fetched an image from any address a template named.
- Backups now keep a ticket type's "show the availability dates" choice. Before, a restore or
  course copy showed dates the organiser had chosen to hide.
- Restoring a backup cleans ticket type names, marker text and template HTML the same way the
  forms do.
- "Shrink this image" refuses, with a message, an image with more than 40 megapixels instead of
  running out of memory.
- After shrinking or replacing a marker image, the ticket type list shows the new image at once
  instead of the browser's cached copy.
- The "Download all" links can no longer be started from a link on another site.
- The scan check-in capability is marked as touching personal data on the role pages.

See `changelog.md` for the full development history.
