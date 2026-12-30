# Changelog

Every f-commerce release, newest first. Each version has a tag, a release with a zip and its SHA-256 checksum, and one commit on `main` in [fossasoft/f-commerce](https://github.com/fossasoft/f-commerce).

Version numbers follow [semantic versioning](https://semver.org): a new middle number adds features, a new last number only fixes things.

## 3.11.1: The admin uses the whole screen

Released 30 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.11.1) · [Changes since 3.11.0](https://github.com/fossasoft/f-commerce/compare/v3.11.0...v3.11.1)

- **The admin is as wide as your screen.** Before, pages stopped at 1280 pixels and wide lists, such as Sales > Orders, had to scroll sideways. The filters beside a list keep their size.
- **Order numbers in tables have the short heading #**, on the dashboard, in Sales and in the customer's account. Point at it to see the full name.

## 3.11.0: Extensions say which version they need

Released 30 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.11.0) · [Changes since 3.10.1](https://github.com/fossasoft/f-commerce/compare/v3.10.1...v3.11.0)

**An extension can say which f-commerce it is made for.** Extensions > Installer shows the newest version each one was tested with, and **Details** also the oldest one it needs.

- A package that needs a newer f-commerce is not installed. The shop says which version it needs. This also counts for themes, language packs, GitHub, the command line and automatic updates.
- Before an update to a new main version, such as 4.0, the shop names the extensions that were not tested with it.
- Extensions that do not say anything keep working as before.

All Fossasoft extensions were tested with this version and have a new release that says so. **Update these for a fix too:**

- **Telegram Alerts 1.0.2:** pressing Confirm on an order no longer sends another message that it is paid.
- **ACS Courier 1.2.1** and **ELTA Courier 1.0.2:** a new voucher also changes the status at the top of the order page.

**After the update:** update your language pack and then your extensions in Extensions > Installer.

### For developers

- Add `"fcommerce": {"min": "3.6.0", "tested": "3.11.0"}` to `install.json`. [How it works](docs/extensions.md#compatibility)

## 3.10.1: Saving an order again

Released 30 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.10.1) · [Changes since 3.10.0](https://github.com/fossasoft/f-commerce/compare/v3.10.0...v3.10.1)

**Fixed**, when you press **Confirm** on an order that was already placed:

- A comment of more than one line no longer gets `<br />` in its text.
- The order is counted once in the sales statistics. It was added again each time. **To correct older figures**, press Refresh on each line of Reports > Statistics.
- The history no longer says that the customer was notified of a cancellation. No email was sent.

## 3.10.0: Orders, shipments and stock

Released 30 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.10.0) · [Changes since 3.9.0](https://github.com/fossasoft/f-commerce/compare/v3.9.0...v3.10.0)

**Choose what you see in Sales > Orders.** Move columns, add products and tracking, choose status colours and put the filters where you want them. Save a layout for yourself or a default for the team.

**The page of an order is new.** Products with pictures, parcels, refunds and history are on the left, and the customer, addresses, methods and invoice on the right. Status and total are at the top. It fits a phone.

- Send an order in parts and email the tracking number. Customers can see parcels in their account when you switch it on.
- Record a refund you made and return items to stock. The record does not move money.
- Get one email when stock runs low. Visitors can ask for one email when a product is back.

**Fixed:** the invoice details of an order are in the language of the page and of the email, also with a language pack.

**After the update:** update your language pack. Customer account shipments and both stock emails start off. Choose them in System > Features. If your theme has its own product page, add `{{ stock_wait }}` where the "tell me when it is back" form goes. [Guide](docs/orders.md).

### For developers

- The events `admin/sale/order/columns` and `admin/sale/order/rows` add columns to the orders list.
- `OrderRecords` keeps parcels and refunds for couriers and payment methods. REST and MCP show them in the order.
- The order page has new markup. An extension that changes `sale/order_info.twig` needs a check. The ids of its parts and the tabs of payment methods stay the same.
- `Business::lines()` no longer loads its texts. Load `common/business` with the prefix `business` before it.

## 3.9.0: Your own text for AI assistants

Released 30 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.9.0) · [Changes since 3.8.0](https://github.com/fossasoft/f-commerce/compare/v3.8.0...v3.9.0)

**Edit the .md version of any page, and see it while you write.** Marketing > SEO > Pages has a new button on each line. Your text is on the left, and on the right is the page as ChatGPT, Claude and others read it.

- Keep the automatic text, write your own in its place, or add yours after it. Each language and each store can have its own.
- Price, stock and delivery always come from the shop. You cannot change them by mistake.
- When the text of the page changes later, the editor tells you to check yours.
- **An assistant can ask for the text at the page's normal address**, with `Accept: text/markdown`. The new switch **Text on request** is in Marketing > SEO > Settings > AI assistants. It is on in new shops and off in shops that update.

**Find and fill what search engines miss.**

- **Overview** shows, for all kinds of page and all languages at once, how many have no title, no description, an address that another page has too, and so on.
- **Fill empty titles** writes missing titles and descriptions from a pattern such as `{name} | {brand}`. It shows them first, and never changes what you have written.
- Each additional picture of a product can have its own description, in each language. Product lists use the description of the main picture.

**Fixed:**

- A product, category or page that does not exist says "not found", and no longer opens the home page.
- "Not found" is in the language of the address.
- A page after the last one of a list, such as `?page=99`, says "not found". So does `sitemap-page-2.xml`, which repeated the first one.
- A redirect that would send visitors round in circles is refused.
- The .md version of a product shows the name of each code, such as EAN, and all of them.

**After the update:** update your language pack. If your theme has its own product page, its pictures get their own descriptions with `image.alt`. [Guide](docs/seo.md#pages-as-text).

### For developers

- `getImages()` of the product models also gives `alt`. In the admin it is a list by language, and `addImage()` saves it.
- `product/thumb` gives its template `image_alt`.
- The table `seo_markdown` has the texts of other stores, and `seo_page_description` has the new columns `ai_mode` and `ai_source`.
- `product/special` and `cms/blog` can return an action, as `product/category` does.

## 3.8.0: Empty categories stay out of search engines

Released 30 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.8.0) · [Changes since 3.7.1](https://github.com/fossasoft/f-commerce/compare/v3.7.1...v3.8.0)

**Search engines skip a category while it has no products.** The page asks them not to keep it (`noindex`), and it is not in `sitemap.xml` or `llms.txt`. With its first product it is back by itself.

- A category counts as empty only when the categories below it are empty too.
- Visitors still see the category in the menu and can open it.
- The new switch **Hide empty categories** is in Marketing > SEO > Settings. It is on by default, also for shops that update.

**After the update:** update your language pack. If you want empty categories in search engines, turn the switch off. [Guide](docs/seo.md#empty-categories).

## 3.7.1: Sales with their currency

Released 29 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.7.1) · [Changes since 3.7.0](https://github.com/fossasoft/f-commerce/compare/v3.7.0...v3.7.1)

**Total Sales on the dashboard is an amount of money.** It has the symbol, the decimals and the separators of your currency, as in the list of orders, and no longer a rounded number such as `54` or `1.2K`.

- The sales in **Reports > Statistics** and the amounts in the history of a coupon have the currency too.

**After the update:** there is nothing to do.

## 3.7.0: Pictures for delivery and payment

Released 29 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.7.0) · [Changes since 3.6.1](https://github.com/fossasoft/f-commerce/compare/v3.6.1...v3.7.0)

**Give each delivery and payment method its own picture and text.** They are in the new tab **Design > Storefront > Checkout**, for every method that is installed, with a text for each language.

- **A payment with a fee shows it** next to its name, before the customer chooses it.
- **The EU guarantee notice can be a line in the checkout** that opens the whole notice, as on the product page. The whole notice stays the standard.
- A WebP picture no longer breaks the page on a server that cannot read WebP. It goes out as it is.

**After the update:** update your language pack. Nothing changes in the checkout until you add a picture or a text, apart from the fee. [Guide](docs/storefront.md#checkout).

### For developers

- The answers with the delivery and payment methods have `image` and `help`, and a payment has `cost`, `text` and `instruction`. See [storefront](docs/storefront.md#for-theme-developers).

## 3.6.1: Emails in the look of your theme

Released 29 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.6.1) · [Changes since 3.6.0](https://github.com/fossasoft/f-commerce/compare/v3.6.0...v3.6.1)

**Your own emails use the tables of your theme.** When a theme, or Design > Theme Editor, has its own copy of an order email, values such as `{products_table}` in [Design > Emails](docs/emails.md) now look like that copy. In 3.6.0 they always had the standard look.

- **The details of your company and the terms of the order are inside the frame** of the email, and no longer under it.

### For developers

- A copy of an email template can keep the comments `{# edit #}` and `{# block: … #}` of the standard one. A block that the copy does not have comes from the standard one. A copy without the comments still draws the standard email, as before. See [emails](docs/emails.md#for-developers).

## 3.6.0: Edit every email

Released 29 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.6.0) · [Changes since 3.5.0](https://github.com/fossasoft/f-commerce/compare/v3.5.0...v3.6.0)

**Change the subject and the text of every email in Design > Emails.** Orders, returns, withdrawals, accounts, passwords, credit, affiliates, personal data, and the messages to the shop and to admin users. Emails that you do not change stay as they are.

- **A text for each status.** "Shipped" can say something else than "Refunded". The same goes for returns and withdrawals.
- **A text for each language**, in the same editor as your information pages.
- **Values with one click**: the name of the customer, the order number, the tracking comment, or a whole table with the products.
- **Preview, and a test to yourself**, before a customer gets it.
- **A frame** with your logo and details around the emails you change.
- **The shop looks after the rest.** A password email cannot lose its link, the terms that the law asks for still come with an order, and when a text cannot be used the standard email goes out.
- A comment with more than one line in an order update keeps its lines.
- The emails about returns have the status in the language of the customer.
- What a visitor writes in a review or in an affiliate application can no longer put HTML in the email to the shop.

**After the update:** update your language pack. Groups that could change the settings or the translations can open the new page. [Guide](docs/emails.md).

### For developers

- `MailTemplate->write()` gives an email the text of the shop, or the template of the theme. `system/config/mail.php` lists the emails, and an extension adds its own with the same file.
- New table `mail_template` and new permission `design/mail`.
- The templates of the emails have comments that say which part can be edited. Copies in your theme work as before.

## 3.5.0: Connect AI assistants with MCP

Released 29 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.5.0) · [Changes since 3.4.4](https://github.com/fossasoft/f-commerce/compare/v3.4.4...v3.5.0)

**Connect Claude Code, Codex or Grok Build to your shop.** Copy the MCP address in **System > REST API**, enable the API and make a key for each assistant. Start with read access to products.

- The HTTPS server offers each operation the key can use, including product batches, stock, pictures and order status changes. The same IP restrictions, expiry dates, rate limits and request log apply.
- Trusted server operators can use the separate stdio server for the full f-commerce command line, including database and core updates.
- Both servers update with the shop. Reconnect after an update to refresh the tools. [Connection guide](docs/mcp.md).

## 3.4.4: Old category links

Released 28 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.4.4) · [Changes since 3.4.3](https://github.com/fossasoft/f-commerce/compare/v3.4.3...v3.4.4)

**An old link to a subcategory opens the category again.** In a shop with clean addresses, a link that named the category without the one above it, such as `index.php?route=product/category&path=26`, ended at "403 Forbidden". The links of the shop itself were right. Old links from other sites and from extensions could be wrong.

- **The visitor goes to the address of the category**, also when the link has a category above it that is not the right one, for example after you moved it.
- **A category that is gone shows "page not found"** and no longer "403 Forbidden".
- **The example file of the import** has stock on its main product. Before, an order for one of its sizes was held for review. See [import products](docs/import.md).

### For developers

- `$this->url->link('product/category', 'path=26')` gives the clean address of the category too. The full path, such as `20_26`, is still better: it needs no extra query.

## 3.4.3: Every page in your language

Released 26 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.4.3) · [Changes since 3.4.2](https://github.com/fossasoft/f-commerce/compare/v3.4.2...v3.4.3)

**Some pages of the admin were in English in every language.** They now use the language that you chose: **System > Shop health**, the payment exceptions, and the lists of orders and customers. Extensions that had the same problem are corrected too.

- **There is a [French language pack](https://github.com/fossasoft/f-commerce-french)**, for the whole shop and admin. See [languages](docs/languages.md).
- **The Greek pack** has the Greek names of Ivory Coast and Laos. A shop that already has Greek keeps its own names: change them in **System > Localisation > Countries**.

**After the update:** update your language pack in **Extensions > Installer** too.

### For developers

- `$this->load->language()` gives back the texts in the language of the page. Before, it gave back the English ones.
- **The language packs have moved to their own repositories**, [Greek](https://github.com/fossasoft/f-commerce-greek) and [French](https://github.com/fossasoft/f-commerce-french). `tools/language-pack/pack.mjs` takes the path of a pack. See [make a language pack](docs/languages.md#make-a-language-pack).

## 3.4.2: Imports by themselves

Released 26 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.4.2) · [Changes since 3.4.1](https://github.com/fossasoft/f-commerce/compare/v3.4.1...v3.4.2)

**The shop can fetch the price list of a supplier from a web address and import it by itself**, every night, on chosen days or every few hours. You find it in **Catalog > Import**. Nothing happens until you add one. See [automatic imports](docs/import.md#automatic-imports).

- **It uses your profile**, so the file is read the way you did it by hand.
- **When something looks strange it saves nothing**, sends an email and waits for you: many fewer rows, many errors, prices that change much, a price of 0, much stock that is gone, or a column that is missing. You choose the limits. The first file waits too.
- **The same file is not imported twice**, and an import can be taken back for 30 days as always.
- **A user name and password** for the server of the supplier are saved encrypted.
- It has only the rights of the user who set it up.
- **System > Shop health** says when one of them needs somebody.
- On the command line: `php fc product schedules` and `php fc product fetch`.
- **System > Features > Automatic imports** switches it off.
- A list without any rows no longer ends in an error on the command line.

### For developers

- `Fcommerce\System\Library\BackOffice` gives a scheduled task the models, texts and events of the admin.
- `Fcommerce\System\Library\Secret` saves a password encrypted.

## 3.4.1: Safer imports

Released 26 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.4.1) · [Changes since 3.4.0](https://github.com/fossasoft/f-commerce/compare/v3.4.0...v3.4.1)

**A second full check of 3.4.0 found cases in which an import, taking it back, or two people working at the same moment could change more than they should.** They are corrected here. If you use the import, please update.

### Taking an import back

- **New products that somebody changed after the import are switched off**, not deleted.
- **A variant that follows its main product again** gets the price which that has now, not the one from before the import.
- An attribute that somebody gave a variant since then stays.
- An option value that was deleted from the shop does not come back.
- A stock that is below 0 does not get lower.
- A safety warning that the import emptied comes back.
- Documents are deleted only when their product is really gone.
- When it stops at the very end, going on finishes it. Before, it could turn into an import again.

### Files

- **A CSV with a quote that is never closed is refused**, with the number of the row. Before, the rows after it were missing without a word, and could count as "not in the file".
- **A file that could not be saved whole is refused**, for example when the disk is full.
- **An export of the shop never uses a profile that changes prices** by itself.
- Formulas in Excel files without a saved result are an error, not an empty cell or "no".
- Related products come out the same whatever the size of the file: a link stays when one of the two rows wants it.
- Numbers that are too high for the shop are said to be wrong, and priority 0 of a discount stays 0.
- A profile uses the row with the names that you chose, also when another row has the same words.
- The preview finds related products that come with the same file by their SKU too.

### Several at the same moment

- **A variant that is added while its main product is being saved keeps its size**, with the import, the product form and the REST API.
- A profile, a second upload of the same piece or the nightly cleaning cannot disturb an import that has just started.
- **Stop** waits until the last products are saved, and says so when that takes longer.

### REST API and command line

- What the shop cannot work with is refused in more places: contents below 0, a store that does not exist in `seo_urls`, ids that are not whole numbers, and numbers that are too high.
- Changing only the unit or only the amount of the contents of an option value works, and a wrong unit does not empty them.
- Two pictures with the same content and another name are two requests for an `Idempotency-Key`.
- `php fc product stock --format=ids` prints ids, not SKUs. A dry run in a table shows every row. Before, it stopped at 200 without a word.

### Faster

- Exports, imports with many pictures, and many new products with the REST API need far fewer database queries.

## 3.4.0: Many products at once

Released 26 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.4.0) · [Changes since 3.3.2](https://github.com/fossasoft/f-commerce/compare/v3.3.2...v3.4.0)

**[Catalog > Import](docs/import.md) adds and changes many products with one file from Excel, LibreOffice, Google Sheets or a supplier.** You see what will change before anything is saved, and you can take it back for 30 days.

### Import

- **The columns are recognised by their names**, in every language of the shop. So are the alphabet, the sign between the columns, and how numbers and dates are written.
- **Everything a product has:** prices, sales, stock, texts in each language, categories, brand, pictures, options, attributes, filters, sizes, contents and safety details. Variants have rows of their own.
- **A preview** with the values before and after, and the brands and categories that will be added.
- **Rules for prices:** with or without VAT, some per cent more, rounded, or up to the next price that ends in .90.
- **What is not in the file** can stay, get no stock or be switched off, in the brands or categories that you choose.
- **Profiles** keep the columns and rules of each supplier. The next file with the same columns uses them by itself.
- **Take it back:** products get their old values again and new ones go. What was changed or ordered since then stays.
- **Rows with errors** say what is wrong, and come as an Excel file to put right.
- **Up to 50,000 rows.** It works in small steps, so it also runs on simple hosting. When it stops, it goes on where it was.
- **Pictures from the web** are fetched after the products, only from public addresses.
- **Export for import** saves your products as a file that you can change and bring back.

### REST API and command line

- **[Many products in one request](docs/rest-api.md#many-products):** up to 100 products, or up to 500 lines of stock and prices found by SKU.
- **Options, attributes, filters, sale prices, related products, variants and pictures** can be read and changed too.
- **A key for stock only**, for a warehouse or a till. Options, attributes, filters and pictures have scopes of their own, so the keys that you have can do what they could before.
- **What the shop cannot work with is refused**, with the name of the field: a price below 0, a date that does not exist, or a brand or category that is not there.
- **The same request twice does it once**, with an `Idempotency-Key`.
- `php fc product` has `import`, `undo`, `export`, `batch` and `stock`, and there are `php fc option`, `attribute` and `filter`.

### For extensions

- One event says [which products changed](docs/extensions.md#when-products-change), wherever that came from. An extension can also add columns and kinds of files to the import.

### Corrected

- **A value of an option that a variant is made of cannot be taken away** in the product form any more. It says which variants need it.
- **Filters of the REST API** also work in a shop that uses the database driver PDO, and find codes with an apostrophe.

**After the update:** **Catalog > Import** is there for user groups that can change products. Nothing in the shop changes by itself. **System > Features > Import products** switches it off. Requests to the REST API can be up to 2 MB, pictures more.

## 3.3.2: English only

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.3.2) · [Changes since 3.3.1](https://github.com/fossasoft/f-commerce/compare/v3.3.1...v3.3.2)

**f-commerce is in English only, and a [language pack](docs/languages.md) brings everything of its own language.** The texts were already like that. Now the rest is too, and the download is almost 4 MB smaller.

### Changed

- **The EU notice about the legal guarantee** comes with the language pack. The shop has the English one. The other 23 official ones are ready for the packs, and the tool that builds a pack adds the right one by itself.
- **The words of the text editor** in the admin come with the language pack too, in 66 languages.
- **Grams and kilos**, for **Contents for price per unit > From the weight of each product**, are recognised with the words of the language pack.
- **The search in the lists of the shipping and payment rules** finds names in every alphabet with Latin letters, not only Greek ones.

**After the update:** a shop with another language keeps its notice and its editor, because the update puts them with that language. Then update the language pack in **Extensions > Installer**: from now on it brings its own. A pack that has no notice or no editor shows the English one.

## 3.3.1: Variants follow their main product

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.3.1) · [Changes since 3.3.0](https://github.com/fossasoft/f-commerce/compare/v3.3.0...v3.3.1)

### Corrected

- **A change of a main product reaches its variants**, also when it comes through the [REST API](docs/rest-api.md) or `php fc product update`: price, tax, on and off, brand, weight, pictures, categories, stores and texts. Until now only the form in the admin did that, so a variant could keep an old price. Stock, model, codes and page address stay with each product.
- **What the API or the command line sets for a variant stays.** It is now marked as the variant's own value. Before, the next save of the main product took it back.
- **On and off in the list of products** goes to the variants too, as in the form. A variant that was off by itself stays off.
- **A variant can have a brand of its own.** The switch was there, but the brand of the main product came back when you saved.

**After the update:** nothing changes by itself. Did you change prices of products with variants through the API or the command line before? Open such a product in **Catalog > Products** and save it once: its variants then get its values, except those with a switch that is on. Did a program set other prices for variants? Let it send them again first, or turn on the switch next to the price.

## 3.3.0: Build your product pages

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.3.0) · [Changes since 3.2.0](https://github.com/fossasoft/f-commerce/compare/v3.2.0...v3.3.0)

**The [Page Builder](docs/page-builder.md#product-pages) makes product pages.** One page is for all products, for some categories or for a single product, and each product fills it with its own name, pictures, price and texts.

### Product pages

- **Four ready designs:** classic, large pictures, a story, and short and clear.
- **Thirteen blocks of a product:** pictures (five ways to show them), name, price, buy box, stars, badges, facts, one detail, description, specifications, reviews, related products, and safety with the manufacturer.
- **The buy box is yours to arrange:** the order of its parts, options as lists or as buttons, your own words on the button, and a bar with the price and the button at the bottom of phones.
- **Texts that follow the product.** `Why {name}?` shows the name of each product. Brand, model, category, price, number of reviews and availability work the same way.
- **The nearest page wins:** one for the product, then its category, then the category above, then all products. The list says when another page comes first.
- **Look at it with any product** while you work: one without a picture, one on sale, one with many options.
- **A customer can always buy.** The buy box cannot be deleted or hidden, and when something is wrong with a page, visitors get the product page of the theme.
- **What the law asks for stays:** lowest price, price per unit, recalls, guarantee and safety details show by themselves.
- Dates, drafts, older versions, languages and rights work as on the other pages. Each store can have product pages of its own.

### More in the Page Builder

- **Tabs** and **texts to open**, on every page. They work with the keyboard, and a link to something inside opens them.
- A column can **stay in view** while the others scroll.

### Invoices

- The invoice that you print has your company details from **System > EU law**: legal name, address, register number and VAT number. **System > Features** has a box to leave them out.

### Corrected

- Only somebody who may publish can delete a page that has a date to be published.
- The search fields in the Page Builder tell screen readers when their list is open and which line is chosen.

**After the update:** product pages look as before until you publish one in **Design > Page Builder**. To do without it, switch off **Page Builder for products** in **System > Features**. When you filled in your company details, the printed invoice shows them in place of the address of the store.

## 3.2.0: Features on and off

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.2.0) · [Changes since 3.1.1](https://github.com/fossasoft/f-commerce/compare/v3.1.1...v3.2.0)

**Every part of the shop has a switch**, and the rest of what EU law asks from shops that sell to consumers.

### Features on and off

**System > Features** has a switch for more than 50 parts of the shop: each rule of the EU, reviews, wish list, blog, coupons, returns, Page Builder, REST API and more. [More](docs/features.md)

- **Off is really off.** Pages, links, buttons and menus are gone, in the shop and in the admin. What you saved stays, and is back with one click.
- **Only in some places.** Show the price per unit on the product page and in the cart, but not in lists.
- **Each store by itself.** A store does what the main store does, until you choose something else for it.
- **Not in the EU?** One button switches all rules of the EU off.
- **From the command line** with `php fc feature`, and extensions can add switches of their own.

### Selling in the EU

New in **System > EU law**. [More](docs/legal.md)

- **Terms with every order.** The order keeps your terms, your returns page and the withdrawal form as they were on that day, and the customer gets them by email.
- **Downloads.** Before an order with a download, the customer agrees to get it at once and to lose the 14 days.
- **Before the checkout**, the cart says where you deliver and how to pay.
- **Company details:** legal name, register number and VAT number at the bottom of every page, on the contact page and in emails.
- **Reviews** say how they are checked, and have the mark "Bought here" for real buyers.
- **Recalls.** Take a dangerous product off sale, show the official notice, write to everybody who bought it, and see who was told: **Catalog > Recalls**.
- **Cookies one by one.** Visitors can say yes to statistics and no to advertising. The shop keeps the answers as proof, without names or addresses.
- **Newsletters** have a link that stops them with one click, and a button in Gmail and other mail programs.
- **A copy of personal data** has everything that the shop keeps about somebody, as a file.
- **An accessible shop.** The pages were tested against WCAG 2.1 AA and corrected: names of fields and buttons, a link past the menu, errors tied to their fields, a button that stops moving pictures, and forms that the browser can fill in. The shop writes the statement for you.

### Corrected

- A variant with an extra price for its size showed the price without the extra on the product page and in lists. The cart was right. The price filter and sorting by price count the extra too.
- With more than one store, orders made in the admin and renewals of subscriptions belong to the right store, with its prices, terms and emails.
- When only buyers can write reviews, an order that was never paid or was cancelled does not count.
- Newsletters and offers from **Marketing > Mail** leave out everybody who stopped them, also when you write to all customers.
- Reports of campaign links keep the address of the visitor only after a yes to the cookie question.
- Error messages in the shop stay until you close them, instead of going away after six seconds.
- The keyboard no longer goes back to the top of the page after a button in a form.
- Two pages of the same visitor at the same moment could end in an error page when **Customers Online** was on.

**After the update:** nothing is switched off. The terms with every order, the note in the cart, the question before a download, the sentence above the reviews and the link in newsletters are on at once: switch off what is not for you in **System > Features**. Company details and the accessibility statement show when you fill them in, in **System > EU law**. Themes with templates of their own show everything new by themselves.

## 3.1.1: Contents from the command line

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.1.1) · [Changes since 3.1.0](https://github.com/fossasoft/f-commerce/compare/v3.1.0...v3.1.1)

### Corrected

- `php fc product update 42 --contents=250 --contents-unit=g` said that it saved the product, but did not save the contents. Every field can now have a dash or an underscore.
- The REST API and `php fc` refuse contents without a unit, instead of leaving them out.

## 3.1.0: Prices per unit and product safety

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.1.0) · [Changes since 3.0.0](https://github.com/fossasoft/f-commerce/compare/v3.0.0...v3.1.0)

More of what EU law asks from shops that sell to consumers. [More](docs/legal.md)

- **The price per kilo, litre, metre or piece.** Write what is in the package, and the shop shows the price per unit next to the price: on the product page, in lists, search, cart and checkout. It is the price that the customer pays, also in a sale, for ten pieces or for another size.
- **Many products at once.** Fill in the contents for the products you tick, the same for all or from their weight. You see what changes before you save.
- **Product safety.** Write each maker once in **Catalog > Safety Contacts**, choose it for a brand, and every product of the brand shows who makes it and who answers for it in the EU. The new tab **Safety** of a product has warnings with the words of the EU, manuals as PDF, repair and software updates.
- **The EU notice about the legal guarantee**, in 24 languages, on the product page and above the order button. Shops need it from 27 September 2026.
- **The label GARAN** for makers that give more than two years. The shop fills in the brand, the model and the years.
- **Shop health** counts the products without a maker or without contents, and a filter in the product list finds them.
- **For developers:** the new fields are in the REST API, with `/v1/safety-contacts`, and in `php fc`. Themes with templates of their own get everything by themselves, and can [choose the place](docs/themes.md#templates).

### Corrected

- Requests to delete personal data: the customer gets the email that the request was approved, the list filters by status, and a new request is possible after an old one is finished. New shops delete the data 28 days after the request instead of 180, because the law gives one month.
- When only buyers can write reviews, guests cannot write one any more.
- The product list in the admin showed a price for ten pieces, or one of another customer group, as a sale price.
- The comparison page showed sale prices to visitors in shops where only customers see prices.
- When you delete a product with variants, the variants stay as products of their own.
- Shop health shows a shop name with `&` right.

**After the update:** the guarantee notice shows at once. Turn it off in **System > Settings > Option > Legal** if you do not sell to consumers in the EU. Prices per unit and safety details show when you fill them in. If Shop health says that your **GDPR Limit** is too high, change it on the same page.

## 3.0.0: Page Builder

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v3.0.0) · [Changes since 2.19.0](https://github.com/fossasoft/f-commerce/compare/v2.19.0...v3.0.0)

**Design > Page Builder** builds pages out of blocks, and you see the real page of your shop while you work. [More](docs/page-builder.md)

**The update changes nothing in your shop.** A page looks as before until you open it in the Page Builder and publish it, and one click brings the old page back.

- **Pages:** the home page of each store, information pages, and new campaign pages for an offer or an advertisement.
- **20 blocks:** sections, columns, boxes, headings, texts, pictures, banners, buttons, icons, questions and answers, products, categories, brands and any module.
- **Eight ready designs** for whole pages and 20 ready sections.
- **Drag, click and write.** Move blocks with the mouse, the keyboard or a finger, and write in the page itself. Copy blocks between pages, undo, and look at the page as on a phone, a tablet or a computer.
- **One layout for all languages**, with texts for each. A block can be shown in some languages only, or hidden on phones.
- **Drafts are saved while you work.** Publish now or at a date and time, and go back to one of the last 50 versions.
- **Two people** cannot overwrite each other's work. Preparing pages and publishing them are separate rights.
- **Fast pages.** The server sends finished HTML, and visitors load no script of the builder.
- **For developers:** extensions can [add blocks](docs/extensions.md#blocks-for-the-page-builder), and themes can [change them](docs/themes.md#pages-of-the-page-builder).

### Also new

- An information page can stay out of the menus and the footer: **Show in Menus** in its form.
- The admin's login form works when it is open in two tabs.

**After the update:** Groups that can change the Theme Builder can use the Page Builder and publish. Change this in **System > Users > User Groups**.

## 2.19.0: Selling in the EU

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.19.0) · [Changes since 2.18.0](https://github.com/fossasoft/f-commerce/compare/v2.18.0...v2.19.0)

What EU law asks from shops that sell to consumers. Everything is on after the update; the settings are in **System > Settings > Option > Legal**. [More](docs/legal.md)

- **A button to withdraw from an order.** Shops in the EU need one since 19 June 2026. Customers find it at the bottom of every page, in the order email and on the page of the order, and it works without an account. They get a confirmation by email with the date and time, and the shop tries again when the mail server does not answer.
- **Sales > Withdrawals** shows each statement with its order, if it came in time, and until when to pay back. Answer the customer from there.
- **The lowest price of 30 days.** The shop writes down every price, and in a sale it crosses out the lowest one of the 30 days before. A price that is not lower than before does not show as a sale, and is not on the Specials page. The product form shows the price history. What customers pay does not change.
- **The order button** says "Order with obligation to pay".
- **Visitors can change their answer about cookies** at any time, with a link at the bottom of every page. Both buttons look the same. After a no, the cookies of analytics and advertising are removed. Affiliate and campaign links wait for a yes.
- Themes with their own footer get the new links by themselves. [Put them where you want](docs/themes.md#templates)

### Fixes

- **The cart charges the sale price that the product page shows**, also when the customer's group has its own price for the product. Before, the cart could take the group price.
- The Specials page sorts by price.
- Product lists show a sale from its first minute, and no longer from the next hour.
- Products in the lists "Latest" and "Bestsellers" show their badges.

**After the update:** check that the [cron job](docs/install.md#add-the-cron-job) runs, and let a lawyer read your texts.

## 2.18.0: Email in the setup, and a faster shop

Released 25 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.18.0) · [Changes since 2.17.0](https://github.com/fossasoft/f-commerce/compare/v2.17.0...v2.18.0)

### Setup and email

- **The setup asks for your mail server (SMTP).** It sends a test message and saves the details only when it works. You can skip the step. The command line installer has `--smtp_hostname` and friends. [More](docs/install.md)
- **System > Settings > Mail** has a **Send test email** button that says what is wrong: the server, its certificate, the password or the sender. Security is a choice now, in place of a prefix in the server name.
- The dashboard says so while email is off.
- "More options" in the setup has a clean chevron.
- Mail servers without a login work.

### Speed

- **The first view on a phone is about twice as fast.** On a slow phone the main picture shows after 1.1 seconds in place of 2.2, and nothing moves while the page loads.
- **The cart and the checkout** read everything at once: 39 database queries in place of 133 for a full cart.
- **Large shops:** with 20,000 products and 50,000 orders the product list of the admin opens in 45 ms in place of 150, and `llms-full.txt` in 90 ms in place of 450. New indexes help orders, carts, subscriptions and notifications.
- New shops send compressed pages. In an existing shop, put `5` in **System > Settings > Server > Output Compression Level**, unless your server compresses pages already.

### Security

- The password of the mail account is not sent to the browser any more, and is only used for the server it was saved for.
- The size limit for files from customers is checked by the server too, and one address can send 60 files an hour.
- The parameters for PHP's mail function can only set the sender.
- Pages and emails do not show the PHP version.
- Deleting the `install` folder from the dashboard also deletes what the setup left in the storage folder.
- Certificates for a database with TLS work: they were ignored or refused before.

### Fixed

- In a shop with more than one store, the number of products in a filtered list counted the products of the other stores.
- A discount that makes a product free shows as free in product lists too, not only on its own page.
- Backups of updates download whole when pages are compressed.
- Emails are sent when the mail timeout is empty, and with a mail username that has a character such as `&`.
- Two cart lines that take the same size, for example with a different text, count together against its stock.
- Two pages that load at the same moment do not undo each other's changes to the session, such as a chosen address.
- After an update, a shop with changed copies of core files (Extensions > Modifications) keeps working until they are refreshed.

## 2.17.0: Colour-coded lists

Released 23 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.17.0) · [Changes since 2.16.0](https://github.com/fossasoft/f-commerce/compare/v2.16.0...v2.17.0)

- **Lists for customers and orders.** Make lists with a name and a colour, and put customers or single orders in them. The badges show in both lists and on the pages of the customer and the order, and the filters find everything in a list. A customer's lists show on all their orders. [More](docs/shop-tools.md#colour-coded-lists)
- **Scheduled tasks no longer wait for each other.** A long task can have its own cron line with `--task`, and the same task never runs twice at the same time. Tasks can run every minute. [More](docs/install.md)
- **Extensions can add a choice of their own to a product**, and it stays with the order when you edit it in the admin.

## 2.16.0: Shop health and payment exceptions

Released 23 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.16.0) · [Changes since 2.15.0](https://github.com/fossasoft/f-commerce/compare/v2.15.0...v2.16.0)

- **Shop Health** shows scheduled job results, the last customer order email attempt per store, SQL export results and recent payment activity. Open it from the dashboard or **System > Maintenance**.
- **Sales > Payment exceptions** brings held orders, missing orders, and other discrepancies into one inbox. Review the order and the recorded payment side by side, and use the extension’s existing payment tab when a refund is needed.
- myPOS and Piraeus Bank work with their existing payment records. Other payment extensions can report verified activity, exceptions, refunds and reversals through [the payment monitoring API](docs/extensions.md#reporting-payment-activity).
- A failing scheduled task is recorded without stopping the other due tasks. The cron command returns a failure exit code so the scheduler can report it.

## 2.15.0: Checkout checks

Released 23 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.15.0) · [Changes since 2.14.0](https://github.com/fossasoft/f-commerce/compare/v2.14.0...v2.15.0)

### Checkout

- **Tested on every release.** A new test buys from a fresh shop: several buyers for the last item at the same moment, repeated clicks and bank messages, cancelling and restocking, options, coupons, points and credit. It covers cash on delivery, bank transfer, cheque and free orders, and the myPOS and Piraeus Bank extensions. The shop never sold more than it had, before this version too: the warning in the README was wrong and is gone.
- **The buyer who comes second is told so.** When the last item was just sold, or a coupon, points or credit were used in another order, the cart says that nothing was ordered. Before, the buyer saw the thank-you page.
- **A paid order that cannot go on** gets a note in its history for the shop: send the goods another way, or give the money back.
- Several clicks on the order button make one line in the order history.
- Payment extensions can ask whether an order can still be placed, before the buyer pays. myPOS 1.0.1 and Piraeus Bank 1.0.1 do.

### Fixed

- An option value that the product does not have is refused. Before, it was left out, and its extra price with it.
- An option box that is sent many times counts once.
- A coupon for one use per customer also counts the earlier orders of a guest, by email address.
- Reward points never go above what the products in the cart cost, when the cart got smaller on another device.
- An affiliate gets the commission when the customer paid with store credit, and loses it when the order is cancelled.
- After a coupon, points or a new shipping estimate, delivery and payment are chosen again, so an old price does not stay.
- Two shops on one database server no longer wait for each other's orders.

### Security

- **nginx rules, new and tested.** The old rules could miss scripts in the image folder when they stood below the part for PHP. If your shop runs on nginx, copy [the new rules](docs/install.md#after-you-install).
- **A red warning on the dashboard** when anyone can open the private files of the shop.
- One address can try 30 coupon codes in 10 minutes.
- The updater checks the downloaded file again just before it unpacks it, and asks for the official signature however the name of the official source is spelled.

## 2.14.0: Speed and security

Released 23 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.14.0) · [Changes since 2.13.0](https://github.com/fossasoft/f-commerce/compare/v2.13.0...v2.14.0)

### Faster

- **Big catalogs.** On a test shop with 20,000 products and 500 categories, the home, category, product and cart pages went from about 7 seconds to under 0.05, and search from 7 seconds to 0.07. The pages ask the database far less often: 71 times instead of 503 on the home page.
- **Orders do not wait for the mail server.** Order, account and other mails go out after the page is sent, and a mail server that fails no longer disturbs an order.
- **Database indexes.** The update adds about 35. On a shop with many orders the last step of the update can take a little longer.
- **Browser caching.** CSS and JavaScript carry a version in their address, so browsers keep them until they change. `.htaccess.txt` has new rules for caching and compression. Updates never change your own `.htaccess`: copy the new rules over, or see [the nginx rules](docs/install.md#after-you-install).
- The file cache no longer reads every file name on every page, and the Redis, Memcached and APCu caches clear only what changed. Redis and Memcached leave the keys of other sites on the same server alone.
- `llms.txt`, reports and the dashboard use fewer and quicker queries.

### Security

- A new password logs out every other device, for customers and admin users. Devices that were logged in before the update count from their first visit after it.
- One address can send 10 contact messages, 10 reviews and 5 data requests (GDPR) an hour.
- A page address cannot call an internal method that needs arguments, and exchange rates are only refreshed by the scheduled task.
- The list in the file manager stays inside the image folder.
- Requests that arrive together are counted one by one, so they cannot pass a limit.
- Affiliate payout files keep every value in its own column, and a spreadsheet never reads one as a formula.
- The number of products per page in an address is limited to 100, or the shop's own number when that is higher.

### Fixed

- **Data removal requests waited no time at all.** An approved request is now carried out after the number of days in the settings, as the settings page says.
- An affiliate or campaign visit is counted once per visitor session, not on every page.
- Restoring a backup clears the whole cache.
- A mail that the server refuses is written to the error log.

## 2.13.0: Private GitHub repositories

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.13.0) · [Changes since 2.12.1](https://github.com/fossasoft/f-commerce/compare/v2.12.1...v2.13.0)

### Added

- **Connect GitHub.** A shop can install and update themes and extensions from its owner's private repositories. GitHub makes a read-only app in the owner's own account, for that shop only, and the owner picks the repositories. An access token works too. See [private GitHub repositories](docs/extensions.md#private-github-repositories).
- **Design > Themes works with GitHub.** Add a theme by its address, see on its card when a newer version is out, and update it there.

### Changed

- Update checks compare the version inside the package, not the tag of the release.
- When GitHub cannot be read, the message says why: not found or private, no access, or too many requests.

### Fixed

- The Starter theme always offered an update that then failed.
- The "In use" label on the picture of a theme was hard to read.

## 2.12.1: Tooltips

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.12.1) · [Changes since 2.12.0](https://github.com/fossasoft/f-commerce/compare/v2.12.0...v2.12.1)

### Fixed

- **Tooltips.** The small arrow floated below its bubble in the whole admin and shop. It is joined to it now, and a thin edge keeps the tooltip readable over dark buttons.
- In the shop, a tooltip works again after its button was clicked, opens with the keyboard and closes with Escape, as in the admin.

### Changed

- The README on GitHub is new, with moving pictures and a list of the extensions. The code of the documentation site is no longer in the repository.

## 2.12.0: Shipping and payment rules as cards

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.12.0) · [Changes since 2.11.1](https://github.com/fossasoft/f-commerce/compare/v2.11.1...v2.12.0)

### Added

- **Badges for rules.** A rule that makes shipping or payment free can show a badge on the product page and in the cart, with a text in each language, a colour and an icon. [How it works](https://docs.f-commerce.io/extensions#badges-and-the-free-shipping-bar)
- **The free shipping bar follows your shipping rules**, not only the Free Shipping method. A product, weight or coupon rule that makes shipping free fills it. Its switch is also above the shipping rules.
- **Compare with tax.** A cart value rule can use the prices that customers see. Your existing rules keep comparing before tax.

### Changed

- **Shipping and payment rules moved.** They are in Extensions > Extensions, under the shipping and the payment methods, and no longer in the menu.
- **Rules are cards.** Each says when it applies, what it does to the cost and where. Drag the cards to change their order, turn a rule on or off with its switch, and add or edit it in a window.
- The form shows only the fields that the rule uses, has search for categories and zones, and shows methods by their names. It accepts 4,50 as well as 4.50.

## 2.11.1: ACS Courier in its own repository

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.11.1) · [Changes since 2.11.0](https://github.com/fossasoft/f-commerce/compare/v2.11.0...v2.11.1)

### Changed

- The source of ACS Courier is no longer in the f-commerce repository. It is in [its own](https://github.com/fossasoft/f-commerce-acs-courier), like every other extension. Nothing changes in your shop: ACS Courier was never part of the f-commerce download, and it updates as before.

## 2.11.0: More SEO texts, and every page as text for AI

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.11.0) · [Changes since 2.10.0](https://github.com/fossasoft/f-commerce/compare/v2.10.0...v2.11.0)

### Added

- **More texts for each page, in each language.** A heading, a picture description, and a title and text for sharing. In Marketing > SEO > Pages, in the CSV file, and in the SEO tab of products, categories, brands, information pages, articles and topics. [How it works](https://docs.f-commerce.io/seo#titles-and-descriptions)
- **Every page as text for AI assistants.** Add `.md` to a page's address, such as `/product/red-shoes.md`, and get its facts and text in Markdown. [How it works](https://docs.f-commerce.io/seo#pages-as-text)
- **Your own text for AI assistants.** Write it for any page. Prices and stock are added by themselves.
- **The home page in SEO > Pages**, with its title, description and the new texts.

### Changed

- The update changes two rules in `.htaccess`, so that the `.md` addresses work. If you changed those rules yourself, or use nginx, see [the rules](https://docs.f-commerce.io/install#after-you-install).

## 2.10.0: Orders without stock, shipping by weight

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.10.0) · [Changes since 2.9.1](https://github.com/fossasoft/f-commerce/compare/v2.9.1...v2.10.0)

### Added

- **Order without stock, for each stock status.** Take orders for "2-3 Days" but not for "Sold Out". Before, it was one setting for the whole shop. [How it works](https://docs.f-commerce.io/shop-tools#availability)
- **Free shipping up to a weight.** In the Free Shipping method and in shipping rules. The free shipping bar and labels follow it.
- **Price per extra kilo.** In Weight Based Shipping, above the last rate, and in shipping rules, on top of any method. [How it works](https://docs.f-commerce.io/extensions#cash-on-delivery-and-checkout-rules)

### Fixed

- **Weight in shipping rules.** The quantity was counted twice, so two pieces of 1 kg weighed 4 kg.

## 2.9.1: Fixes

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.9.1) · [Changes since 2.9.0](https://github.com/fossasoft/f-commerce/compare/v2.9.0...v2.9.1)

### Fixed

- **Products without a picture.** Their page showed an error instead of the product.
- **Front page.** It showed an error when a language had no meta keywords in the store settings.
- **Greek in lists.** Some Greek letters were cut in half in the extra lines for robots.txt and llms.txt, and in release notes on the update page.
- **Themes from the command line.** `php fc extension enable theme <code>` said the theme was on, but the store kept its old one. Add `--store=<id>` for another store.

## 2.9.0: Events for analytics

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.9.0) · [Changes since 2.8.0](https://github.com/fossasoft/f-commerce/compare/v2.8.0...v2.9.0)

### Added

- **What visitors do, for analytics extensions.** Product views, searches, cart changes, checkout steps, purchases, new accounts and contact messages, in one form for every extension. [How it works](https://docs.f-commerce.io/extensions#what-visitors-do)
- **Sales from the server.** An extension can report a sale even when the customer does not come back from the bank's page. It works only for customers who accepted cookies.

This is what the new Google, Meta and TikTok extensions use. The shop itself sends nothing to anyone.

## 2.8.0: Shop tools

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.8.0) · [Changes since 2.7.0](https://github.com/fossasoft/f-commerce/compare/v2.7.0...v2.8.0)

### Added

- **Sale campaigns.** Put categories, brands, chosen products or the whole shop on sale between two dates. [How it works](https://docs.f-commerce.io/shop-tools)
- **Colours for availability.** Each stock status can have a colour, on the product page and, if you want, in lists.
- **Custom code.** HTML and scripts for every page, in Design > Custom Code.
- **Visitors and Carts.** Who is in the shop now and what is in open carts. It replaces "Who's Online".
- **Status of many orders at once.** From the order list, with a comment and an email to the customers.
- **Customer flags.** Notes on a customer that show in all their orders, and can hide cash on delivery from them.
- **Export to Excel.** The products of the list, with its filters.
- **Postcodes in geo zones.** For local delivery, or areas a courier does not reach.
- **For extensions.** Settings pages can have product lists, colours and dates, and there is a `fc:consent` event for scripts.

### Changed

- Analytics extensions wait until the visitor accepts cookies, when the shop has the cookie notice.
- The visitors report no longer counts search engines and other bots.
- When a form has an error on another tab, that tab opens.

### Fixed

- Compare and the wish list showed the wrong stock status for products in stock.

## 2.7.0: Invoices

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.7.0) · [Changes since 2.6.0](https://github.com/fossasoft/f-commerce/compare/v2.6.0...v2.7.0)

### Added

- **Receipt or invoice at the checkout.** With company name, VAT number, address, tax office and business activity. [How it works](https://docs.f-commerce.io/invoices)
- **VAT number look up.** VIES, the EU register, checks the number and fills in the company name and address.
- **No tax for EU businesses.** For a valid number from another EU country, if you turn it on.
- **Invoice details in the order.** On the order page, where you can change them, on the printed invoice, in emails, in the customer's account and in the REST API.
- **System > Invoices.** Which details to ask for and how strict to be with VAT numbers.

### Changed

- The checkout offers an invoice after the update. Turn it off in System > Invoices.

## 2.6.0: Storefront

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.6.0) · [Changes since 2.5.0](https://github.com/fossasoft/f-commerce/compare/v2.5.0...v2.6.0)

### Added

- **Design > Storefront.** Settings for everything below. [How it works](https://docs.f-commerce.io/storefront)
- **Cart panel.** The cart slides in from the side, with quantities, totals and suggestions. The menu under the button is still there as a choice.
- **After "Add to cart".** The panel, a pop-up with suggestions, or a short message.
- **Free shipping bar.** How much is left for free shipping, in the cart panel, the pop-up and the cart page.
- **Search while typing.** Products, categories and brands.
- **Filters.** Price, brand, in stock and on sale, next to the category's own filters, on category, search, brand and offer pages.
- **Lists without loading the page.** Filters, order and pages change the list at once. "Load more" and loading while scrolling are choices.
- **Subcategories.** A category can also show the products of the categories under it.
- **Badges.** Sale percentage, new, free shipping, free cash on delivery, few left and sold out.
- **WebP pictures.** Smaller product pictures.

### Changed

- The cart opens as a panel after the update. To keep the menu, choose it in Design > Storefront.
- The Filter module is added to category pages if it was not installed.

### Fixed

- Special offers set as a percentage or an amount off showed that number as the price on the offers page.
- Lists of products show the customer group's price, as the product page does.
- The Filter module's status could not be turned off.

## 2.5.0: SEO

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.5.0) · [Changes since 2.4.3](https://github.com/fossasoft/f-commerce/compare/v2.4.3...v2.5.0)

### Added

- **Marketing > SEO.** Settings, every page with its title, description and address in one list, and redirects. [How it works](https://docs.f-commerce.io/seo)
- **Page addresses.** Written from the name when you save, with Greek and Cyrillic in Latin letters. Changing an address sends visitors from the old one to the new one. Long, old and mixed addresses move to the current one with a 301.
- **Redirects.** 301, 302 and 410, with CSV import for a move from another shop system, and a list of addresses that visitors did not find.
- **Structured data.** Products with variants, price, stock, reviews, delivery and returns; categories, breadcrumbs, articles, questions and answers, the business and the shop's search.
- **Files.** `sitemap.xml` in parts with pictures and languages, `robots.txt`, `llms.txt` and `llms-full.txt`, always up to date.
- **Every page.** Canonical address, `hreflang`, robots, Open Graph and X cards, and verification codes for search engines.
- **CSV.** Export titles, descriptions and addresses in all languages, change them in a spreadsheet and import them.
- **IndexNow.** Off by default. Tells Bing and others when a page changes.
- **For developers.** `SettingForm` makes a settings page for an extension, and the document library has `setRobots`, `setImage` and `addSchema`.

### Changed

- An address that does not exist answers "not found" with the status 404. It showed the home page before.
- The default language is no longer in front of clean addresses. The old ones move with a 301.
- The shop makes `robots.txt` itself. The update removes the old file if you did not change it.

### Themes

A theme with its own copy of `common/header.twig` needs `{{ seo }}` before `</head>`.

## 2.4.3: Store theme choice

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.4.3) · [Changes since 2.4.2](https://github.com/fossasoft/f-commerce/compare/v2.4.2...v2.4.3)

### Fixed

- **Store theme.** The Default Store Theme page no longer shows a status switch. A store uses one theme at a time: choose it on that page, in Design > Themes, or in System > Settings > Store > Theme. The old switch only saved a leftover flag and did not change the shop.

## 2.4.2: Product link tooltips

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.4.2) · [Changes since 2.4.1](https://github.com/fossasoft/f-commerce/compare/v2.4.1...v2.4.2)

### Fixed

- **Product Links.** The remove buttons on categories, filters, downloads, and related products show the same tooltip as the other admin buttons.

## 2.4.1: Product link fields

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.4.1) · [Changes since 2.4.0](https://github.com/fossasoft/f-commerce/compare/v2.4.0...v2.4.1)

### Changed

- **Product Links.** Categories, filters, downloads, and related products show the search field and the chosen items as a compact list. Empty lists stay hidden. Stores use a short checkbox list. Remove is a labelled button.

## 2.4.0: Product list actions

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.4.0) · [Changes since 2.3.3](https://github.com/fossasoft/f-commerce/compare/v2.3.3...v2.4.0)

### Added

- **Product actions.** Each product row has a menu to enable, disable, or delete that product. Delete asks for confirmation in a dialog. The delete button above the list uses the same dialog.

## 2.3.3: Extension installer table

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.3.3) · [Changes since 2.3.2](https://github.com/fossasoft/f-commerce/compare/v2.3.2...v2.3.3)

### Changed

- **Extension Installer.** The package table keeps version and status on one line, gives updates a readable note, and lines the action buttons up. On a narrow screen each package stacks with its labels.

## 2.3.2: Shipping and payment rules menu

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.3.2) · [Changes since 2.3.1](https://github.com/fossasoft/f-commerce/compare/v2.3.1...v2.3.2)

### Fixed

- **Shipping Rules and Payment Rules.** Opening either page now marks that menu item as the current page. Extensions stays marked for the other extension pages.

## 2.3.1: Admin script cache

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.3.1) · [Changes since 2.3.0](https://github.com/fossasoft/f-commerce/compare/v2.3.0...v2.3.1)

### Fixed

- **Admin script cache.** After an update, browsers could keep the old admin script, so the loading bar did not appear. The script address now includes the file date.

## 2.3.0: Admin loading bar

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.3.0) · [Changes since 2.2.2](https://github.com/fossasoft/f-commerce/compare/v2.2.2...v2.3.0)

### Added

- **Loading bar.** The admin shows a thin progress bar at the bottom of the screen while a page loads, a form saves, or a request is still running.

## 2.2.2: Dashboard map and chart

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.2.2) · [Changes since 2.2.1](https://github.com/fossasoft/f-commerce/compare/v2.2.1...v2.2.2)

### Changed

- **Sales Analytics.** An empty period now starts at 0 and counts in whole numbers. The chart fills the card beside the sales map, and says when the period has no orders or customers.
- **Sales Map.** The map and the chart cards share the same height. The zoom buttons are larger and easier to press.

## 2.2.1: Image picker

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.2.1) · [Changes since 2.2.0](https://github.com/fossasoft/f-commerce/compare/v2.2.0...v2.2.1)

### Changed

- **Image picker.** Product, category, settings and the other image fields now show a compact preview with rounded Edit and Clear buttons. Clear is marked as a remove action. On a narrow screen the buttons stack.

## 2.2.0: Cash on delivery fee, shipping and payment rules

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.2.0) · [Changes since 2.1.0](https://github.com/fossasoft/f-commerce/compare/v2.1.0...v2.2.0)

### Added

- **Cash on delivery fee.** Cash On Delivery has a fee that is added to the order when the customer pays on delivery. Leave it at 0 for no fee.
- **Shipping rules and payment rules.** In Extensions, a rule can change a shipping or payment cost from the cart value, cart weight, products or categories, or a coupon. A rule can apply to chosen geo zones and methods. The price can be set, increased, reduced, charged by weight, or added per item.
- **Payment Fee** order total, so the cash-on-delivery fee and payment-rule amounts appear at checkout.
- **ACS Courier** fills cash on delivery for orders paid with Cash On Delivery. Update the ACS Courier extension to 1.0.2.

## 2.1.0: English by default, world currencies, Greek pack

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.1.0) · [Changes since 2.0.0](https://github.com/fossasoft/f-commerce/compare/v2.0.0...v2.1.0)

### Added

- **English only by default.** A new shop starts with English. Other languages are added afterwards.
- **World currencies.** The installer lists the world's currencies, and an update adds any that an existing shop does not already have.
- **Greek language pack** on the [languages page](https://docs.f-commerce.io/languages). Install it from that download or from [fossasoft/f-commerce-greek](https://github.com/fossasoft/f-commerce-greek). It updates the same way as an extension.

## 2.0.0: Admin, extensions and PHP 8.5

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v2.0.0) · [Changes since 1.12.0](https://github.com/fossasoft/f-commerce/compare/v1.12.0...v2.0.0)

### Breaking change

- **PHP 8.5 or newer is required.** Switch both web and command-line PHP before updating. See [Updates](docs/updates.md).

### Added

- A refreshed admin with clearer navigation and tabs, redesigned controls, and empty tables with icons and relevant guidance.
- Extension and package search, extension status labels, and custom icons.
- Direct installation from GitHub releases and opt-in scheduled package updates. See [Extensions](docs/extensions.md).
- [ACS Courier](https://github.com/fossasoft/f-commerce-acs-courier) is available as a separate extension for vouchers, labels and pickup lists.

### Fixed

- PHP 8.5 deprecations in cURL and PDO, plus database lock handling in the PDO installer.
- The updater checks the minimum PHP version declared in new release packages before copying files.

## 1.12.0: no more old pictures

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.12.0) · [Changes since 1.11.0](https://github.com/fossasoft/f-commerce/compare/v1.11.0...v1.12.0)

### Fixed

- **The old OpenCart "no image" picture still showed** in image fields after an update. The new picture was there, but the resized copy kept the same address, so browsers showed the copy they had saved. Resized pictures now have the file's date in their address (`?v=...`), so a changed picture always shows. The theme previews do the same.
- The update removes the OpenCart cart picture and profile picture that early shops still have in `image/catalog/`, if nobody changed them. A store icon or user picture that used them falls back to the f-commerce ones.

## 1.11.0: help links

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.11.0) · [Changes since 1.10.0](https://github.com/fossasoft/f-commerce/compare/v1.10.0...v1.11.0)

### Added

- **Help links in the profile menu** at the top right of the admin: the f-commerce website ([f-commerce.io](https://f-commerce.io)), the [documentation](https://docs.f-commerce.io), the [help center](https://f-commerce.io/help-center) and f-commerce on the [Fossasoft](https://fossasoft.com) website.

## 1.10.0: themes

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.10.0) · [Changes since 1.9.0](https://github.com/fossasoft/f-commerce/compare/v1.9.0...v1.10.0)

### Added

- **Design > Themes**: upload a theme package (`.fcmod.zip`), choose it for each store, open its settings, update it by uploading a newer version, and remove it. A theme that a store uses cannot be removed. [More](docs/themes.md)
- **Store themes work in the shop**: the active theme's stylesheet and script load on every page, and its copies of templates replace the default ones. Templates edited in the Theme Editor still come first.
- **The Starter theme** (`starter.fcmod.zip`, attached to the release): warm colours, rounder corners and its own footer. Copy it from `themes/starter/` to make your own.
- **How to make a theme**: files, `install.json`, the admin controller, design tokens, template copies, adding data with events, testing and publishing. [More](docs/themes.md#make-a-theme)

### Changed

- The default profile picture in the admin is a fossa, and shows sharp on high-resolution screens.

### Fixed

- **Admin menus and pop-ups** open next to their buttons: the account, notification and language menus, the action menus in product and customer lists, autocomplete lists, tooltips and the dashboard chart labels. Escape closes menus and dialogs.
- **Admin pages on phones and tablets**: list filters, product form tabs, option, banner and custom field tables, order, subscription and return tables, the File Manager toolbar, the REST API page, the Theme Builder panel and the sales map search fit the screen.
- **Shop menus and tooltips**: the account, currency and language menus open towards the inside of the page, tooltips have arrows, and the affiliate tracking suggestions open under their field.
- **Shop on phones**: the cart and its totals fit the screen, the compare table scrolls inside the page, and the list view of a category keeps its buttons together.

## 1.9.0: checkout options, File Manager

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.9.0) · [Changes since 1.8.0](https://github.com/fossasoft/f-commerce/compare/v1.8.0...v1.9.0)

### Changed

- **Shipping and payment methods are radio buttons** on the checkout page, instead of a box with a Choose button that opened a window. The options show as soon as the customer's details and address are in, the first one is selected and saved, and picking another saves it straight away. Until then the checkout says what is still needed.
- **Admin page titles** read `F-Commerce | page name`, such as `F-Commerce | Products`.
- The last OpenCart pictures are gone: the "no image" and placeholder pictures, the default profile picture and the preview of the default theme are new. Three unused OpenCart pictures are removed.

### Added

- **File Manager** in the admin menu: the image manager as a page of its own, to upload images, make folders, open them and delete files without opening a product first.

### Fixed

- Checkout requests no longer run at the same time as the order summary reload. The shop writes the whole session at the end of each request, so a reload could undo the shipping options just found.
- A failed checkout request no longer stops the ones after it.

## 1.8.0: Fossasoft demo shop

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.8.0) · [Changes since 1.7.0](https://github.com/fossasoft/f-commerce/compare/v1.7.0...v1.8.0)

### Changed

- **New demo products.** The demo shop (the installer's demo products, or `--demo 1`) now sells Fossasoft goods instead of old computers and phones: the Small Fossa Box, the Big Fossa Box, the Fossa Shirt, Hoodie, Cap and Mug, a sticker pack and a notebook, in three categories (Boxes, Apparel, Accessories) under the brand Fossasoft. All pictures are new.
- The demo shows what a shop can do: a size option on the shirt, hoodie and big box, a sale price on the hoodie, a lower price for three or more big boxes, reward points, product details, related products, a homepage slideshow and a category banner.
- The Greek and French language packs translate the demo products, categories and banners too.
- The old demo pictures and the logos of other companies are gone from the release, and the release zip is about 4 MB smaller.

### Upgrade notes

- Updates never touch `image/catalog/`, so a shop that still shows the old demo products keeps their pictures. Nothing else changes for existing shops.

## 1.7.0: English install, language packs

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.7.0) · [Changes since 1.6.0](https://github.com/fossasoft/f-commerce/compare/v1.6.0...v1.7.0)

### Changed

- **Installs are English only.** The installer, the shop and the admin start in English, with English data. The installer no longer asks for a language, and `--language` only takes `en-gb`.
- **Greek and French are language packs:** `greek.fcmod.zip` and `french.fcmod.zip`, on each release next to the zip. Upload one in Extensions > Installer, then install it in Extensions > Extensions > Languages. A pack adds the language, its flag, the shop and admin texts, and Greek or French names for order statuses, countries, zones and the other built-in lists. See [languages](docs/languages.md).
- **Several languages in one shop:** install as many packs as you like. Visitors switch with the flag menu, and System > Settings sets the default for the shop and for the admin.
- Uninstalling a pack turns its language off but keeps your translated products and lists, so installing it again brings them back. The language of the admin or of a store cannot be uninstalled.
- Packs have the f-commerce version and update from the f-commerce releases, in Extensions > Installer.

### Added

- `tools/language-pack/pack.mjs` starts a new pack from the English files (`new`), lists missing texts (`check`) and builds the `.fcmod.zip` (`build`). `./build.sh` builds every pack in `languages/` with each release.
- The French texts that were missing: password reset on the admin login, the storage move message, the layout errors for articles and topics, and French for the date picker and editor.

### Fixed

- `php fc core verify-checksums` no longer lists language files that earlier releases had and that the shop still uses.

### Upgrade notes

- **Shops in Greek or French keep working.** The 1.6.0 updater removes files that a release no longer has, so the 1.7.0 update puts the Greek and French files back from the backup it makes, for every language the shop has. Install the language pack afterwards to keep getting its updates: it takes over the language as it is, with no duplicate and no lost translations.
- Updates no longer remove the files of any language other than English.

## 1.6.0: sales map by region

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.6.0) · [Changes since 1.5.0](https://github.com/fossasoft/f-commerce/compare/v1.5.0...v1.6.0)

### Added

- **Sales map by region.** The dashboard's world map is now the Sales Map. In its settings, choose countries, such as Greece and Cyprus, and the card shows only them, split into their regions: the 13 Greek regions and Mount Athos, the 6 Cyprus districts, US states, Italian provinces, German states and so on, for 238 countries. Regions are coloured by orders or by sales, and pointing at one shows its numbers. See [the sales map](docs/admin.md#the-sales-map).
- Next to the map: the top regions, and the orders the map cannot show (no region, or a region without a shape).
- A period for the map: all time, the last 12 months, 30 days or 7 days. It also works on the world map.
- Zoom buttons, dragging and double-click zoom. Light and dark mode follow the admin.
- Choose whether orders count for their shipping or their payment address.
- `tools/map-data/` builds the region shapes from Natural Earth (public domain) and, for Cyprus, geoBoundaries (OpenStreetMap, ODbL).

### Fixed

- The world map showed nothing for shops whose checkout does not ask for a payment address: orders now fall back to the shipping address.

## 1.5.0: signed releases

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.5.0) · [Changes since 1.4.0](https://github.com/fossasoft/f-commerce/compare/v1.4.0...v1.5.0)

### Security

- **Releases are signed.** Each release has a `.sig` file next to the zip: an Ed25519 signature of the version and the zip's SHA-256. The updater (in the admin and `php fc core update`) checks it with the public key built into f-commerce before it downloads anything, then checks the zip against the signed checksum. A changed zip, or an older release offered as a new one, is refused. Shops need the PHP extension sodium for updates. See [signed releases](docs/updates.md#signed-releases).
- A fork that ships its own builds can enter its own public key in System > Maintenance > Updates.
- Signed API requests are remembered in a database table (`api_replay`) instead of the cache, so a request cannot be replayed after the cache is emptied or with a cache that does not keep entries.
- The password reset email is sent after the page has been answered, so the page takes as long for an email address that has an account as for one that has none. Before, timing the page could tell which addresses belong to customers or admin users.

### Upgrade notes

- The update from 1.4.0 to 1.5.0 is not checked against a signature, because the 1.4.0 updater does not know about signatures yet. Every update after it is.
- The update adds the `api_replay` table on its own.

## 1.4.0: command line

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.4.0) · [Changes since 1.3.1](https://github.com/fossasoft/f-commerce/compare/v1.3.1...v1.4.0)

### Added

- **`php fc`, the f-commerce command line**, for looking after a shop over SSH and in scripts. See [command line](docs/cli.md).
  - `core`: version, check for updates, update, database update, and `verify-checksums`, which compares the core files with the release and lists PHP files that do not belong.
  - `db`: tables, size, queries, export and import (in the backup format of the admin).
  - `cache flush`, `maintenance on|off|status`, `cron list|run|enable|disable`.
  - `setting list|get|set|delete` and `search-replace`, which also finds HTML-escaped and JSON-escaped copies of the text.
  - `user`: list, create, update, delete, reset passwords (a strong one is made when none is given) and unlock locked out users.
  - `captcha`: status, keys, pages, on and off. `php fc captcha disable --admin-only` gets you back into a locked admin.
  - `package` (add, install, update, check, uninstall, delete) and `extension` (install, uninstall, enable, disable).
  - `theme`: export and import Theme Builder settings, presets and reset.
  - `product`, `order` and `customer`, with the same fields as the REST API. `order status` moves stock, coupons, points and credit like the admin's order page.
  - `install`: the command line installer.
  - Every command has help (`php fc help <command>`), and output as a table, JSON, CSV, YAML, ids or a count.
  - Commands go through the admin's own controllers and models, so its checks apply: rights, password rules and the backup format. `--user` runs a command as a user with fewer rights.
- `cron.php --task=<code>` runs one task now.

### Fixed

- Admin user passwords had no minimum length when the "user password length" setting was empty: the minimum is now 8.
- The admin user form showed "%s" and "%d" instead of the password rules when a password was too short.
- Updates now copy root files without an extension (the new `fc` file). The 1.4.0 upgrade copies `fc` when you update from 1.3.x.

### Security

- The `.htaccess` and nginx rules also keep the web server from sending the `fc` file.

## 1.3.1: security fixes

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.3.1) · [Changes since 1.3.0](https://github.com/fossasoft/f-commerce/compare/v1.3.0...v1.3.1)

Fixes from a third Codex review of the 1.3.0 security work. **Every shop on 1.3.0 should update.**

### Security fixes

- **Orders:** an order being edited during checkout is now changed under the same lock as order confirmation, so its products and totals cannot change while it is being confirmed. If an error stops an order half way, the lock is always given back, so other customers are not kept waiting.
- **Coupons, points and credit with "override":** an order status set with override still skips the stock check, but coupons, reward points and store credit are checked first, so order emails and statistics always see the status the order really gets.
- **Two-factor codes:** every try is counted before the code is compared, so many tries sent at the same moment cannot get past the limit of 3.
- **Returns:** an order placed from an account can only be returned by that customer, logged in. When two different products on the order match the form equally well, the return is refused instead of picking one.
- **Moving the storage folder:** if a config file can only be written in place, the original is kept first and the result is read back. If anything fails, both files are put back and checked, and the old folder is kept. The next page no longer fails because PHP still had the old config file cached.

### Fixed

- **Subscriptions:** the renewal task skipped ordinary subscriptions with a fixed number of payments and subscriptions without an end. Each due renewal is now claimed (moved to its next date and counted) before it is charged, so it is never charged twice, and one that a stopped run did not reach is still due next time. Half-month plans work. One failed renewal no longer stops the others.
- The admin password reset link works for email addresses with a `+` in them.
- After a PHP error the admin went to `admin/error.html`, which does not exist. It now shows the shop's error page.

## 1.3.0: security update and captcha

Released 22 December 2026. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.3.0) · [Changes since 1.2.0](https://github.com/fossasoft/f-commerce/compare/v1.2.0...v1.3.0)

The whole code base was reviewed for security by three separate AI audits (two Claude Opus reviews, one of the shop and one of the admin, and a Grok review). The fixes were then reviewed by Codex, and its findings were fixed too. **Every shop should update.** Read "Upgrade notes" below first.

### Added

- **Google reCAPTCHA** (v2 checkbox, v2 invisible, v3 score) and **Cloudflare Turnstile**, ready to use. See [captcha](docs/captcha.md).
  - Protect register, guest checkout, reviews, blog comments, returns, contact, customer login and customer forgotten password, plus the **admin login and admin forgotten password**.
  - The secret key is never sent back to the browser after saving.
  - A **Test** button checks your keys against Google or Cloudflare, and a card shows which pages are protected.
  - Tokens are checked for the domain, the form they were made for and, for v3, the score.
  - `define('FC_ADMIN_CAPTCHA', false);` in `admin/config.php` gets you back in if a wrong key locks the admin.
- Admin login limits: 5 failures per user and address, 20 per address and 50 per user in 15 minutes. New table `user_login_attempt`.
- `TRUSTED_PROXIES` in `config.php`: the only proxies whose forwarded address is believed. `TRUSTED_PROXY_HEADER` picks the header (`X-Forwarded-For` by default, `CF-Connecting-IP` behind Cloudflare).
- Security headers on every page: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, a basic `Content-Security-Policy`, and `Strict-Transport-Security` on HTTPS.
- `image/.htaccess` stops scripts from running in the image folder on Apache.
- `system/upgrade/1.3.0.php`: makes the cron key, fills an empty encryption key, and records the captcha files.
- Documentation: [captcha](docs/captcha.md), and new sections in [security](docs/security.md) and [install](docs/install.md).

### Security fixes

Critical and high:

- **Routes:** a crafted `route` could reach controller methods that were never meant to be called from the web. Routes must now match a strict pattern, and invalid names are refused instead of cleaned.
- **Scheduled tasks:** `cron.php` and the `cron/cron` route could be run by anyone. `cron.php` now runs only from the command line. The web address needs the secret cron key, and two runs never overlap.
- **Installer:** some installer steps could be reached without the ownership code.
- **Stored XSS in the admin:** names and addresses sent from the shop (returns, orders, subscriptions, product options, custom fields) could run script in the admin through the order and return forms.
- **Template injection:** theme templates edited in the admin could run PHP. They now run in a Twig sandbox, are checked before saving, and Twig debug is off. Twig is updated to 3.32.
- **Admin privilege escalation:** a user with access to user accounts could put themselves or others in a group with more rights. Nobody can now give rights they do not have, nor change their own group.
- **Updater rights:** the settings permission opened more of the updater than meant.
- **Backups:** a restore could run any SQL. It now runs only lines in the exact format backups are written in (`TRUNCATE`, and `INSERT` with quoted values), on shop tables. Sessions and the user, login, setting, extension and API tables need the user permission right too. Skipped lines are counted and reported. Backup files must end in `.sql` and get random names.
- **Spending twice:** reward points, store credit and coupons were not checked again when an order was confirmed, and two requests at once could confirm the same order. All are now checked at confirmation, one order at a time, and an order is never changed without that lock. If one of them fails, the ones already redeemed are undone and no stock is taken. Stock is checked again for the whole order, including variants and options.
- **Returns** could be filed against anyone's order. The order must now belong to the email address, and to the customer when logged in, the product must be in it, and no more can be returned than was bought.
- **API replay:** a signed internal API call could be sent again. Each signature now works once, checked under a lock.

Medium and low:

- Session ids change at every login and logout, and unknown session ids from a cookie are replaced (session fixation). A guest's cart moves with the new session.
- Forged `X-Forwarded-For` headers could hide the real address from logins and limits.
- Password resets no longer show which emails have accounts, and are limited per address and per email, in the shop and the admin.
- Customer login limits count failures over all addresses, within the last hour.
- Admin and customer two-factor codes expire after 10 minutes, allow 3 tries over all devices, are counted in SQL, and the unlock link only accepts unlock codes. The unlock page counts tries the same way, so nobody is stuck between the two.
- Open redirects after login, language and currency changes: only addresses on your own shop are followed, and the customer token is never added to another site's address.
- Uploads refuse files that could run or render as a page, in every part of the name, and check the real content. File manager images must be real images, and deleting can no longer empty the whole image folder or follow links out of it.
- Autocomplete answers in the admin no longer include password hashes, salts or tokens.
- A REST key can only get scopes its maker has rights for. Calls without a valid key are logged only while the API is on, and are capped.
- Theme builder CSS could break out of its `<style>` element. The log viewer, the online report and the translation form escaped names and links badly.
- Extension updates no longer overwrite shop files they did not install.
- Moving the storage folder checks that every file was copied, by content, and that both config files were written, before deleting anything.
- PHP errors are no longer shown to visitors. `define('FC_DEBUG', true);` shows them while developing.
- The REST API no longer sends `Access-Control-Allow-Origin: *` from the shop.
- Tokens are compared in constant time. Input is escaped with `ENT_QUOTES`, so single quotes are escaped too.
- Cart quantities below 1 are refused.
- Captcha answers must name the right form and come from your domain. Only the providers' public test keys skip those checks.
- Running a scheduled task by hand uses the same lock as scheduled runs.
- Legacy password checks use constant-time comparison, and unknown admin usernames take as long as known ones.

### Changed

- Saving System > Settings no longer wipes the encryption key and the cron key.
- **Admin password reset works again.** It failed on a column the user table does not have.
- The subscription task no longer runs on every cron call. Like every other task, it runs only when it is turned on in Extensions > Cron Jobs.
- `cron.php` on the command line works: it did not load Twig.
- The cron page in Extensions > Cron Jobs shows the web address with its key.
- Product filters used a fixed `fc_` table prefix; they now use the shop's prefix.
- New folders are made with `0755`, not `0777`.
- Release zips leave out the chart library's examples and build files.

### Removed

- `scssphp` and its libraries: nothing used them.
- `system/helper/bbcode.php`: nothing used it.

### Upgrade notes

- **Cron over the web:** if your hosting calls `cron.php` or `index.php?route=cron/cron` by web address, that stops working. Run `php cron.php` from the command line, or use the new address with `&key=` from Extensions > Cron Jobs.
- **Behind Cloudflare or a proxy:** add `TRUSTED_PROXIES` to both config files, see [security](docs/security.md#behind-a-proxy-or-cloudflare). Without it, every visitor seems to come from the proxy, and login limits may lock out many people at once.
- **Subscriptions:** if you sell subscriptions, turn on the **subscription** task in Extensions > Cron Jobs. It used to run on every cron call even when turned off.
- **nginx:** add the new rules in [install](docs/install.md#after-you-install).
- **Custom themes** that call PHP functions or objects from Twig templates edited in the admin now fail the sandbox. Templates in theme files on disk are not sandboxed.

## 1.2.0: updates, theme builder, REST API

Released 21 December 2026, 23:10 UTC. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.2.0) · [Commit 125d27f](https://github.com/fossasoft/f-commerce/commit/125d27f85d546dd16e9945dd14c47c7d8430b785) · [Changes since 1.1.0](https://github.com/fossasoft/f-commerce/compare/v1.1.0...v1.2.0) · 222 files changed, 8,814 lines added, 748 removed

### Added

- **Core updates from GitHub releases** at System > Maintenance > Updates.
  - Checks the latest release at most twice a day. The result is kept in `system/storage/update/latest.json`. The dashboard shows a notice when a new version is out.
  - Downloads the release zip and checks it against the SHA-256 checksum GitHub publishes. A release without a checksum cannot be installed.
  - Runs in five steps, each in its own request, so slow hosting does not time out: download, unpack and check, back up, copy, finish.
  - Backs up every file it replaces or removes to `system/storage/update/backup/`, and turns on maintenance mode while it copies.
  - Writes each file next to the old one and then renames it, so no visitor gets half a file.
  - Removes files that older versions had and the new one does not, but only when nobody changed them. It knows them from `system/manifest.json`, which lists every file in the release with its hash, and every file removed since 1.0.0.
  - Lists core files that were changed on your shop before it replaces them.
  - Backups can be restored, downloaded or deleted from the same page.
  - Finds a renamed `admin/` folder and a storage folder moved out of the web folder.
  - Never touches `config.php`, `admin/config.php`, `.htaccess`, plugins, themes, images, uploads or settings.
  - Settings: turn checks off, and follow another GitHub repository (your own fork).
  - **Update the database** button for updates done by hand: adds new tables and columns and runs the version's upgrade script. It is safe to press more than once.
- **Update sources for plugins and themes** in Extensions > Installer.
  - Each extension can follow its own GitHub releases (`github:owner/repository`) or a JSON file over `https://` with a version, a download link and a sha256.
  - The source comes from the package's `install.json`, or the admin can set it by hand. A source set by hand is never replaced by the package's.
  - **Check** and **Update** buttons for each extension. Updates keep the extension's settings and back up its old files.
  - Uploading a newer package of an installed extension updates it.
- **Theme builder** at Design > Theme Builder.
  - 8 presets.
  - Light and dark colours: background, text, primary, accent, borders and more.
  - Corner radius, font, base text size and page width.
  - Colour mode: light, dark, or follow the visitor's device.
  - Custom CSS, which cannot close its `<style>` element.
  - Import and export as JSON, and a reset to the defaults.
  - Live preview of the real shop at desktop, tablet and phone sizes.
  - The shop prints the theme as one small `<style id="fc-theme">` element, only when it differs from the defaults.
- **REST API** at `admin/rest.php/v1`, managed at System > REST API.
  - Endpoints for the store, products, categories, manufacturers, customers and orders, including order status changes that handle stock, reward points and emails like the admin does.
  - Filters, paging and sorting on every list.
  - Keys stored as SHA-256 fingerprints and shown once. Each key has read and write scopes, an optional IP list, an expiry date, and can be turned off.
  - Rate limit per key, with `Retry-After` and `X-RateLimit-*` headers.
  - CORS only for the browser origins you allow.
  - Errors as `application/problem+json`, never with code or paths.
  - Request log with filters, kept for the number of days you choose.
  - Explorer that sends real requests and shows the answer, the time and a `curl` line.
  - OpenAPI 3.1 file to download, made from the same list of endpoints the API uses.
- **SVG flags** for English, Greek and French, the same size and shape everywhere in the shop and the admin.
- **Documentation** in `docs/`: install, admin, languages, theme builder, extensions, updates, REST API, security and development.
- `tools/manifest.py`, run by `build.sh`, writes `system/manifest.json`.
- `system/upgrade/1.2.0.php`: the upgrade script for this version.

### Changed

- The extensions area is called `plugin` in the code (`admin/controller/plugin/`). Its pages and permissions moved from `marketplace/...` to `plugin/...`.
- The upgrade script moves user group permissions from the old pages to the new ones, and gives groups that manage settings the REST API, update and theme builder pages. It also renames saved event actions.
- Users who may change settings may open System > Maintenance > Updates.
- New installs grant `tool/rest`, `tool/update` and `design/theme_builder` to the Administrator group.

### Removed

- Every link to and page for the old public marketplace, its adverts and its API settings. Extensions are installed by hand only.
- The old upgrade page (`tool/upgrade`), replaced by the updater.

### Fixed

- Settings saved as an empty value now fall back to their defaults (REST log, rate limit, update checks).
- The REST API no longer sends the framework's blanket `Access-Control-Allow-Origin: *` header. Only the origins you allow get CORS headers.

### Upgrade from 1.1.0

1.1.0 has no updater, so this one update is done by hand:

1. Back up the database and the shop files.
2. Upload the contents of the `f-commerce` folder over your shop, but leave out `install/`, `config.php`, `admin/config.php` and `image/catalog/`.
3. Open System > Maintenance > Updates and press **Update the database**.

Later versions update from that page with one click.

### Files

| File | Size | SHA-256 |
|---|---|---|
| [f-commerce-1.2.0.zip](https://github.com/fossasoft/f-commerce/releases/download/v1.2.0/f-commerce-1.2.0.zip) | 16,791,016 bytes | `1cb4c3a80b893c005f7171bfafddc931fd291cd6aafb3989ff124d82210ed92d` |
| [f-commerce-1.2.0.zip.sha256](https://github.com/fossasoft/f-commerce/releases/download/v1.2.0/f-commerce-1.2.0.zip.sha256) | 87 bytes | `7b3b756297202c5a1752ed92fd3e39ff75327df27a89ef09659ce69e47dc60fe` |

## 1.1.0: Greek

Released 21 December 2026, 22:14 UTC. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.1.0) · [Commit 6dc6fcc](https://github.com/fossasoft/f-commerce/commit/6dc6fcc7e7983eefb33c6c4cd1243d27a7623b1f) · [Changes since 1.0.0](https://github.com/fossasoft/f-commerce/compare/v1.0.0...v1.1.0) · 311 files changed, 16,327 lines added, 9 removed

### Added

- **Greek (`el-gr`)** for every screen of the shop and the admin, and for the built-in payment, shipping, report, total and module extensions: about 5,000 lines of text.
- **Greek starting data** in `install/fcommerce-el-gr.sql`: order, stock, return and subscription statuses, all country names, the 13 Greek regions and Mount Athos, information pages, user groups, currency names, tax classes and demo categories.
- **Greek flag** in the language menus.
- **Shop language in the installer.** The shop details step has a "Shop language" choice: English, Ελληνικά or Français. English stays the default. The installer itself stays in English.
- `--language` for the command line installer (`en-gb`, `el-gr` or `fr-fr`). A wrong value is refused with a clear message.

### Checked

- Every Greek file has the same keys as the English one, with the same `%s` markers and HTML tags.
- Web and command line installs in Greek, and an install from the release zip.
- All 68 admin pages and their add forms in Greek: no errors, no raw text keys, no English labels.
- A guest order with cash on delivery in Greek.

### Not translated

- The long descriptions of the demo products. They are sample data.

### Files

| File | Size | SHA-256 |
|---|---|---|
| [f-commerce-1.1.0.zip](https://github.com/fossasoft/f-commerce/releases/download/v1.1.0/f-commerce-1.1.0.zip) | 16,514,266 bytes | `07b6db4778ff4aa3d3dbb0cdcd19798eab656f301c5f96e9bc915a839993e3b3` |

## 1.0.0: first release

Released 21 December 2026, 21:54 UTC. [Release](https://github.com/fossasoft/f-commerce/releases/tag/v1.0.0) · [Commit fe05f9a](https://github.com/fossasoft/f-commerce/commit/fe05f9a847f73884b1ed9593f8e14e385a77eda2) · [Browse the code](https://github.com/fossasoft/f-commerce/tree/v1.0.0) · 3,732 files, 569,496 lines

### Added

- **f-commerce:** free, open source shop software under the GNU GPL version 3, with the Fossasoft wolf mark. Catalogue, cart, checkout, customers, orders, reports, multiple stores, languages and currencies, and extensions.
- **A new design in the shadcn style**, without React. New CSS for the admin, the shop and the installer, built from `design/tokens.css` and `design/components.css` by `design/build.mjs`. The admin has light and dark modes.
- **Inter** as the font, served from the shop itself, and **Lucide** icons, built into one icon font by `design/icons.mjs`.
- **An installer like WordPress**, in English.
  - Starts by itself when the site is opened.
  - Proves the site is yours with a code from a file on your server.
  - Never deletes existing tables, and stops when the database already has a shop.
  - Can continue after it was interrupted.
  - Command line installer `install/cli_install.php`, which reads passwords from the environment so they do not show in the process list.
- **Own names in the code:** the `Fcommerce\` PHP namespace, the `fc_` table prefix, the `FCSESSID` session cookie and the `.fcmod.zip` extension package.
- **English and French** for the shop and the admin.
- `build.sh`, which builds the design and makes `dist/f-commerce-x.y.z.zip` and its `.sha256` file.

### Removed

- Every call to other servers: the old marketplace, adverts, the old update check and usage reports.

### Security

- Free checkout checks the order total again when the order is confirmed. Before, removing reward points after choosing free checkout could confirm an order that had to be paid.
- The installer never deletes existing tables.
- `.htaccess.txt` blocks the storage folder (logs, backups, sessions), templates and `.ini`, `.log` and `.txt` files on Apache. The README gives the rules for nginx.

### Known limits

- If two people buy the last item at the same moment, both orders are accepted.
- No one-click update. It came in 1.2.0.

### Files

| File | Size | SHA-256 |
|---|---|---|
| [f-commerce-1.0.0.zip](https://github.com/fossasoft/f-commerce/releases/download/v1.0.0/f-commerce-1.0.0.zip) | 16,160,578 bytes | `19d05ca74f544a27a0775743261a8012407e1b080db5e4326d9058c2ef1ccc92` |
