# Invoices

Customers choose a receipt or an invoice for a business at the checkout. The settings are in **System > Invoices**, for each store.

## At the checkout

An invoice always needs the VAT number and the company name. The business address, tax office and business activity can be off, optional or required.

**Look up** asks VIES, the free register of the European Commission, and fills in the company name and address. Some countries, such as Germany, only say whether a number is valid. A number that cannot be right, such as one with a wrong digit, is refused at once.

Customers with an account find their details filled in the next time.

## VAT number

- **Check in VIES**: the shop checks each EU number. You see the result in the order.
- **Only valid numbers**: an order with a number VIES does not know is refused. When VIES does not answer, the order goes on and shows "VAT number not checked".
- **No tax for EU businesses**: a business in another EU country with a valid number pays no tax when the order goes to another EU country. The order and the email say that the customer accounts for the tax. Ask your accountant before you turn it on. It is off in a new shop.

## In the order

The details show in Sales > Orders, on the printed invoice, in the emails and in the customer's account. Change them from the order, for example when a customer calls to ask for an invoice. Changing them does not change the tax of the order.

The [REST API](rest-api.md) gives them as `business` with each order.

## For developers

| What | Where |
| --- | --- |
| Details of an order | `$order_info['business']` from `getOrder()`, in the shop and in the admin. Empty for a receipt. |
| Lines to show | `\Fcommerce\System\Library\Business::lines($order_info['business'], $this->language)` |
| VAT numbers | `\Fcommerce\System\Library\Vat::split()`, `check()` and `lookup()` |
| Order without tax | `$this->tax->setExempt(true)` |

f-commerce does not send invoices to a tax office. An extension can do that with these details.
