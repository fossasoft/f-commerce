<?php
namespace Fcommerce\System\Library\Checkout;
/**
 * Shipping and payment rules: change a method's cost when the cart, coupon or address matches.
 *
 * Rules follow the same idea as the Fossasoft shops: a condition, optional geo zones and methods,
 * and a price change. An empty geo-zone or method list means the rule applies everywhere.
 */
class Rule {
	private object $registry;
	/**
	 * @var array<string, array<int, array<string, mixed>>> the active rules of each type, read once
	 */
	private array $rules = [];

	public function __construct(object $registry) {
		$this->registry = $registry;
	}

	public function __get(string $key): mixed {
		return $this->registry->get($key);
	}

	/**
	 * Apply shipping rules to the quotes of each shipping method.
	 *
	 * @param array<string, array<string, mixed>> $methods
	 * @param array<string, mixed>                $address
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function applyShipping(array $methods, array $address): array {
		foreach ($methods as $method_code => $method) {
			if (empty($method['quote']) || !is_array($method['quote'])) {
				continue;
			}

			foreach ($method['quote'] as $quote_code => $quote) {
				$cost = $this->price('shipping', (string)$method_code, (float)($quote['cost'] ?? 0), $address);
				$methods[$method_code]['quote'][$quote_code]['cost'] = $cost;
				$methods[$method_code]['quote'][$quote_code]['text'] = $this->currency->format($this->tax->calculate($cost, (int)($quote['tax_class_id'] ?? 0), $this->config->get('config_tax')), $this->session->data['currency']);
			}
		}

		return $methods;
	}

	/**
	 * Fee for a payment method, after payment rules.
	 *
	 * @param string $code of the method. Without it: the one the customer chose.
	 */
	public function paymentFee(string $code = ''): float {
		$code = $code !== '' ? $code : (string)($this->session->data['payment_method']['code'] ?? '');

		if ($code === '') {
			return 0.0;
		}

		$method = explode('.', $code)[0];
		$base = $method === 'cod' ? (float)$this->config->get('payment_cod_fee') : 0.0;
		$address = $this->session->data['payment_address'] ?? $this->session->data['shipping_address'] ?? [];

		return $this->price('payment', $method, $base, is_array($address) ? $address : []);
	}

