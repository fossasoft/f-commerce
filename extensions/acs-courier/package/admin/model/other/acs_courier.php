<?php
namespace Fcommerce\Admin\Model\Extension\AcsCourier\Other;
/**
 * Class Acs Courier
 *
 * Can be loaded using $this->load->model('extension/acs_courier/other/acs_courier');
 *
 * A voucher is written before ACS is asked for it, with status 0, and gets status 1 with its number. A row that stays
 * at 0 is one ACS never clearly answered about.
 *
 * @package Fcommerce\Admin\Model\Extension\AcsCourier\Other
 */
class AcsCourier extends \Fcommerce\System\Engine\Model {
	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "acs_voucher` (
			`acs_voucher_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL DEFAULT '0',
			`request_key` varchar(32) NOT NULL,
			`voucher_no` varchar(32) NOT NULL DEFAULT '',
			`environment` varchar(4) NOT NULL,
			`status` tinyint(1) NOT NULL DEFAULT '0',
			`pickup_date` date NOT NULL,
			`name` varchar(255) NOT NULL,
			`region` varchar(128) NOT NULL,
			`zipcode` varchar(16) NOT NULL,
			`cod_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
			`weight` decimal(15,3) NOT NULL DEFAULT '0.000',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`acs_voucher_id`),
			KEY `order_id` (`order_id`),
			KEY `request_key` (`request_key`),
			KEY `voucher_no` (`voucher_no`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	/**
	 * Lock
	 *
	 * @return bool
	 */
	public function lock(): bool {
		$query = $this->db->query("SELECT GET_LOCK('" . $this->db->escape(DB_DATABASE . '.' . DB_PREFIX . 'acs_voucher') . "', 10) AS `locked`");

		return (bool)$query->row['locked'];
	}

	/**
	 * Unlock
	 *
	 * @return void
	 */
	public function unlock(): void {
		$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape(DB_DATABASE . '.' . DB_PREFIX . 'acs_voucher') . "')");
	}

	/**
	 * Add Voucher
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function addVoucher(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "acs_voucher` SET `order_id` = '" . (int)$data['order_id'] . "', `request_key` = '" . $this->db->escape((string)$data['request_key']) . "', `voucher_no` = '" . $this->db->escape((string)($data['voucher_no'] ?? '')) . "', `environment` = '" . $this->db->escape((string)$data['environment']) . "', `status` = '" . (int)!empty($data['voucher_no']) . "', `pickup_date` = '" . $this->db->escape((string)$data['pickup_date']) . "', `name` = '" . $this->db->escape((string)$data['name']) . "', `region` = '" . $this->db->escape((string)$data['region']) . "', `zipcode` = '" . $this->db->escape((string)$data['zipcode']) . "', `cod_amount` = '" . (float)$data['cod_amount'] . "', `weight` = '" . (float)$data['weight'] . "', `date_added` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * Edit Voucher No
	 *
	 * @param int    $acs_voucher_id
	 * @param string $voucher_no
	 *
	 * @return void
	 */
	public function editVoucherNo(int $acs_voucher_id, string $voucher_no): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "acs_voucher` SET `voucher_no` = '" . $this->db->escape($voucher_no) . "', `status` = '1' WHERE `acs_voucher_id` = '" . (int)$acs_voucher_id . "'");
	}

	/**
	 * Delete Voucher
	 *
	 * @param int $acs_voucher_id
	 *
	 * @return void
	 */
	public function deleteVoucher(int $acs_voucher_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "acs_voucher` WHERE `acs_voucher_id` = '" . (int)$acs_voucher_id . "'");
	}

	/**
	 * Get Voucher
	 *
	 * @param int $acs_voucher_id
	 *
	 * @return array<string, mixed>
	 */
	public function getVoucher(int $acs_voucher_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "acs_voucher` WHERE `acs_voucher_id` = '" . (int)$acs_voucher_id . "'")->row;
	}

	/**
	 * Get Vouchers By Order Id
	 *
	 * @param int $order_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getVouchersByOrderId(int $order_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "acs_voucher` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `acs_voucher_id` DESC")->rows;
	}

	/**
	 * Get Total Vouchers By Request Key
	 *
	 * @param string $request_key
	 *
	 * @return int
	 */
	public function getTotalVouchersByRequestKey(string $request_key): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "acs_voucher` WHERE `request_key` = '" . $this->db->escape($request_key) . "'")->row['total'];
	}

	/**
	 * Get Vouchers
	 *
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>> newest first
	 */
	public function getVouchers(int $limit = 100): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "acs_voucher` ORDER BY `acs_voucher_id` DESC LIMIT " . (int)$limit)->rows;
	}

	/**
	 * Get Order Weight
	 *
	 * The weight of the products in an order, in kg. Weights of options are not included.
	 *
	 * @param int $order_id
	 *
	 * @return float 0 when it is not known
	 */
	public function getOrderWeight(int $order_id): float {
		$query = $this->db->query("SELECT `weight_class_id` FROM `" . DB_PREFIX . "weight_class_description` WHERE LOWER(`unit`) = 'kg' LIMIT 1");

		if (!$query->num_rows) {
			return 0;
		}

		$weight = 0;

		$products = $this->db->query("SELECT `op`.`quantity`, `p`.`weight`, `p`.`weight_class_id` FROM `" . DB_PREFIX . "order_product` `op` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `op`.`product_id`) WHERE `op`.`order_id` = '" . (int)$order_id . "'")->rows;

		foreach ($products as $product) {
			$weight += $this->weight->convert((float)$product['weight'], (int)$product['weight_class_id'], (int)$query->row['weight_class_id']) * (int)$product['quantity'];
		}

		return round($weight, 3);
	}
}
