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
	 * What GET /products can add to each product with "include"
	 */
	private const INCLUDE = ['stores', 'images', 'seo_urls', 'options', 'attributes', 'filters', 'discounts', 'related', 'variants'];

	/**
	 * Fields that a variant can have by itself: name in the API and in the product form
	 */
	private const OWN = ['categories' => 'product_category', 'stores' => 'product_store', 'images' => 'product_image', 'codes' => 'product_code', 'attributes' => 'product_attribute', 'filters' => 'product_filter', 'discounts' => 'product_discount', 'related' => 'product_related'];

	/**
	 * Kinds of discounts: name in the API and in the table
	 */
	private const DISCOUNTS = ['fixed' => 'F', 'subtract' => 'S', 'percent' => 'P'];

	private ?\Fcommerce\System\Library\ProductNames $found = null;

	/**
	 * @param array<string, mixed> $query search, model, sku, code, ids, main_id, category_id, manufacturer_id, status, modified_since, include, sort, order, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$where = [];

		// Variants are part of their main product, unless they are asked for
		if (($query['main_id'] ?? '') !== '') {
			$where[] = "`p`.`master_id` = '" . (int)$query['main_id'] . "'";
		} elseif (($query['ids'] ?? '') === '' && ($query['code'] ?? '') === '') {
			$where[] = "`p`.`master_id` = '0'";
		}

		if (($query['ids'] ?? '') !== '') {
			$where[] = "`p`.`product_id` IN (" . implode(',', array_map('intval', explode(',', (string)$query['ids']))) . ")";
		}

		// SKU:A-1, or only A-1 for any code
		if (($query['code'] ?? '') !== '') {
			[$code, $value] = str_contains((string)$query['code'], ':') ? explode(':', (string)$query['code'], 2) : ['', (string)$query['code']];

			$where[] = "`p`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE " . ($code !== '' ? "`code` = '" . $this->db->escape($this->text($code)) . "' AND " : "") . "`value` IN (" . $this->inTexts($value) . "))";
		}

		if (($query['search'] ?? '') !== '') {
			$where[] = "`p`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_description` WHERE `name` LIKE '%" . $this->db->escape($this->text($query['search'])) . "%')";
		}

		if (($query['model'] ?? '') !== '') {
			$where[] = "`p`.`model` IN (" . $this->inTexts($query['model']) . ")";
		}

		if (($query['sku'] ?? '') !== '') {
			$where[] = "`p`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE `code` = 'SKU' AND `value` IN (" . $this->inTexts($query['sku']) . "))";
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

		$include = $this->included($query);

		$sort = ['id' => '`p`.`product_id`', 'price' => '`p`.`price`', 'quantity' => '`p`.`quantity`', 'model' => '`p`.`model`', 'date_modified' => '`p`.`date_modified`', 'sort_order' => '`p`.`sort_order`'][$query['sort'] ?? 'id'] ?? '`p`.`product_id`';
		$order = strtolower($query['order'] ?? 'asc') == 'desc' ? 'DESC' : 'ASC';

		$sql = " FROM `" . DB_PREFIX . "product` `p` WHERE " . ($where ? implode(" AND ", $where) : "1");
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT `p`.*" . $sql . " ORDER BY " . $sort . " " . $order . ", `p`.`product_id` LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing($this->format($rows, false, $include), $total, $page, $limit);
	}

	/**
	 * @param array<string, mixed> $query include=variants
	 *
	 * @return array<string, mixed>
	 */
	public function get(int $product_id, array $query = []): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row;

		if (!$row) {
			$this->notFound('Product');
		}

		return ['data' => $this->format([$row], true, $this->included($query))[0]];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		return $this->get($this->add($body));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $product_id, array $body): array {
		$this->change($product_id, $body);

		return $this->get($product_id);
	}

	public function delete(int $product_id): void {
		$this->get($product_id);
		$this->load->model('catalog/product');
		$this->model_catalog_product->deleteProduct($product_id);
	}

	/**
	 * GET /products/{id}/variants
	 *
	 * @param array<string, mixed> $query
	 *
	 * @return array<string, mixed>
	 */
	public function variants(int $product_id, array $query = []): array {
		$this->get($product_id);

		return $this->list(['main_id' => $product_id] + array_intersect_key($query, ['page' => 1, 'limit' => 1, 'include' => 1, 'status' => 1, 'sort' => 1, 'order' => 1]));
	}

	/**
	 * POST /products/{id}/variants
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function addVariant(int $product_id, array $body): array {
		// Nothing is read before it is locked: with an Idempotency-Key this is one transaction, and it would not see what another one just added
		if (!$this->engine()->read([$product_id], [], true)) {
			$this->notFound('Product');
		}

		return $this->create(['main_id' => $product_id] + $body);
	}

	/**
	 * POST /products/batch: up to 100 products, each with its own answer
	 *
	 * @param array<string, mixed> $body match, create, products
	 *
	 * @return array<string, mixed>
	 */
	public function batch(array $body): array {
		$products = $this->lines($body['products'] ?? null, 'products', 100);
		$match = $this->matching($body['match'] ?? 'id');
		$create = !isset($body['create']) || filter_var($body['create'], FILTER_VALIDATE_BOOLEAN);

		return $this->engine()->hold(function () use ($products, $match, $create): array {
			$data = [];
			$meta = ['created' => 0, 'changed' => 0, 'same' => 0, 'errors' => 0];

			foreach ($products as $i => $item) {
				try {
					$product_id = $this->match($match, $item);

					if ($product_id) {
						$result = $this->change($product_id, array_diff_key($item, ['id' => 1])) ? 'changed' : 'same';
					} elseif ($create) {
						// "sku" is short for "codes": {"SKU"}, and the new product needs it to be found the next time
						if ($match != 'id' && $match != 'model') {
							$item['codes'] = [$match => $this->short($match, $item)] + (is_array($item['codes'] ?? null) ? $item['codes'] : []);
						}

						$product_id = $this->add($item);
						$result = 'created';
					} else {
						$this->notFound('Product');
					}

					$meta[$result]++;

					$data[] = ['index' => $i, 'id' => $product_id, 'result' => $result];
				} catch (\Fcommerce\System\Library\Rest\Problem $e) {
					$meta['errors']++;

					$data[] = ['index' => $i, 'id' => null, 'result' => 'error', 'error' => array_filter(['code' => $e->error, 'message' => $e->getMessage(), 'fields' => $e->fields ?: null])];
				} catch (\Throwable $e) {
					// The others are saved already, or will be
					$this->log->write('REST POST /products/batch, ' . $i . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

					$meta['errors']++;

					$data[] = ['index' => $i, 'id' => null, 'result' => 'error', 'error' => ['code' => 'server_error', 'message' => 'Something went wrong on the server. The error log has the details.']];
				}
			}

			return ['data' => $data, 'meta' => $meta];
		});
	}

	/**
	 * GET /stock: products and variants with their codes, stock and price
	 *
	 * @param array<string, mixed> $query sku, code, model, modified_since, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function stock(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$limit = min(500, max(1, (int)($query['limit'] ?? 100)));
		$start = ($page - 1) * $limit;

		$where = ['1'];

		if (($query['model'] ?? '') !== '') {
			$where[] = "`model` IN (" . $this->inTexts($query['model']) . ")";
		}

		foreach (['sku' => "`code` = 'SKU' AND ", 'code' => ""] as $key => $sql) {
			if (($query[$key] ?? '') !== '') {
				$where[] = "`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE " . $sql . "`value` IN (" . $this->inTexts($query[$key]) . "))";
			}
		}

		if (!empty($query['modified_since']) && strtotime($query['modified_since'])) {
			$where[] = "`date_modified` >= '" . date('Y-m-d H:i:s', strtotime($query['modified_since'])) . "'";
		}

		$sql = " FROM `" . DB_PREFIX . "product` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT `product_id`, `master_id`, `model`, `quantity`, `price`, `status`, `date_modified`" . $sql . " ORDER BY `product_id` LIMIT " . $start . ", " . $limit)->rows;
		$codes = array_column($this->engine()->read(array_map('intval', array_column($rows, 'product_id')), ['product_code']), 'product_code', 'product_id');

		return $this->listing(array_map(fn (array $row): array => [
			'id'            => (int)$row['product_id'],
			'main_id'       => (int)$row['master_id'],
			'model'         => $this->plain($row['model']),
			'codes'         => (object)array_map([$this, 'plain'], $codes[$row['product_id']] ?? []),
			'quantity'      => (int)$row['quantity'],
			'price'         => (float)$row['price'],
			'status'        => (bool)$row['status'],
			'date_modified' => $this->date($row['date_modified'])
		], $rows), $total, $page, $limit);
	}

	/**
	 * POST /stock: up to 500 lines with stock and price, found by SKU or another code
	 *
	 * @param array<string, mixed> $body match, items
	 *
	 * @return array<string, mixed>
	 */
	public function editStock(array $body): array {
		$items = $this->lines($body['items'] ?? null, 'items', 500);
		$match = $this->matching($body['match'] ?? 'SKU');

		$data = [];
		$changes = [];
		$add = [];

		foreach ($items as $i => $item) {
			$data[$i] = ['index' => $i, 'id' => null, 'result' => 'error'];

			try {
				if ($unknown = array_diff(array_keys($item), ['id', 'model', 'quantity', 'add', 'price', 'code', 'codes', strtolower($match), $match])) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', [(string)reset($unknown) => 'is not used here: send a code with quantity, add or price']);
				}

				$fields = $this->fields(array_intersect_key($item, ['quantity' => 1, 'price' => 1]));

				if (isset($item['add'])) {
					if (isset($fields['quantity'])) {
						$this->fail(422, 'invalid', 'Some fields are not valid.', ['add' => 'send quantity or add, not both']);
					}

					$item['add'] = $this->number($item['add'], 'add', -2147483647);
				} elseif (!$fields) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', ['quantity' => 'send quantity, add or price']);
				}

				if (isset($fields['price']) && ($fields['price'] < 0 || $fields['price'] > 99999999999.9999)) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', ['price' => 'must be between 0 and 99999999999.9999']);
				}

				$product_id = $this->match($match, $item);

				if (!$product_id) {
					$this->notFound('Product');
				}

				$data[$i]['id'] = $product_id;
				$data[$i]['result'] = 'same';

				// The last line about a product counts, amounts to add count together
				$changes[$product_id] = $fields + ($changes[$product_id] ?? []);

				if (isset($fields['quantity'])) {
					unset($add[$product_id]);
				} elseif (isset($item['add'])) {
					$add[$product_id] = ($add[$product_id] ?? 0) + $item['add'];
				}
			} catch (\Fcommerce\System\Library\Rest\Problem $e) {
				$data[$i]['error'] = array_filter(['code' => $e->error, 'message' => $e->getMessage(), 'fields' => $e->fields ?: null]);
			}
		}

		$done = $this->engine()->transaction(function () use ($changes, $add): array {
			// An order that comes in between waits for this
			foreach ($add ? $this->engine()->read(array_keys($changes), [], true) : [] as $product_id => $state) {
				if (isset($add[$product_id])) {
					$changes[$product_id]['quantity'] = max(-2147483647, min(2147483647, ($changes[$product_id]['quantity'] ?? $state['quantity']) + $add[$product_id]));
				}
			}

			return $this->engine()->change($changes);
		});

		$meta = ['changed' => 0, 'same' => 0, 'errors' => 0];

		foreach ($data as $i => $row) {
			if ($row['result'] != 'error' && isset($done[$row['id']])) {
				$data[$i]['result'] = 'changed';
			}

			$meta[$data[$i]['result'] == 'error' ? 'errors' : $data[$i]['result']]++;
		}

		return ['data' => array_values($data), 'meta' => $meta];
	}

	/**
	 * Check and save a new product or variant
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return int product_id
	 */
	private function add(array $body): int {
		$main_id = $this->number($body['main_id'] ?? 0, 'main_id');

		return $this->engine()->transaction(function () use ($body, $main_id): int {
			// Two of the same variant at the same moment, or one while its size is taken away: the second waits, and sees what the first did
			if ($main_id && !$this->engine()->read([$main_id], [], true)) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['main_id' => 'unknown id: ' . $main_id]);
			}

			return $this->engine()->add($this->fresh($body, $main_id));
		});
	}

	/**
	 * A new product or variant, checked
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function fresh(array $body, int $main_id): array {
		$descriptions = $main_id && !isset($body['descriptions']) ? [] : $this->descriptions($body['descriptions'] ?? null, self::TEXT, !$main_id, $main_id ? $this->engine()->read([$main_id], ['product_description'])[$main_id]['product_description'] ?? [] : []);
		$fields = $this->fields($body);

		if (!isset($fields['model']) || !fc_validate_length($fields['model'], 1, 64)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['model' => 'needs 1 to 64 characters']);
		}

		$this->needUnit($fields);

		$data = $fields + ['master_id' => $main_id];

		if ($main_id) {
			$data += $this->sent($body, $descriptions);
		} else {
			$data['product_description'] = $descriptions;
		}

		foreach (['stores' => 'product_store', 'categories' => 'product_category'] as $key => $part) {
			if (isset($body[$key])) {
				$data[$part] = $this->ids($body[$key], $key);
			}
		}

		if (isset($body['codes'])) {
			$data['product_code'] = $this->codes($body['codes']);
		}

		if (isset($body['images'])) {
			$data['product_image'] = $this->images($body['images']);
		}

		if (isset($body['safety'])) {
			if ($main_id) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety' => 'a variant has the safety details of its main product, change them there']);
			}

			$data['product_safety'] = $this->safety($body['safety']);
		}

		$data += $this->parts($body, $data, []);

		$this->sure([], $data);

		$data['product_seo_url'] = $this->seo($body['seo_urls'] ?? []);

		if (!$main_id) {
			foreach ($data['product_store'] ?? [0] as $store_id) {
				foreach ($this->languages() as $language_id) {
					$data['product_seo_url'][$store_id][$language_id] ??= $this->slug($descriptions[$language_id]['name'], $store_id, $language_id);
				}
			}
		}

		return $data;
	}

	/**
	 * Check and save what changes on a product
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return bool whether something was not the same already
	 */
	private function change(int $product_id, array $body): bool {
		$main_id = (int)($this->db->query("SELECT `master_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . $product_id . "'")->row['master_id'] ?? 0);

		// What is not said is taken from the product as it is when nobody else can change it any more
		return $this->engine()->transaction(function () use ($product_id, $main_id, $body): bool {
			$states = $this->engine()->read(array_filter([$main_id, $product_id]), ['product_description', 'product_option', ...array_values(array_intersect_key(self::OWN, $body))], true);

			if (!isset($states[$product_id])) {
				$this->notFound('Product');
			}

			// Its variants follow. What a variant is given stays with it.
			return isset($this->engine()->change([$product_id => $this->wanted($body, $states[$product_id])], ['given' => true])[$product_id]);
		});
	}

	/**
	 * What changes on a product, checked
	 *
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $state
	 *
	 * @return array<string, mixed>
	 */
	private function wanted(array $body, array $state): array {
		$product_id = $state['product_id'];

		$data = $this->fields($body);

		if (isset($data['model']) && !fc_validate_length($data['model'], 1, 64)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['model' => 'needs 1 to 64 characters']);
		}

		if (isset($body['main_id']) && $this->number($body['main_id'], 'main_id') != $state['master_id']) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['main_id' => 'cannot change: add a new variant']);
		}

		if (isset($body['descriptions'])) {
			$data += $this->sent($body, $this->descriptions($body['descriptions'], self::TEXT, false, $state['product_description']));
		}

		if (isset($body['codes'])) {
			$data['product_code'] = $this->codes($body['codes']);
		}

		if (isset($body['images'])) {
			$data['product_image'] = $this->images($body['images']);
		}

		if (isset($body['seo_urls'])) {
			$data['product_seo_url'] = $this->seo($body['seo_urls'], (string)$product_id);
		}

		if (isset($body['categories'])) {
			$data['product_category'] = $this->ids($body['categories'], 'categories');
		}

		if (isset($body['stores'])) {
			$data['product_store'] = $this->ids($body['stores'], 'stores');
		}

		if (isset($body['safety'])) {
			if ($state['master_id']) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety' => 'a variant has the safety details of its main product, change them there']);
			}

			$data['product_safety'] = $this->safety($body['safety']);
		}

		$contents = array_intersect_key($data, ['contents' => 0, 'contents_unit' => '']);

		if ($contents) {
			$contents += array_intersect_key($state, ['contents' => 0, 'contents_unit' => '']);

			$this->needUnit($contents);

			$this->sure($state, $contents);

			[$data['contents'], $data['contents_unit']] = \Fcommerce\System\Library\UnitPrice::clean((float)$contents['contents'], (string)$contents['contents_unit']);
		}

		$data += $this->parts($body, $data, $state);

		if (isset($body['follow'])) {
			if (!$state['master_id']) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['follow' => 'only a variant can follow its main product']);
			}

			$data['follow'] = $this->follow($body['follow'], $data);
		}

		$this->sure($state, $data);

		return $data;
	}

	/**
	 * Only the texts that were sent
	 *
	 * @param array<string, mixed>              $body
	 * @param array<int, array<string, string>> $descriptions
	 *
	 * @return array<string, mixed>
	 */
	private function sent(array $body, array $descriptions): array {
		$data = [];

		foreach ($this->languages() as $code => $language_id) {
			$texts = array_intersect_key($descriptions[$language_id] ?? [], array_flip(self::TEXT), (array)($body['descriptions'][$code] ?? []));

			if ($texts) {
				$data['product_description'][$language_id] = $texts;
			}
		}

		return $data;
	}

	/**
	 * Options, values of a variant, attributes, filters, discounts and related products
	 *
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $data  what is known so far
	 * @param array<string, mixed> $state the product, or nothing for a new one
	 *
	 * @return array<string, mixed>
	 */
	private function parts(array $body, array $data, array $state): array {
		$parts = [];

		foreach (['filters' => 'product_filter', 'related' => 'product_related'] as $key => $part) {
			if (isset($body[$key])) {
				$parts[$part] = $this->ids($body[$key], $key);
			}
		}

		if (isset($body['options'])) {
			$parts['product_option'] = $this->options($this->lines($body['options'], 'options', 100), $state['product_option'] ?? []);
		}

		if (isset($body['values'])) {
			$parts['variant'] = $this->values($body['values'], (int)($state['master_id'] ?? $data['master_id'] ?? 0));
		}

		if (isset($body['attributes'])) {
			// All of them, the same as the categories
			$parts['product_attribute'] = $this->attributes($this->lines($body['attributes'], 'attributes', 1000)) + ($state ? array_fill_keys(array_keys($this->engine()->read([$state['product_id']], ['product_attribute'])[$state['product_id']]['product_attribute']), null) : []);
		}

		if (isset($body['discounts'])) {
			$parts['product_discount'] = $this->discounts($this->lines($body['discounts'], 'discounts', 1000));
		}

		if (!$state && !empty($data['master_id']) && !isset($parts['variant'])) {
			$parts['variant'] = [];
		}

		return $parts;
	}

	/**
	 * Stop when the shop could not work with it: a price below 0, a brand that does not exist and so on
	 *
	 * @param array<string, mixed> $state the product, or nothing for a new one
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function sure(array $state, array $data): void {
		$names = array_flip(self::OWN) + ['product_option' => 'options', 'variant' => 'values', 'master_id' => 'main_id'];
		$fields = [];

		// Names, codes and page addresses were checked before, with their own messages. Texts that are too long are cut, as always.
		foreach ($this->engine()->check($state, array_diff_key($data, ['product_seo_url' => 1, 'product_safety' => 1, 'product_code' => 1, 'follow' => 1])) as $key => $error) {
			if ($error[0] != 'length' && !str_starts_with($key, 'product_description')) {
				$fields[$names[$key] ?? $key] = $this->say($error);
			}
		}

		if ($fields) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', $fields);
		}
	}

	/**
	 * @param array<int, mixed> $error from ProductChange::check()
	 *
	 * @return string
	 */
	private function say(array $error): string {
		return vsprintf([
			'length'  => 'needs %d to %d characters',
			'number'  => 'has a number that is not valid, such as one below 0',
			'whole'   => 'must be a whole number',
			'date'    => 'must be a date like 2026-12-31',
			'unit'    => 'needs a contents_unit, one of: %s',
			'unknown' => 'unknown id: %s',
			'main'    => 'a variant has those of its main product, change them there',
			'values'  => 'needs at least one value',
			'in_use'  => 'the variant %s is made of a value that is not in the list',
			'twice'   => 'the id %s is there twice',
			'same'    => 'the variant %s has the same values already',
			'variant' => 'only a variant has values, send main_id',
			'group'   => 'unknown customer group: %s'
		][$error[0]] ?? 'is not valid', array_slice($error, 1));
	}

	/**
	 * [{"option": "Size", "required": true, "values": [{"value": "M", "quantity": 5, "price": 2}]}]
	 *
	 * @param array<int, array<string, mixed>> $list
	 * @param array<int, array<string, mixed>> $have
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function options(array $list, array $have): array {
		$known = array_column($have, null, 'product_option_id');
		$options = [];

		foreach ($list as $i => $item) {
			$field = 'options.' . $i . '.';
			$id = $this->number($item['id'] ?? 0, $field . 'id');
			$old = $known[$id] ?? [];

			if ($id && !$old) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', [$field . 'id' => 'this product has no such option, leave it out for a new one']);
			}

			$option_id = $this->number($item['option_id'] ?? 0, $field . 'option_id') ?: (isset($item['option']) || !$old ? $this->named('option', $item['option'] ?? '', $field . 'option') : $old['option_id']);

			if ($old && $old['option_id'] != $option_id) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', [$field . 'id' => 'is another option, leave it out for a new one']);
			}

			$old = $old ?: array_column($have, null, 'option_id')[$option_id] ?? [];

			$option = ['product_option_id' => $id, 'option_id' => $option_id];

			if (isset($item['value'])) {
				$option['value'] = $this->text(is_scalar($item['value']) ? $item['value'] : '');
			}

			if (isset($item['required'])) {
				$option['required'] = (int)filter_var($item['required'], FILTER_VALIDATE_BOOLEAN);
			}

			if (!isset($item['values'])) {
				// Not said, so they stay
				$options[] = $option;

				continue;
			}

			$option['product_option_value'] = [];

			$old_values = array_column($old['product_option_value'] ?? [], 'option_value_id', 'product_option_value_id');
			$seen = [];

			foreach ($this->lines($item['values'], $field . 'values', 1000) as $j => $value) {
				$place = $field . 'values.' . $j . '.';
				$id = $this->number($value['id'] ?? 0, $place . 'id');

				if ($id && !isset($old_values[$id])) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', [$place . 'id' => 'this option of the product has no such value, leave it out for a new one']);
				}

				$option_value_id = $this->number($value['option_value_id'] ?? 0, $place . 'option_value_id') ?: (isset($value['value']) || !$id ? $this->named('option_value', $value['value'] ?? '', $place . 'value', $option_id) : $old_values[$id]);

				if ($id && $old_values[$id] != $option_value_id) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', [$place . 'id' => 'is another value, leave it out for a new one']);
				}

				if (isset($seen[$option_value_id]) && !($id && $seen[$option_value_id])) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', [$place . 'value' => 'is there twice']);
				}

				$seen[$option_value_id] = $id;

				$row = ['product_option_value_id' => $id, 'option_value_id' => $option_value_id];

				foreach (['quantity', 'price', 'points', 'weight', 'contents'] as $key) {
					if (!isset($value[$key])) {
						continue;
					}

					if (!is_numeric($value[$key])) {
						$this->fail(422, 'invalid', 'Some fields are not valid.', [$field . 'values.' . $j . '.' . $key => 'must be a number']);
					}

					if (in_array($key, ['price', 'points', 'weight'], true)) {
						$row[$key] = abs($key == 'points' ? $this->number($value[$key], $place . 'points', -2147483647) : (float)$value[$key]);
						$row[$key . '_prefix'] = (float)$value[$key] < 0 ? '-' : '+';
					} else {
						$row[$key] = $key == 'quantity' ? $this->number($value[$key], $field . 'values.' . $j . '.quantity', -2147483647) : (float)$value[$key];
					}
				}

				if (isset($value['subtract'])) {
					$row['subtract'] = (int)filter_var($value['subtract'], FILTER_VALIDATE_BOOLEAN);
				}

				if (isset($value['contents_unit'])) {
					$row['contents_unit'] = is_scalar($value['contents_unit']) ? (string)$value['contents_unit'] : '';
				}

				$option['product_option_value'][] = $row;
			}

			$options[] = $option;
		}

		return $options;
	}

	/**
	 * What a variant is made of: {"Size": "M"} or [{"option_id": 11, "option_value_id": 48}] or with the numbers of the product
	 *
	 * @return array<int, mixed>
	 */
	private function values(mixed $values, int $main_id): array {
		$options = $main_id ? $this->engine()->read([$main_id], ['product_option'])[$main_id]['product_option'] ?? [] : [];

		if (!is_array($values)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['values' => 'must be an object such as {"Size": "M"}']);
		}

		$variant = [];

		foreach ($values as $key => $value) {
			$item = is_array($value) && !array_is_list($value) ? $value : ['option' => $key, 'value' => $value];
			$product_option_id = $this->number($item['product_option_id'] ?? 0, 'values.' . $key . '.product_option_id');
			$option_id = $this->number($item['option_id'] ?? 0, 'values.' . $key . '.option_id') ?: ($product_option_id ? 0 : $this->named('option', $item['option'] ?? '', 'values.' . $key));

			$found = [];

			foreach ($options as $option) {
				if ($product_option_id ? $option['product_option_id'] == $product_option_id : $option['option_id'] == $option_id) {
					$found = $option;
				}
			}

			if (!$found) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['values.' . $key => 'the main product does not have this option']);
			}

			if (!in_array($found['type'], ['select', 'radio', 'checkbox'], true)) {
				$variant[$found['product_option_id']] = $this->text(is_scalar($item['value'] ?? '') ? $item['value'] ?? '' : '');

				continue;
			}

			// Several of a checkbox come as a list, or one after the other as in the answers
			$ids = (array)($variant[$found['product_option_id']] ?? []);

			$product_option_value_id = $this->number($item['product_option_value_id'] ?? 0, 'values.' . $key . '.product_option_value_id');

			foreach (is_array($item['value'] ?? '') && empty($item['option_value_id']) && !$product_option_value_id ? $item['value'] : [$item['value'] ?? ''] as $name) {
				$option_value_id = $this->number($item['option_value_id'] ?? 0, 'values.' . $key . '.option_value_id') ?: ($product_option_value_id ? 0 : $this->named('option_value', $name, 'values.' . $key, $found['option_id']));
				$row = array_find($found['product_option_value'], static fn (array $row): bool => $product_option_value_id ? $row['product_option_value_id'] == $product_option_value_id : $row['option_value_id'] == $option_value_id);

				if (!$row) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', ['values.' . $key => 'the main product does not have this value']);
				}

				$ids[] = (string)$row['product_option_value_id'];
			}

			$ids = array_values(array_unique($ids));

			if (!$ids || (count($ids) > 1 && $found['type'] != 'checkbox')) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['values.' . $key => 'needs one value']);
			}

			$variant[$found['product_option_id']] = $found['type'] == 'checkbox' ? $ids : $ids[0];
		}

		return $variant;
	}

	/**
	 * [{"attribute": "Size > Width", "text": "20 cm"}] or with attribute_id, and {"en-gb": "20 cm"} for each language
	 *
	 * @param array<int, array<string, mixed>> $list
	 *
	 * @return array<int, array<int, string>>
	 */
	private function attributes(array $list): array {
		$languages = $this->languages();
		$attributes = [];

		foreach ($list as $i => $item) {
			$attribute_id = $this->number($item['attribute_id'] ?? 0, 'attributes.' . $i . '.attribute_id') ?: $this->named('attribute', $item['attribute'] ?? '', 'attributes.' . $i . '.attribute');
			$text = $item['text'] ?? '';

			if (is_scalar($text)) {
				$attributes[$attribute_id] = array_fill_keys($languages, $this->text($text));

				continue;
			}

			foreach ((array)$text as $code => $value) {
				if (!isset($languages[$code]) || !is_scalar($value)) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', ['attributes.' . $i . '.text.' . $code => 'unknown language, use one of: ' . implode(', ', array_keys($languages))]);
				}

				$attributes[$attribute_id][$languages[$code]] = $this->text($value);
			}
		}

		return $attributes;
	}

	/**
	 * [{"price": 9.9, "type": "fixed", "sale": true, "customer_group_id": 1, "quantity": 1, "date_start": "2026-01-01", "date_end": null}]
	 *
	 * @param array<int, array<string, mixed>> $list
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function discounts(array $list): array {
		$discounts = [];

		foreach ($list as $i => $item) {
			$field = 'discounts.' . $i . '.';
			$type = $item['type'] ?? 'fixed';

			if (!is_scalar($type) || !isset(self::DISCOUNTS[$type])) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', [$field . 'type' => 'use one of: ' . implode(', ', array_keys(self::DISCOUNTS))]);
			}

			if (!is_numeric($item['price'] ?? null)) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', [$field . 'price' => 'must be a number']);
			}

			$discounts[] = [
				'customer_group_id' => $this->number($item['customer_group_id'] ?? $this->config->get('config_customer_group_id'), $field . 'customer_group_id'),
				'quantity'          => $this->number($item['quantity'] ?? 1, $field . 'quantity', 1),
				'priority'          => $this->number($item['priority'] ?? 1, $field . 'priority'),
				'price'             => (float)$item['price'],
				'type'              => self::DISCOUNTS[$type],
				// More pieces for less is a discount, one piece for less is a sale
				'special'           => (int)(isset($item['sale']) ? filter_var($item['sale'], FILTER_VALIDATE_BOOLEAN) : (int)($item['quantity'] ?? 1) <= 1),
				'date_start'        => is_scalar($item['date_start'] ?? '') ? (string)($item['date_start'] ?? '') : '-',
				'date_end'          => is_scalar($item['date_end'] ?? '') ? (string)($item['date_end'] ?? '') : '-'
			];
		}

		return $discounts;
	}

	/**
	 * ["price", "descriptions.en-gb.name", "images"]: these get the value of the main product again
	 *
	 * @param array<string, mixed> $data what was sent too
	 *
	 * @return array<string, mixed>
	 */
	private function follow(mixed $list, array $data): array {
		$languages = $this->languages();
		$follow = [];

		foreach (is_array($list) ? $list : [$list] as $name) {
			$name = is_scalar($name) ? (string)$name : '';
			$part = explode('.', $name);

			if ($part[0] == 'descriptions' && isset($languages[$part[1] ?? '']) && in_array($part[2] ?? '', self::TEXT, true)) {
				$follow['product_description'][$languages[$part[1]]][$part[2]] = 1;
			} elseif (in_array($name, ['quantity', 'model', 'codes'], true)) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['follow' => 'a variant always has its own ' . $name]);
			} elseif (isset(self::OWN[$name]) || isset(self::FIELDS[$name])) {
				$follow[self::OWN[$name] ?? $name] = 1;
			} else {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['follow' => 'unknown field: ' . mb_substr($name, 0, 64)]);
			}
		}

		if (array_intersect_key($follow, $data)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['follow' => 'send a value for a field or let it follow, not both']);
		}

		return $follow;
	}

	/**
	 * What a variant has by itself, with the names of the API
	 *
	 * @param array<string, mixed> $override
	 *
	 * @return array<int, string>
	 */
	private function own(array $override): array {
		$names = array_flip(self::OWN);
		$own = [];

		foreach (\Fcommerce\System\Library\ProductChange::own($override) as $key => $value) {
			if ($key == 'product_description') {
				foreach ((array)$value as $language_id => $texts) {
					foreach (array_intersect(self::TEXT, array_keys((array)$texts)) as $text) {
						$own[] = 'descriptions.' . $this->code((int)$language_id) . '.' . $text;
					}
				}
			} elseif (isset($names[$key]) || isset(self::FIELDS[$key])) {
				$own[] = $names[$key] ?? $key;
			}
		}

		return $own;
	}

	/**
	 * The product that a line is about: by id, model or a code
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return int 0 when there is none
	 */
	private function match(string $match, array $item): int {
		if ($product_id = $this->number($item['id'] ?? 0, 'id')) {
			if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . $product_id . "'")->num_rows) {
				$this->notFound('Product');
			}

			return $product_id;
		}

		if ($match == 'id') {
			return 0;
		}

		$value = $match == 'model' ? $item['model'] ?? '' : $this->short($match, $item);

		if (!is_scalar($value) || trim((string)$value) === '') {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$match => 'is needed to find the product']);
		}

		$product_ids = array_values(array_unique(array_merge([], ...array_values($this->engine()->findAll($match, $this->both($value))))));

		if (count($product_ids) > 1) {
			$this->fail(409, 'conflict', 'Several products have this ' . $match . ': ' . implode(', ', array_slice($product_ids, 0, 10)) . '.', [$match => 'use the id']);
		}

		return $product_ids[0] ?? 0;
	}

	/**
	 * A code of a line: {"codes": {"SKU": "A-1"}}, or short {"sku": "A-1"} or {"code": "A-1"}
	 *
	 * @param array<string, mixed> $item
	 */
	private function short(string $match, array $item): mixed {
		return (is_array($item['codes'] ?? null) ? $item['codes'][$match] ?? null : null) ?? $item[$match] ?? $item[strtolower($match)] ?? $item['code'] ?? '';
	}

	/**
	 * How to find products: id, model or one of the codes of the shop
	 */
	private function matching(mixed $match): string {
		$codes = array_column($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "identifier`")->rows, 'code');

		foreach (['id', 'model', ...$codes] as $name) {
			if (is_scalar($match) && strcasecmp((string)$match, $name) == 0) {
				return $name;
			}
		}

		$this->fail(422, 'invalid', 'Some fields are not valid.', ['match' => 'use one of: id, model, ' . implode(', ', $codes)]);
	}

	/**
	 * A list of objects, not more than a request may have
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lines(mixed $list, string $field, int $most): array {
		if (!is_array($list) || !array_is_list($list) || array_filter($list, static fn (mixed $item): bool => !is_array($item))) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => 'must be a list of objects']);
		}

		if (count($list) > $most) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => 'has ' . count($list) . ', the most is ' . $most]);
		}

		return $list;
	}

	/**
	 * Something the shop has, by its name in any language
	 */
	private function named(string $kind, mixed $name, string $field, int $parent = 0): int {
		$this->found ??= new \Fcommerce\System\Library\ProductNames($this->registry);

		$id = is_scalar($name) ? $this->found->find($kind, (string)$name, $parent) : 0;

		if ($id <= 0) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => $id ? 'several have this name, use the id' : 'unknown name, use one of the shop or its id']);
		}

		return $id;
	}

	/**
	 * @param array<string, mixed> $query
	 *
	 * @return array<int, string>
	 */
	private function included(array $query): array {
		$include = array_filter(array_map('trim', explode(',', is_scalar($query['include'] ?? '') ? (string)($query['include'] ?? '') : '')));

		if ($unknown = array_diff($include, self::INCLUDE)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['include' => 'unknown: ' . mb_substr((string)reset($unknown), 0, 64) . ', use any of: ' . implode(', ', self::INCLUDE)]);
		}

		return $include;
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
					if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => -2147483647, 'max_range' => 2147483647]]) === false) {
						$errors[$name] = 'must be a whole number';
						break;
					}
					$fields[$name] = (int)$value;
					break;
				case 'float':
					if (!is_numeric($value)) {
						$errors[$name] = 'must be a number';
						break;
					}
					$fields[$name] = (float)$value;
					break;
				case 'bool':
					$fields[$name] = (int)filter_var($value, FILTER_VALIDATE_BOOLEAN);
					break;
				case 'date':
					// The answers have null for none
					$value ??= '0000-00-00';

					if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
						$errors[$name] = 'must be a date like 2026-12-31';
						break;
					}
					$fields[$name] = $value;
					break;
				default:
					if (!is_scalar($value ?? '')) {
						$errors[$name] = 'must be text';
						break;
					}
					$fields[$name] = $this->text($name == 'model' ? $value : mb_substr(trim((string)$value), 0, \Fcommerce\System\Library\ProductChange::COLUMNS[$name][1], 'UTF-8'));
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
	 * Safety details that were sent, checked
	 *
	 * @return array<string, mixed>
	 */
	private function safety(mixed $input): array {
		if (!is_array($input)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['safety' => 'must be an object']);
		}

		$current = [];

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
			$current['guarantee_years'] = $this->number($input['guarantee_years'], 'safety.guarantee_years');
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
	 * {"SKU": "A-1", "EAN": "..."}, checked
	 *
	 * @return array<string, string>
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

			$rows[(string)$code] = $this->text(is_scalar($value) ? $value : '');
		}

		return $rows;
	}

	/**
	 * ["catalog/a.jpg", ...], checked
	 *
	 * @return array<int, string>
	 */
	private function images(mixed $images): array {
		if (!is_array($images)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['images' => 'must be a list of image paths']);
		}

		return array_map(fn (mixed $image): string => $this->text(is_scalar($image) ? $image : ''), array_values($images));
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

		foreach ($this->lines($list, 'seo_urls', 1000) as $i => $item) {
			$code = $item['language'] ?? $this->defaultCode();

			if (!is_string($code) || !isset($languages[$code])) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['seo_urls.' . $i . '.language' => 'unknown language']);
			}

			$store_id = $this->number($item['store_id'] ?? 0, 'seo_urls.' . $i . '.store_id');

			if ($store_id && !isset($seo[$store_id]) && !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "store` WHERE `store_id` = '" . $store_id . "'")->num_rows) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['seo_urls.' . $i . '.store_id' => 'unknown store']);
			}

			$seo[$store_id][$languages[$code]] = $this->keyword(is_scalar($item['keyword'] ?? '') ? (string)($item['keyword'] ?? '') : '', $store_id, 'seo_urls.' . $i . '.keyword', 'product_id', $product_id);
		}

		return $seo;
	}

	/**
	 * Database rows to API objects
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param bool                             $full    everything about one product
	 * @param array<int, string>               $include or these parts in a list
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function format(array $rows, bool $full = false, array $include = []): array {
		if (!$rows) {
			return [];
		}

		$show = array_fill_keys($full ? array_diff(self::INCLUDE, ['variants']) : $include, true);

		$parts = ['product_description', 'product_code', 'product_category', ...array_values(array_intersect_key(self::OWN + ['seo_urls' => 'product_seo_url', 'options' => 'product_option'], $show))];

		$states = $this->engine()->read(array_map(static fn (array $row): int => (int)$row['product_id'], $rows), $parts);

		$variants = [];

		if (in_array('variants', $include, true)) {
			$found = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product` WHERE `master_id` IN (" . implode(',', array_keys($states)) . ") ORDER BY `product_id`")->rows;

			foreach ($this->format($found, false, array_values(array_diff($include, ['variants', 'options']))) as $item) {
				$variants[$item['main_id']][] = $item;
			}
		}

		$names = $this->names($rows, $states, isset($show['options']), isset($show['attributes']));
		$data = [];

		foreach ($rows as $row) {
			$id = (int)$row['product_id'];
			$state = $states[$id];
			$descriptions = [];

			foreach ($state['product_description'] as $language_id => $texts) {
				$descriptions[$this->code($language_id)] = array_map([$this, 'plain'], array_replace(array_flip(self::TEXT), $texts));
			}

			$item = [
				'id'              => $id,
				'main_id'         => (int)$row['master_id'],
				'model'           => $this->plain($row['model']),
				'codes'           => (object)array_map([$this, 'plain'], $state['product_code']),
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
				'descriptions'    => (object)$descriptions,
				'categories'      => $state['product_category'],
				'date_added'      => $this->date($row['date_added']),
				'date_modified'   => $this->date($row['date_modified'])
			];

			if (isset($show['stores'])) {
				$item['stores'] = $state['product_store'];
			}

			if (isset($show['images'])) {
				$item['images'] = array_map([$this, 'plain'], $state['product_image']);
			}

			if (isset($show['seo_urls'])) {
				$item['seo_urls'] = [];

				foreach ($state['product_seo_url'] as $store_id => $languages) {
					foreach ($languages as $language_id => $keyword) {
						$item['seo_urls'][] = ['store_id' => $store_id, 'language' => $this->code($language_id), 'keyword' => $keyword];
					}
				}
			}

			if ($item['main_id']) {
				$item['values'] = $names['values'][$id] ?? [];
				$item['own'] = $this->own($state['override']);
			} elseif (isset($show['options'])) {
				$item['options'] = array_map(fn (array $option): array => $this->formatOption($option, $names), $state['product_option']);
			}

			if (isset($show['attributes'])) {
				$item['attributes'] = [];

				foreach ($state['product_attribute'] as $attribute_id => $texts) {
					$text = [];

					foreach ($texts as $language_id => $value) {
						$text[$this->code($language_id)] = $this->plain($value);
					}

					$item['attributes'][] = ['attribute_id' => $attribute_id, 'attribute' => $names['attribute'][$attribute_id] ?? '', 'text' => (object)$text];
				}
			}

			if (isset($show['filters'])) {
				$item['filters'] = $state['product_filter'];
			}

			if (isset($show['discounts'])) {
				$item['discounts'] = array_map(static fn (array $row): array => [
					'customer_group_id' => $row['customer_group_id'],
					'quantity'          => $row['quantity'],
					'priority'          => $row['priority'],
					'price'             => (float)$row['price'],
					'type'              => (string)array_search($row['type'], self::DISCOUNTS, true),
					'sale'              => (bool)$row['special'],
					'date_start'        => str_starts_with($row['date_start'], '0000') ? null : $row['date_start'],
					'date_end'          => str_starts_with($row['date_end'], '0000') ? null : $row['date_end']
				], $state['product_discount']);
			}

			if (isset($show['related'])) {
				$item['related'] = $state['product_related'];
			}

			if (in_array('variants', $include, true) && !$item['main_id']) {
				$item['variants'] = $variants[$id] ?? [];
			}

			if ($full) {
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

	/**
	 * @param array<string, mixed>                    $option
	 * @param array<string, array<int|string, mixed>> $names
	 *
	 * @return array<string, mixed>
	 */
	private function formatOption(array $option, array $names): array {
		$signed = static fn (array $value, string $key): float => (float)$value[$key] * ($value[$key . '_prefix'] == '-' ? -1 : 1);

		return [
			'id'        => $option['product_option_id'],
			'option_id' => $option['option_id'],
			'option'    => $names['option'][$option['option_id']] ?? '',
			'type'      => $option['type'],
			'required'  => (bool)$option['required'],
			'value'     => $this->plain($option['value']),
			'values'    => array_map(static fn (array $value): array => [
				'id'              => $value['product_option_value_id'],
				'option_value_id' => $value['option_value_id'],
				'value'           => $names['option_value'][$value['option_value_id']] ?? '',
				'quantity'        => $value['quantity'],
				'subtract'        => (bool)$value['subtract'],
				'price'           => $signed($value, 'price'),
				'points'          => (int)$signed($value, 'points'),
				'weight'          => $signed($value, 'weight'),
				'contents'        => (float)$value['contents'],
				'contents_unit'   => $value['contents_unit']
			], $option['product_option_value'])
		];
	}

	/**
	 * Names of options and attributes in the language of the shop, and what variants are made of
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param array<int, array<string, mixed>> $states
	 * @param bool                             $options
	 * @param bool                             $attributes
	 *
	 * @return array<string, array<int|string, mixed>>
	 */
	private function names(array $rows, array $states, bool $options, bool $attributes): array {
		$language_id = (int)$this->config->get('config_language_id');
		$names = ['option' => [], 'option_value' => [], 'attribute' => [], 'values' => []];

		$variants = array_filter($rows, static fn (array $row): bool => (bool)$row['master_id']);

		if (($options && array_filter(array_column($states, 'product_option'))) || $variants) {
			foreach (['option', 'option_value'] as $table) {
				$names[$table] = array_map([$this, 'plain'], array_column($this->db->query("SELECT `" . $table . "_id` AS `id`, `name` FROM `" . DB_PREFIX . $table . "_description` WHERE `language_id` = '" . $language_id . "'")->rows, 'name', 'id'));
			}
		}

		if ($attributes && array_filter(array_column($states, 'product_attribute'))) {
			$names['attribute'] = array_map([$this, 'plain'], array_column($this->db->query("SELECT `a`.`attribute_id` AS `id`, CONCAT(`agd`.`name`, ' > ', `ad`.`name`) AS `name` FROM `" . DB_PREFIX . "attribute` `a` INNER JOIN `" . DB_PREFIX . "attribute_description` `ad` ON (`ad`.`attribute_id` = `a`.`attribute_id` AND `ad`.`language_id` = '" . $language_id . "') INNER JOIN `" . DB_PREFIX . "attribute_group_description` `agd` ON (`agd`.`attribute_group_id` = `a`.`attribute_group_id` AND `agd`.`language_id` = '" . $language_id . "')")->rows, 'name', 'id'));
		}

		if ($variants) {
			$found = [];

			foreach ($this->engine()->read(array_column($variants, 'master_id'), ['product_option']) as $master) {
				foreach ($master['product_option'] as $option) {
					$found[$option['product_option_id']] = $option;
				}
			}

			foreach ($variants as $row) {
				foreach ($states[(int)$row['product_id']]['variant'] as $product_option_id => $values) {
					$option = $found[$product_option_id] ?? [];

					if (!$option || $values === '' || $values === []) {
						continue;
					}

					$known = array_column($option['product_option_value'], 'option_value_id', 'product_option_value_id');

					foreach ((array)$values as $value) {
						$choice = isset($known[$value]);

						$names['values'][(int)$row['product_id']][] = [
							'product_option_id' => (int)$product_option_id,
							'option_id'         => $option['option_id'],
							'option'            => $names['option'][$option['option_id']] ?? ''
						] + ($choice ? ['product_option_value_id' => (int)$value, 'option_value_id' => $known[$value], 'value' => $names['option_value'][$known[$value]] ?? ''] : ['value' => $this->plain((string)$value)]);
					}
				}
			}
		}

		return $names;
	}
}
