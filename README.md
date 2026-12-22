# f-commerce

Free, open source online shop software. You install it on your own hosting, in the browser, in a few minutes.

It has a clean design in the style of [shadcn/ui](https://ui.shadcn.com), an installer that works like WordPress, a theme builder, a REST API, one-click updates and safe defaults. Made by [Fossasoft](https://fossasoft.com).

**[Documentation](https://docs.f-commerce.io)** · [Changelog](CHANGELOG.md) · [Live demo](https://demo.f-commerce.io)

The documentation is also in [docs/](docs/README.md).

![Admin](docs/admin.png)

![Shop](docs/shop.png)

## What you need

- PHP 8.5 or newer, with curl, gd, mbstring, openssl, zip, and mysqli or pdo_mysql
- MySQL 5.7+ or MariaDB 10.3+, and an empty database
- Apache or nginx

## Install

1. Download the latest `f-commerce-x.y.z.zip` from [Releases](https://github.com/fossasoft/f-commerce/releases), unzip it and upload what is inside the `f-commerce` folder to your site.
2. Open your site in a browser. The installer starts by itself.
3. It asks you to open one file on your server and copy a code from it. This proves that the site is yours.
4. Enter the database details from your hosting company, then the shop name and your admin account.
5. Delete the `install` folder.

The installer never deletes existing tables. If the database already has a shop, it stops and tells you.

### From the command line

```sh
FC_PASSWORD='a long password' FC_DB_PASSWORD='database password' \
php install/cli_install.php --url https://shop.example/ --name "My shop" \
  --firstname Anna --lastname Smith --email anna@example.com \
  --db_username shop --db_database shop
```

All options are listed at the top of `install/cli_install.php`.

### After you install

- **Apache:** rename `.htaccess.txt` to `.htaccess` for friendly page addresses. Then turn on SEO URLs in System > Settings > Server.
- **nginx** does not read `.htaccess` files. Add this, or your logs and backups can be read by anyone:

  ```nginx
  location ^~ /system/ { deny all; }
  location ~* \.(twig|sql|log|ini)$ { deny all; }
  location / { try_files $uri $uri/ @shop; }
  location @shop { rewrite ^/(.+)$ /index.php?_route_=$1 last; }
  ```

- The admin offers to move the storage folder out of the web folder. Say yes if your hosting allows it.

## Languages

- **Installer, shop and admin:** English.
- **Language packs:** a shop starts in English. The Greek pack is on the [languages page](https://docs.f-commerce.io/languages). Install it like an extension, then add Greek in Extensions > Extensions > Languages. A shop can have as many languages as you like, and visitors switch with the flag menu. [More](docs/languages.md)

## Features

- **Themes** (Design > Themes): upload a theme package, choose it for each store, update or remove it. Each release has the Starter theme, an example to copy. [Make a theme](docs/themes.md#make-a-theme)
- **Theme builder** (Design > Theme Builder): presets, colours for light and dark, corners, font, page width, dark mode and custom CSS, with a live preview. [More](docs/theme-builder.md)
- **Storefront** (Design > Storefront): a slide-out cart with suggestions and a free shipping bar, search while typing, filters by price, brand and stock without loading the page, badges and WebP pictures. [More](docs/storefront.md)
- **SEO** (Marketing > SEO): clean page addresses with 301s from old ones, titles and descriptions for every page in one list, redirects, structured data, `hreflang`, Open Graph, sitemaps, `robots.txt` and `llms.txt`. [More](docs/seo.md)
- **Updates** (System > Maintenance > Updates): f-commerce updates itself from GitHub releases. Each download is checked against its SHA-256, files are backed up first and can be restored. Only the core is updated, never your plugins, themes or settings. [More](docs/updates.md)
- **Extensions** are installed by hand from a `.fcmod.zip` file. There is no public marketplace. Each plugin or theme can update from its own GitHub releases or a JSON file, or by uploading a newer package. [More](docs/extensions.md)
- **REST API** (System > REST API): products, categories, manufacturers, customers and orders, with keys, scopes, IP lists, rate limits, a request log, an explorer and an OpenAPI file. [More](docs/rest-api.md)
- **Flags** are clean SVGs everywhere in the shop and admin.

## Change the design

The colours are in `design/tokens.css` and the parts (buttons, cards, tables) are in `design/components.css`. Then run:

```sh
node design/build.mjs   # writes shadcn.css for the shop, admin and installer
./build.sh              # makes the zip in dist/
```

You need Node only to change the design. The shop itself does not use Node or React. To change the colours of one shop, use the theme builder instead. See [development](docs/development.md).

## Known limits

- If two people buy the last item at the same moment, both orders are accepted.

## Licence

[GNU GPL version 3](LICENSE.md). f-commerce is a modified version of earlier software released under the same licence, changed by Fossasoft since 21 December 2026. Some source files keep the copyright notices of their original authors, as the licence requires.

The Inter font uses the SIL Open Font License and the Lucide icons use the ISC licence. Both texts are included. The sales map uses region shapes from Natural Earth (public domain), and for Cyprus from geoBoundaries (© OpenStreetMap contributors, Open Database License).
