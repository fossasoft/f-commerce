<?php
/**
 * Upgrade to 2.1.0
 *
 * Adds the world currencies a new shop now starts with, without changing currencies the shop already has.
 * Greek language packs that still update from the f-commerce releases are pointed at the Greek pack repository.
 *
 * Each upgrade script returns a function that gets the registry. It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	require_once DIR_SYSTEM . 'helper/currency_seed.php';

	$have = [];

	foreach ($db->query("SELECT `code` FROM `" . DB_PREFIX . "currency`")->rows as $row) {
		$have[$row['code']] = true;
	}

	$base = (string)$registry->get('config')->get('config_currency');
	$base_value = 1.0;

	if ($base !== '') {
		$query = $db->query("SELECT `value` FROM `" . DB_PREFIX . "currency` WHERE `code` = '" . $db->escape($base) . "'");

		if (!empty($query->row['value'])) {
			$base_value = (float)$query->row['value'];
		}
	}

	$seed_base = 1.0;

	foreach (fc_currency_seed() as $currency) {
		if ($currency['code'] === $base || ($base === '' && $currency['code'] === 'USD')) {
			$seed_base = (float)$currency['value'] ?: 1.0;
			break;
		}
	}

	foreach (fc_currency_seed() as $currency) {
		if (isset($have[$currency['code']])) {
			continue;
		}

		$value = ((float)$currency['value'] / $seed_base) * $base_value;

		$db->query("INSERT INTO `" . DB_PREFIX . "currency` SET `title` = '" . $db->escape($currency['title']) . "', `code` = '" . $db->escape($currency['code']) . "', `symbol_left` = '" . $db->escape($currency['symbol_left']) . "', `symbol_right` = '" . $db->escape($currency['symbol_right']) . "', `decimal_place` = '" . (int)$currency['decimal_place'] . "', `value` = '" . (float)$value . "', `status` = '0', `date_modified` = NOW()");
	}

	$db->query("UPDATE `" . DB_PREFIX . "extension_install` SET `source` = 'github:fossasoft/f-commerce-greek' WHERE `code` = 'greek' AND `source` IN ('', 'github:fossasoft/f-commerce')");
};
