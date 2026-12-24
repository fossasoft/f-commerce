<?php
namespace Fcommerce\Catalog\Model\Account;
/**
 * Class Withdrawal
 *
 * Customers who withdraw from an order without a reason, as EU law allows (directive 2011/83/EU, article 11a). Everyone can
 * send a statement, also without an account, and no statement is lost: one whose order is not found is kept too.
 *
 * Can be called using $this->load->model('account/withdrawal');
 *
 * @package Fcommerce\Catalog\Model\Account
 */
class Withdrawal extends \Fcommerce\System\Engine\Model {
	/**
	 * Days that the button stays on an order after the last day, because the shop does not know when the parcel arrived
	 */
	private const DELIVERY = 14;
	/**
	 * Confirmations to one email address in a day: anyone can write any address. The others wait, see cron/withdrawal.
	 */
	private const MAILS = 10;
	/**
	 * Statements for one order that are taken from the customer who placed it, without another limit
	 */
	private const STATEMENTS = 20;

	/**
	 * Add Withdrawal
	 *
	 * @param array<string, mixed> $data order_id, order_number, name, email, products (the whole order when empty) and code: the same code is taken only once
	 *
	 * @return int 0 when it is there already
	 *
	 * @example
	 *
	 * $this->load->model('account/withdrawal');
	 *
	 * $withdrawal_id = $this->model_account_withdrawal->addWithdrawal($data);
	 */
	public function addWithdrawal(array $data): int {
		// Text that cannot be written down must not turn some products into the whole order
		$products = $data['products'] ? json_encode(array_values($data['products']), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) : '';

		$lock = $this->db->escape(DB_PREFIX . 'withdrawal.' . $data['code']);

		$this->db->query("SELECT GET_LOCK('" . $lock . "', 10)");

		try {
			if ($this->getWithdrawalIdByCode($data['code'])) {
				return 0;
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "withdrawal` SET `code` = '" . $this->db->escape($data['code']) . "', `store_id` = '" . (int)$this->config->get('config_store_id') . "', `language_id` = '" . (int)$this->config->get('config_language_id') . "', `order_id` = '" . (int)$data['order_id'] . "', `customer_id` = '" . (int)$this->customer->getId() . "', `order_number` = '" . $this->db->escape((string)$data['order_number']) . "', `name` = '" . $this->db->escape((string)$data['name']) . "', `email` = '" . $this->db->escape((string)$data['email']) . "', `products` = '" . $this->db->escape($products) . "', `status` = 'new', `comment` = '', `date_added` = NOW(), `date_modified` = NOW()");

			return $this->db->getLastId();
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
		}
	}

	/**
	 * Get Withdrawal ID By Code
	 *
	 * @param string $code
	 *
	 * @return int 0 when there is none
	 */
	public function getWithdrawalIdByCode(string $code): int {
		return (int)($this->db->query("SELECT `withdrawal_id` FROM `" . DB_PREFIX . "withdrawal` WHERE `code` = '" . $this->db->escape($code) . "'")->row['withdrawal_id'] ?? 0);
	}

	/**
	 * Get Withdrawal
	 *
	 * @param int $withdrawal_id
	 *
	 * @return array<string, mixed> with products as a list
	 */
	public function getWithdrawal(int $withdrawal_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "withdrawal` WHERE `withdrawal_id` = '" . (int)$withdrawal_id . "'")->row;

