# Security

## What f-commerce does

- **Installer:** proves the site is yours with a code from a file on your server, never deletes existing tables, and refuses to run again once a shop exists.
- **Admin:** passwords are hashed, sessions use the `FCSESSID` cookie, and every page checks the user group's permissions.
- **Updates:** come only from GitHub releases over HTTPS, must be signed with the f-commerce release key (Ed25519), and must match their signed SHA-256 checksum. Files are backed up before they are replaced, and can be restored. See [updates](updates.md).
- **Extensions:** installed only by hand. There is no marketplace that can push code to your shop. Updates from an extension's own source must match a SHA-256 checksum, and only `https://` sources are used. See [extensions](extensions.md).
- **REST API:** off until you turn it on. Keys are stored as SHA-256 fingerprints and shown once. Each key has scopes, an optional IP list, an expiry date and a rate limit, and every request can be logged. Browsers on other sites are blocked unless you allow their origin. Errors never show code or paths. See [REST API](rest-api.md).
- **Logins:** customer and admin logins are limited per account and per address, and the session id changes at every login and logout. Password reset links are sent only to real accounts, but the page answers the same either way, and resets are limited per address and per email. A new password logs the account out on every other device, for customers and for admin users. Admin two-factor codes expire after 10 minutes and allow 3 tries over all devices.
- **Captcha:** Google reCAPTCHA and Cloudflare Turnstile come built in, for shop forms and the admin login. See [captcha](captcha.md).
- **Form limits:** one address can send 10 contact messages, 10 reviews and 5 data requests (GDPR) an hour.
- **Admin rights:** nobody can create, edit or promote a user into a group with rights they do not have, or make a REST key with scopes beyond their own rights.
- **Templates:** theme templates edited in the admin run in a sandbox: they can print data but not call PHP.
- **Pages:** every page sends `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` and a basic `Content-Security-Policy`, and `Strict-Transport-Security` on HTTPS. PHP errors go to the log, never to visitors.
- **Uploads:** files that a server could run or a browser could open as a page (`.php`, `.phtml`, `.phar`, `.htaccess`, `.svg`, `.html` and similar) are refused, whatever the allowed-extension settings say, and every part of the name is checked. Images in the file manager must really be images. Files from customers must fit the **Max File Size** setting, and one address can send 60 an hour.
- **Import of products:** the file is kept outside the pages of the shop, under a name that nobody can guess, and is deleted after the import. A file that unpacks to far more than it should, or that asks for other files, is refused. HTML in descriptions is cleaned. Pictures come only from public addresses, never from your own network, and have to be pictures. Nobody can add with a file what they may not add in the admin. In the files that you export, no text can run as a formula.
- **Automatic imports:** the shop only fetches files from public addresses, and checks that again after every redirect. The password for a supplier is saved encrypted, never shown again, and never sent to another server. Each import has only the rights of the user who set it up.
- **Orders:** coupons, reward points and store credit are checked again when the order is confirmed, and orders are confirmed one at a time, so the same balance cannot be spent twice. The same goes for the last item in stock: one order gets it, and the other buyers are told. One address can try 30 coupon codes in 10 minutes.
- **Scheduled tasks:** `cron.php` runs only from the command line. The web address needs a secret key, two full runs never overlap, and neither do two runs of the same task.
- **Email:** the password of the mail account is never sent back to the browser. If the server, its security or the username changes, the password has to be typed again, so nobody can send it to a server of their own. With TLS the shop checks the certificate of the mail server. Of the extra parameters for PHP's own mail function, only the ones for the sender are used, because others can write files.
- **Theme builder:** takes colours and numbers only, plus custom CSS that cannot close its `<style>` element. Fonts come from your own server, never from other sites.

## What you should do

1. Use HTTPS for the whole shop.
2. Delete the `install` folder after installing.
3. On Apache, rename `.htaccess.txt` to `.htaccess`. On nginx, add the rules in [install](install.md#after-you-install). The dashboard shows a red warning when private files can be opened.
4. Move the storage folder out of the web folder when the admin offers it.
5. Rename the `admin` folder to something only you know. Updates still find it.
6. Give each person their own admin account, in a user group with only the pages they need.
7. Keep f-commerce up to date: leave **Check for updates** on.
8. Install extensions only from people you trust, and read what they do.
9. Back up the database regularly, and before every update.
10. For the REST API: one key per app, only the scopes it needs, an IP list and an expiry date.
11. Now and then, and after anything strange, run `php fc core verify-checksums`. It lists changed core files and PHP files that are not part of f-commerce. See [command line](cli.md).

## Settings in config.php

These go in both `config.php` and `admin/config.php`, above the last line.

### Behind a proxy or Cloudflare

f-commerce uses the address that connects to your server. Headers such as `X-Forwarded-For` or `CF-Connecting-IP` are easy to fake, so they are used only when the request comes from a proxy you list:

```php
define('TRUSTED_PROXIES', ['127.0.0.1', '10.0.0.0/8']);
```

The visitor's address is then read from `X-Forwarded-For`. Behind Cloudflare, list [Cloudflare's address ranges](https://www.cloudflare.com/ips/) and read Cloudflare's own header instead:

```php
define('TRUSTED_PROXY_HEADER', 'CF-Connecting-IP');
```

Only that one header is read, because a proxy may pass other headers from the visitor through unchanged. Without these settings, login limits and logs see the proxy's address for every visitor.

### Other settings

- `define('FC_ADMIN_CAPTCHA', false);` in `admin/config.php` turns the captcha off on the admin login, if a wrong key locks you out. Remove it once you are back in.
- `define('FC_DEBUG', true);` shows PHP errors in the page. Only for development, never on a live shop.

## Rights that equal full control

Some admin pages can change code or rights, so a user group with **modify** on them can do anything:

- `user/user_permission` (user groups), `plugin/installer`, `plugin/extension` and `plugin/modification` (extensions run PHP), `tool/update` (core updates), `tool/backup` (restoring the user and setting tables needs `user/user_permission` too), and `design/theme` (templates, even in the sandbox, change what the shop shows).

Give these only to people you would give the server password.

## Report a problem

If you find a security problem, please do not open a public issue. Write to Fossasoft through [fossasoft.com](https://fossasoft.com) and we will answer.
