<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Manufacturer
 *
 * /v1/manufacturers (brands)
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Manufacturer extends Resource {
	/**
	 * @param array<string, mixed> $query search, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$sql = " FROM `" . DB_PREFIX . "manufacturer`" . (($query['search'] ?? '') !== '' ? " WHERE `name` LIKE '%" . $this->db->escape($this->text($query['search'])) . "%'" : "");
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT *" . $sql . " ORDER BY `sort_order`, `name` LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing(array_map([$this, 'format'], $rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $manufacturer_id): array {
		$item = $this->format($this->row($manufacturer_id));

		$this->load->model('catalog/manufacturer');

		$item['stores'] = array_map('intval', $this->model_catalog_manufacturer->getStores($manufacturer_id));
		$item['seo_urls'] = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'manufacturer_id' AND `value` = '" . (int)$manufacturer_id . "'")->rows as $seo) {
			$item['seo_urls'][] = ['store_id' => (int)$seo['store_id'], 'language' => $this->code((int)$seo['language_id']), 'keyword' => $seo['keyword']];
		}

		return ['data' => $item];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$data = $this->data($body, ['name' => '', 'image' => '', 'sort_order' => 0, 'manufacturer_store' => [0], 'manufacturer_layout' => [], 'manufacturer_seo_url' => []], '');

		$this->load->model('catalog/manufacturer');

		return $this->get($this->model_catalog_manufacturer->addManufacturer($data));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $manufacturer_id, array $body): array {
		$row = $this->row($manufacturer_id);

		$this->load->model('catalog/manufacturer');
		$this->load->model('design/seo_url');

		$current = [
			'name'                 => $row['name'],
			'image'                => $row['image'],
			'sort_order'           => (int)$row['sort_order'],
			'manufacturer_store'   => $this->model_catalog_manufacturer->getStores($manufacturer_id),
			'manufacturer_layout'  => $this->model_catalog_manufacturer->getLayouts($manufacturer_id),
			'manufacturer_seo_url' => $this->model_design_seo_url->getSeoUrlsByKeyValue('manufacturer_id', (string)$manufacturer_id)
		];

		$this->model_catalog_manufacturer->editManufacturer($manufacturer_id, $this->data($body, $current, (string)$manufacturer_id));

		return $this->get($manufacturer_id);
	}

	public function delete(int $manufacturer_id): void {
		$this->row($manufacturer_id);
		$this->load->model('catalog/manufacturer');
		$this->model_catalog_manufacturer->deleteManufacturer($manufacturer_id);
	}

	/**
	 * Request merged into the current values, checked
	 *
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $body, array $data, string $id): array {
		if (isset($body['name'])) {
			$data['name'] = $this->text($body['name']);
		}

		if (!fc_validate_length($this->plain($data['name']), 1, 64)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['name' => 'needs 1 to 64 characters']);
		}

		if (isset($body['image'])) {
			$data['image'] = $this->text($body['image']);
		}

		if (isset($body['sort_order'])) {
			$data['sort_order'] = (int)$body['sort_order'];
		}

		foreach (['maker_id', 'responsible_id'] as $key) {
			if (isset($body[$key])) {
				$data[$key] = $this->contact($body[$key], $key);
			}
		}

		if (isset($body['stores'])) {
			$data['manufacturer_store'] = $this->ids($body['stores'], 'stores');
		}

		$languages = $this->languages();

		foreach ($body['seo_urls'] ?? [] as $i => $item) {
			$code = $item['language'] ?? $this->defaultCode();

			if (!isset($languages[$code])) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['seo_urls.' . $i . '.language' => 'unknown language']);
			}

			$store_id = (int)($item['store_id'] ?? 0);
			$data['manufacturer_seo_url'][$store_id][$languages[$code]] = $this->keyword((string)($item['keyword'] ?? ''), $store_id, 'seo_urls.' . $i . '.keyword', 'manufacturer_id', $id);
		}

		foreach ($data['manufacturer_store'] as $store_id) {
			foreach ($languages as $language_id) {
				$data['manufacturer_seo_url'][$store_id][$language_id] ??= $this->slug($data['name'], (int)$store_id, $language_id, 'manufacturer_id', $id);
			}
		}

		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $manufacturer_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "manufacturer` WHERE `manufacturer_id` = '" . (int)$manufacturer_id . "'")->row;

		if (!$row) {
			$this->notFound('Manufacturer');
		}

		return $row;
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function format(array $row): array {
		return ['id' => (int)$row['manufacturer_id'], 'name' => $this->plain($row['name']), 'image' => $this->plain($row['image']), 'sort_order' => (int)$row['sort_order'], 'maker_id' => (int)$row['maker_id'], 'responsible_id' => (int)$row['responsible_id']];
	}
}
