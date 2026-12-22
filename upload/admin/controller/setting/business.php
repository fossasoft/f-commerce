<?php
namespace Fcommerce\Admin\Controller\Setting;

use Fcommerce\System\Library\Business as Library;
use Fcommerce\System\Library\SettingForm;

/**
 * Class Business
 *
 * System > Invoices: what a business gives for an invoice, and the check of its VAT number
 *
 * @package Fcommerce\Admin\Controller\Setting
 */
class Business extends \Fcommerce\System\Engine\Controller {
	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		$field = ['type' => 'select', 'options' => [0 => $this->language->get('text_off'), 1 => $this->language->get('text_optional'), 2 => $this->language->get('text_required')]];

		return [
			'field' => [
				'business_status'     => ['type' => 'switch'],
				'business_address'    => $field,
				'business_tax_office' => $field,
				'business_activity'   => $field
			],
			'vat' => [
				'business_vies'   => ['type' => 'switch'],
				'business_strict' => ['type' => 'switch'],
				'business_exempt' => ['type' => 'switch']
			]
		];
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('setting/business');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('setting/business', $token)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['store_id'] = $store_id;

		// What a store has not set comes from the default store
		$values = $this->model_setting_setting->getSetting('business', $store_id) + $this->model_setting_setting->getSetting('business') + Library::DEFAULTS;

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $values, 'business_');

		$data['save'] = $this->url->link('setting/business.save', $token . '&store_id=' . $store_id);
		$data['store_url'] = $this->url->link('setting/business', $token . '&store_id=', true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('setting/business', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('setting/business');

		$json = [];

		if (!$this->user->hasPermission('modify', 'setting/business')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post);

		// Both need an answer from VIES
		if (!$json && !$values['business_vies'] && ($values['business_strict'] || $values['business_exempt'])) {
			$json['error'] = ['business_vies' => $this->language->get('error_vies'), 'warning' => $this->language->get('error_warning')];
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('business', $values, (int)($this->request->get['store_id'] ?? 0));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
