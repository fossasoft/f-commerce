<?php
namespace Fcommerce\Admin\Model\Catalog;

use Fcommerce\System\Library\Recall as Library;

/**
 * Class Recall
 *
 * Can be loaded using $this->load->model('catalog/recall');
 *
 * @package Fcommerce\Admin\Model\Catalog
 */
class Recall extends \Fcommerce\System\Engine\Model {
	private const TEXTS = ['name', 'hazard', 'action', 'remedy'];

	/**
	 * Set Recall
	 *
	 * @param int                  $recall_id 0 for a new one
	 * @param array<string, mixed> $data      the fields of the form
	 *
	 * @return int
	 */
	public function setRecall(int $recall_id, array $data): int {
		$text = fn (string $field, int $length): string => "`" . $field . "` = '" . $this->db->escape(fc_substr(trim((string)$data[$field]), 0, $length)) . "'";
		$date = fn (string $field): string => "`" . $field . "` = " . ($data[$field] ? "'" . $this->db->escape((string)$data[$field]) . "'" : "NULL");

		$set = implode(', ', [
			"`type` = '" . (in_array($data['type'], Library::TYPES, true) ? $data['type'] : 'recall') . "'",
			"`status` = '" . (int)$data['status'] . "'",
			"`stop_sale` = '" . (int)$data['stop_sale'] . "'",
			$date('date_from'),
			$date('date_to'),
			$text('batch', 255),
			$text('image', 255),
			"`remedies` = '" . $this->db->escape(implode(',', array_intersect(Library::REMEDIES, (array)$data['remedies']))) . "'",
			$text('email', 128),
			$text('telephone', 64),
			$text('url', 255),
			"`date_modified` = NOW()"
		]);

		if ($recall_id && $this->getRecall($recall_id)) {
			$this->db->query("UPDATE `" . DB_PREFIX . "recall` SET " . $set . " WHERE `recall_id` = '" . $recall_id . "'");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "recall` SET " . $set . ", `date_added` = NOW()");

			$recall_id = $this->db->getLastId();
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "recall_description` WHERE `recall_id` = '" . $recall_id . "'");

		$languages = [];

		foreach (self::TEXTS as $field) {
			foreach ((array)$data[$field] as $language_id => $value) {
				$languages[(int)$language_id][$field] = $value;
			}
		}

		foreach ($languages as $language_id => $texts) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "recall_description` SET `recall_id` = '" . $recall_id . "', `language_id` = '" . $language_id . "', `name` = '" . $this->db->escape(fc_substr((string)($texts['name'] ?? ''), 0, 255)) . "', `hazard` = '" . $this->db->escape((string)($texts['hazard'] ?? '')) . "', `action` = '" . $this->db->escape((string)($texts['action'] ?? '')) . "', `remedy` = '" . $this->db->escape((string)($texts['remedy'] ?? '')) . "'");
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "recall_product` WHERE `recall_id` = '" . $recall_id . "'");

		foreach (array_unique(array_filter(array_map('intval', (array)$data['product']))) as $product_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "recall_product` SET `recall_id` = '" . $recall_id . "', `product_id` = '" . $product_id . "'");
		}

		$library = new Library($this->registry);

		$library->refresh();
		$library->prune($recall_id);

		return $recall_id;
	}

	/**
	 * Delete Recalls
	 *
	 * @param array<int, int> $recall_ids
	 *
	 * @return void
	 */
	public function deleteRecalls(array $recall_ids): void {
		foreach (array_map('intval', $recall_ids) as $recall_id) {
			foreach (['recall', 'recall_description', 'recall_product', 'recall_customer'] as $table) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "` WHERE `recall_id` = '" . $recall_id . "'");
			}
		}

		(new Library($this->registry))->refresh();
	}

	/**
	 * Get Recall
	 *
	 * @param int $recall_id
	 *
	 * @return array<string, mixed> the values of the form, empty when there is none
	 */
	public function getRecall(int $recall_id): array {
		$recall = $this->db->query("SELECT * FROM `" . DB_PREFIX . "recall` WHERE `recall_id` = '" . $recall_id . "'")->row;

		if (!$recall) {
			return [];
		}

		$recall['remedies'] = array_values(array_filter(explode(',', $recall['remedies'])));
		$recall['product'] = array_map('intval', array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "recall_product` WHERE `recall_id` = '" . $recall_id . "'")->rows, 'product_id'));

		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "recall_description` WHERE `recall_id` = '" . $recall_id . "'")->rows;

		foreach (self::TEXTS as $field) {
			$recall[$field] = array_column($rows, $field, 'language_id');
		}

		return $recall;
	}

	/**
	 * Get Recalls
	 *
	 * @return array<int, array<string, mixed>> with the name in the language of the admin, and how many buyers there are and were told
	 */
	public function getRecalls(): array {
		$library = new Library($this->registry);

		$recalls = [];

		foreach ($this->db->query("SELECT `recall_id` FROM `" . DB_PREFIX . "recall` ORDER BY `status` DESC, `recall_id` DESC")->rows as $row) {
			$recall_id = (int)$row['recall_id'];

			$recalls[] = ['buyers' => $library->total($recall_id), 'told' => $library->total($recall_id, 'told')] + $library->get($recall_id, (int)$this->config->get('config_language_id'));
		}

		return $recalls;
	}
}
