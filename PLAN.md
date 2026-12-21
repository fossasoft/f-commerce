# f-commerce: plan

Updated 21 December 2026, after your answers.

## What we agreed

- f-commerce is one product: a shop that is ready to install. Nothing else for now.
- It is completely open source.
- No React. The old admin CSS is gone, and new CSS gives everything the shadcn look.
- No couriers, banks, ERP or pilot shop in this version.

## Version 1.0.0

- [x] Named f-commerce, with the wolf logo, and no other product name anywhere
- [x] New CSS for the admin, the shop and the installer, with light and dark admin
- [x] Installer like WordPress, in English
- [x] No calls to other servers
- [x] Security fixes
- [x] Public on GitHub: fossasoft/f-commerce
- [x] Zip to install, built with `./build.sh`

## Version 1.1.0

- [x] Greek for the shop and the admin
- [x] Choose the shop language in the installer: English, Greek or French

## Version 1.2.0

- [x] No marketplace: removed every link to the old public marketplace. Extensions are installed by hand only.
- [x] Core updates from GitHub releases, checked with SHA-256, with backups and restore. Plugins and themes are never touched.
- [x] Update sources for each plugin and theme: GitHub releases or a JSON file, or upload a newer package
- [x] Theme builder with presets, light and dark colours, live preview, import and export
- [x] Clean SVG flags across the shop and admin
- [x] REST API with keys, scopes, IP lists, rate limits, a request log, an explorer and OpenAPI, all set up in the admin
- [x] Documentation in `docs/`

## Later

1. **Our own shops** (not now) rebuilt on f-commerce: bando, gravanis, aimiliapharmacy and others. What each shop needs becomes a plugin.
