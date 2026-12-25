<?php
namespace Fcommerce\System\Library;
/**
 * Class Tracking
 *
 * What visitors do, in one form for every analytics extension: Google, Meta, TikTok or your own. A page puts its events in
 * the document, an ajax answer puts them in "track", and common.js gives them to extensions with fc.onTrack().
 *
 * An event has a name (as in Google Analytics), an id that is the same in the browser and on the server, and for products
 * value, currency and items. Prices are what the customer pays, in the currency they see.
 */
class Tracking {
	/**
	 * Cookies that say which ad or visit an order came from. They are kept with the order only after a yes to cookies.
	 */
	private const COOKIES = ['_fbp' => 'marketing', '_fbc' => 'marketing', '_ttp' => 'marketing', 'ttclid' => 'marketing', '_ga' => 'statistics', '_gcl_aw' => 'marketing'];
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $config;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(private \Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
	}

	/**
	 * An event with an id
	 *
	 * @param string               $name
	 * @param array<string, mixed> $data
	 * @param string               $id
	 *
	 * @return array<string, mixed>
	 */
	public static function event(string $name, array $data = [], string $id = ''): array {
		return ['event' => $name, 'id' => $id ?: bin2hex(random_bytes(10))] + $data;
	}

	/**
	 * An event about one product
	 *
	 * @param string               $name
	 * @param array<string, mixed> $product_info from getProduct()
	 * @param int                  $quantity
	 *
	 * @return array<string, mixed>
	 */
	public function product(string $name, array $product_info, int $quantity = 1): array {
		return $this->withItems($name, [['price' => (float)($product_info['special'] ?? 0) ?: (float)$product_info['price'], 'quantity' => $quantity] + $product_info]);
	}

