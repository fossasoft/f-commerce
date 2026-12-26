# Features on and off

**System > Features** has a switch for each part of the shop. Switch off what you do not use:

- its pages, links, buttons and menus are gone, in the shop and in the admin
- nothing that you saved is deleted, so everything is back when you switch it on again
- the address of a page that is off says "not found" in the shop. In the admin it says which switch it belongs to.

An update switches nothing off.

## The switches

| Group | What is in it |
|---|---|
| EU law | [Withdrawal button](legal.md#withdraw-from-an-order), [order button](legal.md#the-order-button), [terms with every order](legal.md#terms-with-every-order), [consent for downloads](legal.md#downloads), [countries and ways to pay](legal.md#delivery-and-payment-before-the-checkout), [lowest price of 30 days](legal.md#the-lowest-price-of-30-days), [price per unit](legal.md#the-price-per-unit), [product safety](legal.md#product-safety), [recalls](legal.md#recalls), [guarantee notice and label](legal.md#the-guarantee-notice-and-the-label), [company details](legal.md#company-details), [how reviews are checked](legal.md#reviews), [cookies](legal.md#cookies), [personal data](legal.md#requests-for-personal-data), [unsubscribe link](legal.md#newsletters), [accessibility statement](legal.md#accessibility) |
| Products | Reviews, wish list, compare, specials page, brand pages, search suggestions, suggestions in the cart, subscriptions, downloads, campaigns, [import products](import.md), [automatic imports](import.md#automatic-imports) |
| Orders and checkout | Checkout without an account, invoices for companies, free shipping bar, coupons, reward points, store credit, returns, payment problems |
| Customers | Newsletter, affiliates, customer flags, customers online, customer activity |
| Pages and design | Blog, comments, contact page, site map page, currency menu, language menu, Page Builder, Page Builder for products, Theme Builder, custom code |
| Search engines and AI assistants | Structured data, sitemap.xml, llms.txt, pages as Markdown, IndexNow |
| System | REST API, lists of orders and customers |
| Extensions | What your extensions add |

**Switch all off** in the group **EU law** is for shops that sell only to companies, or only outside the EU. The admin asks before it switches one of these off.

## Only in some places

Some features have boxes under **Show it in**. For example, the price per unit can be on the product page and in the cart, but not in lists. The recalls can have a link at the bottom of the page, or only the notice on the product.

## What customers already paid for

Some things stay within reach while their feature is off:

- **Subscriptions** that run go on. The customer finds them in the account and you in **Sales > Subscriptions**, so both can stop them. Products with a subscription plan are not for sale.
- **Downloads** stay in the account of everybody who paid for one, and new buyers of a product with a file get it too.

## Each store by itself

With more than one [store](admin.md), choose the store at the top of the page. A store does what the main store does, until you choose **on** or **off** for it.

A page of the admin belongs to all stores, so it is gone only when the feature is off in every store. A few switches are for the whole shop and show only for the main store.

## What waits for something

- **"Does nothing yet"**: the feature is on, but needs a detail first, such as the page for the cookie question. **Settings** opens the right place.
- **"Off, because … is off"**: the feature needs another one. Comments need the blog.

**System > Maintenance > Shop health** lists both for the rules of the EU.

## Who can change them

The user group needs `setting/feature` in **System > Users > User Groups**.

## From the command line

```sh
php fc feature list                       # all of them, and where they are off
php fc feature list --off                 # only what is off
php fc feature off wishlist compare
php fc feature off unit_price --place=list
php fc feature on blog --store=2          # only in store 2
php fc feature reset blog --store=2       # store 2 does what the main store does again
```

The [REST API](rest-api.md) lists what is on in `features` of `GET /v1/store`.

## For developers

Ask before you show something that belongs to a feature:

```php
if ($this->feature->on('wishlist')) { … }
if ($this->feature->on('unit_price', 'cart')) { … }          // one of its places
if ($this->feature->in('company', $store_id, 'email')) { … } // another store, such as in an email
```

- `$this->url->link()` gives an empty address for a page that is off. A link or a button without an address is taken out of the page, also in themes that do not know the features.
- In the admin, `data-fc-feature="unit_price"` on an element hides it while the feature is off. The fields are still sent, so saving the form does not empty them.

An extension can have switches of its own. Put them in `extension/<code>/system/config/feature.php`, and they are on the page and in `php fc feature` while the extension is installed:

```php
return [
	'size_guide' => [
		'places'  => ['product', 'cart'],
		'catalog' => ['extension/acme/product/size_guide'],
		'admin'   => ['extension/acme/catalog/size_guide']
	]
];
```

| Key | What it does |
|---|---|
| `group` | Where it is on the page: `eu`, `product`, `order`, `customer`, `page`, `seo` or `system`. Without it: Extensions |
| `places` | Where it can be off by itself |
| `catalog` | Controllers of the shop that are gone while it is off, or one method: `extension/acme/feed.csv` |
| `admin` | Pages of the admin that are gone while it is off in every store |
| `setting` | A switch that your extension already has: `['acme', 'acme_status']`. Both are the same switch then |
| `ready` | A setting that has to be filled in before it does something |
| `clear` | Settings that count as empty while it is off: `['acme_page_id' => 0]` |
| `needs` | Features without which it is off too |
| `global` | `true` when it is the same for all stores |
| `default` | `false` when it starts switched off |
| `page` | The admin page with its settings |

The code gets the name of the extension in front: `$this->feature->on('acme_size_guide')`. The words are in `extension/<code>/admin/language/en-gb/feature.php`:

```php
$_['feature_size_guide'] = 'Size guide';
$_['help_size_guide']    = 'A table with sizes next to the options.';
$_['place_product']      = 'Product page';
```

Before version 3.2.0 there is no `$this->feature`. Ask with `$this->registry->has('feature')` when your extension also runs on older shops.
