# Languages and flags

f-commerce is in English only: the installer, the shop and the admin. Every other language is a **language pack**, a `.fcmod.zip` file that you add yourself, with everything that belongs to that language. A shop can have as many languages as you like.

| Part | Languages |
|---|---|
| Installer | English |
| Shop and admin, after install | English (`en-gb`) |
| Language packs | Greek (`greek.fcmod.zip`, `el-gr`), French (`french.fcmod.zip`, `fr-fr`) |

A new shop starts with English only. Download a pack from this page, then install it like any other extension.

## Download a pack

**Greek**

- [greek.fcmod.zip](https://docs.f-commerce.io/packs/greek.fcmod.zip)
- [SHA-256 checksum](https://docs.f-commerce.io/packs/greek.fcmod.zip.sha256)
- Update file: [greek.json](https://docs.f-commerce.io/packs/greek.json)
- GitHub: [fossasoft/f-commerce-greek](https://github.com/fossasoft/f-commerce-greek)

**French**

- [french.fcmod.zip](https://github.com/fossasoft/f-commerce-french/releases/latest/download/french.fcmod.zip)
- [SHA-256 checksum](https://github.com/fossasoft/f-commerce-french/releases/latest/download/french.fcmod.zip.sha256)
- GitHub: [fossasoft/f-commerce-french](https://github.com/fossasoft/f-commerce-french), with its texts

## Add a language

The steps show Greek. For French, use `french` instead of `greek` and `fr_fr` instead of `el_gr`.

1. Download `greek.fcmod.zip` from the links above, or paste `https://github.com/fossasoft/f-commerce-greek` under **Extensions > Installer > Add from GitHub**.
2. If you uploaded the zip, press **Install** beside Greek language pack. GitHub install does that in the same step.
3. Go to **Manage extensions**, choose **Languages**, and press **Install** next to Greek.

The language is now on. It brings:

- the shop and the admin in that language, with its flag;
- the words of the text editor;
- the official EU [notice about the legal guarantee](legal.md#the-guarantee-notice-and-the-label), for the 24 languages of the EU;
- its texts for order statuses, stock statuses, countries, zones, customer groups, length and weight units and the other built-in lists, and for the demo products if the shop has them. Lists and products that you have already changed keep your text.

Products, categories, information pages and the rest of your own content have a tab for each language. Fill in the new tab: until you do, the new language shows the text that was copied from English.

From the command line:

```sh
php fc package github https://github.com/fossasoft/f-commerce-greek
php fc extension install language el_gr
```

## More than one language

Install a pack for each language. Visitors switch language with the flag menu in the shop, and each admin user with the flag menu in the admin.

- **Default languages:** System > Settings, edit the store, tab **Local**. **Language** is the one a visitor sees first, **Administration Language** the one the admin opens in.
- **Turn a language off** without removing it: System > Localisation > Languages.
- **Remove a pack:** uninstall it in Extensions > Extensions > Languages. The language is turned off, but your translated products and lists stay, so installing the pack again brings them back. A language that the admin or a store uses cannot be uninstalled: choose another one in System > Settings first.

## Updates

A language pack updates the same way as an extension. After it is installed, **Extensions > Installer** shows **Check**. When a newer pack is out, **Update to x.y.z** appears. GitHub installs can also apply new releases automatically if you schedule `php fc package auto-update`. See [extensions](extensions.md#update-an-extension).

Core [updates](updates.md) never replace a pack. Update your packs after f-commerce: until then a new text shows in English.

## Flags

Flags are small SVG files, so they stay sharp on every screen. Each language has one, named after its code:

```
catalog/language/el-gr/el-gr.svg
```

They are drawn at 4:3 and shown at 20 × 15 pixels with rounded corners and a thin outline, the same everywhere in the shop and admin.

## Make a language pack

The packs are built from the f-commerce repository. Each one is a folder in `languages/`:

```
languages/greek/
  install.json                                   name, description and the language: code, name, locale
  admin/language/el-gr/...                       the admin, like upload/admin/language/en-gb/
  admin/language/el-gr/extension/fcommerce/...   the built-in extension's admin texts
  catalog/language/el-gr/...                     the shop, with el-gr.svg, the flag
  catalog/language/el-gr/extension/fcommerce/... the built-in extension's shop texts
  data/el-gr.json                                optional: texts for the built-in lists
```

Two things need no work, because the build takes them from `tools/language-pack/` and puts them in the pack:

| In the pack | What | Chosen by |
|---|---|---|
| `admin/language/<code>/ckeditor/` | The words of the text editor, in 66 languages | `$_['ckeditor']` in `admin/language/<code>/default.php` |
| `catalog/language/<code>/guarantee.webp` | The official EU notice about the legal guarantee, in 23 languages | The language code |

A pack that has one of these files itself keeps its own. Without them the editor and the notice are in English.

To start a new one, such as German:

```sh
node tools/language-pack/pack.mjs new german de-de Deutsch de_DE.UTF-8,de_DE,de-de,de
```

This copies the English files to `languages/german/`. Translate them, leaving the keys (`$_['text_...']`) as they are, and replace the flag `catalog/language/de-de/de-de.svg` with one drawn at 4:3, such as `viewBox="0 0 640 480"`, with `width="20" height="15"`. Then:

```sh
node tools/language-pack/pack.mjs check german   # lists files and texts that are still missing
node tools/language-pack/pack.mjs build german   # makes dist/german.fcmod.zip
```

The build adds the code that installs and uninstalls the language, and gives the pack the f-commerce version. `./build.sh` checks every pack in `languages/` and builds the Greek pack.

A pack can also live in its own repository, as the French one does. Give the tool the path of its folder:

```sh
node tools/language-pack/pack.mjs check ../f-commerce-french/french
node tools/language-pack/pack.mjs build ../f-commerce-french/french   # makes dist/french.fcmod.zip
```

`admin/language/<code>/catalog/import.php` also has the words by which the [import of products](import.md) knows a column. A column is recognised by its name (`field_price`) and by the words in `alias_price`, with commas between them. `word_yes`, `word_kg` and the like are words in cells. Put there what suppliers in your country write, not translations. The words of all languages in the shop count at the same time.

`data/<code>.json` translates the built-in lists. For each table it has rows to change, found by their ids, with the English text and the translation:

```json
{
  "order_status": [
    { "where": { "order_status_id": 1 }, "set": { "name": ["Pending", "Ausstehend"] } }
  ]
}
```

A row changes only while it still has the English text, so a shop's own changes are kept.
