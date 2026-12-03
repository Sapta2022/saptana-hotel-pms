# Hotels, departments and who sees what

## One hotel or many

* **One hotel:** nothing to set up. The owner sees "My hotel" in the sidebar. No switcher, no group screens.
* **Several hotels:** owner > Hotels > **Add a hotel** (name, manager, optional sample rooms). Each hotel gets its own
  rooms, rates, departments, staff, stock, orders and bills. A hotel switcher appears at the top and
  "All hotels" compares occupancy and revenue. Staff only ever see the hotel they belong to.
* A group manager or accountant who covers several hotels: owner > Departments & logins > Edit user >
  tick the extra hotels.

## Departments

Every hotel starts with ten departments. Each hands its users one access profile:

| Department | What its users can open |
|---|---|
| Management | Everything except the Hotels (owner-only) screens |
| Front Office | Reservations, room chart, guests, billing, night audit, messages, laundry orders |
| Housekeeping | Housekeeping board, room chart, lost and found, maintenance reports, laundry view, stock requests |
| Restaurant & Bar (waiters) | Table and room-service orders, bills, kitchen screen, menu availability, stock requests |
| Kitchen | Kitchen order screen, menu availability, stock requests |
| Laundry | Laundry orders, price list, stock requests |
| Maintenance | Repair tickets, stock requests |
| Accounts | Billing, cash shifts, night audit, reports, Tally, expenses, payroll, stock view |
| HR & Admin | Staff records, roster, attendance, leave, payroll, departments and logins |
| Store & Purchase | Stock, suppliers, purchase orders, issuing items to departments, supplier payments, recipe costing |
| Spa & Wellness | Day schedule by therapist, bookings, treatment price list, charge to room or counter payment |
| Banquets & Events | Hall calendar, enquiries and bookings, quotations, advances, event invoices |

Add a department of your own (Security, Transport, Gym) from Departments & logins and pick the profile its users get.

**Adding people:** Departments & logins > the department > Add user. Any number of users per department.
Mark one as **department head** and they can add and edit their own team (and only their own).
Only the owner and managers can create manager logins. Move a person to another department and their access changes.

## Workspaces

On sign-in every department lands on its own workspace: its numbers, its work queue, its shortcuts and its own
colour. The owner and managers can open any department's workspace from "Departments at a glance" on the dashboard.

## Store, purchase and requests

Items live in Stock with a minimum level. Receive goods through a **purchase order** (stock goes up once, when you press
"Goods received"). Any department asks the store from **Stock requests**; the store issues them, stock goes down and the
movement is charged to the requesting department. Every change keeps a history line with who and why.

## Laundry

Three kinds: in-house guest (charge to the room bill or take payment at the counter), outside customer, and the hotel's own
linen (no charge, just counts). Prices come from the laundry price list; express adds a percentage (config `laundry_express_percent`).

## Banquets and events (Phase 11)

An event moves **enquiry > tentative (hall held) > confirmed > completed**. Only tentative and confirmed events hold a hall,
and the system refuses a second one that overlaps in time (back-to-back is fine). The quote is hall rent plus plates
x per-plate rate plus extras, each with its own GST (defaults 18%). Receive advances before the event and the balance after;
refunds are recorded as refunds. Issue the **GST tax invoice** once the event is confirmed or done: it gets the next
BQ/year/number and the prices freeze. Quotation and invoice both download as PDF.

## Spa

Add treatments and prices (Spa treatments), give therapists the Spa login, and book from the schedule. A therapist cannot be
double-booked. A booking for an in-house guest must be linked to a checked-in room and can go on the room bill; an outside
customer pays at the counter. A booking is charged before it can be marked completed. A therapist who is not the spa head sees only their own bookings.

## Supplier payments

Record the supplier's bill (against a received purchase order if you like); the due date comes from the supplier's credit days.
Pay a specific bill, or just enter an amount and it clears the oldest bills first, with any extra kept as paid on account.
Every payment is also an expense (category Supplier payments). Each supplier has a ledger with a running balance and a PDF
statement, and the Supplier payments page shows what is overdue by age (1-30, 31-60, 60+ days).

## Recipe costing

For each menu item list the stock ingredients for the whole recipe, the number of portions it makes, and a waste %. Cost per
portion uses the latest purchase cost of each ingredient; food cost % is cost divided by menu price. "Cook a batch" takes
the ingredients out of stock (charged to the kitchen) and refuses if anything is short, taking nothing.
