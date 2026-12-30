# Command line

f-commerce has a command line tool, `fc`, in the shop folder next to `index.php`. You can use it to look after a shop over SSH, to script changes, or to get back in when the admin is locked.

```sh
cd /path/to/shop
php fc help
```

Run it as the user that owns the shop's files (often `www-data` or your hosting account), so files it writes belong to the web server too:

```sh
sudo -u www-data php fc cache flush
```

`fc` starts the admin without a browser. Commands go through the admin's own code, so the admin's checks still apply: user rights, password rules, unique emails, the backup format and the order rules. It only runs from the command line: over the web it answers "not found".

## How commands look

```
php fc <command> <subcommand> [arguments] [--options]
```

- `php fc help` lists the commands, `php fc help user` lists the subcommands of `user`, and `php fc help user create` explains one subcommand.
- Options are written `--name=value`, or `--name` for yes/no options.
- Commands that delete or replace things ask first. `--yes` (or `-y`) answers yes, for scripts.
- Data goes to standard output and messages to standard error, so `php fc product list --format=json > products.json` gives a clean file.
- The exit code is `0` when the command worked and `1` when it failed. `core check-update` and `package check` return `2` when an update is out.

### Options for every command

| Option | What it does |
|---|---|
| `--format=<f>` | `table` (default), `json`, `csv`, `yaml`, `ids` (the first column, separated by spaces) or `count` |
| `--fields=<a,b>` | The columns to show, in this order |
| `--user=<user>` | Run as this admin user: id, username or email. The default is the first active user with full control (the user permission right). With `--user`, commands only do what that user may do in the admin. |
| `--path=<folder>` | Run on the shop in this folder |
| `--admin=<folder>` | The admin folder, if it was renamed and is not found by itself |
| `--lang=<code>` | Language of the admin's messages, the code of an installed language, such as `el-gr` once the Greek pack is installed. Default: `en-gb` |
| `--yes`, `-y` | Answer yes to every question |
| `--quiet`, `-q` | Only data and errors |
| `--no-color` | No colours. `NO_COLOR` in the environment does the same |
| `--debug` | Show PHP warnings and where an error happened |

## Commands

### core: version and updates

```sh
php fc core version              # 1.4.0
php fc core version --extra      # also PHP, database, addresses and folders
php fc core check-update         # looks at GitHub releases; exit code 2 if there is a newer version
php fc core update               # updates the core, like System > Maintenance > Updates
php fc core update-db            # database changes after you copied files by hand
php fc core verify-checksums     # compares the core files with the release
```

`core update` does the same steps as the admin page: download, check the SHA-256, unpack, back up the files that change, copy, then update the database. Each step runs in its own PHP process, so the last step runs on the new code. Restore a backup in **System > Maintenance > Updates** if something goes wrong.

`core verify-checksums` reads `system/manifest.json`, which comes with every release zip. It lists core files that were **changed** or are **missing**, and PHP files in the core folders that are not part of the release (**unknown**). Someone who breaks into a shop usually leaves such a file behind, so check every one you do not know. `--all` lists unknown files of every type.

### db: the database

```sh
php fc db tables                         # tables, rows and size
php fc db size
php fc db query "SELECT COUNT(*) FROM fc_order"
php fc db export                         # writes f-commerce-<date>.sql here
php fc db export backup.sql --tables=product,product_description
php fc db export - | gzip > backup.sql.gz
php fc db import backup.sql
```

`export` and `import` use **System > Maintenance > Backup / Restore**, so the files work in both places. A restore only runs lines in the exact format f-commerce writes backups in. It refuses the whole file if one line is different, so a changed backup file cannot run other SQL. `db query` asks before running anything that is not a `SELECT`, `SHOW`, `DESCRIBE` or `EXPLAIN`.

### cache, maintenance, cron

