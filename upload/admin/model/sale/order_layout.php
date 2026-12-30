<?php
namespace Fcommerce\Admin\Model\Sale;

/** Registry and saved preferences for Sales > Orders. User zero is the shared default. */
class OrderLayout extends \Fcommerce\System\Engine\Model {
	/** Until somebody chooses others */
	private const COLORS = ['complete' => '#15803d', 'processing' => '#1d4ed8', 'other' => '#475569'];

	public function columns(): array {
		$columns = [
			'order_id' => ['sort' => 'o.order_id', 'link' => 'sort_order', 'align' => 'end'],
			'store' => ['sort' => 'o.store_name', 'link' => 'sort_store_name', 'value' => 'store_name'],
			'customer' => ['sort' => 'customer', 'link' => 'sort_customer'],
			'status' => ['sort' => 'order_status', 'link' => 'sort_status', 'value' => 'order_status'],
			'total' => ['sort' => 'o.total', 'link' => 'sort_total', 'align' => 'end', 'priority' => 'lg'],
			'date_added' => ['sort' => 'o.date_added', 'link' => 'sort_date_added', 'priority' => 'lg'],
			'date_modified' => ['sort' => 'o.date_modified', 'link' => 'sort_date_modified', 'priority' => 'xl']
		];

		foreach ($columns as &$column) {
			$column['standard'] = true;
		}

		unset($column);
		$columns += [
			'products' => [], 'quantity' => ['align' => 'end'], 'payment' => [], 'shipping' => ['value' => 'shipping_method'],
			'email' => [], 'telephone' => [], 'city' => [], 'country' => [], 'customer_group' => [], 'invoice' => [],
			'comment' => [], 'language' => [], 'currency' => ['value' => 'currency_code']
		];

		if ($this->user->hasPermission('access', 'sale/shipment')) {
			$columns['shipments'] = [];
		}

		if ($this->user->hasPermission('access', 'sale/refund')) {
			$columns['refunded'] = ['align' => 'end'];
		}

		$this->event->trigger('sale/order/columns', [&$columns]);

		foreach ($columns as $code => &$column) {
			$column += ['label' => $this->language->get('column_' . $code), 'value' => $code, 'align' => 'start', 'priority' => '', 'sort' => ''];
		}

		return $columns;
	}

	public function read(): array {
		$id = (int)$this->user->getId();
		$row = $this->db->query("SELECT layout FROM `" . DB_PREFIX . "order_layout` WHERE user_id IN (0,$id) ORDER BY user_id DESC LIMIT 1")->row;

		return $this->normalise(json_decode($row['layout'] ?? '{}', true) ?: []);
	}

	private function normalise(array $input): array {
		$columns = $this->columns();
		$visible = array_intersect_key(array_flip(array_filter((array)($input['columns'] ?? []), 'is_string')), $columns);
		$visible = $visible ?: array_filter($columns, static fn(array $column): bool => !empty($column['standard']));
		$colors = array_filter((array)($input['colors'] ?? []), static fn($value): bool => is_string($value) && preg_match('/^#[a-f0-9]{6}$/iD', $value));

		return [
			'columns' => array_keys($visible),
			'compact' => !empty($input['compact']),
			'badges' => !empty($input['badges']),
			'position' => in_array($input['position'] ?? '', ['top', 'hidden'], true) ? $input['position'] : 'right',
			'limit' => empty($input['limit']) ? 0 : min(200, max(1, (int)$input['limit'])),
			'tabs' => array_values(array_unique(array_filter(array_map('intval', (array)($input['tabs'] ?? []))))),
			'colors' => $colors
		];
	}

