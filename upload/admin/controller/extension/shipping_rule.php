<?php
namespace Fcommerce\Admin\Controller\Extension;

use Fcommerce\System\Library\Seo;

/**
 * Class Shipping Rule
 *
 * Shipping rules, shown under the shipping methods in Extensions > Manage extensions. Payment rules use the same code.
 *
 * @package Fcommerce\Admin\Controller\Extension
 */
class ShippingRule extends \Fcommerce\System\Engine\Controller {
	protected const TYPE = 'shipping';
	protected const ROUTE = 'extension/shipping_rule';
	protected const PRICINGS = ['fixed_cost', 'fixed_extra_cost', 'percentage_extra', 'percentage_less', 'extra_cost_per_item', 'weight_based_fixed', 'extra_weight'];

	private const CONDITIONS = ['cart_value' => 'fa-cart-shopping', 'cart_weight' => 'fa-weight-hanging', 'cart_contains' => 'fa-box-open', 'coupon' => 'fa-ticket'];
	private const OPERATORS = ['greater_equal', 'greater_than', 'less_equal', 'less_than', 'equal'];
	private const ICONS = ['truck', 'gift', 'box', 'wallet', 'money-bill', 'coins', 'credit-card', 'percent', 'circle-check', 'star', 'circle-info'];

