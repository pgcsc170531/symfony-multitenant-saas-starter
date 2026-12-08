---
title: Products
route: products/list_products, products, products/addproduct, products/editproduct
permission: products.view
summary: The product list — prices, images, codes, and the label/barcode printing.
---

# Products

One product = one name, one price set, one unit. There are no cartons, sizes or
colour variants to configure.

## The list

Columns are editable inline: change a price and save the row. Everything else goes
through **Edit**.

| Field | Meaning |
|---|---|
| **Code** | The barcode/short code. Can be generated automatically. |
| **Name** | What the cashier searches for. |
| **Category** | Used for grouping and reporting. |
| **Purchase price** | What you pay for it — the floor price. Selling below this is refused at the till. |
| **Wholesale price** | Used when the POS is in wholesale mode and for wholesale customers. |
| **Retail price** | The normal selling price. |
| **Quantity** | Stock on hand for the outlet you are looking at. |
| **Expiry** | Only when expiry tracking is on in the business profile. |

## Adding a product

1. **Add Product** → code (or generate), name, category, unit.
2. Set purchase, wholesale and retail price — the fields shown depend on the price
   model chosen in the business profile.
3. Save, then set the opening stock per outlet in **Inventory**.

> A product with no stock row at the outlet cannot be sold there. Add stock after
> creating it.

## Printing

| Button | Produces |
|---|---|
| **Print Barcode** | Barcode labels for a product, with the code under the bars. |
| **Print Label** | Shelf/product label with name and price. |
| **Print Price List** | A price list for customers. |

## Deleting

Deleting a product removes it from the list. Sales history keeps the product name it
sold under, so old receipts still read correctly. Prefer **deactivating** an item you
no longer stock to deleting it.

## Common mistakes

- Two products with the same code — the till scans one of them, unpredictably.
- Retail price below purchase price: the POS will refuse the sale. Fix the price.
- Renaming a product to change a price. Use the price field; the name goes on
  receipts.
- Deleting a product that still has stock: the stock row becomes an orphan.

## Who can do what

| Action | Permission |
|---|---|
| View | `products.view` |
| Add / Edit / Delete | `products.add` / `products.edit` / `products.delete` |
| Categories | `products.category` |

## Related

- [Product Categories](help/product-category)
- [Inventory](help/inventory)
- [Collection Sets](help/collection-sets)
