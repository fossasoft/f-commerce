<?php
namespace Fcommerce\Catalog\Model\Design;

use Fcommerce\System\Library\Builder\Blocks;
use Fcommerce\System\Library\Builder\Document;
use Fcommerce\System\Library\Builder\Preview;

/**
 * Class Builder
 *
 * Pages made in Design > Page Builder
 *
 * Can be called using $this->load->model('design/builder');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class Builder extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $pages = [];
	/**
	 * @var ?Blocks
	 */
	private ?Blocks $blocks = null;
	/**
	 * @var ?int the page that may be previewed in this request
	 */
	private ?int $preview = null;
	/**
	 * @var array<string, int> the template of each product that was asked for
	 */
	private array $templates = [];

	/**
	 * Get Blocks
	 *
	 * @return Blocks the blocks of f-commerce and of the installed extensions
	 */
	public function getBlocks(): Blocks {
		if ($this->blocks === null) {
			$query = $this->db->query("SELECT DISTINCT `extension`, '1' AS `known` FROM `" . DB_PREFIX . "extension` UNION ALL SELECT `code`, '0' FROM `" . DB_PREFIX . "extension_install` WHERE `status` = '1' AND `code` NOT IN (SELECT `extension` FROM `" . DB_PREFIX . "extension`)");

			// A package can have nothing but blocks. The shop does not know its folders yet, because nothing of it is installed in Extensions.
			foreach ($query->rows as $row) {
				if (!$row['known'] && preg_match('/^[a-z0-9_]+$/', $row['extension']) && is_dir(DIR_EXTENSION . $row['extension'] . '/builder/')) {
					$folder = DIR_EXTENSION . $row['extension'];
					$namespace = str_replace('_', '', ucwords($row['extension'], '_'));

					$this->autoloader->register('Fcommerce\Catalog\Controller\Extension\\' . $namespace, $folder . '/catalog/controller/');
					$this->autoloader->register('Fcommerce\Catalog\Model\Extension\\' . $namespace, $folder . '/catalog/model/');
					$this->autoloader->register('Fcommerce\System\Library\Extension\\' . $namespace, $folder . '/system/library/');
					$this->template->addPath('extension/' . $row['extension'], $folder . '/catalog/view/template/');
					$this->language->addPath('extension/' . $row['extension'], $folder . '/catalog/language/');
				}
			}

			$this->blocks = new Blocks(array_column($query->rows, 'extension'));
		}

		return $this->blocks;
	}

	/**
	 * Get Preview
	 *
	 * @return int the page that a member of staff looks at before it is published, or 0
	 */
	public function getPreview(): int {
		if ($this->preview === null) {
			$this->preview = isset($this->request->get['builder']) ? Preview::open($this->registry) : 0;

			// Another store is previewed at this address, where the login is: its files come from here too
			if ($this->preview && !empty($this->request->get['store_id'])) {
				$this->config->set('config_url', HTTP_SERVER);
			}
		}

		return $this->preview;
	}

	/**
	 * Get Page
	 *
	 * @param string $kind      home, information, or product for a template
	 * @param int    $target_id the information page or the template
	 *
	 * @return array<string, mixed> the page with its document, or nothing when the shop shows this page without the builder
	 *
	 * @example
	 *
	 * $this->load->model('design/builder');
	 *
	 * $page = $this->model_design_builder->getPage('information', $information_id);
	 */
	public function getPage(string $kind, int $target_id = 0): array {
		if (!$this->feature->on('page_builder')) {
			return [];
		}

		$store_id = $kind === 'home' ? (int)$this->config->get('config_store_id') : 0;

		$key = $kind . '-' . $target_id . '-' . $store_id;

		if (!isset($this->pages[$key])) {
			$this->pages[$key] = [];

			$where = "`bp`.`kind` = '" . $this->db->escape($kind) . "' AND `bp`.`target_id` = '" . $target_id . "' AND `bp`.`store_id` = '" . $store_id . "'";

			$row = $this->getPreview() ? $this->db->query("SELECT `bp`.`page_id`, `bp`.`landing`, `bp`.`draft` AS `document` FROM `" . DB_PREFIX . "builder_page` `bp` WHERE `bp`.`page_id` = '" . $this->getPreview() . "' AND " . $where)->row : [];

			if ($row) {
				$row['preview'] = true;
			} else {
				$find = fn (): array => $this->db->query("SELECT `bp`.`page_id`, `bp`.`landing`, `bp`.`status`, (`bp`.`scheduled_id` > 0 AND `bp`.`date_publish` <= NOW()) AS `due`, `br`.`document` FROM `" . DB_PREFIX . "builder_page` `bp` LEFT JOIN `" . DB_PREFIX . "builder_revision` `br` ON (`br`.`revision_id` = IF(`bp`.`scheduled_id` > 0 AND `bp`.`date_publish` <= NOW(), `bp`.`scheduled_id`, `bp`.`published_id`)) WHERE " . $where . " AND (`bp`.`status` = '1' OR `bp`.`scheduled_id` > 0)")->row;

				$row = $find();

				// Somebody was faster: another visitor, or an editor who took the date away
				if ($row && $row['due'] && $row['document'] !== null && !$this->publishDue((int)$row['page_id'])) {
					$row = $find();
				}

				if (!$row || $row['document'] === null) {
					return [];
				}

				if (!$row['due'] && !$row['status']) {
					// It only has a date, and that is still to come
					return [];
				}

				$row['preview'] = false;
			}

			$document = Document::decode((string)$row['document']);

			if ($document === null) {
				$this->log->write('Page Builder: page ' . (int)$row['page_id'] . ' could not be read. The shop shows the page without the builder.');

				return [];
			}

			$this->pages[$key] = [
				'page_id'  => (int)$row['page_id'],
				'landing'  => (bool)$row['landing'],
				'preview'  => $row['preview'],
				'edit'     => $row['preview'] && !empty($this->request->get['edit']),
				'document' => $document
			];
		}

		return $this->pages[$key];
	}

	/**
	 * Get Template
	 *
	 * The page for a product. The nearest one wins: made for this product, for its category, for one above it, for all
	 * products. When two are as near as each other, the one for this store alone comes before the one for all stores, and
	 * then the one that visitors got last.
	 *
	 * @param string               $type         product
	 * @param array<string, mixed> $product_info from the model catalog/product
	 *
	 * @return array<string, mixed> as getPage(), or nothing when the shop shows its own product page
	 *
	 * @example
	 *
	 * $this->load->model('design/builder');
	 *
	 * $page = $this->model_design_builder->getTemplate('product', $product_info);
	 */
	public function getTemplate(string $type, array $product_info): array {
		if (!$this->feature->on('product_page')) {
			return [];
		}

		$key = $type . '-' . (int)$product_info['product_id'] . '-' . (int)$this->config->get('config_store_id');

		if (!isset($this->templates[$key])) {
			// The editor shows the page that is open in it, with any product
			$page = $this->getPreview() ? $this->db->query("SELECT `target_id` FROM `" . DB_PREFIX . "builder_page` WHERE `page_id` = '" . $this->getPreview() . "' AND `kind` = '" . $this->db->escape($type) . "'")->row : [];

			$this->templates[$key] = $page ? (int)$page['target_id'] : $this->findTemplate($type, (int)$product_info['product_id'], (int)$product_info['master_id']);
		}

		return $this->templates[$key] ? $this->getPage($type, $this->templates[$key]) : [];
	}

	/**
	 * @param string $type
	 * @param int    $product_id
	 * @param int    $master_id
	 *
	 * @return int template ID, or 0
	 */
	private function findTemplate(string $type, int $product_id, int $master_id): int {
		$store_id = (int)$this->config->get('config_store_id');

		// All that could be for this product, the one that comes first at the same distance on top
		$rows = $this->db->query("SELECT `ba`.`scope`, `ba`.`target_id`, `ba`.`template_id` FROM `" . DB_PREFIX . "builder_assignment` `ba` INNER JOIN `" . DB_PREFIX . "builder_template` `bt` ON (`bt`.`template_id` = `ba`.`template_id`) INNER JOIN `" . DB_PREFIX . "builder_page` `bp` ON (`bp`.`kind` = `bt`.`type` AND `bp`.`target_id` = `bt`.`template_id` AND `bp`.`store_id` = '0') WHERE `bt`.`type` = '" . $this->db->escape($type) . "' AND `bt`.`store_id` IN (-1, " . $store_id . ") AND (`ba`.`scope` = 'all' OR (`ba`.`scope` = 'product' AND `ba`.`target_id` IN (" . $product_id . ", " . $master_id . ")) OR (`ba`.`scope` = 'category' AND `ba`.`target_id` IN (SELECT `cp`.`path_id` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `p2c`.`product_id` = '" . $product_id . "'))) AND (`bp`.`status` = '1' OR (`bp`.`scheduled_id` > '0' AND `bp`.`date_publish` <= NOW())) ORDER BY `bt`.`store_id` DESC, IF(`bp`.`status` = '1', `bt`.`date_live`, `bp`.`date_publish`) DESC, `bt`.`template_id` DESC")->rows;

		$first = static function (string $scope, array $target_ids) use ($rows): int {
			foreach ($rows as $row) {
				if ($row['scope'] === $scope && in_array((int)$row['target_id'], $target_ids, true)) {
					return (int)$row['template_id'];
				}
			}

			return 0;
		};

		// A variant looks like its main product, unless it has a page of its own
		foreach (array_filter([$product_id, $master_id]) as $id) {
			if ($template_id = $first('product', [$id])) {
				return $template_id;
			}
		}

		if (in_array('category', array_column($rows, 'scope'), true)) {
			$this->load->model('catalog/product');

			// The way that the page shows above the name of the product, from its end
			foreach (array_reverse($this->model_catalog_product->getMainCategories($product_id)) as $category) {
				if ($template_id = $first('category', [(int)$category['category_id']])) {
					return $template_id;
				}
			}

			// Then the other categories it is in, and what is above them
			$near = [];

			foreach ($this->db->query("SELECT `cp`.`path_id`, MIN(`own`.`level` - `cp`.`level`) AS `distance` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category` `c` ON (`c`.`category_id` = `p2c`.`category_id` AND `c`.`status` = '1') INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `c`.`category_id` AND `c2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "category_path` `own` ON (`own`.`category_id` = `c`.`category_id` AND `own`.`path_id` = `c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `c`.`category_id`) WHERE `p2c`.`product_id` = '" . $product_id . "' GROUP BY `cp`.`path_id` ORDER BY `distance`")->rows as $row) {
				$near[(int)$row['distance']][] = (int)$row['path_id'];
			}

			foreach ($near as $category_ids) {
				if ($template_id = $first('category', $category_ids)) {
					return $template_id;
				}
			}
		}

		return $first('all', [0]);
	}

	/**
	 * Get Values
	 *
	 * What {name} and the like stand for in the texts of a product page
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return array<string, string> as HTML
	 */
	public function getValues(array $product_info): array {
		$this->load->model('catalog/product');
		$this->load->model('catalog/manufacturer');
		$this->load->model('localisation/stock_status');

		$categories = $this->model_catalog_product->getMainCategories((int)$product_info['product_id']);
		$price = '';

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$price = $this->currency->format($this->tax->calculate((float)$product_info['special'] ?: $product_info['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		}

		return [
			'name'     => (string)$product_info['name'],
			'brand'    => (string)($this->model_catalog_manufacturer->getManufacturer((int)$product_info['manufacturer_id'])['name'] ?? ''),
			'model'    => (string)$product_info['model'],
			'category' => (string)(end($categories)['name'] ?? ''),
			'price'    => $price,
			'reviews'  => (string)(int)$product_info['reviews'],
			'stock'    => (string)$this->model_localisation_stock_status->getAvailability($product_info)['name']
		];
	}

	/**
	 * Get Product Text
	 *
	 * The words of the page of a product for search engines
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return string its description, or the text of the builder's page with the description in it, as the database would have it
	 */
	public function getProductText(array $product_info): string {
		$page = $this->getTemplate('product', $product_info);

		if (!$page) {
			return (string)$product_info['description'];
		}

		$text = Document::text($page['document'], $this->getBlocks(), (string)$this->config->get('config_language'), (string)$this->config->get('config_language_catalog'), html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8'));

		return htmlspecialchars(Document::fill($text, $this->getValues($product_info)), ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Publish Due
	 *
	 * Pages whose date has come. A visitor who asks for such a page does this, and the hourly task does it for the rest.
	 *
	 * @param int $page_id 0 for all pages
	 *
	 * @return int how many
	 */
	public function publishDue(int $page_id = 0): int {
		$total = 0;

		foreach ($this->db->query("SELECT `page_id`, `kind`, `target_id`, `landing`, `status`, `scheduled_id`, `date_publish` FROM `" . DB_PREFIX . "builder_page` WHERE `scheduled_id` > '0' AND `date_publish` <= NOW()" . ($page_id ? " AND `page_id` = '" . $page_id . "'" : ""))->rows as $row) {
			// Both or none, and only when nobody took the date away in the meantime
			$this->db->query("START TRANSACTION");

			$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `published_id` = `scheduled_id`, `scheduled_id` = '0', `date_publish` = NULL, `status` = '1' WHERE `page_id` = '" . (int)$row['page_id'] . "' AND `scheduled_id` = '" . (int)$row['scheduled_id'] . "' AND `date_publish` <= NOW()");

			if ($this->db->countAffected()) {
				if ($row['kind'] === 'information' && $row['landing']) {
					$this->db->query("UPDATE `" . DB_PREFIX . "information` SET `status` = '1' WHERE `information_id` = '" . (int)$row['target_id'] . "'");
				}

				if ($row['kind'] === 'product' && !$row['status']) {
					$this->db->query("UPDATE `" . DB_PREFIX . "builder_template` SET `date_live` = '" . $this->db->escape($row['date_publish']) . "' WHERE `template_id` = '" . (int)$row['target_id'] . "'");
				}

				$total++;
			}

			$this->db->query("COMMIT");
		}

		if ($total) {
			$this->cache->delete('information');
		}

		return $total;
	}

	/**
	 * Get Draft Information
	 *
	 * An information page for the preview, whether it is switched on or not
	 *
	 * @param int $information_id
	 *
	 * @return array<string, mixed>
	 */
	public function getDraftInformation(int $information_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "information` `i` INNER JOIN `" . DB_PREFIX . "information_description` `id` ON (`id`.`information_id` = `i`.`information_id`) WHERE `i`.`information_id` = '" . $information_id . "' AND `id`.`language_id` = '" . (int)$this->config->get('config_language_id') . "'")->row;
	}

	/**
	 * Get Text
	 *
	 * The words of a page for search engines and assistants
	 *
	 * @param string $kind
	 * @param int    $target_id
	 * @param string $content the text the page has without the builder, as the database has it
	 *
	 * @return string that text, or the text of the builder's page, as the database would have it
	 */
	public function getText(string $kind, int $target_id = 0, string $content = ''): string {
		$page = $this->getPage($kind, $target_id);

		if (!$page) {
			return $content;
		}

		return htmlspecialchars(Document::text($page['document'], $this->getBlocks(), (string)$this->config->get('config_language'), (string)$this->config->get('config_language_catalog'), html_entity_decode($content, ENT_QUOTES, 'UTF-8')), ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Get Best Sellers
	 *
	 * @return array<int, int> products of the last 180 days, the one sold most first
	 */
	public function getBestSellers(): array {
		$key = 'product.builder.bestseller.' . (int)$this->config->get('config_store_id');

		$product_ids = $this->cache->get($key);

		if (!is_array($product_ids) || !$product_ids) {
			$product_ids = array_map('intval', array_column($this->db->query("SELECT `op`.`product_id`, SUM(`op`.`quantity`) AS `total` FROM `" . DB_PREFIX . "order` `o` INNER JOIN `" . DB_PREFIX . "order_product` `op` ON (`op`.`order_id` = `o`.`order_id`) WHERE `o`.`date_added` > DATE_SUB(NOW(), INTERVAL 180 DAY) AND `o`.`order_status_id` > '0' AND `o`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' GROUP BY `op`.`product_id` ORDER BY `total` DESC LIMIT 100")->rows, 'product_id'));

			$this->cache->set($key, $product_ids);
		}

		return $product_ids;
	}

	/**
	 * Get Categories
	 *
	 * @param array<int, int> $category_ids
	 *
	 * @return array<int, array<string, mixed>> the ones this store shows, in the order that was asked for
	 */
	public function getCategories(array $category_ids): array {
		if (!$category_ids) {
			return [];
		}

		$rows = array_column($this->db->query("SELECT `c`.`category_id`, `c`.`image`, `cd`.`name` FROM `" . DB_PREFIX . "category` `c` INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `c`.`category_id`) WHERE `c`.`category_id` IN (" . implode(',', array_map('intval', $category_ids)) . ") AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `c`.`status` = '1'")->rows, null, 'category_id');

		$categories = [];

		foreach ($category_ids as $category_id) {
			if (isset($rows[$category_id])) {
				$categories[] = $rows[$category_id];
			}
		}

		return $categories;
	}

	/**
	 * Get Paths
	 *
	 * @param array<int, int> $category_ids
	 *
	 * @return array<int, string> the path of each category for its address, such as 20_27
	 */
	public function getPaths(array $category_ids): array {
		if (!$category_ids) {
			return [];
		}

		return array_column($this->db->query("SELECT `category_id`, GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` IN (" . implode(',', array_map('intval', $category_ids)) . ") GROUP BY `category_id`")->rows, 'path', 'category_id');
	}

	/**
	 * Get Manufacturers
	 *
	 * @param array<int, int> $manufacturer_ids
	 *
	 * @return array<int, array<string, mixed>> the ones of this store, in the order that was asked for
	 */
	public function getManufacturers(array $manufacturer_ids): array {
		if (!$manufacturer_ids) {
			return [];
		}

		$rows = array_column($this->db->query("SELECT `m`.`manufacturer_id`, `m`.`name`, `m`.`image` FROM `" . DB_PREFIX . "manufacturer` `m` INNER JOIN `" . DB_PREFIX . "manufacturer_to_store` `m2s` ON (`m2s`.`manufacturer_id` = `m`.`manufacturer_id`) WHERE `m`.`manufacturer_id` IN (" . implode(',', array_map('intval', $manufacturer_ids)) . ") AND `m2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "'")->rows, null, 'manufacturer_id');

		$manufacturers = [];

		foreach ($manufacturer_ids as $manufacturer_id) {
			if (isset($rows[$manufacturer_id])) {
				$manufacturers[] = $rows[$manufacturer_id];
			}
		}

		return $manufacturers;
	}
}
