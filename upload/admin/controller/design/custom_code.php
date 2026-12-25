<?php
namespace Fcommerce\Admin\Controller\Design;

use Fcommerce\System\Library\SettingForm;

/**
 * Class CustomCode
 *
 * Design > Custom Code: HTML and scripts for every page of the shop
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class CustomCode extends \Fcommerce\System\Engine\Controller {
	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		$wait = ['type' => 'select', 'default' => 1, 'options' => [0 => $this->language->get('text_wait_no'), 1 => $this->language->get('text_wait_all'), 2 => $this->language->get('text_wait_statistics'), 3 => $this->language->get('text_wait_marketing')]];

		return [
			'code' => [
				'custom_code_status'       => ['type' => 'switch'],
				'custom_code_head'         => ['type' => 'textarea', 'rows' => 10],
				'custom_code_head_consent' => $wait,
				'custom_code_body'         => ['type' => 'textarea', 'rows' => 10],
				'custom_code_body_consent' => $wait
			]
		];
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/custom_code');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('design/custom_code', $token)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['store_id'] = $store_id;

		// What a store has not set comes from the default store
		$values = $this->model_setting_setting->getSetting('custom_code', $store_id) + $this->model_setting_setting->getSetting('custom_code');

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $values, 'custom_code_');

		$data['save'] = $this->url->link('design/custom_code.save', $token . '&store_id=' . $store_id);
		$data['store_url'] = $this->url->link('design/custom_code', $token . '&store_id=', true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/custom_code', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('design/custom_code');

		$json = [];

		if (!$this->user->hasPermission('modify', 'design/custom_code')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post);

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('custom_code', $values, (int)($this->request->get['store_id'] ?? 0));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
