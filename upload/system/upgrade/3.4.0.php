<?php
/**
 * Upgrade to 3.4.0 (Many products at once)
 *
 * Gives the rights for Catalog > Import to those who could already change products, and adds the task that deletes old import files. The
 * tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	// This ran before, to the end: the rights stay as somebody set them since. The task is the last step.
	if ($db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'import' AND `action` = 'cron/import'")->num_rows) {
		return;
	}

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

	$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = 'import', `description` = 'Deletes files and lists of old product imports.', `cycle` = 'day', `action` = 'cron/import', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
};
