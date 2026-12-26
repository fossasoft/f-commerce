# Development

## Layout

```
upload/                 what gets installed
  admin/                the admin (may be renamed on a shop)
    rest.php            the REST API entry point
  fc                    the command line entry point (php fc)
  catalog/              the shop
  extension/fcommerce/  the built-in extension: payment, shipping, modules, reports
  install/              the installer (browser and command line)
  system/
    config/             default.php, admin.php, catalog.php, rest.php, cli.php
    cli/                the command line: kernel.php starts the admin, command/ has one class per command
    engine/             the framework
    helper/db_schema.php  every table, and fc_db_sync() that adds missing tables and columns
    library/            libraries, such as theme_builder.php, and builder/ for the Page Builder
    upgrade/            one script per version, run by updates
    storage/            cache, logs, sessions, uploads, Composer libraries in vendor/
languages/              the language packs: greek/. French is in fossasoft/f-commerce-french (see languages.md)
themes/                 example themes: starter/ (see themes.md)
design/                 the design system and its build
docs/                   this documentation
tools/manifest.py       writes the release manifest
tools/map-data/         builds the region shapes of the dashboard sales map
tools/language-pack/    builds, checks and starts language packs
build.sh                builds the release zip, the language packs and the example themes
```

Class names map to files: `Fcommerce\Admin\Controller\Tool\Rest` is `admin/controller/tool/rest.php`, and `ThemeBuilder` is `theme_builder.php`. Routes are paths: `tool/rest`, and `tool/rest.save` calls the method `save`.

### Command line commands

Each command group is a class in `system/cli/command/` listed in `Application::GROUPS`. `describe()` returns its help, and each subcommand is a public method (`reset-password` calls `resetPassword()`). Inside a command:

- `$this->kernel()->model('setting/setting')` loads an admin model.
- `$this->kernel()->controller('tool/backup.upload', $get, $post, $files)` calls an admin controller that answers in JSON, as the admin's pages do with `fetch()`. An `error` in the answer becomes an `Error`. `follow()` also follows `next` steps.
- `$this->can('modify', 'catalog/product')` stops when the user the command runs as lacks a right.
- `$this->out()` prints messages, rows (`rows()`) and records (`item()`) in the format chosen with `--format`.

Prefer calling the admin's controllers and models over writing SQL: then the command line keeps every check the admin makes.

## The design system

The shop, the admin and the installer each get a copy of the generated `shadcn.css`, built from:

- `design/tokens.css`: colours, radius, fonts and shadows as CSS variables, for light and dark
- `design/components.css`: buttons, cards, tables, forms, the admin and the tools pages
- `design/icons.css`: Lucide icons drawn for the Font Awesome class names the templates use

The admin build also includes `design/admin.css` for the admin theme and component variants. The admin page frame lives in `upload/admin/view/stylesheet/stylesheet.css`.

```sh
node design/build.mjs                         # writes shadcn.css to the shop, admin and installer
node design/icons.mjs path/to/lucide-static   # redraws design/icons.css after adding an icon name
```

Node is needed only for this. The shop does not use Node or React.

### The Page Builder

- `system/library/builder/`: `blocks.php` lists the blocks and their settings, `document.php` checks and reads a page, `html.php` cleans texts, `designs.php` has the ready designs, `icons.php` the icons (made with `design/builder-icons.mjs`).
- `catalog/controller/common/builder.php` draws a page from the templates in `catalog/view/template/builder/`. The editor draws with the same code, so it shows what visitors will see.
- `admin/controller/design/page_builder.php` and `admin/view/javascript/page_builder.js` are the editor.

A new block is an entry in `blocks.php`, a template, and its words in `admin/language/en-gb/design/page_builder.php`. Never rename a setting: saved pages have it.

### Features on and off

`system/config/feature.php` lists every part of the shop that [System > Features](features.md) can switch off. A new part gets an entry there, its words in `admin/language/en-gb/setting/feature.php`, and `$this->feature->on('…')` where it shows something. `tests/features.php` switches every feature off by itself and looks at the pages.

## Texts

