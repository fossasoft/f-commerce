<?php
namespace Fcommerce\System\Library\Session;
/**
 * Class DB
 *
 * @package Fcommerce\System\Library\Session
 */
class DB {
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $config;
	/**
	 * @var array{id: string, data: string, expire: int} the session as it was read
	 */
	private array $stored = ['id' => '', 'data' => '', 'expire' => 0];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
	}

	/**
	 * Read
	 *
	 * @param string $session_id
	 *
	 * @return array<mixed>
	 */
	public function read(string $session_id): array {
		$this->stored = ['id' => '', 'data' => '', 'expire' => 0];

		$query = $this->db->query("SELECT `data`, `expire` FROM `" . DB_PREFIX . "session` WHERE `session_id` = '" . $this->db->escape($session_id) . "' AND `expire` > '" . $this->db->escape(gmdate('Y-m-d H:i:s')) . "'");

		if ($query->num_rows) {
			$this->stored = ['id' => $session_id, 'data' => (string)$query->row['data'], 'expire' => (int)strtotime($query->row['expire'] . ' UTC')];

			$data = json_decode($query->row['data'], true);

			return is_array($data) ? $data : [];
		} else {
			return [];
		}
	}

	/**
	 * Write
	 *
	 * Most pages change nothing in the session. Then only its end moves, and not every time: it ends a little later than
	 * it must, so it is enough to do that every few minutes. The data stays as it is, another page may just have changed it.
	 *
	 * @param string       $session_id
	 * @param array<mixed> $data
	 *
	 * @return bool
	 */
	public function write(string $session_id, array $data): bool {
		if ($session_id) {
			$text = $data ? (string)json_encode($data) : '';
			$least = time() + (int)$this->config->get('session_expire');
			$expire = $least + (int)min(300, (int)$this->config->get('session_expire') / 10);

			if ($session_id === $this->stored['id'] && $text === $this->stored['data']) {
				// Not when it ends much later than it should either: then the shop has a shorter session now
				if ($this->stored['expire'] >= $least && $this->stored['expire'] <= $expire) {
					return true;
				}

				$this->db->query("UPDATE `" . DB_PREFIX . "session` SET `expire` = '" . $this->db->escape(gmdate('Y-m-d H:i:s', $expire)) . "' WHERE `session_id` = '" . $this->db->escape($session_id) . "'");
			} else {
				$this->db->query("REPLACE INTO `" . DB_PREFIX . "session` SET `session_id` = '" . $this->db->escape($session_id) . "', `data` = '" . $this->db->escape($text) . "', `expire` = '" . $this->db->escape(gmdate('Y-m-d H:i:s', $expire)) . "'");
			}

			$this->stored = ['id' => $session_id, 'data' => $text, 'expire' => $expire];
		}

		return true;
	}

	/**
	 * Destroy
	 *
	 * @param string $session_id
	 *
	 * @return bool
	 */
	public function destroy(string $session_id): bool {
		$this->stored = ['id' => '', 'data' => '', 'expire' => 0];

		$this->db->query("DELETE FROM `" . DB_PREFIX . "session` WHERE `session_id` = '" . $this->db->escape($session_id) . "'");

		return true;
	}

	/**
	 * GC
	 *
	 * @return bool
	 */
	public function gc(): bool {
		if (round(mt_rand(1, $this->config->get('session_divisor') / $this->config->get('session_probability'))) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "session` WHERE `expire` < '" . $this->db->escape(gmdate('Y-m-d H:i:s', time())) . "' LIMIT 1000");
		}

		return true;
	}
}
