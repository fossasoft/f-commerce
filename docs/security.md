# Security

## What f-commerce does

- **Installer:** proves the site is yours with a code from a file on your server, never deletes existing tables, and refuses to run again once a shop exists.
- **Admin:** passwords are hashed, sessions use the `FCSESSID` cookie, and every page checks the user group's permissions.
- **Updates:** come only from GitHub releases over HTTPS, and must match the SHA-256 checksum GitHub publishes. Files are backed up before they are replaced, and can be restored. See [updates](updates.md).
- **Extensions:** installed only by hand. There is no marketplace that can push code to your shop. Updates from an extension's own source must match a SHA-256 checksum, and only `https://` sources are used. See [extensions](extensions.md).
- **REST API:** off until you turn it on. Keys are stored as SHA-256 fingerprints and shown once. Each key has scopes, an optional IP list, an expiry date and a rate limit, and every request can be logged. Browsers on other sites are blocked unless you allow their origin. Errors never show code or paths. See [REST API](rest-api.md).
- **Theme builder:** takes colours and numbers only, plus custom CSS that cannot close its `<style>` element. Fonts come from your own server, never from other sites.

## What you should do

1. Use HTTPS for the whole shop.
2. Delete the `install` folder after installing.
3. On Apache, rename `.htaccess.txt` to `.htaccess`. On nginx, add the rules in [install](install.md#after-you-install).
4. Move the storage folder out of the web folder when the admin offers it.
5. Rename the `admin` folder to something only you know. Updates still find it.
6. Give each person their own admin account, in a user group with only the pages they need.
7. Keep f-commerce up to date: leave **Check for updates** on.
8. Install extensions only from people you trust, and read what they do.
9. Back up the database regularly, and before every update.
10. For the REST API: one key per app, only the scopes it needs, an IP list and an expiry date.

## Report a problem

If you find a security problem, please do not open a public issue. Write to Fossasoft through [fossasoft.com](https://fossasoft.com) and we will answer.
