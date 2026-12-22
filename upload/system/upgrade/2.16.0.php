<?php
/**
 * Keep the new admin pages with the permissions of their existing workflows.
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

			if (!is_array($routes)) {
				continue;
			}

			$inherit = ['sale/order' => 'sale/payment_exception'];

			if ($type === 'access') {
				$inherit['tool/backup'] = 'tool/shop_health';
			}

			foreach ($inherit as $old => $new) {
				if (in_array($old, $routes, true) && !in_array($new, $routes, true)) {
					$routes[] = $new;
					$changed = true;
				}
			}

			$permission[$type] = $routes;
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}
};
