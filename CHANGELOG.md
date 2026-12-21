# Changelog

Every f-commerce release, newest first. Each version has a tag, a release with a zip and its SHA-256 checksum, and one commit on `main` in [fossasoft/f-commerce](https://github.com/fossasoft/f-commerce).

Version numbers follow [semantic versioning](https://semver.org): a new middle number adds features, a new last number only fixes things.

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
