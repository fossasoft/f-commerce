<?php
namespace Fcommerce\Admin\Model\Sale;

class PaymentException extends \Fcommerce\System\Engine\Model {
	private const PROVIDERS = [
		'mypos' => 'myPOS',
		'piraeus_bank' => 'Piraeus Bank'
	];

	/**
	 * These extensions persist payment evidence independently of the order status.
	 * An installation without the extensions has no provider tables.
	 *
	 * @return array<string, string>
	 */
	public function getProviders(): array {
		$tables = $this->db->query("SELECT TABLE_NAME AS `name` FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('" . $this->db->escape(DB_PREFIX . "mypos_payment") . "', '" . $this->db->escape(DB_PREFIX . "piraeus_bank_payment") . "')")->rows;
		$names = array_column($tables, 'name');

		$legacy = array_filter(self::PROVIDERS, fn (string $code): bool => in_array(DB_PREFIX . $code . '_payment', $names, true), ARRAY_FILTER_USE_KEY);
		$observed = $this->db->query("SELECT `provider`, MAX(`provider_name`) AS `name` FROM `" . DB_PREFIX . "payment_observation` GROUP BY `provider`")->rows;

		return $legacy + array_column($observed, 'name', 'provider');
	}

	public function getLastPaid(string $provider): string {
		if (isset(self::PROVIDERS[$provider])) {
			$row = $this->db->query("SELECT MAX(`date_modified`) AS `last_paid` FROM `" . DB_PREFIX . $provider . "_payment` WHERE `status` = 'paid'")->row;
		} else {
			$row = $this->db->query("SELECT MAX(`date_added`) AS `last_paid` FROM `" . DB_PREFIX . "payment_observation` WHERE `provider` = '" . $this->db->escape($provider) . "' AND `status` = 'paid'")->row;
		}

		return (string)($row['last_paid'] ?? '');
	}

	public function getExceptions(array $providers, int $start, int $limit, bool $reviewed = false): array {
		$sql = $this->queue($providers, $reviewed);

		if (!$sql) {
			return [];
		}

		return $this->db->query($sql . " ORDER BY `date_modified` DESC, `provider`, `reference` LIMIT " . max(0, $start) . ", " . max(1, $limit))->rows;
	}

	public function getTotalExceptions(array $providers, bool $reviewed = false): int {
		$sql = $this->queue($providers, $reviewed);

		return $sql ? (int)$this->db->query("SELECT COUNT(*) AS `total` FROM (" . $sql . ") AS `exceptions`")->row['total'] : 0;
	}

	public function review(string $provider, string $reference, int $user_id): bool {
		$providers = $this->getProviders();

		if (!isset($providers[$provider])) {
			return false;
		}

		$queue = $this->queue([$provider => $providers[$provider]], false);
		$provider = $this->db->escape($provider);
		$reference = $this->db->escape($reference);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "payment_exception_review` (`provider`, `reference`, `user_id`, `date_added`) SELECT `provider`, `reference`, " . $user_id . ", NOW() FROM (" . $queue . ") AS `exceptions` WHERE `reference` = '" . $reference . "' ON DUPLICATE KEY UPDATE `user_id` = `" . DB_PREFIX . "payment_exception_review`.`user_id`");

		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "payment_exception_review` WHERE `provider` = '" . $provider . "' AND `reference` = '" . $reference . "'")->num_rows;
	}

	private function queue(array $providers, bool $reviewed): string {
		$queries = [];

		foreach (array_keys($providers) as $code) {
			$legacy = isset(self::PROVIDERS[$code]);
			$provider = $this->db->escape($code);
			$table = DB_PREFIX . ($legacy ? $code . '_payment' : 'payment_observation');
			$source = $legacy ? '' : "p.`provider` = '" . $provider . "' AND ";
			$currency = $code === 'piraeus_bank' ? "'EUR'" : "p.`currency`";
			$transaction = match ($code) {
				'mypos' => "p.`trnref`",
				'piraeus_bank' => "p.`transaction_id`",
				default => "p.`transaction`"
			};
			$refunded = $code === 'piraeus_bank' ? "NULL" : "p.`refunded`";
			$explicit = $legacy ? '' : "WHEN p.`reason` <> '' THEN p.`reason`";
			$multiple = '';

			if ($legacy) {
				$id = $code . '_payment_id';
				$multiple = "WHEN EXISTS (SELECT 1 FROM `" . $table . "` AS prior WHERE prior.`order_id` = p.`order_id` AND prior.`" . $id . "` < p.`" . $id . "` AND prior.`status` = 'paid') THEN 'multiple_payments'";
			}
			$fraud = (int)$this->config->get('config_fraud_status_id');
			$check = $provider === 'piraeus_bank' ? (int)$this->config->get('payment_piraeus_bank_check_status_id') : 0;
			$held = "o.`order_status_id` = 0 OR (h.`subject_id` IS NOT NULL AND h.`date_modified` >= p.`date_added`)";
			$active_statuses = array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status'));
			$held_statuses = array_diff(array_filter([$fraud, $check]), $active_statuses);

			if ($held_statuses) {
				$held .= " OR o.`order_status_id` IN (" . implode(',', $held_statuses) . ")";
			}

			$reason = "CASE
				WHEN o.`order_id` IS NULL THEN 'missing_order'
				" . $explicit . "
				" . $multiple . "
				" . ($legacy ? "WHEN o.`currency_code` <> " . $currency . " OR ROUND(o.`total` * o.`currency_value`, 2) <> p.`amount` THEN 'amount_changed'" : '') . "
				WHEN " . $held . " THEN 'held'
				ELSE '' END";

			$processed = $reviewed ? "r.`reference` IS NOT NULL" : "p.`status` = 'paid' AND r.`reference` IS NULL AND (" . $reason . ") <> ''";

			$queries[] = "SELECT '" . $provider . "' AS `provider`, p.`reference`, p.`amount`, " . $refunded . " AS `refunded`, " . $currency . " AS `currency`, " . $transaction . " AS `transaction`, p.`status` AS `payment_status`, p.`date_modified`, p.`order_id`, o.`order_id` IS NOT NULL AS `order_exists`, o.`total` * o.`currency_value` AS `order_total`, o.`currency_code` AS `order_currency`, os.`name` AS `order_status`, " . $reason . " AS `reason`, r.`date_added` AS `reviewed_at`
				FROM `" . $table . "` AS p
				LEFT JOIN `" . DB_PREFIX . "order` AS o ON (o.`order_id` = p.`order_id`)
				LEFT JOIN `" . DB_PREFIX . "order_status` AS os ON (os.`order_status_id` = o.`order_status_id` AND os.`language_id` = " . (int)$this->config->get('config_language_id') . ")
				LEFT JOIN `" . DB_PREFIX . "shop_health` AS h ON (h.`code` = 'order_hold' AND h.`subject_id` = p.`order_id`)
				LEFT JOIN `" . DB_PREFIX . "payment_exception_review` AS r ON (r.`provider` = '" . $provider . "' AND r.`reference` = p.`reference`)
				WHERE " . $source . $processed;
		}

		return implode(' UNION ALL ', $queries);
	}
}
