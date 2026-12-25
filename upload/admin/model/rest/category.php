<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Category
 *
 * /v1/categories. Saved with the admin's category model, so paths and SEO
 * keywords of sub-categories stay right.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Category extends Resource {
	private const TEXT = ['name', 'description', 'meta_title', 'meta_description', 'meta_keyword'];

	/**
	 * @param array<string, mixed> $query search, parent_id, status, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$where = ['1'];

		if (($query['search'] ?? '') !== '') {
			$where[] = "`c`.`category_id` IN (SELECT `category_id` FROM `" . DB_PREFIX . "category_description` WHERE `name` LIKE '%" . $this->db->escape($this->text($query['search'])) . "%')";
		}

		if (isset($query['parent_id']) && $query['parent_id'] !== '') {
			$where[] = "`c`.`parent_id` = '" . (int)$query['parent_id'] . "'";
		}

		if (isset($query['status']) && $query['status'] !== '') {
			$where[] = "`c`.`status` = '" . (int)filter_var($query['status'], FILTER_VALIDATE_BOOLEAN) . "'";
		}

		$sql = " FROM `" . DB_PREFIX . "category` `c` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT `c`.*" . $sql . " ORDER BY `c`.`parent_id`, `c`.`sort_order`, `c`.`category_id` LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing($this->format($rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $category_id): array {
		return ['data' => $this->format([$this->row($category_id)], true)[0]];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$descriptions = $this->descriptions($body['descriptions'] ?? null, self::TEXT, true);
		$parent_id = $this->parent($body['parent_id'] ?? 0, 0);
		$stores = isset($body['stores']) ? $this->ids($body['stores'], 'stores') : [0];

		$data = [
			'image'                => $this->text($body['image'] ?? ''),
			'parent_id'            => $parent_id,
			'sort_order'           => (int)($body['sort_order'] ?? 0),
			'status'               => (int)filter_var($body['status'] ?? true, FILTER_VALIDATE_BOOLEAN),
			'safety_exempt'        => (int)filter_var($body['safety_exempt'] ?? false, FILTER_VALIDATE_BOOLEAN),
			'category_description' => $descriptions,
			'category_store'       => $stores,
			'category_seo_url'     => []
		];

		$seo = $this->seo($body['seo_urls'] ?? []);

		foreach ($stores as $store_id) {
			foreach ($this->languages() as $language_id) {
				$data['category_seo_url'][$store_id][$language_id] = $seo[$store_id][$language_id] ?? $this->slug($descriptions[$language_id]['name'], $store_id, $language_id);
			}
		}

		$this->load->model('catalog/category');

		return $this->get($this->model_catalog_category->addCategory($data));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $category_id, array $body): array {
		$row = $this->row($category_id);

		$this->load->model('catalog/category');
		$this->load->model('design/seo_url');

		$data = [
			'image'                => isset($body['image']) ? $this->text($body['image']) : $row['image'],
			'parent_id'            => array_key_exists('parent_id', $body) ? $this->parent($body['parent_id'], $category_id) : (int)$row['parent_id'],
			'sort_order'           => isset($body['sort_order']) ? (int)$body['sort_order'] : (int)$row['sort_order'],
			'status'               => isset($body['status']) ? (int)filter_var($body['status'], FILTER_VALIDATE_BOOLEAN) : (int)$row['status'],
			'safety_exempt'        => isset($body['safety_exempt']) ? (int)filter_var($body['safety_exempt'], FILTER_VALIDATE_BOOLEAN) : (int)$row['safety_exempt'],
			'category_description' => $this->model_catalog_category->getDescriptions($category_id),
			'category_filter'      => $this->model_catalog_category->getFilters($category_id),
			'category_store'       => isset($body['stores']) ? $this->ids($body['stores'], 'stores') : $this->model_catalog_category->getStores($category_id),
			'category_layout'      => $this->model_catalog_category->getLayouts($category_id),
			'category_seo_url'     => []
		];

		if (isset($body['descriptions'])) {
			$data['category_description'] = $this->descriptions($body['descriptions'], self::TEXT, false, $data['category_description']) + $data['category_description'];
		}

		// The admin form edits the last part of each keyword: parent keywords are added when saving
		foreach ($this->model_design_seo_url->getSeoUrlsByKeyValue('path', $this->model_catalog_category->getPath($category_id)) as $store_id => $keywords) {
			foreach ($keywords as $language_id => $keyword) {
				$data['category_seo_url'][$store_id][$language_id] = substr($keyword, (int)strrpos('/' . $keyword, '/'));
			}
		}

		$seo = isset($body['seo_urls']) ? $this->seo($body['seo_urls'], $this->model_catalog_category->getPath($category_id)) : [];

		foreach ($data['category_store'] as $store_id) {
			foreach ($this->languages() as $language_id) {
				$data['category_seo_url'][$store_id][$language_id] = $seo[$store_id][$language_id] ?? $data['category_seo_url'][$store_id][$language_id] ?? $this->slug($data['category_description'][$language_id]['name'] ?? 'category', $store_id, $language_id);
			}
		}

		$this->model_catalog_category->editCategory($category_id, $data);

		return $this->get($category_id);
	}

	public function delete(int $category_id): void {
		$this->row($category_id);
		$this->load->model('catalog/category');
		$this->model_catalog_category->deleteCategory($category_id);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $category_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category` WHERE `category_id` = '" . (int)$category_id . "'")->row;

		if (!$row) {
			$this->notFound('Category');
		}

		return $row;
	}

	/**
	 * A parent that exists and is not the category itself or one of its children
	 */
	private function parent(mixed $parent_id, int $category_id): int {
		$parent_id = (int)$parent_id;

		if (!$parent_id) {
			return 0;
		}

		if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "category` WHERE `category_id` = '" . $parent_id . "'")->num_rows) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['parent_id' => 'no such category']);
		}

		if ($category_id && $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . $parent_id . "' AND `path_id` = '" . (int)$category_id . "'")->num_rows) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['parent_id' => 'cannot be the category itself or one of its sub-categories']);
		}

		return $parent_id;
	}

	/**
	 * @return array<int, array<int, string>> [store_id][language_id] => keyword (last part only)
	 */
	private function seo(mixed $list, string $path = ''): array {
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

			$keyword = (string)($item['keyword'] ?? '');

			if (str_contains($keyword, '/')) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['seo_urls.' . $i . '.keyword' => 'give only the last part: parent keywords are added for you']);
			}

			$store_id = (int)($item['store_id'] ?? 0);
			$seo[$store_id][$languages[$code]] = $this->keyword($keyword, $store_id, 'seo_urls.' . $i . '.keyword', 'path', $path);
		}

		return $seo;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function format(array $rows, bool $full = false): array {
		if (!$rows) {
			return [];
		}

		$ids = implode(',', array_map(fn ($row) => (int)$row['category_id'], $rows));
		$extra = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "category_description` WHERE `category_id` IN (" . $ids . ")")->rows as $row) {
			$extra[$row['category_id']]['descriptions'][$this->code((int)$row['language_id'])] = array_map([$this, 'plain'], array_intersect_key($row, array_flip(self::TEXT)));
		}

		foreach ($this->db->query("SELECT `cp`.`category_id`, GROUP_CONCAT(`cp`.`path_id` ORDER BY `cp`.`level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` IN (" . $ids . ") GROUP BY `cp`.`category_id`")->rows as $row) {
			$extra[$row['category_id']]['path'] = $row['path'];
		}

		if ($full) {
			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "category_to_store` WHERE `category_id` IN (" . $ids . ")")->rows as $row) {
				$extra[$row['category_id']]['stores'][] = (int)$row['store_id'];
			}

			foreach ($rows as $row) {
				$path = $extra[$row['category_id']]['path'] ?? '';

				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'path' AND `value` = '" . $this->db->escape($path) . "'")->rows as $seo) {
					$extra[$row['category_id']]['seo_urls'][] = ['store_id' => (int)$seo['store_id'], 'language' => $this->code((int)$seo['language_id']), 'keyword' => $seo['keyword']];
				}
			}
		}

		$data = [];

		foreach ($rows as $row) {
			$id = (int)$row['category_id'];

			$item = [
				'id'           => $id,
				'parent_id'    => (int)$row['parent_id'],
				'path'         => $extra[$id]['path'] ?? (string)$id,
				'image'        => $this->plain($row['image']),
				'sort_order'   => (int)$row['sort_order'],
				'status'       => (bool)$row['status'],
				'safety_exempt' => (bool)$row['safety_exempt'],
				'descriptions' => (object)($extra[$id]['descriptions'] ?? [])
			];

			if ($full) {
				$item['stores'] = $extra[$id]['stores'] ?? [];
				$item['seo_urls'] = $extra[$id]['seo_urls'] ?? [];
			}

			$data[] = $item;
		}

		return $data;
	}
}
