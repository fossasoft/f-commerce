<?php
namespace Fcommerce\Admin\Controller\Setting;

use Fcommerce\System\Library\Legal as Library;
use Fcommerce\System\Library\SettingForm;

/**
 * Class Legal
 *
 * System > EU law: the texts and details that the law of the EU wants in a shop. System > Features has the switches.
 *
 * @package Fcommerce\Admin\Controller\Setting
 */
class Legal extends \Fcommerce\System\Engine\Controller {
	/**
	 * Which feature each tab is for
	 */
	private const FEATURES = [
		'company'       => ['company'],
		'order'         => ['order_terms', 'download_consent', 'delivery_info'],
		'review'        => ['review_check'],
		'cookie'        => ['cookie_choice', 'cookie_record'],
		'accessibility' => ['accessibility']
	];

	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		$this->load->model('localisation/language');
		$this->load->model('catalog/information');

		$languages = $this->model_localisation_language->getLanguages();

		$tabs = [
			'company' => [
				'legal_company_name'     => ['type' => 'text'],
				'legal_company_form'     => ['type' => 'text'],
				'legal_company_address'  => ['type' => 'textarea', 'rows' => 3, 'placeholder' => $this->config->get('config_address')],
				'legal_company_register' => ['type' => 'text'],
				'legal_company_vat'      => ['type' => 'text'],
				'legal_company_text'     => ['type' => 'languages', 'languages' => $languages, 'rows' => 2]
			],
			'order' => [
				'legal_withdrawal_form' => ['type' => 'languages', 'languages' => $languages, 'rows' => 6],
				'legal_download_text'   => ['type' => 'languages', 'languages' => $languages, 'rows' => 3],
				'legal_delivery_text'   => ['type' => 'languages', 'languages' => $languages, 'rows' => 3]
			],
			'review' => [
				'legal_review_text' => ['type' => 'languages', 'languages' => $languages, 'rows' => 3]
			],
			'cookie' => []
		];

		$kinds = ['' => $this->language->get('text_kind_all'), 'statistics' => $this->language->get('text_kind_statistics'), 'marketing' => $this->language->get('text_kind_marketing')];

		foreach ($this->analytics() as $code => $name) {
			$tabs['cookie']['legal_cookie_kind_' . $code] = ['type' => 'select', 'options' => $kinds, 'label' => $name, 'help' => $this->language->get('help_cookie_kind')];
		}

		$tabs['cookie']['legal_cookie_months'] = ['type' => 'number', 'default' => 24];

		$pages = [0 => $this->language->get('text_none')];

		foreach ($this->model_catalog_information->getInformations() as $information) {
			$pages[$information['information_id']] = $information['title'];
		}

		$tabs['accessibility'] = ['legal_accessibility_id' => ['type' => 'select', 'options' => $pages]];

