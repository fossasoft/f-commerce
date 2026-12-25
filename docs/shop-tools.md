# Shop tools

Tools for running the shop every day: sale campaigns, availability, customer flags, live carts, exports and delivery areas. They are part of f-commerce from version 2.8.0.

## Sale campaigns

**Marketing > Campaigns** puts many products on sale at once: all products, some categories, some brands or a list you choose. Give a percentage or an amount, the first and the last day, and the products to leave out.

The sale price shows everywhere like any other: in lists, the "On sale" filter, the cart and search engines. New products of a category join its campaign when you save them, and products changed another way join within an hour, when the [cron jobs](cli.md) run. When a campaign ends, the old prices are back without any work.

A product that has its own sale price keeps it, unless you turn that off in the campaign. When a product is in two campaigns, the one with the lower order number wins.

The crossed-out price is the lowest one of the 30 days before the sale. See [selling in the EU](legal.md#the-lowest-price-of-30-days).

## Availability

Each stock status can have a colour (System > Localisation > Stock Statuses), such as green for "In Stock" and orange for "2-3 Days". The product page shows it. To show it on every product in lists too, turn on **Availability on each product** in Design > Storefront.

**Order Without Stock** says if customers can order a product with this status when there is not enough stock: Yes for "2-3 Days", No for "Sold Out". Without a choice, the status follows **Stock Checkout** in System > Settings > Option. Search engines see a product that takes orders as on back order.

## Custom code

**Design > Custom Code** adds HTML and scripts to every page of the shop: in the head, or at the end of the page. Each box can run at once, or wait until the visitor accepts all cookies, only statistics, or only advertising.

The cookie notice is in System > Settings > Option. Without it the shop does not ask, and the code runs at once. Only give access to this page to people you trust: a script can read what customers type.

## Visitors and carts

**Reports > Visitors and Carts** shows who is in the shop now, the page they are on and what is in open carts. It refreshes by itself. To follow visitors, turn on **Customers Online** in System > Settings > Option. Search engines and other bots are left out. Mention it in your privacy policy.

## Orders

- **Change the status of many orders**: tick them in Sales > Orders and press the status button. You can add a comment and tell the customers by email.
- **Customer flags**: mark a customer from an order, or in Customers > Flags. The flag has a type (be careful, note, good customer) and a comment, and shows in every order with the same email or telephone, with or without an account. It can also hide cash on delivery from that customer. Customers do not see flags.

An order also shows how many other orders the customer has, and their status.

## Export products

**Export to Excel** in Catalog > Products saves the products of the list, with the filters you chose, as an `.xlsx` file with prices, sale prices, stock, categories, codes, contents, makers, links and pictures.

To change the products in Excel and bring them back, use **Export for import** next to it. See [import products](import.md).

## Postcodes in geo zones

A geo zone (System > Localisation > Geo Zones) can hold only some postcodes of a region. Use it for local delivery, or to leave out areas a courier does not reach:

| Write | For |
|---|---|
| `10431` | This postcode |
| `104*` | Every postcode that starts with 104 |
| `11000-11999` | From one to the other |
| `!18010` | Not this one |

Put commas, spaces or new lines between them. With only exceptions, every other postcode of the region is in. An empty box has them all.

## For developers

| What | Where |
|---|---|
| Change many products at once from code | [ProductChange](extensions.md#change-products-from-your-extension) |
| Write campaign prices again after you changed products in the database | `(new \Fcommerce\System\Library\Campaign($this->registry))->refresh()`, or `refresh($product_id)` |
| Make an Excel file | `\Fcommerce\System\Library\Spreadsheet`: `row()`, then `save()` |
| Check a postcode | `\Fcommerce\System\Library\Postcode::match($list, $postcode)` |
| Availability of a product | `$this->model_localisation_stock_status->getAvailability($product_info)`, in the shop |
| Can the cart be ordered with the stock there is? | `$this->cart->hasOrderStock()`, or `isStockCheckout($stock_status_id)` for one status |
| Price per unit | `(new \Fcommerce\System\Library\UnitPrice($this->registry))->product($product_info)`, in the shop |
| Price, tax class and contents for some options and a quantity, without a cart | `$this->cart->quote($product_id, $quantity, $option)` |
| Maker, warnings and guarantee of a product | `(new \Fcommerce\System\Library\ProductSafety($this->registry))->show($product_id, $language_id)` |
| Is a feature on? | `$this->feature->on('wishlist')`. See [features](features.md#for-developers) |
| A link to stop advertising in your own emails | [Advertising by email](extensions.md#advertising-by-email) |
| Scripts that wait for cookies | [Cookies and scripts](extensions.md#cookies-and-scripts) |

## Colour-coded lists

Open **Customers > Lists** or use **Manage lists** from the Customers or Orders filters. Give the list a name and a colour. You can rename it or change its colour later.

Add a registered customer from their profile, or add an individual order from its order page. Customer lists appear on every order linked to that account. An order-specific list applies to that order alone, including guest orders. A list can hold both types of records, and a record can belong to more than one list.

Use the **List** filter in Customers or Orders. The Orders filter includes both directly assigned orders and orders linked to a customer on that list. Lists are visible to staff only and sit alongside customer flags.
