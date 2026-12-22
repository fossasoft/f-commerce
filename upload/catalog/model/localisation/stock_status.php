<?php
namespace Fcommerce\Catalog\Model\Localisation;
/**
 * Class Stock Status
 *
 * Can be called using $this->load->model('localisation/stock_status');
 *
 * @package Fcommerce\Catalog\Model\Localisation
 */
class StockStatus extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Stock Status
	 *
	 * Get the record of the stock status record in the database.
	 *
	 * @param int $stock_status_id primary key of the stock status record
	 *
	 * @return array<string, mixed> stock status record that has stock status ID
	 *
	 * @example
	 *
	 * $this->load->model('localisation/stock_status');
	 *
	 * $stock_status_info = $this->model_localisation_stock_status->getStockStatus($stock_status_id);
	 */
	public function getStockStatus(int $stock_status_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "stock_status` WHERE `stock_status_id` = '" . (int)$stock_status_id . "' AND `language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->row;
	}

	/**
	 * Get Availability
	 *
	 * What the shop says about a product's stock: the name of a status, or how many are left, and the label's colour
	 *
	 * @param array<string, mixed> $product  needs quantity and stock_status_id
	 * @param bool                 $sold_out for another reason, such as an option without stock
	 *
	 * @return array{name: string, color: string}
	 */
	public function getAvailability(array $product, bool $sold_out = false): array {
		if ($product['quantity'] <= 0 || $sold_out) {
			$stock_status_id = (int)$product['stock_status_id'];
		} else {
			$stock_status_id = (int)$this->config->get('config_stock_status_id');
		}

		$stock_status_info = array_column($this->getStockStatuses(), null, 'stock_status_id')[$stock_status_id] ?? [];

		$left = $product['quantity'] > 0 && !$sold_out && $this->config->get('config_stock_display');

		return [
			'name'  => $left || !$stock_status_info ? (string)$product['quantity'] : (string)$stock_status_info['name'],
			'color' => (string)($stock_status_info['color'] ?? '')
		];
	}

	/**
	 * Get Stock Statuses
	 *
	 * Get the record of the stock status records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return array<int, array<string, mixed>> stock status records
	 *
	 * @example
	 *
	 * $this->load->model('localisation/stock_status');
	 *
	 * $stock_statuses = $this->model_localisation_stock_status->getStockStatuses();
	 */
	public function getStockStatuses(array $data = []): array {
		$sql = "SELECT * FROM `" . DB_PREFIX . "stock_status` WHERE `language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY `name`";

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		if (isset($data['start']) || isset($data['limit'])) {
			$start = isset($data['start']) ? (int)$data['start'] : 0;
			$limit = isset($data['limit']) ? (int)$data['limit'] : 20;

			if ($start < 0) {
				$start = 0;
			}

			if ($limit < 1) {
				$limit = 20;
			}

			$sql .= " LIMIT " . $start . "," . $limit;
		}

		$key = md5($sql);

		$stock_status_data = $this->cache->get('stock_status.' . $key);

		if (!$stock_status_data) {
			$query = $this->db->query($sql);

			$stock_status_data = $query->rows;

			$this->cache->set('stock_status.' . $key, $stock_status_data);
		}

		return $stock_status_data;
	}
}
