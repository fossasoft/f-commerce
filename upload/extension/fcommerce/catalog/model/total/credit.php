<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Total;
/**
 * Class Credit
 *
 * Can be called from $this->load->model('extension/fcommerce/total/credit');
 *
 * @package Fcommerce\Catalog\Model\Extension\Fcommerce\Total
 */
class Credit extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Total
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param array<int, float>                $taxes
	 * @param float                            $total
	 *
	 * @return void
	 */
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		$this->load->language('extension/fcommerce/total/credit');

		$balance = $this->customer->getBalance();

		if ((float)$balance) {
			$credit = min($balance, $total);

			if ((float)$credit > 0) {
				$totals[] = [
					'extension'  => 'fcommerce',
					'code'       => 'credit',
					'title'      => $this->language->get('text_credit'),
					'value'      => -$credit,
					'sort_order' => (int)$this->config->get('total_credit_sort_order')
				];

				$total -= $credit;
			}
		}
	}

	/**
	 * Confirm
	 *
	 * @param array<string, mixed> $order_info
	 * @param array<string, mixed> $order_total
	 *
	 * @return int the fraud status when the balance no longer covers the credit used, or 0
	 */
	public function confirm(array $order_info, array $order_total): int {
		$fraud_status_id = $this->check($order_info, $order_total);

		if ($fraud_status_id) {
			return $fraud_status_id;
		}

		$this->load->language('extension/fcommerce/total/credit');

		$need = abs((float)$order_total['value']);

		// Transaction
		$this->load->model('account/transaction');

		$this->model_account_transaction->addTransaction($order_info['customer_id'], $order_info['order_id'], sprintf($this->language->get('text_order_id'), (int)$order_info['order_id']), -$need);

		return 0;
	}

	/**
	 * Check, without changing anything, that the balance still covers the credit used
	 *
	 * @param array<string, mixed> $order_info
	 * @param array<string, mixed> $order_total
	 *
	 * @return int the fraud status, or 0
	 */
	public function check(array $order_info, array $order_total): int {
		$need = abs((float)$order_total['value']);

		if (!$order_info['customer_id']) {
			return $need > 0 ? (int)$this->config->get('config_fraud_status_id') : 0;
		}

		// Called inside the checkout lock, so two orders cannot both spend the same balance
		$balance = (float)($this->db->query("SELECT SUM(`amount`) AS `total` FROM `" . DB_PREFIX . "customer_transaction` WHERE `customer_id` = '" . (int)$order_info['customer_id'] . "'")->row['total'] ?? 0);

		if ($balance + 0.0001 < $need) {
			return (int)$this->config->get('config_fraud_status_id');
		}

		return 0;
	}

	/**
	 * Unconfirm
	 *
	 * @param array<string, mixed> $order_info
	 *
	 * @return void
	 */
	public function unconfirm(array $order_info): void {
		$this->load->model('account/transaction');

		$this->model_account_transaction->deleteTransactionsByOrderId($order_info['order_id']);
	}
}
