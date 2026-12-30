# The admin

Open `https://your-shop/admin/` and sign in. The menu on the left has:

| Menu | What is there |
|---|---|
| Dashboard | Sales, orders and customers at a glance, and a [sales map](#the-sales-map) by country or by region. A notice shows here when a new f-commerce version is out. |
| Catalog | Products, categories, options, filters, attributes, manufacturers, **[Safety Contacts](legal.md#product-safety)** for the makers of your products, **[Recalls](legal.md#recalls)**, downloads, reviews and information pages |
| CMS | Blog: topics, articles and comments |
| Extensions | Payment, shipping, modules, order totals and more. [Shipping and payment rules](extensions.md#cash-on-delivery-and-checkout-rules), under the shipping and the payment methods, change a method's cost from the cart, coupon or address. **Installer** adds plugins and themes from a file and updates them. **Modifications** and **Events** change how other code behaves. **Cron Jobs** lists scheduled tasks. |
| Design | **Themes** to install and switch store themes, **[Page Builder](page-builder.md)** for the home page, information pages, campaign pages and product pages, **Theme Builder** for the shop's look, **[Storefront](storefront.md)** for the cart, search, filters and badges, **[Custom Code](shop-tools.md#custom-code)**, layouts, the theme editor for single templates, **[Emails](emails.md)** for the text of every email, translations, banners and SEO URLs |
| File Manager | The shop's images: upload, make folders, open them and delete. The same images you pick from in product, category and banner forms. |
| Sales | [Orders, shipments, refunds and stock alerts](orders.md), subscriptions and returns |
| Customers | Customers, groups, **[Flags](shop-tools.md#orders)**, approvals, custom fields and **[Cookie answers](legal.md#cookies)** |
| Marketing | **[Campaigns](shop-tools.md#sale-campaigns)** for sales by category or brand. **[SEO](seo.md)**: page addresses, titles and descriptions, redirects, and what search engines and AI assistants see. Affiliates, coupons and mail |
| System | Settings, **[Features](features.md)** to switch parts of the shop on and off, **[EU law](legal.md)** for the details and texts that the law asks for, **[Invoices](invoices.md)**, users and their permissions, **REST API**, localisation (languages, currencies, countries, taxes) and maintenance (**Updates**, backup and restore, uploads, error logs) |
| Reports | Reports, and **[Visitors and Carts](shop-tools.md#visitors-and-carts)** for who is in the shop now |

Every admin page has the title **F-Commerce | page name** in the browser tab. A thin bar at the bottom of the screen shows while a page or a request is loading.

The moon button at the top switches the admin to dark mode. The flag switches the admin language. Your name at the top right opens your profile, links to your stores, and the help links: the f-commerce website, the documentation, the help center and f-commerce on the Fossasoft website.

## Who can see what

System > Users > User Groups sets which pages each group can open (access) and change (modify). The Administrator group can use everything. To let someone manage the REST API, updates or the theme builder, tick `tool/rest`, `tool/update`, `design/theme_installer` (themes) or `design/theme_builder`. The switches in System > Features need `setting/feature`.

## The sales map

The Sales Map card on the dashboard shows where completed orders go. Change it in Extensions > Extensions > Dashboard > Sales Map:

| Setting | |
|---|---|
| Countries | Choose one or more countries, such as Greece and Cyprus, to see them split into their regions: regions and prefectures, states, provinces, counties, districts. The list shows how many regions each country has on the map. With none chosen, the card shows the world map by country. |
| Address | The address an order counts for: the shipping address, or the payment address. When an order does not have the one chosen (no shipping for downloads, no payment address when checkout does not ask for it), the other one is used. |

On the card, **Orders** and **Sales** choose what the colours show, and the calendar picks the period: all time, the last 12 months, 30 days or 7 days. Point at a region to see its orders and sales. The **+** and **−** buttons zoom, dragging moves the map, and double-clicking zooms in there. Next to the map, the top regions are listed, and under **Not on the map** the orders the map cannot show: orders without a region, and regions of your zone list that have no shape on the map.

Orders find their region by the zone of their address (System > Localisation > Zones), matched by zone code and then by name. Shops that use the zone list f-commerce installs match nearly everywhere. If you renamed zones or added your own, orders in them appear under **Not on the map**.

Shapes come from [Natural Earth](https://www.naturalearthdata.com) (public domain). Cyprus comes from [geoBoundaries](https://www.geoboundaries.org) (© OpenStreetMap contributors, ODbL), because Natural Earth does not show its six districts. The card shows where its data comes from.

## Pages added by f-commerce

- [Design > Themes](themes.md)
- [Design > Theme Builder](theme-builder.md)
- [Design > Emails](emails.md): the subject and the text of every email
- [Catalog > Import](import.md): many products with one file
- File Manager: the image manager as a page of its own
- [Extensions > Installer](extensions.md): update sources for plugins and themes
- [System > Features](features.md)
- [System > EU law](legal.md)
- [System > REST API](rest-api.md#the-admin-page)
- [System > Maintenance > Updates](updates.md)

## Withdrawals

**Sales > Withdrawals** has the customers who withdraw from an order with the button of the shop, as EU law allows. Open one to see the order and to answer. [More](legal.md)

## Prices per unit and product safety

Write what is in the package in **Catalog > Products > Data > Contents**, and the shop shows the price per kilo or litre. Write the maker of a brand in **Catalog > Manufacturers**, and warnings, manuals and guarantees in the tab **Safety** of a product. The filter **Missing** in the product list finds the products that still need them. [More](legal.md#the-price-per-unit)

## Email

**System > Settings > Mail** has the mail server (SMTP) of the shop. Your email company calls it the outgoing server. **Send test email** sends a real message to the address of the shop with the details on the page, before you save them, and says what is wrong when it does not work: the server, its certificate, the password or the sender.

The saved password is never shown. Leave the field empty to keep it. When you change the server, its security or the username, type the password again.

While email is off, the dashboard says so: customers get no order confirmation, and you cannot reset your password by email.

## Shop health and payment exceptions

Open **Shop health** from the dashboard or **System > Maintenance**. It shows the last scheduled runner check-in, results of individual cron tasks, the last customer order email attempt per store, the last SQL export result, and the newest SQL backup file in shop storage. Mail acceptance and backup file presence are separate from delivery and a successful test restore. Payments show recorded provider activity. A quiet provider can simply mean no recent orders. **Selling in the EU** counts the products without a maker or without contents, and opens them. It also says which rules wait for a detail, and which ones you switched off.

Open **Sales > Payment exceptions** to compare provider payments with their orders. The inbox includes myPOS, Piraeus Bank, and extensions using the [payment monitoring API](extensions.md#reporting-payment-activity). It can surface payments for held or missing orders and situations such as amount changes or multiple charges. Use **Open payment tab** to reach the provider’s order actions, including refunds when the extension offers them. If the order is missing or the provider has no in-shop refund, use the provider dashboard. **Mark reviewed** records the review without changing the order, taking stock or moving money.
