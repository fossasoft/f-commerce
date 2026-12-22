<?php
/**
 * Upgrade to 1.6.0 (sales map by region)
 *
 * Records the files of the region map (its script, styles and the region shapes) as part of the built-in
 * extension, like the installer does, so uninstalling the extension removes them.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$install = $db->query("SELECT `extension_install_id` FROM `" . DB_PREFIX . "extension_install` WHERE `code` = 'fcommerce'");
	$extension_install_id = $install->num_rows ? (int)$install->row['extension_install_id'] : 1;

	$paths = ['fcommerce/admin/view/javascript', 'fcommerce/admin/view/javascript/map', 'fcommerce/admin/view/javascript/map/regions'];

	foreach (['map/*.js', 'map/*.css', 'map/regions/*.json'] as $pattern) {
		foreach (glob(DIR_EXTENSION . 'fcommerce/admin/view/javascript/' . $pattern) ?: [] as $file) {
			$paths[] = substr($file, strlen(DIR_EXTENSION));
		}
	}

	$query = $db->query("SELECT `path` FROM `" . DB_PREFIX . "extension_path` WHERE `path` LIKE 'fcommerce/admin/view/javascript%'");
	$known = array_column($query->rows, 'path');

	foreach (array_diff(array_unique($paths), $known) as $path) {
		$db->query("INSERT INTO `" . DB_PREFIX . "extension_path` SET `extension_install_id` = '" . $extension_install_id . "', `path` = '" . $db->escape($path) . "'");
	}
};
