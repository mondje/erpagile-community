# Cash register — getting started

Take payments at the counter, the bar or the restaurant: opening and closing the register, payments by method, refunds, cash movements, receipts and Z reports, posting the day's sales.

## What the module contains

| Menu | Screens |
|---|---|
| Dashboard | [Register key figures](/pos/dashboard) |
| Sessions | [Open sessions](/pos/sessions?open=true), [My sessions](/pos/sessions?mine=true), [To post](/pos/sessions?status=closed), [All sessions](/pos/sessions) |
| Payments | [Today's payments](/pos/payments?today=true), [Refunds](/pos/payments?kind=refund), [All payments](/pos/payments) |
| Configuration | [Registers](/pos/registers) |

## Walkthrough with the demo company

1. Open [Registers](/pos/registers): the **Main register** was created at installation; the **Restaurant** and the **Pool bar** (Bar de la piscine) have their own. Each carries its usual opening float and the texts of its receipts.
2. Open [Open sessions](/pos/sessions?open=true), then the restaurant session: today's payments, totals by method (cash, card, mobile money) and the **Cash drawer** with the expected cash. Download the **Register report (X / Z)**: during the day, it is an X report.
3. In **Cash movements**, add a **Cash out** of 20,000 for a bank deposit: the expected cash drops by the same amount.
4. Click **Close the register** and enter the counted cash: the difference is shown, the report becomes a Z report.
5. Open [To post](/pos/sessions?status=closed), then the closed session, and click **Post**: sales, VAT and the difference are written to the cash journal.
6. Open the [dashboard](/pos/dashboard): today's sales, average ticket, sales by hour, by payment method and by activity.

## Day to day

### Opening the register

[All sessions](/pos/sessions) › **Open a session**: choose the register and count the float placed in the drawer (left empty, the register's usual float is used). A register has only one open session at a time; the cashier is whoever opens it.

### Taking payments

The restaurant (and soon ticketing) takes payments directly in the open session. For a sale that comes from no module, [All payments](/pos/payments) › **Counter sale**: label, amount incl. VAT, method, and for cash the amount tendered by the customer — the change is calculated. Each payment gets a receipt number and prints on a 58 or 80 mm roll.

A recorded payment cannot be changed or deleted: it is **refunded**, in full or in part, in the open session. Refunding is a separate right, kept for supervisors.

### Closing the register

**Close the register** asks for the counted cash, float included. The expected amount (float + net cash + cash in − cash out and expenses) is frozen, the difference is recorded and printed on the Z report. A session closed by mistake can be reopened as long as it has not been posted.

## Good to know

- **Accounting:** posting requires the Accounting module and a cash journal. Cash goes to the cash account, card, mobile money, cheque and transfer to the bank account, net sales and output VAT are credited, the difference goes to miscellaneous expenses or income.
- **Rights:** opening and closing a register requires write access to the module; reopening a session (`manage_cash_sessions`), posting (`post_cash_sessions`) and refunding (`approve_refunds`) are Administration-level rights.
- **Receipts:** the header shows the company address and identifiers unless the register has its own header; the footer is the register's.
