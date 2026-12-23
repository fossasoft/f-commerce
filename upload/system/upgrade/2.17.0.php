<?php
/**
 * Give order and customer staff access to the shared list manager.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$changed = false;

		foreach (['access', 'modify'] as $type) {
			$routes = $permission[$type] ?? [];

			if (is_array($routes) && array_intersect(['sale/order', 'customer/customer'], $routes) && !in_array('tool/record_list', $routes, true)) {
				$permission[$type][] = 'tool/record_list';
				$changed = true;
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}
};
