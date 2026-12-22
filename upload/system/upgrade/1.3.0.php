<?php
/**
 * Upgrade to 1.3.0 (security update)
 *
 * fc_db_sync() adds the user_login_attempt table before this runs. This script:
 * - creates the cron key, so cron.php can be called over the web only with it
 * - fills an empty encryption key (saving settings used to wipe it)
 * - records the new Google reCAPTCHA and Cloudflare Turnstile files as part of the built-in extension
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	foreach (['config_cron_key' => 24, 'config_encryption' => 32] as $key => $bytes) {
		$query = $db->query("SELECT `setting_id`, `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'config' AND `key` = '" . $db->escape($key) . "'");

		if ($query->num_rows && $query->row['value'] !== '') {
			continue;
		}

		$value = bin2hex(random_bytes($bytes));

		if ($query->num_rows) {
			$db->query("UPDATE `" . DB_PREFIX . "setting` SET `value` = '" . $db->escape($value) . "', `serialized` = '0' WHERE `setting_id` = '" . (int)$query->row['setting_id'] . "'");
		} else {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'config', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape($value) . "', `serialized` = '0'");
		}
	}

	// The captcha extensions ship inside the built-in extension
	$install = $db->query("SELECT `extension_install_id` FROM `" . DB_PREFIX . "extension_install` WHERE `code` = 'fcommerce'");
	$extension_install_id = $install->num_rows ? (int)$install->row['extension_install_id'] : 1;

	$paths = [
		'fcommerce/admin/view/template/captcha/captcha.twig'
	];

	foreach (['admin', 'catalog'] as $app) {
		foreach (['google', 'turnstile'] as $code) {
			$paths[] = 'fcommerce/' . $app . '/controller/captcha/' . $code . '.php';

			foreach (glob(DIR_EXTENSION . 'fcommerce/' . $app . '/language/*/captcha/' . $code . '.php') ?: [] as $file) {
				$paths[] = substr($file, strlen(DIR_EXTENSION));
			}
		}
	}

	foreach ($paths as $path) {
		$query = $db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "extension_path` WHERE `path` = '" . $db->escape($path) . "'");

		if (!$query->row['total']) {
			$db->query("INSERT INTO `" . DB_PREFIX . "extension_path` SET `extension_install_id` = '" . $extension_install_id . "', `path` = '" . $db->escape($path) . "'");
		}
	}
};
