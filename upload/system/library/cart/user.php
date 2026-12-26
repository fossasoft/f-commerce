<?php
namespace Fcommerce\System\Library\Cart;
/**
 * Class User
 *
 * @package Fcommerce\System\Library\Cart
 */
class User {
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $session;
	/**
	 * @var ?object
	 */
	private ?object $feature;
	/**
	 * @var int
	 */
	private int $user_id = 0;
	/**
	 * @var string
	 */
	private string $username = '';
	/**
	 * @var string
	 */
	private string $firstname = '';
	/**
	 * @var string
	 */
	private string $lastname = '';
	/**
	 * @var string
	 */
	private string $email = '';
	/**
	 * @var int
	 */
	private int $user_group_id = 0;
	/**
	 * @var array<string, array<int, string>>
	 */
	private array $permission = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->session = $registry->get('session');
		$this->feature = $registry->get('feature');

		if (isset($this->session->data['user_id'])) {
			$user_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE `user_id` = '" . (int)$this->session->data['user_id'] . "' AND `status` = '1'");

			// A changed password ends the sessions that were opened with the old one
			if ($user_query->num_rows && $this->isCurrent((string)$user_query->row['password'])) {
				$this->user_id = $user_query->row['user_id'];
				$this->username = $user_query->row['username'];
				$this->firstname = $user_query->row['firstname'];
				$this->lastname = $user_query->row['lastname'];
				$this->email = $user_query->row['email'];
				$this->user_group_id = $user_query->row['user_group_id'];

				if (empty($this->session->data['task']) && $user_query->row['ip'] !== fc_get_ip()) {
					$this->db->query("UPDATE `" . DB_PREFIX . "user` SET `ip` = '" . $this->db->escape(fc_get_ip()) . "' WHERE `user_id` = '" . (int)$this->session->data['user_id'] . "'");
				}

				$user_group_query = $this->db->query("SELECT `permission` FROM `" . DB_PREFIX . "user_group` WHERE `user_group_id` = '" . (int)$user_query->row['user_group_id'] . "'");

				$permissions = json_decode($user_group_query->row['permission'], true);

				if (is_array($permissions)) {
					foreach ($permissions as $key => $value) {
						$this->permission[$key] = $value;
					}
				}
			} else {
				$this->logout();
			}
		}
	}

	/**
	 * Login
	 *
	 * @param string $username
	 * @param string $password
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $login = $this->user->login($username, $password);
	 */
	public function login(string $username, string $password): bool {
		$user_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE `username` = '" . $this->db->escape($username) . "' AND `status` = '1'");

		if ($user_query->num_rows) {
			if (password_verify($password, $user_query->row['password'])) {
				$rehash = password_needs_rehash($user_query->row['password'], PASSWORD_DEFAULT);
			} elseif (isset($user_query->row['salt']) && strlen($user_query->row['password']) == 40 && hash_equals($user_query->row['password'], sha1($user_query->row['salt'] . sha1($user_query->row['salt'] . sha1($password))))) {
				$rehash = true;
			} elseif (strlen($user_query->row['password']) == 32 && hash_equals($user_query->row['password'], md5($password))) {
				$rehash = true;
			} else {
				return false;
			}

			if ($rehash) {
				$user_query->row['password'] = password_hash($password, PASSWORD_DEFAULT);

				$this->db->query("UPDATE `" . DB_PREFIX . "user` SET `password` = '" . $this->db->escape($user_query->row['password']) . "' WHERE `user_id` = '" . (int)$user_query->row['user_id'] . "'");
			}

			$this->session->data['user_id'] = $user_query->row['user_id'];
			$this->session->data['user_key'] = self::key((string)$user_query->row['password']);

			$this->user_id = $user_query->row['user_id'];
			$this->username = $user_query->row['username'];
			$this->firstname = $user_query->row['firstname'];
			$this->lastname = $user_query->row['lastname'];
			$this->email = $user_query->row['email'];
			$this->user_group_id = $user_query->row['user_group_id'];

			$user_group_query = $this->db->query("SELECT `permission` FROM `" . DB_PREFIX . "user_group` WHERE `user_group_id` = '" . (int)$user_query->row['user_group_id'] . "'");

			$permissions = json_decode($user_group_query->row['permission'], true);

			if (is_array($permissions)) {
				foreach ($permissions as $key => $value) {
					$this->permission[$key] = $value;
				}
			}

			return true;
		} else {
			// Take as long as a real check, so the answer time does not tell which user names exist
			password_verify($password, '$2y$10$YMQ.lJWdwKMY.ECCLwlDfeycEzU0rZb0am.M.LIStgNDovrQJseme');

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
		if (!isset($this->session->data['user_key'])) {
			$this->session->data['user_key'] = self::key($password);
		}

		return hash_equals(self::key($password), (string)$this->session->data['user_key']);
	}

	/**
	 * Keep Session
	 *
	 * Call it after the person who is logged in changed their own password, so this session goes on. The others end.
	 *
	 * @return void
	 */
	public function keepSession(): void {
		$query = $this->db->query("SELECT `password` FROM `" . DB_PREFIX . "user` WHERE `user_id` = '" . (int)$this->user_id . "'");

		if ($query->num_rows) {
			$this->session->data['user_key'] = self::key((string)$query->row['password']);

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
	 * $this->user->logout();
	 */
	public function logout(): void {
		unset($this->session->data['user_id'], $this->session->data['user_key']);

		$this->user_id = 0;
		$this->username = '';
		$this->firstname = '';
		$this->lastname = '';
		$this->email = '';
		$this->user_group_id = 0;
	}

	/**
	 * Has Permission
	 *
	 * @param string $key
	 * @param string $value
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $permission = $this->user->hasPermission();
	 */
	public function hasPermission(string $key, string $value): bool {
		// Nobody can open the pages of a feature that is switched off, see System > Features
		if ($key == 'access' && $this->feature && $this->feature->blocks($value)) {
			return false;
		}

		if (isset($this->permission[$key])) {
			return in_array($value, $this->permission[$key]);
		} else {
			return false;
		}
	}

	/**
	 * Is Logged
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $logged = $this->user->isLogged();
	 */
	public function isLogged(): bool {
		return $this->user_id ? true : false;
	}

	/**
	 * Get Id
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $user_id = $this->user->getId();
	 */
	public function getId(): int {
		return $this->user_id;
	}

	/**
	 * Get User Name
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $username = $this->user->getUserName();
	 */
	public function getUserName(): string {
		return $this->username;
	}

	/**
	 * Get First Name
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $firstname = $this->user->getFirstName();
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
	 * $lastname = $this->user->getLastName();
	 */
	public function getLastName(): string {
		return $this->lastname;
	}

	/**
	 * Get Email
	 *
	 * @return string
	 *
	 * @example
	 *
	 * $user = $this->user->getEmail();
	 */
	public function getEmail(): string {
		return $this->email;
	}

	/**
	 * Get Group Id
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $group_id = $this->user->getGroupId();
	 */
	public function getGroupId(): int {
		return $this->user_group_id;
	}
}
