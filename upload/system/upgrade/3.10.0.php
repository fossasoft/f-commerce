<?php
/** Grant order tools once. Later updates respect revoked permissions. */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	// Once: who takes a right away later does not get it back with the next update
	if ($db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'upgrade_order_tools'")->num_rows) {
		return;
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "cron` (code, description, cycle, action, status, date_added, date_modified) SELECT 'stock', 'Stock alerts.', 'hour', 'cron/stock', 1, NOW(), NOW() WHERE NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "cron` WHERE code = 'stock')");

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$before = $permission;

		foreach (['access', 'modify'] as $type) {
			if (array_intersect(['sale/order'], (array)($permission[$type] ?? []))) {
				$permission[$type] = array_values(array_unique([...(array)$permission[$type], 'sale/shipment', 'sale/refund', 'sale/stock']));
			}
		}

		if ($permission != $before) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'upgrade', `key` = 'upgrade_order_tools', `value` = '1', `serialized` = '0'");
};
