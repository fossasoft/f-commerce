<?php
namespace Fcommerce\Catalog\Model\Design;
/**
 * Class Layout
 *
 * Can be called using $this->load->model('design/layout');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class Layout extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<string, int>
	 */
	private array $layouts = [];
	/**
	 * @var array<int, array<string, array<int, array<string, mixed>>>>
	 */
	private array $modules = [];

	/**
	 * Get Layout
	 *
	 * Get the record of the layout record in the database.
	 *
	 * @param string $route
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $this->load->model('design/layout');
	 *
	 * $layout_id = $this->model_design_layout->getLayout($route);
	 */
	public function getLayout(string $route): int {
		// All four columns of a page ask for the same layout
		$key = (int)$this->config->get('config_store_id') . '-' . $route;

		if (isset($this->layouts[$key])) {
			return $this->layouts[$key];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "layout_route` WHERE '" . $this->db->escape($route) . "' LIKE `route` AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' ORDER BY `route` DESC LIMIT 1");

		return $this->layouts[$key] = (int)($query->row['layout_id'] ?? 0);
	}

	/**
	 * Get Modules
	 *
	 * Get the record of the layout module records in the database.
	 *
	 * @param int    $layout_id
	 * @param string $position
	 *
	 * @return array<int, array<string, mixed>> module records that have layout ID
	 *
	 * @example
	 *
	 * $this->load->model('design/layout');
	 *
	 * $modules = $this->model_design_banner->getModules($layout_id, $position);
	 */
	public function getModules(int $layout_id, string $position): array {
		// One query for the four columns of a page
		if (!isset($this->modules[$layout_id])) {
			$this->modules[$layout_id] = [];

			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "layout_module` WHERE `layout_id` = '" . (int)$layout_id . "' ORDER BY `sort_order`");

			foreach ($query->rows as $row) {
				$this->modules[$layout_id][$row['position']][] = $row;
			}
		}

		return $this->modules[$layout_id][$position] ?? [];
	}
}