	/**
	 * An event about the cart
	 *
	 * @param string               $name
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	public function cart(string $name, array $data = []): array {
		return $this->withItems($name, $this->registry->get('cart')->getProducts()) + $data;
	}

	/**
	 * The purchase event of an order, the same each time
	 *
	 * @param int $order_id
	 *
	 * @return array<string, mixed> empty when there is no such order
	 */
	public function purchase(int $order_id): array {
		$order_info = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;

		if (!$order_info) {
			return [];
		}

		$money = static fn (float $value): float => round($value * (float)$order_info['currency_value'], 2);

		$tax = $shipping = 0.0;
		$coupon = '';

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . $order_id . "'")->rows as $total) {
			if ($total['code'] == 'tax') {
				$tax += (float)$total['value'];
			} elseif ($total['code'] == 'shipping') {
				$shipping += (float)$total['value'];
			} elseif ($total['code'] == 'coupon' && preg_match('/\(([^()]+)\)\s*$/', $total['title'], $match)) {
				$coupon = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
			}
		}

		$products = $this->db->query("SELECT `product_id`, `name`, `model`, `quantity`, `price` + `tax` AS `price` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "'")->rows;

		$names = $this->names(array_column($products, 'product_id'));
		$items = [];

		foreach ($products as $product) {
			$items[] = $this->item($product, $money((float)$product['price']), $names);
		}

		return self::event('purchase', [
			'order_id' => $order_id,
			'value'    => $money((float)$order_info['total']),
			'tax'      => $money($tax),
			'shipping' => $money($shipping),
			'coupon'   => $coupon,
			'currency' => $order_info['currency_code'],
			'items'    => $items
		], 'order-' . $order_id);
	}

	/**
	 * Keep what is needed to tell an ad network about the order later, when the customer's browser is not there. A bank says
	 * that an order is paid from its own server, so there are no cookies then.
	 *
	 * @param int $order_id
	 *
	 * @return void
	 */
	public function saveVisit(int $order_id): void {
		$request = $this->registry->get('request');

		// 1 is a yes to all, 2 only to statistics, 3 only to advertising
		$consent = match (true) {
			Storefront::consent($this->config, $request) === true               => 1,
			Storefront::consent($this->config, $request, 'statistics') === true => 2,
			Storefront::consent($this->config, $request, 'marketing') === true  => 3,
			default                                                             => 0
		};

		$data = [];

		if ($consent) {
			foreach (self::COOKIES as $name => $kind) {
				if (($consent == 1 || $consent == ($kind == 'statistics' ? 2 : 3)) && !empty($request->cookie[$name]) && is_string($request->cookie[$name])) {
					$data[$name] = substr(html_entity_decode($request->cookie[$name], ENT_QUOTES, 'UTF-8'), 0, 500);
				}
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_visit` SET `order_id` = '" . $order_id . "', `consent` = '" . (int)$consent . "', `data` = '" . $this->db->escape((string)json_encode($data)) . "', `sent` = '' ON DUPLICATE KEY UPDATE `consent` = VALUES(`consent`), `data` = VALUES(`data`)");
	}

	/**
	 * The visit of an order, to send its purchase from the server. It is given once to each extension, and only when the
	 * customer accepted cookies.
	 *
	 * @param int    $order_id
	 * @param string $code the extension's code
	 *
	 * @return array<string, string>|null null when there is nothing to send
	 */
	public function takeVisit(int $order_id, string $code): ?array {
		$code = (string)preg_replace('/[^a-z0-9_]/', '', $code);

		$this->db->query("UPDATE `" . DB_PREFIX . "order_visit` SET `sent` = TRIM(BOTH ',' FROM CONCAT(`sent`, '," . $code . "')) WHERE `order_id` = '" . $order_id . "' AND `consent` IN (" . (['statistics' => '1,2', 'marketing' => '1,3'][Storefront::kind($this->config, $code)] ?? '1') . ") AND NOT FIND_IN_SET('" . $code . "', `sent`)");

		if (!$this->db->countAffected()) {
			return null;
		}

		return array_map('strval', (array)json_decode((string)$this->db->query("SELECT `data` FROM `" . DB_PREFIX . "order_visit` WHERE `order_id` = '" . $order_id . "'")->row['data'], true));
	}

	/**
	 * @param int $order_id
	 *
	 * @return void
	 */
	public function deleteVisit(int $order_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_visit` WHERE `order_id` = '" . $order_id . "'");
	}

	/**
	 * @param string                           $name
	 * @param array<int, array<string, mixed>> $products
	 *
	 * @return array<string, mixed>
	 */
	private function withItems(string $name, array $products): array {
		$currency = (string)($this->registry->get('session')->data['currency'] ?? $this->config->get('config_currency'));

		$names = $this->names(array_column($products, 'product_id'));

		// Shops that hide prices from guests hide them here too
		$hidden = $this->config->get('config_customer_price') && !$this->registry->get('customer')->isLogged();

		$items = [];
		$value = 0;

		foreach ($products as $product) {
			$price = $hidden ? 0 : round((float)$this->registry->get('currency')->format((float)$this->registry->get('tax')->calculate((float)$product['price'], (int)$product['tax_class_id'], (bool)$this->config->get('config_tax')), $currency, 0, false), 2);

			$items[] = $this->item($product, $price, $names);

			$value += $price * (int)$product['quantity'];
		}

		return self::event($name, ['value' => round($value, 2), 'currency' => $currency, 'items' => $items]);
	}

	/**
	 * @param array<string, mixed>              $product
	 * @param float                             $price
	 * @param array<int, array<string, string>> $names
	 *
	 * @return array<string, mixed>
	 */
	private function item(array $product, float $price, array $names): array {
		return [
			'product_id' => (int)$product['product_id'],
			'model'      => html_entity_decode((string)$product['model'], ENT_QUOTES, 'UTF-8'),
			'name'       => html_entity_decode((string)$product['name'], ENT_QUOTES, 'UTF-8'),
			'brand'      => $names[(int)$product['product_id']]['brand'] ?? '',
			'category'   => $names[(int)$product['product_id']]['category'] ?? '',
			'price'      => $price,
			'quantity'   => (int)$product['quantity']
		];
	}

	/**
	 * Brands and categories of products
	 *
	 * @param array<int, mixed> $product_ids
	 *
	 * @return array<int, array<string, string>>
	 */
	private function names(array $product_ids): array {
		$product_ids = array_unique(array_filter(array_map('intval', $product_ids)));

		if (!$product_ids) {
			return [];
		}

		$names = [];

		// The deepest category of each product
		foreach ($this->db->query("SELECT `p`.`product_id`, `m`.`name` AS `brand`, (SELECT `cd`.`name` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id` AND `cp`.`path_id` = `p2c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `p2c`.`category_id` AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `p2c`.`product_id` = `p`.`product_id` ORDER BY `cp`.`level` DESC, `p2c`.`category_id` LIMIT 1) AS `category` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `p`.`product_id` IN (" . implode(',', $product_ids) . ")")->rows as $row) {
			$names[(int)$row['product_id']] = [
				'brand'    => html_entity_decode((string)$row['brand'], ENT_QUOTES, 'UTF-8'),
				'category' => html_entity_decode((string)$row['category'], ENT_QUOTES, 'UTF-8')
			];
		}

		return $names;
	}
}
