<?php
/**
 * Upgrade to 3.9.0 (Markdown and SEO)
 *
 * Shops that update keep answering every visitor with the normal page, until they turn Markdown on request on.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'seo_markdown_accept'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'seo', `key` = 'seo_markdown_accept', `value` = '0', `serialized` = '0'");
	}
};
