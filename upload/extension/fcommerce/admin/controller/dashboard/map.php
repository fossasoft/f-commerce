<?php
namespace Fcommerce\Admin\Controller\Extension\Fcommerce\Dashboard;
/**
 * Class Map
 *
 * @package Fcommerce\Admin\Controller\Extension\Fcommerce\Dashboard
 */
class Map extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/fcommerce/dashboard/map');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=dashboard')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/fcommerce/dashboard/map', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/fcommerce/dashboard/map.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=dashboard');

		$data['dashboard_map_width'] = $this->config->get('dashboard_map_width');

		$data['columns'] = [];

		for ($i = 3; $i <= 12; $i++) {
			$data['columns'][] = $i;
		}

		// Countries shown with their regions; none shows the world map
		$selected = array_map('intval', (array)($this->config->get('dashboard_map_country') ?: []));

		$this->load->model('localisation/country');

		$data['countries'] = [];

		$available = $this->regions();

		foreach ($this->model_localisation_country->getCountries() as $country) {
			$data['countries'][] = [
				'country_id' => $country['country_id'],
				'name'       => $country['name'],
				'regions'    => $available[$country['iso_code_2']]['regions'] ?? 0,
				'selected'   => in_array((int)$country['country_id'], $selected)
			];
		}

		// Chosen countries first
		usort($data['countries'], fn(array $a, array $b): int => [$b['selected'], $a['name']] <=> [$a['selected'], $b['name']]);

		$data['dashboard_map_address'] = $this->config->get('dashboard_map_address') == 'payment' ? 'payment' : 'shipping';

		$data['dashboard_map_status'] = $this->config->get('dashboard_map_status');
		$data['dashboard_map_sort_order'] = $this->config->get('dashboard_map_sort_order');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/fcommerce/dashboard/map_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/fcommerce/dashboard/map');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/fcommerce/dashboard/map')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$post = $this->request->post;

			// Setting
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('dashboard_map', [
				'dashboard_map_width'      => min(12, max(3, (int)($post['dashboard_map_width'] ?? 12))),
				'dashboard_map_country'    => array_values(array_unique(array_filter(array_map('intval', (array)($post['dashboard_map_country'] ?? []))))),
				'dashboard_map_address'    => ($post['dashboard_map_address'] ?? '') == 'payment' ? 'payment' : 'shipping',
				'dashboard_map_status'     => (int)!empty($post['dashboard_map_status']),
				'dashboard_map_sort_order' => (int)($post['dashboard_map_sort_order'] ?? 0)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Dashboard
	 *
	 * @return string
	 */
	public function dashboard(): string {
		$this->load->language('extension/fcommerce/dashboard/map');

		$data['user_token'] = $this->session->data['user_token'];

		// With countries chosen, the card shows them with their regions
		$data['regions'] = (bool)$this->config->get('dashboard_map_country');
		$data['asset'] = HTTP_CATALOG . 'extension/fcommerce/admin/view/javascript/map/';
		$data['version'] = VERSION;

		return $this->load->view('extension/fcommerce/dashboard/map_info', $data);
	}

	/**
	 * Map
	 *
	 * @return void
	 */
	public function map(): void {
		$json = [];

		if (!$this->user->hasPermission('access', 'extension/fcommerce/dashboard/map')) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$range = (string)($this->request->get['range'] ?? 'all');

		if (!in_array($range, ['all', 'year', 'month', 'week'])) {
			$range = 'all';
		}

		$address = $this->config->get('dashboard_map_address') == 'payment' ? 'payment' : 'shipping';
		$country_ids = array_map('intval', (array)($this->config->get('dashboard_map_country') ?: []));

		// Extension
		$this->load->model('extension/fcommerce/dashboard/map');

		if (!$country_ids) {
			$results = $this->model_extension_fcommerce_dashboard_map->getTotalOrdersByCountry($address, $range);

			foreach ($results as $result) {
				if ($result['iso_code_2']) {
					$json[strtolower($result['iso_code_2'])] = [
						'total'  => $result['total'],
						'amount' => $this->currency->format($result['amount'], $this->config->get('config_currency'))
					];
				}
			}
		} else {
			$this->load->model('localisation/country');

			$available = $this->regions();

			$json = ['countries' => [], 'zones' => []];

			foreach ($country_ids as $country_id) {
				$country_info = $this->model_localisation_country->getCountry($country_id);

				if ($country_info) {
					$iso = $country_info['iso_code_2'];

					$json['countries'][] = [
						'iso'  => $iso,
						'name' => html_entity_decode($country_info['name'], ENT_QUOTES, 'UTF-8'),
						'map'  => isset($available[$iso])
					];

					$json['zones'][$iso] = [];
				}
			}

			foreach ($this->model_extension_fcommerce_dashboard_map->getTotalOrdersByZone($country_ids, $address, $range) as $result) {
				if (isset($json['zones'][$result['iso_code_2']])) {
					$json['zones'][$result['iso_code_2']][] = [
						'code'   => (string)$result['code'],
						'name'   => html_entity_decode((string)$result['name'], ENT_QUOTES, 'UTF-8'),
						'total'  => (int)$result['total'],
						'value'  => (float)$result['amount'],
						'amount' => $this->currency->format((float)$result['amount'], $this->config->get('config_currency'))
					];
				}
			}

			// An object, also when empty
			$json['zones'] = (object)$json['zones'];
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Countries that have a region map: ISO code => regions, zones
	 *
	 * @return array<string, array<string, int>>
	 */
	private function regions(): array {
		$file = DIR_EXTENSION . 'fcommerce/admin/view/javascript/map/regions/index.json';

		$index = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];

		return is_array($index) ? $index : [];
	}
}
