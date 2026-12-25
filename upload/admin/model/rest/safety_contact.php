<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Safety Contact
 *
 * /v1/safety-contacts: makers of products and responsible persons in the EU
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class SafetyContact extends Resource {
	/**
	 * @param array<string, mixed> $query search, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$this->load->model('catalog/safety_contact');

		$filter = ['filter_name' => $this->text($query['search'] ?? '')];

		$rows = $this->model_catalog_safety_contact->getSafetyContacts($filter + ['start' => $start, 'limit' => $limit]);

		return $this->listing(array_map([$this, 'format'], $rows), $this->model_catalog_safety_contact->getTotalSafetyContacts($filter), $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $safety_contact_id): array {
		return ['data' => $this->format($this->row($safety_contact_id))];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$data = $this->data($body, ['name' => '', 'address' => '', 'country_id' => 0, 'email' => '', 'url' => '']);

		return $this->get($this->model_catalog_safety_contact->addSafetyContact($data));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $safety_contact_id, array $body): array {
		$data = $this->data($body, $this->row($safety_contact_id));

		$this->model_catalog_safety_contact->editSafetyContact($safety_contact_id, $data);

		return $this->get($safety_contact_id);
	}

	public function delete(int $safety_contact_id): void {
		$this->row($safety_contact_id);

		$uses = $this->model_catalog_safety_contact->getUses([$safety_contact_id])[$safety_contact_id];

		if ($uses['brands'] || $uses['products']) {
			$this->fail(409, 'in_use', 'This contact is still used by ' . $uses['brands'] . ' brands and ' . $uses['products'] . ' products.');
		}

		$this->model_catalog_safety_contact->deleteSafetyContact($safety_contact_id);
	}

	/**
	 * Request merged into the current values, checked
	 *
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $body, array $data): array {
		foreach (['name', 'address', 'email', 'url'] as $field) {
			if (isset($body[$field])) {
				$data[$field] = $this->text(is_scalar($body[$field]) ? $body[$field] : '');
			}
		}

		if (isset($body['country_id'])) {
			$data['country_id'] = (int)$body['country_id'];
		}

		// {"country": "GR"} is easier than the id of the shop
		if (isset($body['country'])) {
			$data['country_id'] = (int)($this->db->query("SELECT `country_id` FROM `" . DB_PREFIX . "country` WHERE `iso_code_2` = '" . $this->db->escape(strtoupper(is_scalar($body['country']) ? (string)$body['country'] : '')) . "'")->row['country_id'] ?? 0);
		}

		$this->load->model('catalog/safety_contact');

		$error = array_map(static fn (string $key): string => [
			'error_name'       => 'needs 1 to 255 characters',
			'error_address'    => 'needs a postal address',
			'error_country'    => 'unknown country, use a code such as GR',
			'error_email'      => 'is not an email address',
			'error_url'        => 'must start with https:// or http://',
			'error_electronic' => 'an email address or a website is required'
		][$key], $this->model_catalog_safety_contact->validate($data));

		if ($error) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', $error);
		}

		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $safety_contact_id): array {
		$this->load->model('catalog/safety_contact');

		$row = $this->model_catalog_safety_contact->getSafetyContact($safety_contact_id);

		if (!$row) {
			$this->notFound('Safety contact');
		}

		return $row;
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function format(array $row): array {
		return [
			'id'            => (int)$row['safety_contact_id'],
			'name'          => $this->plain($row['name']),
			'address'       => $this->plain($row['address']),
			'country_id'    => (int)$row['country_id'],
			'country'       => $row['iso_code_2'] ?? ($this->db->query("SELECT `iso_code_2` FROM `" . DB_PREFIX . "country` WHERE `country_id` = '" . (int)$row['country_id'] . "'")->row['iso_code_2'] ?? null),
			'email'         => $this->plain($row['email']),
			'url'           => $this->plain($row['url']),
			'date_modified' => $this->date($row['date_modified'])
		];
	}
}