```sh
php fc cache flush             # data cache and compiled templates
php fc cache flush --images    # also the resized images

php fc maintenance on          # visitors see the maintenance page
php fc maintenance off
php fc maintenance status      # "on" (exit 0) or "off" (exit 1)

php fc cron list
php fc cron run                # the tasks that are due, like cron.php
php fc cron run subscription   # one task, now
php fc cron enable subscription
php fc cron disable gdpr
```

### feature: parts of the shop on and off

```sh
php fc feature list                      # the switches of System > Features
php fc feature list --group=eu --off     # rules of the EU that are off
php fc feature off wishlist compare
php fc feature off unit_price --place=list
php fc feature on blog --store=2
php fc feature reset blog --store=2      # follow the main store again
```

See [features on and off](features.md).

### setting: settings

```sh
php fc setting list mail                         # keys that contain "mail"
php fc setting get config_name
php fc setting set config_name "My shop"
php fc setting set config_captcha_page '["login","register"]' --json
php fc setting set payment_cod_order_status_id 1 --code=payment_cod
php fc setting delete foo_bar
```

Values are saved the way the admin's forms save them, and shown as plain text. `--raw` shows them as saved. A new setting that does not start with `config_` needs its group in `--code`. `--store=<id>` works on another store.

### search-replace: change text everywhere

```sh
php fc search-replace http://old.example https://shop.example --dry-run
php fc search-replace http://old.example https://shop.example
```

This replaces text in every text column of the shop's tables, for example after you move the shop to a new address. Case matters. The text is also replaced where it is saved HTML-escaped (as the admin's forms save text) and JSON-escaped (as lists are saved, with `\/` for `/`). `--dry-run` only counts. Back up first with `php fc db export`. After a move, also change `HTTP_SERVER` and `HTTP_CATALOG` in both `config.php` files.

### user: admin users

```sh
php fc user list
php fc user create anna anna@example.com --firstname=Anna --lastname=Smith --group=Administrator
php fc user update anna --status=0
php fc user reset-password anna                 # makes a strong password and shows it once
echo 'my new password' | php fc user reset-password anna --password=-
php fc user unlock anna                          # clears failed logins and two-factor tries
php fc user delete anna
php fc user groups
```

Without `--password`, `create` and `reset-password` make a 20 character password and show it once. The admin's password rules apply. Nobody can give a user more rights than they have, and nobody can delete their own account.

### captcha: Google reCAPTCHA and Cloudflare Turnstile

```sh
php fc captcha status
php fc captcha configure turnstile --site-key=0x4AAA... --secret-key=-   # reads the secret from standard input
php fc captcha enable turnstile
php fc captcha pages login,register,guest,admin_login
php fc captcha disable --admin-only    # the way back in when a wrong key locks the admin login
php fc captcha disable                 # off on every page
```

See [captcha](captcha.md).

### extension and package: extensions

```sh
php fc package list                              # with the f-commerce each one needs and was tested with
php fc package add hello.fcmod.zip --install    # a newer version of an installed package updates it
php fc package check                             # newer versions at each package's update source
php fc package update hello
php fc package source hello github:owner/repo
php fc package uninstall hello
php fc package delete hello

php fc extension list --type=payment
php fc extension install payment cod
php fc extension enable payment cod
php fc extension enable theme starter --store=0
php fc extension disable payment cod
php fc extension uninstall payment cod
```

A **package** is a `.fcmod.zip` file from **Extensions > Installer**. One package can hold several **extensions** (payment methods, modules, themes and so on), which you then install in **Extensions > Extensions**. See [extensions](extensions.md).

### theme: Theme Builder

```sh
php fc theme presets
php fc theme import ocean          # a preset
php fc theme export look.json      # copy a look to another shop
php fc theme import look.json
php fc theme reset
```

### product, order, customer: shop data

