<?php
namespace Fcommerce\Admin\Controller\Extension;
/**
 * Shipping rules.
 */
class ShippingRule extends \Fcommerce\System\Engine\Controller {
	private const TYPE = 'shipping';
	private const ROUTE = 'extension/shipping_rule';

	public function index(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$url = '';

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['add'] = $this->url->link(self::ROUTE . '.form', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['delete'] = $this->url->link(self::ROUTE . '.delete', 'user_token=' . $this->session->data['user_token']);
		$data['list'] = $this->getList();
		$data['user_token'] = $this->session->data['user_token'];
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/checkout_rule', $data));
	}

	public function list(): void {
		$this->load->language(self::ROUTE);
		$this->response->setOutput($this->getList());
	}

	protected function getList(): string {
		$this->load->model('extension/checkout_rule');

		$data['rules'] = [];

		foreach ($this->model_extension_checkout_rule->getRules(self::TYPE) as $result) {
			$data['rules'][] = [
				'rule_id'    => $result[self::TYPE . '_rule_id'],
				'name'       => $result['name'],
				'condition'  => $this->language->get('text_condition_' . $result['condition_type']),
				'pricing'    => $this->language->get('text_pricing_' . $result['pricing_type']) . ' ' . $result['pricing_amount'],
				'priority'   => $result['priority'],
				'status'     => $result['status'] ? $this->language->get('text_enabled') : $this->language->get('text_disabled'),
				'edit'       => $this->url->link(self::ROUTE . '.form', 'user_token=' . $this->session->data['user_token'] . '&rule_id=' . $result[self::TYPE . '_rule_id'])
			];
		}

		$data['action'] = $this->url->link(self::ROUTE . '.list', 'user_token=' . $this->session->data['user_token']);

		return $this->load->view('extension/checkout_rule_list', $data);
	}

	public function form(): void {
		$this->load->language(self::ROUTE);
		$this->document->setTitle($this->language->get('heading_title'));

		$rule_id = (int)($this->request->get['rule_id'] ?? 0);

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link(self::ROUTE . '.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token']);
		$data['rule_id'] = $rule_id;

		$rule = [];

		if ($rule_id) {
			$this->load->model('extension/checkout_rule');
			$rule = $this->model_extension_checkout_rule->getRule(self::TYPE, $rule_id);
		}

		foreach (['name' => '', 'description' => '', 'condition_type' => 'cart_value', 'operator' => 'greater_equal', 'amount' => '', 'product_codes' => '', 'coupon_code' => '', 'pricing_type' => 'fixed_extra_cost', 'pricing_amount' => '', 'apply_after' => 0, 'weight_after' => 0, 'weight_max' => 0, 'priority' => 1, 'status' => 1] as $key => $default) {
			$data[$key] = $rule[$key] ?? $default;
		}

		// Without the zeros of the database
		$data['weight_after'] = (float)$data['weight_after'] ?: '';
		$data['weight_max'] = (float)$data['weight_max'] ?: '';
		$data['unit'] = $this->weight->getUnit((int)$this->config->get('config_weight_class_id'));

		$data['rule_geo_zone'] = $rule['geo_zone'] ?? [];
		$data['rule_method'] = $rule['method'] ?? [];
		$data['rule_category'] = $rule['category'] ?? [];

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$this->load->model('catalog/category');
		$data['categories'] = $this->model_catalog_category->getCategories(['sort' => 'name']);

		$data['methods'] = $this->methods();
		$data['conditions'] = ['cart_value', 'cart_weight', 'cart_contains', 'coupon'];
		$data['operators'] = ['greater_than', 'greater_equal', 'less_than', 'less_equal', 'equal'];
		$data['pricings'] = ['fixed_cost', 'fixed_extra_cost', 'percentage_extra', 'percentage_less', 'weight_based_fixed', 'extra_weight', 'extra_cost_per_item', 'fixed_cost_extra'];

		$data['user_token'] = $this->session->data['user_token'];
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/checkout_rule_form', $data));
	}

	public function save(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$required = [
			'rule_id' => 0,
			'name' => '',
			'description' => '',
			'condition_type' => 'cart_value',
			'operator' => 'greater_equal',
			'amount' => 0,
			'product_codes' => '',
			'coupon_code' => '',
			'pricing_type' => 'fixed_extra_cost',
			'pricing_amount' => 0,
			'apply_after' => 0,
			'weight_after' => 0,
			'weight_max' => 0,
			'priority' => 1,
			'status' => 0,
			'geo_zone' => [],
			'method' => [],
			'category' => []
		];

		$post = $this->request->post + $required;

		if (!fc_validate_length((string)$post['name'], 1, 128)) {
			$json['error']['name'] = $this->language->get('error_name');
		}

		if (!in_array($post['condition_type'], ['cart_value', 'cart_weight', 'cart_contains', 'coupon'], true)) {
			$json['error']['warning'] = $this->language->get('error_condition');
		}

		if (!$json) {
			$this->load->model('extension/checkout_rule');

			if (!(int)$post['rule_id']) {
				$json['rule_id'] = $this->model_extension_checkout_rule->addRule(self::TYPE, $post);
			} else {
				$this->model_extension_checkout_rule->editRule(self::TYPE, (int)$post['rule_id'], $post);
			}

			$json['success'] = $this->language->get('text_success');
			$json['redirect'] = $this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token'], true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function delete(): void {
		$this->load->language(self::ROUTE);

		$json = [];
		$selected = $this->request->post['selected'] ?? [];

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('extension/checkout_rule');

			foreach ((array)$selected as $rule_id) {
				$this->model_extension_checkout_rule->deleteRule(self::TYPE, (int)$rule_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return array<int, array{code: string, name: string}>
	 */
	private function methods(): array {
		$methods = [];
		$files = glob(DIR_EXTENSION . '*/admin/controller/shipping/*.php') ?: [];

		foreach ($files as $file) {
			$code = basename($file, '.php');
			$methods[] = ['code' => $code, 'name' => $code];
		}

		return $methods;
	}
}
