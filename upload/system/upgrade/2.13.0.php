<?php
/**
 * Upgrade to 2.13.0
 *
 * User groups that can use Extensions > Installer can connect the shop to a GitHub account.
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

			if (in_array('plugin/installer', $list, true) && !in_array('plugin/github', $list, true)) {
				$list[] = 'plugin/github';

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
