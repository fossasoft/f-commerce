<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset=".github/assets/f-commerce-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/assets/f-commerce-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/f-commerce-dark.webp">
    <img src=".github/assets/f-commerce-light.webp" alt="Looping 3D animation: the f-commerce logo opens into a storefront, shelves of goods and a server, then closes again" width="760">
  </picture>
</p>

<h1 align="center">f-commerce</h1>

<p align="center"><strong>The shop you host yourself.</strong><br>
Free, open source online shop software. Install it on your own hosting in a few minutes, add products and take orders. No monthly fee.</p>

<p align="center">
  <a href="https://github.com/fossasoft/f-commerce/releases/latest"><img src="https://img.shields.io/github/v/release/fossasoft/f-commerce?style=flat-square&label=release&color=171717&labelColor=52525b" alt="Latest release"></a>
  <a href="#what-you-need"><img src="https://img.shields.io/badge/PHP-8.5%20or%20newer-171717?style=flat-square&labelColor=52525b" alt="PHP: 8.5 or newer"></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/badge/licence-GPL--3.0-171717?style=flat-square&labelColor=52525b" alt="Licence: GPL-3.0"></a>
  <a href="https://discord.gg/4hR8AMYH6"><img src="https://img.shields.io/badge/chat-Discord-171717?style=flat-square&labelColor=52525b" alt="Chat: Discord"></a>
  <a href="https://opensourcealternative.dev/"><img src="https://opensourcealternative.dev/badges/listed.svg" alt="Listed on Open Source Alternative"></a>
</p>

<p align="center">
  <a href="https://f-commerce.io">f-commerce.io</a> ·
  <a href="https://docs.f-commerce.io">Documentation</a> ·
  <a href="https://demo.f-commerce.io">Live demo</a> ·
  <a href="https://github.com/fossasoft/f-commerce/releases/latest">Download</a> ·
  <a href="CHANGELOG.md">Changelog</a> ·
  <a href="https://fossasoft.com">Fossasoft</a>
</p>

## Quick start