Every text is in English in `upload/admin/language/en-gb/` and `upload/catalog/language/en-gb/` (and `extension/fcommerce/.../en-gb/`). When you add one, add its translation to each pack in `languages/` too. `node tools/language-pack/pack.mjs check` lists what is missing. See [make a language pack](languages.md#make-a-language-pack). f-commerce itself stays English only: whatever belongs to another language goes in its pack, and `tests/languages.php` fails when it finds something else.

## Database changes

1. Add the table or column to `system/helper/db_schema.php`. New shops get it from the installer, and updates add it with `fc_db_sync()`. That function only adds: it never drops or changes a column.
2. For anything else, such as data or permissions, add `system/upgrade/<version>.php`:

```php
<?php
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	// Must be safe to run twice
};
```

An update runs the scripts newer than the old version and up to the new one, in version order. **Update the database** on the Updates page runs them all, so every script must be safe to run more than once.

3. Put new admin pages in the seed permissions of the Administrator group in `install/fcommerce-en-gb.sql`, and give them to existing shops in the upgrade script.

New indexes in `upload/system/helper/db_schema.php` are added to existing shops too, by name.

## Keep pages fast

- Read lists in one query, not one query per row. `getProductsByIds()` in `catalog/product` reads many products at once, and `getCategoryTotals()` counts the products of many categories.
- `$this->cache` keeps results between requests. Give a key everything the answer depends on: store, language, currency, customer group. `delete('product')` clears every key that starts with `product.`.
- `fc_defer(fn)` runs work after the page is sent. `$mail->sendLater()` does that for a mail.
- `fc_asset($href, $directory)` adds the date of a stylesheet or script to its address, so browsers can keep it.
- Compare dates with a range (`date_added >= '2026-01-01' AND date_added < '2026-01-02'`), not `DATE(date_added) = ...`, which cannot use an index.
- `fc_rate_limit($this->cache, $key, $max, $seconds)` limits a public form or address.

## The sales map data

The dashboard's sales map draws regions from `extension/fcommerce/admin/view/javascript/map/regions/<ISO>.json`, one file per country, made by `tools/map-data/build.mjs`:

```sh
cd tools/map-data
npm install
node build.mjs
```

It downloads Natural Earth's admin-1 layer (and geoBoundaries for Cyprus) to `tools/map-data/sources/`, simplifies each country with mapshaper, and gives each shape the zone code of the installer's zone list (`install/fcommerce-en-gb.sql`). The match goes by name, ISO 3166-2 code, postal or HASC code, then part of the name. `sources/report.txt` lists zones without a shape and shapes without a zone. Points are stored as whole numbers of 1/1000 degree, each as the change from the one before.

If the files change, update the list of the built-in extension's files in `extension_path` in `install/fcommerce-en-gb.sql`. The 1.6.0 upgrade script records whatever files are there for existing shops.

## Build a release

Publish a new version on GitHub after each completed f-commerce change. Use a patch for fixes, a minor version for backwards-compatible features, and a major version for breaking changes. Verify the signed package and the update path before updating the demo.

1. Set the version in `upload/index.php` and `upload/admin/index.php` (`define('VERSION', ...)`).
2. Add the version's upgrade script if it needs one.
3. Run `./build.sh`. It builds the CSS, packs the built-in extension, writes `system/manifest.json` into the release and makes:
   - `dist/f-commerce-x.y.z.zip`
   - `dist/f-commerce-x.y.z.zip.sha256`
   - `dist/f-commerce-x.y.z.zip.sig`, the Ed25519 signature of `f-commerce`, the version and the SHA-256, one per line
   - `dist/greek.fcmod.zip` and `.sha256`. Before that it runs `pack.mjs check`, which lists the texts a pack still lacks: add them, or they show in English
   - `dist/<theme>.fcmod.zip` and `.sha256` for each example theme in `themes/`
4. Run `./tests/run.sh` and `./tests/nginx.sh`. Stop if one fails.
5. Commit, tag `vx.y.z` and publish a GitHub release with the zip, checksum, signature and Starter theme. Publish the Greek pack to [fossasoft/f-commerce-greek](https://github.com/fossasoft/f-commerce-greek) and put the same files on the docs site under `/packs/`. Then check, build and publish the French pack from [its own repository](https://github.com/fossasoft/f-commerce-french). Shops update the pack from that repository, the same way as an extension:

```sh
gh release create vX.Y.Z dist/f-commerce-X.Y.Z.zip dist/f-commerce-X.Y.Z.zip.sha256 dist/f-commerce-X.Y.Z.zip.sig \
  dist/starter.fcmod.zip dist/starter.fcmod.zip.sha256 \
  --title "f-commerce X.Y.Z" --notes-file notes.md
```

Shops find the release through the GitHub API, check the signature with the public key in `admin/model/tool/update.php`, then check the zip's SHA-256.

The build signs with the private key in `~/.config/f-commerce/release-signing.pem`, or the file `FC_SIGNING_KEY` names, and stops if there is none or if it does not match the built-in public key. `FC_UNSIGNED=1 ./build.sh` makes an unsigned zip for testing, which the updater refuses. The private key never goes in the repository. Keep a copy offline: without it, no new release can be installed by the updater. A fork that ships its own builds makes its own key pair (`openssl genpkey -algorithm ed25519`) and puts its public key in the Release signing key setting.

### The manifest

`system/manifest.json` lists every file of the release with its SHA-256, and every file that earlier releases (the `v*` git tags) had and this one does not, with the hashes they had. Updates use it to:

- tell the shop owner which core files they changed, before replacing them
- remove files that are no longer part of f-commerce, but only copies nobody changed

Fetch the tags before building (`git fetch --tags`), or the list of removed files is incomplete.

## The documentation

The pages of [docs.f-commerce.io](https://docs.f-commerce.io) are made from `docs/*.md` and `CHANGELOG.md`. To correct or add something, change those files.

## Test on your machine

Two tests run in throwaway containers, and need podman or docker. GitHub runs both on every push and pull request, and a release is only published when they pass:

```sh
FC_UNSIGNED=1 ./build.sh
./tests/run.sh      # installs the zip and tests the checkout
./tests/nginx.sh    # tests the nginx rules of docs/install.md
```

`run.sh` lets several buyers buy the last item at the same moment, repeats clicks and bank messages, cancels and restocks, and tries coupons, points, credit and options. Set `FC_EXTENSIONS` to a folder with `.fcmod.zip` files of payment extensions to test them too. It knows myPOS and Piraeus Bank. A new offline payment method should place its order with `$this->model_checkout_order->place()`, which returns `false` when something sold out. One that sends the buyer to a bank should ask `canPlace()` first.

Use PHP 8.5 or newer with Apache and MariaDB. Install with the command line installer and `--demo 1` for demo products. The REST API explorer in the admin is the fastest way to try the API.
