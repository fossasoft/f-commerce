<?php
/**
 * Upgrade to 2.2.0
 *
 * Turns on the payment fee total, records its files, and gives the Administrator group the new rule pages.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$settings = [
		['payment_cod', 'payment_cod_fee', '0'],
		['total_payment_fee', 'total_payment_fee_status', '1'],
		['total_payment_fee', 'total_payment_fee_sort_order', '6']
	];

	foreach ($settings as [$code, $key, $value]) {
		$have = $db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = '" . $db->escape($key) . "'");

		if (!$have->num_rows) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = '" . $db->escape($code) . "', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape($value) . "', `serialized` = '0'");
		}
	}

	$extension = $db->query("SELECT `extension_id` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'total' AND `code` = 'payment_fee'");

	if (!$extension->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "extension` SET `extension` = 'fcommerce', `type` = 'total', `code` = 'payment_fee'");
	}

	$install = $db->query("SELECT `extension_install_id` FROM `" . DB_PREFIX . "extension_install` WHERE `code` = 'fcommerce'");
	$extension_install_id = $install->num_rows ? (int)$install->row['extension_install_id'] : 1;

	$paths = [
		'fcommerce/admin/controller/total/payment_fee.php',
		'fcommerce/admin/language/en-gb/total/payment_fee.php',
		'fcommerce/admin/view/template/total/payment_fee.twig',
		'fcommerce/catalog/language/en-gb/total/payment_fee.php',
		'fcommerce/catalog/model/total/payment_fee.php'
	];

	$known = array_column($db->query("SELECT `path` FROM `" . DB_PREFIX . "extension_path` WHERE `path` LIKE 'fcommerce/%payment_fee%'")->rows, 'path');

	foreach (array_diff($paths, $known) as $path) {
		$db->query("INSERT INTO `" . DB_PREFIX . "extension_path` SET `extension_install_id` = '" . $extension_install_id . "', `path` = '" . $db->escape($path) . "'");
	}

	$routes = ['extension/shipping_rule', 'extension/payment_rule', 'extension/fcommerce/total/payment_fee'];

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = $group['permission'] ? json_decode($group['permission'], true) : [];

		if (!is_array($permission)) {
			continue;
		}

		$changed = false;

		foreach (['access', 'modify'] as $type) {
			$permission[$type] = $permission[$type] ?? [];

			foreach ($routes as $route) {
				if (!in_array($route, $permission[$type], true) && (int)$group['user_group_id'] === 1) {
					$permission[$type][] = $route;
					$changed = true;
				}
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}
};
