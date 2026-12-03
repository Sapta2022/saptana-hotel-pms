# Build phases and status

| Phase | Scope | Status |
|---|---|---|
| 1 | Public booking site, back office, reservations, room chart, staff app (PWA) | Done, tested |
| 2 | Payments (Razorpay live API + demo mode), email + WhatsApp (log + wa.me link), GST invoices, CSV export | Done, tested |
| 3 | Check-in/out, ID capture, Form C sheet + 24h clock, guest database, walk-ins, room change, date change, activity log | Done, tested |
| 4 | Folio (extra charges, void with reason), split bills with one GST invoice per bill, company credit accounts with limits and statements, cash shifts with count and difference, night audit with day lock, reports with CSV | Done, tested |
| 5 | Housekeeping board (auto tasks on checkout and room moves, checklists, inspection, stay-over plan), maintenance tickets (block a room, photos), lost and found, staff-app panels | Done, tested |
| 6 | Restaurant and room-service orders (KOT, kitchen screen, sold-out toggles, charge to room or pay at table, printable bill), minibar/laundry/spa/transport room charges, menu and price lists | Done, tested |
| 7 | Roster, leave, attendance with location check, payroll CSV | Done, tested |
| 8 | Rate plans (member, corporate, non-refundable, meals), packages, rate calendar, group blocks (hold, pickup, release, convert), iCal import and export, channel-manager link (demo mode, custom HTTP, booking webhook, sync log) | Done, tested |
| 9 | Chain dashboard, add-hotel setup, subscriptions and plan limits (bookkeeping only), subscription invoices, Tally XML/CSV export, go-live checklist, cross-hotel isolation tests | Done, tested (Tally not tried on live Tally) |
| 10 | Departments (Front Office, Housekeeping, Restaurant, Kitchen, Laundry, Maintenance, Accounts, HR, Store, Management) with any number of users each and a department head; a workspace home per department; Laundry (guest, outside customer, hotel linen); Store and stock with movement history; suppliers and purchase orders; stock requests from departments; expenses; Hotels page to add and manage several hotels; users with access to more than one hotel | Done, tested |
| 11 | Banquets and events (halls, enquiry > tentative > confirmed > completed, clash check, quotation, advances and refunds, GST tax invoice); Spa (treatments, therapist schedule, in-house guest charged to the room or outside customer paid at the counter); Supplier payments (bills, part and advance payments, ledger, ageing, statement); Recipe costing (cost per portion, food cost %, cook a batch to take stock out); PDF documents (guest invoice, banquet quote and invoice, supplier statement, purchase order); Spa and Banquet departments | Done, tested |

Live keys needed only for: WhatsApp, a real channel manager, Razorpay live, phone push.
Those are built as demo/log modes with the admin screens in place.

Deploy steps and the full list of limits: `docs/DEPLOY.md`.
