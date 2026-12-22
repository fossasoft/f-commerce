<?php
namespace Fcommerce\Admin\Model\Report;
/**
 * Class Online
 *
 * Can be loaded using $this->load->model('report/online');
 *
 * @package Fcommerce\Admin\Model\Report
 */
class Online extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Online
	 *
	 * Get the record of the customer online record in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return array<int, array<string, mixed>> online records
	 *
	 * @example
	 *
	 * $filter_data = [
	 *     'filter_customer' => 'John Doe',
	 *     'filter_ip'       => '',
	 *     'start'           => 0,
	 *     'limit'           => 10
	 * ];
	 *
	 * $results = $this->model_report_online->getOnline($filter_data);
	 */
	public function getOnline(array $data = []): array {
		$sql = "SELECT `co`.* FROM `" . DB_PREFIX . "customer_online` `co` LEFT JOIN `" . DB_PREFIX . "customer` `c` ON (`co`.`customer_id` = `c`.`customer_id`)";

		$implode = [];

		if (!empty($data['filter_ip'])) {
			$implode[] = "`co`.`ip` LIKE '" . $this->db->escape((string)$data['filter_ip']) . "'";
		}

		if (!empty($data['filter_customer'])) {
			$implode[] = "`co`.`customer_id` > '0' AND LCASE(CONCAT(`c`.`firstname`, ' ', `c`.`lastname`)) LIKE '" . $this->db->escape(fc_strtolower($data['filter_customer'])) . "'";
		}

		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}

		$sql .= " ORDER BY `co`.`date_added` DESC";

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * Get Total Online
	 *
	 * Get the total number of total customer online records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return int total number of online records
	 *
	 * @example
	 *
	 * $filter_data = [
	 *     'filter_customer' => 'John Doe',
	 *     'filter_ip'       => '',
	 *     'start'           => 0,
	 *     'limit'           => 10
	 * ];
	 *
	 * $online_total = $this->model_report_online->getTotalOnline($filter_data);
	 */
	public function getTotalOnline(array $data = []): int {
		$sql = "SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "customer_online` `co` LEFT JOIN `" . DB_PREFIX . "customer` `c` ON (`co`.`customer_id` = `c`.`customer_id`)";

		$implode = [];

		if (!empty($data['filter_ip'])) {
			$implode[] = "`co`.`ip` LIKE '" . $this->db->escape((string)$data['filter_ip']) . "'";
		}

		if (!empty($data['filter_customer'])) {
			$implode[] = "`co`.`customer_id` > '0' AND LCASE(CONCAT(`c`.`firstname`, ' ', `c`.`lastname`)) LIKE '" . $this->db->escape(fc_strtolower($data['filter_customer'])) . "'";
		}

		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}

		$query = $this->db->query($sql);

		return (int)$query->row['total'];
	}

	/**
	 * Get Summary
	 *
	 * Visitors of the last five minutes, and the carts that are open now
	 *
	 * @return array{visitors: int, carts: int, items: int}
	 */
	public function getSummary(): array {
		$row = $this->db->query("SELECT COUNT(DISTINCT `session_id`) AS `carts`, COALESCE(SUM(`quantity`), 0) AS `items` FROM `" . DB_PREFIX . "cart`")->row;

		return [
			'visitors' => (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "customer_online` WHERE `date_added` > '" . date('Y-m-d H:i:s', strtotime('-5 minutes')) . "'")->row['total'],
			'carts'    => (int)$row['carts'],
			'items'    => (int)$row['items']
		];
	}

	/**
	 * Get Carts
	 *
	 * @param int $start
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getCarts(int $start = 0, int $limit = 20): array {
		$rows = $this->db->query("SELECT `c`.`session_id`, `c`.`customer_id`, MAX(`c`.`date_added`) AS `date_added`, CONCAT(`cu`.`firstname`, ' ', `cu`.`lastname`) AS `customer`, `cu`.`email`, `cu`.`telephone` FROM `" . DB_PREFIX . "cart` `c` LEFT JOIN `" . DB_PREFIX . "customer` `cu` ON (`cu`.`customer_id` = `c`.`customer_id`) GROUP BY `c`.`session_id`, `c`.`customer_id` ORDER BY `date_added` DESC LIMIT " . max(0, $start) . "," . max(1, $limit))->rows;

		foreach ($rows as $key => $row) {
			$rows[$key]['products'] = $this->getCartProducts((string)$row['session_id'], (int)$row['customer_id']);
		}

		return $rows;
	}

	/**
	 * Get Cart Products
	 *
	 * @param string $session_id
	 * @param int    $customer_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getCartProducts(string $session_id, int $customer_id): array {
		return $this->db->query("SELECT `c`.`product_id`, SUM(`c`.`quantity`) AS `quantity`, `pd`.`name`, `p`.`model`, `p`.`price` FROM `" . DB_PREFIX . "cart` `c` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `c`.`product_id`) LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `c`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `c`.`session_id` = '" . $this->db->escape($session_id) . "' AND `c`.`customer_id` = '" . (int)$customer_id . "' GROUP BY `c`.`product_id` ORDER BY MIN(`c`.`cart_id`)")->rows;
	}

	/**
	 * Get Total Carts
	 *
	 * @return int
	 */
	public function getTotalCarts(): int {
		return (int)$this->db->query("SELECT COUNT(DISTINCT `session_id`, `customer_id`) AS `total` FROM `" . DB_PREFIX . "cart`")->row['total'];
	}
}
