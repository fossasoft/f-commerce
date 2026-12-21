<?php
/**
 * Upgrade to 1.2.0
 *
 * New tables and columns are added by fc_db_sync() before this runs. This script moves
 * user group permissions from the old marketplace pages to the plugin pages, and gives
 * groups that manage settings the new REST API, update and theme builder pages.
 *
 * Each upgrade script returns a function that gets the registry. It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$gone = ['extension/marketplace', 'marketplace/api', 'marketplace/marketplace', 'marketplace/promotion'];
	$new = ['tool/rest', 'tool/update', 'design/theme_builder'];

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$admin = in_array('setting/setting', $permission['modify'] ?? [], true);

		foreach (['access', 'modify'] as $type) {
			$list = [];

			foreach ($permission[$type] ?? [] as $route) {
				if (in_array($route, $gone, true)) {
					continue;
				}

				$list[] = str_starts_with($route, 'marketplace/') ? 'plugin/' . substr($route, 12) : $route;
			}

			if ($admin) {
				$list = array_merge($list, $new);
			}

			$list = array_values(array_unique($list));
			sort($list);

			$permission[$type] = $list;
		}

		$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
	}

	// Saved menu links and events that pointed at the old pages
	$db->query("UPDATE `" . DB_PREFIX . "event` SET `action` = REPLACE(`action`, 'marketplace/', 'plugin/') WHERE `action` LIKE 'marketplace/%'");
};
