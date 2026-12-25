<?php
/**
 * Upgrade to 3.1.0 (prices per unit and product safety)
 *
 * Turns on the EU notice about the legal guarantee in the last step of the checkout and large prices per unit, and gives the
 * rights for Catalog > Safety Contacts. Nothing is shown for a product until somebody fills in its contents or its maker. The
 * columns and tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$first = false;

	foreach (['config_guarantee_notice' => '1', 'config_unit_price_large' => '1'] as $key => $value) {
		if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = '" . $key . "'")->num_rows) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'config', `key` = '" . $key . "', `value` = '" . $value . "', `serialized` = '0'");

			$first = true;
		}
	}

	// The settings say that this ran before. Then the rights stay as somebody set them since.
	if (!$first) {
		return;
	}

	// Who works with brands works with their makers
	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$changed = false;

		foreach (['access', 'modify'] as $type) {
			$routes = $permission[$type] ?? [];

			if (is_array($routes) && in_array('catalog/manufacturer', $routes, true) && !in_array('catalog/safety_contact', $routes, true)) {
				$permission[$type][] = 'catalog/safety_contact';
				$changed = true;
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}
};
