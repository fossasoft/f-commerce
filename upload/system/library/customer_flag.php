<?php
namespace Fcommerce\System\Library;
/**
 * Class Customer Flag
 *
 * Finds the flags of a person by email or telephone. Customers > Flags in the admin writes them.
 */
class CustomerFlag {
	public const TYPES = ['warning', 'info', 'good'];
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var bool whether System > Features has them on
	 */
	private bool $status;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->status = !$registry->has('feature') || $registry->get('feature')->on('flag');
	}

	/**
	 * The last ten digits: +30 694 123 4567 and 6941234567 are the same telephone
	 *
	 * @param string $telephone
	 *
	 * @return string
	 */
	public static function phone(string $telephone): string {
		$digits = (string)preg_replace('/\D/', '', $telephone);

		return strlen($digits) < 6 ? '' : substr($digits, -10);
	}

	/**
	 * @param string $email
	 * @param string $telephone
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function find(string $email, string $telephone): array {
		return $this->findAll([['email' => $email, 'telephone' => $telephone]])[0];
	}

	/**
	 * Flags for many people with one question to the database
	 *
	 * @param array<int|string, array<string, mixed>> $people each with email and telephone
	 *
	 * @return array<int|string, array<int, array<string, mixed>>> the flags with the same keys
	 */
	public function findAll(array $people): array {
		$emails = [];
		$phones = [];
		$found = array_fill_keys(array_keys($people), []);

		foreach ($people as $key => $person) {
			$emails[$key] = mb_strtolower(trim((string)($person['email'] ?? '')), 'UTF-8');
			$phones[$key] = self::phone((string)($person['telephone'] ?? ''));
		}

		$list = fn (array $values): string => implode(',', array_map(fn (string $value): string => "'" . $this->db->escape($value) . "'", array_unique(array_filter($values))));

		$where = [];

		if ($list($emails)) {
			$where[] = "`email` IN (" . $list($emails) . ")";
		}

		if ($list($phones)) {
			$where[] = "`telephone` IN (" . $list($phones) . ")";
		}

		if (!$where || !$this->status) {
			return $found;
		}

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_flag` WHERE " . implode(" OR ", $where) . " ORDER BY `customer_flag_id` DESC")->rows as $flag) {
			foreach (array_keys($people) as $key) {
				if (($flag['email'] !== '' && $flag['email'] === $emails[$key]) || ($flag['telephone'] !== '' && $flag['telephone'] === $phones[$key])) {
					$found[$key][] = $flag;
				}
			}
		}

		return $found;
	}
}
