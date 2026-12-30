# Themes

A theme changes how the shop looks: its colours, corners and fonts, and if it wants, the HTML of any page. A theme is an [extension](extensions.md) package, a `.fcmod.zip` file. f-commerce comes with one theme, the default theme. Each release also has the **Starter theme** (`starter.fcmod.zip`), a small example to try the installer with and to copy when you make your own.

To change only colours, corners or the font, you do not need a theme: use the [theme builder](theme-builder.md). It works on top of any theme.

## Install a theme

1. Go to **Design > Themes**. Press **Add from GitHub** and paste the address of the theme's repository, or press **Upload theme** and choose the `.fcmod.zip` file. For a private repository, [connect GitHub](extensions.md#private-github-repositories) in the same window first.
2. The theme shows in the list. Press **Use theme**. With more than one store, choose the store from the menu.
3. Press **View store** to see it.

**Settings** opens the theme's own settings page, where you can also choose that theme for a store. **Customize** opens the theme builder. The trash button removes the theme and its files; a theme that a store still uses cannot be removed, so choose another theme for that store first.

When a theme from GitHub has a newer version, **Update to x.y.z** shows on its card. The page looks by itself every few hours, and the button with the two arrows looks right away. For other themes, upload the newer version. The old files are backed up first, to `system/storage/update/extensions/`, and settings are kept. See [update an extension](extensions.md#update-an-extension).

You can also install a theme the long way, like any extension: Extensions > Installer, then Extensions > Extensions > Themes. That list shows which store uses each theme. Choose the theme on its settings page, in Design > Themes, or in System > Settings > Store > Theme.

### Which template the shop uses

For each page, the shop takes the first of these that exists:

1. The template edited in Design > Theme Editor for that store.
2. The theme's copy of the template.
3. The default template.

So edits made in the Theme Editor stay in front of any theme.

## Make a theme

Start from the Starter theme: it is in [themes/starter/](https://github.com/fossasoft/f-commerce/tree/main/themes/starter) in the repository, and attached to every release as `starter.fcmod.zip`. Copy the folder and rename `starter` to your theme's code everywhere: the folder names, the file names, the class name and the setting keys. The code is small letters, numbers and `_`, such as `night_market`.

### Files

```
night_market.fcmod.zip
├── install.json
├── admin/
│   ├── controller/theme/night_market.php        required: makes the package a theme
│   ├── language/en-gb/theme/night_market.php    its name and texts
│   ├── view/template/theme/night_market.twig    its settings page
│   └── view/image/night_market.png              the picture in Design > Themes
└── catalog/
    └── view/theme/night_market/
        ├── stylesheet/theme.css                  loaded on every page
        ├── javascript/theme.js                   optional, loaded on every page
        └── template/                             optional, your copies of templates
            ├── common/footer.twig
            └── product/product.twig
```

The package code (the zip's name and the folder under `extension/`) and the theme code are usually the same. A package can hold more than one theme: give each its own controller and its own `catalog/view/theme/<code>/` folder.

### install.json

```json
{
  "name": "Night Market",
  "code": "night_market",
  "version": "1.0.0",
  "author": "Acme",
  "link": "https://acme.example/night-market",
  "description": "A dark theme for late shoppers.",
  "update": "github:acme/night-market",
  "fcommerce": {"min": "3.6.0", "tested": "3.11.0"}
}
```

The keys are the same as for [any extension](extensions.md#installjson). `fcommerce` says [which f-commerce it is made for](extensions.md#compatibility).

### The admin controller

Design > Themes lists every package that has `admin/controller/theme/<code>.php`. The controller gives the theme a settings page. The Starter theme's page lets you use the theme in a store; add any settings the theme needs there. A store uses the theme named in `config_theme`. Its class follows the extension rules: for the package `night_market` and the theme `night_market` it is `Fcommerce\Admin\Controller\Extension\NightMarket\Theme\NightMarket`.

The name shown in Design > Themes is `heading_title` in the admin language file. The picture is `admin/view/image/<code>.png`. A screenshot of the home page at 1440 × 900, made smaller to 640 × 400, works well.

The controller can have `install()` and `uninstall()` methods. They run when the theme is installed and removed, for example to add default settings or an [event](#add-data-to-a-template).

### The stylesheet

`catalog/view/theme/<code>/stylesheet/theme.css` is loaded after the default stylesheets, so its rules win. Start with the design tokens: every part of the shop reads its colours, corners and shadows from them, so a few lines change the whole look.

```css
:root{
  --background:#fffdf9;--foreground:#2a1d14;
  --primary:#a4471f;--primary-foreground:#fff8f1;
  --secondary:#f7ede3;--secondary-foreground:#5a2c14;
  --muted:#f7efe7;--muted-foreground:#7a6455;
  --border:#eadfd3;--input:#dfd0c1;--ring:#c98a62;
  --radius:1rem;
}
[data-bs-theme="dark"]{
  --background:#1b1410;--foreground:#f6ece3;
  --primary:#e08a5a;--primary-foreground:#1b1410;
}
```

| Tokens | What they colour |
|---|---|
| `--background`, `--foreground` | The page and its text |
| `--card`, `--card-foreground` | Cards, such as product cards |
| `--popover`, `--popover-foreground` | Menus and pop-ups |
| `--primary`, `--primary-foreground` | Main buttons and links |
| `--secondary`, `--accent`, `--muted` and their `-foreground` | Other buttons, hovers, quiet backgrounds and quiet text |
| `--destructive`, `--success`, `--warning`, `--info` | Alerts and badges |
| `--border`, `--input`, `--ring` | Lines, form fields and the focus ring |
| `--radius`, `--radius-md`, `--radius-sm` | Corners |
| `--shadow-xs` … `--shadow-lg` | Shadows |
| `--font-sans` | The font |

The full list, with the default values, is in [design/tokens.css](https://github.com/fossasoft/f-commerce/blob/main/design/tokens.css). Set dark values under `[data-bs-theme="dark"]`: the shop is dark when the theme builder's mode is dark.

What the shop owner sets in the theme builder wins over your tokens. That is on purpose: it lets them change a colour without editing your theme.

Fonts and pictures go in your theme folder too. Link them from the stylesheet with paths relative to it, such as `url(../fonts/display.woff2)`.

### Templates

To change the HTML of a page, copy the default template into your theme's `template/` folder, at the same path, and change the copy:

| Default template | Your copy |
|---|---|
| `catalog/view/template/common/footer.twig` | `catalog/view/theme/<code>/template/common/footer.twig` |
| `catalog/view/template/product/thumb.twig` | `catalog/view/theme/<code>/template/product/thumb.twig` |
| `extension/fcommerce/catalog/view/template/module/featured.twig` | `catalog/view/theme/<code>/template/extension/fcommerce/module/featured.twig` |

Copy only the templates you change. Every other page keeps the default template, so your theme keeps working when f-commerce changes those.

A copy gets exactly the same data as the default template: look at the default template to see which variables there are. Keep the element ids and `data-*` attributes that the shop's JavaScript uses, such as the forms and buttons of the cart and the checkout.

Templates are [Twig](https://twig.symfony.com/doc/3.x/templates.html). They cannot run PHP.

The default header loads the icon font without holding up the page, and the built-in icons do not need it. An older copy of `common/header.twig` keeps working. Copy the icon lines from the default header to get the same speed.

If you copy `common/header.twig`, keep these lines from the default header, or your stylesheet and script are not loaded and search engines miss the [SEO](seo.md) part:

```twig
{% if theme_stylesheet %}
  <link href="{{ theme_stylesheet }}" type="text/css" rel="stylesheet"/>
{% endif %}
<style id="fc-theme">{{ theme_css }}</style>
{% if theme_script %}
  <script src="{{ theme_script }}" type="text/javascript"></script>
{% endif %}
{{ seo }}
```

If you copy `common/footer.twig`, add the links for [withdrawals and cookies](legal.md). Without them the shop puts both in a strip where your copy prints `{{ cookie }}`, or at the end of the page:

```twig
{% if withdrawal %}<a href="{{ withdrawal }}" data-fc-withdrawal>{{ text_withdrawal }}</a>{% endif %}
{% if cookie_settings %}<a href="{{ cookie_settings }}" rel="nofollow" data-fc-cookie>{{ text_cookie_settings }}</a>{% endif %}
{% if recall %}<a href="{{ recall }}" data-fc-recall>{{ text_recall }}</a>{% endif %}
{% if accessibility %}<a href="{{ accessibility }}" data-fc-accessibility>{{ text_accessibility }}</a>{% endif %}
{{ company }}
```

The last three are from version 3.2.0. The shop owner can switch any of them off in [System > Features](features.md), so keep the `{% if %}` around each link. Links to pages that are off have an empty address, and the shop takes them out of the page.

In a copy of `product/product.twig`, `price_lowest` is true when the crossed-out price is the lowest one of the 30 days before the sale, and `text_price_lowest` says so. Copies of `account/order_info.twig` and `mail/order_add.twig` have `withdrawal`, the address of the button.

From version 3.1.0 products can have a [price per unit](legal.md#the-price-per-unit), safety details and a guarantee label. A copy that does not print them gets the price per unit after the price, and the rest where it prints `{{ content_bottom }}` or, in the checkout, above the payment. To put them where you want, print these. Each one is finished HTML, and empty when there is nothing to show:

| Your copy of | Print | What it is |
|---|---|---|
| `product/thumb.twig` | `{{ unit_price }}` | The price per unit, after the prices |
| `product/product.twig` | `{{ unit_price }}` | The price per unit of the product. It follows the chosen options and quantity |
| | `{{ discount.unit_price }}` | The same for each price of the quantity table. Put it in `<span data-fc-unit-discount>` and it follows the chosen options |
| | `{{ contents }}` | What is in the package, such as `250 g`. In `<span data-fc-contents>` it follows the chosen options |
| | `{{ guarantee }}` and `{{ guarantee_notice }}` | The label of the maker and the EU notice, near the button |
| | `{{ safety }}` | Warnings, maker, documents. `{{ safety_link }}` is the address of this part of the page |
| `checkout/cart_list.twig`, `checkout/confirm.twig`, `product/compare.twig`, `account/wishlist_list.twig`, `common/search_suggest.twig`, `common/suggest.twig` | `{{ product.unit_price }}` | The price per unit of the line |
| `checkout/confirm.twig` | `{{ guarantee }}` | The labels and the notice, above the payment |

From version 3.2.0 there are also these. Without them the shop puts each one in by itself:

| Your copy of | Print | What it is |
|---|---|---|
| `checkout/cart.twig`, `checkout/checkout.twig` | `{{ delivery }}` | Where the shop delivers and how to pay |
| `checkout/confirm.twig` | `{{ consent }}` | The box for downloads, above the payment |
| `information/contact.twig` | `{{ company }}` | The details of the company |
| `product/product.twig` | `{{ recall }}` | The notice when the product is recalled |
| `product/review.twig` | `{{ review_check }}` | How reviews are checked |
| `product/review_list.twig` | `{{ review.bought }}` | True for a review of somebody who bought the product |

`.price-unit` is the class of the price per unit, and `.price-unit-large` is there when it has to be as large as the price.

### Accessibility

The default pages follow WCAG 2.1, level AA, and the [accessibility statement](legal.md#accessibility) of the shop says so. Keep it that way in your theme:

- Each field has a `<label for="…">` or an `aria-label`, and each button with only an icon an `aria-label` or a `title`.
- Keep the button `.skip-link` at the top of `common/header.twig`, and `aria-live="polite"` on `#alert`.
- Keep the outline of what has the focus, and a contrast of 4.5 to 1 for text.
- What moves by itself for more than five seconds needs a button to stop it.

An error next to a field needs nothing more: when its id is `error-…` and the field is `input-…`, the shop ties them together for screen readers.

### Pages of the Page Builder

From f-commerce 3.0.0, pages made in the [Page Builder](page-builder.md) take their colours, corners and font from your tokens, and the blocks are as wide as your `.container`. There is nothing to do.

To change a block, copy its template from `catalog/view/template/builder/` to `template/builder/` in your theme. Keep `{{ edit.… }}` in the tags: it lets people write in the page, and visitors never get it. `builder/page.twig` is the page around the blocks.

In your stylesheet, each block has a class with its name, such as `.fcb-banner` or `.fcb-quote`, and a section has its background, such as `.fcb-bg-muted`. `catalog/view/stylesheet/builder.css` is loaded only on these pages, before yours.

A copy of `common/home.twig`, `information/information.twig` or `product/product.twig` is used until the shop owner publishes that page in the Page Builder.

From f-commerce 3.3.0 there are blocks for product pages, `builder/product_….twig`. They get the same data as `product/product.twig`, in `product`: `product.price`, `product.options`, `product.images` and so on. In your copies keep:

- in `product_buy.twig`: `id="form-product"`, the names of the fields, `id="input-…"` and `id="error-…"`, and the hidden field `stay`. Without the form, visitors get the product page of the theme.
- in `product_price.twig`: `data-fc-price`, for the same reason.

### Add data to a template

A template copy cannot get data that the page does not give. For that, add an event in the controller's `install()` method, and a catalog controller that adds the data:

```php
// admin/controller/theme/night_market.php
public function install(): void {
	$this->load->model('setting/event');

	$this->model_setting_event->addEvent([
		'code'        => 'theme_night_market_footer',
		'description' => 'Night Market: opening hours in the footer',
		'trigger'     => 'catalog/view/common/footer/before',
		'action'      => 'extension/night_market/event/footer',
		'status'      => true,
		'sort_order'  => 0
	]);
}

public function uninstall(): void {
	$this->load->model('setting/event');

	$this->model_setting_event->deleteEventByCode('theme_night_market_footer');
}
```

```php
// catalog/controller/event/footer.php
namespace Fcommerce\Catalog\Controller\Extension\NightMarket\Event;

class Footer extends \Fcommerce\System\Engine\Controller {
	public function index(string &$route, array &$data): void {
		$data['opening_hours'] = $this->config->get('theme_night_market_hours');
	}
}
```

### Test your theme

1. Zip the folder's contents, not the folder: `cd night_market && zip -qr ../night_market.fcmod.zip . && cd ..`
2. Upload it in Design > Themes and use it.
3. Look at the home page, a category, a product, the cart, the checkout, the account pages, and a phone-sized window. Turn on dark mode in the theme builder and look again.

While you work, you can change the files in `extension/<code>/` on a test shop directly; uploading the package again replaces them.

### Publish it

Raise `version` in `install.json`, zip the theme as `<code>.fcmod.zip` and attach it to a GitHub release. Shops with `"update": "github:..."` in your `install.json` see the update in Design > Themes. See [publish updates on GitHub](extensions.md#publish-updates-on-github).

When a new f-commerce version changes a template that your theme has a copy of, compare your copy with the new default and bring over the changes. The [changelog](https://docs.f-commerce.io/changelog) says which pages changed.
