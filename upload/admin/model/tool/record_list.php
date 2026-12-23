<?php
namespace Fcommerce\Admin\Model\Tool;

class RecordList extends \Fcommerce\System\Engine\Model {
	public function getLists(): array {
		return $this->db->query("SELECT `list_id`, `name`, `colour` FROM `" . DB_PREFIX . "record_list` ORDER BY `name`, `list_id`")->rows;
	}

	public function saveList(int $list_id, string $name, string $colour): void {
		$values = "`name` = '" . $this->db->escape($name) . "', `colour` = '" . $this->db->escape($colour) . "'";

		if ($list_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "record_list` SET " . $values . " WHERE `list_id` = '" . $list_id . "'");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "record_list` SET " . $values);
		}
	}

	public function deleteList(int $list_id): void {
		$this->db->query("DELETE l, m FROM `" . DB_PREFIX . "record_list` l LEFT JOIN `" . DB_PREFIX . "record_list_member` m ON (l.`list_id` = m.`list_id`) WHERE l.`list_id` = '" . $list_id . "'");
	}

	/**
	 * Fetch memberships for all records on the current page in one query.
	 */
	public function getMemberships(string $type, array $ids): array {
		$ids = array_unique(array_filter(array_map('intval', $ids)));

		if (!$ids || !in_array($type, ['order', 'customer'], true)) {
			return [];
		}

		$rows = $this->db->query("SELECT m.`record_id`, l.`list_id`, l.`name`, l.`colour` FROM `" . DB_PREFIX . "record_list_member` m JOIN `" . DB_PREFIX . "record_list` l ON (l.`list_id` = m.`list_id`) WHERE m.`record_type` = '" . $type . "' AND m.`record_id` IN (" . implode(',', $ids) . ") ORDER BY l.`name`, l.`list_id`")->rows;
		$memberships = [];

		foreach ($rows as $row) {
			$memberships[$row['record_id']][] = $row;
		}

		return $memberships;
	}

	public function assign(string $type, int $record_id, int $list_id, bool $add): void {
		if (!in_array($type, ['order', 'customer'], true)) {
			return;
		}

		if ($add) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "record_list_member` (`list_id`, `record_type`, `record_id`) SELECT l.`list_id`, '" . $type . "', r.`" . $type . "_id` FROM `" . DB_PREFIX . "record_list` l JOIN `" . DB_PREFIX . $type . "` r ON (r.`" . $type . "_id` = '" . $record_id . "') WHERE l.`list_id` = '" . $list_id . "' ON DUPLICATE KEY UPDATE `record_id` = VALUES(`record_id`)");
		} else {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "record_list_member` WHERE `list_id` = '" . $list_id . "' AND `record_type` = '" . $type . "' AND `record_id` = '" . $record_id . "'");
		}
	}
}
