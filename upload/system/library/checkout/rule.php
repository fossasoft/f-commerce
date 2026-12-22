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
	 * Fee for the chosen payment method, after payment rules.
	 */
	public function paymentFee(): float {
		$code = (string)($this->session->data['payment_method']['code'] ?? '');

		if ($code === '') {
			return 0.0;
		}

		$method = explode('.', $code)[0];
		$base = $method === 'cod' ? (float)$this->config->get('payment_cod_fee') : 0.0;
		$address = $this->session->data['payment_address'] ?? $this->session->data['shipping_address'] ?? [];

		return $this->price('payment', $method, $base, is_array($address) ? $address : []);
	}

	/**
	 * @param array<string, mixed> $address
	 */
	public function price(string $type, string $method, float $base, array $address): float {
		$cost = $base;
		$fixed = false;

		foreach ($this->rules($type) as $rule) {
			if (!$this->matches($rule, $type, $method, $address)) {
				continue;
			}

			$change = $this->modification($rule, $cost);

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
			$rules[] = $row;
		}

		return $rules;
	}

	/**
	 * @param array<string, mixed> $rule
	 * @param array<string, mixed> $address
	 */
	private function matches(array $rule, string $type, string $method, array $address): bool {
		if ($rule['methods'] && !in_array($method, $rule['methods'], true)) {
			return false;
		}

		if ($rule['geo_zones'] && !$this->inGeoZone($rule['geo_zones'], $address)) {
			return false;
		}

		if ((float)($rule['weight_max'] ?? 0) > 0 && round($this->cartWeight(), 3) > (float)$rule['weight_max']) {
			return false;
		}

		return $this->conditionMet($rule);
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
	 */
	private function conditionMet(array $rule): bool {
		return match ((string)$rule['condition_type']) {
			'cart_value'    => $this->compare($this->cart->getSubTotal(), (string)$rule['operator'], (float)$rule['amount']),
			'cart_weight'   => $this->compare($this->cartWeight(), (string)$rule['operator'], (float)$rule['amount']),
			'cart_contains' => $this->cartContains($rule),
			'coupon'        => $this->couponMatches((string)$rule['coupon_code']),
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

	private function cartWeight(): float {
		$weight = 0.0;
		$volumetric = 0.0;

		foreach ($this->cart->getProducts() as $product) {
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
	 * @param array<string, mixed> $rule
	 */
	private function cartContains(array $rule): bool {
		foreach ($this->cart->getProducts() as $product) {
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

	private function couponMatches(string $code): bool {
		$used = (string)($this->session->data['coupon'] ?? '');

		if ($used === '') {
			return false;
		}

		return $code === '' || strcasecmp($used, $code) === 0;
	}

	/**
	 * @param array<string, mixed> $rule
	 */
	private function modification(array $rule, float $current): float {
		$amount = (float)$rule['pricing_amount'];

		return match ((string)$rule['pricing_type']) {
			'fixed_cost', 'fixed_price' => $amount,
			'percentage_extra'          => $current * ($amount / 100),
			'percentage_less'           => -($current * ($amount / 100)),
			'fixed_extra_cost'          => $amount,
			'weight_based_fixed'        => $this->cartWeight() * $amount,
			'extra_weight'              => max(0, ceil(round($this->cartWeight() - (float)($rule['weight_after'] ?? 0), 3))) * $amount,
			'extra_cost_per_item'       => $this->extraPerItem($rule, $amount),
			'fixed_cost_extra'          => $this->cartContains($rule) || $rule['condition_type'] !== 'cart_contains' ? $amount : 0.0,
			default                     => 0.0
		};
	}

	/**
	 * @param array<string, mixed> $rule
	 */
	private function extraPerItem(array $rule, float $amount): float {
		$matching = 0;

		foreach ($this->cart->getProducts() as $product) {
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
		return (bool)$this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . $table) . "'")->num_rows;
	}

}
