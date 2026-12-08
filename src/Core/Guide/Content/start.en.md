# First steps

Sign in, find your applications, switch companies and understand the logic shared by all screens.

## Sign in

Open the address your administrator gave you, then enter your email and password.

- **Forgot password?** Click the link below the form. You receive an email with a link that is valid for one hour.
- **Sign-in blocked:** after 5 failed attempts, sign-in is blocked for 15 minutes.
- **"This account is disabled":** ask the administrator to reactivate your account.

Change your password from your profile, at the top right, with [Change my password](/account/password). A passphrase of at least 8 characters works well, for example "Lagune-Plateau-2026!".

## Home

[Home](/) shows the **applications** your rights give you access to: Customers, Opportunities, Invoices, Employees, Payroll… An application your rights do not open is not shown.

- **Favorites:** the star on a tile keeps it at the top of Home.
- **Go to… (Ctrl K):** opens any screen when you type a few letters of its name.
- **Language and theme:** the language icon switches between French and English; the moon turns on the dark theme.
- **Getting started:** the book icon in the top bar opens the guide for the module on screen; the "Getting started" link on the home page opens this guide.

## Several companies

If you work for several companies or branches, choose the active company with the selector at the top right. Each company has its own customers, accounting, stock and staff: nothing is mixed. Amounts are always in the currency of the active company.

## How screens work

All modules follow the same logic:

| Screen | What you do there |
|---|---|
| **List** | Search, filter, sort by column, export (CSV), select several rows. |
| **Record** | Read a record and its lines, and run the **actions** allowed in its current state (Confirm, Post, Approve…). |
| **Kanban** | Drag cards from one column to another, for example an opportunity from one stage to the next. |
| **Calendar** | See absences or activities over time. |
| **Dashboard** | Key figures and charts for the module. |

Below each record, the **activity feed** keeps its history: who created it, which fields changed (before → after), the team's internal **notes** (mention a colleague with “@”: they are told in Discuss; attach files) and planned **activities** (call, meeting, email, to-do, deadline) with their date and the person in charge. The calendar icon in the top bar opens **My activities**: overdue, today, upcoming, across all records; the badge counts those that need your attention.

An action that makes no sense in the document's state is not offered: you cannot deliver an order that has not been shipped. A validated document (posted invoice, journal entry, payroll run) can no longer be changed: you correct it with a reversing document, a credit note or a reversal entry. This is an accounting requirement.

## Try it with the demo company

The administrator can load a complete fictitious company with the command `bin/console erpagile:demo:load --users`. It is called "Démo — Lagune Équipement SARL", distributes office equipment in Abidjan and contains:

- 6 products in stock, 2 suppliers and 5 customers;
- sales orders at every stage, from "confirmed" to "paid";
- invoices, some of which are still unpaid;
- 6 employees, three months of validated payroll, one paid leave, one dismissed employee with a final settlement;
- an ongoing project with its tasks and hours.

With `--users`, two accounts are created: an HR manager and a sales representative. Their passwords are shown only once, at the end of the load. All data is fictitious and does not affect real companies.

Each module guide starts with a walkthrough in this company: choose it in the company selector, then follow the steps.

## Module guides

- [Administration](/admin/guide): users, rights, companies, applications, audit.
- [CRM and sales](/crm/guide): customers, pipeline, quotes, sales orders.
- [Purchasing](/purchase/guide): suppliers, orders, receipts.
- [Inventory](/inventory/guide): stock, movements, warehouses.
- [Accounting](/accounting/guide): invoices, payments, reconciliation, reports, closing.
- [Human resources](/hr/guide): employees, leave, expense reports, recruitment.
- [Payroll](/payroll/guide): pay profiles, payroll runs, simulation, paid leave, departures, statutory returns.
- [Projects](/project/guide): projects, tasks, timesheets.
- [Hotel](/hotel/guide): room planning, reservations, check-in and check-out, folio, housekeeping.
- [Cash register](/pos/guide): cash sessions, payments, receipts, Z reports and posting of the day's sales.
- [Restaurant](/restaurant/guide): floor plan, order taking, kitchen display, bills, charging to the room, table bookings.

## Frequently asked questions

**A button you expect does not appear.**
Either the action makes no sense in the document's state, or your rights do not cover it. Posting, approving, validating or deleting require the module's Admin level, or a fine-grained right granted by the administrator.

**"Access denied: your rights do not cover this page".**
Ask your administrator for the required level on the module.

**A "Free trial" banner appears in a module.**
Inventory, Purchasing, Projects, the Cash register and administration are free. Human resources, CRM and Accounting are **freemium**: their core stays free and only a few apps (marked "Premium") need a subscription. Payroll, Hotel and Restaurant are **Premium**: the whole module needs one. Every paid module can be fully tried for 30 days from its installation; after that, without a subscription, the paid part becomes read-only: your data can still be viewed and exported. In [Applications](/admin/apps), the administrator clicks **Subscribe**, pays online, then comes back to the ERP: the license activates by itself.

**I made a mistake on a validated document.**
Enter the reversing document (credit note, reversal entry), then the correct document.
