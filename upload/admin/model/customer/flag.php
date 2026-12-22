<?php
namespace Fcommerce\Admin\Model\Customer;
/**
 * Class Flag
 *
 * Notes about customers, found again by email or telephone, also for guests
 *
 * Can be loaded using $this->load->model('customer/flag');
 *
 * @package Fcommerce\Admin\Model\Customer
 */
class Flag extends \Fcommerce\System\Engine\Model {
	/**
	 * Set Flag
	 *
	 * @param int                  $customer_flag_id 0 for a new one
	 * @param array<string, mixed> $data             email, telephone, type, comment, no_cod
	 *
	 * @return int
	 */
	public function setFlag(int $customer_flag_id, array $data): int {
		$sql = "`email` = '" . $this->db->escape(fc_strtolower(trim((string)$data['email']))) . "', `telephone` = '" . $this->db->escape(\Fcommerce\System\Library\CustomerFlag::phone((string)$data['telephone'])) . "', `type` = '" . $this->db->escape((string)$data['type']) . "', `comment` = '" . $this->db->escape((string)$data['comment']) . "', `no_cod` = '" . (int)$data['no_cod'] . "'";

		if ($customer_flag_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "customer_flag` SET " . $sql . " WHERE `customer_flag_id` = '" . (int)$customer_flag_id . "'");

			return $customer_flag_id;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "customer_flag` SET " . $sql . ", `user` = '" . $this->db->escape((string)$this->user->getUserName()) . "', `date_added` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * Delete Flag
	 *
	 * @param int $customer_flag_id
	 *
	 * @return void
	 */
	public function deleteFlag(int $customer_flag_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "customer_flag` WHERE `customer_flag_id` = '" . (int)$customer_flag_id . "'");
	}

	/**
	 * Get Flag
	 *
	 * @param int $customer_flag_id
	 *
	 * @return array<string, mixed>
	 */
	public function getFlag(int $customer_flag_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_flag` WHERE `customer_flag_id` = '" . (int)$customer_flag_id . "'")->row;
	}

	/**
	 * Get Flags
	 *
	 * @param string $search
	 * @param int    $start
	 * @param int    $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getFlags(string $search = '', int $start = 0, int $limit = 20): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_flag`" . $this->search($search) . " ORDER BY `customer_flag_id` DESC LIMIT " . max(0, $start) . "," . max(1, $limit))->rows;
	}

	/**
	 * Get Total Flags
	 *
	 * @param string $search
	 *
	 * @return int
	 */
	public function getTotalFlags(string $search = ''): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "customer_flag`" . $this->search($search))->row['total'];
	}

	/**
	 * Get History
	 *
	 * The other orders of the same person, by status
	 *
	 * @param int    $order_id
	 * @param string $email
	 * @param string $telephone
	 *
	 * @return array<int, array{name: string, total: int}>
	 */
	public function getHistory(int $order_id, string $email, string $telephone): array {
		$phone = \Fcommerce\System\Library\CustomerFlag::phone($telephone);

		$same = [];

		if ($email !== '') {
			$same[] = "`o`.`email` = '" . $this->db->escape($email) . "'";
		}

		if ($phone !== '') {
			$same[] = "REPLACE(REPLACE(REPLACE(`o`.`telephone`, ' ', ''), '-', ''), '.', '') LIKE '%" . $this->db->escape($phone) . "'";
		}

		if (!$same) {
			return [];
		}

		return $this->db->query("SELECT `os`.`name`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "order` `o` LEFT JOIN `" . DB_PREFIX . "order_status` `os` ON (`os`.`order_status_id` = `o`.`order_status_id` AND `os`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `o`.`order_status_id` > '0' AND `o`.`order_id` != '" . (int)$order_id . "' AND (" . implode(" OR ", $same) . ") GROUP BY `o`.`order_status_id` ORDER BY `total` DESC")->rows;
	}

	/**
	 * @param string $search
	 *
	 * @return string SQL
	 */
	private function search(string $search): string {
		if (trim($search) === '') {
			return "";
		}

		$like = "LIKE '%" . $this->db->escape(trim($search)) . "%'";

		return " WHERE `email` " . $like . " OR `telephone` " . $like . " OR `comment` " . $like;
	}
}
