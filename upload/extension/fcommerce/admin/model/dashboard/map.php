<?php
namespace Fcommerce\Admin\Model\Extension\Fcommerce\Dashboard;
/**
 * Class Map
 *
 * Can be called from $this->load->model('extension/fcommerce/dashboard/map');
 *
 * @package Fcommerce\Admin\Model\Extension\Fcommerce\Dashboard
 */
class Map extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Total Orders By Country
	 *
	 * @param string $address shipping or payment: the address an order counts for. The other one is used when an
	 *                        order does not have it (no shipping for downloads, no payment address when the checkout
	 *                        does not ask for it).
	 * @param string $range   all, year, month or week
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @example
	 *
	 * $order_total = $this->model_extension_fcommerce_dashboard_map->getTotalOrdersByCountry();
	 */
	public function getTotalOrdersByCountry(string $address = 'payment', string $range = 'all'): array {
		$where = $this->where($range);

		if (!$where) {
			return [];
		}

		[$country] = $this->address($address);

		$query = $this->db->query("SELECT COUNT(*) AS `total`, SUM(`o`.`total`) AS `amount`, `c`.`iso_code_2` FROM `" . DB_PREFIX . "order` `o` LEFT JOIN `" . DB_PREFIX . "country` `c` ON (`c`.`country_id` = " . $country . ") WHERE " . $where . " AND " . $country . " != '0' GROUP BY " . $country);

		return $query->rows;
	}

	/**
	 * Get Total Orders By Zone
	 *
	 * Orders of the given countries by zone, with the zone code the region maps use.
	 * Orders without a zone have an empty code.
	 *
	 * @param array<int, int> $country_ids
	 * @param string          $address shipping or payment
	 * @param string          $range   all, year, month or week
	 *
	 * @return array<int, array<string, mixed>> iso_code_2, code, name, total, amount
	 */
	public function getTotalOrdersByZone(array $country_ids, string $address = 'shipping', string $range = 'all'): array {
		$country_ids = array_filter(array_map('intval', $country_ids));
		$where = $this->where($range);

		if (!$country_ids || !$where) {
			return [];
		}

		[$country, $zone] = $this->address($address);

		$query = $this->db->query("SELECT `c`.`iso_code_2`, COALESCE(`z`.`code`, '') AS `code`, COALESCE(`zd`.`name`, '') AS `name`, COUNT(*) AS `total`, SUM(`o`.`total`) AS `amount` FROM `" . DB_PREFIX . "order` `o` LEFT JOIN `" . DB_PREFIX . "country` `c` ON (`c`.`country_id` = " . $country . ") LEFT JOIN `" . DB_PREFIX . "zone` `z` ON (`z`.`zone_id` = " . $zone . " AND `z`.`country_id` = " . $country . ") LEFT JOIN `" . DB_PREFIX . "zone_description` `zd` ON (`zd`.`zone_id` = `z`.`zone_id` AND `zd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE " . $where . " AND " . $country . " IN (" . implode(',', $country_ids) . ") GROUP BY " . $country . ", `z`.`zone_id` ORDER BY `total` DESC");

		return $query->rows;
	}

	/**
	 * Completed orders in the range, or an empty string when no status counts as completed
	 */
	private function where(string $range): string {
		$implode = [];

		if (is_array($this->config->get('config_complete_status'))) {
			foreach ($this->config->get('config_complete_status') as $order_status_id) {
				$implode[] = "'" . (int)$order_status_id . "'";
			}
		}

		if (!$implode) {
			return '';
		}

		$where = "`o`.`order_status_id` IN(" . implode(',', $implode) . ")";

		$days = ['year' => 365, 'month' => 30, 'week' => 7][$range] ?? 0;

		if ($days) {
			$where .= " AND `o`.`date_added` >= DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY)";
		}

		return $where;
	}

	/**
	 * SQL for the country and the zone of the address an order counts for
	 *
	 * @return array{0: string, 1: string}
	 */
	private function address(string $address): array {
		[$first, $second] = $address == 'payment' ? ['payment', 'shipping'] : ['shipping', 'payment'];

		return [
			"IF(`o`.`" . $first . "_country_id` > 0, `o`.`" . $first . "_country_id`, `o`.`" . $second . "_country_id`)",
			"IF(`o`.`" . $first . "_country_id` > 0, `o`.`" . $first . "_zone_id`, `o`.`" . $second . "_zone_id`)"
		];
	}
}
