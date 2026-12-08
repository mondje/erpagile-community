# Inventory — getting started

Know what is in stock, where, and at what value; record receipts, deliveries, transfers and adjustments.

## What the module contains

| Menu | Screens |
|---|---|
| Operations | [Stock levels](/inventory/stock), [Stock moves](/inventory/moves), [Stock counts](/inventory/counts) |
| Configuration | [Warehouses](/inventory/warehouses), [Products](/crm/products) |

Stock also moves from other modules: a purchase order that is **Received** brings stock in, a sales order that is **Shipped** takes it out.

## Walkthrough with the demo company

1. Open [Stock levels](/inventory/stock). For each product and each warehouse, you see the quantity, the **average cost** and the **value**. There are 3 laptops left: 10 bought, 3 sold to Cabinet Kouassi and 4 to Banque Atlantique.
2. Open [Stock moves](/inventory/moves). It lists the two supplier receipts and the deliveries of the sales orders, each with its **origin** (the order reference).
3. In the CRM, ship the Mairie de Cocody order (**Ship (stock issue)**). Go back to stock levels: only one laptop and one printer are left.
4. Run a stock count: [Stock counts](/inventory/counts) › **New stock count**, main warehouse, then **Add the items in stock**. On the "Onduleur 1500 VA" line, enter **0** as the counted quantity (a damaged UPS), then **Validate the stock count**. An adjustment of -1 is posted: the UPS stock drops to zero and the item shows **out of stock**.

## Day to day

### Move types

| Type | Use | Effect on stock |
|---|---|---|
| Receipt | goods in outside a purchase order (donation, customer return) | + quantity |
| Delivery | goods out outside a sales order (breakage, sample) | − quantity |
| Internal transfer | from one warehouse to another (fill in the destination warehouse) | − at the source, + at the destination |
| Adjustment | difference found during a stock count | positive or negative quantity |

A move is created as a **Draft** and only counts once **Done** (**Validate move**). A draft can be canceled; a validated move can no longer be changed: you enter a reverse move.

A move out that exceeds the available stock is refused, with the product name and the quantities involved.

### Warehouses

[Warehouses](/inventory/warehouses) › **New warehouse**: code, name, address, manager. The **Default** warehouse receives the purchase orders that do not specify one and supplies the shipments of sales orders.

### Running a stock count

1. [Stock counts](/inventory/counts) › **New stock count**: the warehouse to count and the date.
2. **Add the items in stock** creates one line per item present in the warehouse, with the **computed stock**. An item not in stock is added by hand (add line button).
3. Enter the **counted quantity** of each item as you count; the **gap** and its value show at once. A line left empty is not counted: the item stays as it is.
4. **Validate the stock count**: each gap becomes a validated **adjustment** whose origin is the stock count reference (INV-…). Sales made during the count are taken into account: the gap is read again at validation.

Validating requires the stock count validation right (Administration level): a gap changes the stock value. Pharmacy medicines, tracked by lots, are not counted here.

## Good to know

- **Average cost:** each receipt at purchase price recalculates the product's weighted average cost. The stock value is the quantity multiplied by this cost.
- **Products:** they are shared by sales, purchasing and stock; you create them in the [catalog](/crm/products).
- **Rights:** viewing stock requires Read access; entering moves requires Write access on Inventory.
