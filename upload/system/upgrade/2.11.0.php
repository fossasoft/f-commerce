<?php
/**
 * Upgrade to 2.11.0 (texts for search engines and assistants)
 *
 * Turns on the Markdown version of each page, and lets its address through in .htaccess. The columns come from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'seo_markdown'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'seo', `key` = 'seo_markdown', `value` = '1', `serialized` = '0'");
	}

	if (!$db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'storefront_free_weight'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'storefront', `key` = 'storefront_free_weight', `value` = '', `serialized` = '0'");
	}

	// .htaccess belongs to the shop: change only the rules f-commerce wrote, and only when both are still the same.
	// Real .md files stay closed, with a rule of their own.
	$file = DIR_FCOMMERCE . '.htaccess';

	if (is_file($file) && is_writable($file)) {
		$text = (string)file_get_contents($file);

		$old = '|\.sql|\.md|\.lock|\.sh|\.bak|\.dist)$|^(?!(robots|llms|llms-full|indexnow-[a-f0-9]+)\.txt$)';
		$rule = "/^RewriteRule \\^system\\/storage\\/\\(\\.\\*\\) /m";

		if (str_contains($text, $old) && preg_match($rule, $text) === 1) {
			$text = str_replace($old, str_replace('|\.md', '', $old), $text);
			$text = (string)preg_replace($rule, "## Real .md files stay private. An address such as /product/red-shoes.md is the page as text, for AI assistants.\nRewriteCond %{REQUEST_FILENAME} -f\nRewriteRule \\.md$ - [F,NC]\n$0", $text, 1);

			file_put_contents($file, $text);
		}
	}
};
