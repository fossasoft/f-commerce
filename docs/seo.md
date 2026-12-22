# SEO

Everything search engines, social networks and AI assistants need is part of f-commerce. It is in **Marketing > SEO**: **Settings**, **Pages** and **Redirects**.

## First steps

1. Open **Marketing > SEO > Settings**. The line at the top tries `robots.txt`, `sitemap.xml` and `llms.txt` on your server. When they work, press **Turn on clean addresses**. When they do not, rename `.htaccess.txt` to `.htaccess` on Apache, or add [the nginx rules](install.md#after-you-install).
2. Fill in **Business** and **Delivery and returns**.
3. Open **Pages** and press **Write missing addresses**. Then go through the problems above the list, such as "No description".
4. In [Google Search Console](https://search.google.com/search-console) and [Bing Webmaster Tools](https://www.bing.com/webmasters), add your shop, paste the code each one gives you in **Search engines**, and send them the address of your `sitemap.xml`.

## Page addresses

With clean addresses on, a product is at `/product/red-shoes` and not at `index.php?route=product/product&product_id=42`.

- **One address for each page.** Long, old and mixed addresses move to the current one with a 301. A product has one address, whichever category the visitor came from.
- **Languages.** Pages in the default language go without the language in front. Other languages have it: `/el-gr/product/red-shoes`. To change `el-gr` to `el`, edit it in Design > SEO URL.
- **Changing an address** is safe. The shop remembers the old one and sends visitors to the new one.
- **Empty addresses** are written for you from the name when you save. Greek and Cyrillic become Latin letters: "Βάση Στήριξης" is `vasi-stirixis`.
- An address that does not exist answers "not found" with the status 404.

## Titles and descriptions

**Marketing > SEO > Pages** lists every product, category, brand, information page, article and topic with its title, description and address. Click a problem to see only the pages that have it. The pencil opens a preview of the search result.

**Export CSV** gives you all of it in one file, for all languages. Change it in a spreadsheet and bring it back with **Import CSV**. The columns `type`, `id` and `language` say which page a line belongs to. You may delete columns that you do not want to change.

A page without a description gets the start of its text.

## Redirects

Use **Marketing > SEO > Redirects** when you move from another shop system. Add them one at a time, or import a CSV file with the old and the new address on each line:

```csv
/old-category/red-shoes.html,/product/red-shoes
https://shop.example/sale,/specials
/closed-page,,410
```

The third column is the kind: 301 (the default), 302, or 410 for a page that is gone. **Missing pages** lists the addresses that visitors asked for and did not find, with a button to make a redirect.

## What each page has

| | |
|---|---|
| Canonical address | On every page that search engines may keep |
| `hreflang` | Links between the same page in each language, with `x-default` |
| Robots | The cart, checkout, account, search, comparison and filtered lists are kept out of search engines |
| Open Graph and X cards | Title, description, picture, price and stock when someone shares the page |
| Structured data | See below |

Structured data ([schema.org](https://schema.org), JSON-LD) covers:

- `Organization`, or the kind of shop you choose, with address, opening hours, profiles and return policy
- `WebSite` with the shop's search
- `Product` with price, sale price and its end date, stock, brand, SKU, MPN, barcode, attributes, weight, reviews, delivery cost and time, and returns
- `ProductGroup` for products with variants
- `CollectionPage` and `ItemList` for categories, brands and offers
- `BreadcrumbList`, `BlogPosting`, `ContactPage`
- `FAQPage`: a heading that ends in a question mark, with the text under it, becomes a question with its answer. This works in products, categories, information pages and articles.

Test a page with Google's [Rich Results Test](https://search.google.com/test/rich-results).

## Files

| File | |
|---|---|
| `sitemap.xml` | Lists a sitemap for products, categories, brands, information pages and articles, with pictures and languages |
| `robots.txt` | Keeps robots out of the cart, the account and sorted lists, and names the sitemap. Your own lines go at the end. |
| `llms.txt` | A short guide for AI assistants: delivery, returns, categories, products with prices and stock, pages |
| `llms-full.txt` | The same with full texts |

The shop writes them when they are asked for, so they are never out of date. A real file with the same name in the shop's folder wins.

In **AI assistants** you choose which AI services to ask to stay out. Blocking a service that gives answers and links keeps your shop out of those answers.

**IndexNow** (Search engines) tells Bing and others about each page you add or change. It sends them only the address.

## For developers

The head of the page comes from `catalog/controller/common/seo.php`, and works out what the page is from its address. An extension can add to it before the header is made:

```php
$this->document->setRobots('noindex, follow');
$this->document->setImage($this->config->get('config_url') . 'image/catalog/lookbook.jpg');
$this->document->addSchema('event', ['@type' => 'Event', 'name' => 'Open day', 'startDate' => '2027-05-01']);
```

A theme with its own copy of `common/header.twig` needs this line before `</head>`:

```twig
{{ seo }}
```
