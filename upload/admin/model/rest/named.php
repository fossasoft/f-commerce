<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Named
 *
 * Small lists that products refer to: attributes, filters and their groups. Each has a name in every language, a place in the list
 * and perhaps a group.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
abstract class Named extends Resource {
	/**
	 * The table, which is also the name of the admin's model
	 */
	protected const TABLE = '';
	protected const LABEL = '';
	/**
	 * Table of the group it belongs to
	 */
	protected const GROUP = '';
	/**
	 * What may not lose it: table and what to call its rows
	 */
	protected const USED = [];

	/**
	 * @param array<string, mixed> $query search, group_id, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$id = static::TABLE . '_id';
		$where = ['1'];

		if (($query['search'] ?? '') !== '') {
			$where[] = "`" . $id . "` IN (SELECT `" . $id . "` FROM `" . DB_PREFIX . static::TABLE . "_description` WHERE `name` LIKE '%" . $this->db->escape($this->text($query['search'])) . "%')";
		}

		if (static::GROUP && ($query['group_id'] ?? '') !== '') {
			$where[] = "`" . static::GROUP . "_id` = '" . (int)$query['group_id'] . "'";
		}

		$sql = " FROM `" . DB_PREFIX . static::TABLE . "` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT *" . $sql . " ORDER BY " . (static::GROUP ? "`" . static::GROUP . "_id`, " : "") . "`sort_order`, `" . $id . "` LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing($this->format($rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $id): array {
		return ['data' => $this->format([$this->row($id)])[0]];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$this->load->model('catalog/' . static::TABLE);

		return $this->get($this->{'model_catalog_' . static::TABLE}->{'add' . $this->method()}($this->data($body, [])));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $id, array $body): array {
		$row = $this->row($id);

		$this->load->model('catalog/' . static::TABLE);

		$this->{'model_catalog_' . static::TABLE}->{'edit' . $this->method()}($id, $this->data($body, $row + ['descriptions' => $this->names([$id])[$id] ?? []]));

		return $this->get($id);
	}

	public function delete(int $id): void {
		$this->row($id);

		foreach (static::USED as $table => $what) {
			$total = (int)$this->db->query("SELECT COUNT(DISTINCT `" . ($table == 'product_attribute' ? 'product_id' : $table . '_id') . "`) AS `total` FROM `" . DB_PREFIX . $table . "` WHERE `" . static::TABLE . "_id` = '" . $id . "'")->row['total'];

			if ($total) {
				$this->fail(409, 'in_use', static::LABEL . ' is still used by ' . $total . ' ' . $what . '.');
			}
		}

		$this->load->model('catalog/' . static::TABLE);

		$this->{'model_catalog_' . static::TABLE}->{'delete' . $this->method()}($id);
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $row  as it is now
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $body, array $row): array {
		$data = [
			static::TABLE . '_description' => $this->texts($body, $row['descriptions'] ?? [], 64),
			'sort_order'                   => (int)($body['sort_order'] ?? $row['sort_order'] ?? 0)
		];

		if (static::GROUP) {
			$group_id = (int)($body['group_id'] ?? $row[static::GROUP . '_id'] ?? 0);

			if (!$group_id || !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . static::GROUP . "` WHERE `" . static::GROUP . "_id` = '" . $group_id . "'")->num_rows) {
				$this->fail(422, 'invalid', 'Some fields are not valid.', ['group_id' => 'no such group']);
			}

			$data[static::GROUP . '_id'] = $group_id;
		}

		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . static::TABLE . "` WHERE `" . static::TABLE . "_id` = '" . $id . "'")->row;

		if (!$row) {
			$this->notFound(static::LABEL);
		}

		return $row;
	}

	/**
	 * @param array<int, int> $ids
	 *
	 * @return array<int, array<int, array<string, string>>> [id => [language_id => ['name' => ...]]]
	 */
	private function names(array $ids): array {
		$names = [];

		foreach ($ids ? $this->db->query("SELECT * FROM `" . DB_PREFIX . static::TABLE . "_description` WHERE `" . static::TABLE . "_id` IN (" . implode(',', array_map('intval', $ids)) . ")")->rows : [] as $row) {
			$names[(int)$row[static::TABLE . '_id']][(int)$row['language_id']] = ['name' => $row['name']];
		}

		return $names;
	}

	/**
	 * attribute_group is AttributeGroup in the methods of the model
	 */
	private function method(): string {
		return str_replace('_', '', ucwords(static::TABLE, '_'));
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function format(array $rows): array {
		$names = $this->names(array_column($rows, static::TABLE . '_id'));

		return array_map(function (array $row) use ($names): array {
			$id = (int)$row[static::TABLE . '_id'];

			return ['id' => $id] + (static::GROUP ? ['group_id' => (int)$row[static::GROUP . '_id']] : []) + ['sort_order' => (int)$row['sort_order'], 'descriptions' => $this->byLanguage($names[$id] ?? [])];
		}, $rows);
	}
}