	/**
	 * Does an active rule make this cart free, whatever the address?
	 */
	public function isFree(string $type): bool {
		if (!$this->cart->hasProducts()) {
			return false;
		}

		$context = $this->context();

		foreach ($this->freeRules($type) as $rule) {
			if ($this->fits($rule, $context)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Cart values that bring free shipping at any address
	 *
	 * @return array<int, array{amount: float, tax: bool, weight: float}>
	 */
	public function freeAmounts(): array {
		$amounts = [];

		foreach ($this->freeRules('shipping') as $rule) {
			if ($rule['condition_type'] == 'cart_value' && in_array($rule['operator'], ['greater_than', 'greater_equal'], true)) {
				$amounts[] = [
					'amount' => (float)$rule['amount'] + ($rule['operator'] == 'greater_than' ? 0.01 : 0),
					'tax'    => !empty($rule['tax']),
					'weight' => (float)$rule['weight_max']
				];
			}
		}

		return $amounts;
	}

	/**
	 * Badges of the rules that make the shipping or the payment free
	 *
	 * @param string               $type    shipping or payment
	 * @param array<string, mixed> $product one product on its own, or empty for the cart
	 *
	 * @return array<int, array{code: string, text: string, color: string, icon: string}>
	 */
	public function badges(string $type, array $product = []): array {
		if ($product ? $type == 'shipping' && empty($product['shipping']) : !$this->cart->hasProducts() || ($type == 'shipping' && !$this->cart->hasShipping())) {
			return [];
		}

		$badges = [];
		$context = $this->context($product);

		foreach ($this->freeRules($type) as $rule) {
			if ($rule['badge'] !== '' && $this->fits($rule, $context)) {
				$badges[$rule['badge']] = [
					'code'  => 'rule',
					'text'  => $rule['badge'],
					'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)$rule['badge_color']) ? $rule['badge_color'] : '#15803d',
					'icon'  => preg_replace('/[^a-z0-9\-]/', '', (string)$rule['badge_icon'])
				];
			}
		}

		return array_values($badges);
	}

	/**
	 * Rules that set the cost to 0 for every address, with at least one method the shop offers
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function freeRules(string $type): array {
		return array_filter($this->rules($type), function(array $rule) use ($type): bool {
			if ($rule['pricing_type'] != 'fixed_cost' || (float)$rule['pricing_amount'] > 0 || $rule['geo_zones']) {
				return false;
			}

			return !$rule['methods'] || array_filter($rule['methods'], fn (string $code): bool => (bool)$this->config->get($type . '_' . $code . '_status'));
		});
	}

	/**
	 * What the rules look at: the cart, or one product as if it were alone in it
	 *
	 * @param array<string, mixed> $product
	 *
	 * @return array{products: array<int, array<string, mixed>>, net: float, gross: float, weight: float, coupon: string}
	 */
	private function context(array $product = []): array {
		if ($product) {
			$special = (float)($product['special_value'] ?? 0);
			$net = $special > 0 ? $special : (float)($product['price_value'] ?? 0);
			$products = [['quantity' => 1] + $product];

			return [
				'products' => $products,
				'net'      => $net,
				'gross'    => (float)$this->tax->calculate($net, (int)($product['tax_class_id'] ?? 0), $this->config->get('config_tax')),
				'weight'   => $this->weigh($products),
				'coupon'   => ''
			];
		}

		$products = $this->cart->getProducts();

		return [
			'products' => $products,
			'net'      => (float)$this->cart->getSubTotal(),
			'gross'    => (float)$this->cart->getTotal(),
			'weight'   => $this->weigh($products),
			'coupon'   => (string)($this->session->data['coupon'] ?? '')
		];
	}

	/**
	 * @param array<string, mixed> $address
	 */
	public function price(string $type, string $method, float $base, array $address): float {
		$cost = $base;
		$fixed = false;
		$context = null;

		foreach ($this->rules($type) as $rule) {
			$context ??= $this->context();

			if (!$this->matches($rule, $method, $address, $context)) {
				continue;
			}

			$change = $this->modification($rule, $cost, $context);

			if (in_array($rule['pricing_type'], ['fixed_cost', 'fixed_price'], true)) {
				$cost = $change;
				$fixed = true;
			} else {
				$cost += $change;
			}
		}

		if ($cost < 0) {
			$cost = 0.0;
		}

		return $fixed || $cost != $base ? round($cost, 4) : $base;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function rules(string $type): array {
		return $this->rules[$type] ??= $this->read($type);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function read(string $type): array {
		$table = $type === 'payment' ? 'payment_rule' : 'shipping_rule';
		$id = $table . '_id';

		if (!$this->tableExists($table)) {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $table . "` WHERE `status` = '1' ORDER BY `priority` ASC, `" . $id . "` ASC");
		$rules = [];

		foreach ($query->rows as $row) {
			$row['geo_zones'] = $this->ids($table . '_geo_zone', $id, (int)$row[$id], 'geo_zone_id');
			$row['methods'] = $this->codes($table . '_method', $id, (int)$row[$id]);
			$row['categories'] = $this->ids($table . '_category', $id, (int)$row[$id], 'category_id');
			$row['badge'] = $this->badge($table, $id, (int)$row[$id]);
			$rules[] = $row;
		}

		return $rules;
	}

	/**
	 * @param array<string, mixed> $rule
	 * @param array<string, mixed> $address
	 * @param array<string, mixed> $context
	 */
	private function matches(array $rule, string $method, array $address, array $context): bool {
		if ($rule['methods'] && !in_array($method, $rule['methods'], true)) {
			return false;
		}

		if ($rule['geo_zones'] && !$this->inGeoZone($rule['geo_zones'], $address)) {
			return false;
		}

		return $this->fits($rule, $context);
	}

	/**
	 * The badge in the language of the page, or else in the first language that has one
	 */
	private function badge(string $table, string $id, int $rule_id): string {
		if (!$this->tableExists($table . '_badge')) {
			return '';
		}

		$query = $this->db->query("SELECT `text` FROM `" . DB_PREFIX . $table . "_badge` WHERE `" . $id . "` = '" . $rule_id . "' AND `text` != '' ORDER BY `language_id` = '" . (int)$this->config->get('config_language_id') . "' DESC, `language_id` ASC LIMIT 1");

		return $query->num_rows ? (string)$query->row['text'] : '';
	}

	/**
	 * @param array<int, int>      $geo_zones
	 * @param array<string, mixed> $address
	 */
	private function inGeoZone(array $geo_zones, array $address): bool {
		$country_id = (int)($address['country_id'] ?? 0);
		$zone_id = (int)($address['zone_id'] ?? 0);

		if (!$country_id) {
			return false;
		}

		$this->load->model('localisation/geo_zone');

		foreach ($geo_zones as $geo_zone_id) {
			if ($this->model_localisation_geo_zone->getGeoZone((int)$geo_zone_id, $country_id, $zone_id)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $rule
	 * @param array<string, mixed> $context
	 */
	private function fits(array $rule, array $context): bool {
		if ((float)($rule['weight_max'] ?? 0) > 0 && round($context['weight'], 3) > (float)$rule['weight_max']) {
			return false;
		}

		return match ((string)$rule['condition_type']) {
			'cart_value'    => $this->compare(!empty($rule['tax']) ? $context['gross'] : $context['net'], (string)$rule['operator'], (float)$rule['amount']),
			'cart_weight'   => $this->compare($context['weight'], (string)$rule['operator'], (float)$rule['amount']),
			'cart_contains' => $this->contains($context['products'], $rule),
			'coupon'        => $this->couponMatches($context['coupon'], (string)$rule['coupon_code']),
			default         => false
		};
	}

	private function compare(float $value, string $operator, float $amount): bool {
		return match ($operator) {
			'greater_than'  => $value > $amount,
			'greater_equal' => $value >= $amount,
			'less_than'     => $value < $amount,
			'less_equal'    => $value <= $amount,
			'equal'         => abs($value - $amount) < 0.0001,
			default         => true
		};
	}

	/**
	 * The real or the volumetric weight, whichever is higher, as couriers count it
	 *
	 * @param array<int, array<string, mixed>> $products
	 */
	private function weigh(array $products): float {
		$weight = 0.0;
		$volumetric = 0.0;

		foreach ($products as $product) {
			if (empty($product['shipping'])) {
				continue;
			}

			$quantity = (int)$product['quantity'];
			// The cart's weight is already for the whole line
			$weight += $this->weight->convert((float)$product['weight'], (int)$product['weight_class_id'], (int)$this->config->get('config_weight_class_id'));

			$length = (float)($product['length'] ?? 0);
			$width = (float)($product['width'] ?? 0);
			$height = (float)($product['height'] ?? 0);

			if ($length > 0 && $width > 0 && $height > 0) {
				$volumetric += (($length * $width * $height) / 5000) * $quantity;
			}
		}

		return max($weight, $volumetric);
	}

	/**
	 * @param array<int, array<string, mixed>> $products
	 * @param array<string, mixed>             $rule
	 */
	private function contains(array $products, array $rule): bool {
		foreach ($products as $product) {
			if ($this->productMatches($product, $rule)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $product
	 * @param array<string, mixed> $rule
	 */
	private function productMatches(array $product, array $rule): bool {
		$codes = $this->split((string)$rule['product_codes']);
		$needles = [
			(string)($product['product_id'] ?? ''),
			(string)($product['model'] ?? ''),
			(string)($product['sku'] ?? '')
		];

		foreach ($needles as $needle) {
			if ($needle !== '' && in_array($needle, $codes, true)) {
				return true;
			}
		}

		if (!$rule['categories']) {
			return false;
		}

		$query = $this->db->query("SELECT `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` = '" . (int)$product['product_id'] . "'");

		foreach ($query->rows as $row) {
			if (in_array((int)$row['category_id'], $rule['categories'], true)) {
				return true;
			}
		}

		return false;
	}

	private function couponMatches(string $used, string $code): bool {
		if ($used === '') {
			return false;
		}

		return $code === '' || strcasecmp($used, $code) === 0;
	}

	/**
	 * @param array<string, mixed> $rule
	 * @param array<string, mixed> $context
	 */
	private function modification(array $rule, float $current, array $context): float {
		$amount = (float)$rule['pricing_amount'];

		return match ((string)$rule['pricing_type']) {
			'fixed_cost', 'fixed_price' => $amount,
			'percentage_extra'          => $current * ($amount / 100),
			'percentage_less'           => -($current * ($amount / 100)),
			// Rules of older versions may have fixed_cost_extra
			'fixed_extra_cost', 'fixed_cost_extra' => $amount,
			'weight_based_fixed'        => $context['weight'] * $amount,
			'extra_weight'              => max(0, ceil(round($context['weight'] - (float)($rule['weight_after'] ?? 0), 3))) * $amount,
			'extra_cost_per_item'       => $this->extraPerItem($rule, $amount, $context['products']),
			default                     => 0.0
		};
	}

	/**
	 * @param array<string, mixed>             $rule
	 * @param array<int, array<string, mixed>> $products
	 */
	private function extraPerItem(array $rule, float $amount, array $products): float {
		$matching = 0;

		foreach ($products as $product) {
			if ($rule['condition_type'] !== 'cart_contains' || $this->productMatches($product, $rule)) {
				$matching += (int)$product['quantity'];
			}
		}

		$after = (int)$rule['apply_after'];

		return $matching > $after ? ($matching - $after) * $amount : 0.0;
	}

	/**
	 * @return array<int, int>
	 */
	private function ids(string $table, string $id, int $rule_id, string $column): array {
		if (!$this->tableExists($table)) {
			return [];
		}

		$query = $this->db->query("SELECT `" . $column . "` FROM `" . DB_PREFIX . $table . "` WHERE `" . $id . "` = '" . $rule_id . "'");

		return array_map('intval', array_column($query->rows, $column));
	}

	/**
	 * @return array<int, string>
	 */
	private function codes(string $table, string $id, int $rule_id): array {
		if (!$this->tableExists($table)) {
			return [];
		}

		$query = $this->db->query("SELECT `code` FROM `" . DB_PREFIX . $table . "` WHERE `" . $id . "` = '" . $rule_id . "'");

		return array_column($query->rows, 'code');
	}

	/**
	 * @return array<int, string>
	 */
	private function split(string $value): array {
		$codes = [];

		foreach (preg_split('/[\s,;]+/', $value) ?: [] as $code) {
			$code = trim($code);

			if ($code !== '') {
				$codes[] = $code;
			}
		}

		return $codes;
	}

	private function tableExists(string $table): bool {
		static $tables = [];

		return $tables[$table] ??= (bool)$this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . $table) . "'")->num_rows;
	}
}
