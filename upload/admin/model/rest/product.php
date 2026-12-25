<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Product
 *
 * /v1/products. Lists are read straight from the database. New products are
 * saved with the admin's product model, changes only touch the fields sent.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Product extends Resource {
	/**
	 * Fields that can be set directly, with their type
	 */
	private const FIELDS = [
		'model'           => 'string',
		'location'        => 'string',
		'price'           => 'float',
		'quantity'        => 'int',
		'minimum'         => 'int',
		'subtract'        => 'bool',
		'stock_status_id' => 'int',
		'date_available'  => 'date',
		'manufacturer_id' => 'int',
		'shipping'        => 'bool',
		'points'          => 'int',
		'weight'          => 'float',
		'weight_class_id' => 'int',
		'length'          => 'float',
		'width'           => 'float',
		'height'          => 'float',
		'length_class_id' => 'int',
		'contents'        => 'float',
		'contents_unit'   => 'string',
		'status'          => 'bool',
		'tax_class_id'    => 'int',
		'sort_order'      => 'int',
		'image'           => 'string'
	];

	private const TEXT = ['name', 'description', 'tag', 'meta_title', 'meta_description', 'meta_keyword'];

	/**
	 * @param array<string, mixed> $query search, model, sku, category_id, manufacturer_id, status, modified_since, sort, order, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$where = ["`p`.`master_id` = '0'"];

		if (($query['search'] ?? '') !== '') {
			$where[] = "`p`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_description` WHERE `name` LIKE '%" . $this->db->escape($this->text($query['search'])) . "%')";
		}

		if (($query['model'] ?? '') !== '') {
			$where[] = "`p`.`model` = '" . $this->db->escape($this->text($query['model'])) . "'";
		}

		if (($query['sku'] ?? '') !== '') {
			$where[] = "`p`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE `code` = 'SKU' AND `value` = '" . $this->db->escape($this->text($query['sku'])) . "')";
		}

		if (isset($query['category_id']) && $query['category_id'] !== '') {
			$where[] = "`p`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `category_id` = '" . (int)$query['category_id'] . "')";
		}

		if (isset($query['manufacturer_id']) && $query['manufacturer_id'] !== '') {
			$where[] = "`p`.`manufacturer_id` = '" . (int)$query['manufacturer_id'] . "'";
		}

		if (isset($query['status']) && $query['status'] !== '') {
			$where[] = "`p`.`status` = '" . (int)filter_var($query['status'], FILTER_VALIDATE_BOOLEAN) . "'";
		}

		if (!empty($query['modified_since']) && strtotime($query['modified_since'])) {
			$where[] = "`p`.`date_modified` >= '" . date('Y-m-d H:i:s', strtotime($query['modified_since'])) . "'";
		}

		$sort = ['id' => '`p`.`product_id`', 'price' => '`p`.`price`', 'quantity' => '`p`.`quantity`', 'model' => '`p`.`model`', 'date_modified' => '`p`.`date_modified`', 'sort_order' => '`p`.`sort_order`'][$query['sort'] ?? 'id'] ?? '`p`.`product_id`';
		$order = strtolower($query['order'] ?? 'asc') == 'desc' ? 'DESC' : 'ASC';

		$sql = " FROM `" . DB_PREFIX . "product` `p` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT `p`.*" . $sql . " ORDER BY " . $sort . " " . $order . ", `p`.`product_id` LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing($this->format($rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $product_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row;

		if (!$row) {
			$this->notFound('Product');
		}

		return ['data' => $this->format([$row], true)[0]];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$descriptions = $this->descriptions($body['descriptions'] ?? null, self::TEXT, true);
		$fields = $this->fields($body);

		if (!isset($fields['model']) || !fc_validate_length($fields['model'], 1, 64)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['model' => 'needs 1 to 64 characters']);
		}

		$this->needUnit($fields);

		$data = $fields + [
			'master_id'       => 0,
			'location'        => '',
			'quantity'        => 0,
			'minimum'         => 1,
			'subtract'        => 1,
			'stock_status_id' => (int)$this->config->get('config_stock_status_id'),
			'date_available'  => date('Y-m-d'),
			'manufacturer_id' => 0,
			'shipping'        => 1,
			'price'           => 0,
			'points'          => 0,
			'weight'          => 0,
			'weight_class_id' => (int)$this->config->get('config_weight_class_id'),
			'length'          => 0,
			'width'           => 0,
			'height'          => 0,
			'length_class_id' => (int)$this->config->get('config_length_class_id'),
			'contents'        => 0,
			'contents_unit'   => '',
			'status'          => 1,
			'tax_class_id'    => 0,
			'sort_order'      => 0,
			'image'           => ''
		];

		$data['product_description'] = $descriptions;
		$data['product_store'] = isset($body['stores']) ? $this->ids($body['stores'], 'stores') : [0];
		$data['product_category'] = isset($body['categories']) ? $this->ids($body['categories'], 'categories') : [];
		$data['product_code'] = $this->codes($body['codes'] ?? []);
		$data['product_image'] = $this->images($body['images'] ?? []);
		$data['product_seo_url'] = [];

		if (isset($body['safety'])) {
			$data['product_safety'] = $this->safety($body['safety'], []);
		}

		$seo = $this->seo($body['seo_urls'] ?? []);

		foreach ($data['product_store'] as $store_id) {
			foreach ($this->languages() as $code => $language_id) {
				$data['product_seo_url'][$store_id][$language_id] = $seo[$store_id][$language_id] ?? $this->slug($descriptions[$language_id]['name'], $store_id, $language_id);
			}
		}

		$this->load->model('catalog/product');

		$product_id = $this->model_catalog_product->addProduct($data);

		return $this->get($product_id);
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $product_id, array $body): array {
		$this->get($product_id);
		$this->load->model('catalog/product');

		$fields = $this->fields($body);

		if (isset($fields['model']) && !fc_validate_length($fields['model'], 1, 64)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['model' => 'needs 1 to 64 characters']);
		}

		if (isset($body['descriptions'])) {
			$descriptions = $this->descriptions($body['descriptions'], self::TEXT, false, $this->model_catalog_product->getDescriptions($product_id));
		}

		$codes = isset($body['codes']) ? $this->codes($body['codes']) : null;
		$images = isset($body['images']) ? $this->images($body['images']) : null;
		$seo = isset($body['seo_urls']) ? $this->seo($body['seo_urls'], (string)$product_id) : [];
		$categories = isset($body['categories']) ? $this->ids($body['categories'], 'categories') : null;
		$stores = isset($body['stores']) ? $this->ids($body['stores'], 'stores') : null;

		if (isset($body['safety']) && (int)$this->db->query("SELECT `master_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row['master_id']) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety' => 'a variant has the safety details of its main product, change them there']);
		}

		$library = new \Fcommerce\System\Library\ProductSafety($this->registry);
		$safety = isset($body['safety']) ? $this->safety($body['safety'], $library->get($product_id)) : null;

		$contents = array_intersect_key($fields, ['contents' => 0, 'contents_unit' => '']);
		$fields = array_diff_key($fields, $contents);

		if ($contents) {
			$contents += $this->db->query("SELECT `contents`, `contents_unit` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row;

			$this->needUnit($contents);
		}

		// Everything is checked: now save

		$before = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row;
		$sent = array_fill_keys(array_keys($fields), 1);

		if (isset($descriptions)) {
			$before['product_description'] = $this->model_catalog_product->getDescriptions($product_id);

			foreach ($this->languages() as $code => $language_id) {
				if ($keys = array_intersect(self::TEXT, array_keys((array)($body['descriptions'][$code] ?? [])))) {
					$sent['product_description'][$language_id] = array_fill_keys($keys, 1);
				}
			}
		}

		if ($codes !== null) {
			$sent['product_code'] = 1;
		}

		if ($images !== null) {
			$before['product_image'] = $this->model_catalog_product->getImages($product_id);
			$sent['product_image'] = 1;
		}

		if ($categories !== null) {
			$before['product_category'] = $this->model_catalog_product->getCategories($product_id);
			$sent['product_category'] = 1;
		}

		if ($stores !== null) {
			$before['product_store'] = $this->model_catalog_product->getStores($product_id);
			$sent['product_store'] = 1;
		}

		$set = [];

		foreach ($fields as $name => $value) {
			$set[] = "`" . $name . "` = '" . $this->db->escape((string)$value) . "'";
		}

		$set[] = "`date_modified` = NOW()";

		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET " . implode(", ", $set) . " WHERE `product_id` = '" . (int)$product_id . "'");

		foreach ($descriptions ?? [] as $language_id => $row) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_description` WHERE `product_id` = '" . (int)$product_id . "' AND `language_id` = '" . (int)$language_id . "'");
			$this->model_catalog_product->addDescription($product_id, $language_id, $row);
		}

		if ($codes !== null) {
			foreach ($codes as $code) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = '" . (int)$product_id . "' AND `code` = '" . $this->db->escape($code['code']) . "'");

				if ($code['value'] !== '') {
					$this->model_catalog_product->addCode($product_id, $code);
				}
			}
		}

		if ($images !== null) {
			$this->model_catalog_product->deleteImages($product_id);

			foreach ($images as $image) {
				$this->model_catalog_product->addImage($product_id, $image);
			}
		}

		if ($categories !== null) {
			$this->model_catalog_product->deleteCategories($product_id);

			foreach ($categories as $category_id) {
				$this->model_catalog_product->addCategory($product_id, $category_id);
			}
		}

		if ($contents) {
			$this->model_catalog_product->changeContents($product_id, (float)$contents['contents'], (string)$contents['contents_unit']);
		}

		if ($safety !== null) {
			$library->save($product_id, $safety);
		}

		if ($stores !== null) {
			$this->model_catalog_product->deleteStores($product_id);

			foreach ($stores as $store_id) {
				$this->model_catalog_product->addStore($product_id, $store_id);
			}
		}

		if ($seo) {
			$this->load->model('design/seo_url');

			foreach ($seo as $store_id => $keywords) {
				foreach ($keywords as $language_id => $keyword) {
					$this->model_design_seo_url->deleteSeoUrlsByKeyValue('product_id', (string)$product_id, $store_id, $language_id);
					$this->model_design_seo_url->addSeoUrl('product_id', (string)$product_id, $keyword, $store_id, $language_id);
				}
			}
		}

		// Its variants follow. What a variant is given stays with it.
		$variants = $this->model_catalog_product->changeVariants($product_id, $sent, $before);

		// What the product costs may have changed: the prices of campaigns and the price history follow
		if ($categories !== null || array_intersect(['price', 'status', 'date_available', 'manufacturer_id'], array_keys($fields))) {
			$campaign = new \Fcommerce\System\Library\Campaign($this->registry);

			foreach ([$product_id, ...$variants] as $id) {
				$campaign->refresh($id);
			}
		}

		$this->cache->delete('product');

		return $this->get($product_id);
	}

	public function delete(int $product_id): void {
		$this->get($product_id);
		$this->load->model('catalog/product');
		$this->model_catalog_product->deleteProduct($product_id);
	}

	/**
	 * An amount says nothing without its unit
	 *
	 * @param array<string, mixed> $contents
	 *
	 * @return void
	 */
	private function needUnit(array $contents): void {
		if ((float)($contents['contents'] ?? 0) > 0 && ($contents['contents_unit'] ?? '') === '') {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['contents_unit' => 'needed with contents, use one of: ' . implode(', ', array_keys(\Fcommerce\System\Library\UnitPrice::UNITS))]);
		}
	}

	/**
	 * Fields from the request, typed and checked
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function fields(array $body): array {
		$fields = [];
		$errors = [];

		foreach (self::FIELDS as $name => $type) {
			if (!array_key_exists($name, $body)) {
				continue;
			}

			$value = $body[$name];

			switch ($type) {
				case 'int':
					if (filter_var($value, FILTER_VALIDATE_INT) === false) {
						$errors[$name] = 'must be a whole number';
					}
					$fields[$name] = (int)$value;
					break;
				case 'float':
					if (!is_numeric($value)) {
						$errors[$name] = 'must be a number';
					}
					$fields[$name] = (float)$value;
					break;
				case 'bool':
					$fields[$name] = (int)filter_var($value, FILTER_VALIDATE_BOOLEAN);
					break;
				case 'date':
					if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
						$errors[$name] = 'must be a date like 2026-12-31';
					}
					$fields[$name] = (string)$value;
					break;
				default:
					if (!is_scalar($value)) {
						$errors[$name] = 'must be text';
					}
					$fields[$name] = $this->text($value);
			}
		}

		if (!empty($fields['contents_unit']) && !isset(\Fcommerce\System\Library\UnitPrice::UNITS[$fields['contents_unit']])) {
			$errors['contents_unit'] = 'use one of: ' . implode(', ', array_keys(\Fcommerce\System\Library\UnitPrice::UNITS));
		}

		if ($errors) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', $errors);
		}

		return $fields;
	}

	/**
	 * Safety details merged into the current ones, checked
	 *
	 * @param mixed                $input
	 * @param array<string, mixed> $current from the library
	 *
	 * @return array<string, mixed>
	 */
	private function safety(mixed $input, array $current): array {
		if (!is_array($input)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety' => 'must be an object']);
		}

		foreach (['maker_id', 'responsible_id'] as $key) {
			if (isset($input[$key])) {
				$current[$key] = $this->contact($input[$key], 'safety.' . $key);
			}
		}

		foreach (['batch', 'guarantee_brand', 'guarantee_model'] as $key) {
			if (isset($input[$key])) {
				$current[$key] = $this->text(is_scalar($input[$key]) ? $input[$key] : '');
			}
		}

		if (isset($input['guarantee_years'])) {
			$current['guarantee_years'] = (int)$input['guarantee_years'];
		}

		if (isset($input['exempt'])) {
			$current['exempt'] = (int)filter_var($input['exempt'], FILTER_VALIDATE_BOOLEAN);
		}

		if (isset($input['warnings'])) {
			if (!is_array($input['warnings']) || array_filter($input['warnings'], static fn (mixed $code): bool => !in_array($code, \Fcommerce\System\Library\ProductSafety::WARNINGS, true))) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety.warnings' => 'use a list of: ' . implode(', ', \Fcommerce\System\Library\ProductSafety::WARNINGS)]);
			}

			$current['warnings'] = $input['warnings'];
		}

		$languages = $this->languages();

		foreach (is_array($input['descriptions'] ?? null) ? $input['descriptions'] : [] as $code => $values) {
			if (!isset($languages[$code]) || !is_array($values)) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety.descriptions.' . $code => 'unknown language, use one of: ' . implode(', ', array_keys($languages))]);
			}

			foreach (['warning', 'repair', 'updates'] as $key) {
				if (isset($values[$key])) {
					$current['description'][$languages[$code]][$key] = $this->text(is_scalar($values[$key]) ? $values[$key] : '');
				}
			}
		}

		return $current;
	}

	/**
	 * {"SKU": "A-1", "EAN": "..."} to product_code rows
	 *
	 * @return array<int, array<string, string>>
	 */
	private function codes(mixed $codes): array {
		if (!is_array($codes)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['codes' => 'must be an object such as {"SKU": "A-1"}']);
		}

		$known = array_column($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "identifier`")->rows, 'code');
		$rows = [];

		foreach ($codes as $code => $value) {
			if (!in_array($code, $known, true)) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['codes.' . $code => 'unknown code, use one of: ' . implode(', ', $known)]);
			}

			$rows[] = ['code' => (string)$code, 'value' => $this->text($value)];
		}

		return $rows;
	}

	/**
	 * ["catalog/a.jpg", ...] to product_image rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function images(mixed $images): array {
		if (!is_array($images)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['images' => 'must be a list of image paths']);
		}

		$rows = [];

		foreach (array_values($images) as $i => $image) {
			$rows[] = ['image' => $this->text($image), 'sort_order' => $i];
		}

		return $rows;
	}

	/**
	 * [{"store_id": 0, "language": "en-gb", "keyword": "my-product"}] to [store_id][language_id] => keyword
	 *
	 * @return array<int, array<int, string>>
	 */
	private function seo(mixed $list, string $product_id = ''): array {
		if (!is_array($list)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['seo_urls' => 'must be a list']);
		}

		$languages = $this->languages();
		$seo = [];

		foreach ($list as $i => $item) {
			$code = $item['language'] ?? $this->defaultCode();

			if (!isset($languages[$code])) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['seo_urls.' . $i . '.language' => 'unknown language']);
			}

			$store_id = (int)($item['store_id'] ?? 0);
			$seo[$store_id][$languages[$code]] = $this->keyword((string)($item['keyword'] ?? ''), $store_id, 'seo_urls.' . $i . '.keyword', 'product_id', $product_id);
		}

		return $seo;
	}

	/**
	 * Database rows to API objects
	 *
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function format(array $rows, bool $full = false): array {
		if (!$rows) {
			return [];
		}

		$ids = implode(',', array_map(fn ($row) => (int)$row['product_id'], $rows));
		$extra = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_description` WHERE `product_id` IN (" . $ids . ")")->rows as $row) {
			$extra[$row['product_id']]['descriptions'][$this->code((int)$row['language_id'])] = array_map([$this, 'plain'], array_intersect_key($row, array_flip(self::TEXT)));
		}

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_code` WHERE `product_id` IN (" . $ids . ")")->rows as $row) {
			$extra[$row['product_id']]['codes'][$row['code']] = $this->plain($row['value']);
		}

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` IN (" . $ids . ")")->rows as $row) {
			$extra[$row['product_id']]['categories'][] = (int)$row['category_id'];
		}

		if ($full) {
			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_store` WHERE `product_id` IN (" . $ids . ")")->rows as $row) {
				$extra[$row['product_id']]['stores'][] = (int)$row['store_id'];
			}

			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_image` WHERE `product_id` IN (" . $ids . ") ORDER BY `sort_order`")->rows as $row) {
				$extra[$row['product_id']]['images'][] = $this->plain($row['image']);
			}

			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'product_id' AND `value` IN ('" . str_replace(',', "','", $ids) . "')")->rows as $row) {
				$extra[$row['value']]['seo_urls'][] = ['store_id' => (int)$row['store_id'], 'language' => $this->code((int)$row['language_id']), 'keyword' => $row['keyword']];
			}
		}

		$data = [];

		foreach ($rows as $row) {
			$id = (int)$row['product_id'];

			$item = [
				'id'              => $id,
				'model'           => $this->plain($row['model']),
				'codes'           => (object)($extra[$id]['codes'] ?? []),
				'price'           => (float)$row['price'],
				'quantity'        => (int)$row['quantity'],
				'minimum'         => (int)$row['minimum'],
				'subtract'        => (bool)$row['subtract'],
				'stock_status_id' => (int)$row['stock_status_id'],
				'status'          => (bool)$row['status'],
				'image'           => $this->plain($row['image']),
				'manufacturer_id' => (int)$row['manufacturer_id'],
				'tax_class_id'    => (int)$row['tax_class_id'],
				'shipping'        => (bool)$row['shipping'],
				'points'          => (int)$row['points'],
				'weight'          => (float)$row['weight'],
				'weight_class_id' => (int)$row['weight_class_id'],
				'length'          => (float)$row['length'],
				'width'           => (float)$row['width'],
				'height'          => (float)$row['height'],
				'length_class_id' => (int)$row['length_class_id'],
				'contents'        => (float)$row['contents'],
				'contents_unit'   => $row['contents_unit'],
				'location'        => $this->plain($row['location']),
				'sort_order'      => (int)$row['sort_order'],
				'date_available'  => str_starts_with((string)$row['date_available'], '0000') ? null : $row['date_available'],
				'descriptions'    => (object)($extra[$id]['descriptions'] ?? []),
				'categories'      => $extra[$id]['categories'] ?? [],
				'date_added'      => $this->date($row['date_added']),
				'date_modified'   => $this->date($row['date_modified'])
			];

			if ($full) {
				$item['stores'] = $extra[$id]['stores'] ?? [];
				$item['images'] = $extra[$id]['images'] ?? [];
				$item['seo_urls'] = $extra[$id]['seo_urls'] ?? [];

				$safety = (new \Fcommerce\System\Library\ProductSafety($this->registry))->get((int)$row['master_id'] ?: $id);

				$descriptions = [];

				foreach ($safety['description'] as $language_id => $values) {
					$descriptions[$this->code((int)$language_id)] = array_map([$this, 'plain'], $values);
				}

				$item['safety'] = [
					'maker_id'        => $safety['maker_id'],
					'responsible_id'  => $safety['responsible_id'],
					'batch'           => $this->plain($safety['batch']),
					'warnings'        => $safety['warnings'],
					'exempt'          => (bool)$safety['exempt'],
					'guarantee_years' => $safety['guarantee_years'],
					'guarantee_brand' => $this->plain($safety['guarantee_brand']),
					'guarantee_model' => $this->plain($safety['guarantee_model']),
					'descriptions'    => (object)$descriptions,
					'documents'       => array_map([$this, 'plain'], array_column($safety['document'], 'name'))
				];
			}

			$data[] = $item;
		}

		return $data;
	}
}