	public function save(array $input): void {
		$id = (int)$this->user->getId();
		$shared = !empty($input['shared']) && $this->user->hasPermission('modify', 'setting/setting');
		$layout = $this->db->escape(json_encode($this->normalise($input)));

		if (!empty($input['reset']) || $shared) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "order_layout` WHERE user_id = $id");
		}

		if ($shared) {
			$id = 0;
		}

		if (!empty($input['reset'])) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "order_layout` WHERE user_id = $id");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "order_layout` SET user_id = $id, layout = '$layout' ON DUPLICATE KEY UPDATE layout = VALUES(layout)");
		}
	}

	/**
	 * @return array<int, string> the colour of each order status
	 */
	public function colors(array $layout): array {
		$this->load->model('localisation/order_status');

		$colors = [];

		foreach ($this->model_localisation_order_status->getOrderStatuses() as $status) {
			$id = (int)$status['order_status_id'];
			$kind = in_array($id, (array)$this->config->get('config_complete_status')) ? 'complete' : (in_array($id, (array)$this->config->get('config_processing_status')) ? 'processing' : 'other');

			$colors[$id] = $layout['colors'][$id] ?? self::COLORS[$kind];
		}

		return $colors;
	}

	/**
	 * The colours of a status, with black or white letters, whichever is easier to read
	 *
	 * @return array{background?: string, foreground?: string} empty when coloured badges are off
	 */
	public function badge(int $order_status_id, array $layout = []): array {
		$layout = $layout ?: $this->read();

		if (!$layout['badges']) {
			return [];
		}

		$color = $this->colors($layout)[$order_status_id] ?? self::COLORS['other'];
		$rgb = array_map(static function (string $pair): float {
			$c = hexdec($pair) / 255;

			return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
		}, str_split(substr($color, 1), 2));

		return ['background' => $color, 'foreground' => 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] > 0.179 ? '#000' : '#fff'];
	}

	/** One batch per visible data source, restricted to this page. */
	public function enrich(array $rows, array $layout): array {
		if (!$rows) {
			return [];
		}

		$ids = implode(',', array_map('intval', array_column($rows, 'order_id')));
		$visible = array_flip($layout['columns']);
		$prefix = DB_PREFIX;
		$language = (int)$this->config->get('config_language_id');
		$extra = [];
		$fields = [
			'city' => "COALESCE(NULLIF(o.shipping_city,''),o.payment_city)",
			'country' => "COALESCE(NULLIF(o.shipping_country,''),o.payment_country)",
			'invoice' => "IF(o.invoice_no, CONCAT(o.invoice_prefix,o.invoice_no), '')",
			'comment' => "IF(o.comment <> '', '✓', '')",
			'customer_group' => "(SELECT name FROM `{$prefix}customer_group_description` g WHERE g.customer_group_id = o.customer_group_id AND g.language_id = $language)",
			'language' => "(SELECT name FROM `{$prefix}language` l WHERE l.language_id = o.language_id)"
		];
		$select = [];

		foreach (array_intersect_key($fields, $visible) as $code => $field) {
			$select[] = "$field AS `$code`";
		}

		if ($select) {
			$extra = array_column($this->db->query("SELECT order_id, " . implode(', ', $select) . " FROM `{$prefix}order` o WHERE order_id IN ($ids)")->rows, null, 'order_id');
		}

		if (isset($visible['products']) || isset($visible['quantity'])) {
			$names = isset($visible['products']) ? ", CONCAT(COUNT(*), ' · ', SUBSTRING_INDEX(GROUP_CONCAT(name ORDER BY order_product_id SEPARATOR ', '), ', ', 3)) AS products" : '';
			$products = array_column($this->db->query("SELECT order_id, SUM(quantity) AS quantity $names FROM `{$prefix}order_product` WHERE order_id IN ($ids) GROUP BY order_id")->rows, null, 'order_id');
		}

		if (isset($visible['shipments'])) {
			$shipments = array_column($this->db->query("SELECT order_id, GROUP_CONCAT(CONCAT(courier, ' ', tracking) SEPARATOR ', ') AS tracking FROM `{$prefix}order_shipment` WHERE order_id IN ($ids) GROUP BY order_id")->rows, 'tracking', 'order_id');
		}

		if (isset($visible['refunded'])) {
			$refunds = array_column($this->db->query("SELECT order_id, SUM(amount) AS refunded FROM `{$prefix}order_refund` WHERE order_id IN ($ids) GROUP BY order_id")->rows, 'refunded', 'order_id');
		}

		foreach ($rows as &$row) {
			$id = $row['order_id'];
			$row += ($extra[$id] ?? []) + ($products[$id] ?? []);
			$row['payment'] = $row['payment_method']['name'] ?? '';
			$row['shipments'] = $shipments[$id] ?? '';
			$row['refunded'] = isset($refunds[$id]) ? $this->currency->format($refunds[$id], $row['currency_code'], 1) : '';

			if ($layout['badges']) {
				$row = $this->badge((int)$row['order_status_id'], $layout) + $row;
			}
		}

		unset($row);
		$this->event->trigger('sale/order/rows', [&$rows, $layout['columns']]);

		return $rows;
	}
}
