<?php
/**
 * Upgrade to 3.6.0 (Edit every email)
 *
 * Gives the rights for Design > Emails to those who could already change the texts or the settings of the shop. The table comes from the
 * schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	// Once: who takes a right away later does not get it back with the next update
	if ($db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'upgrade_mail_permissions'")->num_rows) {
		return;
	}

	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$before = $permission;

		foreach (['access', 'modify'] as $type) {
			if (array_intersect(['design/translation', 'setting/setting'], (array)($permission[$type] ?? []))) {
				$permission[$type] = array_values(array_unique([...(array)$permission[$type], 'design/mail']));
			}
		}

		if ($permission != $before) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'upgrade', `key` = 'upgrade_mail_permissions', `value` = '1', `serialized` = '0'");
};
