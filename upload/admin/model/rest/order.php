<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Order
 *
 * /v1/orders. Status changes go through the shop's own order code, so stock,
 * reward points and customer emails work as they do in the admin.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Order extends Resource {
	/**
	 * @param array<string, mixed> $query status_id, customer_id, email, date_from, date_to, modified_since, page, limit
	 *
	 * @return array<string, mixed>
	 */
	public function list(array $query): array {
		[$page, $limit, $start] = $this->paging($query);

		$where = ["`o`.`order_status_id` > '0'"];

		if (isset($query['status_id']) && $query['status_id'] !== '') {
			$where[] = "`o`.`order_status_id` = '" . (int)$query['status_id'] . "'";
		}

		if (isset($query['customer_id']) && $query['customer_id'] !== '') {
			$where[] = "`o`.`customer_id` = '" . (int)$query['customer_id'] . "'";
		}

		if (($query['email'] ?? '') !== '') {
			$where[] = "`o`.`email` = '" . $this->db->escape($this->text($query['email'])) . "'";
		}

		foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $op) {
			if (!empty($query[$key]) && strtotime($query[$key])) {
				$where[] = "DATE(`o`.`date_added`) " . $op . " '" . date('Y-m-d', strtotime($query[$key])) . "'";
			}
		}

		if (!empty($query['modified_since']) && strtotime($query['modified_since'])) {
			$where[] = "`o`.`date_modified` >= '" . date('Y-m-d H:i:s', strtotime($query['modified_since'])) . "'";
		}

		$sql = " FROM `" . DB_PREFIX . "order` `o` WHERE " . implode(" AND ", $where);
		$total = (int)$this->db->query("SELECT COUNT(*) AS `total`" . $sql)->row['total'];
		$rows = $this->db->query("SELECT `o`.*" . $sql . " ORDER BY `o`.`order_id` DESC LIMIT " . $start . ", " . $limit)->rows;

		return $this->listing(array_map([$this, 'format'], $rows), $total, $page, $limit);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(int $order_id): array {
		$item = $this->format($this->row($order_id));
		$item['products'] = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$order_id . "'")->rows as $row) {
			$options = [];

			foreach ($this->db->query("SELECT `name`, `value`, `type` FROM `" . DB_PREFIX . "order_option` WHERE `order_id` = '" . (int)$order_id . "' AND `order_product_id` = '" . (int)$row['order_product_id'] . "'")->rows as $option) {
				$options[] = ['name' => $this->plain($option['name']), 'value' => $this->plain($option['value']), 'type' => $option['type']];
			}

			$item['products'][] = [
				'order_product_id' => (int)$row['order_product_id'],
				'product_id' => (int)$row['product_id'],
				'name'       => $this->plain($row['name']),
				'model'      => $this->plain($row['model']),
				'quantity'   => (int)$row['quantity'],
				'price'      => (float)$row['price'],
				'tax'        => (float)$row['tax'],
				'total'      => (float)$row['total'],
				'reward'     => (int)$row['reward'],
				'options'    => $options
			];
		}

		$item['totals'] = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `sort_order`")->rows as $row) {
			$item['totals'][] = ['code' => $row['code'], 'title' => $this->plain($row['title']), 'value' => (float)$row['value']];
		}

		$item['history'] = $this->history($order_id)['data'];
		$records = new \Fcommerce\System\Library\OrderRecords($this->registry);
		$item['shipments'] = array_values($records->records($order_id, 'shipment'));
		$item['refunds'] = array_values($records->records($order_id, 'refund'));

		return ['data' => $item];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function history(int $order_id): array {
		$this->row($order_id);

		$data = [];

		foreach ($this->db->query("SELECT `oh`.*, `os`.`name` FROM `" . DB_PREFIX . "order_history` `oh` LEFT JOIN `" . DB_PREFIX . "order_status` `os` ON (`os`.`order_status_id` = `oh`.`order_status_id` AND `os`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `oh`.`order_id` = '" . (int)$order_id . "' ORDER BY `oh`.`order_history_id`")->rows as $row) {
			$data[] = ['status_id' => (int)$row['order_status_id'], 'status' => $this->plain($row['name']), 'comment' => $this->plain($row['comment']), 'notify' => (bool)$row['notify'], 'date_added' => $this->date($row['date_added'])];
		}

		return ['data' => $data];
	}

	/**
	 * Change the status, like "Add history" in the admin
	 *
	 * @param array<string, mixed> $body status_id, comment, notify, override
	 *
	 * @return array<string, mixed>
	 */
	public function addHistory(int $order_id, array $body): array {
		$order = $this->row($order_id);

		$status_id = (int)($body['status_id'] ?? 0);

		if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . $status_id . "'")->num_rows) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['status_id' => 'no such order status, see /v1/store']);
		}

		$this->load->model('setting/store');

		$store = $this->model_setting_store->createStoreInstance((int)$order['store_id'], (string)$order['language_code'], (string)$order['currency_code']);
		$store->load->model('checkout/order');
		$store->model_checkout_order->addHistory($order_id, $status_id, $this->text($body['comment'] ?? ''), (bool)filter_var($body['notify'] ?? false, FILTER_VALIDATE_BOOLEAN), (bool)filter_var($body['override'] ?? false, FILTER_VALIDATE_BOOLEAN));
		$store->session->destroy();

		return $this->get($order_id);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(int $order_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "' AND `order_status_id` > '0'")->row;

		if (!$row) {
			$this->notFound('Order');
		}

		return $row;
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function format(array $row): array {
		static $statuses = null;

		$statuses ??= array_column($this->db->query("SELECT `order_status_id`, `name` FROM `" . DB_PREFIX . "order_status` WHERE `language_id` = '" . (int)$this->config->get('config_language_id') . "'")->rows, 'name', 'order_status_id');

		$address = function (string $type) use ($row): array {
			$keys = ['firstname', 'lastname', 'company', 'address_1', 'address_2', 'city', 'postcode', 'country', 'country_id', 'zone', 'zone_id'];
			$address = [];

			foreach ($keys as $key) {
				$address[$key] = str_ends_with($key, '_id') ? (int)$row[$type . '_' . $key] : $this->plain($row[$type . '_' . $key]);
			}

			return $address;
		};

		$method = function (string $json): ?array {
			$method = json_decode($json, true);

			return is_array($method) ? ['name' => $this->plain($method['name'] ?? ''), 'code' => (string)($method['code'] ?? '')] : null;
		};

		$business = (new \Fcommerce\System\Library\Business($this->registry))->getOrder((int)$row['order_id']);

		if ($business) {
			$business = array_map(fn (string $value): string => $this->plain($value), array_intersect_key($business, array_flip(\Fcommerce\System\Library\Business::FIELDS))) + ['verified' => (bool)$business['verified'], 'exempt' => (bool)$business['exempt']];
		}

		return [
			'id'               => (int)$row['order_id'],
			'invoice'          => $row['invoice_no'] ? $row['invoice_prefix'] . $row['invoice_no'] : null,
			'store_id'         => (int)$row['store_id'],
			'status_id'        => (int)$row['order_status_id'],
			'status'           => $this->plain($statuses[$row['order_status_id']] ?? ''),
			'customer'         => [
				'id'        => (int)$row['customer_id'],
				'group_id'  => (int)$row['customer_group_id'],
				'firstname' => $this->plain($row['firstname']),
				'lastname'  => $this->plain($row['lastname']),
				'email'     => $this->plain($row['email']),
				'telephone' => $this->plain($row['telephone'])
			],
			'business'         => $business ?: null,
			'payment_address'  => $row['payment_address_id'] || $row['payment_firstname'] ? $address('payment') : null,
			'shipping_address' => $row['shipping_firstname'] ? $address('shipping') : null,
			'payment_method'   => $method((string)$row['payment_method']),
			'shipping_method'  => $method((string)$row['shipping_method']),
			'comment'          => $this->plain($row['comment']),
			'total'            => (float)$row['total'],
			'currency'         => $row['currency_code'],
			'currency_value'   => (float)$row['currency_value'],
			'language'         => $row['language_code'],
			'date_added'       => $this->date($row['date_added']),
			'date_modified'    => $this->date($row['date_modified'])
		];
	}
}
