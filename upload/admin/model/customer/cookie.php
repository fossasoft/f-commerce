<?php
namespace Fcommerce\Admin\Model\Customer;
/**
 * Class Cookie
 *
 * Can be loaded using $this->load->model('customer/cookie');
 *
 * @package Fcommerce\Admin\Model\Customer
 */
class Cookie extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Answers
	 *
	 * @param string $reference the number a visitor sees in the notice, or the start of it
	 * @param int    $start
	 * @param int    $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getAnswers(string $reference, int $start, int $limit): array {
		return $this->db->query("SELECT `cc`.*, `s`.`name` AS `store`, `l`.`name` AS `language` FROM `" . DB_PREFIX . "cookie_consent` `cc` LEFT JOIN `" . DB_PREFIX . "store` `s` ON (`s`.`store_id` = `cc`.`store_id`) LEFT JOIN `" . DB_PREFIX . "language` `l` ON (`l`.`language_id` = `cc`.`language_id`)" . $this->where($reference) . " ORDER BY `cc`.`cookie_consent_id` DESC LIMIT " . max(0, $start) . ", " . max(1, $limit))->rows;
	}

	/**
	 * Get Total Answers
	 *
	 * @param string $reference
	 *
	 * @return int
	 */
	public function getTotalAnswers(string $reference): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "cookie_consent` `cc`" . $this->where($reference))->row['total'];
	}

	/**
	 * How many said what
	 *
	 * @param int $days
	 *
	 * @return array<string, int>
	 */
	public function getTotals(int $days): array {
		$totals = ['all' => 0, 'statistics' => 0, 'marketing' => 0, 'none' => 0];

		foreach ($this->db->query("SELECT `statistics`, `marketing`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "cookie_consent` WHERE `date_added` > DATE_SUB(NOW(), INTERVAL " . max(1, $days) . " DAY) GROUP BY `statistics`, `marketing`")->rows as $row) {
			$totals[$row['statistics'] ? ($row['marketing'] ? 'all' : 'statistics') : ($row['marketing'] ? 'marketing' : 'none')] = (int)$row['total'];
		}

		return $totals;
	}

	/**
	 * Get Text
	 *
	 * @param int $legal_text_id
	 *
	 * @return array<string, mixed>
	 */
	public function getText(int $legal_text_id): array {
		return $this->db->query("SELECT `lt`.* FROM `" . DB_PREFIX . "legal_text` `lt` WHERE `lt`.`legal_text_id` = '" . (int)$legal_text_id . "' AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "cookie_consent` `cc` WHERE `cc`.`legal_text_id` = `lt`.`legal_text_id`)")->row;
	}

	/**
	 * @param string $reference
	 *
	 * @return string
	 */
	private function where(string $reference): string {
		return $reference === '' ? '' : " WHERE `cc`.`reference` LIKE '" . $this->db->escape($reference) . "%'";
	}
}
