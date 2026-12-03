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
| Store & Purchase | Stock, suppliers, purchase orders, issuing items to departments |

Add a department of your own (Spa, Banquets, Security) from Departments & logins and pick the profile its users get.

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
