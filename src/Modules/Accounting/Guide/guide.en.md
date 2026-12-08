# Accounting — getting started

Invoice, collect, pay suppliers, reconcile, produce the reports and close the fiscal year. Journal entries are created automatically: you work on invoices and payments, and the accounting follows.

## What the module contains

| Menu | Screens |
|---|---|
| Dashboard | [Key figures](/accounting/dashboard) |
| Customers | [Customer invoices](/accounting/customer-invoices), [Customers](/crm/customers) |
| Suppliers | [Supplier bills](/accounting/supplier-bills), [Suppliers](/purchase/suppliers) |
| Cash | [Payments](/accounting/payments), [Bank reconciliation](/accounting/bank-reconciliation), [Bank statements](/accounting/bank-statements), [Bank accounts](/accounting/bank-accounts) |
| Accounting | [Journal entries](/accounting/entries), [Trial balance](/accounting/balance), [General ledger](/accounting/reports/general-ledger), [Reconciliation](/accounting/reconciliation), [Fiscal years and closing](/accounting/fiscal-years) |
| Financial statements | [Balance sheet](/accounting/reports/balance-sheet), [Income statement](/accounting/reports/income-statement), [VAT return](/accounting/reports/vat) |
| Configuration | [Chart of accounts](/accounting/accounts), [Journals](/accounting/journals), [Taxes](/accounting/taxes), [Exchange rate](/accounting/exchange-rates) |

The chart of accounts, journals and taxes are set up when the company is created, based on its country: SYSCOHADA for the OHADA area, PCG for France.

## Walkthrough with the demo company

**1. The dashboard.** Open the [dashboard](/accounting/dashboard): revenue, receipts for the month, amount left to collect, overdue invoices and top customers. Amounts are in CFA francs, the company's currency.

**2. Customer invoices.** Open [Customer invoices](/accounting/customer-invoices). The indicators at the top show the amount invoiced, the amount **Left to collect** and the number of overdue invoices. The "Formation des utilisateurs" invoice for Groupe Scolaire Les Palmiers, issued 40 days ago, is **overdue**: its due date is flagged.

**3. Post.** If you followed the [CRM and sales](/crm/guide) guide, the draft invoice for the Groupe Scolaire Les Palmiers order is waiting at the top of the list. Open it, review it, then click **Post**. It receives its final number and its journal entry is recorded: customer debited, sales and VAT credited. Open [Journal entries](/accounting/entries) to see it.

**4. Collect.** Open the Banque Atlantique Démo invoice for 2,714,000: it is the invoice of the Marcory branch order, and carries that order's reference. Then **Record a payment**: bank journal, full amount, transfer reference. The invoice changes to **Paid** and is **reconciled** automatically with its payment.

**5. Reconciliation.** Open [Reconciliation](/accounting/reconciliation) and choose the customer account. Unreconciled lines are the items still open, for example the Clinique des Deux Plateaux invoice, partly paid, with its down payment.

**6. The reports.** Open the [Trial balance](/accounting/balance), then the [Income statement](/accounting/reports/income-statement) and the [Balance sheet](/accounting/reports/balance-sheet): sales, purchases, payroll for the last three months and the paid leave provision are already there. The checks shown (assets = liabilities, profit = income − expenses) must be green. The [VAT return](/accounting/reports/vat) compares output VAT and input VAT for the period.

## Day to day

### Invoicing a customer

An invoice is created in one of two ways:

- from a sales order, with **Create invoice** (see the [CRM and sales](/crm/guide) guide);
- directly, for a service: [Customer invoices](/accounting/customer-invoices) › **New customer invoice**.

The cycle is as follows:

1. **Draft**: the invoice can be edited freely.
2. **Post**: it is numbered, its journal entry is recorded, and it can no longer be edited.
3. **Send by email**: it goes to the customer with its PDF attached; the date and recipient are kept on the record.
4. **Record a payment**, once or several times: partial payments are accepted. The invoice changes to **Paid** when the amount due is zero.

**Remind the customer**: an overdue, unpaid invoice (filter **Due date › Overdue** of [customer invoices](/accounting/customer-invoices?overdue=true), or the "Overdue invoices" tile of the dashboard) is reminded by email, PDF attached: the message recalls the passed due date and the balance due. You can enter another address and add a message; the number of reminders and the date of the last one stay on the record.

A draft can be set to **Cancel**. A posted invoice cannot be canceled or deleted: you issue a **credit note**. Create a **New customer invoice** of type "Customer credit note", with the lines to cancel, then post it.

### Recurring invoices

For anything billed at regular intervals (managed IT, maintenance, rental, subscription, fees), create a contract in [Recurring invoices](/accounting/recurring-invoices) › **New contract**: the customer, the **frequency** (monthly, quarterly, half-yearly, yearly, "every 2 months"…), the date of the **first invoice**, an end date if the contract has one, and the **lines** billed on each due date. Later due dates fall on the same day of the month (a contract starting on the 31st is billed on the last day of shorter months).

Click **Activate**. Every morning, the "Recurring invoices" scheduled task creates the invoice for each due date reached, **posts** it and, if you ticked it, **emails** it to the customer with its PDF. The contract notes and the period covered are printed on the invoice, along with the contract reference. A due date is never billed twice, and a contract resumed late catches up on past due dates.

In the demo company, the "Infogérance du parc informatique" contract of Cabinet Kouassi & Associés has already issued its monthly invoices: the contract record lists them under **Issued invoices**. **Invoice now** issues the next due date straight away, in advance. The Mairie de Cocody's "Location de photocopieurs" starts soon; "Hébergement du site web" is waiting to be activated. **Pause** stops invoices without losing the contract; **End** closes it. If an invoice could not be posted or sent (a customer without an email address, for example), the reason shows under **Last issue**.

