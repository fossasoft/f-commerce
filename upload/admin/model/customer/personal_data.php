<?php
namespace Fcommerce\Admin\Model\Customer;
/**
 * Class PersonalData
 *
 * Everything the shop has about one person, for a request to export it: regulation 2016/679, articles 15 and 20.
 *
 * An extension with data of its own adds it with an event after getData: admin/model/customer/personal_data.getData/after.
 *
 * Can be loaded using $this->load->model('customer/personal_data');
 *
 * @package Fcommerce\Admin\Model\Customer
 */
class PersonalData extends \Fcommerce\System\Engine\Model {
	/**
	 * Columns that say nothing about the person, or that open an account
	 */
	private const LEAVE = ['password', 'token', 'code', 'payment_address_format', 'shipping_address_format', 'payment_address_id', 'shipping_address_id', 'payment_country_id', 'shipping_country_id', 'payment_zone_id', 'shipping_zone_id', 'currency_id', 'affiliate_id', 'marketing_id', 'sort_order'];
	/**
	 * Columns with a list in them
	 */
	private const LISTS = ['custom_field', 'payment_custom_field', 'shipping_custom_field', 'payment_method', 'shipping_method', 'option', 'data', 'products'];

	/**
	 * Get Data
	 *
	 * @param string $email
	 *
	 * @return array<string, mixed> by kind, without the kinds that have nothing
	 *
	 * @example
	 *
	 * $this->load->model('customer/personal_data');
	 *
	 * $data = $this->model_customer_personal_data->getData($email);
	 */
	public function getData(string $email): array {
		$email = fc_strtolower(trim($email));

		if ($email === '') {
			return [];
		}

		$data = [];

		$same = "= '" . $this->db->escape($email) . "'";
		$customers = $this->rows("SELECT `c`.*, `cgd`.`name` AS `customer_group` FROM `" . DB_PREFIX . "customer` `c` LEFT JOIN `" . DB_PREFIX . "customer_group_description` `cgd` ON (`cgd`.`customer_group_id` = `c`.`customer_group_id` AND `cgd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `c`.`email` " . $same);

		$data['account'] = $customers;

		// Without an account there is nobody: 0 is every visitor
		$ids = implode(',', array_map('intval', array_column($customers, 'customer_id'))) ?: 'NULL';

		$data['addresses'] = $this->rows("SELECT `a`.*, `cd`.`name` AS `country`, `zd`.`name` AS `zone` FROM `" . DB_PREFIX . "address` `a` LEFT JOIN `" . DB_PREFIX . "country_description` `cd` ON (`cd`.`country_id` = `a`.`country_id` AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "zone_description` `zd` ON (`zd`.`zone_id` = `a`.`zone_id` AND `zd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `a`.`customer_id` IN (" . $ids . ")");

		// By account
		foreach (['business' => 'customer_business', 'affiliate' => 'customer_affiliate', 'notes' => 'customer_history', 'logins' => 'customer_ip', 'activity' => 'customer_activity', 'searches' => 'customer_search', 'reward_points' => 'customer_reward', 'store_credit' => 'customer_transaction', 'article_comments' => 'article_comment'] as $kind => $table) {
			$data[$kind] = $this->rows("SELECT * FROM `" . DB_PREFIX . $table . "` WHERE `customer_id` IN (" . $ids . ")");
		}

		$name = "LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `t`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')";

		foreach (['wishlist' => 'customer_wishlist', 'cart' => 'cart', 'reviews' => 'review'] as $kind => $table) {
			$data[$kind] = $this->rows("SELECT `t`.*, `pd`.`name` AS `product` FROM `" . DB_PREFIX . $table . "` `t` " . $name . " WHERE `t`.`customer_id` IN (" . $ids . ")", ['session_id', 'override']);
		}

		// Orders, also those without an account
		$data['orders'] = $this->rows("SELECT * FROM `" . DB_PREFIX . "order` WHERE (`email` " . $same . " OR (`customer_id` > '0' AND `customer_id` IN (" . $ids . "))) AND `order_status_id` > '0' ORDER BY `order_id`");

		$orders = implode(',', array_map('intval', array_column($data['orders'], 'order_id'))) ?: 'NULL';
		$data['orders'] = $this->parts($data['orders'], 'order_id', ['products' => 'order_product', 'options' => 'order_option', 'totals' => 'order_total', 'history' => 'order_history', 'invoice_details' => 'order_business', 'visit' => 'order_visit']);
		$parts = [];

		foreach ($this->rows("SELECT `ol`.`order_id`, `ol`.`code` AS `kind`, `lt`.`title`, `ol`.`date_added` FROM `" . DB_PREFIX . "order_legal` `ol` INNER JOIN `" . DB_PREFIX . "legal_text` `lt` ON (`lt`.`legal_text_id` = `ol`.`legal_text_id`) WHERE `ol`.`order_id` IN (" . $orders . ")") as $row) {
			$parts[$row['order_id']]['terms_agreed'][] = array_diff_key($row, ['order_id' => 0]);
		}

		foreach ($data['orders'] as $key => $order) {
			$data['orders'][$key] += $parts[$order['order_id']] ?? [];
		}

		$data['subscriptions'] = $this->parts($this->rows("SELECT * FROM `" . DB_PREFIX . "subscription` WHERE `customer_id` IN (" . $ids . ")"), 'subscription_id', ['products' => 'subscription_product', 'options' => 'subscription_option', 'history' => 'subscription_history']);
		$data['returns'] = $this->parts($this->rows("SELECT * FROM `" . DB_PREFIX . "return` WHERE `email` " . $same . " OR (`customer_id` > '0' AND `customer_id` IN (" . $ids . "))"), 'return_id', ['history' => 'return_history']);
		$data['withdrawals'] = $this->rows("SELECT * FROM `" . DB_PREFIX . "withdrawal` WHERE `email` " . $same . " OR `order_id` IN (" . $orders . ")");
		$data['stock_wait'] = $this->rows("SELECT product_id, store_id, date_added FROM `" . DB_PREFIX . "stock_wait` WHERE email " . $same);
		$data['recalls'] = $this->rows("SELECT `rc`.`name`, `rc`.`orders`, `rc`.`date_added`, `rc`.`date_mailed`, `r`.`type` FROM `" . DB_PREFIX . "recall_customer` `rc` INNER JOIN `" . DB_PREFIX . "recall` `r` ON (`r`.`recall_id` = `rc`.`recall_id`) WHERE `rc`.`email` " . $same);
		$data['flags'] = $this->rows("SELECT `type`, `comment`, `no_cod`, `date_added` FROM `" . DB_PREFIX . "customer_flag` WHERE `email` " . $same);
		$data['requests'] = $this->rows("SELECT `action`, `status`, `date_added` FROM `" . DB_PREFIX . "gdpr` WHERE `email` " . $same);
		$data['newsletter_stopped'] = (bool)(new \Fcommerce\System\Library\Unsubscribe($this->registry))->stopped([$email]);

		return array_filter($data);
	}

	/**
	 * The same as a file that a person can open and another program can read
	 *
	 * @param string $email
	 *
	 * @return string JSON
	 */
	public function getFile(string $email): string {
		$this->load->model('customer/personal_data');

		return (string)json_encode([
			'shop'    => html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'),
			'email'   => $email,
			'created' => date('c'),
			'data'    => $this->model_customer_personal_data->getData($email)
		], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 * Add to each record what other tables have about it
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param string                           $key    column that they share
	 * @param array<string, string>            $tables by the name in the file
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function parts(array $rows, string $key, array $tables): array {
		$ids = implode(',', array_map('intval', array_column($rows, $key)));
		$parts = [];

		foreach ($ids === '' ? [] : $tables as $part => $table) {
			foreach ($this->rows("SELECT * FROM `" . DB_PREFIX . $table . "` WHERE `" . $key . "` IN (" . $ids . ")") as $row) {
				$parts[$row[$key]][$part][] = array_diff_key($row, [$key => 0]);
			}
		}

		foreach ($rows as $number => $row) {
			$rows[$number] += $parts[$row[$key]] ?? [];
		}

		return $rows;
	}

	/**
	 * Records as a person reads them: without keys, and with the characters that were typed
	 *
	 * @param string             $sql
	 * @param array<int, string> $leave columns to leave out
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $sql, array $leave = []): array {
		$rows = [];

		foreach ($this->db->query($sql)->rows as $row) {
			$row = array_diff_key($row, array_flip(array_merge(self::LEAVE, $leave)));

			foreach ($row as $key => $value) {
				if (in_array($key, self::LISTS, true) && is_string($value) && $value !== '') {
					$row[$key] = json_decode($value, true) ?? $value;
				} elseif (is_string($value)) {
					$row[$key] = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
				}
			}

			$rows[] = array_filter($row, static fn (mixed $value): bool => $value !== '' && $value !== null && $value !== []);
		}

		return $rows;
	}
}
