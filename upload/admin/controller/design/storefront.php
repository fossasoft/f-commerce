<?php
namespace Fcommerce\Admin\Controller\Design;

use Fcommerce\System\Library\SettingForm;
use Fcommerce\System\Library\Storefront as Library;

/**
 * Class Storefront
 *
 * Design > Storefront: the cart panel, free shipping bar, search while typing, product lists, badges and the checkout
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class Storefront extends \Fcommerce\System\Engine\Controller {
	/**
	 * @param array<string, mixed> $values the saved settings, for the pictures
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(array $values = []): array {
		$options = function (string $prefix, array $values): array {
			$data = [];

			foreach ($values as $value) {
				$data[$value] = $this->language->get('text_' . $prefix . '_' . $value);
			}

			return $data;
		};

		return [
			'cart' => [
				'storefront_cart'          => ['type' => 'select', 'options' => $options('cart', ['drawer', 'dropdown'])],
				'storefront_after_add'     => ['type' => 'select', 'options' => $options('after', ['drawer', 'popup', 'message'])],
				'storefront_suggest'       => ['type' => 'switch'],
				'storefront_suggest_limit' => ['type' => 'number', 'default' => 3],
				'storefront_suggest_fill'  => ['type' => 'switch']
			],
			'shipping' => [
				'storefront_free_status' => ['type' => 'switch'],
				'storefront_free_source' => ['type' => 'select', 'options' => $options('source', ['method', 'amount'])],
				'storefront_free_amount' => ['type' => 'number'],
				'storefront_free_weight' => ['type' => 'number']
			],
			'search' => [
				'storefront_search'       => ['type' => 'switch'],
				'storefront_search_limit' => ['type' => 'number', 'default' => 6],
				'storefront_search_min'   => ['type' => 'number', 'default' => 2]
			],
			'list' => [
				'storefront_list_ajax'      => ['type' => 'switch'],
				'storefront_list_more'      => ['type' => 'select', 'options' => $options('list', ['pages', 'button', 'scroll'])],
				'storefront_list_children'  => ['type' => 'switch'],
				'storefront_stock'          => ['type' => 'switch'],
				'storefront_filter_price'   => ['type' => 'switch'],
				'storefront_filter_brand'   => ['type' => 'switch'],
				'storefront_filter_stock'   => ['type' => 'switch'],
				'storefront_filter_special' => ['type' => 'switch'],
				'storefront_webp'           => ['type' => 'switch']
			],
			'badge' => [
				'storefront_badge_sale'     => ['type' => 'switch'],
				'storefront_badge_free'     => ['type' => 'switch'],
				'storefront_badge_sold_out' => ['type' => 'switch'],
				'storefront_badge_new'      => ['type' => 'number', 'default' => 0],
				'storefront_badge_low'      => ['type' => 'number', 'default' => 0],
				'storefront_badge_cod'      => ['type' => 'number']
			],
			'checkout' => ['storefront_checkout_guarantee' => ['type' => 'select', 'options' => $options('guarantee', ['full', 'small'])]] + $this->methods($values)
		];
	}

	/**
	 * A picture and a text for each delivery and payment method that is installed, also when it is off
	 *
	 * @param array<string, mixed> $values
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function methods(array $values): array {
		$this->load->model('setting/extension');
		$this->load->model('localisation/language');
		$this->load->model('tool/image');

		$languages = $this->model_localisation_language->getLanguages();

		$fields = [];

		foreach (['shipping', 'payment'] as $type) {
			foreach ($this->model_setting_extension->getExtensionsByType($type) as $extension) {
				$code = $extension['code'];
				$prefix = 'method_' . $type . '_' . $code;

				$this->load->language('extension/' . $extension['extension'] . '/' . $type . '/' . $code, $prefix);

				$name = $this->language->get($prefix . '_heading_title');

				if ($name == $prefix . '_heading_title') {
					$name = $code;
				}

				$image = (string)($values['storefront_' . $prefix . '_image'] ?? '');

				$fields['storefront_' . $prefix . '_image'] = [
					'type'  => 'image',
					'label' => sprintf($this->language->get('entry_method_image'), $name),
					'help'  => $this->language->get('help_method_image'),
					'thumb' => $this->model_tool_image->resize($image !== '' && is_file(DIR_IMAGE . html_entity_decode($image, ENT_QUOTES, 'UTF-8')) ? $image : 'no_image.png', 100, 100)
				];

				$fields['storefront_' . $prefix . '_text'] = [
					'type'      => 'languages',
					'languages' => $languages,
					'label'     => sprintf($this->language->get('entry_method_text'), $name),
					'help'      => $this->language->get('help_method_text')
				];
			}
		}

		return $fields;
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/storefront');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('design/storefront', $token)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['store_id'] = $store_id;

		// What a store has not set comes from the default store
		$values = $this->model_setting_setting->getSetting('storefront', $store_id) + $this->model_setting_setting->getSetting('storefront') + Library::DEFAULTS;

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs($values), $values, 'storefront_');
		$data['setting_placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);

		$data['save'] = $this->url->link('design/storefront.save', $token . '&store_id=' . $store_id);
		$data['store_url'] = $this->url->link('design/storefront', $token . '&store_id=', true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/storefront', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('design/storefront');

		$json = [];

		if (!$this->user->hasPermission('modify', 'design/storefront')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post);

		if (!$json && $values['storefront_free_status'] && $values['storefront_free_source'] == 'amount' && $values['storefront_free_amount'] === '') {
			$json['error'] = ['storefront_free_amount' => $this->language->get('error_amount'), 'warning' => $this->language->get('error_warning')];
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('storefront', $values, (int)($this->request->get['store_id'] ?? 0));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
