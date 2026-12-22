<?php
namespace Fcommerce\System\Library;
/**
 * Class Business
 *
 * The details a business gives for its invoice, kept with the order and with the customer. The shop and the admin both use
 * it: new \Fcommerce\System\Library\Business($this->registry)
 */
class Business {
	/**
	 * Settings of System > Invoices, with the value a new shop starts with. Fields: 0 off, 1 optional, 2 required.
	 */
	public const DEFAULTS = [
		'business_status'     => 1,
		'business_tax_office' => 1,
		'business_activity'   => 1,
		'business_address'    => 1,
		'business_vies'       => 1,
		'business_strict'     => 0,
		'business_exempt'     => 0
	];
	public const FIELDS = ['company', 'vat_id', 'tax_office', 'activity', 'address'];
	/**
	 * @var object
	 */
	private object $db;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
	}

	/**
	 * @param int $order_id
	 *
	 * @return array<string, mixed> empty for a receipt
	 */
	public function getOrder(int $order_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_business` WHERE `order_id` = '" . (int)$order_id . "'")->row;
	}

	/**
	 * @param int                  $order_id
	 * @param array<string, mixed> $data     empty for a receipt
	 *
	 * @return void
	 */
	public function setOrder(int $order_id, array $data): void {
		if (empty($data['company'])) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "order_business` WHERE `order_id` = '" . (int)$order_id . "'");
		} else {
			$this->db->query("REPLACE INTO `" . DB_PREFIX . "order_business` SET `order_id` = '" . (int)$order_id . "', " . $this->values($data) . ", `verified` = '" . (int)!empty($data['verified']) . "', `exempt` = '" . (int)!empty($data['exempt']) . "'");
		}
	}

	/**
	 * @param int $customer_id
	 *
	 * @return array<string, mixed>
	 */
	public function getCustomer(int $customer_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_business` WHERE `customer_id` = '" . (int)$customer_id . "'")->row;
	}

	/**
	 * @param int                  $customer_id
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function setCustomer(int $customer_id, array $data): void {
		$this->db->query("REPLACE INTO `" . DB_PREFIX . "customer_business` SET `customer_id` = '" . (int)$customer_id . "', " . $this->values($data));
	}

	/**
	 * Lines to show in an order, an email or on paper
	 *
	 * @param array<string, mixed> $data
	 * @param object               $language the language library
	 * @param string               $code     another language than the page's, for an email
	 *
	 * @return array<int, array{name: string, value: string}>
	 */
	public static function lines(array $data, object $language, string $code = ''): array {
		$lines = [];

		$language->load('common/business', 'business', $code);

		foreach (self::FIELDS as $field) {
			if (!empty($data[$field])) {
				$lines[] = ['name' => (string)$language->get('business_entry_' . $field), 'value' => (string)$data[$field]];
			}
		}

		if (!empty($data['exempt'])) {
			$lines[] = ['name' => (string)$language->get('business_text_note'), 'value' => (string)$language->get('business_text_exempt')];
		}

		return $lines;
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return string SQL
	 */
	private function values(array $data): string {
		$values = [];

		foreach (self::FIELDS as $field) {
			$values[] = "`" . $field . "` = '" . $this->db->escape(mb_substr((string)($data[$field] ?? ''), 0, 255, 'UTF-8')) . "'";
		}

		return implode(', ', $values);
	}
}
