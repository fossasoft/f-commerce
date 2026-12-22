# Greek language pack for f-commerce

Greek (Ελληνικά) for the f-commerce shop and admin, with Greek names for order statuses, countries, zones and the other shop data.

A new f-commerce shop starts in English. Install this pack to add Greek.

## Install

1. Download `greek.fcmod.zip` from the [languages page](https://docs.f-commerce.io/languages) or from this repository's latest release.
2. In the admin, open **Extensions > Installer**. Upload the zip, or paste `https://github.com/fossasoft/f-commerce-greek` under **Add from GitHub**.
3. Open **Manage extensions > Languages** and press **Install** next to Greek.

The pack updates the same way as an extension: **Extensions > Installer > Check**, then **Update**. GitHub installs can also apply new releases automatically with `php fc package auto-update`.

## Build

From the f-commerce repository:

```sh
node tools/language-pack/pack.mjs check greek
node tools/language-pack/pack.mjs build greek
```
