<?php
namespace Fcommerce\Admin\Controller\Marketing;

use Fcommerce\System\Library\Seo as Library;
use Fcommerce\System\Library\SettingForm;

/**
 * Class Seo
 *
 * Marketing > SEO > Settings
 *
 * @package Fcommerce\Admin\Controller\Marketing
 */
class Seo extends \Fcommerce\System\Engine\Controller {
	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		$text = fn (string $key): string => (string)$this->language->get($key);

		$types = [];

		foreach (['OnlineStore', 'Store', 'ElectronicsStore', 'ComputerStore', 'ClothingStore', 'ShoeStore', 'JewelryStore', 'FurnitureStore', 'HomeGoodsStore', 'HardwareStore', 'GardenStore', 'GroceryStore', 'LiquorStore', 'Pharmacy', 'HealthAndBeautyBusiness', 'PetStore', 'ToyStore', 'BookStore', 'SportingGoodsStore', 'BikeStore', 'AutoPartsStore', 'OfficeEquipmentStore', 'MobilePhoneStore', 'Florist', 'Organization'] as $type) {
			$types[$type] = $text('text_type_' . strtolower($type));
		}

		$bots = [];

		foreach (Library::BOTS as $bot => $use) {
			$bots[$bot] = $bot . ' (' . $text('text_bot_' . $use) . ')';
		}

		$methods = ['ReturnByMail' => $text('text_return_mail'), 'ReturnInStore' => $text('text_return_store'), 'ReturnAtKiosk' => $text('text_return_kiosk')];
		$fees = ['FreeReturn' => $text('text_return_free'), 'ReturnFeesCustomerResponsibility' => $text('text_return_customer')];

		return [
			'url' => [
				'seo_url_test'      => ['type' => 'note', 'html' => ''],
				'seo_language_hide' => ['type' => 'switch'],
				'seo_product_short' => ['type' => 'switch'],
				'seo_redirect'      => ['type' => 'switch'],
				'seo_auto_url'      => ['type' => 'switch'],
				'seo_not_found_log' => ['type' => 'switch']
			],
			'title' => [
				'seo_title_suffix'    => ['type' => 'switch'],
				'seo_title_separator' => ['type' => 'text'],
				'seo_noindex_filter'  => ['type' => 'switch'],
				'seo_noindex_empty'   => ['type' => 'switch'],
				'seo_image'           => ['type' => 'image'],
				'seo_twitter'         => ['type' => 'text', 'placeholder' => '@shop']
			],
			'business' => [
				'seo_schema'      => ['type' => 'switch'],
				'seo_schema_faq'  => ['type' => 'switch'],
				'seo_type'        => ['type' => 'select', 'options' => $types],
				'seo_legal_name'  => ['type' => 'text'],
				'seo_vat_id'      => ['type' => 'text'],
				'seo_street'      => ['type' => 'text'],
				'seo_city'        => ['type' => 'text'],
				'seo_region'      => ['type' => 'text'],
				'seo_postcode'    => ['type' => 'text'],
				'seo_country'     => ['type' => 'text', 'placeholder' => 'GR'],
				'seo_latitude'    => ['type' => 'text'],
				'seo_longitude'   => ['type' => 'text'],
				'seo_hours'       => ['type' => 'textarea', 'placeholder' => "Mo-Fr 09:00-17:00\nSa 10:00-14:00", 'rows' => 3],
				'seo_price_range' => ['type' => 'text', 'placeholder' => '€€'],
				'seo_profiles'    => ['type' => 'textarea', 'placeholder' => 'https://www.instagram.com/shop']
			],
			'delivery' => [
				'seo_shipping_status'    => ['type' => 'switch'],
				'seo_shipping_countries' => ['type' => 'text', 'placeholder' => 'GR, CY'],
				'seo_shipping_rate'      => ['type' => 'number'],
				'seo_shipping_free'      => ['type' => 'number'],
				'seo_handling_min'       => ['type' => 'number', 'default' => 0],
				'seo_handling_max'       => ['type' => 'number', 'default' => 1],
				'seo_transit_min'        => ['type' => 'number', 'default' => 1],
				'seo_transit_max'        => ['type' => 'number', 'default' => 3],
				'seo_return_status'      => ['type' => 'switch'],
				'seo_return_days'        => ['type' => 'number', 'default' => 0],
				'seo_return_method'      => ['type' => 'select', 'options' => $methods],
				'seo_return_fees'        => ['type' => 'select', 'options' => $fees, 'default' => 'ReturnFeesCustomerResponsibility']
			],
			'file' => [
				'seo_sitemap'              => ['type' => 'switch'],
				'seo_sitemap_product'      => ['type' => 'switch'],
				'seo_sitemap_category'     => ['type' => 'switch'],
				'seo_sitemap_manufacturer' => ['type' => 'switch'],
				'seo_sitemap_information'  => ['type' => 'switch'],
				'seo_sitemap_article'      => ['type' => 'switch'],
				'seo_sitemap_image'        => ['type' => 'switch'],
				'seo_robots'               => ['type' => 'textarea', 'placeholder' => 'Disallow: /private']
			],
			'ai' => [
				'seo_llms'            => ['type' => 'switch'],
				'seo_llms_full'       => ['type' => 'switch'],
				'seo_llms_intro'      => ['type' => 'textarea'],
				'seo_markdown'        => ['type' => 'switch'],
				'seo_markdown_accept' => ['type' => 'switch'],
				'seo_bots'            => ['type' => 'checkboxes', 'options' => $bots]
			],
			'engine' => [
				'seo_google'    => ['type' => 'text'],
				'seo_bing'      => ['type' => 'text'],
				'seo_yandex'    => ['type' => 'text'],
				'seo_pinterest' => ['type' => 'text'],
				'seo_facebook'  => ['type' => 'text'],
				'seo_indexnow'  => ['type' => 'switch']
			]
		];
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('marketing/seo');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('marketing/seo', $token)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['store_id'] = $store_id;

