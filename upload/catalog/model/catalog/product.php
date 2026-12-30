<?php
namespace Fcommerce\Catalog\Model\Catalog;
/**
 * Class Product
 *
 * Can be called using $this->load->model('catalog/product');
 *
 * @package Fcommerce\Catalog\Model\Catalog
 */
class Product extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<string, string>
	 */
	protected array $statement = [];
	/**
	 * @var array<string, array<int, int>> products per category
	 */
	private array $totals = [];
	/**
	 * @var array<int, array<int, int>> the deepest category of a product, per store
	 */
	private array $main = [];
	/**
	 * @var array<string, array<int, array<string, mixed>>> a category with the ones above it, per language
	 */
	private array $trees = [];
	/**
	 * @var array<int, float>|null what the fixed values of all variants add to their price
	 */
	private ?array $fixed = null;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;

		// Storing some sub queries so that we are not typing them out multiple times.
		$this->statement['discount'] = "(SELECT (CASE WHEN `pd2`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`pd2`.`price` / 100))) WHEN `pd2`.`type` = 'S' THEN (`p`.`price` - `pd2`.`price`) ELSE `pd2`.`price` END) FROM `" . DB_PREFIX . "product_discount` `pd2` WHERE `pd2`.`product_id` = `p`.`product_id` AND `pd2`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `pd2`.`quantity` = '1' AND `pd2`.`special` = '0' AND ((`pd2`.`date_start` = '0000-00-00' OR `pd2`.`date_start` < NOW()) AND (`pd2`.`date_end` = '0000-00-00' OR `pd2`.`date_end` > NOW())) ORDER BY `pd2`.`priority` ASC, `pd2`.`price` ASC LIMIT 1) AS `discount`";
		$this->statement['special'] = "(SELECT (CASE WHEN `ps`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`ps`.`price` / 100))) WHEN `ps`.`type` = 'S' THEN (`p`.`price` - `ps`.`price`) ELSE `ps`.`price` END) FROM `" . DB_PREFIX . "product_discount` `ps` WHERE `ps`.`product_id` = `p`.`product_id` AND `ps`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `ps`.`quantity` = '1' AND `ps`.`special` = '1' AND ((`ps`.`date_start` = '0000-00-00' OR `ps`.`date_start` < NOW()) AND (`ps`.`date_end` = '0000-00-00' OR `ps`.`date_end` > NOW())) ORDER BY `ps`.`priority` ASC, `ps`.`price` ASC LIMIT 1) AS `special`";
		$this->statement['reward'] = "(SELECT `pr`.`points` FROM `" . DB_PREFIX . "product_reward` `pr` WHERE `pr`.`product_id` = `p`.`product_id` AND `pr`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "') AS `reward`";
		$this->statement['review'] = "(SELECT COUNT(*) FROM `" . DB_PREFIX . "review` `r` WHERE `r`.`product_id` = `p`.`product_id` AND `r`.`status` = '1' GROUP BY `r`.`product_id`) AS `reviews`";
	}

	/**
	 * What a customer pays for one, before tax: the sale price, the customer group's price, or the normal price
	 *
	 * @return string SQL
	 */
	protected function priceSql(): string {
		$special = substr($this->statement['special'], 0, (int)strrpos($this->statement['special'], ' AS '));
		$discount = substr($this->statement['discount'], 0, (int)strrpos($this->statement['discount'], ' AS '));

		$price = "COALESCE(" . $special . ", " . $discount . ", `p`.`price`)";

		$extras = $this->allFixed();

		return $extras ? $this->fixedSql($price, $extras) : $price;
	}

	/**
	 * The conditions of a product list that a visitor can choose: brands, price, stock and sale
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return string SQL that starts with AND, or an empty string
	 */
	protected function filterSql(array $data): string {
		$sql = '';

		if (!empty($data['filter_manufacturer_id'])) {
			$sql .= " AND `p`.`manufacturer_id` = '" . (int)$data['filter_manufacturer_id'] . "'";
		}

		if (!empty($data['filter_manufacturers'])) {
			$sql .= " AND `p`.`manufacturer_id` IN (" . implode(',', array_map('intval', (array)$data['filter_manufacturers'])) . ")";
		}

		if (!empty($data['filter_product_ids'])) {
			$sql .= " AND `p`.`product_id` IN (" . implode(',', array_map('intval', (array)$data['filter_product_ids'])) . ")";
		}

		if (!empty($data['filter_not_product_ids'])) {
			$sql .= " AND `p`.`product_id` NOT IN (" . implode(',', array_map('intval', (array)$data['filter_not_product_ids'])) . ")";
		}

		if (!empty($data['filter_stock'])) {
			$sql .= " AND `p`.`quantity` > '0'";
		}

		if (!empty($data['filter_special'])) {
			$sql .= " AND " . $this->saleSql();
		}

		$min = (float)($data['filter_price_min'] ?? 0);
		$max = (float)($data['filter_price_max'] ?? 0);

		if ($min > 0 || $max > 0) {
			$price = $this->displayPriceSql();

			// Shown prices are rounded: a product shown as 10.00 belongs to "up to 10"
			if ($min > 0) {
				$sql .= " AND " . $price . " >= '" . ($min - 0.005) . "'";
			}

			if ($max > 0) {
				$sql .= " AND " . $price . " < '" . ($max + 0.005) . "'";
			}
		}

		return $sql;
	}

	/**
	 * Is the product on sale? The same products that withPrices() shows with a crossed-out price.
	 *
	 * @return string SQL
	 */
	protected function saleSql(): string {
		$sql = "EXISTS " . substr($this->statement['special'], 0, (int)strrpos($this->statement['special'], ' AS '));

		if ($this->config->get('config_price_lowest')) {
			$sql .= " AND NOT " . \Fcommerce\System\Library\PriceHistory::notReducedSql((int)$this->config->get('config_customer_group_id'));
		}

		return "(" . $sql . ")";
	}

	/**
	 * The price as the shop shows it, in the shop's own currency: with tax when prices are shown with tax
	 *
	 * @return string SQL
	 */
	protected function displayPriceSql(): string {
		$price = $this->priceSql();

		if (!$this->config->get('config_tax')) {
			return $price;
		}

		$cases = '';

		foreach ($this->db->query("SELECT `tax_class_id` FROM `" . DB_PREFIX . "tax_class`")->rows as $row) {
			$fixed = $this->tax->calculate(0, (int)$row['tax_class_id'], true);
			$rate = $this->tax->calculate(1, (int)$row['tax_class_id'], true) - $fixed;

			if ($rate != 1.0 || $fixed != 0.0) {
				$cases .= " WHEN '" . (int)$row['tax_class_id'] . "' THEN " . $price . " * " . sprintf('%.6F', $rate) . " + " . sprintf('%.6F', $fixed);
			}
		}

		return $cases ? "(CASE `p`.`tax_class_id`" . $cases . " ELSE " . $price . " END)" : $price;
	}

	/**
	 * Adds the prices as numbers to product records: price_value, and special_value when it is on sale
	 *
	 * On sale, the price is the one to cross out: not higher than the lowest price of the 30 days before the sale. A product
	 * that already cost as little in those days is not on sale. price_lowest says that the price is that lowest one, and
	 * price_normal is what the product costs without the sale.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function withPrices(array $rows): array {
		foreach ($rows as $key => $row) {
			// A discount can make a product free
			$rows[$key]['price'] = (float)($row['discount'] ?? $row['price']);
			$rows[$key]['price_value'] = $rows[$key]['price'];
			$rows[$key]['price_normal'] = $rows[$key]['price'];
			$rows[$key]['price_lowest'] = false;
			$rows[$key]['special_value'] = (float)($row['special'] ?? 0);
		}

		if (!$this->config->get('config_price_lowest')) {
			return $this->withFixed($rows);
		}

		$sale = array_column(array_filter($rows, static fn (array $row): bool => $row['special_value'] > 0), 'special_value', 'product_id');

		if (!$sale) {
			return $this->withFixed($rows);
		}

		$lowest = (new \Fcommerce\System\Library\PriceHistory($this->registry))->lowest($sale, (int)$this->config->get('config_customer_group_id'));

		foreach ($rows as $key => $row) {
			if (isset($sale[$row['product_id']])) {
				$shown = \Fcommerce\System\Library\PriceHistory::compare($row['price'], $row['special_value'], $lowest[$row['product_id']] ?? null);

				$rows[$key]['price'] = $shown['price'];
				$rows[$key]['price_value'] = $shown['price'];
				$rows[$key]['price_lowest'] = $shown['lowest'];

				if ($shown['sale'] === null) {
					$rows[$key]['special'] = null;
					$rows[$key]['special_value'] = 0.0;
				}
			}
		}

		return $this->withFixed($rows);
	}

	/**
	 * A variant that is fixed to a value with a price of its own, such as Large for 5 more, costs that much more in the cart. It
	 * has to say so before.
	 *
	 * @param array<int, array<string, mixed>> $rows from withPrices()
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function withFixed(array $rows): array {
		$extras = $this->fixedPrices($rows);

		if (!$extras) {
			return $rows;
		}

		$prices = [];

		foreach ($this->db->query("SELECT `p`.`product_id`, " . $this->fixedSql($this->statement['discount'], $extras) . ", " . $this->fixedSql($this->statement['special'], $extras) . " FROM `" . DB_PREFIX . "product` `p` WHERE `p`.`product_id` IN (" . implode(',', array_keys($extras)) . ")")->rows as $row) {
			$prices[$row['product_id']] = $row;
		}

		foreach ($rows as $key => $row) {
			$fixed = $prices[$row['product_id']] ?? null;

			if (!$fixed) {
				continue;
			}

			// What the value adds to the normal price, and to the sale price: a percentage off is off both
			$normal = (float)($fixed['discount'] ?? $row['price_normal'] + $extras[$row['product_id']]) - $row['price_normal'];
			$special = $fixed['special'] === null ? $normal : (float)$fixed['special'] - ($row['special_value'] > 0 ? $row['special_value'] : $row['price']);

			$sale = $row['special_value'] > 0;

			// The price to cross out can be an older one, and nobody knows how it was reduced then: the smaller of the two never
			// crosses out too much. A sale that is not lower than before has no crossed-out price.
			$older = $sale && $row['price'] < $row['price_normal'] - 0.0001;

			$rows[$key]['price'] += ($fixed['special'] === null || ($sale && !$older)) ? $normal : $special;
			$rows[$key]['price_value'] = $rows[$key]['price'];
			$rows[$key]['price_normal'] += $normal;

			if ($sale) {
				$rows[$key]['special_value'] += $special;
				$rows[$key]['special'] = $rows[$key]['special_value'];
			}
		}

		return $rows;
	}

	/**
	 * What the fixed values of variants add to the price
	 *
	 * @param array<int, array<string, mixed>> $rows product records
	 *
	 * @return array<int, float> by product ID, without the ones that add nothing
	 */
	private function fixedPrices(array $rows): array {
		$fixed = [];

		foreach ($rows as $row) {
			if (empty($row['master_id']) || empty($row['variant']) || empty($row['override'])) {
				continue;
			}

			$variant = is_array($row['variant']) ? $row['variant'] : (array)json_decode($row['variant'], true);
			$override = is_array($row['override']) ? $row['override'] : (array)json_decode($row['override'], true);

			foreach (array_intersect_key($variant, array_filter((array)($override['variant'] ?? []))) as $product_option_id => $value) {
				foreach (array_unique(array_map('intval', array_filter((array)$value, 'is_scalar'))) as $product_option_value_id) {
					if ($product_option_value_id) {
						$fixed[(int)$row['product_id']][] = [(int)$row['master_id'], (int)$product_option_id, $product_option_value_id];
					}
				}
			}
		}

		if (!$fixed) {
			return [];
		}

		$values = [];

		foreach ($this->db->query("SELECT `pov`.`product_id`, `pov`.`product_option_id`, `pov`.`product_option_value_id`, IF(`pov`.`price_prefix` = '-', -`pov`.`price`, `pov`.`price`) AS `price` FROM `" . DB_PREFIX . "product_option_value` `pov` INNER JOIN `" . DB_PREFIX . "product_option` `po` ON (`po`.`product_option_id` = `pov`.`product_option_id`) INNER JOIN `" . DB_PREFIX . "option` `o` ON (`o`.`option_id` = `po`.`option_id`) WHERE `pov`.`product_option_value_id` IN (" . implode(',', array_unique(array_column(array_merge(...array_values($fixed)), 2))) . ") AND `pov`.`price` <> '0' AND `pov`.`price_prefix` IN ('+', '-') AND `o`.`type` IN ('select', 'radio', 'checkbox')")->rows as $row) {
			$values[$row['product_id']][$row['product_option_id']][$row['product_option_value_id']] = (float)$row['price'];
		}

		$extras = [];

		foreach ($fixed as $product_id => $list) {
			$extras[$product_id] = 0.0;

			foreach ($list as [$master_id, $product_option_id, $product_option_value_id]) {
				$extras[$product_id] += $values[$master_id][$product_option_id][$product_option_value_id] ?? 0.0;
			}
		}

		return array_filter($extras);
	}

	/**
	 * The same for every variant in the shop, for lists that are sorted or filtered by price
	 *
	 * @return array<int, float> by product ID
	 */
	private function allFixed(): array {
		if ($this->fixed === null) {
			$cached = $this->cache->get('product.fixed');

			if (!is_array($cached) || !isset($cached['extras'])) {
				$cached = ['extras' => $this->fixedPrices($this->db->query("SELECT `product_id`, `master_id`, `variant`, `override` FROM `" . DB_PREFIX . "product` WHERE `master_id` > '0' AND `override` LIKE '%\"variant\"%'")->rows)];

				$this->cache->set('product.fixed', $cached);
			}

			$this->fixed = $cached['extras'];
		}

		return $this->fixed;
	}

	/**
	 * A price sub query for variants with fixed values: each kind of discount as the cart takes it off
	 *
	 * @param string            $sql
	 * @param array<int, float> $extras by product ID
	 *
	 * @return string
	 */
	private function fixedSql(string $sql, array $extras): string {
		$product_ids = [];

		foreach ($extras as $product_id => $extra) {
			$product_ids[sprintf('%.4F', $extra)][] = (int)$product_id;
		}

		$cases = '';

		foreach ($product_ids as $extra => $ids) {
			$cases .= " WHEN `p`.`product_id` IN (" . implode(',', $ids) . ") THEN " . $extra;
		}

		$extra = "(CASE" . $cases . " ELSE 0 END)";

		return (string)preg_replace('/ ELSE (`\w+`\.`price`) END\)/', ' ELSE ($1 + ' . $extra . ') END)', str_replace("`p`.`price`", "(`p`.`price` + " . $extra . ")", $sql));
	}

	/**
	 * What the products of a list have in common: brands with their number of products, the lowest and highest price, and
	 * whether some are on sale or sold out
	 *
	 * @param array<string, mixed> $data the same filters as getProducts()
	 *
	 * @return array{total: int, price_min: float, price_max: float, special: int, stock: int, manufacturers: array<int, array<string, mixed>>}
	 */
	public function getFacets(array $data): array {
		$inner = str_replace("SELECT COUNT(DISTINCT `p`.`product_id`) AS `total`", "SELECT DISTINCT `p`.`product_id`, `p`.`manufacturer_id`, `p`.`quantity`, " . $this->displayPriceSql() . " AS `amount`, " . $this->saleSql() . " AS `sale`", $this->totalSql($data));

		$key = 'product.facet.' . md5($inner . date('Y-m-d'));

		$facets = $this->cache->get($key);

		if ($facets) {
			return $facets;
		}

		$row = $this->db->query("SELECT COUNT(*) AS `total`, MIN(`amount`) AS `price_min`, MAX(`amount`) AS `price_max`, SUM(`sale`) AS `special`, SUM(`quantity` > 0) AS `stock` FROM (" . $inner . ") `x`")->row;

		$facets = [
			'total'         => (int)$row['total'],
			'price_min'     => round((float)$row['price_min'], 2),
			'price_max'     => round((float)$row['price_max'], 2),
			'special'       => (int)$row['special'],
			'stock'         => (int)$row['stock'],
			'manufacturers' => $this->db->query("SELECT `m`.`manufacturer_id`, `m`.`name`, COUNT(*) AS `total` FROM (" . $inner . ") `x` INNER JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `x`.`manufacturer_id`) GROUP BY `m`.`manufacturer_id` ORDER BY `m`.`sort_order`, LCASE(`m`.`name`)")->rows
		];

		$this->cache->set($key, $facets);

		return $facets;
	}

	/**
	 * Get Filter Totals
	 *
	 * How many products of a list have each filter, with one query
	 *
	 * @param array<string, mixed> $data       the filters of getProducts()
	 * @param array<int, int>      $filter_ids the filters to count
	 *
	 * @return array<int, int> by filter ID, without the filters that no product has
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $totals = $this->model_catalog_product->getFilterTotals($filter_data, $filter_ids);
	 */
	public function getFilterTotals(array $data, array $filter_ids): array {
		if (!$filter_ids) {
			return [];
		}

		if ($this->hooked('getTotalProducts')) {
			$this->load->model('catalog/product');

			$totals = [];

			foreach ($filter_ids as $filter_id) {
				$totals[(int)$filter_id] = (int)$this->model_catalog_product->getTotalProducts(['filter_filter' => $filter_id] + $data);
			}

			return array_filter($totals);
		}

		$inner = str_replace("SELECT COUNT(DISTINCT `p`.`product_id`) AS `total`", "SELECT DISTINCT `p`.`product_id`", $this->totalSql($data));

		$key = 'product.total.filter.' . md5($inner . date('Y-m-d'));

		$totals = $this->cache->get($key);

		if (!isset($totals['total'])) {
			$totals = ['total' => array_column($this->db->query("SELECT `pf`.`filter_id`, COUNT(*) AS `total` FROM (" . $inner . ") `x` INNER JOIN `" . DB_PREFIX . "product_filter` `pf` ON (`pf`.`product_id` = `x`.`product_id`) GROUP BY `pf`.`filter_id`")->rows, 'total', 'filter_id')];

			$this->cache->set($key, $totals);
		}

		return array_intersect_key(array_map('intval', $totals['total']), array_flip($filter_ids));
	}

	/**
	 * Edit Product Quantity
	 *
	 * Edit product quantity record in the database.
	 *
	 * @param int $product_id primary key of the product record
	 * @param int $quantity
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $this->model_catalog_product->editQuantity($product_id, $quantity);
	 */
	public function editQuantity(int $product_id, int $quantity): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `quantity` = '" . (int)$quantity . "' WHERE `product_id` = '" . (int)$product_id . "'");
	}

	/**
	 * Get Product
	 *
	 * Get the record of the product record in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<string, mixed> product record that has product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_info = $this->model_catalog_product->getProduct($product_id);
	 */
	public function getProduct(int $product_id): array {
		$query = $this->db->query("SELECT DISTINCT *, `pd`.`name`, `p`.`image`, " . $this->statement['discount'] . ", " . $this->statement['special'] . ", " . $this->statement['reward'] . ", " . $this->statement['review'] . " FROM `" . DB_PREFIX . "product_to_store` `p2s` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW()) LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id`) WHERE `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `p2s`.`product_id` = '" . (int)$product_id . "' AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		if ($query->num_rows) {
			$product_data = $this->withPrices([$query->row])[0];

			$product_data['variant'] = $query->row['variant'] ? json_decode($query->row['variant'], true) : [];
			$product_data['override'] = $query->row['override'] ? json_decode($query->row['override'], true) : [];
			$product_data['rating'] = (float)$query->row['rating'];
			$product_data['reviews'] = (int)$query->row['reviews'] ? $query->row['reviews'] : 0;

			return $product_data;
		} else {
			return [];
		}
	}

	/**
	 * Get Products
	 *
	 * Get the record of the product records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return array<int, array<string, mixed>> product records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $products = $this->model_catalog_product->getProducts();
	 */
	public function getProducts(array $data = []): array {
		// First which products, then everything about just those: prices and reviews of the other pages are not worked out
		$sql = "SELECT `p`.`product_id`";

		if (!empty($data['filter_category_id'])) {
			$sql .= " FROM `" . DB_PREFIX . "category_to_store` `c2s`";

			if (!empty($data['filter_sub_category'])) {
				$sql .= " LEFT JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `c2s`.`category_id` AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "') LEFT JOIN `" . DB_PREFIX . "product_to_category` `p2c` ON (`p2c`.`category_id` = `cp`.`category_id`)";
			} else {
				$sql .= " LEFT JOIN `" . DB_PREFIX . "product_to_category` `p2c` ON (`p2c`.`category_id` = `c2s`.`category_id` AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "')";
			}

			$sql .= " INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p2c`.`product_id` AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "')";

			if (!empty($data['filter_filter'])) {
				$filters = explode(',', $data['filter_filter']);
				$prepared_filters = array_map(fn ($f) => (int)$f, $filters);
				$filtration_and = $this->config->get('config_product_filters') == 'and' ? 'HAVING COUNT(DISTINCT pf.filter_id) = ' . count($prepared_filters) : '';

				$sql .= " INNER JOIN (SELECT `pf`.`product_id` FROM `" . DB_PREFIX . "product_filter` `pf` WHERE `pf`.`filter_id` IN (" . implode(',', $prepared_filters) . ") GROUP BY pf.product_id {$filtration_and}) `f` ON `f`.`product_id` = `p2s`.`product_id` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `f`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW())";
			} else {
				$sql .= " LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW())";
			}
		} else {
			$sql .= " FROM `" . DB_PREFIX . "product_to_store` `p2s` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `p`.`date_available` <= NOW())";
		}

		if (!empty($data['filter_search'])) {
			$sql .= " LEFT JOIN `" . DB_PREFIX . "product_code` `pc` ON (`p`.`product_id` = `pc`.`product_id`)";
		}

		$sql .= " LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id`) WHERE `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'";

		if (!empty($data['filter_category_id'])) {
			if (!empty($data['filter_sub_category'])) {
				$sql .= " AND `cp`.`path_id` = '" . (int)$data['filter_category_id'] . "'";
			} else {
				$sql .= " AND `p2c`.`category_id` = '" . (int)$data['filter_category_id'] . "'";
			}
		}

		if (!empty($data['filter_search']) || !empty($data['filter_tag'])) {
			$sql .= " AND (";

			if (!empty($data['filter_search'])) {
				$implode = [];

				$words = explode(' ', trim(preg_replace('/\s+/', ' ', (string)$data['filter_search'])));
				$words = array_filter($words);

				foreach ($words as $word) {
					$implode[] = "`pd`.`name` LIKE '" . $this->db->escape('%' . $word . '%') . "'";
				}

				if ($implode) {
					if ($this->config->get('config_product_search') == 'and') {
						$sql .= " (" . implode(" AND ", $implode) . ")";
					} else {
						$sql .= " (" . implode(" OR ", $implode) . ")";
					}
				}

				if (!empty($data['filter_description'])) {
					$implode = [];

					foreach ($words as $word) {
						$implode[] = "`pd`.`description` LIKE '" . $this->db->escape('%' . $word . '%') . "'";
					}

					if ($implode) {
						if ($this->config->get('config_product_search') == 'and') {
							$sql .= " OR (" . implode(" AND ", $implode) . ")";
						} else {
							$sql .= " OR (" . implode(" OR ", $implode) . ")";
						}
					}
				}
			}

			if (!empty($data['filter_search']) && !empty($data['filter_tag'])) {
				$sql .= " OR ";
			}

			if (!empty($data['filter_tag'])) {
				$implode = [];

				$words = explode(' ', trim(preg_replace('/\s+/', ' ', (string)$data['filter_tag'])));
				$words = array_filter($words);

				foreach ($words as $word) {
					$implode[] = "`pd`.`tag` LIKE '" . $this->db->escape('%' . $word . '%') . "'";
				}

				if ($implode) {
					if ($this->config->get('config_product_search') == 'and') {
						$sql .= " (" . implode(" AND ", $implode) . ")";
					} else {
						$sql .= " (" . implode(" OR ", $implode) . ")";
					}
				}
			}

			if (!empty($data['filter_search'])) {
				$sql .= " OR LCASE(`p`.`model`) = '" . $this->db->escape(fc_strtolower((string)$data['filter_search'])) . "' OR pc.`value` LIKE '" . $this->db->escape((string)$data['filter_search'] . '%') . "'";
			}

			$sql .= ")";
		}

		$sql .= $this->filterSql($data);

		$sql .= " GROUP BY `p`.`product_id`";

		$sort_data = [
			'pd.name',
			'p.model',
			'p.quantity',
			'p.price',
			'rating',
			'p.sort_order',
			'p.date_added'
		];

		if (isset($data['sort']) && $data['sort'] == 'relevance' && !empty($data['filter_search'])) {
			// Names that start with the words first, then names that have them together
			$search = $this->db->escape(str_replace(['%', '_'], ['\\%', '\\_'], trim((string)$data['filter_search'])));

			$sql .= " ORDER BY (`p`.`quantity` > 0) DESC, (`pd`.`name` LIKE '" . $search . "%') DESC, (`pd`.`name` LIKE '%" . $search . "%') DESC, `p`.`sort_order`";
		} elseif (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'pd.name' || $data['sort'] == 'p.model') {
				$sql .= " ORDER BY LCASE(" . $data['sort'] . ")";
			} elseif ($data['sort'] == 'p.price') {
				$sql .= " ORDER BY " . $this->priceSql();
			} else {
				$sql .= " ORDER BY " . $data['sort'];
			}
		} else {
			$sql .= " ORDER BY `p`.`sort_order`";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC, LCASE(`pd`.`name`) DESC";
		} else {
			$sql .= " ASC, LCASE(`pd`.`name`) ASC";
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

		// The prices are those of the customer group, which the list itself does not always mention, and sales begin and end at midnight
		$key = md5($sql . implode($this->statement) . (int)$this->config->get('config_price_lowest') . date('Y-m-d'));

		$product_data = $this->cache->get('product.' . $key);

		if (!$product_data) {
			$product_data = array_values($this->rows(array_column($this->db->query($sql)->rows, 'product_id')));

			$this->cache->set('product.' . $key, $product_data);
		}

		$this->prefetch(array_column($product_data, 'product_id'));

		return $product_data;
	}

	/**
	 * Get Products By Ids
	 *
	 * The products that can be bought in this store, in the order that was asked for
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return array<int, array<string, mixed>> by product ID, each the same as from getProduct()
	 */
	public function getProductsByIds(array $product_ids): array {
		if ($this->hooked('getProduct')) {
			$this->load->model('catalog/product');

			$found = [];

			foreach (array_unique(array_map('intval', $product_ids)) as $product_id) {
				$product_info = $this->model_catalog_product->getProduct($product_id);

				if ($product_info) {
					$found[$product_id] = $product_info;
				}
			}

			return $found;
		}

		$found = $this->rows($product_ids);

		foreach ($found as &$product_info) {
			$product_info['variant'] = $product_info['variant'] ? json_decode($product_info['variant'], true) : [];
			$product_info['override'] = $product_info['override'] ? json_decode($product_info['override'], true) : [];
		}

		unset($product_info);

		return $found;
	}

	/**
	 * Hooked
	 *
	 * An extension that changes what a method answers must see every product, not a list of them: with an event, or with
	 * its own version of this model. The shop's own handler, which looks for such a version, listens to every model.
	 *
	 * @param string $method
	 *
	 * @return bool
	 */
	private function hooked(string $method): bool {
		if (static::class !== 'Fcommerce\Catalog\Model\Catalog\Product' || class_exists('Fcommerce\Catalog\Model\Extension\Fcmod\Catalog\Product')) {
			return true;
		}

		return $this->event->has('model/catalog/product.' . $method . '/before', 'event/modification.model') || $this->event->has('model/catalog/product.' . $method . '/after');
	}

	/**
	 * Rows
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return array<int, array<string, mixed>> by product ID, as a product list has them
	 */
	private function rows(array $product_ids): array {
		$found = [];

		foreach (array_chunk(array_unique(array_map('intval', $product_ids)), 500) as $chunk) {
			$query = $this->db->query("SELECT DISTINCT *, `pd`.`name`, `p`.`image`, " . $this->statement['discount'] . ", " . $this->statement['special'] . ", " . $this->statement['reward'] . ", " . $this->statement['review'] . " FROM `" . DB_PREFIX . "product_to_store` `p2s` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW()) INNER JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id`) WHERE `p2s`.`product_id` IN (" . implode(',', $chunk) . ") AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'");

			$rows = array_column($this->withPrices($query->rows), null, 'product_id');

			foreach ($chunk as $product_id) {
				if (isset($rows[$product_id])) {
					$found[$product_id] = $rows[$product_id];
				}
			}
		}

		$this->prefetch(array_keys($found));

		return $found;
	}

	/**
	 * Prefetch
	 *
	 * The addresses of a list of products with one query, and what their pictures show with another: every list needs both
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return void
	 */
	private function prefetch(array $product_ids): void {
		if ($product_ids && $this->registry->has('seo_url')) {
			$this->registry->get('seo_url')->prefetch('product_id', $product_ids);

			$this->load->model('design/seo_text');

			$this->model_design_seo_text->preload('product', $product_ids);
		}
	}

	/**
	 * Get Total Products
	 *
	 * Get the total number of total product records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return int total number of product records
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_total = $this->model_catalog_product->getTotalProducts();
	 */
	public function getTotalProducts(array $data = []): int {
		// How many products a category has: the menu asks this for every category, so they are counted together
		$filters = array_filter($data, static fn (mixed $value, string $key): bool => $value && str_starts_with($key, 'filter_') && $key != 'filter_sub_category', ARRAY_FILTER_USE_BOTH);

		if (array_keys($filters) == ['filter_category_id'] && $this->config->get('config_product_count')) {
			return $this->getCategoryTotals(!empty($data['filter_sub_category']))[(int)$data['filter_category_id']] ?? 0;
		}

		$sql = $this->totalSql($data);

		$key = 'product.total.' . md5($sql . date('Y-m-d'));

		$total = $this->cache->get($key);

		if (!isset($total['total'])) {
			$total = ['total' => (int)$this->db->query($sql)->row['total']];

			$this->cache->set($key, $total);
		}

		return (int)$total['total'];
	}

	/**
	 * Get Category Totals
	 *
	 * The number of products of every category, with one query
	 *
	 * @param bool $sub with the products of the categories below it
	 *
	 * @return array<int, int>
	 */
	public function getCategoryTotals(bool $sub = true): array {
		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');

		$key = 'product.count.' . $store_id . '.' . $language_id . '.' . (int)$sub;

		if (isset($this->totals[$key])) {
			return $this->totals[$key];
		}

		$totals = $this->cache->get($key);

		if (!is_array($totals) || !isset($totals['total'])) {
			if ($sub) {
				$sql = "SELECT `cp`.`path_id` AS `category_id`, COUNT(DISTINCT `p`.`product_id`) AS `total` FROM `" . DB_PREFIX . "category_path` `cp` INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `cp`.`category_id` AND `c2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "product_to_category` `p2c` ON (`p2c`.`category_id` = `cp`.`category_id`)";
			} else {
				$sql = "SELECT `p2c`.`category_id`, COUNT(DISTINCT `p`.`product_id`) AS `total` FROM `" . DB_PREFIX . "product_to_category` `p2c`";
			}

			$sql .= " INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p2c`.`product_id` AND `p2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW()) INNER JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id` AND `pd`.`language_id` = '" . $language_id . "') GROUP BY " . ($sub ? "`cp`.`path_id`" : "`p2c`.`category_id`");

			$totals = ['total' => array_column($this->db->query($sql)->rows, 'total', 'category_id')];

			$this->cache->set($key, $totals);
		}

		return $this->totals[$key] = array_map('intval', $totals['total']);
	}

	/**
	 * The query that counts the products of a list
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return string SQL
	 */
	protected function totalSql(array $data): string {
		$sql = "SELECT COUNT(DISTINCT `p`.`product_id`) AS `total`";

		if (!empty($data['filter_category_id'])) {
			$sql .= " FROM `" . DB_PREFIX . "category_to_store` `c2s`";

			if (!empty($data['filter_sub_category'])) {
				$sql .= " LEFT JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `c2s`.`category_id` AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "') LEFT JOIN `" . DB_PREFIX . "product_to_category` `p2c` ON (`p2c`.`category_id` = `cp`.`category_id`)";
			} else {
				$sql .= " LEFT JOIN `" . DB_PREFIX . "product_to_category` `p2c` ON (`p2c`.`category_id` = `c2s`.`category_id`)";
			}

			$sql .= " INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p2c`.`product_id` AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "')";

			if (!empty($data['filter_filter'])) {
				$filters = explode(',', $data['filter_filter']);
				$prepared_filters = array_map(fn ($f) => (int)$f, $filters);
				$filtration_and = $this->config->get('config_product_filters') == 'and' ? 'HAVING COUNT(DISTINCT pf.filter_id) = ' . count($prepared_filters) : '';

				$sql .= " INNER JOIN (SELECT `pf`.`product_id` FROM `" . DB_PREFIX . "product_filter` `pf` WHERE `pf`.`filter_id` IN (" . implode(',', $prepared_filters) . ") GROUP BY pf.product_id {$filtration_and}) `f` ON `f`.`product_id` = `p2s`.`product_id` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `f`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW())";
			} else {
				$sql .= " LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW() AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "')";
			}
		} else {
			$sql .= " FROM `" . DB_PREFIX . "product_to_store` `p2s` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `p2s`.`product_id` AND `p`.`status` = '1' AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `p`.`date_available` <= NOW())";
		}

		if (!empty($data['filter_search'])) {
			$sql .= " LEFT JOIN `" . DB_PREFIX . "product_code` `pc` ON (`p`.`product_id` = `pc`.`product_id`)";
		}

		$sql .= " LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id`) WHERE `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'";

		if (!empty($data['filter_category_id'])) {
			if (!empty($data['filter_sub_category'])) {
				$sql .= " AND `cp`.`path_id` = '" . (int)$data['filter_category_id'] . "'";
			} else {
				$sql .= " AND `p2c`.`category_id` = '" . (int)$data['filter_category_id'] . "'";
			}
		}

		if (!empty($data['filter_search']) || !empty($data['filter_tag'])) {
			$sql .= " AND (";

			if (!empty($data['filter_search'])) {
				$implode = [];

				$words = explode(' ', trim(preg_replace('/\s+/', ' ', (string)$data['filter_search'])));
				$words = array_filter($words);

				foreach ($words as $word) {
					$implode[] = "`pd`.`name` LIKE '" . $this->db->escape('%' . $word . '%') . "'";
				}

				if ($implode) {
					if ($this->config->get('config_product_search') == 'and') {
						$sql .= " (" . implode(" AND ", $implode) . ")";
					} else {
						$sql .= " (" . implode(" OR ", $implode) . ")";
					}
				}

				if (!empty($data['filter_description'])) {
					$implode = [];

					foreach ($words as $word) {
						$implode[] = "`pd`.`description` LIKE '" . $this->db->escape('%' . $word . '%') . "'";
					}

					if ($implode) {
						if ($this->config->get('config_product_search') == 'and') {
							$sql .= " OR (" . implode(" AND ", $implode) . ")";
						} else {
							$sql .= " OR (" . implode(" OR ", $implode) . ")";
						}
					}
				}
			}

			if (!empty($data['filter_search']) && !empty($data['filter_tag'])) {
				$sql .= " OR ";
			}

			if (!empty($data['filter_tag'])) {
				$implode = [];

				$words = explode(' ', trim(preg_replace('/\s+/', ' ', (string)$data['filter_tag'])));
				$words = array_filter($words);

				foreach ($words as $word) {
					$implode[] = "`pd`.`tag` LIKE '" . $this->db->escape('%' . $word . '%') . "'";
				}

				if ($implode) {
					if ($this->config->get('config_product_search') == 'and') {
						$sql .= " (" . implode(" AND ", $implode) . ")";
					} else {
						$sql .= " (" . implode(" OR ", $implode) . ")";
					}
				}
			}

			if (!empty($data['filter_search'])) {
				$sql .= " OR LCASE(`p`.`model`) = '" . $this->db->escape(fc_strtolower((string)$data['filter_search'])) . "' OR `pc`.`value` LIKE '" . $this->db->escape((string)$data['filter_search'] . '%') . "'";
			}

			$sql .= ")";
		}

		$sql .= $this->filterSql($data);

		return $sql;
	}

	/**
	 * Get Categories
	 *
	 * Get the record of the product category records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> category records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $categories = $this->model_catalog_product->getCategories($product_id);
	 */
	public function getCategories(int $product_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` = '" . (int)$product_id . "'");

		return $query->rows;
	}

	/**
	 * Get Categories By Category ID
	 *
	 * Get the record of the product categories by category records in the database.
	 *
	 * @param int $product_id  primary key of the product record
	 * @param int $category_id primary key of the category record
	 *
	 * @return array<string, mixed> category record that has product ID, category ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $categories = $this->model_catalog_product->getCategoriesByCategoryId($product_id, $category_id);
	 */
	public function getCategoriesByCategoryId(int $product_id, int $category_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` = '" . (int)$product_id . "' AND `category_id` = '" . (int)$category_id . "'");

		return $query->row;
	}

	/**
	 * Get Total Categories By Category ID
	 *
	 * Get the total number of total product categories by category records in the database.
	 *
	 * @param int $product_id  primary key of the product record
	 * @param int $category_id primary key of the category record
	 *
	 * @return int total number of product category records that have product ID, category ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $category_total = $this->model_catalog_product->getTotalCategoriesByCategoryId($product_id, $category_id);
	 */
	public function getTotalCategoriesByCategoryId(int $product_id, int $category_id): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` = '" . (int)$product_id . "' AND `category_id` = '" . (int)$category_id . "'");

		return (int)$query->row['total'];
	}

	/**
	 * Get Codes
	 *
	 * Get the record of the product code records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> code records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $codes = $this->model_catalog_product->getCodes($product_id);
	 */
	public function getCodes(int $product_id): array {
		$query = $this->db->query("SELECT `pc`.`code`, `pc`.`value`, `i`.`status` FROM `" . DB_PREFIX . "product_code` `pc` LEFT JOIN `" . DB_PREFIX . "identifier` `i` ON (`pc`.code = `i`.`code`) WHERE `product_id` = '" . (int)$product_id . "' AND `pc`.`value` != ''");

		return $query->rows;
	}

	/**
	 * Get Attributes
	 *
	 * Get the record of the product attribute records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> attribute records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $attribute_groups = $this->model_catalog_product->getAttributes($product_id);
	 */
	public function getAttributes(int $product_id): array {
		return $this->attributes([$product_id])[$product_id] ?? [];
	}

	/**
	 * Get Attributes By IDs
	 *
	 * The attributes of several products at once
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return array<int, array<int, array<string, mixed>>> by product ID, each the same as from getAttributes()
	 */
	public function getAttributesByIds(array $product_ids): array {
		if ($this->hooked('getAttributes')) {
			$this->load->model('catalog/product');

			$data = [];

			foreach (array_unique(array_map('intval', $product_ids)) as $product_id) {
				$data[$product_id] = $this->model_catalog_product->getAttributes($product_id);
			}

			return $data;
		}

		return $this->attributes($product_ids);
	}

	/**
	 * Attributes
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return array<int, array<int, array<string, mixed>>> by product ID
	 */
	private function attributes(array $product_ids): array {
		$data = [];

		$language_id = (int)$this->config->get('config_language_id');

		foreach (array_chunk(array_unique(array_map('intval', $product_ids)), 500) as $chunk) {
			$groups = $this->db->query("SELECT `pa`.`product_id`, `ag`.`attribute_group_id`, `agd`.`name` FROM `" . DB_PREFIX . "product_attribute` `pa` INNER JOIN `" . DB_PREFIX . "attribute` `a` ON (`pa`.`attribute_id` = `a`.`attribute_id`) INNER JOIN `" . DB_PREFIX . "attribute_group` `ag` ON (`a`.`attribute_group_id` = `ag`.`attribute_group_id`) INNER JOIN `" . DB_PREFIX . "attribute_group_description` `agd` ON (`ag`.`attribute_group_id` = `agd`.`attribute_group_id`) WHERE `pa`.`product_id` IN (" . implode(',', $chunk) . ") AND `agd`.`language_id` = '" . $language_id . "' GROUP BY `pa`.`product_id`, `ag`.`attribute_group_id` ORDER BY `ag`.`sort_order`, `agd`.`name`")->rows;

			if (!$groups) {
				continue;
			}

			$attributes = [];

			$query = $this->db->query("SELECT `pa`.`product_id`, `a`.`attribute_group_id`, `a`.`attribute_id`, `ad`.`name`, `pa`.`text` FROM `" . DB_PREFIX . "product_attribute` `pa` INNER JOIN `" . DB_PREFIX . "attribute` `a` ON (`pa`.`attribute_id` = `a`.`attribute_id`) INNER JOIN `" . DB_PREFIX . "attribute_description` `ad` ON (`a`.`attribute_id` = `ad`.`attribute_id`) WHERE `pa`.`product_id` IN (" . implode(',', $chunk) . ") AND `ad`.`language_id` = '" . $language_id . "' AND `pa`.`language_id` = '" . $language_id . "' ORDER BY `a`.`sort_order`, `ad`.`name`");

			foreach ($query->rows as $row) {
				$attributes[$row['product_id']][$row['attribute_group_id']][] = ['attribute_id' => $row['attribute_id'], 'name' => $row['name'], 'text' => $row['text']];
			}

			foreach ($groups as $group) {
				$data[(int)$group['product_id']][] = [
					'attribute'          => $attributes[$group['product_id']][$group['attribute_group_id']] ?? [],
					'attribute_group_id' => $group['attribute_group_id'],
					'name'               => $group['name']
				];
			}
		}

		return $data;
	}

	/**
	 * Edit Option Quantity
	 *
	 * Edit product option record in the database.
	 *
	 * @param int $product_id              primary key of the product record
	 * @param int $product_option_id       primary key of the product option record
	 * @param int $product_option_value_id primary key of the product option value record
	 * @param int $quantity
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $this->model_catalog_product->editOptionQuantity($product_id, $product_option_id, $product_option_value_id, $quantity);
	 */
	public function editOptionQuantity(int $product_id, int $product_option_id, int $product_option_value_id, int $quantity): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "product_option_value` SET `quantity` = '" . (int)$quantity . "' WHERE `product_id` = '" . (int)$product_id . "' AND `product_option_id` = '" . (int)$product_option_id . "' AND `product_option_value_id` = '" . (int)$product_option_value_id . "'");
	}

	/**
	 * Get Option
	 *
	 * Get the record of the product option record in the database.
	 *
	 * @param int $product_id        primary key of the product record
	 * @param int $product_option_id primary key of the product option record
	 *
	 * @return array<string, mixed> option record that has product ID, product option ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_option = $this->model_catalog_product->getOption($product_id, $product_option_id);
	 */
	public function getOption(int $product_id, int $product_option_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_option` `po` LEFT JOIN `" . DB_PREFIX . "option` `o` ON (`po`.`option_id` = `o`.`option_id`) LEFT JOIN `" . DB_PREFIX . "option_description` `od` ON (`o`.`option_id` = `od`.`option_id`) WHERE `po`.`product_id` = '" . (int)$product_id . "' AND `po`.`product_option_id` = '" . (int)$product_option_id . "' AND `od`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->row;
	}

	/**
	 * Get Options
	 *
	 * Get the record of the product option records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> option records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_options = $this->model_catalog_product->getOptions($product_id);
	 */
	public function getOptions(int $product_id): array {
		$product_option_data = [];

		$product_option_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_option` `po` LEFT JOIN `" . DB_PREFIX . "option` `o` ON (`po`.`option_id` = `o`.`option_id`) LEFT JOIN `" . DB_PREFIX . "option_description` `od` ON (`o`.`option_id` = `od`.`option_id`) WHERE `po`.`product_id` = '" . (int)$product_id . "' AND `od`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY `o`.`sort_order`");

		if (!$product_option_query->num_rows) {
			return [];
		}

		// The values of all options with one query
		$values = [];

		$product_option_value_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_option_value` `pov` LEFT JOIN `" . DB_PREFIX . "option_value` `ov` ON (`pov`.`option_value_id` = `ov`.`option_value_id`) LEFT JOIN `" . DB_PREFIX . "option_value_description` `ovd` ON (`ov`.`option_value_id` = `ovd`.`option_value_id`) WHERE `pov`.`product_id` = '" . (int)$product_id . "' AND `ovd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY `ov`.`sort_order`");

		foreach ($product_option_value_query->rows as $product_option_value) {
			$values[$product_option_value['product_option_id']][] = $product_option_value;
		}

		foreach ($product_option_query->rows as $product_option) {
			// Another version of this model may have its own idea of the values
			$product_option_data[] = $product_option + ['product_option_value' => static::class === 'Fcommerce\Catalog\Model\Catalog\Product' ? $values[$product_option['product_option_id']] ?? [] : $this->getOptionValues($product_id, (int)$product_option['product_option_id'])];
		}

		return $product_option_data;
	}

	/**
	 * Get Option Value
	 *
	 * Get the record of the product option value record in the database.
	 *
	 * @param int $product_id              primary key of the product record
	 * @param int $product_option_value_id primary key of the product option value record
	 *
	 * @return array<string, mixed> option value record that has product ID, product option value ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_option_value_info = $this->model_catalog_product->getOptionValue($product_id, $product_option_value_id);
	 */
	public function getOptionValue(int $product_id, int $product_option_value_id): array {
		$query = $this->db->query("SELECT `pov`.`option_value_id`, `ovd`.`name`, `pov`.`quantity`, `pov`.`subtract`, `pov`.`price`, `pov`.`price_prefix`, `pov`.`points`, `pov`.`points_prefix`, `pov`.`weight`, `pov`.`weight_prefix` FROM `" . DB_PREFIX . "product_option_value` `pov` LEFT JOIN `" . DB_PREFIX . "option_value` `ov` ON (`pov`.`option_value_id` = `ov`.`option_value_id`) LEFT JOIN `" . DB_PREFIX . "option_value_description` `ovd` ON (`ov`.`option_value_id` = `ovd`.`option_value_id`) WHERE `pov`.`product_id` = '" . (int)$product_id . "' AND `pov`.`product_option_value_id` = '" . (int)$product_option_value_id . "' AND `ovd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->row;
	}

	/**
	 * Get Option Values
	 *
	 * Get the record of the product option value records in the database.*
	 *
	 * @param int $product_id        primary key of the product record
	 * @param int $product_option_id primary key of the product option record
	 *
	 * @return array<string, mixed> option value records that have product ID, product option ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_option_values = $this->model_catalog_product->getOptionValues($product_id, $product_option_id);
	 */
	public function getOptionValues(int $product_id, int $product_option_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_option_value` `pov` LEFT JOIN `" . DB_PREFIX . "option_value` `ov` ON (`pov`.`option_value_id` = `ov`.`option_value_id`) LEFT JOIN `" . DB_PREFIX . "option_value_description` `ovd` ON (`ov`.`option_value_id` = `ovd`.`option_value_id`) WHERE `pov`.`product_id` = '" . (int)$product_id . "' AND `pov`.`product_option_id` = '" . (int)$product_option_id . "' AND `ovd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY `ov`.`sort_order`");

		return $query->rows;
	}

	/**
	 * Get Discounts
	 *
	 * Get the record of the product discount records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> discount records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $discounts = $this->model_catalog_product->getDiscounts($product_id);
	 */
	public function getDiscounts(int $product_id): array {
		$query = $this->db->query("SELECT `pd`.*, `pd`.`price` AS `percent`, (CASE WHEN `type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`pd`.`price` / 100))) WHEN `pd`.`type` = 'S' THEN (`p`.`price` - `pd`.`price`) ELSE `pd`.`price` END) AS `price` FROM `" . DB_PREFIX . "product_discount` `pd` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `pd`.`product_id`) WHERE `pd`.`product_id` = '" . (int)$product_id . "' AND `pd`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `pd`.`quantity` > '1' AND ((`pd`.`date_start` = '0000-00-00' OR `pd`.`date_start` < NOW()) AND (`pd`.`date_end` = '0000-00-00' OR `pd`.`date_end` > NOW())) ORDER BY `pd`.`quantity` ASC, `pd`.`priority` ASC, `pd`.`price` ASC");

		$extra = $query->num_rows ? $this->fixedPrices($this->db->query("SELECT `product_id`, `master_id`, `variant`, `override` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->rows)[$product_id] ?? 0.0 : 0.0;

		if ($extra) {
			foreach ($query->rows as $key => $row) {
				$query->rows[$key]['price'] = (float)$row['price'] + ($row['type'] == 'P' ? $extra * (1 - (float)$row['percent'] / 100) : $extra);
			}
		}

		return $query->rows;
	}

	/**
	 * Get Images
	 *
	 * Get the record of the product image records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> image records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $results = $this->model_catalog_product->getImages($product_id);
	 */
	public function getImages(int $product_id): array {
		$query = $this->db->query("SELECT `pi`.*, IFNULL(`pia`.`alt`, '') AS `alt` FROM `" . DB_PREFIX . "product_image` `pi` LEFT JOIN `" . DB_PREFIX . "product_image_alt` `pia` ON (`pia`.`product_id` = `pi`.`product_id` AND `pia`.`image` = `pi`.`image` AND `pia`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `pi`.`product_id` = '" . (int)$product_id . "' ORDER BY `pi`.`sort_order` ASC");

		return $query->rows;
	}

	/**
	 * Get Subscription
	 *
	 * Get the record of the product subscription record in the database.
	 *
	 * @param int $product_id           primary key of the product record
	 * @param int $subscription_plan_id primary key of the subscription plan record
	 *
	 * @return array<string, mixed> subscription record that has product ID, subscription plan ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $product_subscription_info = $this->model_catalog_product->getSubscription($product_id, $subscription_plan_id);
	 */
	public function getSubscription(int $product_id, int $subscription_plan_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_subscription` `ps` LEFT JOIN `" . DB_PREFIX . "subscription_plan` `sp` ON (`ps`.`subscription_plan_id` = `sp`.`subscription_plan_id`) WHERE `ps`.`product_id` = '" . (int)$product_id . "' AND `ps`.`subscription_plan_id` = '" . (int)$subscription_plan_id . "' AND `ps`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `sp`.`status` = '1'");

		return $query->row;
	}

	/**
	 * Get Subscriptions
	 *
	 * Get the record of the product subscription records in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> subscription records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $subscriptions = $this->model_catalog_product->getSubscriptions($product_id);
	 */
	public function getSubscriptions(int $product_id): array {
		if (!$this->feature->on('subscription')) {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_subscription` `ps` LEFT JOIN `" . DB_PREFIX . "subscription_plan` `sp` ON (`ps`.`subscription_plan_id` = `sp`.`subscription_plan_id`) LEFT JOIN `" . DB_PREFIX . "subscription_plan_description` `spd` ON (`sp`.`subscription_plan_id` = `spd`.`subscription_plan_id`) WHERE `ps`.`product_id` = '" . (int)$product_id . "' AND `ps`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `spd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `sp`.`status` = '1' ORDER BY `sp`.`sort_order` ASC");

		return $query->rows;
	}

	/**
	 * Has Subscriptions
	 *
	 * Whether a product is sold with a subscription plan only. Such a product is not for sale while subscriptions are switched
	 * off: its own price is often 0.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return bool
	 */
	public function hasSubscriptions(int $product_id): bool {
		return (bool)$this->db->query("SELECT `ps`.`product_id` FROM `" . DB_PREFIX . "product_subscription` `ps` INNER JOIN `" . DB_PREFIX . "subscription_plan` `sp` ON (`sp`.`subscription_plan_id` = `ps`.`subscription_plan_id`) WHERE `ps`.`product_id` = '" . (int)$product_id . "' AND `ps`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `sp`.`status` = '1' LIMIT 1")->num_rows;
	}

	/**
	 * Get Layout ID
	 *
	 * Get the record of the product layout record in the database.
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return int layout record that has product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $layout_id = $this->model_catalog_product->getLayoutId($product_id);
	 */
	public function getLayoutId(int $product_id): int {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_layout` WHERE `product_id` = '" . (int)$product_id . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "'");

		if ($query->num_rows) {
			return (int)$query->row['layout_id'];
		} else {
			return 0;
		}
	}

	/**
	 * Get Related
	 *
	 * Get the record of the product related record in the database.*
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array<string, mixed>> related records that have product ID
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $results = $this->model_catalog_product->getRelated($product_id);
	 */
	public function getRelated(int $product_id): array {
		$sql = "SELECT DISTINCT *, `pd`.`name` AS `name`, `p`.`image`, " . $this->statement['discount'] . ", " . $this->statement['special'] . ", " . $this->statement['reward'] . ", " . $this->statement['review'] . " FROM `" . DB_PREFIX . "product_related` `pr` LEFT JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `pr`.`related_id`) LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `pr`.`related_id` AND `p`.`status` = '1' AND `p`.`date_available` <= NOW()) LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id`) WHERE `pr`.`product_id` = '" . (int)$product_id . "' AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'";

		// The prices are those of the customer group, which the list itself does not always mention, and sales begin and end at midnight
		$key = md5($sql . implode($this->statement) . (int)$this->config->get('config_price_lowest') . date('Y-m-d'));

		$product_data = $this->cache->get('product.' . $key);

		if (!$product_data) {
			$query = $this->db->query($sql);

			$product_data = $this->withPrices($query->rows);

			$this->cache->set('product.' . $key, $product_data);
		}

		$this->prefetch(array_column($product_data, 'product_id'));

		return (array)$product_data;
	}

	/**
	 * Get Specials
	 *
	 * Get the record of the product special records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return array<int, array<string, mixed>> special records
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $results = $this->model_catalog_product->getSpecials();
	 */
	public function getSpecials(array $data = []): array {
		return $this->getProducts(['filter_special' => true] + $data);
	}

	/**
	 * Get Total Specials
	 *
	 * Get the total number of total product special records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return int total number of special records
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $special_total = $this->model_catalog_product->getTotalSpecials();
	 */
	public function getTotalSpecials(array $data = []): int {
		return $this->getTotalProducts(['filter_special' => true] + $data);
	}


	/**
	 * Add Report
	 *
	 * Create a new product report record in the database.
	 *
	 * @param int    $product_id primary key of the product record
	 * @param string $ip
	 * @param string $country
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('catalog/product');
	 *
	 * $this->model_catalog_product->addReport($product_id, $ip, $country);
	 */
	public function addReport(int $product_id, string $ip, string $country = ''): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "product_report` SET `product_id` = '" . (int)$product_id . "', `store_id` = '" . (int)$this->config->get('config_store_id') . "', `ip` = '" . $this->db->escape($ip) . "', `country` = '" . $this->db->escape($country) . "', `date_added` = NOW()");
	}

	/**
	 * Get Main Categories
	 *
	 * The categories above a product, from the top one down, by the deepest category it is in
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return array<int, array{category_id: int, name: string, path: string}>
	 */
	public function getMainCategories(int $product_id): array {
		$this->preloadMainCategories([$product_id]);

		$category_id = $this->main[(int)$this->config->get('config_store_id')][$product_id];

		if (!$category_id) {
			return [];
		}

		$key = (int)$this->config->get('config_language_id') . '-' . $category_id;

		if (!isset($this->trees[$key])) {
			$this->trees[$key] = [];

			$path = [];

			$results = $this->db->query("SELECT `cp`.`path_id`, `cd`.`name` FROM `" . DB_PREFIX . "category_path` `cp` INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cp`.`path_id` = `cd`.`category_id` AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `cp`.`category_id` = '" . $category_id . "' ORDER BY `cp`.`level` ASC")->rows;

			foreach ($results as $result) {
				$path[] = (int)$result['path_id'];

				$this->trees[$key][] = [
					'category_id' => (int)$result['path_id'],
					'name'        => $result['name'],
					'path'        => implode('_', $path)
				];
			}
		}

		return $this->trees[$key];
	}

	/**
	 * Preload Main Categories
	 *
	 * Finds the deepest category of many products with one query, for lists that call getMainCategories() for each
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return void
	 */
	public function preloadMainCategories(array $product_ids): void {
		$store_id = (int)$this->config->get('config_store_id');

		$product_ids = array_filter(array_unique(array_map('intval', $product_ids)), fn (int $product_id): bool => !isset($this->main[$store_id][$product_id]));

		foreach (array_chunk($product_ids, 500) as $chunk) {
			foreach ($chunk as $product_id) {
				$this->main[$store_id][$product_id] = 0;
			}

			$query = $this->db->query("SELECT `p2c`.`product_id`, `cp`.`category_id`, MAX(`cp`.`level`) AS `depth` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category` `c` ON (`p2c`.`category_id` = `c`.`category_id` AND `c`.`status` = '1') INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c`.`category_id` = `c2s`.`category_id` AND `c2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`c`.`category_id` = `cp`.`category_id`) WHERE `p2c`.`product_id` IN (" . implode(',', $chunk) . ") GROUP BY `p2c`.`product_id`, `cp`.`category_id` ORDER BY `depth` DESC, `cp`.`category_id` ASC");

			foreach ($query->rows as $row) {
				$this->main[$store_id][(int)$row['product_id']] = $this->main[$store_id][(int)$row['product_id']] ?: (int)$row['category_id'];
			}
		}
	}

	/**
	 * Get Variants
	 *
	 * @param int $master_id primary key of the product the variants belong to
	 *
	 * @return array<int, int>
	 */
	public function getVariants(int $master_id): array {
		$query = $this->db->query("SELECT `p`.`product_id` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p`.`product_id` = `p2s`.`product_id` AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "') WHERE `p`.`master_id` = '" . (int)$master_id . "' AND `p`.`master_id` != '0' AND `p`.`status` = '1' AND `p`.`date_available` <= NOW() ORDER BY `p`.`sort_order`, `p`.`product_id`");

		return array_map('intval', array_column($query->rows, 'product_id'));
	}

	/**
	 * Get Special Date End
	 *
	 * @param int $product_id primary key of the product record
	 *
	 * @return string the last day of the offer price that applies now, empty when it has none
	 */
	public function getSpecialDateEnd(int $product_id): string {
		$query = $this->db->query("SELECT `date_end` FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` = '" . (int)$product_id . "' AND `customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `quantity` = '1' AND `special` = '1' AND (`date_start` = '0000-00-00' OR `date_start` < NOW()) AND (`date_end` = '0000-00-00' OR `date_end` > NOW()) ORDER BY `priority` ASC, `price` ASC LIMIT 1");

		return !empty($query->row['date_end']) && !str_starts_with($query->row['date_end'], '0000') ? date('Y-m-d', strtotime($query->row['date_end'])) : '';
	}
}