		return $tabs;
	}

	/**
	 * Extensions that measure visitors
	 *
	 * @return array<string, string> name by code
	 */
	private function analytics(): array {
		$this->load->model('setting/extension');

		$analytics = [];

		foreach ($this->model_setting_extension->getExtensionsByType('analytics') as $extension) {
			$this->load->language('extension/' . $extension['extension'] . '/analytics/' . $extension['code'], 'analytics');

			$name = $this->language->get('analytics_heading_title');

			$analytics[$extension['code']] = $name == 'analytics_heading_title' ? $extension['code'] : strip_tags($name);
		}

		return $analytics;
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('setting/legal');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('setting/legal', $token)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['store_id'] = $store_id;

		// What a store has not set comes from the default store
		$values = $this->model_setting_setting->getSetting('legal', $store_id) + $this->model_setting_setting->getSetting('legal') + Library::DEFAULTS;

		foreach ((array)$values['legal_cookie_kinds'] as $code => $kind) {
			$values['legal_cookie_kind_' . $code] = $kind;
		}

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $values, 'legal_');

		// A tab of something that is off says so
		$features = $this->user->hasPermission('access', 'setting/feature') ? $this->url->link('setting/feature', $token . '&store_id=' . $store_id) : '';

		foreach ($data['setting_tabs'] as &$tab) {
			$off = array_filter(self::FEATURES[$tab['id']], fn (string $code): bool => !$this->feature->in($code, $store_id));

			if ($off) {
				$names = implode(', ', array_map(fn (string $code): string => $this->feature->texts($code)['name'], $off));

				$tab['help'] = trim($tab['help'] . ' <strong>' . sprintf($this->language->get('text_feature_off'), $names) . '</strong>' . ($features ? ' <a href="' . $features . '">' . $this->language->get('text_feature') . '</a>' : ''));
			}
		}
		unset($tab);

		$data['save'] = $this->url->link('setting/legal.save', $token . '&store_id=' . $store_id);
		$data['store_url'] = $this->url->link('setting/legal', $token . '&store_id=', true);

		// Only one who may write pages gets the button
		$data['statement'] = $this->user->hasPermission('modify', 'setting/legal') && $this->user->hasPermission('modify', 'catalog/information') ? $this->url->link('setting/legal.statement', $token . '&store_id=' . $store_id, true) : '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('setting/legal', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('setting/legal');

		$json = [];

		if (!$this->user->hasPermission('modify', 'setting/legal')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post);

		if (!$json && ((int)$values['legal_cookie_months'] < 1 || (int)$values['legal_cookie_months'] > 120)) {
			$json['error'] = ['legal_cookie_months' => $this->language->get('error_months'), 'warning' => $this->language->get('error_warning')];
		}

		if (!$json) {
			$store_id = (int)($this->request->get['store_id'] ?? 0);

			$this->load->model('setting/setting');

			// An extension that is not installed now keeps its kind
			$saved = $this->model_setting_setting->getSetting('legal', $store_id);
			$kinds = (array)($saved['legal_cookie_kinds'] ?? []);

			foreach ($values as $key => $value) {
				if (str_starts_with($key, 'legal_cookie_kind_')) {
					$kinds[substr($key, strlen('legal_cookie_kind_'))] = $value;

					unset($values[$key]);
				}
			}

			$values['legal_cookie_kinds'] = array_filter($kinds);
			$values['legal_cookie_months'] = (int)$values['legal_cookie_months'];

			$this->model_setting_setting->editSetting('legal', $values, $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Write a page about accessibility, in each language of the shop. The owner reads it, changes it and puts it on.
	 *
	 * @return void
	 */
	public function statement(): void {
		$this->load->language('setting/legal');

		$json = [];

		if (!$this->user->hasPermission('modify', 'setting/legal') || !$this->user->hasPermission('modify', 'catalog/information')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (($this->request->server['REQUEST_METHOD'] ?? '') != 'POST') {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('catalog/information');
			$this->load->model('localisation/language');
			$this->load->model('setting/setting');
			$this->load->model('setting/store');

			$store_id = (int)($this->request->get['store_id'] ?? 0);
			$legal = new Library($this->registry);

			$name = trim((string)$legal->setting('legal_company_name', $store_id)) ?: (string)$legal->setting('config_name', $store_id);
			$email = (string)$legal->setting('config_email', $store_id);
			$telephone = (string)$legal->setting('config_telephone', $store_id);

			$description = [];

			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$texts = $legal->texts('information/accessibility', $language['code']);

				$html = '';

				foreach (['about', 'service', 'how', 'limits', 'contact', 'authority'] as $part) {
					$html .= '<h2>' . $texts['text_' . $part . '_title'] . '</h2>' . sprintf($texts['text_' . $part], $name, $email, $telephone ?: '-', date($this->language->get('date_format_short')));
				}

				$description[$language['language_id']] = [
					'title'            => $texts['text_title'],
					'description'      => htmlspecialchars($html, ENT_COMPAT, 'UTF-8'),
					'meta_title'       => $texts['text_title'],
					'meta_description' => '',
					'meta_keyword'     => ''
				];
			}

			$information_id = $this->model_catalog_information->addInformation([
				'information_description' => $description,
				'information_store'       => $store_id ? [$store_id] : array_merge([0], array_column($this->model_setting_store->getStores(), 'store_id')),
				'information_seo_url'     => [],
				'sort_order'              => 90,
				'status'                  => 0,
				'listed'                  => 1
			]);

			$json['success'] = $this->language->get('text_statement');
			$json['redirect'] = $this->url->link('catalog/information.form', 'user_token=' . $this->session->data['user_token'] . '&information_id=' . $information_id, true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
