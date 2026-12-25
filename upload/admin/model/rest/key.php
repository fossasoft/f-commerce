<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Key
 *
 * REST API keys and the request log. Only a SHA-256 hash of each key is stored:
 * the full key is shown once, when it is made.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Key extends \Fcommerce\System\Engine\Model {
	/**
	 * What a key can reach. Each scope is "none", "read" or "write". A key for products can do all that one for stock can.
	 */
	public const SCOPES = ['store', 'products', 'stock', 'options', 'images', 'categories', 'manufacturers', 'customers', 'orders'];

	/**
	 * The admin pages whose rights a scope needs, all of them: access to read, modify to write.
	 * Nobody can give a key more than they could do in the admin themselves.
	 */
	public const ROUTES = [
		'store'         => 'setting/setting',
		'products'      => 'catalog/product',
		'stock'         => 'catalog/product',
		'options'       => ['catalog/option', 'catalog/attribute', 'catalog/attribute_group', 'catalog/filter', 'catalog/filter_group'],
		'images'        => 'common/filemanager',
		'categories'    => 'catalog/category',
		'manufacturers' => 'catalog/manufacturer',
		'customers'     => 'customer/customer',
		'orders'        => 'sale/order'
	];

	/**
	 * Make a key
	 *
	 * @param array<string, mixed> $data name, scope, ip, status, date_expire
	 *
	 * @return array{0: int, 1: string} rest_key_id and the full key
	 */
	public function addKey(array $data): array {
		$key = 'fc_' . bin2hex(random_bytes(24));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "rest_key` SET `name` = '" . $this->db->escape((string)$data['name']) . "', `prefix` = '" . $this->db->escape(substr($key, 0, 11)) . "', `key_hash` = '" . hash('sha256', $key) . "', `scope` = '" . $this->db->escape(json_encode($this->scope($data['scope'] ?? []))) . "', `ip` = '" . $this->db->escape($this->ipList((string)($data['ip'] ?? ''))) . "', `status` = '" . (int)!empty($data['status']) . "', `date_expire` = " . $this->expire($data['date_expire'] ?? '') . ", `date_added` = NOW()");

		return [$this->db->getLastId(), $key];
	}

	/**
	 * Change a key's name, scope, addresses, status or expiry. The key itself stays.
	 *
	 * @param array<string, mixed> $data
	 */
	public function editKey(int $rest_key_id, array $data): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "rest_key` SET `name` = '" . $this->db->escape((string)$data['name']) . "', `scope` = '" . $this->db->escape(json_encode($this->scope($data['scope'] ?? []))) . "', `ip` = '" . $this->db->escape($this->ipList((string)($data['ip'] ?? ''))) . "', `status` = '" . (int)!empty($data['status']) . "', `date_expire` = " . $this->expire($data['date_expire'] ?? '') . " WHERE `rest_key_id` = '" . (int)$rest_key_id . "'");
	}

	/**
	 * Give a key a new secret. The old one stops working at once.
	 */
	public function rollKey(int $rest_key_id): string {
		$key = 'fc_' . bin2hex(random_bytes(24));

		$this->db->query("UPDATE `" . DB_PREFIX . "rest_key` SET `prefix` = '" . $this->db->escape(substr($key, 0, 11)) . "', `key_hash` = '" . hash('sha256', $key) . "' WHERE `rest_key_id` = '" . (int)$rest_key_id . "'");

		return $key;
	}

	public function deleteKey(int $rest_key_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "rest_key` WHERE `rest_key_id` = '" . (int)$rest_key_id . "'");
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getKey(int $rest_key_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "rest_key` WHERE `rest_key_id` = '" . (int)$rest_key_id . "'")->row;

		return $row ? $this->decode($row) : [];
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function getKeys(): array {
		return array_map([$this, 'decode'], $this->db->query("SELECT * FROM `" . DB_PREFIX . "rest_key` ORDER BY `name`, `rest_key_id`")->rows);
	}

	/**
	 * The key a request sent, if it exists. Status, expiry and address are checked by the caller.
	 *
	 * @return array<string, mixed>
	 */
	public function getKeyBySecret(string $key): array {
		if (!preg_match('/^fc_[0-9a-f]{48}$/', $key)) {
			return [];
		}

		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "rest_key` WHERE `key_hash` = '" . hash('sha256', $key) . "'")->row;

		return $row ? $this->decode($row) : [];
	}

	public function touch(int $rest_key_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "rest_key` SET `date_last_used` = NOW() WHERE `rest_key_id` = '" . (int)$rest_key_id . "'");
	}

	/**
	 * Is the address allowed by the key's list? An empty list allows every address.
	 *
	 * @param array<int, string> $list addresses or CIDR ranges
	 */
	public function allows(array $list, string $ip): bool {
		if (!$list) {
			return true;
		}

		$address = @inet_pton($ip);

		if ($address === false) {
			return false;
		}

		foreach ($list as $entry) {
			[$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
			$range = @inet_pton($net);

			if ($range === false || strlen($range) != strlen($address)) {
				continue;
			}

			$bits = $bits === null ? strlen($range) * 8 : (int)$bits;
			$bytes = intdiv($bits, 8);

			if (substr($address, 0, $bytes) !== substr($range, 0, $bytes)) {
				continue;
			}

			if ($bits % 8 == 0) {
				return true;
			}

			$mask = 0xff << (8 - $bits % 8) & 0xff;

			if ((ord($address[$bytes]) & $mask) == (ord($range[$bytes]) & $mask)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Requests made with a key in the last minute, counting this one
	 */
	public function hit(int $rest_key_id): int {
		$file = DIR_CACHE . 'rest.rate.' . $rest_key_id;
		$minute = (int)floor(time() / 60);
		$handle = fopen($file, 'c+');

		if (!$handle) {
			return 0;
		}

		flock($handle, LOCK_EX);
		[$at, $count] = array_pad(array_map('intval', explode(' ', (string)stream_get_contents($handle))), 2, 0);
		$count = $at == $minute ? $count + 1 : 1;
		ftruncate($handle, 0);
		rewind($handle);
		fwrite($handle, $minute . ' ' . $count);
		flock($handle, LOCK_UN);
		fclose($handle);

		return $count;
	}

	public function addLog(int $rest_key_id, string $method, string $path, int $status, string $ip, int $duration): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "rest_log` SET `rest_key_id` = '" . (int)$rest_key_id . "', `method` = '" . $this->db->escape(substr($method, 0, 8)) . "', `path` = '" . $this->db->escape(mb_substr($path, 0, 255)) . "', `status` = '" . (int)$status . "', `ip` = '" . $this->db->escape(substr($ip, 0, 40)) . "', `duration` = '" . (int)$duration . "', `date_added` = NOW()");

		// Keep the log short: drop old entries now and then
		if (random_int(1, 100) == 1) {
			$this->pruneLogs((int)($this->config->get('rest_log_days') ?: 30));
		}
	}

	/**
	 * @param array<string, mixed> $filter rest_key_id, status (2xx, 4xx, 5xx), start, limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getLogs(array $filter = []): array {
		$sql = "SELECT `l`.*, `k`.`name` FROM `" . DB_PREFIX . "rest_log` `l` LEFT JOIN `" . DB_PREFIX . "rest_key` `k` ON (`k`.`rest_key_id` = `l`.`rest_key_id`)" . $this->logWhere($filter) . " ORDER BY `l`.`rest_log_id` DESC LIMIT " . max(0, (int)($filter['start'] ?? 0)) . ", " . max(1, (int)($filter['limit'] ?? 25));

		return $this->db->query($sql)->rows;
	}

	/**
	 * @param array<string, mixed> $filter
	 */
	public function getTotalLogs(array $filter = []): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "rest_log` `l`" . $this->logWhere($filter))->row['total'];
	}

	public function clearLogs(): void {
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "rest_log`");
	}

	public function pruneLogs(int $days): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "rest_log` WHERE `date_added` < DATE_SUB(NOW(), INTERVAL " . max(1, $days) . " DAY)");
	}

	/**
	 * @param array<string, mixed> $filter
	 */
	private function logWhere(array $filter): string {
		$where = [];

		if (!empty($filter['rest_key_id'])) {
			$where[] = "`l`.`rest_key_id` = '" . (int)$filter['rest_key_id'] . "'";
		}

		if (!empty($filter['status']) && preg_match('/^[2-5]xx$/', $filter['status'])) {
			$where[] = "`l`.`status` BETWEEN " . ((int)$filter['status'][0] * 100) . " AND " . ((int)$filter['status'][0] * 100 + 99);
		}

		return $where ? " WHERE " . implode(" AND ", $where) : "";
	}

	/**
	 * Remember a request, so that the same one is not done twice
	 *
	 * @param string $key_hash     of the key and what the caller calls the request
	 * @param string $request_hash of what is in it
	 * @param string $owner        a word of its own for whoever does it: only they can finish it
	 *
	 * @return array<string, mixed> empty when it is new, or what is known: request_hash, status (0 while it runs) and response
	 */
	public function addRequest(string $key_hash, string $request_hash, string $owner): array {
		// Kept for a day. One that never ended, because the server stopped, may be done again after 10 minutes.
		$this->db->query("DELETE FROM `" . DB_PREFIX . "rest_request` WHERE `date_added` < DATE_SUB(NOW(), INTERVAL 1 DAY) OR (`key_hash` = '" . $this->db->escape($key_hash) . "' AND `status` = '0' AND `date_added` < DATE_SUB(NOW(), INTERVAL 10 MINUTE))");

		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "rest_request` SET `key_hash` = '" . $this->db->escape($key_hash) . "', `request_hash` = '" . $this->db->escape($request_hash) . "', `status` = '0', `response` = '" . $this->db->escape($owner) . "', `date_added` = NOW()");

		if ($this->db->countAffected()) {
			return [];
		}

		// Gone in the same moment: it was not done, but whoever asks has to ask again
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "rest_request` WHERE `key_hash` = '" . $this->db->escape($key_hash) . "'")->row ?: ['request_hash' => $request_hash, 'status' => 0, 'response' => ''];
	}

	/**
	 * @return bool false when it took so long that somebody else does it now
	 */
	public function finishRequest(string $key_hash, string $owner, int $status, mixed $response): bool {
		$this->db->query("UPDATE `" . DB_PREFIX . "rest_request` SET `status` = '" . $status . "', `response` = '" . $this->db->escape((string)json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)) . "' WHERE `key_hash` = '" . $this->db->escape($key_hash) . "' AND `status` = '0' AND `response` = '" . $this->db->escape($owner) . "'");

		return $this->db->countAffected() > 0;
	}

	public function dropRequest(string $key_hash, string $owner): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "rest_request` WHERE `key_hash` = '" . $this->db->escape($key_hash) . "' AND `status` = '0' AND `response` = '" . $this->db->escape($owner) . "'");
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function decode(array $row): array {
		unset($row['key_hash']);

		$row['scope'] = $this->scope(json_decode($row['scope'], true) ?: []);
		$row['ip'] = $row['ip'] === '' ? [] : explode("\n", $row['ip']);

		return $row;
	}

	/**
	 * @param mixed $scope
	 *
	 * @return array<string, string>
	 */
	private function scope(mixed $scope): array {
		$clean = [];

		foreach (self::SCOPES as $name) {
			$value = is_array($scope) ? ($scope[$name] ?? 'none') : 'none';
			$clean[$name] = in_array($value, ['read', 'write']) ? $value : 'none';
		}

		return $clean;
	}

	/**
	 * One valid address or range per line
	 */
	private function ipList(string $text): string {
		$list = [];

		foreach (preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			[$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
			$packed = @inet_pton($net);

			if ($packed !== false && ($bits === null || (ctype_digit($bits) && (int)$bits <= strlen($packed) * 8))) {
				$list[] = $entry;
			}
		}

		return implode("\n", array_unique($list));
	}

	private function expire(mixed $date): string {
		$date = (string)$date;

		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) ? "'" . $date . "'" : "NULL";
	}
}
