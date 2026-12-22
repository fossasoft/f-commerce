<?php
/**
 * Upgrade to 2.6.0 (storefront)
 *
 * Adds the settings of Design > Storefront with their defaults, rights for the page, and the Filter module on category
 * pages when no layout has it.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$have = array_column($db->query("SELECT `key` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'storefront'")->rows, 'key');

	// Only the first time: a shop that took the module away does not get it back
	if (!$have && !$db->query("SELECT `extension_id` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'module' AND `code` = 'filter'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "extension` SET `extension` = 'fcommerce', `type` = 'module', `code` = 'filter'");
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'module_filter', `key` = 'module_filter_status', `value` = '1', `serialized` = '0'");

		foreach (array_column($db->query("SELECT DISTINCT `layout_id` FROM `" . DB_PREFIX . "layout_route` WHERE `route` = 'product/category'")->rows, 'layout_id') as $layout_id) {
			$db->query("INSERT INTO `" . DB_PREFIX . "layout_module` SET `layout_id` = '" . (int)$layout_id . "', `code` = 'fcommerce.filter', `position` = 'column_left', `sort_order` = '1'");
		}
	}

	foreach (\Fcommerce\System\Library\Storefront::DEFAULTS as $key => $value) {
		if (!in_array($key, $have, true)) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'storefront', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape((string)$value) . "', `serialized` = '0'");
		}
	}

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group` WHERE `user_group_id` = '1'")->rows as $group) {
		$permission = $group['permission'] ? json_decode($group['permission'], true) : [];

		if (!is_array($permission)) {
			continue;
		}

		foreach (['access', 'modify'] as $type) {
			$permission[$type] = array_values(array_unique(array_merge($permission[$type] ?? [], ['design/storefront', 'extension/fcommerce/module/filter'])));
		}

		$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
	}
};
