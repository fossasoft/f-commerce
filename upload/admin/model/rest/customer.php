<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Customer
 *
 * /v1/customers. Passwords can be set but are never returned.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Customer extends Resource {
	/**
	 * @param array<string, mixed> $query search, email, customer_group_id, status, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$where = ['1'];

		if (($query['search'] ?? '') !== '') {
			$search = $this->db->escape($this->text($query['search']));
			$where[] = "(CONCAT(`firstname`, ' ', `lastname`) LIKE '%" . $search . "%' OR `email` LIKE '%" . $search . "%' OR `telephone` LIKE '%" . $search . "%')";
		}

		if (($query['email'] ?? '') !== '') {
			$where[] = "`email` = '" . $this->db->escape(fc_strtolower($this->text($query['email']))) . "'";
		}

		if (isset($query['customer_group_id']) && $query['customer_group_id'] !== '') {
			$where[] = "`customer_group_id` = '" . (int)$query['customer_group_id'] . "'";
		}

		if (isset($query['status']) && $query['status'] !== '') {
			$where[] = "`status` = '" . (int)filter_var($query['status'], FILTER_VALIDATE_BOOLEAN) . "'";
		}

		$sql = " FROM `" . DB_PREFIX . "customer` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT *" . $sql . " ORDER BY `customer_id` DESC LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing(array_map([$this, 'format'], $rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $customer_id): array {
		$item = $this->format($this->row($customer_id));
		$item['addresses'] = [];

		foreach ($this->db->query("SELECT `a`.*, `cd`.`name` AS `country`, `zd`.`name` AS `zone` FROM `" . DB_PREFIX . "address` `a` LEFT JOIN `" . DB_PREFIX . "country_description` `cd` ON (`cd`.`country_id` = `a`.`country_id` AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "zone_description` `zd` ON (`zd`.`zone_id` = `a`.`zone_id` AND `zd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `a`.`customer_id` = '" . (int)$customer_id . "'")->rows as $row) {
			$item['addresses'][] = [
				'id'         => (int)$row['address_id'],
				'firstname'  => $this->plain($row['firstname']),
				'lastname'   => $this->plain($row['lastname']),
				'company'    => $this->plain($row['company']),
				'address_1'  => $this->plain($row['address_1']),
				'address_2'  => $this->plain($row['address_2']),
				'city'       => $this->plain($row['city']),
				'postcode'   => $this->plain($row['postcode']),
				'country_id' => (int)$row['country_id'],
				'country'    => $this->plain($row['country']),
				'zone_id'    => (int)$row['zone_id'],
				'zone'       => $this->plain($row['zone']),
				'default'    => (bool)$row['default']
			];
		}

		return ['data' => $item];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		if (!isset($body['password'])) {
			$body['password'] = bin2hex(random_bytes(16));
		}

		$data = $this->data($body, [
			'store_id'          => 0,
			'language_id'       => (int)$this->config->get('config_language_id'),
			'customer_group_id' => (int)$this->config->get('config_customer_group_id'),
			'firstname'         => '',
			'lastname'          => '',
			'email'             => '',
			'telephone'         => '',
			'custom_field'      => [],
			'newsletter'        => 0,
			'status'            => 1,
			'safe'              => 0,
			'commenter'         => 0
		], 0);

		$this->load->model('customer/customer');

		return $this->get($this->model_customer_customer->addCustomer($data));
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	public function update(int $customer_id, array $body): array {
		$row = $this->row($customer_id);
		$row['custom_field'] = json_decode((string)$row['custom_field'], true) ?: [];
		$row['password'] = ''; // empty keeps the current password

		$this->load->model('customer/customer');
		$this->model_customer_customer->editCustomer($customer_id, $this->data($body, $row, $customer_id));

		return $this->get($customer_id);
	}

	public function delete(int $customer_id): void {
		$this->row($customer_id);
		$this->load->model('customer/customer');
		$this->model_customer_customer->deleteCustomer($customer_id);
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $body, array $data, int $customer_id): array {
		$errors = [];

		foreach (['firstname', 'lastname', 'email', 'telephone'] as $field) {
			if (isset($body[$field])) {
				$data[$field] = $this->text($body[$field]);
			}
		}

		foreach (['newsletter', 'status', 'safe', 'commenter'] as $field) {
			if (isset($body[$field])) {
				$data[$field] = (int)filter_var($body[$field], FILTER_VALIDATE_BOOLEAN);
			}
		}

		foreach (['store_id', 'customer_group_id'] as $field) {
			if (isset($body[$field])) {
				$data[$field] = (int)$body[$field];
			}
		}

		if (isset($body['language'])) {
			$languages = $this->languages();

			if (!isset($languages[$body['language']])) {
				$errors['language'] = 'unknown language';
			} else {
				$data['language_id'] = $languages[$body['language']];
			}
		}

		if (!fc_validate_length($this->plain($data['firstname']), 1, 32)) {
			$errors['firstname'] = 'needs 1 to 32 characters';
		}

		if (!fc_validate_length($this->plain($data['lastname']), 1, 32)) {
			$errors['lastname'] = 'needs 1 to 32 characters';
		}

		if (strlen($data['email']) > 96 || !filter_var($this->plain($data['email']), FILTER_VALIDATE_EMAIL)) {
			$errors['email'] = 'is not a valid email address';
		}

		if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "customer_group` WHERE `customer_group_id` = '" . (int)$data['customer_group_id'] . "'")->num_rows) {
			$errors['customer_group_id'] = 'no such customer group';
		}

		if (isset($body['password'])) {
			$length = (int)$this->config->get('config_password_length') ?: 8;

			if (!is_string($body['password']) || mb_strlen($body['password']) < $length || strlen($body['password']) > 72) {
				$errors['password'] = 'needs ' . $length . ' to 72 characters';
			}

			$data['password'] = $this->text($body['password']);
		}

		if ($errors) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', $errors);
		}

		$this->load->model('customer/customer');

		$other = $this->model_customer_customer->getCustomerByEmail($this->plain($data['email']));

		if ($other && (int)$other['customer_id'] != $customer_id) {
			$this->fail(409, 'conflict', 'Another customer has this email address.', ['email' => 'already used']);
		}

		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $customer_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . (int)$customer_id . "'")->row;

		if (!$row) {
			$this->notFound('Customer');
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
			'id'                => (int)$row['customer_id'],
			'customer_group_id' => (int)$row['customer_group_id'],
			'store_id'          => (int)$row['store_id'],
			'language'          => $this->code((int)$row['language_id']),
			'firstname'         => $this->plain($row['firstname']),
			'lastname'          => $this->plain($row['lastname']),
			'email'             => $this->plain($row['email']),
			'telephone'         => $this->plain($row['telephone']),
			'newsletter'        => (bool)$row['newsletter'],
			'status'            => (bool)$row['status'],
			'safe'              => (bool)$row['safe'],
			'commenter'         => (bool)$row['commenter'],
			'date_added'        => $this->date($row['date_added'])
		];
	}
}
