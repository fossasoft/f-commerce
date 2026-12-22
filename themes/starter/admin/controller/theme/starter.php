<?php
namespace Fcommerce\Admin\Controller\Extension\Starter\Theme;
/**
 * Class Starter
 *
 * @package Fcommerce\Admin\Controller\Extension\Starter\Theme
 */
class Starter extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/starter/theme/starter');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$this->load->model('setting/setting');
		$this->load->model('setting/store');

		if ($store_id && !$this->model_setting_store->getStore($store_id)) {
			$store_id = 0;
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_themes'),
			'href' => $this->url->link('design/theme_installer', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/starter/theme/starter', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id)
		];

		$data['activate'] = $this->url->link('extension/starter/theme/starter.activate', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('design/theme_installer', 'user_token=' . $this->session->data['user_token']);
		$data['store_id'] = $store_id;
		$data['active'] = (string)$this->model_setting_setting->getValue('config_theme', $store_id) == 'starter';

		$store = $store_id ? $this->model_setting_store->getStore($store_id) : [];
		$data['store_name'] = $store['name'] ?? $this->config->get('config_name');
		$data['store_url'] = $store['url'] ?? HTTP_CATALOG;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/starter/theme/starter', $data));
	}

	/**
	 * Use this theme in the current store
	 *
	 * @return void
	 */
	public function activate(): void {
		$this->load->language('extension/starter/theme/starter');

		$json = [];

		$store_id = (int)($this->request->post['store_id'] ?? 0);

		if (!$this->user->hasPermission('modify', 'extension/starter/theme/starter')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('setting/store');

		if (!$json && $store_id && !$this->model_setting_store->getStore($store_id)) {
			$json['error'] = $this->language->get('error_store');
		}

		if (!$json) {
			$this->load->model('design/theme_installer');

			$this->model_design_theme_installer->setTheme($store_id, 'starter');

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
