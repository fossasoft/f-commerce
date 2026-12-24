# Install

## What you need

- PHP 8.5 or newer, with curl, gd, mbstring, openssl, zip, and mysqli or pdo_mysql
- MySQL 5.7+ or MariaDB 10.3+, and an empty database
- Apache or nginx

For production, keep PHP's built-in OPcache enabled (`opcache.enable=1`) so PHP can reuse compiled code. Keep `opcache.validate_timestamps=1` so one-click updates can load the new files. PHP 8.5 loads OPcache automatically. Remove any `zend_extension=opcache` line carried over from an older PHP configuration.

## In the browser

1. Download the latest `f-commerce-x.y.z.zip` from [Releases](https://github.com/fossasoft/f-commerce/releases). Check it if you like: each release has a `.sha256` file next to the zip.
2. Unzip it and upload what is inside the `f-commerce` folder to your site.
3. Open your site in a browser. The installer starts by itself.
4. It asks you to open one file on your server and copy a code from it. This proves that the site is yours.
5. Enter the database details from your hosting company.
6. Enter the shop name and make your admin account. The shop is installed in English: add other languages afterwards with [language packs](languages.md).
7. Enter your mail server (SMTP), so customers get their order emails. The installer sends a test message to your address and saves the details only when it works. You can skip this step and do it later in **System > Settings > Mail**.
8. Delete the `install` folder.

The installer never deletes existing tables. If the database already has a shop, it stops and tells you.

## From the command line

```sh
FC_PASSWORD='a long password' FC_DB_PASSWORD='database password' \
php install/cli_install.php --url https://shop.example/ --name "My shop" \
  --firstname Anna --lastname Smith --email anna@example.com \
  --db_username shop --db_database shop
```

Passwords come from the environment, so they do not show in the process list. `php fc install` takes the same options, see [command line](cli.md).

| Option | Default | |
|---|---|---|
| `--url` | | The full shop address, ending in `/` (required) |
| `--name` | | Shop name (required) |
| `--firstname`, `--lastname`, `--email` | | The admin account (required) |
| `--username` | `admin` | Admin user name |
| `--country` | `GR` | Shop country, as a two letter code |
| `--currency` | `EUR` | Shop currency code, such as `EUR`, `USD` or `JPY` |
| `--demo` | `0` | `1` adds the demo shop: Fossasoft gift boxes, apparel and accessories, with pictures, categories, a brand, banners, a sale price and a quantity discount |
| `--db_username`, `--db_database` | | Database (required) |
| `--db_hostname` | `localhost` | |
| `--db_port` | `3306` | |
| `--db_prefix` | `fc_` | Small letters, numbers and `_` |
| `--db_driver` | `mysqli` | or `pdo` |
| `--db_ssl_key`, `--db_ssl_cert`, `--db_ssl_ca` | | For a database that needs TLS: the text of the certificate, such as `"$(cat ca.pem)"`. With a CA certificate, the shop also checks that it talks to the right server |
| `--smtp_hostname` | | Your mail server, such as `smtp.example.com`. Without it the shop sends no emails until you add one in System > Settings > Mail |
| `--smtp_security` | `tls` | `tls` (STARTTLS), `ssl` or `none` |
| `--smtp_port` | `587` | `465` with `ssl`, `25` with `none` |
| `--smtp_username` | | Usually your full email address |

| Environment | |
|---|---|
| `FC_PASSWORD` | Admin password, at least 10 characters |
| `FC_DB_PASSWORD` | Database password |
| `FC_SMTP_PASSWORD` | Password of the mail account |

With `--smtp_hostname`, the installer sends a test message to `--email`. If that fails, the shop is still installed, with email off, and the installer says why.

## After you install

- **Apache:** rename `.htaccess.txt` to `.htaccess`. It gives friendly page addresses, blocks access to private files, and passes the `Authorization` header to the [REST API](rest-api.md). Then turn on SEO URLs in System > Settings > Server.
- **nginx** does not read `.htaccess` files. Without these rules your logs and backups can be read by anyone. Put them inside the `server { }` block of the shop, and take out the `location / { }` that is there. Keep the part for PHP (`location ~ \.php$`), and put these rules above it:

  ```nginx
  # Private files
  location ^~ /system/ { deny all; }
  location = /fc { deny all; }
  location = /cron.php { deny all; }
  location = /php.ini { deny all; }
  location ~ /\.(?!well-known) { deny all; }
  location ~* \.(twig|tpl|sql|log|ini|lock|sh|bak|dist|zip)$ { deny all; }
  location ~* /(?!(robots|llms|llms-full|indexnow-[a-f0-9]+)\.txt$)[^/]*\.txt$ { deny all; }

  # Uploaded pictures: nothing in this folder may run, or open as a page
  location ^~ /image/ {
    location ~* \.(php\d?|phtml|pht|phar|phps|cgi|pl|py|sh|shtml|html?|svgz?)$ { deny all; }
    location ~ /\. { deny all; }
    expires 7d;
  }

  # Real .md files stay private. Other .md addresses are pages as text, for AI assistants
  location ~* \.md$ { if (-f $request_filename) { return 403; } rewrite ^/(.+)$ /index.php?_route_=$1 last; }

  # Styles, scripts and fonts
  location ~* \.(css|js)$ { expires 1h; if ($arg_v) { expires 1y; } }
  location ~* \.(png|jpe?g|gif|webp|avif|ico|woff2?)$ { expires 7d; }
  add_header X-Content-Type-Options nosniff;
  gzip on;
  gzip_types text/css application/javascript application/json image/svg+xml text/plain application/xml;

  # Clean addresses
  location / { try_files $uri $uri/ @shop; }
  location @shop { rewrite ^/(.+)$ /index.php?_route_=$1 last; }
  ```

  Test and load them with `nginx -t && nginx -s reload`. Then open `/system/config/check.html` on your shop: it must say "403 Forbidden". The admin dashboard tries the same address and shows a red warning when the file opens. For a shop in a subfolder, put the folder in front of each address, such as `/shop/system/`.

- **Speed:** new shops send compressed pages. A shop installed before 2.18.0 keeps its own setting: put `5` in **System > Settings > Server > Output Compression Level**, unless your server already compresses pages.
- **From an older version:** updates never change your own `.htaccess`. Shops installed before 2.14.0 get compression and browser caching when you copy the new rules from `.htaccess.txt`.
- The admin offers to move the storage folder out of the web folder. Say yes if your hosting allows it. [Updates](updates.md) keep working when you do.
- You may rename the `admin` folder. Updates find it wherever it is.
- Add one [cron job](#add-the-cron-job), so campaigns, currency rates and data removal requests run on time.
- Behind Cloudflare or another proxy, list the proxy's addresses in `TRUSTED_PROXIES` in both config files (see [security](security.md#behind-a-proxy-or-cloudflare)), or every visitor will seem to come from the proxy.

## Add the cron job

The shop, checkout, orders, emails and one-click updates work without a cron job. Some features need one, so add it to every shop:

```cron
0 * * * * /usr/bin/php /path/to/shop/cron.php
```

It runs every hour, and f-commerce decides which tasks are due. Use PHP 8.5 or newer, and the user that owns the shop's files. Many hosting companies have a page for cron jobs in their control panel.

| Task | How often | Without the cron job |
|---|---|---|
| Campaigns | Every hour | Products that start to match a campaign later may not get its sale price. Campaigns still end on time |
| Currency rates | Every day | Exchange rates stay old |
| Prices in the past | Every hour, with the campaigns | Sales that begin or end by their date, and imports, are missing from the [lowest price of 30 days](legal.md#the-lowest-price-of-30-days) |
| Withdrawals | Every hour | A [confirmation](legal.md#withdraw-from-an-order) that could not be sent is not tried again |
| Data removal requests (GDPR) | Every day | Approved requests are never carried out |
| Subscriptions | Every day, off at first | Renewals are not charged. Turn this task on if you sell subscriptions |

Extensions can add their own tasks. Piraeus Bank adds one that asks the bank about payments whose answer got lost. Some extensions have tasks that run every minute. They need `* * * * *` in place of `0 * * * *`: the other tasks still run only when they are due. See all tasks, and turn them on or off, in **Extensions > Cron Jobs**.

A task that takes long can have its own line, so the others do not wait for it: `php cron.php --task=<code>`. The same task never runs twice at the same time.

To test it, run `php fc cron run` in the folder of the shop. `php fc cron list` shows the tasks. See [command line](cli.md#cache-maintenance-cron).

**If your hosting can only call a web address,** let it call the one in Extensions > Cron Jobs every hour. It ends in a secret key made at install, so keep it private. Without the key it says "page not found". `cron.php` itself only runs from the command line.

**Extensions and themes from GitHub** can update by themselves with a second cron job. See [automatic GitHub updates](extensions.md#automatic-github-updates).
