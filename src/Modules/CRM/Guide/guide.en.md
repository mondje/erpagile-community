# CRM and sales — getting started

Track customers and open deals, then sell: from quote to order, from shipment to invoice.

## What the module contains

| Menu | Screens |
|---|---|
| Dashboard | [CRM key figures](/crm/dashboard) |
| Pipeline | [All opportunities](/crm/opportunities), [By stage (Kanban)](/crm/opportunities/kanban), [Leads](/crm/leads), [Activities](/crm/activities) |
| Customers | [Customers](/crm/customers), [Contacts](/crm/contacts), [Interactions](/crm/interactions) |
| Sales | [Quote](/crm/quotes), [Orders](/crm/sales-orders) |
| Catalog | [Products](/crm/products), [Categories](/crm/product-categories) |
| Marketing | [Campaigns](/crm/campaigns), [Email templates](/crm/email-templates) |

## Walkthrough with the demo company

**1. The pipeline.** Open [By stage (Kanban)](/crm/opportunities/kanban). Five deals are spread from "Prospecting" to "Won". The largest is the IT equipment renewal for Banque Atlantique Démo: 18.5 million at 60%. Drag the Clinique des Deux Plateaux card from "Negotiation" to "Won": the deal moves to the next stage.

**2. The dashboard.** The [dashboard](/crm/dashboard) shows the pipeline value and its **weighted** value: each deal counts for its amount multiplied by its probability. This is the most realistic sales forecast.

**3. A customer.** Open [Customers](/crm/customers) › **Cabinet Kouassi & Associés**. The record brings together its statistics (open and won opportunities, estimated value) and its exchanges: recent and upcoming interactions. Its contact person, Paul Kouassi, is in [Contacts](/crm/contacts).

**4. Orders at every stage.** Open [Orders](/crm/sales-orders). The five orders show the full cycle:

| Customer | State | Next action offered |
|---|---|---|
| Mairie de Cocody | confirmed | **Ship (stock issue)** |
| Groupe Scolaire Les Palmiers | shipped | **Deliver**, then **Create invoice** |
| Banque Atlantique Démo | invoiced | none: the invoice is waiting for payment in accounting |
| Clinique des Deux Plateaux | invoice partly paid | none: the balance is still to be collected |
| Cabinet Kouassi & Associés | invoice paid | none: the cycle is complete |

**5. Ship.** Open the Mairie de Cocody order and click **Ship (stock issue)**. The two computers and the two printers leave the warehouse; check this in [Stock levels](/inventory/stock). If a product were missing, nothing would leave and the message would name the product.

**6. Deliver, then invoice.** Open the Groupe Scolaire Les Palmiers order, click **Deliver**, then **Create invoice**. The draft invoice opens, with the customer, lines, discounts and VAT from the order. The [Accounting](/accounting/guide) guide explains how to post it and collect payment.

These actions affect stock and accounting: they require rights on Inventory and Accounting. The sales representative's demo account, read-only on Inventory and with no access to Accounting, is refused; perform them as an administrator.

## Day to day

### Customers and contacts

[Customers](/crm/customers) › **New customer**: a company or an individual, with contact details. Then add the customer's contact persons in [Contacts](/crm/contacts). Record each exchange (call, email, meeting) in [Interactions](/crm/interactions), and plan what remains to be done in [Activities](/crm/activities).

An interested contact who is not yet a customer is entered as a [lead](/crm/leads).

### Opportunities

An opportunity is a potential deal with a customer. It goes through the stages **Prospecting → Qualification → Proposal → Negotiation → Won** or **Lost**. Enter the estimated amount, the probability and the expected closing date. Move it forward by dragging its card in the Kanban. **My opportunities** shows only yours.

### From quote to invoice

1. **Quote** ([Quote](/crm/quotes) › **New quote**): enter the lines from the [catalog](/crm/products), download the **PDF**, then click **Send quote**. Depending on the customer's answer: **Accept** or **Reject**. A quote with no answer moves to **Mark as expired**.
2. **Sales order** ([Orders](/crm/sales-orders) › **New sales order**): customer, lines, discounts and VAT, then **Confirm**. The lines and header are then locked.
3. **Process** (optional): the order is being prepared.
4. **Ship (stock issue)**: the products leave the main warehouse, all at once.
5. **Deliver**: the customer has received the goods.
6. **Create invoice**: the draft invoice opens in accounting.

An order can be invoiced only once. If its invoice is cancelled, the order can be invoiced again. An order can be **cancelled** as long as it has not been shipped, then it can **Return to draft** to be corrected.

### The customer space (portal)

Each customer can follow their business with you online, without calling: their **quotes** (accepted or declined in one click), their **orders** and progress, their **invoices** with the balance due and PDFs, their recurring **contracts** and their **support requests** (they open a new one and rate the service once resolved). They only see what concerns them, never drafts.

On a customer record, **Open the customer space** creates the access (the customer's email address is used; you can enter another one, the accountant's for example). Then **Invite by email**: the person receives a sign-in link valid for 7 days. There is no password: later, they enter their address on the customer space sign-in page and receive a new link (valid for 30 minutes). The list of accesses is in [Customer portal](/crm/portal-accesses), with the date of the last sign-in. Unticking **Access open** signs the person out immediately.

The address of the customer space is that of your ERP followed by `/portal`.

### Catalog

[Products](/crm/products): description, reference (SKU), sale price and cost. The same products are used for purchasing and stock. Group them by [categories](/crm/product-categories).

### Marketing

Prepare your messages in [Email templates](/crm/email-templates), then a [campaign](/crm/campaigns): its target (contacts), its content, then **Send campaign**.

## Good to know

- **Export:** all lists can be exported to CSV, which Excel opens directly.
- **A button is missing:** check the document's state; a shipped order can no longer be changed.
