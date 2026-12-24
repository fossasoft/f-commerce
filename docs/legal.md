# Selling in the EU

From version 2.19.0 the shop does four things that EU law asks from shops that sell to consumers: a button to withdraw from an order, clear words on the order button, the lowest price of 30 days in a sale, and a cookie choice that visitors can change. They are on in every shop. The settings are in **System > Settings > Option > Legal**.

This page says what the shop does. It is not legal advice: ask a lawyer to check your terms, your return page and your texts, also for the rules of your country.

## Withdraw from an order

Customers have 14 days to withdraw from an order that they placed online, without a reason. Since 19 June 2026 a shop with online orders must also give them [a button for it](https://eur-lex.europa.eu/eli/dir/2023/2673/oj).

- **Where customers find it.** The link "Withdraw from contract here" is at the bottom of every page, in the order email, in the account and on the page of the order. It works without an account.
- **What they do.** They write their name, the order number and an email address, and choose the whole order or some products. Then they check it and press **Confirm withdrawal**.
- **What they get.** An email with what they wrote, the date and the time. When your mail server does not answer, the shop tries again every hour for 14 days. This needs the [cron job](install.md#add-the-cron-job).
- **What you get.** An email, a message at the bell in the admin, a line on the page of the order, and the statement in **Sales > Withdrawals**.

In **Sales > Withdrawals** you see the order, if the statement came in time, and until when you have to pay back. Choose a status, write to the customer, and send both by email. The status does not change the order: set the status, the stock and the refund of the order on its own page.

When no order has the number and the email that the customer wrote, the statement is in the list too, and you can put the right order number. The visitor is not told if an order exists.

Customers who are logged in can always send one for their own order. Visitors without an account can send 30 in an hour from one internet address; after that the page asks them to write to your email address. One email address gets at most 10 confirmations in a day, the others go out the next day.

The page also works while the shop is in maintenance mode.

The button stays on the page of an order until 14 days after the last day to withdraw, because the shop does not know when the parcel arrived. It does not show on orders with [company details](invoices.md). The link at the bottom of the page is always there.

Some products have no right of withdrawal, such as goods made to order or opened hygiene products. The shop takes every statement. You decide, and say why in your answer.

If your customers have more days, change **Days to withdraw**. Choose your page about returns in **System > Settings > Option > Return**, so the withdrawal page has a link to it.

A [return](admin.md) is something else: a customer sends back a product with a fault or a wrong product.

## The order button

The last button of the checkout says "Order with obligation to pay", the words of [the law](https://eur-lex.europa.eu/eli/dir/2011/83/oj). An order that costs nothing keeps "Confirm Order". Payment extensions have their own button, such as "Pay now".

If you changed the text in **Design > Language Editor**, your text stays. Check that it says that the customer has to pay.

## The lowest price of 30 days

In a sale, the crossed-out price must be [the lowest price of the 30 days before the sale](https://eur-lex.europa.eu/eli/dir/2019/2161/oj). The shop writes down every price by itself, for each customer group, and uses it:

| Before the sale | Sale | What customers see |
|---|---|---|
| 100 for months | 80 | 80, with 100 crossed out |
| 100, then 130 since last week | 90 | 90, with 100 crossed out |
| 100, then 130 since last week | 110 | 110, without a crossed-out price and without a sale badge |
| 80 in a sale last week, then 100 | 80 | 80, without a crossed-out price |
| 100, and a new normal price of 85 on the day of the sale | 80 | 80, with 100 crossed out |

What customers pay does not change. The product page says "Lowest price in the 30 days before the sale" next to the crossed-out price. A product without a crossed-out price is also not on the Specials page and not in the "On sale" filter.

**Catalog > Products > Discount** shows the price history of a product, and says what customers see when it is not the normal price.

- The shop knows the prices from the day it got version 2.19.0. Sales that already ran that day, and products that are new with a sale price, show the normal price crossed out. The product form tells you so: check that you really sold the product at that price.
- A price that was there for less than a minute does not count, such as a mistake that you correct at once.
- Prices are written down when you save a product or a campaign, and every hour for sales that begin or end and for imports. This needs the [cron job](install.md#add-the-cron-job).
- A sale that gets cheaper step by step counts as a new sale at each step.
- Codes and coupons are not part of it.

Turn off **Lowest price of 30 days** if the rule is not for you. The shop still writes down the prices.

## Cookies

When you choose a page in **System > Settings > Option > Legal > Cookie Policy**, the shop asks visitors about cookies. Both buttons look the same: **Only necessary** and **Accept all**. Analytics, advertising and [custom code](shop-tools.md#custom-code) can wait for the answer.

**Cookie settings** at the bottom of every page shows the question again, so a visitor can change the answer at any time. From yes to no, the shop removes the cookies of Google, Meta, TikTok, Microsoft, Hotjar and Pinterest, and loads the page again without their code. The cookie of affiliate links waits for a yes too, and after a no an order does not count for an affiliate or a campaign link.

Say on your cookie page which services you use.

## Your own theme

A theme with its own footer gets both links by itself, in a strip above the end of the page. To put them where you want, add them to your copy of `common/footer.twig`. See [themes](themes.md#templates).
