<?php
namespace Fcommerce\System\Library;

/** Shared stock checks for the catalogue, shop health and the hourly task. */
class StockAlert extends \Fcommerce\System\Engine\Model {
	public function threshold(): int {
		return max(0, (int)($this->config->has('stock_threshold') ? $this->config->get('stock_threshold') : 5));
	}

	/** SQL for a product with alias p. */
	public function low(): string {
		$limit = "COALESCE(NULLIF(p.low_threshold, 0), " . $this->threshold() . ")";

		return "((p.subtract = 1 AND p.quantity <= $limit) OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_option_value` v WHERE v.product_id = p.product_id AND v.subtract = 1 AND v.quantity <= $limit))";
	}

	/** Only active, published products with stock for the variant and its parent. */
	public function available(): string {
		return "(p.quantity > 0 AND (p.master_id = 0 OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product` m WHERE m.product_id = p.master_id AND (m.subtract = 0 OR m.quantity > 0))))";
	}

	public function soldOut(int $product_id): bool {
		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product` p WHERE p.product_id = $product_id AND NOT " . $this->available())->num_rows;
	}

	/** The per-request nonce makes an old unsubscribe link harmless after a new signup. */
	public function signature(string $token): string {
		return hash_hmac('sha256', 'stock.' . $token, (string)$this->config->get('config_encryption'));
	}

	/** Compare the current set with the last successful digest while holding a short-lived named lock. */
	public function digest(): void {
		$lock = 'fc-stock-' . substr(hash('sha256', DB_DATABASE . DB_PREFIX), 0, 32);

		if (!$this->db->query("SELECT GET_LOCK('$lock', 0) AS ok")->row['ok']) {
			return;
		}

		try {
			$prefix = DB_PREFIX;
			$language = (int)$this->config->get('config_language_id');
			$limit = "COALESCE(NULLIF(p.low_threshold, 0), " . $this->threshold() . ")";
			$from = " FROM `{$prefix}product` p JOIN `{$prefix}product_description` d ON d.product_id = p.product_id AND d.language_id = $language";
			$sql = "SELECT p.product_id, 0 AS option_id, d.name, p.model, p.quantity $from WHERE p.status = 1 AND p.subtract = 1 AND p.quantity <= $limit";
			$sql .= " UNION ALL SELECT p.product_id, v.product_option_value_id, CONCAT(d.name, ' / ', COALESCE(o.name, v.product_option_value_id)), p.model, v.quantity $from JOIN `{$prefix}product_option_value` v ON v.product_id = p.product_id LEFT JOIN `{$prefix}option_value_description` o ON o.option_value_id = v.option_value_id AND o.language_id = $language WHERE p.status = 1 AND v.subtract = 1 AND v.quantity <= $limit";
			$previous = array_column($this->db->query("SELECT CONCAT(product_id, ':', product_option_value_id) AS code FROM `{$prefix}stock_low`")->rows, 'code', 'code');
			$new = $messages = [];

			foreach ($this->db->query($sql)->rows as $item) {
				$id = (int)$item['product_id'];
				$option = (int)$item['option_id'];

				if (isset($previous["$id:$option"])) {
					unset($previous["$id:$option"]);
				} else {
					$new[] = "($id,$option)";
					$messages[] = $item['name'] . ' (' . $item['model'] . ') — ' . $item['quantity'];
				}
			}

			foreach (array_chunk($previous, 500) as $chunk) {
				$keys = array_map(static fn(string $code): string => '(' . str_replace(':', ',', $code) . ')', $chunk);
				$this->db->query("DELETE FROM `{$prefix}stock_low` WHERE (product_id, product_option_value_id) IN (" . implode(',', $keys) . ")");
			}

			if ($new && (new StockMail($this->registry))->send('mail/low_stock', $this->config->get('config_email'), ['products' => implode("\n", $messages)])) {
				foreach (array_chunk($new, 500) as $chunk) {
					$this->db->query("INSERT IGNORE INTO `{$prefix}stock_low` (product_id, product_option_value_id) VALUES " . implode(',', $chunk));
				}
			}
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('$lock')");
		}
	}

	/** Claim before contacting the mail transport. One that failed or was cut short is tried again later, after the new ones. */
	public function waiting(): void {
		$prefix = DB_PREFIX;
		$this->db->query("DELETE FROM `{$prefix}stock_wait` WHERE date_added < NOW() - INTERVAL 180 DAY");
		$stores = [0 => ['url' => HTTP_SERVER, 'name' => $this->config->get('config_name')]] + array_column($this->db->query("SELECT store_id, url, name FROM `{$prefix}store`")->rows, null, 'store_id');
		$enabled = array_filter(array_keys($stores), fn(int $id): bool => $this->feature->in('back_stock', $id));

		if (!$enabled) {
			return;
		}

		$free = "(w.claimed IS NULL OR w.claimed < NOW() - INTERVAL 30 MINUTE)";
		$sql = "SELECT w.*, d.name, l.code FROM `{$prefix}stock_wait` w JOIN `{$prefix}product` p USING (product_id) JOIN `{$prefix}product_to_store` s ON s.product_id = p.product_id AND s.store_id = w.store_id JOIN `{$prefix}product_description` d ON d.product_id = p.product_id AND d.language_id = w.language_id JOIN `{$prefix}language` l ON l.language_id = w.language_id WHERE w.store_id IN (" . implode(',', array_map('intval', $enabled)) . ") AND $free AND p.status = 1 AND p.date_available <= NOW() AND " . $this->available() . " ORDER BY w.claimed, w.wait_id LIMIT 50";

		foreach ($this->db->query($sql)->rows as $row) {
			$id = (int)$row['wait_id'];
			$this->db->query("UPDATE `{$prefix}stock_wait` w SET w.claimed = NOW() WHERE w.wait_id = $id AND $free");

			if (!$this->db->countAffected()) {
				continue;
			}

			$store = $stores[$row['store_id']];
			$base = rtrim($store['url'], '/') . '/index.php?language=' . rawurlencode($row['code']) . '&route=';
			$data = [
				'product' => $row['name'],
				'link' => $base . 'product/product&product_id=' . (int)$row['product_id'],
				'unsubscribe' => $base . 'product/stock.stop&token=' . $row['token'] . '&signature=' . $this->signature($row['token'])
			];

			try {
				$sent = (new StockMail($this->registry))->send('mail/back_stock', $row['email'], $data, ['language_code' => $row['code'], 'language_id' => $row['language_id'], 'store_id' => $row['store_id'], 'store_name' => $store['name']]);
			} catch (\Throwable $e) {
				$sent = false;
			}

			if ($sent) {
				$this->db->query("DELETE FROM `{$prefix}stock_wait` WHERE wait_id = $id");
			}
		}
	}
}
