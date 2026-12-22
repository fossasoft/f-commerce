<?php
namespace Fcommerce\System\Library;

use Fcommerce\System\Engine\Registry;

class PaymentMonitor {
	private const REASONS = ['', 'held', 'multiple_payments', 'amount_changed', 'provider_review'];

	public function __construct(private Registry $registry, private string $provider, private string $name) {
	}

	/**
	 * Call after verifying and saving a capture. Use the same unique reference on every replay.
	 * Financial processing stays in the payment extension.
	 */
	public function paid(string $reference, int $order_id, string $amount, string $currency, string $transaction = '', string $reason = ''): void {
		if (!$this->validReference($reference) || $order_id < 1 || !$this->validAmount($amount) || !preg_match('/^[A-Z]{3}$/D', $currency) || !in_array($reason, self::REASONS, true)) {
			return;
		}

		$db = $this->registry->get('db');

		try {
			$db->query("INSERT INTO `" . DB_PREFIX . "payment_observation` SET `provider` = '" . $this->provider . "', `provider_name` = '" . $db->escape(fc_substr($this->name, 0, 96)) . "', `reference` = '" . $db->escape($reference) . "', `transaction` = '" . $db->escape(fc_substr($transaction, 0, 96)) . "', `order_id` = '" . $order_id . "', `amount` = '" . $amount . "', `currency` = '" . $currency . "', `status` = 'paid', `reason` = '" . $reason . "', `date_added` = NOW(), `date_modified` = NOW() ON DUPLICATE KEY UPDATE `reference` = `reference`");
		} catch (\Throwable $e) {
			error_log('f-commerce payment monitor: ' . $e->getMessage());
		}
	}

	/**
	 * Report a confirmed reversal or the cumulative amount refunded.
	 */
	public function reversed(string $reference): void {
		$this->change($reference, '0', true);
	}

	public function refunded(string $reference, string $amount): void {
		$this->change($reference, $amount, false);
	}

	private function change(string $reference, string $amount, bool $reversed): void {
		if (!$this->validReference($reference) || !$this->validAmount($amount)) {
			return;
		}

		$db = $this->registry->get('db');
		$status = $reversed ? "'reversed'" : "IF(" . $amount . " = `amount`, 'refunded', 'paid')";
		$progress = $reversed ? '' : " AND " . $amount . " > `refunded` AND " . $amount . " <= `amount`";
		$refund = $reversed ? '' : ", `refunded` = " . $amount;

		try {
			$db->query("UPDATE `" . DB_PREFIX . "payment_observation` SET `status` = " . $status . $refund . ", `date_modified` = NOW() WHERE `provider` = '" . $this->provider . "' AND `reference` = '" . $db->escape($reference) . "' AND `status` = 'paid'" . $progress);
		} catch (\Throwable $e) {
			error_log('f-commerce payment monitor: ' . $e->getMessage());
		}
	}

	private function validReference(string $reference): bool {
		// myPOS and Piraeus Bank are already read through their compatibility adapters.
		return preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $this->provider) && !in_array($this->provider, ['mypos', 'piraeus_bank'], true) && $reference !== '' && strlen($reference) <= 64;
	}

	private function validAmount(string $amount): bool {
		return (bool)preg_match('/^\d{1,11}(\.\d{1,4})?$/D', $amount);
	}
}
