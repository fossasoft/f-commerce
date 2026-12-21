# The admin

Open `https://your-shop/admin/` and sign in. The menu on the left has:

| Menu | What is there |
|---|---|
| Dashboard | Sales, orders and customers at a glance. A notice shows here when a new f-commerce version is out. |
| Catalog | Products, categories, options, filters, attributes, manufacturers, downloads, reviews and information pages |
| CMS | Blog: topics, articles and comments |
| Extensions | Payment, shipping, modules, order totals and more. **Installer** adds plugins and themes from a file and updates them. **Modifications** and **Events** change how other code behaves. **Cron Jobs** lists scheduled tasks. |
| Design | **Theme Builder** for the shop's look, layouts, the theme editor for single templates, translations, banners and SEO URLs |
| Sales | Orders, subscriptions and returns |
| Customers | Customers, groups, approvals and custom fields |
| Marketing | Affiliates, coupons and mail |
| System | Settings, users and their permissions, **REST API**, localisation (languages, currencies, countries, taxes) and maintenance (**Updates**, backup and restore, uploads, error logs) |
| Reports | Reports and who is online |

The moon button at the top switches the admin to dark mode. The flag switches the admin language.

## Who can see what

System > Users > User Groups sets which pages each group can open (access) and change (modify). The Administrator group can use everything. To let someone manage the REST API, updates or the theme builder, tick `tool/rest`, `tool/update` or `design/theme_builder`.

## Pages added by f-commerce

- [Design > Theme Builder](theme-builder.md)
- [Extensions > Installer](extensions.md): update sources for plugins and themes
- [System > REST API](rest-api.md#the-admin-page)
- [System > Maintenance > Updates](updates.md)
