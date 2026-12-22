<?php
namespace Fcommerce\Admin\Model\Extension;
/**
 * Shipping and payment rules.
 */
class CheckoutRule extends \Fcommerce\System\Engine\Model {
	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function getRules(string $type): array {
		$table = $this->table($type);
		$id = $table . '_id';

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $table . "` ORDER BY `priority` ASC, `" . $id . "` ASC");

		return $query->rows;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getRule(string $type, int $rule_id): array {
		$table = $this->table($type);
		$id = $table . '_id';

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $table . "` WHERE `" . $id . "` = '" . $rule_id . "'");

		if (!$query->num_rows) {
			return [];
		}

		$rule = $query->row;
		$rule['geo_zone'] = $this->ids($table . '_geo_zone', $id, $rule_id, 'geo_zone_id');
		$rule['method'] = $this->codes($table . '_method', $id, $rule_id);
		$rule['category'] = $this->ids($table . '_category', $id, $rule_id, 'category_id');
		$rule['badge'] = array_column($this->db->query("SELECT `language_id`, `text` FROM `" . DB_PREFIX . $table . "_badge` WHERE `" . $id . "` = '" . $rule_id . "'")->rows, 'text', 'language_id');

		return $rule;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function addRule(string $type, array $data): int {
		$table = $this->table($type);
		$id = $table . '_id';

		// A new rule runs last
		$priority = (int)$this->db->query("SELECT MAX(`priority`) AS `last` FROM `" . DB_PREFIX . $table . "`")->row['last'] + 1;

		$this->db->query("INSERT INTO `" . DB_PREFIX . $table . "` SET " . $this->fields($data) . ", `priority` = '" . $priority . "', `date_added` = NOW(), `date_modified` = NOW()");

		$rule_id = $this->db->getLastId();
		$this->saveLinks($type, $rule_id, $data);

		return $rule_id;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function editRule(string $type, int $rule_id, array $data): void {
		$table = $this->table($type);
		$id = $table . '_id';

		$this->db->query("UPDATE `" . DB_PREFIX . $table . "` SET " . $this->fields($data) . ", `date_modified` = NOW() WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->saveLinks($type, $rule_id, $data);
	}

	/**
	 * @param array<int, int> $rule_ids in the order they run
	 */
	public function editOrder(string $type, array $rule_ids): void {
		$table = $this->table($type);

		foreach (array_values($rule_ids) as $key => $rule_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . $table . "` SET `priority` = '" . ($key + 1) . "' WHERE `" . $table . "_id` = '" . (int)$rule_id . "'");
		}
	}

	public function editStatus(string $type, int $rule_id, bool $status): void {
		$table = $this->table($type);

		$this->db->query("UPDATE `" . DB_PREFIX . $table . "` SET `status` = '" . (int)$status . "', `date_modified` = NOW() WHERE `" . $table . "_id` = '" . $rule_id . "'");
	}

	public function deleteRule(string $type, int $rule_id): void {
		$table = $this->table($type);
		$id = $table . '_id';

		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "` WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_badge` WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_geo_zone` WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_method` WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_category` WHERE `" . $id . "` = '" . $rule_id . "'");
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function fields(array $data): string {
		return "`name` = '" . $this->db->escape((string)$data['name']) . "', `description` = '" . $this->db->escape((string)$data['description']) . "', `condition_type` = '" . $this->db->escape((string)$data['condition_type']) . "', `operator` = '" . $this->db->escape((string)$data['operator']) . "', `amount` = '" . (float)$data['amount'] . "', `product_codes` = '" . $this->db->escape((string)$data['product_codes']) . "', `coupon_code` = '" . $this->db->escape((string)$data['coupon_code']) . "', `pricing_type` = '" . $this->db->escape((string)$data['pricing_type']) . "', `pricing_amount` = '" . (float)$data['pricing_amount'] . "', `apply_after` = '" . (int)$data['apply_after'] . "', `weight_after` = '" . max(0, (float)($data['weight_after'] ?? 0)) . "', `weight_max` = '" . max(0, (float)($data['weight_max'] ?? 0)) . "', `tax` = '" . (int)!empty($data['tax']) . "', `badge_color` = '" . $this->db->escape((string)($data['badge_color'] ?? '')) . "', `badge_icon` = '" . $this->db->escape((string)($data['badge_icon'] ?? '')) . "', `status` = '" . (int)!empty($data['status']) . "'";
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function saveLinks(string $type, int $rule_id, array $data): void {
		$table = $this->table($type);
		$id = $table . '_id';

		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_geo_zone` WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_method` WHERE `" . $id . "` = '" . $rule_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_category` WHERE `" . $id . "` = '" . $rule_id . "'");

		$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "_badge` WHERE `" . $id . "` = '" . $rule_id . "'");

		foreach ((array)($data['badge'] ?? []) as $language_id => $text) {
			if ((string)$text !== '') {
				$this->db->query("INSERT INTO `" . DB_PREFIX . $table . "_badge` SET `" . $id . "` = '" . $rule_id . "', `language_id` = '" . (int)$language_id . "', `text` = '" . $this->db->escape((string)$text) . "'");
			}
		}

		foreach ((array)($data['geo_zone'] ?? []) as $geo_zone_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . $table . "_geo_zone` SET `" . $id . "` = '" . $rule_id . "', `geo_zone_id` = '" . (int)$geo_zone_id . "'");
		}

		foreach ((array)($data['method'] ?? []) as $code) {
			$code = preg_replace('/[^a-z0-9_]/', '', (string)$code);

			if ($code !== '') {
				$this->db->query("INSERT INTO `" . DB_PREFIX . $table . "_method` SET `" . $id . "` = '" . $rule_id . "', `code` = '" . $this->db->escape($code) . "'");
			}
		}

		foreach ((array)($data['category'] ?? []) as $category_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . $table . "_category` SET `" . $id . "` = '" . $rule_id . "', `category_id` = '" . (int)$category_id . "'");
		}
	}

	/**
	 * @return array<int, int>
	 */
	private function ids(string $table, string $id, int $rule_id, string $column): array {
		$query = $this->db->query("SELECT `" . $column . "` FROM `" . DB_PREFIX . $table . "` WHERE `" . $id . "` = '" . $rule_id . "'");

		return array_map('intval', array_column($query->rows, $column));
	}

	/**
	 * @return array<int, string>
	 */
	private function codes(string $table, string $id, int $rule_id): array {
		$query = $this->db->query("SELECT `code` FROM `" . DB_PREFIX . $table . "` WHERE `" . $id . "` = '" . $rule_id . "'");

		return array_column($query->rows, 'code');
	}

	private function table(string $type): string {
		return $type === 'payment' ? 'payment_rule' : 'shipping_rule';
	}
}
