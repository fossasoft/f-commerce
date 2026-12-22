<?php
namespace Fcommerce\System\Library;

use Fcommerce\System\Engine\Registry;

class ShopHealth {
	public function __construct(private Registry $registry) {
	}

	/**
	 * Health reporting must never interrupt a checkout, mail send or scheduled task.
	 */
	public function record(string $code, int $subject_id, string $state): void {
		$db = $this->registry->get('db');

		try {
			$db->query("INSERT INTO `" . DB_PREFIX . "shop_health` SET `code` = '" . $db->escape($code) . "', `subject_id` = '" . $subject_id . "', `state` = '" . $db->escape($state) . "', `date_modified` = NOW() ON DUPLICATE KEY UPDATE `state` = VALUES(`state`), `date_modified` = VALUES(`date_modified`)");
		} catch (\Throwable $e) {
			error_log('f-commerce shop health: ' . $e->getMessage());
		}
	}
}
