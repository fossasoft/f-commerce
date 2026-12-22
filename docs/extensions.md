# Extensions

Plugins and themes are extensions. An extension is a `.fcmod.zip` file. f-commerce has **no public marketplace**: you install extensions by hand, from people you trust, and each one can tell the shop where its updates come from.

## Install an extension

1. Go to Extensions > Installer and press the upload button. Choose the `.fcmod.zip` file.
2. The extension shows in the list. Press **Install** (the green button) to copy its files.
3. Go to Extensions > Extensions, choose the type (module, payment, shipping, theme…), and install and set up what the extension adds.

Themes are quicker from **Design > Themes**: one upload installs the theme, and one press uses it in a store. See [themes](themes.md).

**Uninstall** (Extensions > Installer, the yellow button) removes the files again. **Delete** removes the package.

The built-in extension, "Default Extensions" (code `fcommerce`), holds the payment, shipping, module and report extensions that come with f-commerce. It updates together with [f-commerce](updates.md).

## Update an extension

There are two ways. Both keep the extension's settings, because settings are stored by the extension's code, not in its files. Both back up the old files first, to `system/storage/update/extensions/`.

### Upload a newer package

Upload the newer `.fcmod.zip` in Extensions > Installer, the same way as the first time. When the extension is already installed, the upload updates it: old files out, new files in, version changed.

### From the extension's update source

When an extension has an update source, the Installer list shows it in the **Updates** column with a **Check** button. When a newer version is out, an **Update to x.y.z** button appears.

The update source comes from the extension's `install.json`, or you set it yourself: press the info button (ⓘ) and fill in **Update source**. What you set by hand wins over the package.

| Source | Example | Where the update comes from |
|---|---|---|
| GitHub | `github:acme/f-commerce-gift-wrap` | The latest release of that repository. It must have a `.fcmod.zip` file attached. |
| JSON file | `https://acme.example/gift-wrap.json` | A small JSON file you host (see below) |

Every update must match a SHA-256 checksum, or it is not installed:

- GitHub gives one for every file attached to a release. A `<name>.fcmod.zip.sha256` file in the release works too.
- A JSON file must have a `sha256` field.

Only `https://` addresses are used.

After an update, if the extension has modifications that are turned on, refresh them in Extensions > Modifications.

## Build an extension

An extension is a zip with an `install.json` at the top, named `<code>.fcmod.zip`. The code is the folder name the extension gets under `extension/`. Use small letters, numbers and `_`.

```
gift_wrap.fcmod.zip
├── install.json
├── admin/
│   ├── controller/module/gift_wrap.php
│   ├── language/en-gb/module/gift_wrap.php
│   ├── model/module/gift_wrap.php
│   └── view/template/module/gift_wrap.twig
├── catalog/
│   ├── controller/module/gift_wrap.php
│   ├── language/en-gb/module/gift_wrap.php
│   └── view/template/module/gift_wrap.twig
├── image/            copied to the shop's image/ folder
├── system/storage/   copied to the storage folder, such as vendor/ for libraries
└── fcmod/            modifications: gift_wrap.fcmod.xml
```

Everything except `image/`, `system/storage/` and `fcmod/` is copied to `extension/gift_wrap/`. Classes use the namespace `Fcommerce\Admin\Controller\Extension\GiftWrap\Module` (and so on for catalog, models and other types). Routes look like `extension/gift_wrap/module/gift_wrap`. The built-in extension in `extension/fcommerce/` has an example of every type.

### install.json

```json
{
  "name": "Gift wrap",
  "code": "gift_wrap",
  "version": "1.2.0",
  "author": "Acme",
  "link": "https://acme.example/gift-wrap",
  "description": "Lets customers add gift wrapping at checkout.",
  "update": "github:acme/f-commerce-gift-wrap"
}
```

| Key | |
|---|---|
| `name`, `version`, `author`, `description` | Shown in the Installer. Use [semantic versions](https://semver.org) such as `1.2.0`: updates compare them. |
| `code` | Optional. When set, an update with another code is refused. |
| `link` | Your website |
| `update` | Where updates come from: `github:owner/repository` or an `https://` address of a JSON file |
| `github` | Short for `"update": "github:..."`: just `owner/repository` |

### Publish updates on GitHub

1. Raise `version` in `install.json`.
2. Zip the extension as `<code>.fcmod.zip`.
3. Make a GitHub release with the tag `v1.2.0` (or `1.2.0`) and attach the zip.

```sh
cd gift_wrap && zip -qr ../gift_wrap.fcmod.zip . && cd ..
gh release create v1.2.0 gift_wrap.fcmod.zip --title "Gift wrap 1.2.0" --notes "Wrapping paper choices"
```

GitHub publishes the checksum by itself.

### Publish updates with a JSON file

Host the zip and a JSON file anywhere on `https://`:

```json
{
  "version": "1.2.0",
  "download": "https://acme.example/files/gift_wrap-1.2.0.fcmod.zip",
  "sha256": "3f5e...64 hex characters...",
  "notes": "Wrapping paper choices",
  "url": "https://acme.example/gift-wrap/changes"
}
```

Make the checksum with `sha256sum gift_wrap.fcmod.zip`.

### What an update does

1. Downloads the package and checks its SHA-256.
2. Checks that it holds an `install.json`, that the code matches, and that no path leaves its folder.
3. Backs up `extension/<code>/` and the old package to `system/storage/update/extensions/`.
4. Unpacks the new files next to the old folder, then swaps the two, so the shop never runs half an extension. Files the new version dropped are gone.
5. Copies `image/` and `system/storage/` files, and records new ones so uninstall removes them.
6. Saves the new version, name and description.
7. Replaces the extension's modifications with the ones in the new package, keeping which were turned on.

Settings, database tables and the extension's entries in Extensions > Extensions are left alone. If a version needs to change its tables, do it in your extension's code, for example when its settings page opens and finds an older schema.
