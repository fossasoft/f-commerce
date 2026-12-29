<?php
namespace Fcommerce\Admin\Model\Design;
/**
 * Class Mail
 *
 * Can be loaded using $this->load->model('design/mail');
 *
 * The texts of the merchant for the emails of the shop. What is not here is the standard email.
 *
 * @package Fcommerce\Admin\Model\Design
 */
class Mail extends \Fcommerce\System\Engine\Model {
	/**
	 * Edit Template
	 *
	 * @param string $code
	 * @param string $variant
	 * @param int    $language_id
	 * @param string $subject
	 * @param string $message
	 * @param bool   $frame
	 *
	 * @return void
	 */
	public function editTemplate(string $code, string $variant, int $language_id, string $subject, string $message, bool $frame): void {
		$values = "`subject` = '" . $this->db->escape($subject) . "', `message` = '" . $this->db->escape($message) . "', `frame` = '" . (int)$frame . "', `date_modified` = NOW()";

		$this->db->query("INSERT INTO `" . DB_PREFIX . "mail_template` SET `code` = '" . $this->db->escape($code) . "', `variant` = '" . $this->db->escape($variant) . "', `language_id` = '" . (int)$language_id . "', " . $values . " ON DUPLICATE KEY UPDATE " . $values);
	}

	/**
	 * Delete Template
	 *
	 * @param string $code
	 * @param string $variant
	 * @param int    $language_id
	 *
	 * @return void
	 */
	public function deleteTemplate(string $code, string $variant, int $language_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "mail_template` WHERE `code` = '" . $this->db->escape($code) . "' AND `variant` = '" . $this->db->escape($variant) . "' AND `language_id` = '" . (int)$language_id . "'");
	}

	/**
	 * Delete Templates By Language ID
	 *
	 * @param int $language_id
	 *
	 * @return void
	 */
	public function deleteTemplatesByLanguageId(int $language_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "mail_template` WHERE `language_id` = '" . (int)$language_id . "'");
	}

	/**
	 * Get Templates
	 *
	 * @return array<int, array<string, mixed>> which ones there are, without their text
	 */
	public function getTemplates(): array {
		return $this->db->query("SELECT `mt`.`code`, `mt`.`variant`, `mt`.`language_id`, `mt`.`date_modified` FROM `" . DB_PREFIX . "mail_template` `mt` INNER JOIN `" . DB_PREFIX . "language` `l` ON (`l`.`language_id` = `mt`.`language_id`) ORDER BY `l`.`sort_order`, `l`.`language_id`")->rows;
	}
}
