<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Option
 *
 * /v1/options, with their values
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Option extends Resource {
	public const TYPES = ['select', 'radio', 'checkbox', 'text', 'textarea', 'file', 'date', 'time', 'datetime'];
	private const CHOICE = ['select', 'radio', 'checkbox'];

	/**
	 * @param array<string, mixed> $query search, type, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$where = ['1'];

		if (($query['search'] ?? '') !== '') {
			$where[] = "`option_id` IN (SELECT `option_id` FROM `" . DB_PREFIX . "option_description` WHERE `name` LIKE '%" . $this->db->escape($this->text($query['search'])) . "%')";
		}

		if (($query['type'] ?? '') !== '') {
			$where[] = "`type` = '" . $this->db->escape((string)$query['type']) . "'";
		}

		$sql = " FROM `" . DB_PREFIX . "option` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT *" . $sql . " ORDER BY `sort_order`, `option_id` LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing(array_map([$this, 'format'], $rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $option_id): array {
		return ['data' => $this->format($this->row($option_id))];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$data = $this->data($body, []);

		return $this->get($this->model_catalog_option->addOption($data));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $option_id, array $body): array {
		return $this->engine()->transaction(function () use ($option_id, $body): array {
			// A partial update carries forward values from the same locked version that it rewrites.
			$data = $this->data($body, $this->row($option_id, true));

			$this->model_catalog_option->editOption($option_id, $data);

			return $this->get($option_id);
		});
	}

	public function delete(int $option_id): void {
		$this->engine()->transaction(function () use ($option_id): void {
			$this->row($option_id, true);

			$total = (int)$this->db->query("SELECT COUNT(DISTINCT `product_id`) AS `total` FROM `" . DB_PREFIX . "product_option` WHERE `option_id` = '" . $option_id . "'")->row['total'];

			if ($total) {
				$this->fail(409, 'in_use', 'Option is still used by ' . $total . ' products.');
			}

			$this->load->model('catalog/option');

			$this->model_catalog_option->deleteOption($option_id);
		});
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $body, array $row): array {
		$this->load->model('catalog/option');

		$option_id = (int)($row['option_id'] ?? 0);
		$type = (string)($body['type'] ?? $row['type'] ?? 'select');

		if (!in_array($type, self::TYPES, true)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['type' => 'use one of: ' . implode(', ', self::TYPES)]);
		}

		$descriptions = [];

		foreach ($option_id ? $this->model_catalog_option->getDescriptions($option_id) : [] as $language_id => $description) {
			$descriptions[$language_id] = ['name' => $description['name']];
		}

		$have = array_column($option_id ? $this->model_catalog_option->getValueDescriptions($option_id) : [], null, 'option_value_id');

		$data = [
			'type'               => $type,
			'validation'         => isset($body['validation']) ? $this->text($body['validation']) : ($row['validation'] ?? ''),
			'sort_order'         => (int)($body['sort_order'] ?? $row['sort_order'] ?? 0),
			'option_description' => $this->texts($body, $descriptions, 128),
			'option_value'       => array_values($have)
		];

		if (isset($body['values'])) {
			if (!is_array($body['values'])) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['values' => 'must be a list']);
			}

			$data['option_value'] = [];
			$left = $have;

			foreach (array_values($body['values']) as $i => $value) {
				$value = is_array($value) ? $value : ['name' => $value];
				$id = $this->number($value['id'] ?? 0, 'values.' . $i . '.id');
				$old = $left[$id] ?? [];

				if ($id && !$old) {
					$this->fail(422, 'invalid', 'Some fields are not valid.', ['values.' . $i . '.id' => isset($have[$id]) ? 'is there twice' : 'no such value in this option']);
				}

				unset($left[$id]);

				$data['option_value'][] = [
					'option_value_id'          => (int)($old['option_value_id'] ?? 0),
					'image'                    => isset($value['image']) ? $this->text($value['image']) : ($old['image'] ?? ''),
					'sort_order'               => (int)($value['sort_order'] ?? $old['sort_order'] ?? $i),
					'option_value_description' => $this->texts($value, $old['option_value_description'] ?? [], 128, 'values.' . $i . '.')
				];
			}

			$gone = array_diff(array_keys($have), array_column($data['option_value'], 'option_value_id'));

			if ($gone) {
				$total = (int)$this->db->query("SELECT COUNT(DISTINCT `product_id`) AS `total` FROM `" . DB_PREFIX . "product_option_value` WHERE `option_value_id` IN (" . implode(',', array_map('intval', $gone)) . ")")->row['total'];

				if ($total) {
					$this->fail(409, 'in_use', 'A value that is not in the list is still used by ' . $total . ' products.', ['values' => 'send all values that are used, with their id']);
				}
			}
		}

		if (in_array($type, self::CHOICE, true) && !$data['option_value']) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['values' => 'this type needs at least one value']);
		}

		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $option_id, bool $lock = false): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "option` WHERE `option_id` = '" . $option_id . "'" . ($lock ? " FOR UPDATE" : ""))->row;

		if (!$row) {
			$this->notFound('Option');
		}

		return $row;
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function format(array $row): array {
		$this->load->model('catalog/option');

		$option_id = (int)$row['option_id'];

		return [
			'id'           => $option_id,
			'type'         => $row['type'],
			'validation'   => $this->plain($row['validation']),
			'sort_order'   => (int)$row['sort_order'],
			'descriptions' => $this->byLanguage($this->model_catalog_option->getDescriptions($option_id)),
			'values'       => array_map(fn (array $value): array => [
				'id'           => (int)$value['option_value_id'],
				'image'        => $this->plain($value['image']),
				'sort_order'   => (int)$value['sort_order'],
				'descriptions' => $this->byLanguage($value['option_value_description'])
			], $this->model_catalog_option->getValueDescriptions($option_id))
		];
	}
}
