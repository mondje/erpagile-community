# Purchasing — getting started

Manage suppliers, place orders, receive goods into stock and track what is still to be received.

## What the module contains

| Menu | Screens |
|---|---|
| Dashboard | [Purchasing key figures](/purchase/dashboard) |
| Orders | [Orders](/purchase/orders), [Order tracking](/purchase/orders/kanban) |
| Suppliers | [Suppliers](/purchase/suppliers), [Products](/crm/products) |

The supplier's bill and its payment are handled in accounting, in [Supplier bills](/accounting/supplier-bills).

## Walkthrough with the demo company

1. Open [Suppliers](/purchase/suppliers). Ivoire Informatique Distribution is paid at 30 days, Mobilier Pro Treichville at 45 days.
2. Open [Orders](/purchase/orders). Both demo orders are **Received**: their products entered stock at the purchase price.
3. Open [Supplier bills](/accounting/supplier-bills). The Ivoire Informatique Distribution bill is paid. The Mobilier Pro Treichville bill is only half paid: its **Left to pay** amount appears on the record.
4. Place a new order to practice: **New purchase order**, supplier Mobilier Pro Treichville, one line of 5 "Fauteuil de bureau ergonomique" at 78,000. Save.
5. On the record, click **Mark as sent**, then **Confirm order**, then **Receive**. Open [Stock levels](/inventory/stock): the 5 chairs have arrived.

## Day to day

### Suppliers

[Suppliers](/purchase/suppliers) › **New supplier**: company name, contact person, contact details, tax ID and **payment terms** in days. These terms set the due date of the supplier's bills.

### The order cycle

| Stage | Action | Effect |
|---|---|---|
| Draft | enter the lines | can be edited |
| Sent | **Mark as sent** | the order has gone to the supplier |
| Confirmed | **Confirm order** | the supplier has accepted it; it counts as committed |
| Received | **Receive** | the quantities enter stock |

On receipt, each product enters the order's **receiving warehouse**, or the main warehouse if none is set, at the order's unit price: this price feeds the average cost of the stock. Lines without a product (fees, services) do not enter stock.

An order can be set to **Cancel** as long as it has not been received, then it can be **Reset to draft**.

[Order tracking](/purchase/orders/kanban) shows orders by stage; drag a card to move it forward.

### The supplier bill

When the bill arrives, enter it in [Supplier bills](/accounting/supplier-bills) › **New supplier bill**, with the order reference, then click **Post**. The [Accounting](/accounting/guide) guide explains what comes next: payment and reconciliation.

## The dashboard

The [dashboard](/purchase/dashboard) answers three questions:

- **What are we waiting for?** Orders to receive and late deliveries.
- **How much is committed?** The amount ordered but not yet received (incl. tax).
- **With whom?** The top suppliers and purchases over the last six months.

## Good to know

- Purchased products are those in the [catalog](/crm/products), shared by sales and stock.
- A received order can no longer be changed: a return to the supplier is entered as a stock move (see the [Inventory](/inventory/guide) guide).
