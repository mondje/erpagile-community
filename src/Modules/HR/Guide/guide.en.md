# Human resources — getting started

Keep a record for each employee, manage leave and expense reports, track attendance and recruit.

## What the module contains

| Menu | Screens |
|---|---|
| Dashboard | [HR dashboard](/hr/dashboard) |
| Employees | [All employees](/hr/employees), [Directory](/hr/employees/cards), [Org chart](/hr/employees/orgchart), [By status](/hr/employees/kanban), [Departments](/hr/departments) |
| Leave | [Leave requests](/hr/leaves), [Request tracking](/hr/leaves/kanban), [Absence calendar](/hr/leaves/calendar) |
| Recruitment | [Vacancies](/hr/jobs), [Application pipeline](/hr/applicants/kanban), [All applications](/hr/applicants) |
| Tracking | [Attendance](/hr/attendances), [Expense reports](/hr/expenses) |
| Configuration | [Absence types](/hr/leave-types) |

Payroll also uses the HR record: the employee, their hire date (for seniority), their leaving date and their approved leave are carried over to their payslips.

## Walkthrough with the demo company

This walkthrough uses the account of the HR manager, **Aïcha Koné**, created by the demo with `--users`. She has **Read** access to HR and Payroll, with a single write right: **Approve** leave and expense reports.

1. Sign in with her email and the password shown when the demo was loaded. The home page shows only the HR and Payroll apps: her rights open nothing else.
2. Open [All employees](/hr/employees): six employees, from the managing director to the technician on a fixed-term contract. Open the record of **Moussa Ouattara**: his **Contract end** is the last day of last month, the date of his dismissal.
3. Open the [Org chart](/hr/employees/orgchart): **Koffi N'Dri**, managing director, at the top; under him the accountant, the salesman, the storekeeper and the technician. The delivery driver, who left last month, is no longer shown. The [Directory](/hr/employees/cards) shows the same employees as cards, with their department and contact details.
4. Open [Request tracking](/hr/leaves/kanban). Ibrahim Traoré's request (« Événement familial ») is **To approve**.
5. Open it and click **Approve**. It moves to "Approved". Aïcha can neither edit nor delete it: her fine-grained right covers approval only.
6. Open the [Absence calendar](/hr/leaves/calendar): Yves Gnagne's leave last month, Adjoua Brou's leave in three weeks, and Ibrahim's leave that you just approved.

Yves Gnagne's leave was paid on his payslip for last month: the [Payroll](/payroll/guide) guide shows how.

## Day to day

### The employee record

[All employees](/hr/employees) › **New employee**:

- **Identity and contact details**, employee number, department and manager;
- **Contract & pay**: contract type (Permanent, Fixed-term…), hire date, job position, indicative gross monthly salary;
- **Contract end**: fill it in when the employee leaves; payroll takes it into account in the month of leaving (final settlement);
- **User account**: links the employee to their sign-in account, so they can enter their own requests.

Add a **photo** (PNG or JPEG) in the Identity section: it shows in the list, on the record, in the directory and in the org chart.

### Org chart

The [Org chart](/hr/employees/orgchart) is built from each employee's **manager**. An employee without a manager is attached to the **head of their department** (the employee linked to the user account in charge of the department), otherwise they appear at the top. Filter by department; click a person to open their record, click the counter to fold their team.

The [By status](/hr/employees/kanban) view sorts employees into "Active", "On leave", "Suspended" and "Left".

### Leave

1. The employee (or HR) creates the request: [Leave requests](/hr/leaves) › **New leave request**; absence type, dates, half day if any, reason. The number of working days is calculated.
2. **Submit**: the request moves to "To approve".
3. The manager clicks **Approve** or **Reject**.
4. A request is canceled with **Cancel request**, even after approval. A refused or canceled request can be **Reset to draft** to be corrected.

The [absence types](/hr/leave-types) set, for each type, the annual entitlement, whether it is **Paid**, whether it is **Deducted from annual balance** and whether it **Requires approval**. Only approved leave that is paid and deducted is paid as leave pay on the payslip.

### Expense reports

[Expense reports](/hr/expenses) › **New expense report**: subject, expense date, category and amount. Then **Submit**, **Approve** or **Reject**, then **Mark as reimbursed** once paid.

### Attendance

[Attendance](/hr/attendances) › **New attendance record**: check-in and check-out for each day; the hours are calculated.

### Recruiting

1. [Vacancies](/hr/jobs) › **New job position**: title, department, contract type, number of openings, required profile.
2. Enter each **application** and move it along the [pipeline](/hr/applicants/kanban): New → Screening → Interview → Offer.
3. **Hire** creates the employee record from the application (name, contact details, job position, department, salary expectations). **Reject application** closes it.

## Good to know

- **Approve without opening everything:** give a manager Read access to HR plus the fine-grained right "Approve" on leave requests, as for Aïcha (see the [Administration](/admin/guide) guide).
- **Leave balance:** the HR screen tracks the annual entitlement by absence type; the statutory paid leave counter, earned month by month, is kept by payroll.
