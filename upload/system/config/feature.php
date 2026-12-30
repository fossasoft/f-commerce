<?php
/**
 * The features of the shop that can be switched off in System > Features, for the whole shop or for one store.
 *
 *   group      where it is on the page: eu, product, order, customer, page, seo or system
 *   setting    an older switch of the shop that is the same thing: group and key in the table "setting"
 *   global     true when it is the same for all stores
 *   default    whether it is on when nobody has said anything. On, when it is left out.
 *   clear      settings that count as empty while the feature is off
 *   needs      features without which it is off too
 *   ready      a setting that has to be filled in before it does something
 *   extension  type and code of the extension it belongs to: without it the feature is not on the page
 *   catalog    controllers of the shop that are gone while it is off: "account/wishlist", or one method "product/safety.document"
 *   admin      pages of the admin that are gone while it is off everywhere
 *   places     where it can be switched off by itself
 *   page       the admin page with its details
 *
 * An extension adds its own with the same kind of file, extension/<code>/system/config/feature.php. See docs/features.md.
 */
return [
	'back_stock' => ['group' => 'product', 'default' => false],
	'low_stock' => ['group' => 'product', 'default' => false, 'global' => true],
	'shipment' => ['group' => 'order', 'default' => false],
	// What EU law asks for when a shop sells to consumers
	'withdrawal' => [
		'group'   => 'eu',
		'setting' => ['config', 'config_withdrawal_status'],
		'catalog' => ['account/withdrawal'],
		'admin'   => ['sale/withdrawal'],
		'places'  => ['footer', 'order', 'email'],
		'page'    => 'setting/setting#tab-option'
	],
	'order_button' => [
		'group' => 'eu'
	],
	'order_terms' => [
		'group'  => 'eu',
		'places' => ['email', 'order'],
		'page'   => 'setting/legal'
	],
	'download_consent' => [
		'group' => 'eu',
		'page'  => 'setting/legal'
	],
	'delivery_info' => [
		'group'  => 'eu',
		'places' => ['cart', 'checkout'],
		'page'   => 'setting/legal'
	],
	'price_lowest' => [
		'group'   => 'eu',
		'setting' => ['config', 'config_price_lowest'],
		'page'    => 'setting/setting#tab-option'
	],
	'unit_price' => [
		'group'  => 'eu',
		'places' => ['product', 'list', 'search', 'cart', 'checkout'],
		'page'   => 'setting/setting#tab-option'
	],
	'safety' => [
		'group'   => 'eu',
		'catalog' => ['product/safety'],
		'admin'   => ['catalog/safety_contact'],
		'page'    => 'catalog/safety_contact'
	],
	'recall' => [
		'group'   => 'eu',
		'catalog' => ['information/recall'],
		'admin'   => ['catalog/recall'],
		'places'  => ['product', 'footer'],
		'page'    => 'catalog/recall'
	],
	'guarantee_notice' => [
		'group'   => 'eu',
		'setting' => ['config', 'config_guarantee_notice'],
		'places'  => ['product', 'checkout'],
		'page'    => 'setting/setting#tab-option'
	],
	'guarantee_label' => [
		'group'  => 'eu',
		'places' => ['product', 'checkout']
	],
	'company' => [
		'group'  => 'eu',
		'places' => ['footer', 'contact', 'email', 'invoice'],
		'ready'  => 'legal_company_name',
		'page'   => 'setting/legal'
	],
	'review_check' => [
		'group'  => 'eu',
		'needs'  => ['review'],
		'places' => ['text', 'badge'],
		'page'   => 'setting/legal'
	],
	'cookie' => [
		'group'   => 'eu',
		'clear'   => ['config_cookie_id' => 0],
		'ready'   => 'config_cookie_id',
		'catalog' => ['common/cookie'],
		'page'    => 'setting/setting#tab-option'
	],
	'cookie_choice' => [
		'group' => 'eu',
		'needs' => ['cookie'],
		'page'  => 'setting/legal'
	],
	'cookie_record' => [
		'group' => 'eu',
		'needs' => ['cookie'],
		'admin' => ['customer/cookie'],
		'page'  => 'customer/cookie'
	],
	'gdpr' => [
		'group'   => 'eu',
		'clear'   => ['config_gdpr_id' => 0],
		'ready'   => 'config_gdpr_id',
		'catalog' => ['information/gdpr'],
		'admin'   => ['customer/gdpr'],
		'page'    => 'setting/setting#tab-option'
	],
	'unsubscribe' => [
		'group' => 'eu',
		'page'  => 'marketing/contact'
	],
	'accessibility' => [
		'group' => 'eu',
		'clear' => ['legal_accessibility_id' => 0],
		'ready' => 'legal_accessibility_id',
		'page'  => 'setting/legal'
	],

	// Products
	'review' => [
		'group'   => 'product',
		'setting' => ['config', 'config_review_status'],
		'catalog' => ['product/review'],
		'admin'   => ['catalog/review'],
		'page'    => 'setting/setting#tab-option'
	],
	'wishlist' => [
		'group'   => 'product',
		'catalog' => ['account/wishlist'],
		'places'  => ['header', 'list', 'product']
	],
	'compare' => [
		'group'   => 'product',
		'catalog' => ['product/compare'],
		'places'  => ['list', 'product']
	],
	'special' => [
		'group'   => 'product',
		'catalog' => ['product/special']
	],
	'manufacturer' => [
		'group'   => 'product',
		'catalog' => ['product/manufacturer']
	],
	'search_suggest' => [
		'group'   => 'product',
		'setting' => ['storefront', 'storefront_search'],
		'catalog' => ['common/search.suggest'],
		'page'    => 'design/storefront'
	],
	'cart_suggest' => [
		'group'   => 'product',
		'setting' => ['storefront', 'storefront_suggest'],
		'page'    => 'design/storefront'
	],
	'subscription' => [
		'group'   => 'product',
		'catalog' => ['account/subscription'],
		'admin'   => ['catalog/subscription_plan', 'sale/subscription', 'localisation/subscription_status']
	],
	'download' => [
		'group'   => 'product',
		'catalog' => ['account/download'],
		'admin'   => ['catalog/download']
	],
	'campaign' => [
		'group'  => 'product',
		'global' => true,
		'admin'  => ['marketing/campaign'],
		'page'   => 'marketing/campaign'
	],
	'product_import' => [
		'group'  => 'product',
		'global' => true,
		'admin'  => ['catalog/import'],
		'page'   => 'catalog/import'
	],
	'product_import_auto' => [
		'group'  => 'product',
		'global' => true,
		'needs'  => ['product_import'],
		'admin'  => ['catalog/import.auto', 'catalog/import.autoSave', 'catalog/import.autoDelete', 'catalog/import.autoFetch'],
		'page'   => 'catalog/import'
	],

	// Orders
	'guest' => [
		'group'   => 'order',
		'setting' => ['config', 'config_checkout_guest'],
		'page'    => 'setting/setting#tab-option'
	],
	'invoice' => [
		'group'   => 'order',
		'setting' => ['business', 'business_status'],
		'catalog' => ['checkout/business'],
		'page'    => 'setting/business'
	],
	'free_shipping' => [
		'group'   => 'order',
		'setting' => ['storefront', 'storefront_free_status'],
		'page'    => 'design/storefront'
	],
	'coupon' => [
		'group'     => 'order',
		'setting'   => ['total_coupon', 'total_coupon_status'],
		'extension' => ['total', 'coupon'],
		'admin'     => ['marketing/coupon']
	],
	'reward' => [
		'group'     => 'order',
		'setting'   => ['total_reward', 'total_reward_status'],
		'extension' => ['total', 'reward'],
		'catalog'   => ['account/reward']
	],
	'credit' => [
		'group'     => 'order',
		'setting'   => ['total_credit', 'total_credit_status'],
		'extension' => ['total', 'credit'],
		'catalog'   => ['account/transaction']
	],
	'returns' => [
		'group'   => 'order',
		'catalog' => ['account/returns'],
		'admin'   => ['sale/returns', 'localisation/return_status', 'localisation/return_action', 'localisation/return_reason']
	],
	'payment_exception' => [
		'group' => 'order',
		'admin' => ['sale/payment_exception'],
		'page'  => 'sale/payment_exception'
	],

	// Customers
	'newsletter' => [
		'group'   => 'customer',
		'catalog' => ['account/newsletter.index', 'account/newsletter.save']
	],
	'affiliate' => [
		'group'   => 'customer',
		'setting' => ['config', 'config_affiliate_status'],
		'catalog' => ['account/affiliate', 'account/tracking'],
		'admin'   => ['marketing/affiliate'],
		'page'    => 'setting/setting#tab-option'
	],
	'flag' => [
		'group' => 'customer',
		'admin' => ['customer/flag'],
		'page'  => 'customer/flag'
	],
	'online' => [
		'group'   => 'customer',
		'setting' => ['config', 'config_customer_online'],
		'admin'   => ['report/online'],
		'page'    => 'setting/setting#tab-option'
	],
	'activity' => [
		'group'   => 'customer',
		'setting' => ['config', 'config_customer_activity'],
		'page'    => 'setting/setting#tab-option'
	],

	// Pages and design
	'blog' => [
		'group'   => 'page',
		'catalog' => ['cms/blog', 'cms/comment', 'extension/fcommerce/module/blog', 'extension/fcommerce/module/topic'],
		'admin'   => ['cms/article', 'cms/topic', 'cms/comment', 'cms/antispam']
	],
	'comment' => [
		'group'   => 'page',
		'setting' => ['config', 'config_comment_status'],
		'needs'   => ['blog'],
		'catalog' => ['cms/comment'],
		'admin'   => ['cms/comment', 'cms/antispam'],
		'page'    => 'setting/setting#tab-option'
	],
	'contact' => [
		'group'   => 'page',
		'catalog' => ['information/contact']
	],
	'sitemap' => [
		'group'   => 'page',
		'catalog' => ['information/sitemap']
	],
	'currency_menu' => [
		'group'   => 'page',
		'catalog' => ['common/currency']
	],
	'language_menu' => [
		'group'   => 'page',
		'catalog' => ['common/language']
	],
	'page_builder' => [
		'group'   => 'page',
		'catalog' => ['common/builder'],
		'admin'   => ['design/page_builder', 'design/page_publish'],
		'page'    => 'design/page_builder'
	],
	'product_page' => [
		'group' => 'page',
		'needs' => ['page_builder'],
		'page'  => 'design/page_builder'
	],
	'theme_builder' => [
		'group' => 'page',
		'clear' => ['theme_builder_data' => []],
		'admin' => ['design/theme_builder'],
		'page'  => 'design/theme_builder'
	],
	'custom_code' => [
		'group'   => 'page',
		'setting' => ['custom_code', 'custom_code_status'],
		'page'    => 'design/custom_code'
	],

	// Search engines and AI assistants
	'schema' => [
		'group'   => 'seo',
		'setting' => ['seo', 'seo_schema'],
		'page'    => 'marketing/seo'
	],
	'sitemap_xml' => [
		'group'   => 'seo',
		'setting' => ['seo', 'seo_sitemap'],
		'catalog' => ['seo/sitemap'],
		'page'    => 'marketing/seo'
	],
	'llms' => [
		'group'   => 'seo',
		'setting' => ['seo', 'seo_llms'],
		'page'    => 'marketing/seo'
	],
	'markdown' => [
		'group'   => 'seo',
		'setting' => ['seo', 'seo_markdown'],
		'page'    => 'marketing/seo'
	],
	'indexnow' => [
		'group'   => 'seo',
		'setting' => ['seo', 'seo_indexnow'],
		'page'    => 'marketing/seo'
	],

	// System
	'rest' => [
		'group'   => 'system',
		'setting' => ['rest', 'rest_status'],
		'global'  => true,
		'page'    => 'tool/rest'
	],
	'record_list' => [
		'group' => 'system',
		'admin' => ['tool/record_list'],
		'page'  => 'tool/record_list'
	]
];