### Certified electronic invoices (Côte d'Ivoire)

When the company's country requires invoice certification (standardised electronic invoice, FNE), open [Electronic invoicing](/accounting/einvoice-settings): enter the API key from your company space on the tax administration's platform, your point of sale and establishment, then tick **Certify customer invoices**. The test address is prefilled; replace it with the production address the tax administration gives you once your specimens are approved.

Each posted customer invoice is then sent to the platform: it receives its **certification number** and a **QR code**, printed on the PDF. A customer with a tax ID (customer record) is invoiced as B2B; an invoice in a foreign currency as B2F. If the platform refuses (customer phone missing, unknown VAT rate…), the invoice stays posted, the reason shows on the record and **Certify the invoice** sends it again once the issue is fixed. For a credit note, enter the original invoice number as reference.

### Supplier bills

Same cycle in [Supplier bills](/accounting/supplier-bills): enter the bill received with its reference, **Post** (supplier credited, purchases and input VAT debited), then **Record a payment** when you pay it. The due date follows the supplier's payment terms.

### Reconciliation

An invoice that is fully paid is reconciled **automatically** with its payments. For other cases, such as a down payment, a single payment covering several invoices, or an overpayment:

1. open [Reconciliation](/accounting/reconciliation), choose the account (customers, suppliers…) and, if needed, the partner;
2. select lines that balance: the screen shows the difference;
3. click **Reconcile**.

Each reconciliation receives a code (A, B… AA). It is undone with the icon next to its code. Deleting a payment undoes its reconciliation and reopens the invoice.

### The bank and bank reconciliation

1. [Bank accounts](/accounting/bank-accounts) › **New bank account**: name, bank or operator (Mobile Money included), number, and the bank journal, whose default account carries the book balance.
2. Each month, **New statement**: statement date; the opening balance takes the previous statement's closing balance.
3. [Bank reconciliation](/accounting/bank-reconciliation) › **Import the statement**: the file downloaded from the bank (OFX, CSV or Excel). Lines already imported are skipped, and each movement with a single entry of the same amount within a few days is matched at once.
4. For the other lines, tick the suggested entry or entries until nothing remains (a deposit of several cheques), then **Match**. What is missing in the books (fees, interest, unrecorded transfer) is recorded with **Record the entry** and its counterpart account; an irrelevant line is **set aside**.
5. When everything is matched and the difference is zero, **Close the statement**.

The screen without a chosen statement shows the cash position: book balance of each account, last statement balance, what is left to match.

### Miscellaneous entries

[Journal entries](/accounting/entries) › **New journal entry**: miscellaneous journal, date, label, debit and credit lines, then **Validate journal entry**. It must balance. Automatic entries (sales, purchases, payments, payroll) can be viewed here but not edited.

### Foreign currencies

An invoice can be issued in a currency other than the company's. First enter the rate in [Exchange rate](/accounting/exchange-rates): a rate applies until the next rate. Between the CFA franc and the euro, the fixed parity is applied automatically.

- The invoice is posted at the rate of its date. Without a rate, posting is refused and the message says so.
- On payment, the difference between the invoice rate and the rate of the day is recorded as an exchange gain or loss.

### Analytics and budgets

Analytics reads results from another angle than the chart of accounts: by project, branch or site.

1. Create a **plan** ([Analytic plans](/accounting/analytic-plans)), for example “Activities”, then its **analytic accounts** ([Analytic accounts](/accounting/analytic-accounts)): the demo company has EQUIP (equipment sales) and SERV (services and maintenance).
2. On each invoice line (or miscellaneous entry line), choose the analytic account in the **Analytic** column. When posted, it follows the line's income or expense — never the customer, the supplier or VAT.
3. The [Analytic result](/accounting/reports/analytic) gives, for the chosen period, income, expenses and margin of each analytic account; a check shows the share left unallocated.
4. A [Budget](/accounting/budgets) sets planned amounts per general account, for the whole company or for one analytic account. [Budgets: planned and actual](/accounting/reports/budgets) compares with actuals since the budget started and flags expenses over budget.

### The reports

| Report | What it is for |
|---|---|
| [Trial balance](/accounting/balance) | Totals and balances of each account over a period; can be exported. |
| [General ledger](/accounting/reports/general-ledger) | The detail of an account's entries, with its opening balance. |
| [Balance sheet](/accounting/reports/balance-sheet), [Income statement](/accounting/reports/income-statement) | Presented according to the country's framework, with the previous fiscal year for comparison. |
| [VAT return](/accounting/reports/vat) | Output and input VAT for the period, matched against the accounts. |

All of them can be printed as PDF.

## Year-end

Open [Fiscal years and closing](/accounting/fiscal-years).

- **Lock until**: no entry is accepted up to this date. Use it for periods already filed (the month's VAT, for example).
- **Close fiscal year**, after its last day, once all drafts are posted or deleted. Expense and income accounts are cleared to the result (profit or loss), and the **opening entries** open the next fiscal year, customer by customer and supplier by supplier for reconcilable accounts.

Closing is **final**. Do it with your accountant, after a backup. These two actions require the Admin level or the "Manage" fine-grained right on fiscal years.

## Good to know

- **An invoice cannot be posted:** the message gives the reason: invoice without lines, locked period, closed fiscal year, missing exchange rate, account missing from the chart.
- **Rights:** entering drafts requires Write access; posting, validating a journal entry and closing require the Admin level, or the matching fine-grained right ("Post" on invoices, for example).
- **Chart of accounts:** add your sub-accounts in [Chart of accounts](/accounting/accounts); do not delete an account that already has entries.
