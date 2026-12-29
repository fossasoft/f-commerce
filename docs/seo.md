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

Each page can also have, in each language:

| | |
|---|---|
| Heading | The large title at the top of the page, when it should not be the name |
| Picture description | The `alt` text of the page's pictures, for search engines and people who cannot see them |
| Title and text when shared | What Facebook, Viber, WhatsApp and the like show |
| Text for AI assistants | See [Pages as text](#pages-as-text) |

They are in the same window, in the CSV file (`heading`, `image_alt`, `share_title`, `share_description`, `ai_text`), and in the **SEO** tab of each product, category, brand, information page, article and topic. Empty ones use the name, the title and the description. The home page is under **Other pages**.

## Empty categories

A category without products is a page with nothing on it, so search engines are asked to skip it (`noindex`). It is also left out of `sitemap.xml` and `llms.txt`. Visitors still see it in the menu and can open it.

It is back by itself with the first product that the shop shows. A category counts as empty only when the categories below it are empty too. Products that are out of stock count as products.

Turn this off with **Hide empty categories** in Marketing > SEO > Settings.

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
| Empty categories | Kept out of search engines, the sitemap and `llms.txt` until they have a product |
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

## Pages as text

Every page that search engines may keep also has a version in plain text ([Markdown](https://commonmark.org/help/)), at its address with `.md` at the end:

| Page | As text |
|---|---|
| `/` | `/index.md` |
| `/product/red-shoes` | `/product/red-shoes.md` |
| `/el-gr/contact` | `/el-gr/contact.md` |

It has what an assistant needs and nothing else: price, availability, codes, options, attributes, delivery and returns, then the page's text. Categories, brands and offers list their products with prices. The page's head and `llms.txt` tell assistants about it. Search engines are told not to list it.

To say it your own way, write a **Text for AI assistants** for the page. It takes the place of the page's text there and in `llms-full.txt`. Prices and stock still come from the shop, so they are never out of date.

Turn this off with **Pages as text** in Settings > AI assistants. The line at the top of Settings checks that your server lets the addresses through. If `index.md` does not work on a shop from before 2.11.0, take the new rules from `.htaccess.txt`, or [the nginx rules](install.md#after-you-install).

## AI services

In **AI assistants** you choose which AI services to ask to stay out. Blocking a service that gives answers and links keeps your shop out of those answers.

**IndexNow** (Search engines) tells Bing and others about each page you add or change. It sends them only the address.

## For developers

The head of the page comes from `catalog/controller/common/seo.php`, and works out what the page is from its address. An extension can add to it before the header is made:

```php
$this->document->setRobots('noindex, follow');
$this->document->setImage($this->config->get('config_url') . 'image/catalog/lookbook.jpg');
$this->document->addSchema('event', ['@type' => 'Event', 'name' => 'Open day', 'startDate' => '2027-05-01']);
```

Read what the shop wrote for a page:

```php
$this->load->model('design/seo_text');

$texts = $this->model_design_seo_text->getTexts('product', (string)$product_id);
// heading, image_alt, share_title, share_description, ai_text
```

Templates get the heading as `heading_title` and the picture description as `image_alt`. `\Fcommerce\System\Library\Markdown::html($html, $base)` turns HTML into Markdown.

A theme with its own copy of `common/header.twig` needs this line before `</head>`:

```twig
{{ seo }}
```
