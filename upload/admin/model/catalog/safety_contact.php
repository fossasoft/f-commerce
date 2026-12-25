<?php
namespace Fcommerce\Admin\Model\Catalog;
/**
 * Class Safety Contact
 *
 * Makers of products and responsible persons in the EU, with their addresses
 *
 * Can be loaded using $this->load->model('catalog/safety_contact');
 *
 * @package Fcommerce\Admin\Model\Catalog
 */
class SafetyContact extends \Fcommerce\System\Engine\Model {
	/**
	 * Add Safety Contact
	 *
	 * @param array<string, mixed> $data name, address, country_id, email and url
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $this->load->model('catalog/safety_contact');
	 *
	 * $safety_contact_id = $this->model_catalog_safety_contact->addSafetyContact($data);
	 */
	public function addSafetyContact(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "safety_contact` SET " . $this->values($data));

		return $this->db->getLastId();
	}

	/**
	 * Edit Safety Contact
	 *
	 * @param int                  $safety_contact_id primary key of the safety contact record
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function editSafetyContact(int $safety_contact_id, array $data): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "safety_contact` SET " . $this->values($data) . " WHERE `safety_contact_id` = '" . (int)$safety_contact_id . "'");
	}

	/**
	 * Delete Safety Contact
	 *
	 * @param int $safety_contact_id primary key of the safety contact record
	 *
	 * @return void
	 */
	public function deleteSafetyContact(int $safety_contact_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "safety_contact` WHERE `safety_contact_id` = '" . (int)$safety_contact_id . "'");
	}

	/**
	 * Get Safety Contact
	 *
	 * @param int $safety_contact_id primary key of the safety contact record
	 *
	 * @return array<string, mixed>
	 */
	public function getSafetyContact(int $safety_contact_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "safety_contact` WHERE `safety_contact_id` = '" . (int)$safety_contact_id . "'")->row;
	}

	/**
	 * Get Safety Contacts
	 *
	 * @param array<string, mixed> $data filter_name, sort, order, start and limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getSafetyContacts(array $data = []): array {
		$sql = "SELECT `sc`.*, `c`.`iso_code_2`, `cd`.`name` AS `country` FROM `" . DB_PREFIX . "safety_contact` `sc` LEFT JOIN `" . DB_PREFIX . "country` `c` ON (`c`.`country_id` = `sc`.`country_id`) LEFT JOIN `" . DB_PREFIX . "country_description` `cd` ON (`cd`.`country_id` = `sc`.`country_id` AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')" . $this->filter($data);

		$sort = in_array($data['sort'] ?? '', ['name', 'country'], true) ? $data['sort'] : 'name';

		$sql .= " ORDER BY `" . $sort . "`" . (($data['order'] ?? '') == 'DESC' ? " DESC" : " ASC") . ", `sc`.`safety_contact_id` ASC";

		if (isset($data['start']) || isset($data['limit'])) {
			$sql .= " LIMIT " . max(0, (int)($data['start'] ?? 0)) . "," . max(1, (int)($data['limit'] ?? 20));
		}

		return $this->db->query($sql)->rows;
	}

	/**
	 * Get Total Safety Contacts
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function getTotalSafetyContacts(array $data = []): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "safety_contact` `sc`" . $this->filter($data))->row['total'];
	}

	/**
	 * How many brands and products name each contact
	 *
	 * @param array<int, int> $safety_contact_ids
	 *
	 * @return array<int, array{brands: int, products: int}> by safety contact ID
	 */
	public function getUses(array $safety_contact_ids): array {
		$uses = array_fill_keys(array_map('intval', $safety_contact_ids), ['brands' => 0, 'products' => 0]);

		if (!$uses) {
			return [];
		}

		$ids = implode(',', array_keys($uses));

		foreach (['brands' => ['manufacturer', 'manufacturer_id'], 'products' => ['product_safety', 'product_id']] as $type => [$table, $key]) {
			$query = $this->db->query("SELECT `id`, COUNT(DISTINCT `" . $key . "`) AS `total` FROM (SELECT `maker_id` AS `id`, `" . $key . "` FROM `" . DB_PREFIX . $table . "` WHERE `maker_id` IN (" . $ids . ") UNION SELECT `responsible_id` AS `id`, `" . $key . "` FROM `" . DB_PREFIX . $table . "` WHERE `responsible_id` IN (" . $ids . ")) `u` GROUP BY `id`");

			foreach ($query->rows as $row) {
				$uses[(int)$row['id']][$type] = (int)$row['total'];
			}
		}

		return $uses;
	}

	/**
	 * What is wrong with a contact. The law asks for a name, a postal address and an electronic address.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, string> key of a text by field
	 */
	public function validate(array $data): array {
		$error = [];

		if (!fc_validate_length((string)$data['name'], 1, 255)) {
			$error['name'] = 'error_name';
		}

		if (!fc_validate_length(trim((string)$data['address']), 5, 1000)) {
			$error['address'] = 'error_address';
		}

		if (!(int)$data['country_id']) {
			$error['country'] = 'error_country';
		}

		$email = trim((string)$data['email']);
		$url = html_entity_decode(trim((string)$data['url']), ENT_QUOTES, 'UTF-8');

		if ($email !== '' && !fc_validate_email($email)) {
			$error['email'] = 'error_email';
		}

		if ($url !== '' && (!preg_match('~^https?://~i', $url) || !fc_validate_url($url) || strlen($url) > 255)) {
			$error['url'] = 'error_url';
		}

		if ($email === '' && $url === '') {
			$error['email'] = 'error_electronic';
		}

		return $error;
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function filter(array $data): string {
		return !empty($data['filter_name']) ? " WHERE LCASE(`sc`.`name`) LIKE '" . $this->db->escape('%' . fc_strtolower((string)$data['filter_name']) . '%') . "'" : '';
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function values(array $data): string {
		return "`name` = '" . $this->db->escape(trim((string)$data['name'])) . "', `address` = '" . $this->db->escape(trim((string)$data['address'])) . "', `country_id` = '" . (int)$data['country_id'] . "', `email` = '" . $this->db->escape(trim((string)$data['email'])) . "', `url` = '" . $this->db->escape(trim((string)$data['url'])) . "', `date_modified` = NOW()";
	}
}
