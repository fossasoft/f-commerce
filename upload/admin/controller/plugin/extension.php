<?php
namespace Fcommerce\Admin\Controller\Plugin;
/**
 * Class Extension
 *
 * @package Fcommerce\Admin\Controller\Plugin
 */
class Extension extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('plugin/extension');
		$this->load->language('plugin/library');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'])
		];

		$token = 'user_token=' . $this->session->data['user_token'];
		$type = $this->request->get['type'] ?? '';
		$data['type'] = '';
		$data['categories'] = [];
		$data['extension'] = '';
		$data['rules'] = '';
		$data['search_entries'] = [];

		if ($this->user->hasPermission('access', 'plugin/installer')) {
			$data['installer'] = $this->url->link('plugin/installer', $token);
		}

		$preferred = ['shipping', 'payment', 'module', 'theme', 'total'];
		$available = array_map(fn (string $file): string => basename($file, '.php'), glob(DIR_APPLICATION . 'controller/extension/*.php'));

		// These show under the shipping and payment methods
		$available = array_diff($available, ['shipping_rule', 'payment_rule']);

		foreach (array_intersect(array_unique(array_merge($preferred, $available)), $available) as $code) {
			if (!$this->user->hasPermission('access', 'extension/' . $code)) {
				continue;
			}

			$this->load->language('extension/' . $code, $code);

			$files = glob(DIR_EXTENSION . '*/admin/controller/' . $code . '/*.php');
			$data['categories'][$code] = [
				'code'  => $code,
				'text'  => $this->language->get($code . '_heading_title'),
				'count' => count($files),
				'href'  => $this->url->link('plugin/extension', $token . '&type=' . $code)
			];

			foreach ($files as $file) {
				$package = explode('/', substr($file, strlen(DIR_EXTENSION)), 2)[0];
				$extension = basename($file, '.php');
				$prefix = 'extension_search_' . $package . '_' . $code . '_' . $extension;
				$language = $this->load->language('extension/' . $package . '/' . $code . '/' . $extension, $prefix);

				$data['search_entries'][] = [
					'name'     => html_entity_decode(strip_tags($language[$prefix . '_heading_title'] ?? $extension), ENT_QUOTES, 'UTF-8'),
					'code'     => $extension,
					'category' => $data['categories'][$code]['text'],
					'href'     => html_entity_decode($data['categories'][$code]['href'], ENT_QUOTES, 'UTF-8') . '#ext-' . rawurlencode($package . '-' . $extension)
				];
			}
		}

		foreach (['shipping', 'payment'] as $code) {
			if (isset($data['categories'][$code]) && $this->user->hasPermission('access', 'extension/' . $code . '_rule')) {
				$language = $this->load->language('extension/' . $code . '_rule', 'extension_search_rule');

				$data['search_entries'][] = [
					'name'     => $language['extension_search_rule_heading_title'],
					'code'     => $code . '_rule',
					'category' => $data['categories'][$code]['text'],
					'href'     => html_entity_decode($data['categories'][$code]['href'], ENT_QUOTES, 'UTF-8') . '#rules'
				];
			}
		}

		if ($data['categories']) {
			$data['type'] = is_string($type) && isset($data['categories'][$type]) ? $type : array_key_first($data['categories']);
			$data['extension_list'] = $this->url->link('extension/' . $data['type'], $token);
			$data['extension'] = $this->load->controller('extension/' . $data['type'] . '.getList');

			// Shipping and payment rules
			if (in_array($data['type'], ['shipping', 'payment']) && $this->user->hasPermission('access', 'extension/' . $data['type'] . '_rule')) {
				$data['rules'] = $this->load->controller('extension/' . $data['type'] . '_rule.getList');
			}
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('plugin/extension', $data));
	}
}
