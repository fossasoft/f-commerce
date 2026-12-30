# Extensions

Plugins and themes are extensions. An extension is a `.fcmod.zip` file. f-commerce has **no public marketplace**: you choose packages from publishers you trust, and each package can tell the shop where its updates come from.

## Install an extension

1. In **Extensions > Installer**, paste the repository or release URL under **Add from GitHub**, then press **Install from GitHub**. f-commerce downloads, verifies, and installs the package in one flow.
2. For a local file, choose the `.fcmod.zip` under **Upload a package**. Once uploaded, press **Install** beside the package to deploy its files.
3. Switch to **Manage extensions**, choose a category such as **Shipping**, then install and configure what the package adds.

A repository URL uses its latest stable release. If a release contains several packages, paste the URL of the individual `.fcmod.zip` release asset. Use repositories from publishers you trust. f-commerce verifies the release asset's SHA-256 checksum and remembers the repository for updates.

From the command line, `php fc package github https://github.com/owner/repository` runs the same package installation flow. Add `--manual-updates` to leave automatic updates disabled.

Themes are quicker from **Design > Themes**: add one from GitHub or upload it, then one press uses it in a store. See [themes](themes.md).

### Private GitHub repositories

Public repositories need no account. For private ones, connect your own GitHub account, under **Private repositories** in **Extensions > Installer** or in **Design > Themes > Add from GitHub**:

1. Press **Connect GitHub**. GitHub opens in a new tab. Keep the page of your shop open.
2. Press **Create GitHub App**. GitHub makes a small app in your own account, for this shop only. It can read the contents of repositories and nothing else.
3. Choose **Only select repositories**, pick the ones your shop needs, and press **Install**.

The shop then lists the private repositories it can read. Press one to fill in its address. **Choose repositories** changes the choice later. Checks and updates, also the automatic ones, use the connection by themselves.

If the repositories belong to an organization, open **The repositories belong to an organization** and type its name first.

