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
| [Your terms with every order](#terms-with-every-order), as they were that day | Choose your pages with the terms and the returns |
| [A question before a download](#downloads), because it cannot be given back | Nothing |
| [Where you deliver and how to pay](#delivery-and-payment-before-the-checkout), before the checkout | Nothing |
| [Who your company is](#company-details), on every page | Write the name and the numbers |
| [How reviews are checked](#reviews) | Nothing |
| [Recalls](#recalls) of dangerous products | Fill in the notice when it happens |
| [A cookie choice](#cookies) that visitors can change, for each kind | Choose your cookie page |
| [A link to stop newsletters](#newsletters) | Nothing |
| [Requests for personal data](#requests-for-personal-data) | Choose your privacy page, and answer |
| [A shop that everybody can use](#accessibility) | Publish the statement |

The texts and details are in **System > EU law**, the older settings in **System > Settings > Option > Legal**. **System > Maintenance > Shop health** says what is still missing.

**Each rule has its own switch** in [System > Features](features.md), for the whole shop or for one store. Many can be off in one place only, such as the footer. If you sell only to companies or only outside the EU, one button switches the whole group off.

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

Switch off **Lowest price of 30 days** in **System > Features** if the rule is not for you. The shop still writes down the prices.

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
- **Not everywhere?** In **System > Features** you can leave it out in lists, search suggestions, the cart or the checkout.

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

From 27 September 2026 every shop in the EU shows [an official notice](https://eur-lex.europa.eu/eli/reg_impl/2025/1960/oj) that says that goods have a legal guarantee of at least two years. The shop shows it on the product page and above the order button, in the language of the page: English is built in, and a [language pack](languages.md) brings the official one of its own language. A business that asks for an [invoice](invoices.md) does not see it at the checkout. In [Design > Storefront > Checkout](storefront.md#checkout) you choose between the whole notice and a line that opens it.

Some makers give a longer guarantee of durability, free and for the whole product. Then the law asks for the label **GARAN** too. Write the years in the tab **Safety** of the product, and the shop shows the label with the brand and the model.

- Only write years that the **maker** promises, for more than two years. A guarantee that costs money, or that covers only a part, has no label.
- The look of the notice and the label is laid down by law, so a theme cannot change it.

Switch off **Notice about the legal guarantee** in **System > Features** if you do not sell to consumers in the EU. It can also be off on the product page or in the checkout only.

## Terms with every order

A customer has to get [the terms of the order in a form that nobody can change later](https://eur-lex.europa.eu/eli/dir/2011/83/oj). So each order keeps a copy of your texts as they were on that day:

- the page with your terms, from **System > Settings > Option > Checkout > Checkout Terms**
- the page about returns, from **Option > Return > Return Terms**
- the model withdrawal form of the EU, with your name and address in it

The customer gets them in the order email and sees them on the page of the order. You see them in **Sales > Orders**. When you change a page later, older orders keep the old text. A text that did not change is saved once, so ten thousand orders take little space.

The form has the words of the law in English. A [language pack](languages.md) brings them in its own language, or write the form yourself in **System > EU law > Orders**.

A business that asks for an [invoice](invoices.md) gets the terms, without the withdrawal form.

## Downloads

Somebody who buys a file can withdraw from it for 14 days too, unless they [asked for it at once and know that they lose this right](https://eur-lex.europa.eu/eli/dir/2011/83/oj). When a download is in the cart, the checkout asks for that with a box that is not ticked, and takes no order without it. The email and the order repeat the answer.

In **Sales > Withdrawals** you see for each order with downloads whether the customer agreed. Your own text for the box goes in **System > EU law > Orders**.

## Delivery and payment before the checkout

Before the checkout begins, a shop has to say [where it does not deliver and how customers can pay](https://eur-lex.europa.eu/eli/dir/2011/83/oj). The cart and the start of the checkout say it, from your own settings: the countries of the geo zones of your shipping methods, and the payment methods that are on.

When more has to be said, such as "not to islands", write your own text in **System > EU law > Orders**. It takes the place of the list.

## Company details

A website has to say [who runs it](https://eur-lex.europa.eu/eli/dir/2000/31/oj): name, address, email, the number in the register of companies and the VAT number. Fill them in in **System > EU law > Company**. They show at the bottom of every page, on the contact page, in the order email and on the invoice that you print in **Sales > Orders**. Nothing shows until you write the name. **System > Features** has a box for each of these places.

Each store can have its own company.

## Reviews

A shop with reviews has to say [whether they come from people who bought the product, and how it checks that](https://eur-lex.europa.eu/eli/dir/2019/2161/oj). A sentence above the reviews says it, and follows your setting **System > Settings > Option > Reviews > Allow Reviews Of products purchased**. Reviews from customers who have an order with the product get the mark **Bought here**.

If you check reviews in another way, write it in **System > EU law > Reviews**. The text has to be true: a sentence that says more than you do is against the same law.

## Recalls

When a product that you sold is dangerous, you have to [tell everybody who bought it, directly and at once](https://eur-lex.europa.eu/eli/reg/2023/988/oj), with a notice in [a form that the law lays down](https://eur-lex.europa.eu/eli/reg_impl/2024/1435/oj).

1. Open **Catalog > Recalls** and choose the products. Their variants come with them. Write the batch and the days if not every piece is dangerous.
2. Fill in the notice: what can happen, what to do, and what customers can choose from. The law asks for at least two of repair, replacement and refund.
3. Give a telephone number, an email address or a web page for questions.
4. Turn on **Show it in the shop** and save. The notice is on the page of the product and on a page of its own, with a link at the bottom of every page. With **Stop selling**, nobody can order the product, also not from an old cart.
5. Press **Find the buyers and tell them**. The shop finds everybody with an order in these days, also without an account, and writes to each of them once. The [cron job](install.md#add-the-cron-job) sends the emails in small groups and tries again after a fault.

The list under the form says who was told and when, and who could not be reached. Download it for the authority, and to call or write to the others.

A **safety warning** is for products that customers can keep, such as after a change of the manual.

The shop does not report anything to an authority. In the EU you also have to use the [Safety Business Gateway](https://webgate.ec.europa.eu/gpsd/) of the Commission.

## Requests for personal data

Choose your privacy page in **System > Settings > Option > Legal > GDPR**. Then customers can ask for a copy of their data, or for the shop to delete it. You find the requests in **Customers > GDPR**.

The law gives you one month. **GDPR Limit** says how many days after the request the shop deletes the data, once you approved it. New shops have 28. An older shop keeps its own number, and Shop health says when it is too high.

When you approve a request for a copy, the customer gets an email with a file, `personal-data.json`. It has everything that the shop keeps about this email address: account, addresses, orders with their products, reviews, returns, withdrawals, rewards, credit, subscriptions, wish list and more. The button in **Customers > GDPR** gives you the same file, for somebody who asks in another way.

## Cookies

When you choose a page in **System > Settings > Option > Legal > Cookie Policy**, the shop asks visitors about cookies. Both buttons look the same: **Only necessary** and **Accept all**. Under **Choose yourself** visitors can say yes to statistics and no to advertising. Analytics, advertising and [custom code](shop-tools.md#custom-code) wait for the answer.

**System > EU law > Cookies** says for each analytics extension if it is for statistics or for advertising. Until you choose, it waits for a yes to all.

**Customers > Cookie answers** keeps what visitors answered, with the date and the text they saw, as [proof of the consent](https://eur-lex.europa.eu/eli/reg/2016/679/oj). It has no name, no email and no internet address: only a number, which the visitor finds under **Cookie settings**. Old answers are deleted after 24 months, or as you set it.

**Cookie settings** at the bottom of every page shows the question again, so a visitor can change the answer at any time. From yes to no, the shop removes the cookies of Google, Meta, TikTok, Microsoft, Hotjar and Pinterest, and loads the page again without their code. The cookie of affiliate links waits for a yes too, and after a no an order does not count for an affiliate or a campaign link.

Say on your cookie page which services you use.

## Newsletters

Every email from **Marketing > Mail** ends with a link to [stop them](https://eur-lex.europa.eu/eli/dir/2002/58/oj), and mail programs such as Gmail show their own button for it. It needs one click and no login. Who stopped gets no advertising any more, also when a customer list has the address again. When a customer turns the newsletter on again in the account, it comes back.

The shop remembers only a code of the address, not the address.

For a message that has to reach everybody, such as new terms, turn on **Not advertising**. It has no link and goes to all.

## Accessibility

Since 28 June 2025 online shops have to be [usable for people with a disability](https://eur-lex.europa.eu/eli/dir/2019/882/oj). Shops with fewer than 10 people and at most 2 million euro in sales a year are exempt.

The pages of the shop follow [WCAG 2.1](https://www.w3.org/TR/WCAG21/), level AA, which is part of the standard EN 301 549. Each version is tested with a tool and with the keyboard: names of fields and buttons, contrast, errors next to the field, a way to skip the menu, zoom, and moving pictures that can be stopped.

What you add counts too: describe your pictures, use headings in order, and choose colours in the Theme Builder that are easy to read. Themes and extensions have to follow the rules as well.

The law also asks for a statement. **System > EU law > Accessibility > Write the page for me** writes one in the languages of your shop. It stays switched off until you have read it, changed what is different in your shop, and enabled it in **Catalog > Information**. It gets its own link at the bottom of every page.

## Your own theme

A theme with its own footer gets both links by itself, in a strip above the end of the page. To put them where you want, add them to your copy of `common/footer.twig`. See [themes](themes.md#templates).

The same goes for the recalls, the accessibility statement and the company details in the footer, the countries and ways to pay in the cart, and the box for downloads: a theme from before version 3.2.0 shows them without a change.

A theme with its own product page, lists or checkout from before version 3.1.0 also gets the price per unit, the safety details and the guarantee notice by itself: the price per unit right after the price, the rest below the page. [What to add to put them where you want](themes.md#templates).