		// What a store has not set comes from the default store
		$values = $this->model_setting_setting->getSetting('seo', $store_id) + $this->model_setting_setting->getSetting('seo') + Library::DEFAULTS;

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $values, 'seo_');

		$this->load->model('tool/image');

		$data['setting_placeholder'] = $this->model_tool_image->resize('no_image.png', 300, 157);

		foreach ($data['setting_tabs'] as &$tab) {
			foreach ($tab['fields'] as &$field) {
				if ($field['type'] == 'image') {
					$image = $field['value'] && is_file(DIR_IMAGE . html_entity_decode((string)$field['value'], ENT_QUOTES, 'UTF-8')) ? $field['value'] : 'no_image.png';

					$field['thumb'] = $this->model_tool_image->resize($image, 300, 157);
				}
			}
		}

		unset($tab, $field);

		$shop = HTTP_CATALOG;

		foreach ($data['stores'] as $store) {
			if ($store['store_id'] == $store_id && !empty($store['url'])) {
				$shop = $store['url'];
			}
		}

		$data['shop'] = $shop;
		$data['seo_url'] = (bool)$this->config->get('config_seo_url');
		$data['seo_markdown'] = (bool)$this->config->get('seo_markdown');
		$data['save'] = $this->url->link('marketing/seo.save', $token . '&store_id=' . $store_id);
		$data['switch_url'] = $this->url->link('marketing/seo.url', $token, true);
		$data['pages'] = $this->url->link('marketing/seo_page', $token);
		$data['redirects'] = $this->url->link('marketing/seo_redirect', $token);
		$data['store_url'] = $this->url->link('marketing/seo', $token . '&store_id=', true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketing/seo', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('marketing/seo');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$values = SettingForm::values($this->tabs(), $this->request->post);

		if (!$json) {
			foreach (['seo_country' => '/^[A-Za-z]{2}$/', 'seo_shipping_countries' => '/^[A-Za-z]{2}([\s,]+[A-Za-z]{2})*$/'] as $name => $pattern) {
				if ($values[$name] !== '' && !preg_match($pattern, $values[$name])) {
					$json['error'][$name] = $this->language->get('error_country');
				}
			}

			if (($values['seo_shipping_status'] || $values['seo_return_status']) && $values['seo_shipping_countries'] === '' && $values['seo_country'] === '') {
				$json['error']['seo_shipping_countries'] = $this->language->get('error_countries');
			}

			if ($json) {
				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$saved = $this->model_setting_setting->getSetting('seo', $store_id) + $this->model_setting_setting->getSetting('seo');

			$values['seo_indexnow_key'] = !empty($saved['seo_indexnow_key']) ? $saved['seo_indexnow_key'] : bin2hex(random_bytes(16));

			$this->model_setting_setting->editSetting('seo', $values, $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Url
	 *
	 * Turns SEO URLs on or off, after the page tried them
	 *
	 * @return void
	 */
	public function url(): void {
		$this->load->language('marketing/seo');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editValue('config', 'config_seo_url', empty($this->request->post['status']) ? '0' : '1');

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
