<?php
namespace Fcommerce\Admin\Model\Sale;
/**
 * Class Withdrawal
 *
 * What customers sent with the withdrawal button of the shop, see catalog/controller/account/withdrawal.php
 *
 * Can be loaded using $this->load->model('sale/withdrawal');
 *
 * @package Fcommerce\Admin\Model\Sale
 */
class Withdrawal extends \Fcommerce\System\Engine\Model {
	/**
	 * What the shop can do with a statement
	 */
	public const STATUSES = ['new', 'accepted', 'done', 'refused'];

	/**
	 * Edit Withdrawal
	 *
	 * @param int                  $withdrawal_id
	 * @param array<string, mixed> $data          order_id, status and comment
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('sale/withdrawal');
	 *
	 * $this->model_sale_withdrawal->editWithdrawal($withdrawal_id, $data);
	 */
	public function editWithdrawal(int $withdrawal_id, array $data): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "withdrawal` SET `order_id` = '" . (int)$data['order_id'] . "', `status` = '" . $this->db->escape(in_array($data['status'], self::STATUSES, true) ? $data['status'] : 'new') . "', `comment` = '" . $this->db->escape((string)$data['comment']) . "', `date_modified` = NOW() WHERE `withdrawal_id` = '" . (int)$withdrawal_id . "'");
	}

	/**
	 * Get Withdrawal
	 *
	 * @param int $withdrawal_id
	 *
	 * @return array<string, mixed> with products as a list, empty for the whole order
	 */
	public function getWithdrawal(int $withdrawal_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "withdrawal` WHERE `withdrawal_id` = '" . (int)$withdrawal_id . "'")->row;

		return $row ? $this->withProducts($row) : [];
	}

	/**
	 * Get Withdrawals
	 *
	 * @param string $status one of STATUSES, or empty for all
	 * @param int    $start
	 * @param int    $limit
	 *
	 * @return array<int, array<string, mixed>> newest first
	 */
	public function getWithdrawals(string $status = '', int $start = 0, int $limit = 20): array {
		return array_map($this->withProducts(...), $this->db->query("SELECT * FROM `" . DB_PREFIX . "withdrawal`" . ($status !== '' ? " WHERE `status` = '" . $this->db->escape($status) . "'" : "") . " ORDER BY `withdrawal_id` DESC LIMIT " . max(0, $start) . "," . max(1, $limit))->rows);
	}

	/**
	 * Get Total Withdrawals
	 *
	 * @param string $status one of STATUSES, or empty for all
	 *
	 * @return int
	 */
	public function getTotalWithdrawals(string $status = ''): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "withdrawal`" . ($status !== '' ? " WHERE `status` = '" . $this->db->escape($status) . "'" : ""))->row['total'];
	}

	/**
	 * Get Withdrawals By Order ID
	 *
	 * @param int $order_id
	 *
	 * @return array<int, array<string, mixed>> newest first
	 */
	public function getWithdrawalsByOrderId(int $order_id): array {
		return array_map($this->withProducts(...), $this->db->query("SELECT * FROM `" . DB_PREFIX . "withdrawal` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `withdrawal_id` DESC")->rows);
	}

	/**
	 * When the order was complete for the first time. The days of the customer count from the delivery.
	 *
	 * @param int $order_id
	 *
	 * @return string empty when it is not complete
	 */
	public function getDateComplete(int $order_id): string {
		$complete = implode(',', array_map('intval', (array)$this->config->get('config_complete_status'))) ?: '0';

		return (string)$this->db->query("SELECT MIN(`date_added`) AS `date_added` FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = '" . (int)$order_id . "' AND `order_status_id` IN (" . $complete . ")")->row['date_added'];
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function withProducts(array $row): array {
		$products = $row['products'] === '' ? [] : json_decode($row['products'], true);

		// No products means the whole order, so text that cannot be read must not look like it
		return ['products' => is_array($products) && ($products || $row['products'] === '') ? $products : [['text' => '?']]] + $row;
	}
}
