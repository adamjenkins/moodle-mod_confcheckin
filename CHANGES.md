# Changes

## v0.3.0

- **The QR code comes first.** A ticket holder who opens the activity sees their QR code at the top of the page,
  right after the description. It is the same code as on their badge.
- **Receipts print what was paid.** A receipt used to print the ticket type's price of the day it was made, so
  changing a price also changed the receipts of tickets already sold. The amount is now stored when a ticket is
  bought, from Moodle's payment record, including any surcharge. The upgrade fills in tickets already sold where
  one payment clearly fits. For the rest, the receipt prints the current price as before, and the ticket type form
  warns you before you change it.
- **Correct a receipt.** On the new *Receipt amounts* page a manager can change the amount on a receipt. The log
  keeps the old and the new amount. New capability: `mod/confcheckin:overridereceipt`, for managers by default.
- **Export and import templates.** *Export all templates* saves the badge, ticket, receipt and certificate
  templates, with pictures and page settings, as one file. *Import templates* reads it in another activity, on this
  site or another, and asks which ticket type is which.
- **Web services** to read, save and preview templates, and to list ticket types. They do nothing until an
  administrator adds them to a web service.
- **Fixed:** *Save changes* on the templates page stayed greyed out when a template had pictures in it.
- **Fixed:** restoring a backup removed sizes in millimetres from templates, which broke badge layouts.
- **Fixed:** QR codes failed on servers running PHP 8.4 with the JIT setting 1235.
- **Security:** HTML in a crafted course backup could get past the cleaning of templates, and a ticket's origin was
  restored unchecked. Both could put script on a page. Update if you restore backups from people you do not trust.

See `changelog.md` for the full development history.