```sh
php fc product list --search=shirt --status=1 --all
php fc product get 42 --format=json
php fc product create --model=TEE-1 --name="Blue tee" --price=19.90 --quantity=50
php fc product create --json=product.json
php fc product update 42 --price=17.50
php fc product update 42 --contents=250 --contents-unit=g   # for the price per kilo
php fc product delete 42
php fc product batch --json=products.json                   # create or change up to 100 at once
php fc product stock --sku=TEE-1                            # stock and price of products and variants
php fc product stock --all --format=csv                     # of all of them
php fc product stock --json=stock.json                      # change up to 500 at once

php fc product import prices.xlsx --dry-run                 # say what would change
php fc product import prices.xlsx --match=SKU --mode=change
php fc product undo 12                                      # take an import back
php fc product imports
php fc product schedules                                    # the automatic imports
php fc product fetch "My supplier"                          # one of them now
php fc product export products.xlsx                         # all products, for the import

php fc order list --status=1 --from=2026-12-01
php fc order get 1001
php fc order history 1001
php fc order status 1001 Processing --comment="Packed" --notify
php fc order statuses

php fc customer list --search=anna
php fc customer create --firstname=Anna --lastname=Smith --email=anna@example.com
php fc customer update anna@example.com --status=0
php fc customer delete anna@example.com
```

These commands use the same fields as the [REST API](rest-api.md): `--json=<file>` takes the same JSON as `POST /v1/products` or `/v1/customers`, and `--format=json` prints what `GET` returns. Lists show 20 at a time. Use `--page`, `--limit` (up to 100) or `--all`.

`product import` takes the same files as **Catalog > Import**, with the same profiles and rules. See [import products](import.md). It returns `1` when a row has an error.

`order status` works like the history form on the admin's order page: stock, coupons, reward points and store credit follow the new status. If they no longer cover the order, it gets the fraud status and the command says so.

### option, attribute, attribute-group, filter, filter-group

What products are described with. Each one has `list`, `get`, `create`, `update` and `delete`, with the same fields as the [REST API](rest-api.md#many-products).

```sh
php fc option list
php fc option create --json=size.json
php fc attribute-group create --name=Details
php fc attribute create --name=Material --group_id=3
php fc filter list --format=json
```

One that a product needs cannot be deleted.

### install: install without a browser

```sh
export FC_PASSWORD='admin password' FC_DB_PASSWORD='database password'
php fc install --url=https://shop.example/ --name="My shop" --firstname=Anna --lastname=Smith \
  --email=anna@example.com --db_username=shop --db_database=shop
```

This is the command line installer of [install](install.md#from-the-command-line). Passwords come from the environment, so they stay out of your shell history. Add `--smtp_hostname`, `--smtp_username` and `FC_SMTP_PASSWORD` to set up email too. Delete the `install` folder afterwards.

## Scripts and cron

```sh
# Every night: back up the database and keep 14 days
cd /path/to/shop && php fc db export /backups/shop-$(date +\%F).sql --quiet
find /backups -name 'shop-*.sql' -mtime +14 -delete

# Tell me when an update is out
php fc core check-update --quiet; [ $? -eq 2 ] && echo "f-commerce update available"

# Prices up 5% for one manufacturer. Variants without a price of their own follow.
for id in $(php fc product list --manufacturer=8 --all --format=ids); do
  price=$(php fc product get "$id" --fields=price --format=json | php -r 'echo json_decode(stream_get_contents(STDIN))->price * 1.05;')
  php fc product update "$id" --price="$price"
done
```

## Security

- `fc` and everything it loads only run from the command line. The `.htaccess` and nginx rules in [install](install.md) also stop the web server from sending the `fc` file.
- Anyone who can run `fc` can also read `config.php`, which holds the database password. Treat shell access as full control of the shop.
- Commands that change data run as an admin user and need that user's rights. Use `--user` to act as a user with fewer rights.
- Keep secrets out of your shell history: `--password=-` and `--secret-key=-` read them from standard input, and the installer reads passwords from the environment.
