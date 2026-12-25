<?php
namespace Fcommerce\Admin\Controller\Setting;

use Fcommerce\System\Library\Feature as Library;

/**
 * Class Feature
 *
 * System > Features: everything the shop can do, with a switch
 *
 * @package Fcommerce\Admin\Controller\Setting
 */
class Feature extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('setting/feature');

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('setting/feature', $token)]
		];

		$this->load->model('setting/store');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());

		if (!in_array($store_id, array_map('intval', array_column($data['stores'], 'store_id')), true)) {
			$store_id = 0;
		}

		$data['store_id'] = $store_id;
		$data['code'] = (string)($this->request->get['code'] ?? '');
		$data['groups'] = [];

		$features = $this->feature->all($store_id);
		$main = $store_id ? $this->feature->all() : [];

		foreach ($features as $code => $feature) {
			$texts = $this->feature->texts($code);

			$page = explode('#', $feature['page'] ?? '');

			$data['groups'][$feature['group']][] = [
				'code'     => $code,
				'name'     => $texts['name'],
				'help'     => $texts['help'],
				'on'       => $feature['on'],
				'own'      => $feature['own'],
				'main'     => $main ? sprintf($this->language->get('text_main'), $this->language->get($main[$code]['on'] ? 'text_on' : 'text_off')) : '',
				'places'   => array_map(fn (string $place): array => ['code' => $place, 'name' => $this->place($place, $texts), 'on' => !in_array($place, $feature['hide'], true)], $feature['places'] ?? []),
				'missing'  => $feature['missing'] ? sprintf($this->language->get('text_missing'), $this->feature->texts($feature['missing'][0])['name']) : '',
				'empty'    => $feature['empty'] && $feature['on'],
				'settings' => $page[0] && $this->allowed($page[0]) ? $this->url->link($page[0], $token) . (isset($page[1]) ? '#' . $page[1] : '') : ''
			];
		}

		$order = array_flip(Library::GROUPS);

		uksort($data['groups'], static fn (string $a, string $b): int => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));

		$data['groups'] = array_map(fn (string $group, array $rows): array => [
			'code'     => $group,
			'name'     => $this->language->get('group_' . $group),
			'help'     => $group == 'eu' ? $this->language->get('help_group_eu') : '',
			'features' => $rows
		], array_keys($data['groups']), $data['groups']);

		$data['modify'] = $this->user->hasPermission('modify', 'setting/feature');
		$data['save'] = $this->url->link('setting/feature.save', $token . '&store_id=' . $store_id, true);
		$data['save_group'] = $this->url->link('setting/feature.group', $token . '&store_id=' . $store_id, true);
		$data['store_url'] = $this->url->link('setting/feature', $token . '&store_id=', true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('setting/feature', $data));
	}

	/**
	 * Save
	 *
	 * One switch, or the places of a feature
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('setting/feature');

		$json = [];

		$store_id = $this->store();
		$code = (string)($this->request->post['code'] ?? '');
		$features = $this->feature->all($store_id);

		if (!$this->user->hasPermission('modify', 'setting/feature')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!isset($features[$code])) {
			$json['error'] = $this->language->get('error_feature');
		}

		if (!$json) {
			// on, off, or main for a store that does what the main store does
			$value = (string)($this->request->post['value'] ?? '');

			if ($value !== '') {
				$this->feature->save($code, $value === 'main' ? null : $value === 'on', $store_id);
			}

			if ($value !== 'main' && isset($this->request->post['hide'])) {
				$this->feature->saveHidden($code, array_map('strval', array_filter((array)$this->request->post['hide'], 'is_scalar')), $store_id);
			}

			$this->feature->changed();

			$json['success'] = sprintf($this->language->get('text_success'), $this->feature->texts($code)['name']);
			$json['on'] = $this->feature->all($store_id)[$code]['on'];
			$json['reload'] = $value === 'main' || $this->dependent($code);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Group
	 *
	 * All switches of a group at once
	 *
	 * @return void
	 */
	public function group(): void {
		$this->load->language('setting/feature');

		$json = [];

		$store_id = $this->store();
		$group = (string)($this->request->post['group'] ?? '');
		$on = ($this->request->post['value'] ?? '') === 'on';

		if (!$this->user->hasPermission('modify', 'setting/feature')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!in_array($group, Library::GROUPS, true)) {
			$json['error'] = $this->language->get('error_feature');
		}

		if (!$json) {
			foreach ($this->feature->all($store_id) as $code => $feature) {
				if ($feature['group'] == $group && $feature['on'] != $on) {
					$this->feature->save($code, $on, $store_id);
				}
			}

			$this->feature->changed();

			$json['success'] = sprintf($this->language->get('text_all_success'), $this->language->get('group_' . $group), $this->language->get($on ? 'text_on' : 'text_off'));
			$json['reload'] = true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @param string                $place
	 * @param array<string, string> $texts
	 *
	 * @return string
	 */
	private function place(string $place, array $texts): string {
		$name = $texts['place_' . $place] ?? $this->language->get('place_' . $place);

		return $name === 'place_' . $place ? $place : $name;
	}

	/**
	 * Whether somebody who may open a page would find it, also while its feature is off
	 *
	 * @param string $route
	 *
	 * @return bool
	 */
	private function allowed(string $route): bool {
		return !$this->feature->blocks($route) && $this->user->hasPermission('access', $route);
	}

	/**
	 * @return int the store in the address
	 */
	private function store(): int {
		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$this->load->model('setting/store');

		return $store_id && $this->model_setting_store->getStore($store_id) ? $store_id : 0;
	}

	/**
	 * @param string $code
	 *
	 * @return bool whether another feature, or the menu of the admin, changes with this one
	 */
	private function dependent(string $code): bool {
		$feature = $this->feature->get($code);

		if (!empty($feature['admin']) || !empty($feature['page'])) {
			return true;
		}

		return (bool)array_filter($this->feature->all(), static fn (array $other): bool => in_array($code, $other['needs'] ?? [], true));
	}
}
