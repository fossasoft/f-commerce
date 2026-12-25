<?php
/**
 * Upgrade to 3.0.0 (Page Builder)
 *
 * Adds the hourly task for pages with a date and the rights for Design > Page Builder. No page of the shop changes: a page
 * is only shown by the builder after somebody publishes it there. The tables come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	// Its own task says that this ran before. Then the rights stay as somebody set them since.
	if ($db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'builder'")->num_rows) {
		return;
	}

	// Who changes the look of the shop builds pages
	foreach ($db->query("SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`")->rows as $group) {
		$permission = json_decode($group['permission'], true);

		if (!is_array($permission)) {
			continue;
		}

		$changed = false;

		foreach (['access', 'modify'] as $type) {
			$routes = $permission[$type] ?? [];

			if (!is_array($routes) || !in_array('design/theme_builder', $routes, true)) {
				continue;
			}

			foreach (['design/page_builder', 'design/page_publish'] as $route) {
				if (!in_array($route, $routes, true)) {
					$permission[$type][] = $route;
					$changed = true;
				}
			}
		}

		if ($changed) {
			$db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $db->escape(json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
		}
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = 'builder', `description` = 'Publishes pages of the Page Builder that have a date.', `cycle` = 'hour', `action` = 'cron/builder', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
};
