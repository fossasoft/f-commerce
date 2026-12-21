# Languages and flags

| Part | Languages |
|---|---|
| Installer | English |
| Shop and admin | English (`en-gb`), Greek (`el-gr`), French (`fr-fr`) |

Choose the shop language in the installer, or with `--language` on the command line. You can add or turn on languages later in System > Localisation > Languages. Visitors switch language with the flag menu in the shop. The admin has its own flag menu.

## Flags

Flags are small SVG files, so they stay sharp on every screen. Each language folder has one, named after the language code:

```
catalog/language/el-gr/el-gr.svg
admin/language/el-gr/el-gr.svg
```

They are drawn at 4:3 and shown at 20 × 15 pixels with rounded corners and a thin outline, the same everywhere in the shop and admin.

## Add a language

1. Copy `catalog/language/en-gb` and `admin/language/en-gb` to a folder with the new code, such as `de-de`, and translate the files. Leave the keys (`$_['text_...']`) as they are.
2. Add a flag: `de-de.svg` in both new folders. Use a 4:3 `viewBox`, such as `0 0 640 480`, and `width="20" height="15"`. A `.png` works too, but an SVG looks better.
3. In System > Localisation > Languages, add the language with the code `de-de` and turn it on.
4. Translate the content: product names, categories and information pages have a tab for each language.

A language can also come as an extension. Put the files under `extension/<name>/catalog/language/<code>/` and `extension/<name>/admin/language/<code>/`, flag included. The shop finds the flag there.

Language packs that you add yourself are never touched by [updates](updates.md).
