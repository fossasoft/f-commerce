<?php
/**
 * Upgrade to 2.19.0 (selling in the EU)
 *
 * Turns on the withdrawal button and the lowest price of 30 days, adds the hourly task, the address of the page and the rights
 * for Sales > Withdrawals, and keeps the prices of now. The tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	foreach (['config_withdrawal_status' => '1', 'config_withdrawal_days' => '14', 'config_price_lowest' => '1'] as $key => $value) {
		if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = '" . $key . "'")->num_rows) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'config', `key` = '" . $key . "', `value` = '" . $value . "', `serialized` = '0'");
		}
	}

	if (!$db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'withdrawal'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = 'withdrawal', `description` = 'Sends the confirmations of withdrawals that could not be sent at once.', `cycle` = 'hour', `action` = 'cron/withdrawal', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
	}

	// The address of the page. A word that the shop already uses stays with what has it.
	$stores = array_merge([0], array_map('intval', array_column($db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows, 'store_id')));
	$languages = array_map('intval', array_column($db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language`")->rows, 'language_id'));

	foreach ($stores as $store_id) {
		foreach ($languages as $language_id) {
			if (!$db->query("SELECT `seo_url_id` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id` = '" . $store_id . "' AND ((`language_id` = '" . $language_id . "' AND `key` = 'route' AND `value` = 'account/withdrawal') OR (`keyword` = 'withdrawal' AND NOT (`key` = 'route' AND `value` = 'account/withdrawal')))")->num_rows) {
				$db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET `store_id` = '" . $store_id . "', `language_id` = '" . $language_id . "', `key` = 'route', `value` = 'account/withdrawal', `keyword` = 'withdrawal', `sort_order` = '-1'");
			}
		}
	}

	// Who works with returns works with withdrawals
	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$changed = false;

		foreach (['access', 'modify'] as $type) {
			$routes = $permission[$type] ?? [];

			if (is_array($routes) && in_array('sale/returns', $routes, true) && !in_array('sale/withdrawal', $routes, true)) {
				$permission[$type][] = 'sale/withdrawal';
				$changed = true;
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}

	// From today on the shop knows its prices
	(new \Fcommerce\System\Library\PriceHistory($registry))->record();
};
