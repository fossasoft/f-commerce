<?php
namespace Fcommerce\Catalog\Model\Catalog;
/**
 * Class Category
 *
 * Can be called using $this->load->model('catalog/category');
 *
 * @package Fcommerce\Catalog\Model\Catalog
 */
class Category extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<string, array<int, array<int, array<string, mixed>>>> the categories below a category, per store and language
	 */
	private array $children = [];
	/**
	 * @var array<string, array<int, array<int, int>>> the categories that were read together with a category
	 */
	private array $siblings = [];

	/**
	 * Get Category
	 *
	 * Get the record of the category record in the database.
	 *
	 * @param int $category_id primary key of the category record
	 *
	 * @return array<string, mixed> category record that has category ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/category');
	 *
	 * $category_info = $this->model_catalog_category->getCategory($category_id);
	 */
	public function getCategory(int $category_id): array {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "category` `c` LEFT JOIN `" . DB_PREFIX . "category_description` `cd` ON (`c`.`category_id` = `cd`.`category_id`) LEFT JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c`.`category_id` = `c2s`.`category_id`) WHERE `c`.`category_id` = '" . (int)$category_id . "' AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `c`.`status` = '1'");

		return $query->row;
	}

	/**
	 * Get Descriptions
	 *
	 * The texts of several categories at once
	 *
	 * @param array<int, int|string> $category_ids
	 *
	 * @return array<int, array<string, mixed>> by category ID, without the categories this store does not show
	 */
	public function getDescriptions(array $category_ids): array {
		if (!$category_ids) {
			return [];
		}

		// An extension that changes what getCategory() answers must see each of them here too
		if (static::class !== 'Fcommerce\Catalog\Model\Catalog\Category' || class_exists('Fcommerce\Catalog\Model\Extension\Fcmod\Catalog\Category') || $this->event->has('model/catalog/category.getCategory/before', 'event/modification.model') || $this->event->has('model/catalog/category.getCategory/after')) {
			$this->load->model('catalog/category');

			$categories = [];

			foreach (array_unique(array_map('intval', $category_ids)) as $category_id) {
				$categories[$category_id] = $this->model_catalog_category->getCategory($category_id);
			}

			return array_filter($categories);
		}

		$query = $this->db->query("SELECT `cd`.* FROM `" . DB_PREFIX . "category` `c` INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`c`.`category_id` = `cd`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c`.`category_id` = `c2s`.`category_id`) WHERE `c`.`category_id` IN (" . implode(',', array_map('intval', $category_ids)) . ") AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `c`.`status` = '1'");

		return array_column($query->rows, null, 'category_id');
	}

	/**
	 * Get Categories
	 *
	 * Get the record of the category records in the database.
	 *
	 * @param int $parent_id primary key of the parent category record
	 *
	 * @return array<int, array<string, mixed>> category records that have parent ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/category');
	 *
	 * $categories = $this->model_catalog_category->getCategories();
	 */
	public function getCategories(int $parent_id = 0): array {
		// Menus and lists ask for the categories below every category of a list: read them for the whole list at once
		$this->preload($this->siblings[$this->scope()][$parent_id] ?? [$parent_id]);

		return $this->children[$this->scope()][$parent_id];
	}

	/**
	 * Preload
	 *
	 * Reads the categories below many categories with one query. getCategories() then has them ready.
	 *
	 * @param array<int, int|string> $parent_ids
	 *
	 * @return void
	 */
	private function preload(array $parent_ids): void {
		$scope = $this->scope();

		$parent_ids = array_filter(array_unique(array_map('intval', $parent_ids)), fn (int $parent_id): bool => !isset($this->children[$scope][$parent_id]));

		if (!$parent_ids) {
			return;
		}

		foreach ($parent_ids as $parent_id) {
			$this->children[$scope][$parent_id] = [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category` `c` LEFT JOIN `" . DB_PREFIX . "category_description` `cd` ON (`c`.`category_id` = `cd`.`category_id`) LEFT JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c`.`category_id` = `c2s`.`category_id`) WHERE `c`.`parent_id` IN (" . implode(',', $parent_ids) . ") AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `c`.`status` = '1' ORDER BY `c`.`sort_order`, LCASE(`cd`.`name`)");

		foreach ($query->rows as $row) {
			$this->children[$scope][(int)$row['parent_id']][] = $row;
		}

		$list = array_map('intval', array_column($query->rows, 'category_id'));

		$this->siblings[$scope] = array_fill_keys($list, $list) + ($this->siblings[$scope] ?? []);
	}

	/**
	 * Scope
	 *
	 * @return string the store and language that the categories belong to
	 */
	private function scope(): string {
		return (int)$this->config->get('config_store_id') . '-' . (int)$this->config->get('config_language_id');
	}

	/**
	 * Get Filters
	 *
	 * Get the record of the category filter records in the database.
	 *
	 * @param int $category_id primary key of the category record
	 *
	 * @return array<int, array<string, mixed>> filter records that have category ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/category');
	 *
	 * $results = $this->model_catalog_category->getFilters($category_id);
	 */
	public function getFilters(int $category_id): array {
		$implode = [];

		$query = $this->db->query("SELECT `filter_id` FROM `" . DB_PREFIX . "category_filter` WHERE `category_id` = '" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$implode[] = (int)$result['filter_id'];
		}

		$filter_group_data = [];

		if ($implode) {
			$filter_group_query = $this->db->query("SELECT DISTINCT `f`.`filter_group_id`, `fgd`.`name`, `fg`.`sort_order` FROM `" . DB_PREFIX . "filter` `f` LEFT JOIN `" . DB_PREFIX . "filter_group` `fg` ON (`f`.`filter_group_id` = `fg`.`filter_group_id`) LEFT JOIN `" . DB_PREFIX . "filter_group_description` `fgd` ON (`fg`.`filter_group_id` = `fgd`.`filter_group_id`) WHERE `f`.`filter_id` IN (" . implode(',', $implode) . ") AND `fgd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' GROUP BY `f`.`filter_group_id` ORDER BY `fg`.`sort_order`, LCASE(`fgd`.`name`)");

			// The filters of all groups with one query
			$filters = [];

			$filter_query = $this->db->query("SELECT `f`.`filter_group_id`, `f`.`filter_id`, `fd`.`name` FROM `" . DB_PREFIX . "filter` `f` LEFT JOIN `" . DB_PREFIX . "filter_description` `fd` ON (`f`.`filter_id` = `fd`.`filter_id`) WHERE `f`.`filter_id` IN (" . implode(',', $implode) . ") AND `fd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY `f`.`sort_order`, LCASE(`fd`.`name`)");

			foreach ($filter_query->rows as $filter) {
				$filters[$filter['filter_group_id']][] = ['filter_id' => $filter['filter_id'], 'name' => $filter['name']];
			}

			foreach ($filter_group_query->rows as $filter_group) {
				if (isset($filters[$filter_group['filter_group_id']])) {
					$filter_group_data[] = ['filter' => $filters[$filter_group['filter_group_id']]] + $filter_group;
				}
			}
		}

		return $filter_group_data;
	}

	/**
	 * Get Layout ID
	 *
	 * Get the record of the category layout record in the database.
	 *
	 * @param int $category_id primary key of the category record
	 *
	 * @return int layout record that has category ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/category');
	 *
	 * $layout_id = $this->model_catalog_category->getLayoutId($category_id);
	 */
	public function getLayoutId(int $category_id): int {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_to_layout` WHERE `category_id` = '" . (int)$category_id . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "'");

		if ($query->num_rows) {
			return (int)$query->row['layout_id'];
		} else {
			return 0;
		}
	}
}
