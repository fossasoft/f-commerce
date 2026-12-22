<?php
/**
 * Upgrade to 1.10.0
 *
 * Gives user groups that can use the Theme Builder the new Design > Themes page.
 *
 * Each upgrade script returns a function that gets the registry. It must be safe to run twice.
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
			$list = $permission[$type] ?? [];

			if (in_array('design/theme_builder', $list, true) && !in_array('design/theme_installer', $list, true)) {
				$list[] = 'design/theme_installer';

				sort($list);

				$permission[$type] = array_values($list);

				$changed = true;
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}
};
