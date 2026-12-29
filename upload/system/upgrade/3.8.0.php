<?php
/**
 * Upgrade to 3.8.0 (Empty categories stay out of search engines)
 *
 * Turns the new setting on for shops that do not have it yet. Who turns it off later keeps it off.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'seo_noindex_empty'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'seo', `key` = 'seo_noindex_empty', `value` = '1', `serialized` = '0'");
	}
};
