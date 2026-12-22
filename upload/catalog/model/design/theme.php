<?php
namespace Fcommerce\Catalog\Model\Design;
/**
 * Class Theme
 *
 * Can be called using $this->load->model('design/theme');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class Theme extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<int, array<string, int>> templates with a version of their own, per store
	 */
	private array $routes = [];

	/**
	 * Get Theme
	 *
	 * Get the record of the theme record in the database.
	 *
	 * @param string $route
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('design/theme');
	 *
	 * $theme_info = $this->model_design_theme->getTheme($route);
	 */
	public function getTheme(string $route): array {
		$store_id = (int)$this->config->get('config_store_id');

		// Most templates are not edited: one question instead of one per template
		if (!isset($this->routes[$store_id])) {
			$this->routes[$store_id] = array_flip(array_column($this->db->query("SELECT `route` FROM `" . DB_PREFIX . "theme` WHERE `store_id` = '" . $store_id . "' AND `status` = '1'")->rows, 'route'));
		}

		if (!isset($this->routes[$store_id][$route])) {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "theme` WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `route` = '" . $this->db->escape((string)$route) . "' AND `status` = '1'");

		return $query->row;
	}
}
