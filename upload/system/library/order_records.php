<?php
namespace Fcommerce\System\Library;

/** Shipments and refund records. All writers lock the parent order before reading the balances. */
class OrderRecords extends \Fcommerce\System\Engine\Model {
	/** Replacing an order recreates its line IDs. Keep referenced lines intact. */
	public function hasRecords(int $order_id): bool {
		$prefix = DB_PREFIX;

		return (bool)$this->db->query("SELECT 1 FROM `{$prefix}order_shipment` WHERE order_id = $order_id UNION ALL SELECT 1 FROM `{$prefix}order_refund` WHERE order_id = $order_id LIMIT 1")->num_rows;
	}

	public function shipment(int $order_id, array $data, int $id = 0): int {
		return $this->change('shipment', $order_id, $data, $id);
	}

	public function refund(int $order_id, array $data): int {
		return $this->change('refund', $order_id, $data, 0);
	}

	public function removeShipment(int $order_id, int $id): void {
		$this->change('shipment', $order_id, null, $id);
	}

	public function undoRefund(int $order_id, int $id): void {
		$this->change('refund', $order_id, null, $id);
	}

	/** One list and one query for all its quantities. */
	public function records(int $order_id, string $kind): array {
		if (!in_array($kind, ['shipment', 'refund'], true)) {
			throw new \InvalidArgumentException();
		}

		$table = DB_PREFIX . 'order_' . $kind;
		$key = $kind . '_id';
		$rows = array_column($this->db->query("SELECT * FROM `$table` WHERE order_id = $order_id ORDER BY $key DESC")->rows, null, $key);

		foreach ($this->db->query("SELECT p.* FROM `{$table}_product` p JOIN `$table` r USING ($key) WHERE r.order_id = $order_id")->rows as $line) {
			$rows[$line[$key]]['lines'][$line['order_product_id']] = (int)$line['quantity'];
		}

		return $rows;
	}

	/** Money is compared in integer minor units, after converting the order total just once. */
	public function balance(array $order, array $refunds): string {
		$places = min(4, max(0, $this->currency->getDecimalPlace($order['currency_code'])));
		$scale = 10 ** $places;
		$rate = (float)$order['currency_value'] ?: $this->currency->getValue($order['currency_code']);
		$left = (int)round($order['total'] * $rate * $scale);

		foreach ($refunds as $refund) {
			$left -= $this->units($refund['amount'], $places);
		}

		$digits = str_pad((string)max(0, $left), $places + 1, '0', STR_PAD_LEFT);

		return $places ? substr($digits, 0, -$places) . '.' . substr($digits, -$places) : $digits;
	}

	/** DECIMAL values from the database have trailing zeroes. */
	private function units(string $amount, int $places): int {
		[$whole, $fraction] = explode('.', $amount, 2) + [1 => ''];

		return (int)($whole . substr(str_pad($fraction, $places, '0'), 0, $places));
	}

	/**
	 * Delete orders, all or none: none when one of them has a shipment or a refund.
	 *
	 * @param array<int> $order_ids
	 */
	public function deleteOrders(array $order_ids, callable $delete): bool {
		$this->lock();

		try {
			foreach ($order_ids as $order_id) {
				if ($this->hasRecords($order_id)) {
					return false;
				}
			}

			array_map($delete, $order_ids);

			return true;
		} finally {
			$this->unlock();
		}
	}

	/** The checkout lock, shared with replacement of lines, cancellation and reactivation. */
	private function lockName(): string {
		return 'fc-checkout-' . substr(hash('sha256', DB_DATABASE . '.' . DB_PREFIX), 0, 32);
	}

	private function lock(): void {
		if (!$this->db->query("SELECT GET_LOCK('" . $this->lockName() . "', 30) AS ok")->row['ok']) {
			throw new \RuntimeException();
		}
	}

	private function unlock(): void {
		$this->db->query("SELECT RELEASE_LOCK('" . $this->lockName() . "')");
	}

	private function change(string $kind, int $order_id, ?array $data, int $id): int {
		$this->lock();

		try {
			$this->db->query('START TRANSACTION');
			$order = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE order_id = $order_id FOR UPDATE")->row;

			if (!$order) {
				throw new \InvalidArgumentException();
			}

			$result = $this->write($kind, $order, $data, $id);
			$this->db->query('COMMIT');
		} catch (\Throwable $e) {
			$this->db->query('ROLLBACK');

			throw $e;
		} finally {
			$this->unlock();
		}

		if ($kind == 'refund') {
			$this->cache->delete('product');
		}

		return $result;
	}

