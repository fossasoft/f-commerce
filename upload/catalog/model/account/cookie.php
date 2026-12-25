<?php
namespace Fcommerce\Catalog\Model\Account;
/**
 * Class Cookie
 *
 * What visitors answered to the cookie notice, without anything that says who they are
 *
 * Can be called using $this->load->model('account/cookie');
 *
 * @package Fcommerce\Catalog\Model\Account
 */
class Cookie extends \Fcommerce\System\Engine\Model {
	/**
	 * Add Consent
	 *
	 * @param string              $reference number of the answer, empty for a no
	 * @param array<string, bool> $answer    by kind
	 * @param string              $title     of the notice
	 * @param string              $text      of the notice, as the visitor read it
	 *
	 * @return void
	 */
	public function addConsent(string $reference, array $answer, string $title, string $text): void {
		$legal_text_id = (new \Fcommerce\System\Library\Legal($this->registry))->keep($title, $text);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "cookie_consent` SET `reference` = '" . $this->db->escape($reference) . "', `store_id` = '" . (int)$this->config->get('config_store_id') . "', `language_id` = '" . (int)$this->config->get('config_language_id') . "', `statistics` = '" . (int)!empty($answer['statistics']) . "', `marketing` = '" . (int)!empty($answer['marketing']) . "', `legal_text_id` = '" . $legal_text_id . "', `date_added` = NOW()");
	}

	/**
	 * Delete Old
	 *
	 * @param int $months   how long an answer is kept
	 * @param int $store_id
	 *
	 * @return void
	 */
	public function deleteOld(int $months, int $store_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cookie_consent` WHERE `store_id` = '" . $store_id . "' AND `date_added` < DATE_SUB(NOW(), INTERVAL " . max(1, $months) . " MONTH)");
	}
}
