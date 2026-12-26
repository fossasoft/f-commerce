<?php
/**
 * Upgrade to 3.4.2 (Imports by themselves)
 *
 * Adds the task that fetches and imports files. It does nothing until somebody sets up an automatic import. The table comes from the schema.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	if (!$db->query("SELECT `cron_id` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'import_auto'")->num_rows) {
		$db->query("INSERT INTO `" . DB_PREFIX . "cron` SET `code` = 'import_auto', `description` = 'Fetches and imports the files of Catalog > Import that are due.', `cycle` = 'hour', `action` = 'cron/import_auto', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");
	}
};
