<?php
/**
 * Upgrade to 2.7.0 (invoices)
 *
 * Adds the settings of System > Invoices with their defaults, and rights for the page. The tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$have = array_column($db->query("SELECT `key` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'business'")->rows, 'key');

	foreach (\Fcommerce\System\Library\Business::DEFAULTS as $key => $value) {
		if (!in_array($key, $have, true)) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'business', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape((string)$value) . "', `serialized` = '0'");
		}
	}

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group` WHERE `user_group_id` = '1'")->rows as $group) {
		$permission = $group['permission'] ? json_decode($group['permission'], true) : [];

		if (!is_array($permission)) {
			continue;
		}

		foreach (['access', 'modify'] as $type) {
			$permission[$type] = array_values(array_unique(array_merge($permission[$type] ?? [], ['setting/business'])));
		}

		$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
	}
};
