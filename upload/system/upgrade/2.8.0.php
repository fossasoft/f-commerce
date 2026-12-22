<?php
/**
 * Upgrade to 2.8.0 (shop tools)
 *
 * Adds a storefront setting, the hourly task of campaigns, and rights for the new pages. The tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'storefront_stock'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'storefront', `key` = 'storefront_stock', `value` = '0', `serialized` = '0'");
	}

	if (!$db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'campaign'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = 'campaign', `description` = 'Updates the sale prices of campaigns.', `cycle` = 'hour', `action` = 'cron/campaign', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
	}

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group` WHERE `user_group_id` = '1'")->rows as $group) {
		$permission = $group['permission'] ? json_decode($group['permission'], true) : [];

		if (!is_array($permission)) {
			continue;
		}

		foreach (['access', 'modify'] as $type) {
			$permission[$type] = array_values(array_unique(array_merge($permission[$type] ?? [], ['marketing/campaign', 'customer/flag', 'design/custom_code'])));
		}

		$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
	}
};