	/**
	 * Index
	 *
	 * The rules are a part of the shipping or payment extensions
	 *
	 * @return void
	 */
	public function index(): void {
		$this->response->redirect($this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=' . static::TYPE, true) . '#rules');
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$this->language();

		$this->load->model('extension/checkout_rule');
		$this->load->model('localisation/geo_zone');

		$text = fn (string $key): string => (string)$this->language->get('rule_' . $key);
		$token = 'user_token=' . $this->session->data['user_token'];
		$methods = array_column($this->methods(), 'name', 'code');
		$geo_zones = array_column($this->model_localisation_geo_zone->getGeoZones(), 'name', 'geo_zone_id');

		$data['rules'] = [];

		foreach ($this->model_extension_checkout_rule->getRules(static::TYPE) as $result) {
			$rule_id = (int)$result[static::TYPE . '_rule_id'];
			$rule = $this->model_extension_checkout_rule->getRule(static::TYPE, $rule_id);

			$data['rules'][] = [
				'rule_id'     => $rule_id,
				'name'        => $rule['name'],
				'description' => $rule['description'],
				'condition'   => $this->condition($rule),
				'pricing'     => $this->pricing($rule),
				'geo_zone'    => $rule['geo_zone'] ? implode(', ', array_map(fn (int $id): string => $geo_zones[$id] ?? '#' . $id, $rule['geo_zone'])) : $text('text_everywhere'),
				'method'      => $rule['method'] ? implode(', ', array_map(fn (string $code): string => $methods[$code] ?? $code, $rule['method'])) : $text('text_all_methods'),
				'badge'       => $rule['badge'][(int)$this->config->get('config_language_id')] ?? (reset($rule['badge']) ?: ''),
				'badge_color' => $rule['badge_color'] ?: '#15803d',
				'badge_icon'  => $rule['badge_icon'],
				'status'      => (bool)$rule['status'],
				'edit'        => $this->url->link(static::ROUTE . '.form', $token . '&rule_id=' . $rule_id)
			];
		}

		$data['type'] = static::TYPE;
		$data['modify'] = $this->user->hasPermission('modify', static::ROUTE);
		$data['add'] = $this->url->link(static::ROUTE . '.form', $token);
		$data['list'] = $this->url->link(static::ROUTE . '.list', $token, true);
		$data['order'] = $this->url->link(static::ROUTE . '.order', $token, true);
		$data['status'] = $this->url->link(static::ROUTE . '.status', $token, true);
		$data['delete'] = $this->url->link(static::ROUTE . '.delete', $token, true);

		// The bar that shows what is left for free shipping
		$data['bar'] = '';

		if (static::TYPE == 'shipping') {
			$this->load->model('setting/setting');

			$data['bar'] = $this->url->link(static::ROUTE . '.bar', $token, true);
			$data['bar_status'] = (bool)($this->model_setting_setting->getSetting('storefront') + \Fcommerce\System\Library\Storefront::DEFAULTS)['storefront_free_status'];
		}

		return $this->load->view('extension/checkout_rule_list', $data);
	}

	/**
	 * Form
	 *
	 * The window to add or edit a rule
	 *
	 * @return void
	 */
	public function form(): void {
		$this->language();

		$this->load->model('extension/checkout_rule');

		$rule_id = (int)($this->request->get['rule_id'] ?? 0);
		$rule = $rule_id ? $this->model_extension_checkout_rule->getRule(static::TYPE, $rule_id) : [];

		$data = [
			'rule_id'        => $rule ? $rule_id : 0,
			'name'           => $rule['name'] ?? '',
			'description'    => $rule['description'] ?? '',
			'condition_type' => $rule['condition_type'] ?? 'cart_value',
			'operator'       => $rule['operator'] ?? 'greater_equal',
			'product_codes'  => $rule['product_codes'] ?? '',
			'coupon_code'    => $rule['coupon_code'] ?? '',
			'pricing_type'   => $rule['pricing_type'] ?? 'fixed_cost',
			// A new rule compares the prices that customers see
			'tax'            => $rule['tax'] ?? $this->config->get('config_tax'),
			'badge'          => $rule['badge'] ?? [],
			'badge_color'    => ($rule['badge_color'] ?? '') ?: '#15803d',
			'badge_icon'     => $rule['badge_icon'] ?? '',
			'status'         => $rule['status'] ?? 1,
			'rule_geo_zone'  => $rule['geo_zone'] ?? [],
			'rule_method'    => $rule['method'] ?? [],
			'rule_category'  => $rule['category'] ?? []
		];

		// Older versions had two names for the same change
		if ($data['pricing_type'] == 'fixed_cost_extra') {
			$data['pricing_type'] = 'fixed_extra_cost';
		}

		// Without the zeros of the database
		foreach (['amount', 'weight_after', 'weight_max', 'apply_after'] as $key) {
			$data[$key] = (float)($rule[$key] ?? 0) ?: '';
		}

		$data['pricing_amount'] = $rule ? (float)$rule['pricing_amount'] : '';

		$this->load->model('localisation/geo_zone');
		$this->load->model('catalog/category');
		$this->load->model('localisation/language');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
		$data['categories'] = $this->model_catalog_category->getCategories(['sort' => 'name']);
		$data['languages'] = $this->model_localisation_language->getLanguages();
		$data['methods'] = array_filter($this->methods(), fn (array $method): bool => $method['installed'] || in_array($method['code'], $data['rule_method']));

		// The search in these lists finds a name in Latin letters too
		foreach (['geo_zones', 'categories', 'methods'] as $list) {
			$data[$list] = array_map(static fn (array $item): array => ['latin' => Seo::latin(Seo::plain((string)$item['name']))] + $item, $data[$list]);
		}

		$data['conditions'] = self::CONDITIONS;
		$data['operators'] = self::OPERATORS;
		$data['pricings'] = static::PRICINGS;
		$data['icons'] = self::ICONS;
		$data['type'] = static::TYPE;
		$data['unit'] = $this->weight->getUnit((int)$this->config->get('config_weight_class_id'));
		$data['currency'] = $this->currency->getSymbolLeft($this->config->get('config_currency')) ?: $this->currency->getSymbolRight($this->config->get('config_currency'));
		$data['save'] = $this->url->link(static::ROUTE . '.save', 'user_token=' . $this->session->data['user_token']);

		$this->response->setOutput($this->load->view('extension/checkout_rule_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->language();

		$json = [];

		if (!$this->user->hasPermission('modify', static::ROUTE)) {
			$json['error']['warning'] = $this->language->get('rule_error_permission');
		}

		$post = $this->request->post + [
			'rule_id'        => 0,
			'name'           => '',
			'description'    => '',
			'condition_type' => '',
			'operator'       => 'greater_equal',
			'amount'         => '',
			'tax'            => 0,
			'product_codes'  => '',
			'coupon_code'    => '',
			'pricing_type'   => '',
			'pricing_amount' => '',
			'apply_after'    => '',
			'weight_after'   => '',
			'weight_max'     => '',
			'badge'          => [],
			'badge_color'    => '',
			'badge_icon'     => '',
			'status'         => 0,
			'geo_zone'       => [],
			'method'         => [],
			'category'       => []
		];

		// 4,50 is 4.50
		foreach (['amount', 'pricing_amount', 'apply_after', 'weight_after', 'weight_max'] as $key) {
			$post[$key] = str_replace(',', '.', trim((string)$post[$key]));

			if ($post[$key] !== '' && (!is_numeric($post[$key]) || (float)$post[$key] < 0)) {
				$json['error'][$key] = $this->language->get('rule_error_number');
			}
		}

		if (!fc_validate_length((string)$post['name'], 1, 128)) {
			$json['error']['name'] = $this->language->get('rule_error_name');
		}

		if (!isset(self::CONDITIONS[$post['condition_type']]) || !in_array($post['operator'], self::OPERATORS)) {
			$json['error']['warning'] = $this->language->get('rule_error_condition');
		}

		if (in_array($post['condition_type'], ['cart_value', 'cart_weight']) && $post['amount'] === '') {
			$json['error']['amount'] = $this->language->get('rule_error_number');
		}

		// Fields of another condition would not show, so they are not kept
		if ($post['condition_type'] != 'cart_contains') {
			$post['product_codes'] = '';
			$post['category'] = [];
		} elseif (!$post['category'] && trim((string)$post['product_codes'], " \t\r\n,;") === '') {
			$json['error']['category'] = $this->language->get('rule_error_contains');
		}

		if ($post['condition_type'] != 'coupon') {
			$post['coupon_code'] = '';
		}

		if (!in_array($post['pricing_type'], static::PRICINGS)) {
			$json['error']['warning'] = $this->language->get('rule_error_pricing');
		}

		if ($post['pricing_amount'] === '') {
			$json['error']['pricing_amount'] = $this->language->get('rule_error_number');
		}

		if (!preg_match('/^#[0-9a-f]{6}$/i', (string)$post['badge_color'])) {
			$post['badge_color'] = '';
		}

		if (!in_array($post['badge_icon'], self::ICONS)) {
			$post['badge_icon'] = '';
		}

		$post['badge'] = array_map(fn ($text): string => trim((string)$text), (array)$post['badge']);

		foreach ($post['badge'] as $text) {
			if (!fc_validate_length($text, 0, 64)) {
				$json['error']['badge'] = $this->language->get('rule_error_badge');
			}
		}

		if (!$json) {
			$this->load->model('extension/checkout_rule');

			if ((int)$post['rule_id']) {
				$this->model_extension_checkout_rule->editRule(static::TYPE, (int)$post['rule_id'], $post);
			} else {
				$this->model_extension_checkout_rule->addRule(static::TYPE, $post);
			}

			$json['success'] = $this->language->get('rule_text_success');
		}

		$this->json($json);
	}

	/**
	 * Order
	 *
	 * Saves the order of the cards, the first runs first
	 *
	 * @return void
	 */
	public function order(): void {
		$this->change(function(): void {
			$this->model_extension_checkout_rule->editOrder(static::TYPE, array_map('intval', (array)($this->request->post['rule'] ?? [])));
		});
	}

	/**
	 * Status
	 *
	 * @return void
	 */
	public function status(): void {
		$this->change(function(): void {
			$this->model_extension_checkout_rule->editStatus(static::TYPE, (int)($this->request->post['rule_id'] ?? 0), !empty($this->request->post['status']));
		});
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->change(function(): void {
			$this->model_extension_checkout_rule->deleteRule(static::TYPE, (int)($this->request->post['rule_id'] ?? 0));
		});
	}

	/**
	 * Bar
	 *
	 * Turns the free shipping bar of the cart on or off, the same setting as in Design > Storefront
	 *
	 * @return void
	 */
	public function bar(): void {
		$this->change(function(): void {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('storefront', ['storefront_free_status' => (int)!empty($this->request->post['status'])] + $this->model_setting_setting->getSetting('storefront'));
		});
	}

	/**
	 * @param callable $change
	 */
	private function change(callable $change): void {
		$this->language();

		if ($this->user->hasPermission('modify', static::ROUTE) && $this->request->server['REQUEST_METHOD'] == 'POST') {
			$this->load->model('extension/checkout_rule');

			$change();

			$this->json(['success' => $this->language->get('rule_text_success')]);
		} else {
			$this->json(['error' => $this->language->get('rule_error_permission')]);
		}
	}

	/**
	 * @param array<string, mixed> $json
	 */
	private function json(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The texts have a prefix, because the page around the rules has its own
	 */
	private function language(): void {
		$this->load->language('extension/checkout_rule', 'rule');
		$this->load->language(static::ROUTE, 'rule');
	}

	/**
	 * When the rule applies, in a few words
	 *
	 * @param array<string, mixed> $rule
	 */
	private function condition(array $rule): string {
		$text = fn (string $key): string => (string)$this->language->get('rule_' . $key);

		$words = $text('text_condition_' . $rule['condition_type']);

		if ($rule['condition_type'] == 'cart_value') {
			$words .= ' ' . $text('text_sign_' . $rule['operator']) . ' ' . $this->money((float)$rule['amount']);
		}

		if ($rule['condition_type'] == 'cart_weight') {
			$words .= ' ' . $text('text_sign_' . $rule['operator']) . ' ' . $this->weigh((float)$rule['amount']);
		}

		if ($rule['condition_type'] == 'cart_contains') {
			$parts = [];

			if ($rule['category']) {
				$parts[] = sprintf($text('text_categories'), count($rule['category']));
			}

			$codes = preg_split('/[\s,;]+/', (string)$rule['product_codes'], -1, PREG_SPLIT_NO_EMPTY);

			if ($codes) {
				$parts[] = sprintf($text('text_products'), count($codes));
			}

			$words .= ': ' . implode(', ', $parts);
		}

		if ($rule['condition_type'] == 'coupon') {
			$words .= ': ' . ($rule['coupon_code'] !== '' ? $rule['coupon_code'] : $text('text_any_coupon'));
		}

		if ((float)$rule['weight_max'] > 0) {
			$words .= ', ' . sprintf($text('text_up_to'), $this->weigh((float)$rule['weight_max']));
		}

		return $words;
	}

	/**
	 * What the rule does to the cost, in a few words
	 *
	 * @param array<string, mixed> $rule
	 */
	private function pricing(array $rule): string {
		$text = fn (string $key): string => (string)$this->language->get('rule_' . $key);

		$amount = (float)$rule['pricing_amount'];
		$unit = $this->weight->getUnit((int)$this->config->get('config_weight_class_id'));

		return match ((string)$rule['pricing_type']) {
			'fixed_cost'          => $amount > 0 ? $this->money($amount) : $text('text_free'),
			'percentage_extra'    => '+' . $amount . '%',
			'percentage_less'     => '−' . $amount . '%',
			'weight_based_fixed'  => sprintf($text('text_per_weight'), $this->money($amount), $unit),
			'extra_weight'        => sprintf($text('text_per_extra_weight'), $this->money($amount), $unit, $this->weigh((float)$rule['weight_after'])),
			'extra_cost_per_item' => sprintf($text((int)$rule['apply_after'] ? 'text_per_item_after' : 'text_per_item'), $this->money($amount), (int)$rule['apply_after']),
			default               => '+' . $this->money($amount)
		};
	}

	private function money(float $amount): string {
		return $this->currency->format($amount, $this->config->get('config_currency'));
	}

	private function weigh(float $weight): string {
		return $weight . ' ' . $this->weight->getUnit((int)$this->config->get('config_weight_class_id'));
	}

	/**
	 * The shipping or payment methods, with the names of their extensions
	 *
	 * @return array<int, array{code: string, name: string, installed: bool}>
	 */
	private function methods(): array {
		$this->load->model('setting/extension');

		$installed = array_column($this->model_setting_extension->getExtensionsByType(static::TYPE), 'code');
		$methods = [];

		foreach (glob(DIR_EXTENSION . '*/admin/controller/' . static::TYPE . '/*.php') ?: [] as $file) {
			$extension = explode('/', substr($file, strlen(DIR_EXTENSION)), 2)[0];
			$code = basename($file, '.php');
			$prefix = 'rule_method_' . $code;

			$this->load->language('extension/' . $extension . '/' . static::TYPE . '/' . $code, $prefix);

			$name = (string)$this->language->get($prefix . '_heading_title');

			$methods[] = [
				'code'      => $code,
				'name'      => $name != $prefix . '_heading_title' ? strip_tags($name) : $code,
				'installed' => in_array($code, $installed)
			];
		}

		return $methods;
	}
}
