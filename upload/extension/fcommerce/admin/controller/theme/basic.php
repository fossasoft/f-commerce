<?php
namespace Fcommerce\Admin\Controller\Extension\Fcommerce\Theme;
/**
 * Class Basic
 *
 * The built-in theme's settings page: choose which installed theme a store uses.
 *
 * @package Fcommerce\Admin\Controller\Extension\Fcommerce\Theme
 */
class Basic extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/fcommerce/theme/basic');

		$this->document->setTitle($this->language->get('text_heading'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$this->load->model('setting/store');
		$this->load->model('setting/setting');
		$this->load->model('setting/extension');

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
			'text' => $this->language->get('text_heading'),
			'href' => $this->url->link('extension/fcommerce/theme/basic', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id)
		];

		$data['back'] = $this->url->link('design/theme_installer', 'user_token=' . $this->session->data['user_token']);
		$data['themes_page'] = $data['back'];
		$data['theme_builder'] = $this->url->link('design/theme_builder', 'user_token=' . $this->session->data['user_token']);
		$data['activate'] = $this->url->link('extension/fcommerce/theme/basic.activate', 'user_token=' . $this->session->data['user_token']);
		$data['store_id'] = $store_id;
		$data['text_heading'] = $this->language->get('text_heading');

		$store = $store_id ? $this->model_setting_store->getStore($store_id) : [];
		$data['store_url'] = $store['url'] ?? HTTP_CATALOG;
		$data['store_name'] = $store['name'] ?? $this->config->get('config_name');

		$data['stores'] = [];

		$data['stores'][] = [
			'store_id' => 0,
			'name'     => $this->config->get('config_name'),
			'href'     => $this->url->link('extension/fcommerce/theme/basic', 'user_token=' . $this->session->data['user_token'] . '&store_id=0'),
			'current'  => $store_id === 0
		];

		foreach ($this->model_setting_store->getStores() as $result) {
			$data['stores'][] = [
				'store_id' => (int)$result['store_id'],
				'name'     => $result['name'],
				'href'     => $this->url->link('extension/fcommerce/theme/basic', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . (int)$result['store_id']),
				'current'  => $store_id === (int)$result['store_id']
			];
		}

		$active = (string)$this->model_setting_setting->getValue('config_theme', $store_id);
		$installed = array_column($this->model_setting_extension->getExtensionsByType('theme'), 'extension', 'code');

		$data['themes'] = [];

		foreach (glob(DIR_EXTENSION . '*/admin/controller/theme/*.php') ?: [] as $file) {
			$path = substr($file, strlen(DIR_EXTENSION));
			$extension = substr($path, 0, strpos($path, '/'));
			$code = basename($file, '.php');

			if (!isset($installed[$code])) {
				continue;
			}

			$this->language->addPath('extension/' . $extension, DIR_EXTENSION . $extension . '/admin/language/');
			$this->load->language('extension/' . $extension . '/theme/' . $code, 'theme_' . $code);

			$name = $this->language->get('theme_' . $code . '_heading_title');

			if ($name == 'theme_' . $code . '_heading_title') {
				$name = ucwords(str_replace('_', ' ', $code));
			}

			if (is_file(DIR_EXTENSION . $extension . '/admin/view/image/' . $code . '.png')) {
				$image = HTTP_CATALOG . 'extension/' . $extension . '/admin/view/image/' . $code . '.png?v=' . filemtime(DIR_EXTENSION . $extension . '/admin/view/image/' . $code . '.png');
			} else {
				$image = HTTP_CATALOG . 'image/no_image.png';
			}

			$data['themes'][] = [
				'code'    => $code,
				'name'    => $name,
				'image'   => $image,
				'builtin' => $extension == 'fcommerce',
				'active'  => $active == $code,
				'edit'    => $this->url->link('extension/' . $extension . '/theme/' . $code, 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id)
			];
		}

		usort($data['themes'], fn($a, $b) => [!$a['active'], !$a['builtin'], $a['name']] <=> [!$b['active'], !$b['builtin'], $b['name']]);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/fcommerce/theme/basic', $data));
	}

	/**
	 * Use a theme in the current store
	 *
	 * @return void
	 */
	public function activate(): void {
		$this->load->language('extension/fcommerce/theme/basic');

		$json = [];

		$code = basename((string)($this->request->post['code'] ?? ''));
		$store_id = (int)($this->request->post['store_id'] ?? 0);

		if (!$this->user->hasPermission('modify', 'extension/fcommerce/theme/basic')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('setting/extension');
		$this->load->model('setting/store');

		if (!$json) {
			if (!$this->model_setting_extension->getExtensionByCode('theme', $code)) {
				$json['error'] = $this->language->get('error_theme');
			}

			if ($store_id && !$this->model_setting_store->getStore($store_id)) {
				$json['error'] = $this->language->get('error_store');
			}
		}

		if (!$json) {
			$this->load->model('design/theme_installer');

			$this->model_design_theme_installer->setTheme($store_id, $code);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
