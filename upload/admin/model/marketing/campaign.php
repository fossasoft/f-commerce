<?php
namespace Fcommerce\Admin\Model\Marketing;
/**
 * Class Campaign
 *
 * Can be loaded using $this->load->model('marketing/campaign');
 *
 * @package Fcommerce\Admin\Model\Marketing
 */
class Campaign extends \Fcommerce\System\Engine\Model {
	private const LISTS = ['category', 'manufacturer', 'product', 'exclude', 'customer_group'];

	/**
	 * Set Campaign
	 *
	 * @param int                  $campaign_id 0 for a new one
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function setCampaign(int $campaign_id, array $data): int {
		$sql = "`name` = '" . $this->db->escape((string)$data['name']) . "', `type` = '" . ($data['type'] == 'S' ? 'S' : 'P') . "', `value` = '" . (float)$data['value'] . "', `everything` = '" . (int)$data['everything'] . "', `own_sale` = '" . (int)$data['own_sale'] . "', `sort_order` = '" . (int)$data['sort_order'] . "', `date_start` = '" . $this->db->escape($data['date_start'] ?: '0000-00-00') . "', `date_end` = '" . $this->db->escape($data['date_end'] ?: '0000-00-00') . "', `status` = '" . (int)$data['status'] . "', `date_modified` = NOW()";

		foreach (self::LISTS as $key) {
			$sql .= ", `" . $key . "` = '" . $this->db->escape(json_encode(array_map('intval', (array)$data[$key]))) . "'";
		}

		if ($campaign_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "campaign` SET " . $sql . " WHERE `campaign_id` = '" . (int)$campaign_id . "'");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "campaign` SET " . $sql);

			$campaign_id = $this->db->getLastId();
		}

		(new \Fcommerce\System\Library\Campaign($this->registry))->refresh();

		return $campaign_id;
	}

	/**
	 * Delete Campaigns
	 *
	 * @param array<int, int> $campaign_ids
	 *
	 * @return void
	 */
	public function deleteCampaigns(array $campaign_ids): void {
		if ($campaign_ids) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "campaign` WHERE `campaign_id` IN (" . implode(',', array_map('intval', $campaign_ids)) . ")");

			(new \Fcommerce\System\Library\Campaign($this->registry))->refresh();
		}
	}

	/**
	 * Get Campaign
	 *
	 * @param int $campaign_id
	 *
	 * @return array<string, mixed>
	 */
	public function getCampaign(int $campaign_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "campaign` WHERE `campaign_id` = '" . (int)$campaign_id . "'")->row;

		return $row ? $this->read($row) : [];
	}

	/**
	 * Get Campaigns
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getCampaigns(): array {
		return array_map(fn (array $row): array => $this->read($row), $this->db->query("SELECT * FROM `" . DB_PREFIX . "campaign` ORDER BY `status` DESC, `sort_order`, `campaign_id` DESC")->rows);
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function read(array $row): array {
		foreach (self::LISTS as $key) {
			$row[$key] = (array)json_decode((string)$row[$key], true);
		}

		foreach (['date_start', 'date_end'] as $key) {
			$row[$key] = $row[$key] && $row[$key] != '0000-00-00' ? $row[$key] : '';
		}

		return $row;
	}
}
