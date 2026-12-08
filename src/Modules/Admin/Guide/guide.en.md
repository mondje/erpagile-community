# Administration — getting started

Create accounts, set rights, configure companies, install applications and review the audit log. This module is for administrators only.

## What the module contains

| Menu | Screen |
|---|---|
| Organization | [Companies](/admin/companies), [Applications](/admin/apps), [Data import](/admin/import) |
| Access | [Users](/admin/users), [Audit log](/admin/audit) |
| Server | [Connect a device](/admin/devices), [Maintenance](/admin/maintenance) |

## Walkthrough with the demo company

If the demo was loaded with `--users`, two accounts already exist. They show the two ways to grant rights.

1. Open [Users](/admin/users) and look for **Aïcha Koné** (Responsable RH).
2. On her record, click **Access rights**. She has the **Read** level on Human resources and on Payroll: she can view everything, but cannot create or change anything.
3. Open **Fine-grained rights** on the Human resources row. "Approve" is checked for leave requests and for expense reports: it is the only write action she can perform. The grayed-out chips are the ones her level already covers.
4. Go back to the list and open **Ibrahim Traoré** (Commercial). He has the **Write** level on CRM and **Read** on Inventory: he creates his quotes and orders, and views stock without being able to change it.
5. Open the [Audit log](/admin/audit): every record the demo created is listed, with its author and date.

To see the application through Aïcha's eyes, sign in with her email and the password shown during the load. The [Human resources](/hr/guide) guide continues the walkthrough with her.

## Create a user

1. [Users](/admin/users) › **New user**.
2. Enter the identity, email, username and initial password. Leave **Active account** checked.
3. Choose the **profile**:
   - **Administrator**: full access to all modules and all companies; nothing else to set;
   - **User**: has access to nothing until you grant rights.
4. Save, then click **Access rights**.

The user changes the password at first sign-in, from the profile. An account that leaves the company is **disabled** (uncheck "Active account") rather than deleted: its history stays readable in the audit log.

## Set access rights

The **Access rights** screen is set in three steps.

**1. One level per module.**

| Level | Allows |
|---|---|
| None | The module does not appear. |
| Read | View and export. |
| Write | Read, plus create and edit. |
| Admin | Write, plus delete, validate, post, approve, configure. |

**2. Authorized companies.** The user only sees data from the checked companies. The user signs in to the **default** company.

**3. Fine-grained rights (optional).** They grant a specific action without raising the whole level, for example "Approve leave requests" for a manager with read access, or "Post invoices" for an accountant with write access. They require at least read access on the module. **Roles** group several fine-grained rights under one name.

Security rules:

- no one changes their own rights;
- a non-administrator cannot change an administrator's rights;
- you can never grant a right you do not have yourself.

## Configure a company

[Companies](/admin/companies) › open the company or create one.

- **Country and currency:** the country determines what the company receives when it is created. This includes the chart of accounts (SYSCOHADA for the OHADA area, PCG for France), taxes, printed legal notices (RCCM, NCC, NINEA, SIRET…) and the payroll scheme. The currency is the country's currency.
- **Legal notices and bank details:** they are printed on invoices, quotes and payslips.
- **Logo:** PNG or JPEG, 2 MB max, printed at the top of all PDFs.

Choose the country when you create the company: it sets the chart of accounts and payroll.

## Install an application

[Applications](/admin/apps) lists the available modules. **Install** adds the module's screens; the modules it depends on are installed first, and the message names them. **Update** applies a new version. **Uninstall** removes the screens without deleting the data; this is refused for a core module or for a module another one requires.

## Bring in your data from Excel

[Data import](/admin/import) brings in existing data from a spreadsheet (Excel .xlsx or CSV, at most 5,000 rows) into any screen you can write to.

1. Choose what you import: customers, items, suppliers, employees, chart of accounts… ("To get started" gathers the usual ones). **Download the template** gives a file with the right columns.
2. Drop the file. Columns are matched to fields from their titles ("Company name" → Name, "E-mail" → Email); adjust if needed, or give the **same value for every row** (the "AN" journal, a date…).
3. **Check** validates every row like an on-screen entry, without saving anything: each error gives the row, the column and the reason, and can be downloaded as a file.
4. **Import** is only possible once everything checks out: everything is saved, or nothing.

- A relation (the customer of an invoice, the account of an entry) is given by its name, code or reference.
- **Update when… already exists** re-imports a corrected file without duplicates.
- A document with lines (entry, invoice, stock count): file rows with the same number make up one document. For **opening balances**, import the entries ("AN" journal, first day's date) and choose "Validate journal entry" after the import; for **starting stock**, a physical stock count with its lines.

## Link phones and computers

[Connect a device](/admin/devices) shows a QR code:

- read with a phone camera, it opens ERP Agile in the browser; "Add to Home screen" turns it into an app that opens even without network;
- read with the ERP Agile app (desktop or mobile), it links the app to the server.

Pick a user to have their email already filled in. Check the suggested address: it is the one devices must reach (the server's domain name, preferably over HTTPS). **Print** puts the QR code on a page to display at the office.

## Maintain the server

[Maintenance](/admin/maintenance) (administrators) replaces command lines:

1. **Update ERP Agile**: backup, new version, restart, database upgrade; a few minutes of downtime.
2. **Upgrade the database**: core and module migrations, updated modules and their screens, after new code arrives.
3. **Synchronise modules**, **Migrate a module**, **Replay screens and menus**: one module, or all.
4. **Back up now**: backups are downloaded from the same page, to keep them off the server.
5. **Load the demo**: a complete fictitious company, next to yours, to explore or train.

One operation at a time. It goes on if you leave the page; its log shows step by step, and every run is recorded in the audit log.

## The audit log

The [Audit log](/admin/audit) (Admin level) records:

- who created, changed or deleted what, and when; for a change, the value before and after for each field;
- sign-ins, successful and failed, with the IP address;
- backups and restores.

It cannot be changed. Passwords are masked.

## Good to know

- **Backup:** it runs on the server (`bin/console erpagile:backup`). The full procedure is described in `docs/SAUVEGARDE.md`.
- **A user cannot see a module:** check the user's level on that module, then check that the active company is one of the user's authorized companies.