	private function write(string $kind, array $order, ?array $data, int $id): int {
		$order_id = (int)$order['order_id'];
		$table = DB_PREFIX . 'order_' . $kind;
		$key = $kind . '_id';
		$rows = $this->records($order_id, $kind);
		$products = array_column($this->db->query("SELECT * FROM `" . DB_PREFIX . "order_product` WHERE order_id = $order_id")->rows, null, 'order_product_id');
		$active = in_array($order['order_status_id'], array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status')));

		if (($id || $data === null) && !isset($rows[$id])) {
			throw new \InvalidArgumentException();
		}

		if ($data === null) {
			if (!empty($rows[$id]['restock']) && $active) {
				$this->stock($id, -1);
			}

			$this->db->query("DELETE FROM `{$table}_product` WHERE $key = $id");
			$this->db->query("DELETE FROM `$table` WHERE $key = $id");

			return $id;
		}

		$source = (string)($data['source'] ?? $rows[$id]['source'] ?? 'admin');
		$external = (string)($data['external_id'] ?? $rows[$id]['external_id'] ?? '');

		if (strlen($source) > 64 || strlen($external) > 128 || !$source) {
			throw new \InvalidArgumentException();
		}

		$remaining = array_column($products, 'quantity', 'order_product_id');

		foreach ($rows as $other => $row) {
			if (!$id && $external !== '' && $source === $row['source'] && $external === $row['external_id']) {
				return $other;
			}

			if ($other != $id) {
				foreach ($row['lines'] ?? [] as $line => $quantity) {
					$remaining[$line] = ($remaining[$line] ?? 0) - $quantity;
				}
			}
		}

		$lines = array_filter($data['lines'] ?? []);

		foreach ($lines as $line => $quantity) {
			if (!is_int($line) || !isset($remaining[$line]) || !is_scalar($quantity) || !ctype_digit((string)$quantity) || $quantity < 1 || $quantity > $remaining[$line]) {
				throw new \InvalidArgumentException();
			}
		}

		$fields = ['source' => $source, 'external_id' => $external === '' ? null : $external, 'user_id' => (int)($data['user_id'] ?? 0)];

		if ($kind == 'shipment') {
			$url = trim($data['tracking_url'] ?? '');
			$date = $data['date_shipped'] ?? '';

			if (!$lines || !trim($data['courier'] ?? '') || strlen($url) > 1024 || ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url))) || ($date && date('Y-m-d', strtotime($date) ?: 0) !== $date)) {
				throw new \InvalidArgumentException();
			}

			$fields += ['tracking_url' => $url, 'date_shipped' => $date ?: null];
			$names = ['courier', 'tracking', 'comment', 'status'];
		} else {
			$amount = (string)($data['amount'] ?? '');
			$balance = $this->balance($order, $rows);
			$restock = !empty($data['restock']);
			$places = strlen(explode('.', $balance)[1] ?? '');
			$units = $this->units($amount, $places);

			if (!preg_match('/^\d{1,15}(?:\.\d{1,4})?$/D', $amount) || $units <= 0 || $units > $this->units($balance, $places) || strlen(explode('.', $amount)[1] ?? '') > $places || ($restock && (!$active || !$lines))) {
				throw new \InvalidArgumentException();
			}

			$fields += ['amount' => $amount, 'restock' => (int)$restock];
			$names = ['method', 'reason', 'reference'];
		}

		foreach ($names as $name) {
			$fields[$name] = trim($data[$name] ?? '');
		}

		$set = [];

		foreach ($fields as $field => $value) {
			$set[] = "`$field` = " . ($value === null ? 'NULL' : "'" . $this->db->escape((string)$value) . "'");
		}

		if ($id) {
			$this->db->query("UPDATE `$table` SET " . implode(', ', $set) . " WHERE $key = $id");
			$this->db->query("DELETE FROM `{$table}_product` WHERE $key = $id");
		} else {
			$this->db->query("INSERT INTO `$table` SET order_id = $order_id, date_added = NOW(), " . implode(', ', $set));
			$id = $this->db->getLastId();
		}

		foreach ($lines as $line => $quantity) {
			$this->db->query("INSERT INTO `{$table}_product` SET $key = $id, order_product_id = " . (int)$line . ", quantity = " . (int)$quantity);
		}

		if (!empty($restock)) {
			$this->stock($id, 1);
		}

		return $id;
	}

	/** Sum shared masters and options before updating so each row is changed exactly once. */
	private function stock(int $id, int $direction): void {
		$prefix = DB_PREFIX;
		$lines = " FROM `{$prefix}order_refund_product` r JOIN `{$prefix}order_product` p USING (order_product_id) WHERE r.refund_id = $id";
		$products = "SELECT p.product_id AS id, r.quantity $lines UNION ALL SELECT p.master_id AS id, r.quantity $lines AND p.master_id > 0";
		$options = "SELECT DISTINCT r.order_product_id, o.product_option_value_id AS id, r.quantity FROM `{$prefix}order_refund_product` r JOIN `{$prefix}order_option` o USING (order_product_id) WHERE r.refund_id = $id";

		foreach (['product' => $products, 'product_option_value' => $options] as $table => $sql) {
			$this->db->query("UPDATE `{$prefix}{$table}` t JOIN (SELECT id, SUM(quantity) AS units FROM ($sql) lines_used GROUP BY id) changes ON changes.id = t.{$table}_id SET t.quantity = t.quantity + ($direction * changes.units) WHERE t.subtract = 1");
		}
	}
}
