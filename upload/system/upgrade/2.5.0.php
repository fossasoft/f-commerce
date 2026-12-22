<?php
/**
 * Upgrade to 2.5.0 (search engines)
 *
 * Adds the settings of Marketing > SEO with their defaults, words for the addresses of the shop's own pages, rights for
 * the new pages, and lets llms.txt through in .htaccess.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$have = array_column($db->query("SELECT `key` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'seo'")->rows, 'key');

	foreach (\Fcommerce\System\Library\Seo::DEFAULTS as $key => $value) {
		if (!in_array($key, $have, true)) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'seo', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape(is_array($value) ? json_encode($value) : (string)$value) . "', `serialized` = '" . (int)is_array($value) . "'");
		}
	}

	// Words for pages that had none, when no other page uses the word
	$routes = [
		'product/special'     => 'specials',
		'information/contact' => 'contact',
		'information/sitemap' => 'sitemap',
		'product/search'      => 'search',
		'product/compare'     => 'compare',
		'checkout/cart'       => 'cart',
		'checkout/checkout'   => 'checkout',
		'account/account'     => 'account',
		'account/login'       => 'login',
		'account/register'    => 'register',
		'account/wishlist'    => 'wishlist',
		'account/order'       => 'orders',
		'account/forgotten'   => 'forgotten'
	];

	$stores = array_merge([0], array_column($db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows, 'store_id'));
	$languages = array_column($db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language`")->rows, 'language_id');

	foreach ($stores as $store_id) {
		foreach ($routes as $route => $keyword) {
			$used = $db->query("SELECT `seo_url_id` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id` = '" . (int)$store_id . "' AND ((`key` = 'route' AND `value` = '" . $db->escape($route) . "') OR `keyword` = '" . $db->escape($keyword) . "' OR `keyword` LIKE '%/" . $db->escape($keyword) . "') LIMIT 1");

			if ($used->num_rows) {
				continue;
			}

			foreach ($languages as $language_id) {
				$db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET `store_id` = '" . (int)$store_id . "', `language_id` = '" . (int)$language_id . "', `key` = 'route', `value` = '" . $db->escape($route) . "', `keyword` = '" . $db->escape($keyword) . "', `sort_order` = '-1'");
			}
		}
	}

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group` WHERE `user_group_id` = '1'")->rows as $group) {
		$permission = $group['permission'] ? json_decode($group['permission'], true) : [];

		if (!is_array($permission)) {
			continue;
		}

		foreach (['access', 'modify'] as $type) {
			$permission[$type] = array_values(array_unique(array_merge($permission[$type] ?? [], ['marketing/seo', 'marketing/seo_page', 'marketing/seo_redirect'])));
		}

		$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
	}

	// robots.txt is written on request now. Take away the old file, unless the shop changed it.
	$file = DIR_FCOMMERCE . 'robots.txt';

	if (is_file($file) && hash_file('sha256', $file) === 'dff47811f3bda8f0878971884d929d2f6d0eda0eee11f0e8feefeae1a25f781b') {
		@unlink($file);
	}

	// .htaccess belongs to the shop: change only the rule f-commerce wrote, and only when it is still the same
	$file = DIR_FCOMMERCE . '.htaccess';

	if (is_file($file) && is_writable($file)) {
		$text = (string)file_get_contents($file);
		$new = str_replace('|\.sh|\.bak|\.dist|(?<!robots)\.txt)$|^\.(?!well-known)', '|\.sh|\.bak|\.dist)$|^(?!(robots|llms|llms-full|indexnow-[a-f0-9]+)\.txt$).*\.txt$|^\.(?!well-known)', $text);

		if ($new !== $text) {
			file_put_contents($file, $new);
		}
	}
};
