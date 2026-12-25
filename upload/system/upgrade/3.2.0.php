<?php
/**
 * Upgrade to 3.2.0 (Features, and the rest of the EU list)
 *
 * Gives the rights for System > Features, System > EU law, Catalog > Recalls and Customers > Cookie answers to those who could
 * already change what they belong to. Every switch starts as the shop was: a feature that is not saved is on. The columns and
 * tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	// This ran before, to the end: the rights stay as somebody set them since. The settings are the last step, all in one.
	if ($db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'legal'")->num_rows) {
		return;
	}

	foreach ([['recall', 'Sends the emails about recalls that are still to be sent.', 'hour'], ['legal', 'Deletes old answers about cookies and texts that no order has any more.', 'day']] as [$code, $description, $cycle]) {
		if (!$db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = '" . $code . "'")->num_rows) {
			$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = '" . $code . "', `description` = '" . $description . "', `cycle` = '" . $cycle . "', `action` = 'cron/" . $code . "', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
		}
	}

	$rights = [
		'setting/feature' => 'setting/setting',
		'setting/legal'   => 'setting/setting',
		'catalog/recall'  => 'catalog/safety_contact',
		'customer/cookie' => 'customer/gdpr'
	];

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$changed = false;

		foreach (['access', 'modify'] as $type) {
			$routes = $permission[$type] ?? [];

			foreach (is_array($routes) ? $rights : [] as $new => $old) {
				if (in_array($old, $routes, true) && !in_array($new, $routes, true)) {
					$permission[$type][] = $new;
					$changed = true;
				}
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}

	$rows = [];

	foreach (\Fcommerce\System\Library\Legal::DEFAULTS as $key => $value) {
		$rows[] = "('0', 'legal', '" . $db->escape($key) . "', '" . $db->escape(is_array($value) ? json_encode($value) : (string)$value) . "', '" . (int)is_array($value) . "')";
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "setting` (`store_id`, `code`, `key`, `value`, `serialized`) VALUES " . implode(', ', $rows));
};