You can use a [fine-grained access token](https://github.com/settings/personal-access-tokens/new) instead: open **Use an access token** and paste it. Give it read access to **Contents** of the repositories. When it expires, updates stop until you paste a new one.

What the shop keeps is encrypted in its database. The key for it is the file `system/storage/github-key.php`: keep it when you move the shop, or connect again. The app is yours: no other shop and no one at f-commerce can use it. **Disconnect** makes the shop forget it; delete the app itself on GitHub, under **Settings > Developer settings > GitHub Apps**.

**Uninstall** (Extensions > Installer, the **Uninstall** button) removes the files again. **Delete** removes the package.

The built-in extension, "Default Extensions" (code `fcommerce`), holds the payment, shipping, module and report extensions that come with f-commerce. It updates together with [f-commerce](updates.md).

## Cash on delivery and checkout rules

**Cash On Delivery** (Extensions > Extensions > Payments) has a **Cash on delivery fee**. The fee is added to the order when the customer pays on delivery. Leave it at 0 for no fee.

**Shipping rules** and **payment rules** are in **Extensions > Extensions**, under the methods of **Shipping** and **Payments**. Each rule is a card that says when it applies, what it does to the cost, and where.

- **Add rule** opens the form. Choose when the rule applies: cart value, cart weight, products or categories in the cart, or a coupon. Then choose the cost: a fixed cost, an amount or a percentage more or less, by weight, or per item.
- Tick geo zones and methods to limit the rule to them. Tick none for all.
- Rules run from the first card to the last. Drag a card to change the order, or use the arrow keys on its handle.
- The switch on a card turns the rule on or off.
- **Compare prices as the shop shows them, with tax** decides what a cart value means. New rules have it on when the shop shows prices with tax. Rules made before 2.12.0 compare the sub-total before tax, as they did.

### Badges and the free shipping bar

A rule with a fixed cost of 0 and no geo zones can have a **badge**: a short text in each language, with a colour and an icon. It shows in the cart when the cart matches, and on the page of a product that matches on its own.

The **free shipping bar** in the cart follows these rules too. With a rule for free shipping from 60, the cart shows how much is left. The switch above the shipping rules turns the bar on or off for the default store. [Storefront](storefront.md) has the same switch for each store.

Weight has its own choices:

- **Up to weight** on a shipping rule: heavier orders do not get the rule. For free shipping from 50 euro up to 5 kg, choose Cart value from 50, Up to weight 5, and a fixed cost of 0.
- **Price per extra kilo** charges each started kilo above the **Included weight**. It works on top of any shipping method, such as a flat rate.
- **Weight Based Shipping** has rates such as `2:3.50,5:4.50` (up to 2 kg, up to 5 kg) and **Extra Weight**, the price of each started kilo above the last rate.
- **Free Shipping** has its own **Up To Weight**.

Payment rules change the payment fee. For Cash On Delivery that fee starts from the cash-on-delivery fee. The **Payment Fee** order total must stay enabled for the fee to appear at checkout.

The [ACS Courier](https://github.com/fossasoft/f-commerce-acs-courier) extension fills cash on delivery on a voucher when the order uses Cash On Delivery, or another payment method you tick under **Paid on delivery**. The amount is the order total, including the cash-on-delivery fee.

## Update an extension

Updates keep the extension's settings and back up the old files to `system/storage/update/extensions/`.

### Automatic GitHub updates

The GitHub install form offers automatic updates. To change it later, open the package's **Details** in **Extensions > Installer**, change **Apply new GitHub releases automatically**, and save. This applies only to installed packages whose GitHub repository matches the approved source. Local or JSON-source packages still update manually.

Schedule this command once per shop with the web files' owner and the shop's PHP 8.5+ CLI. For example, add this entry to that account's crontab, adapting both paths:

```cron
17 3 * * * cd /path/to/shop && /usr/bin/php fc package auto-update
```

The command applies newer stable releases with verified checksums and exits nonzero if any update fails. Run it from the command line once to check the setup before scheduling it. The manual **Check** button still works.

### Upload a newer package

Upload the newer `.fcmod.zip` in Extensions > Installer, the same way as the first time. When the extension is already installed, the upload updates it: old files out, new files in, version changed.

### From the extension's update source

When an extension has an update source, the Installer list shows it in the **Updates** column with a **Check** button. When a newer version is out, an **Update to x.y.z** button appears.

The update source comes from the extension's `install.json`, or you set it yourself: open **Details** and fill in **Update source**. You can paste a GitHub repository URL there as well. What you set by hand wins over the package.

| Source | Example | Where the update comes from |
|---|---|---|
| GitHub | `github:acme/f-commerce-gift-wrap` | The latest release of that repository. It must have a `.fcmod.zip` file attached. |
| JSON file | `https://acme.example/gift-wrap.json` | A small JSON file you host (see below) |

Every update must match a SHA-256 checksum, or it is not installed:

- GitHub gives one for every file attached to a release. A `<name>.fcmod.zip.sha256` file in the release works too.
- A JSON file must have a `sha256` field.

The version that counts is the one in the `install.json` inside the package, not the tag of the release. So one repository can publish several packages that each have their own version.

Only `https://` addresses are used.

After an update, if the extension has modifications that are turned on, refresh them in Extensions > Modifications.

### Which f-commerce an extension needs

Extensions > Installer shows the newest f-commerce an extension was tested with, and **Details** also the oldest one it needs. A package that needs a newer f-commerce than yours is not installed. When an update of an extension needs one, **Check** says so: update the shop first, then the extension.

## Build an extension

An extension is a zip with an `install.json` at the top, named `<code>.fcmod.zip`. The code is the folder name the extension gets under `extension/`. Use small letters, numbers and `_`.

```
gift_wrap.fcmod.zip
├── install.json
├── icon.png          optional package icon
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

For a custom icon, put `icon.png` or `icon.webp` next to `install.json`. Use a square image up to 256 × 256 pixels and 32 KiB. f-commerce shows a default icon when the package has no usable image.

### install.json

```json
{
  "name": "Gift wrap",
  "code": "gift_wrap",
  "version": "1.2.0",
  "author": "Acme",
  "link": "https://acme.example/gift-wrap",
  "description": "Lets customers add gift wrapping at checkout.",
  "update": "github:acme/f-commerce-gift-wrap",
  "fcommerce": {"min": "3.6.0", "tested": "3.11.0"}
}
```

| Key | |
|---|---|
| `name`, `version`, `author`, `description` | Shown in the Installer. Use [semantic versions](https://semver.org) such as `1.2.0`: updates compare them. |
| `code` | Optional. When set, an update with another code is refused. |
| `link` | Your website |
| `update` | Where updates come from: `github:owner/repository` or an `https://` address of a JSON file |
| `github` | Short for `"update": "github:..."`: just `owner/repository` |
| `fcommerce` | Which f-commerce it is made for. See [compatibility](#compatibility). |

### Compatibility

From f-commerce 3.11.0, `fcommerce` in `install.json` says which shops the extension is for. Both parts are optional, and older shops ignore them.

| Part | |
|---|---|
| `min` | The oldest f-commerce it works on. An older shop does not install it, and does not offer it as an update: it says which version it needs. |
| `tested` | The newest f-commerce you tried it on. It is shown in Extensions > Installer and never stops anything. |

Write versions as numbers: `3.6.0` or `3.6`. A new middle number of f-commerce only adds things, so an extension tested with 3.11 is fine on 3.12, and you do not need a new release of it each time. Only a new first number, such as 4.0, can ask for changes. Then the shop points out the extensions that were not tested with it, in Extensions > Installer and before it updates itself.

### Emails

From f-commerce 3.6.0, an extension can put its emails in **Design > Emails**, so that the shop can change their text. [How](emails.md#for-developers)

### A settings page

From f-commerce 2.5.0, `Fcommerce\System\Library\SettingForm` makes a settings page with tabs from a list of fields, so an extension needs no form template of its own:

```php
$tabs = ['general' => [
	'analytics_acme_status' => ['type' => 'switch'],
	'analytics_acme_id'     => ['type' => 'text', 'required' => true],
	'analytics_acme_secret' => ['type' => 'secret'],
]];

$data['setting_tabs'] = \Fcommerce\System\Library\SettingForm::build($this->language, $tabs, $values, 'analytics_acme_');
```

```twig
{% include '@application/common/setting_form.twig' %}
```

Texts come from your language file: `tab_general`, `entry_id` and `help_id`. A `secret` is never sent back to the browser; leaving it empty keeps the saved one. `values()` reads the posted form and `missing()` lists the required fields that are empty. The field types are in `system/library/setting_form.php`. From 2.8.0 there are also `products` (a list the admin searches in), `color` and `date`, and from 3.2.0 `languages`: a text for each language, saved as a list by `language_id`. Give it `'languages' => $this->model_localisation_language->getLanguages()`. A field can also bring its own `label` and `help`.

### Switches in System > Features

From 3.2.0 an extension can add its own switches to [System > Features](features.md#for-developers), with one file and two texts.

### Cookies and scripts

From 2.8.0, what an analytics extension returns waits until the visitor accepts cookies, when the shop has a cookie notice (System > Settings > Option). There is nothing to do in the extension. After a yes, the shop puts the code in the page and runs:

```js
$(document).on('fc:consent', function(e, agree) {
    // agree is true or false
});
```

In PHP, `\Fcommerce\System\Library\Storefront::consent($this->config, $this->request)` gives `true`, `false`, or `null` when the visitor has not answered. Use it before you send something about the visitor from the server.

**Statistics or advertising.** From 3.2.0 visitors can answer for each of the two. The shop owner says in **System > EU law > Cookies** which one your extension is, and it waits for that answer. For code of your own, ask for the kind:

```php
Storefront::consent($this->config, $this->request, 'statistics'); // or 'marketing'
```

```js
$(document).on('fc:consent', function(e, agree, kinds) {
    // agree: yes to all. kinds.statistics and kinds.marketing: one by one
});
```

From 2.19.0 visitors can change their answer with **Cookie settings** at the bottom of the page. Then the page loads again, with or without your code.

### What visitors do

From f-commerce 2.9.0 the shop reports what visitors do in one form, so an analytics extension does not have to search the pages for it. In the browser:

```js
fc.onTrack(function(event) {
    // event.event, event.id, event.value, event.currency, event.items
});
```

Put this in the code that your analytics extension returns. It runs after a yes to cookies, and it also gets the events that happened before that on the same page.

| Event | When |
|---|---|
| `view_item` | A product page opens |
| `search` | A search, with `term` |
| `view_cart` | The cart page opens |
| `add_to_cart`, `remove_from_cart` | The cart changes |
| `add_to_wishlist` | A product is saved |
| `begin_checkout` | The checkout opens |
| `add_shipping_info`, `add_payment_info` | A method is chosen, with `method` |
| `purchase` | The success page, with `order_id`, `tax`, `shipping` and `coupon` |
| `sign_up`, `contact` | An account is made, the contact form is sent |

Each of `items` has `product_id`, `model`, `name`, `brand`, `category`, `price` and `quantity`. Prices are what the customer sees, in their currency.

To report something of your own, call `$this->document->addEvent()` before the header is made, or put a list of events in `track` in the JSON answer of an ajax call. `\Fcommerce\System\Library\Tracking::event('name', ['key' => 'value'])` makes one.

**Sales from the server.** A customer may never come back from the bank's page. To report the sale anyway, listen to the event that runs after an order gets a status, and ask for its visit:

```php
$tracking = new \Fcommerce\System\Library\Tracking($this->registry);

$visit = $tracking->takeVisit($order_id, 'acme');

if ($visit !== null) {
    $event = $tracking->purchase($order_id);
    // Send $event. $visit has the cookies of Google, Meta and TikTok, such as _fbp
}
```

`takeVisit()` answers once for each order and extension, and only when the customer accepted cookies. The id of the purchase is the same as in the browser, so the ad network counts the two as one. Send it inside `fc_defer()` so the customer does not wait.

### Advertising by email

An extension that sends advertising gives each email a link to stop it. From 3.2.0 the shop has one list for all of them:

```php
$unsubscribe = new \Fcommerce\System\Library\Unsubscribe($this->registry);

if (!$unsubscribe->stopped([$email])) {
    $link = $unsubscribe->link($email, $store_url, $language_code);

    $mail->setHeaders($unsubscribe->headers($link)); // the button of the mail program
    $mail->setHtml($html . $unsubscribe->html($link, $language_code));
}
```

`stopped()` takes many addresses at once and gives back those that said stop, with the key they had.

### Texts and data that the law asks for

| Event | Use it to |
|---|---|
| `catalog/model/checkout/delivery.getCountries/after` | Change the countries that the cart shows, when your shipping method has zones of its own |
| `admin/model/customer/personal_data.getData/after` | Add what your extension keeps about a customer to the copy of their data |

### When products change

From f-commerce 3.4.0 one event tells you which products were added, changed or deleted, whether that came from the product form, the import, the REST API or the command line. It comes once for all products that were saved together. Listen to `admin/product/change`:

```php
namespace Fcommerce\Admin\Controller\Extension\Acme\Event;

class Products extends \Fcommerce\System\Engine\Controller {
	public function index(string &$route, array &$args): void {
		foreach ($args[0] as $product_id => $product) {
			// $product['action']: add, change or delete
			// $product['fields']: what changed when that is known, such as price, quantity or product_description
		}
	}
}
```

Keep it short, or only write down which products changed and send them to the other system from a cron task. An import can save hundreds of products at once.

Extensions that listen to `admin/model/catalog/product.editProduct/after` still hear of every change, one product at a time.

### Change products from your extension

`ProductChange` takes only what changes, for one product or for many. It lets variants follow their main product, writes the [price history](legal.md#the-lowest-price-of-30-days), renews campaign prices and tells the other extensions. In the admin:

```php
$change = new \Fcommerce\System\Library\ProductChange($this->registry);

$done = $change->change([
	42 => ['price' => 12.5, 'quantity' => 7],
	43 => ['product_code' => ['EAN' => '5201234567890']]
]);
// [42 => ['before' => ['price' => '10.0000', …], 'after' => ['price' => '12.5000', …], …], …]

$ids = $change->find('SKU', 'TEE-1'); // more than one when several products have it
```

What did not change is not saved again and is not in the answer. The fields are described at the top of `system/library/product_change.php`. When you call it many times, put it in `$change->hold(function() use ($change) { … })`: campaigns and extensions then follow once at the end.

### The import of products

From 3.4.0 an extension can add columns and kinds of files to [Catalog > Import](import.md), with events. All of them start with `admin/`:

| Event | Use it to |
|---|---|
| `admin/import/fields` | Add a column: `$args[0]['acme_shelf'] = ['label' => 'Shelf', 'alias' => 'shelf, rack']`. `alias` has more names by which it is recognised. `language` makes one for each language, and with `clear` an empty cell can empty it. |
| `admin/import/check` | Say what is wrong with a row, in the preview and in the import. `$args[0]` has the rows by number, each with `product_id` (0 for a new one) and `values`. Put texts in `$args[1][$number][]` and the row is left out. |
| `admin/import/saved` | Save your columns. `$args[0]` has the values by `product_id`, such as `[42 => ['acme_shelf' => 'B4']]`. |
| `admin/import/kinds` | Take one more kind of file: `$args[0][] = 'xml';` |
| `admin/import/file` | Make a CSV of it before it is read. `$args[0]` is the path of the file: write the CSV to the same path. `$args[1]` is the name that it had. |

`admin/import/saved` runs again for the same rows when a step was cut off, so save the way that a second time changes nothing. Taking an import back does not bring your own columns back.

### Blocks for the Page Builder

From f-commerce 3.0.0 an extension can add blocks to the [Page Builder](page-builder.md). A block is a list of settings in `builder/<name>.php` and a Twig template. The editor makes the form, the shop cleans and translates the values.

```
gift_wrap.fcmod.zip
├── builder/papers.php                                 the settings
├── admin/language/en-gb/builder/papers.php            the words in the editor
├── catalog/view/template/builder/papers.twig          what visitors see
└── catalog/controller/builder/papers.php              optional: data from the shop
```

```php
<?php
// builder/papers.php
return [
	'icon'       => 'gift',
	'controller' => true,
	'fields'     => [
		'title' => ['type' => 'line', 'translate' => true, 'default' => 'Choose your paper'],
		'text'  => ['type' => 'rich', 'translate' => true],
		'limit' => ['type' => 'number', 'min' => 1, 'max' => 12, 'default' => 4],
		'style' => ['type' => 'select', 'options' => ['plain', 'card'], 'default' => 'card', 'tab' => 'look'],
		'link'  => ['type' => 'link']
	]
];
```

```php
<?php
// admin/language/en-gb/builder/papers.php
$_['heading_title']      = 'Gift papers';
$_['text_help']          = 'The papers a customer can choose from.';
$_['entry_title']        = 'Title';
$_['entry_limit']        = 'How many papers';
$_['option_style_plain'] = 'Plain';
$_['option_style_card']  = 'Card';
```

```twig
{# catalog/view/template/builder/papers.twig #}
<h3{{ edit.title }}>{{ title }}</h3>
<div{{ edit.text }}>{{ text }}</div>
<ul>{% for paper in papers %}<li>{{ paper.name }}</li>{% endfor %}</ul>
{% if link.href %}<a href="{{ link.href }}"{{ link.attributes }} class="btn btn-primary">{{ title }}</a>{% endif %}
```

| Type | In the editor | In the template |
|---|---|---|
| `line`, `text` | One line, or more lines | Safe to print |
| `rich` | Text with bold, links, lists and headings | Clean HTML |
| `select`, `toggle` | A choice of `options`, a switch | The option, true or false |
| `number` | A slider from `min` to `max`, with `step` and `unit` | A number |
| `color` | A colour of the theme or an own one | A CSS value, or nothing |
| `image` | A picture from the file manager | The path below `image/` |
| `icon` | One of the shop's icons | An `<svg>` |
| `link` | A page of the shop or an address | `link.href` and `link.attributes` |
| `ids` | `'of' => 'product'`, `'category'` or `'manufacturer'`, up to `max` | A list of ids |
| `items` | A list of things with `fields` of their own, up to `max` | A list |
| `order` | Parts from `options` that can be sorted and left out. Those in `always` stay | A list of the parts, in their order |

- `translate` gives a text for each language. The template gets the one of the visitor.
- `tab` is `content` (default) or `look`. `if` shows a field only with some values of another one: `'if' => ['style' => ['card']]`.
- `{{ edit.title }}` in the tag around a translated text lets people click it and write. Visitors never get it.
- `'group' => 'shop'` puts the block in another group of the editor: `layout`, `content`, `shop` or `extension`.
- `'container' => true` makes a block that other blocks go into. The template prints them with `{{ blocks }}`.
- `'kinds' => ['product']` offers the block only on these pages: `home`, `information` (campaign pages too) or `product`. On a product page the template and the controller get everything about the product in `product`.
- `'once' => true` allows the block once on a page.
- Do not call a setting `id`, `language`, `edit`, `blocks`, `product` or `empty`: the shop uses these names itself.

With `'controller' => true` the shop asks your controller for data first. Return a list, or `false` when there is nothing to show. The page then goes without the block:

```php
namespace Fcommerce\Catalog\Controller\Extension\GiftWrap\Builder;

class Papers extends \Fcommerce\System\Engine\Controller {
	public function index(array $props, array $data): array|false {
		$this->load->model('extension/gift_wrap/module/papers');

		$papers = $this->model_extension_gift_wrap_module_papers->getPapers($props['limit']);

		return $papers ? ['papers' => $papers] : false;
	}
}
```

The block stands in a `<div class="fcb fcb-gift-wrap-papers">`. When it fails, the page is shown without it and the error log says why. A package may have nothing but blocks: it works as soon as it is installed.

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

Make the checksum with `sha256sum gift_wrap.fcmod.zip`. Add the same [`fcommerce`](#compatibility) as in `install.json`, so that a shop that is too old does not offer the update.

### What an update does

1. Downloads the package and checks its SHA-256.
2. Checks that it holds an `install.json`, that the code matches, that the shop is new enough for it, and that no path leaves its folder.
3. Backs up `extension/<code>/` and the old package to `system/storage/update/extensions/`.
4. Unpacks the new files next to the old folder, then swaps the two, so the shop never runs half an extension. Files the new version dropped are gone.
5. Copies `image/` and `system/storage/` files, and records new ones so uninstall removes them.
6. Saves the new version, name and description.
7. Replaces the extension's modifications with the ones in the new package, keeping which were turned on.

Settings, database tables and the extension's entries in Extensions > Extensions are left alone. If a version needs to change its tables, do it in your extension's code, for example when its settings page opens and finds an older schema.

### Reporting payment activity

A payment extension can report verified activity to **Shop health** and **Sales > Payment exceptions** without adding a provider-specific integration to core. In your server-side callback or reconciliation code, report the capture after verifying it and saving it in the extension’s own payment records.

```php
$monitor = new \Fcommerce\System\Library\PaymentMonitor($this->registry, 'your_gateway', 'Your Gateway');
$monitor->paid($reference, $order_id, $amount, $currency, $transaction_reference);
```

Use the installed payment code as the provider identifier and a stable, case-insensitive reference unique to that provider and capture. The amount is a decimal string in the payment currency (for example `'49.90'`), and the currency is a three-letter uppercase code. The optional final argument can be `held`, `multiple_payments`, `amount_changed` or `provider_review` when the extension has verified an exception. Core also surfaces missing and held orders. Extensions determine exceptions such as multiple charges themselves, since some payment methods allow split payments.

A repeated `paid()` call with the same reference leaves the original record intact. After confirmation from the provider, use `$monitor->refunded($reference, $cumulative_amount)` or `$monitor->reversed($reference)` to update an observed payment. A fully refunded or reversed payment leaves the open inbox. These calls record evidence only. Keep all payment state changes and refund actions in the extension. The inbox can link to the extension’s existing order tab, subject to admin permissions.

myPOS and Piraeus Bank already appear through their existing payment records. Extensions supporting core versions before 2.16 can use `class_exists(\Fcommerce\System\Library\PaymentMonitor::class)` before calling this API.
