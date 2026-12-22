<?php
namespace Fcommerce\Catalog\Model\Catalog;
/**
 * Class Search
 *
 * Categories and brands for the search box.
 *
 * Can be called using $this->load->model('catalog/search');
 *
 * @package Fcommerce\Catalog\Model\Catalog
 */
class Search extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Categories
	 *
	 * @param string $search
	 * @param int    $limit
	 *
	 * @return array<int, array{name: string, path: string}>
	 */
	public function getCategories(string $search, int $limit = 4): array {
		return $this->db->query("SELECT `cd`.`name`, (SELECT GROUP_CONCAT(`cp`.`path_id` ORDER BY `cp`.`level` SEPARATOR '_') FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = `c`.`category_id`) AS `path` FROM `" . DB_PREFIX . "category` `c` INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `c`.`category_id`) WHERE `c`.`status` = '1' AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND " . $this->words('cd', $search) . " ORDER BY (`cd`.`name` LIKE '" . $this->escape($search) . "%') DESC, `c`.`sort_order`, LCASE(`cd`.`name`) LIMIT " . (int)$limit)->rows;
	}

	/**
	 * Get Manufacturers
	 *
	 * @param string $search
	 * @param int    $limit
	 *
	 * @return array<int, array{manufacturer_id: int, name: string}>
	 */
	public function getManufacturers(string $search, int $limit = 3): array {
		return $this->db->query("SELECT `m`.`manufacturer_id`, `m`.`name` FROM `" . DB_PREFIX . "manufacturer` `m` INNER JOIN `" . DB_PREFIX . "manufacturer_to_store` `m2s` ON (`m2s`.`manufacturer_id` = `m`.`manufacturer_id`) WHERE `m2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND " . $this->words('m', $search) . " ORDER BY (`m`.`name` LIKE '" . $this->escape($search) . "%') DESC, `m`.`sort_order`, LCASE(`m`.`name`) LIMIT " . (int)$limit)->rows;
	}

	/**
	 * Every word somewhere in the name
	 *
	 * @param string $alias
	 * @param string $search
	 *
	 * @return string SQL
	 */
	private function words(string $alias, string $search): string {
		$parts = [];

		foreach (array_slice(array_filter((array)preg_split('/\s+/u', $search)), 0, 8) as $word) {
			$parts[] = "`" . $alias . "`.`name` LIKE '%" . $this->escape((string)$word) . "%'";
		}

		return $parts ? '(' . implode(' AND ', $parts) . ')' : '0';
	}

	/**
	 * @param string $text
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		return $this->db->escape(addcslashes($text, '%_\\'));
	}
}