1. Download the latest `f-commerce-x.y.z.zip` from [Releases](https://github.com/fossasoft/f-commerce/releases/latest) and unzip it.
2. Upload what is inside the `f-commerce` folder to your site.
3. Open your site in a browser. The installer starts by itself.

The details are under [Install](#install). To look around first, open the [live demo](https://demo.f-commerce.io).

## The storefront

<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset=".github/assets/storefront-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/assets/storefront-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/storefront-dark.webp">
    <img src=".github/assets/storefront-light.webp" alt="Looping 3D animation: goods lift off the shelves of a small shop" width="400">
  </picture>
</p>

- **Cart and search.** A slide-out cart with suggestions and a free shipping bar, search while typing, and filters by price, brand and stock without loading the page. [More](docs/storefront.md)
- **Themes.** Upload a theme package, choose it for each store, update or remove it. The [Starter theme](themes/README.md) is an example to copy. [Make a theme](docs/themes.md#make-a-theme)
- **Page Builder.** Build the home page, information pages, campaign pages and product pages out of blocks, in the real page of your shop. Ready designs, texts in every language, drafts, dates and older versions. [More](docs/page-builder.md)
- **Theme builder.** Presets, colours for light and dark, corners, font, page width and custom CSS, with a live preview. [More](docs/theme-builder.md)
- **SEO.** Clean page addresses with 301s from old ones, titles and descriptions for every page in one list, structured data, `hreflang`, Open Graph, sitemaps, `robots.txt` and `llms.txt`. [More](docs/seo.md)

![The home page of a shop](docs/shop.png)

![The Page Builder with a banner selected](docs/page-builder.png)

## The admin

<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset=".github/assets/admin-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/assets/admin-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/admin-dark.webp">
    <img src=".github/assets/admin-light.webp" alt="Looping 3D animation: a dashboard whose chart bars grow and settle" width="400">
  </picture>
</p>

- **One place for everything.** Products, orders, customers, taxes, coupons, invoices and reports, in light and dark. [More](docs/admin.md)
- **Shop health and payment exceptions.** See scheduled job, email and backup results, and review paid orders that need attention. [More](docs/admin.md#shop-health-and-payment-exceptions)
- **Ready for EU law.** A button to withdraw from an order, the lowest price of 30 days in a sale, prices per kilo and litre, the maker and the warnings of each product, the EU guarantee notice, and a cookie choice that visitors can change. [More](docs/legal.md)
- **Shipping and payment rules.** Your own prices and fees by cart value, weight, products or coupon, with badges and free shipping. [More](docs/extensions.md#cash-on-delivery-and-checkout-rules)
- **Updates.** f-commerce updates itself from signed GitHub releases. Files are backed up first and can be restored. Your plugins, themes and settings are never touched. [More](docs/updates.md)
- **Command line.** `php fc` does what the admin does, for scripts and servers. [More](docs/cli.md)

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/admin-dark.png">
  <img src="docs/admin.png" alt="The dashboard of the admin">
</picture>

## Products your way

<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset=".github/assets/product-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/assets/product-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/product-dark.webp">
    <img src=".github/assets/product-light.webp" alt="Looping 3D animation: a product panel switches between its options" width="400">
  </picture>
</p>

- **Products.** Options, sizes and colours with their own stock, sale prices, campaigns and downloads.
- **[MCP server](docs/mcp.md).** Connect Claude Code, Codex or Grok Build with scoped keys, or use the command line over stdio. Both update with the shop.
- **REST API.** Products, categories, manufacturers, customers and orders, with keys, scopes, IP lists, rate limits, a request log, an explorer and an OpenAPI file. [More](docs/rest-api.md)
- **Languages.** The shop and admin start in English. Add the [Greek](https://github.com/fossasoft/f-commerce-greek) or [French](https://github.com/fossasoft/f-commerce-french) pack, or make your own. Visitors switch with the flag menu. [More](docs/languages.md)

## Extensions

Each one lives in its own repository and updates from there. In the admin, open **Extensions > Installer > Add from GitHub** and paste its address. Nothing is ever pushed to your shop.

| | |
|---|---|
| [**Piraeus Bank**](https://github.com/fossasoft/f-commerce-piraeus-bank) | Cards and IRIS, with interest-free installments |
| [**myPOS**](https://github.com/fossasoft/f-commerce-mypos) | Cards and IRIS, with refunds from the order page |
| [**ACS Courier**](https://github.com/fossasoft/f-commerce-acs-courier) | Vouchers, labels and pickup lists |
| [**ELTA Courier**](https://github.com/fossasoft/f-commerce-elta-courier) | Vouchers and labels from the order page |
| [**Skroutz**](https://github.com/fossasoft/f-commerce-skroutz) | Product feed and Skroutz Analytics |
| [**BestPrice**](https://github.com/fossasoft/f-commerce-bestprice) | Product feed, BestPrice 360 and the badge |
| [**Product Feeds**](https://github.com/fossasoft/f-commerce-product-feeds) | Google Merchant Center and the Meta catalog |
| [**Google Analytics and Ads**](https://github.com/fossasoft/f-commerce-google) | GA4, Google Ads conversions and Tag Manager |
| [**Meta Pixel**](https://github.com/fossasoft/f-commerce-meta) | Pixel and Conversions API |
| [**TikTok Pixel**](https://github.com/fossasoft/f-commerce-tiktok) | Pixel and Events API |
| [**Smart Search**](https://github.com/fossasoft/f-commerce-smart-search) | Finds products despite typos, Greeklish and word endings |
| [**Telegram Alerts**](https://github.com/fossasoft/f-commerce-telegram) | Orders, low stock and messages in a chat |
| [**Greek language pack**](https://github.com/fossasoft/f-commerce-greek) | The whole shop and admin in Greek |
| [**French language pack**](https://github.com/fossasoft/f-commerce-french) | The whole shop and admin in French |

Bank transfer, cash on delivery, flat rate, weight based shipping, store pickup and many more [come with the shop](https://f-commerce.io/marketplace). To write your own, see [Build an extension](docs/extensions.md#build-an-extension).

## What you need

- PHP 8.5 or newer, with curl, gd, mbstring, openssl, zip, and mysqli or pdo_mysql
- MySQL 5.7+ or MariaDB 10.3+, and an empty database
- Apache or nginx

## Install

<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset=".github/assets/installer-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/assets/installer-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/installer-dark.webp">
    <img src=".github/assets/installer-light.webp" alt="Looping 3D animation: four install steps light up in order" width="400">
  </picture>
</p>

1. Download the latest `f-commerce-x.y.z.zip` from [Releases](https://github.com/fossasoft/f-commerce/releases/latest), unzip it and upload what is inside the `f-commerce` folder to your site.
2. Open your site in a browser. The installer starts by itself.
3. It asks you to open one file on your server and copy a code from it. This proves that the site is yours.
4. Enter the database details from your hosting company, then the shop name and your admin account.
5. Add your mail server (SMTP), or skip it and do it later.
6. Delete the `install` folder.

The installer never deletes existing tables. If the database already has a shop, it stops and tells you.

<details>
<summary><strong>From the command line</strong></summary>

```sh
FC_PASSWORD='a long password' FC_DB_PASSWORD='database password' \
php install/cli_install.php --url https://shop.example/ --name "My shop" \
  --firstname Anna --lastname Smith --email anna@example.com \
  --db_username shop --db_database shop
```

All options are listed at the top of `install/cli_install.php`.

</details>

### After you install

- **Apache:** rename `.htaccess.txt` to `.htaccess` for friendly page addresses. Then turn on SEO URLs in System > Settings > Server.
- **nginx** does not read `.htaccess` files. Add [the nginx rules](docs/install.md#after-you-install), or your logs and backups can be read by anyone.
- **Cron job:** add this one, so campaigns, currency rates and data removal requests run on time. [What it does](docs/install.md#add-the-cron-job).

  ```cron
  0 * * * * /usr/bin/php /path/to/shop/cron.php
  ```

- The admin offers to move the storage folder out of the web folder. Say yes if your hosting allows it.

## Change the design

The look follows [shadcn/ui](https://ui.shadcn.com), in plain CSS. The colours are in `design/tokens.css` and the parts (buttons, cards, tables) are in `design/components.css`. Then run:

```sh
node design/build.mjs   # writes shadcn.css for the shop, admin and installer
./build.sh              # makes the zip in dist/
```

You need Node only to change the design. The shop itself does not use Node or React. To change the colours of one shop, use the theme builder instead. See [development](docs/development.md).

## Help and ideas

- **Questions:** [Discord](https://discord.gg/4hR8AMYH6) or the [documentation](https://docs.f-commerce.io)
- **Problems and ideas:** [open an issue](https://github.com/fossasoft/f-commerce/issues)
- **Changes:** pull requests are welcome. Start with [development](docs/development.md).

## Tested on every release

[A test](tests/checkout.php) buys from a new shop before each release, with cash on delivery, bank transfer, cheque, free orders, and the myPOS and Piraeus Bank extensions:

- **The last item:** when several people buy it at the same moment, one order gets it. The others are told that it sold out, and nothing is ordered.
- **Card payments:** the shop checks the stock before it sends the buyer to the bank. If two people still pay for the last item, one order goes on. The other is held, with a note for you, so you can send the money back.
- **Repeated messages:** five clicks on the button, or the same message from the bank five times, make one order and take the stock once.
- **Cancelling:** the stock goes back once, however often the order is cancelled.

Stock is taken when an order gets a status from the **Processing** or **Complete** list in the settings. An order with another status does not hold its items. Products whose stock status takes orders without stock are not limited.

## Licence

[GNU GPL version 3](LICENSE.md). f-commerce is a modified version of earlier software released under the same licence, changed by Fossasoft since 21 December 2026. Some source files keep the copyright notices of their original authors, as the licence requires.

The Inter font uses the SIL Open Font License and the Lucide icons use the ISC licence. Both texts are included. The sales map uses region shapes from Natural Earth (public domain), and for Cyprus from geoBoundaries (© OpenStreetMap contributors, Open Database License).

---

<p align="center">
  Made by <a href="https://fossasoft.com">Fossasoft</a> · <a href="https://f-commerce.io">f-commerce.io</a> · <a href="https://docs.f-commerce.io">Documentation</a> · <a href="https://demo.f-commerce.io">Live demo</a> · <a href="https://discord.gg/4hR8AMYH6">Discord</a>
</p>
