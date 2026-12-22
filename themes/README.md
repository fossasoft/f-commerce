<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset="../.github/assets/theme-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset="../.github/assets/theme-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset="../.github/assets/theme-dark.webp">
    <img src="../.github/assets/theme-light.webp" alt="Looping 3D animation: the parts of a shop page float apart, change and join again" width="480">
  </picture>
</p>

<h1 align="center">Themes for f-commerce</h1>

<p align="center">Change the whole look of the shop with one package. No core file is touched.</p>

<p align="center">
  <a href="https://f-commerce.io">f-commerce.io</a> ·
  <a href="https://docs.f-commerce.io/themes">Documentation</a> ·
  <a href="https://github.com/fossasoft/f-commerce/releases/latest">Download the Starter theme</a> ·
  <a href="https://fossasoft.com">Fossasoft</a>
</p>

## The Starter theme

[`starter`](starter) is a small example: warm colours, rounder corners and its own footer. Use it as it is, or copy it to start your own.

1. Download `starter.fcmod.zip` from the [latest release](https://github.com/fossasoft/f-commerce/releases/latest).
2. In the admin, open **Design > Themes** and press **Upload theme**.
3. Press **Use theme** on its card.

## Make your own

A theme holds only what it changes. Every other page keeps the template of the shop, so it follows f-commerce updates.

| | |
|---|---|
| `install.json` | The name, code and version |
| `admin/` | A controller and its words, so the theme shows in **Design > Themes** |
| `catalog/` | The stylesheet and the templates it replaces |

1. Copy `themes/starter` and change its code in `install.json` and in the file names.
2. Change the stylesheet first. Most themes need few templates.
3. Zip what is inside the folder as `your_code.fcmod.zip` and upload it.

The full guide, with every step: [Make a theme](https://docs.f-commerce.io/themes). To change only colours, corners and font you need no theme: use the [theme builder](https://docs.f-commerce.io/theme-builder).

---

<p align="center">
  Made by <a href="https://fossasoft.com">Fossasoft</a> for <a href="https://f-commerce.io">f-commerce</a>, the free, open source shop you host yourself.<br>
  <a href="https://github.com/fossasoft/f-commerce">Source code</a> · <a href="https://docs.f-commerce.io">Documentation</a> · <a href="https://demo.f-commerce.io">Live demo</a> · <a href="https://discord.gg/4hR8AMYH6">Discord</a>
</p>
