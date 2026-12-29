<?php
namespace Fcommerce\Catalog\Model\Design;
/**
 * Class Sitemap
 *
 * Every page that search engines may keep, for sitemap.xml and llms.txt
 *
 * Can be called using $this->load->model('design/sitemap');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class Sitemap extends \Fcommerce\System\Engine\Model {
	private const ROUTES = [
		'product'      => ['product/product', 'product_id'],
		'category'     => ['product/category', 'path'],
		'manufacturer' => ['product/manufacturer.info', 'manufacturer_id'],
		'information'  => ['information/information', 'information_id'],
		'article'      => ['cms/blog.info', 'article_id']
	];

	/**
	 * Get Routes
	 *
	 * Pages without an id
	 *
	 * @return array<int, string>
	 */
	public function getRoutes(): array {
		$routes = ['common/home', 'product/special', 'product/manufacturer', 'cms/blog', 'information/contact'];

		// Not empty lists
		if (!$this->getTotal('article')['total']) {
			unset($routes[3]);
		}

		if (!$this->getTotal('manufacturer')['total']) {
			unset($routes[2]);
		}

		$hidden = array_column($this->db->query("SELECT `value` FROM `" . DB_PREFIX . "seo_page` WHERE `key` = 'route' AND `noindex` = '1'")->rows, 'value');

		return array_values(array_filter(array_diff($routes, $hidden), fn (string $route): bool => !$this->feature->blocks($route)));
	}

	/**
	 * Get Total
	 *
	 * @param string $type
	 *
	 * @return array{total: int, modified: string}
	 */
	public function getTotal(string $type): array {
		if ($this->feature->blocks(self::ROUTES[$type][0])) {
			return ['total' => 0, 'modified' => ''];
		}

		$modified = in_array($type, ['product', 'article']) ? "MAX(`t`.`date_modified`)" : "''";

		$query = $this->db->query("SELECT COUNT(*) AS `total`, " . $modified . " AS `modified` " . $this->from($type));

		return ['total' => (int)$query->row['total'], 'modified' => (string)$query->row['modified']];
	}

	/**
	 * Get Items
	 *
	 * @param string $type
	 * @param int    $start
	 * @param int    $limit
	 * @param bool   $images
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getItems(string $type, int $start, int $limit, bool $images = true): array {
		if (!isset(self::ROUTES[$type]) || $this->feature->blocks(self::ROUTES[$type][0])) {
			return [];
		}

		[$route, $key] = self::ROUTES[$type];

		$id = "`t`.`" . $type . "_id`";
		$name = $type == 'manufacturer' ? "`t`.`name`" : "(SELECT `d`.`" . ($type == 'information' ? 'title' : 'name') . "` FROM `" . DB_PREFIX . $type . "_description` `d` WHERE `d`.`" . $type . "_id` = " . $id . " AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')";
		$image = $type == 'article' ? "(SELECT `d`.`image` FROM `" . DB_PREFIX . "article_description` `d` WHERE `d`.`article_id` = `t`.`article_id` AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')" : ($type == 'information' ? "''" : "`t`.`image`");
		$modified = in_array($type, ['product', 'article']) ? "`t`.`date_modified`" : "''";

		$results = $this->db->query("SELECT " . $id . " AS `id`, " . $name . " AS `name`, " . $image . " AS `image`, " . $modified . " AS `modified` " . $this->from($type) . " ORDER BY " . $id . " ASC LIMIT " . (int)$start . "," . (int)$limit)->rows;

		if (!$results) {
			return [];
		}

		$paths = [];
		$pictures = [];
		$ids = implode(',', array_map('intval', array_column($results, 'id')));

		if ($type == 'category') {
			foreach ($this->db->query("SELECT `category_id`, GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` IN (" . $ids . ") GROUP BY `category_id`")->rows as $row) {
				$paths[$row['category_id']] = $row['path'];
			}
		}

		if ($type == 'product' && $images) {
			foreach ($this->db->query("SELECT `product_id`, `image` FROM `" . DB_PREFIX . "product_image` WHERE `product_id` IN (" . $ids . ") ORDER BY `sort_order`")->rows as $row) {
				$pictures[$row['product_id']][] = $row['image'];
			}
		}

		$items = [];

		foreach ($results as $result) {
			$value = $type == 'category' ? ($paths[$result['id']] ?? $result['id']) : $result['id'];

			$items[] = [
				'id'       => (int)$result['id'],
				'name'     => (string)$result['name'],
				'route'    => $route,
				'args'     => '&' . $key . '=' . $value,
				'modified' => (string)$result['modified'],
				'images'   => $images ? array_values(array_unique(array_filter(array_merge([(string)$result['image']], $pictures[$result['id']] ?? [])))) : []
			];
		}

		return $items;
	}

	/**
	 * Has Products
	 *
	 * Whether this store shows a product in the category or in one below it
	 *
	 * @param int $category_id
	 *
	 * @return bool
	 */
	public function hasProducts(int $category_id): bool {
		return (bool)$this->db->query($this->filled() . " WHERE `cp`.`path_id` = '" . (int)$category_id . "' LIMIT 1")->num_rows;
	}

	/**
	 * The categories with products of this store, their own or those of a category below them
	 *
	 * @return string
	 */
	private function filled(): string {
		$store_id = (int)$this->config->get('config_store_id');

		return "SELECT `cp`.`path_id` FROM `" . DB_PREFIX . "category_path` `cp` INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `cp`.`category_id` AND `c2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "product_to_category` `p2c` ON (`p2c`.`category_id` = `cp`.`category_id`) INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p2c`.`product_id` AND `p2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW())";
	}

	/**
	 * The pages of one kind that this store shows, without those marked "noindex" and without empty categories
	 *
	 * @param string $type
	 *
	 * @return string
	 */
	private function from(string $type): string {
		[, $key] = self::ROUTES[$type];

		$id = "`t`.`" . $type . "_id`";
		$sql = "FROM `" . DB_PREFIX . $type . "` `t` INNER JOIN `" . DB_PREFIX . $type . "_to_store` `s` ON (`s`.`" . $type . "_id` = " . $id . " AND `s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "')";

		if ($type == 'category') {
			$value = "(SELECT GROUP_CONCAT(`cp`.`path_id` ORDER BY `cp`.`level` SEPARATOR '_') FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = " . $id . ")";
		} else {
			$value = $id;
		}

		$sql .= " WHERE NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "seo_page` `sp` WHERE `sp`.`key` = '" . $key . "' AND `sp`.`noindex` = '1' AND `sp`.`value` = CONVERT(" . $value . ", CHAR) COLLATE utf8mb4_unicode_ci)";

		if ($type != 'manufacturer') {
			$sql .= " AND `t`.`status` = '1'";
		}

		if ($type == 'category' && $this->config->get('seo_noindex_empty')) {
			$sql .= " AND `t`.`category_id` IN (" . $this->filled() . ")";
		}

		if ($type == 'product') {
			$sql .= " AND `t`.`date_available` <= NOW()";
		}

		return $sql;
	}
}
