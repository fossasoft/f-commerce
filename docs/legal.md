# Selling in the EU

What EU law asks from shops that sell to consumers, and what the shop does for it:

| | What you do |
|---|---|
| [A button to withdraw from an order](#withdraw-from-an-order) | Nothing |
| [Clear words on the order button](#the-order-button) | Nothing |
| [The lowest price of 30 days](#the-lowest-price-of-30-days) in a sale | Nothing |
| [The price per kilo or litre](#the-price-per-unit) | Write what is in the package |
| [The maker and the warnings](#product-safety) of each product | Write them once for each brand |
| [The notice about the legal guarantee](#the-guarantee-notice-and-the-label) | Nothing |
| [A cookie choice](#cookies) that visitors can change | Choose your cookie page |
| [Requests for personal data](#requests-for-personal-data) | Choose your privacy page, and answer |

The settings are in **System > Settings > Option > Legal**. **System > Maintenance > Shop health** says what is still missing.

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

## The price per unit

Who sells by weight, volume, length or area shows [the price per kilo, litre, metre or square metre](https://eur-lex.europa.eu/eli/dir/1998/6/oj) next to the price. Write in **Catalog > Products > Data > Contents** what is in the package, and the shop works out the rest:

| Contents | Price | What customers see |
|---|---|---|
| 250 g | 5.00€ | 20.00€ / kg |
| 330 ml | 1.20€ | 3.64€ / l |
| 2.5 m² | 25.00€ | 10.00€ / m² |
| 40 washes | 9.90€ | 0.25€ / wash |
| 1 kg | 4.00€ | Nothing more: the price is the price of a kilo |

- **It is the price that the customer pays:** with VAT, with the sale and with the price for ten pieces. On the product page it follows the chosen size and quantity.
- **It is everywhere:** product page, lists, search, compare, wish list, cart and checkout. Search engines get it too.
- **Sizes.** When a size changes what is in the package, write the contents in the window of the option value, in the tab **Option**. A variant follows its main product, unless you turn on the switch next to the field.
- **Many products at once.** Tick them in **Catalog > Products** and press **Contents for price per unit**: the same for all, or from the weight of each. You see what changes before you save. The filter **Missing** shows the products without contents.
- **Drained weight.** For olives in brine or fruit in syrup, write the weight without the liquid.

The price per unit is as large as the price, because Greek rules (ministerial decision 35952/2023) ask online shops for that. In other countries it only has to be clear and easy to read: turn off **Price per unit as large as the price** if you want it smaller.

Leave the contents empty for what is not sold by weight or size, such as a mug.

## Product safety

Since 13 December 2024 an online shop must show [who makes each product](https://eur-lex.europa.eu/eli/reg/2023/988/oj) and how to reach them, who answers for it in the EU when the maker is elsewhere, and the warnings.

1. Open **Catalog > Safety Contacts** and write each company once: name, postal address, country, and an email address or a website.
2. Open **Catalog > Manufacturers** and choose the maker for each brand. When the maker is outside the EU, also choose the responsible person: the importer, a representative, or whoever packs and sends the goods.
3. For a product with another maker, or with warnings, open its tab **Safety**.

The tab **Safety** of a product also has:

- **Common warnings.** Tick what is on the package. The shop shows the full text in the language of the visitor, with the words of the EU for toys.
- **More warnings**, repair and spare parts, and software updates, in each language.
- **Documents**: manuals and safety sheets as PDF files.
- **Batch, series or type**, when the model does not say which product it is.

Customers see all of it at the bottom of the product page, with a link next to the button. The shop shows the responsible person only when the maker is outside the EU, Iceland, Liechtenstein and Norway.

Food, medicine, plants, animals, antiques and services do not need it. Turn on **Needs no safety details** for the product or for the whole category, so that Shop health does not count them.

## The guarantee notice and the label

From 27 September 2026 every shop in the EU shows [an official notice](https://eur-lex.europa.eu/eli/reg_impl/2025/1960/oj) that says that goods have a legal guarantee of at least two years. The shop has it in the 24 languages of the EU, on the product page and above the order button. A business that asks for an [invoice](invoices.md) does not see it at the checkout.

Some makers give a longer guarantee of durability, free and for the whole product. Then the law asks for the label **GARAN** too. Write the years in the tab **Safety** of the product, and the shop shows the label with the brand and the model.

- Only write years that the **maker** promises, for more than two years. A guarantee that costs money, or that covers only a part, has no label.
- The look of the notice and the label is laid down by law, so a theme cannot change it.

Turn off **EU guarantee notice** if you do not sell to consumers in the EU.

## Requests for personal data

Choose your privacy page in **System > Settings > Option > Legal > GDPR**. Then customers can ask for a copy of their data, or for the shop to delete it. You find the requests in **Customers > GDPR**.

The law gives you one month. **GDPR Limit** says how many days after the request the shop deletes the data, once you approved it. New shops have 28. An older shop keeps its own number, and Shop health says when it is too high.

## Cookies

When you choose a page in **System > Settings > Option > Legal > Cookie Policy**, the shop asks visitors about cookies. Both buttons look the same: **Only necessary** and **Accept all**. Analytics, advertising and [custom code](shop-tools.md#custom-code) can wait for the answer.

**Cookie settings** at the bottom of every page shows the question again, so a visitor can change the answer at any time. From yes to no, the shop removes the cookies of Google, Meta, TikTok, Microsoft, Hotjar and Pinterest, and loads the page again without their code. The cookie of affiliate links waits for a yes too, and after a no an order does not count for an affiliate or a campaign link.

Say on your cookie page which services you use.

## Your own theme

A theme with its own footer gets both links by itself, in a strip above the end of the page. To put them where you want, add them to your copy of `common/footer.twig`. See [themes](themes.md#templates).

A theme with its own product page, lists or checkout from before version 3.1.0 also gets the price per unit, the safety details and the guarantee notice by itself: the price per unit right after the price, the rest below the page. [What to add to put them where you want](themes.md#templates).
