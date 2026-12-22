<?php
/**
 * Upgrade to 1.12.0
 *
 * Removes the two OpenCart pictures that early shops still have in image/catalog/ (updates never touch that
 * folder), but only untouched copies, and their resized copies. A store icon or user picture that pointed at
 * them falls back to the f-commerce ones.
 *
 * Each upgrade script returns a function that gets the registry. It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$old = [
		'catalog/cart.png'        => '4eb631946e9ea21d36e04f13863ac0c02269234deaf2e524c02c766e49acc5c5',
		'catalog/profile-pic.png' => '8cb63234504776dd2d0b0a5c4203f657203559428027927bbccfd35aceaf1ae7'
	];

	foreach ($old as $path => $sha256) {
		if (!is_file(DIR_IMAGE . $path) || !hash_equals($sha256, hash_file('sha256', DIR_IMAGE . $path))) {
			continue;
		}

		unlink(DIR_IMAGE . $path);

		foreach (glob(DIR_IMAGE . 'cache/' . substr($path, 0, -4) . '-*x*.png') ?: [] as $file) {
			unlink($file);
		}

		if ($path == 'catalog/cart.png') {
			$icon = is_file(DIR_IMAGE . 'catalog/f-commerce.png') ? 'catalog/f-commerce.png' : '';

			$db->query("UPDATE `" . DB_PREFIX . "setting` SET `value` = '" . $db->escape($icon) . "' WHERE `key` IN ('config_icon', 'config_logo') AND `value` = 'catalog/cart.png'");
		}

		$db->query("UPDATE `" . DB_PREFIX . "user` SET `image` = '' WHERE `image` = '" . $db->escape($path) . "'");
	}
};
