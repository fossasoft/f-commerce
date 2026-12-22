<?php
namespace Fcommerce\System\Library\Cart;
/**
 * Class Customer
 *
 * @package Fcommerce\System\Library\Cart
 */
class Customer {
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $config;
	/**
	 * @var object
	 */
	private object $session;
	/**
	 * @var int
	 */
	private int $customer_id = 0;
	/**
	 * @var string
	 */
	private string $firstname = '';
	/**
	 * @var string
	 */
	private string $lastname = '';
	/**
	 * @var int
	 */
	private int $customer_group_id = 0;
	/**
	 * @var string
	 */
	private string $email = '';
	/**
	 * @var string
	 */
	private string $telephone = '';
	/**
	 * @var bool
	 */
	private bool $newsletter = false;
	/**
	 * @var bool
	 */
	private bool $safe = false;
	/**
	 * @var bool
	 */
	private bool $commenter = false;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->session = $registry->get('session');

		if (isset($this->session->data['customer_id'])) {
			$customer_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . (int)$this->session->data['customer_id'] . "' AND `status` = '1'");

			// A changed password ends the sessions that were opened with the old one
			if ($customer_query->num_rows && $this->isCurrent((string)$customer_query->row['password'])) {
				$this->customer_id = $customer_query->row['customer_id'];
				$this->firstname = $customer_query->row['firstname'];
				$this->lastname = $customer_query->row['lastname'];
				$this->customer_group_id = $customer_query->row['customer_group_id'];
				$this->email = $customer_query->row['email'];
				$this->telephone = $customer_query->row['telephone'];
				$this->newsletter = $customer_query->row['newsletter'];
				$this->safe = (bool)$customer_query->row['safe'];
				$this->commenter = (bool)$customer_query->row['commenter'];

				if ((int)$customer_query->row['language_id'] != (int)$this->config->get('config_language_id') || $customer_query->row['ip'] !== fc_get_ip()) {
					$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET `language_id` = '" . (int)$this->config->get('config_language_id') . "', `ip` = '" . $this->db->escape(fc_get_ip()) . "' WHERE `customer_id` = '" . (int)$this->customer_id . "'");
				}
			} else {
				$this->logout();
			}
		}
	}

	/**
	 * Login
	 *
	 * @param string $email
	 * @param string $password
	 * @param bool   $override
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $login = $this->customer->login($email, $password, $override);
	 */
	public function login(string $email, string $password, bool $override = false): bool {
		$customer_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer` WHERE LCASE(`email`) = '" . $this->db->escape(fc_strtolower($email)) . "' AND `status` = '1'");

		if ($customer_query->row) {
			if (!$override) {
				if (password_verify($password, $customer_query->row['password'])) {
					$rehash = password_needs_rehash($customer_query->row['password'], PASSWORD_DEFAULT);
				} elseif (isset($customer_query->row['salt']) && strlen($customer_query->row['password']) == 40 && hash_equals($customer_query->row['password'], sha1($customer_query->row['salt'] . sha1($customer_query->row['salt'] . sha1($password))))) {
					$rehash = true;
				} elseif (strlen($customer_query->row['password']) == 32 && hash_equals($customer_query->row['password'], md5($password))) {
					$rehash = true;
				} else {
					return false;
				}

				if ($rehash) {
					$customer_query->row['password'] = password_hash($password, PASSWORD_DEFAULT);

					$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET `password` = '" . $this->db->escape($customer_query->row['password']) . "' WHERE `customer_id` = '" . (int)$customer_query->row['customer_id'] . "'");
				}
			}

			$this->session->data['customer_id'] = $customer_query->row['customer_id'];
			$this->session->data['customer_key'] = self::key((string)$customer_query->row['password']);

			$this->customer_id = $customer_query->row['customer_id'];
			$this->firstname = $customer_query->row['firstname'];
			$this->lastname = $customer_query->row['lastname'];
			$this->customer_group_id = $customer_query->row['customer_group_id'];
			$this->email = $customer_query->row['email'];
			$this->telephone = $customer_query->row['telephone'];
			$this->newsletter = $customer_query->row['newsletter'];
			$this->safe = (bool)$customer_query->row['safe'];
			$this->commenter = (bool)$customer_query->row['commenter'];

			$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET `language_id` = '" . (int)$this->config->get('config_language_id') . "', `ip` = '" . $this->db->escape(fc_get_ip()) . "' WHERE `customer_id` = '" . (int)$this->customer_id . "'");

			return true;
		} else {
			return false;
		}
	}

	/**
	 * Key
	 *
	 * A short mark of the password, kept in the session. It says nothing about the password itself.
	 *
	 * @param string $password the stored, hashed password
	 *
	 * @return string
	 */
	private static function key(string $password): string {
		return substr(hash('sha256', $password), 0, 24);
	}

	/**
	 * Is Current
	 *
	 * Sessions from before this check get their mark now
	 *
	 * @param string $password the stored, hashed password
	 *
	 * @return bool
	 */
	private function isCurrent(string $password): bool {
		if (!isset($this->session->data['customer_key'])) {
			$this->session->data['customer_key'] = self::key($password);
		}

		return hash_equals(self::key($password), (string)$this->session->data['customer_key']);
	}

	/**
	 * Keep Session
	 *
	 * Call it after the person who is logged in changed their own password, so this session goes on. The others end.
	 *
	 * @return void
	 */
	public function keepSession(): void {
		$query = $this->db->query("SELECT `password` FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . (int)$this->customer_id . "'");

		if ($query->num_rows) {
			$this->session->data['customer_key'] = self::key((string)$query->row['password']);

			// A page that is still loading would write the old mark back under the old ID
			$this->session->regenerate();
		}
	}

	/**
	 * Logout
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->customer->logout();
	 */
	public function logout(): void {
		unset($this->session->data['customer_id'], $this->session->data['customer_key']);

		$this->customer_id = 0;
		$this->firstname = '';
		$this->lastname = '';
		$this->customer_group_id = 0;
		$this->email = '';
		$this->telephone = '';
		$this->newsletter = false;
		$this->safe = false;
		$this->commenter = false;
	}

	/**
	 * Is Logged
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $logged = $this->customer->isLogged();
	 */
	public function isLogged(): bool {
		return $this->customer_id ? true : false;
	}

	/**
	 * Get Id
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $customer_id = $this->customer->getId();
	 */
	public function getId(): int {
		return $this->customer_id;
	}

	/**
	 * Get First Name
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $firstname = $this->customer->getFirstName();
	 */
	public function getFirstName(): string {
		return $this->firstname;
	}

	/**
	 * Get Last Name
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $lastname = $this->customer->getLastName();
	 */
	public function getLastName(): string {
		return $this->lastname;
	}

	/**
	 * Get Group Id
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $group_id = $this->customer->getGroupId();
	 */
	public function getGroupId(): int {
		return $this->customer_group_id;
	}

	/**
	 * Get Email
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $customer = $this->customer->getEmail();
	 */
	public function getEmail(): string {
		return $this->email;
	}

	/**
	 * Get Telephone
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $telephone = $this->customer->getTelephone();
	 */
	public function getTelephone(): string {
		return $this->telephone;
	}

	/**
	 * Get Newsletter
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $newsletter = $this->customer->getNewsletter();
	 */
	public function getNewsletter(): bool {
		return $this->newsletter;
	}

	/**
	 * Is Safe
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $safe = $this->customer->isSafe();
	 */
	public function isSafe(): bool {
		return $this->safe;
	}

	/**
	 * Is Commenter
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $customer = $this->customer->isCommenter();
	 */
	public function isCommenter(): bool {
		return $this->commenter;
	}

	/**
	 * Get Address Id
	 *
	 * @return int address record
	 *
	 * @example
	 *
	 * $address_id = $this->customer->getAddressId();
	 */
	public function getAddressId(): int {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "address` WHERE `customer_id` = '" . (int)$this->customer_id . "' AND `default` = '1'");

		if ($query->num_rows) {
			return (int)$query->row['address_id'];
		} else {
			return 0;
		}
	}

	/**
	 * Get Balance
	 *
	 * @return float total number of balance records
	 *
	 * @example
	 *
	 * $balance = $this->customer->getBalance();
	 */
	public function getBalance(): float {
		if (!$this->customer_id) {
			return 0;
		}

		$query = $this->db->query("SELECT SUM(`amount`) AS `total` FROM `" . DB_PREFIX . "customer_transaction` WHERE `customer_id` = '" . (int)$this->customer_id . "'");

		return (float)$query->row['total'];
	}

	/**
	 * Get Reward Points
	 *
	 * @return float total number of reward point records
	 *
	 * @example
	 *
	 * $reward_total = $this->customer->getRewardPoints();
	 */
	public function getRewardPoints(): float {
		if (!$this->customer_id) {
			return 0;
		}

		$query = $this->db->query("SELECT SUM(`points`) AS `total` FROM `" . DB_PREFIX . "customer_reward` WHERE `customer_id` = '" . (int)$this->customer_id . "'");

		return (float)$query->row['total'];
	}
}
