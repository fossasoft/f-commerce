<?php
/**
 * Upgrade to 3.4.0 (Many products at once)
 *
 * Gives the rights for Catalog > Import to those who could already change products, and adds the task that deletes old import files. The
 * tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry, bool $from_340 = false): void {
	$db = $registry->get('db');

	// A manual update runs this script again. The original 3.4.0 registered the task last and had no separate marker.
	$task = $db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'import' AND `action` = 'cron/import'")->num_rows;
	$done = $db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'upgrade_import_permissions'")->num_rows;

	if (!$done && !$task && !$from_340) {
		foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
			$permission = json_decode($group['permission'], true);

			// Who can change products can do it with a file too
			if (!is_array($permission) || !in_array('catalog/product', (array)($permission['modify'] ?? []), true)) {
				continue;
			}

			foreach (['access', 'modify'] as $type) {
				$permission[$type] = array_values(array_unique([...(array)($permission[$type] ?? []), 'catalog/import']));
			}

			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}

	if (!$done) {
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'upgrade', `key` = 'upgrade_import_permissions', `value` = '1', `serialized` = '0'");
	}

	if (!$task) {
		$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = 'import', `description` = 'Deletes files and lists of old product imports.', `cycle` = 'day', `action` = 'cron/import', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
	}
};