		return $row ? ['products' => self::products($row['products'])] + $row : [];
	}

	/**
	 * Get Withdrawals By Order ID
	 *
	 * @param int $order_id
	 *
	 * @return array<int, array<string, mixed>> newest first
	 */
	public function getWithdrawalsByOrderId(int $order_id): array {
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "withdrawal` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `withdrawal_id` DESC")->rows;

		return array_map(static fn (array $row): array => ['products' => self::products($row['products'])] + $row, $rows);
	}

	/**
	 * @param string $json from the table
	 *
	 * @return array<int, array<string, mixed>> empty only for the whole order
	 */
	public static function products(string $json): array {
		if ($json === '') {
			return [];
		}

		$products = json_decode($json, true);

		return is_array($products) && $products ? $products : [['text' => '?']];
	}

	/**
	 * Is it from the customer who placed the order? Then it is always taken, up to a number that nobody needs.
	 *
	 * @param int $order_id
	 *
	 * @return bool
	 */
	public function isTaken(int $order_id): bool {
		$order_info = $order_id ? $this->getOrder($order_id) : [];

		return $order_info && (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "withdrawal` WHERE `order_id` = '" . (int)$order_id . "'")->row['total'] < self::STATEMENTS;
	}

	/**
	 * Statements whose confirmation could not be sent yet. The newest ones are being sent right now.
	 *
	 * @param int $limit
	 *
	 * @return array<int, int> withdrawal IDs, in no order: addresses that always fail do not hold up the others
	 */
	public function getUnsent(int $limit = 50): array {
		return array_map('intval', array_column($this->db->query("SELECT `withdrawal_id` FROM `" . DB_PREFIX . "withdrawal` WHERE `date_mailed` IS NULL AND `date_added` > DATE_SUB(NOW(), INTERVAL 14 DAY) AND `date_added` < DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY RAND() LIMIT " . max(1, $limit))->rows, 'withdrawal_id'));
	}

	/**
	 * May another confirmation go to this address today?
	 *
	 * @param string $email
	 *
	 * @return bool
	 */
	public function isMailAllowed(string $email): bool {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "withdrawal` WHERE `date_mailed` > DATE_SUB(NOW(), INTERVAL 1 DAY) AND LCASE(`email`) = '" . $this->db->escape(fc_strtolower($email)) . "'")->row['total'] < self::MAILS;
	}

	/**
	 * Edit Mailed
	 *
	 * @param int $withdrawal_id
	 *
	 * @return void
	 */
	public function editMailed(int $withdrawal_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "withdrawal` SET `date_mailed` = NOW() WHERE `withdrawal_id` = '" . (int)$withdrawal_id . "'");
	}

	/**
	 * The order a visitor means: their own when logged in, or one with this email address
	 *
	 * @param int    $order_id
	 * @param string $email
	 *
	 * @return array<string, mixed>
	 */
	public function getOrder(int $order_id, string $email = ''): array {
		$order_info = $this->db->query("SELECT `order_id`, `customer_id`, `firstname`, `lastname`, `email`, `order_status_id`, `date_added` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "' AND `order_status_id` > '0'")->row;

		if (!$order_info) {
			return [];
		}

		$plain = static fn (string $text): string => fc_strtolower(trim(html_entity_decode($text, ENT_QUOTES, 'UTF-8')));

		if ($this->isOwn($order_info) || ($email !== '' && $plain($order_info['email']) === $plain($email))) {
			return $order_info;
		}

		return [];
	}

	/**
	 * @param array<string, mixed> $order_info
	 *
	 * @return bool this customer is logged in and placed it
	 */
	public function isOwn(array $order_info): bool {
		return $this->customer->isLogged() && (int)$order_info['customer_id'] && (int)$order_info['customer_id'] === (int)$this->customer->getId();
	}

	/**
	 * The latest orders of the customer that they can still withdraw from
	 *
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getOrders(int $limit = 10): array {
		if (!$this->customer->isLogged()) {
			return [];
		}

		$orders = $this->db->query("SELECT `order_id`, `customer_id`, `date_added`, `total`, `currency_code`, `currency_value` FROM `" . DB_PREFIX . "order` WHERE `customer_id` = '" . (int)$this->customer->getId() . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `order_status_id` > '0' ORDER BY `order_id` DESC LIMIT " . max(1, $limit))->rows;

		return array_values(array_filter($orders, fn (array $order): bool => $this->isOpen((int)$order['order_id'])));
	}

	/**
	 * What was bought, one line for each product with its options
	 *
	 * @param int $order_id
	 *
	 * @return array<int, array{name: string, model: string, option: string, quantity: int}> by order_product_id
	 */
	public function getProducts(int $order_id): array {
		$products = [];

		foreach ($this->db->query("SELECT `order_product_id`, `name`, `model`, `quantity` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `order_product_id`")->rows as $row) {
			$options = $this->db->query("SELECT `name`, `value` FROM `" . DB_PREFIX . "order_option` WHERE `order_id` = '" . (int)$order_id . "' AND `order_product_id` = '" . (int)$row['order_product_id'] . "' AND `type` != 'file' ORDER BY `order_option_id`")->rows;

			$products[(int)$row['order_product_id']] = [
				'name'     => $row['name'],
				'model'    => $row['model'],
				'option'   => implode(', ', array_map(static fn (array $option): string => $option['name'] . ': ' . $option['value'], $options)),
				'quantity' => (int)$row['quantity']
			];
		}

		return $products;
	}

	/**
	 * Should the order show the withdrawal button?
	 *
	 * An order with company details is not from a consumer. The days count from the delivery, which the shop does not know: the
	 * button stays some days more after the order is complete, and until then it is always there.
	 *
	 * @param int $order_id
	 *
	 * @return bool
	 */
	public function isOpen(int $order_id): bool {
		if (!$this->config->get('config_withdrawal_status') || (new \Fcommerce\System\Library\Business($this->registry))->getOrder($order_id)) {
			return false;
		}

		// The whole order was already withdrawn
		if ($this->db->query("SELECT `withdrawal_id` FROM `" . DB_PREFIX . "withdrawal` WHERE `order_id` = '" . (int)$order_id . "' AND `products` = '' AND `status` != 'refused' LIMIT 1")->num_rows) {
			return false;
		}

		$complete = implode(',', array_map('intval', (array)$this->config->get('config_complete_status'))) ?: '0';

		$row = $this->db->query("SELECT MIN(`date_added`) AS `date_added` FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = '" . (int)$order_id . "' AND `order_status_id` IN (" . $complete . ")")->row;

		return empty($row['date_added']) || strtotime($row['date_added']) > strtotime('-' . ($this->getDays() + self::DELIVERY) . ' days');
	}

	/**
	 * @return int how many days customers have
	 */
	public function getDays(): int {
		return max(1, (int)($this->config->get('config_withdrawal_days') ?: 14));
	}
}
