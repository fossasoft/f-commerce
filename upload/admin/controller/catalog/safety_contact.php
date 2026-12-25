<?php
namespace Fcommerce\Admin\Controller\Catalog;
/**
 * Class Safety Contact
 *
 * Catalog > Safety Contacts: the makers of products and the responsible persons in the EU
 *
 * @package Fcommerce\Admin\Controller\Catalog
 */
class SafetyContact extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('catalog/safety_contact');

		$this->document->setTitle($this->language->get('heading_title'));

		$data = $this->frame($this->query());

		$data['add'] = $this->link('.form', $this->query());
		$data['delete'] = $this->link('.delete');

		$data['list'] = $this->getList();

		$this->response->setOutput($this->load->view('catalog/safety_contact', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('catalog/safety_contact');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$sort = ($this->request->get['sort'] ?? '') == 'country' ? 'country' : 'name';
		$order = ($this->request->get['order'] ?? '') == 'DESC' ? 'DESC' : 'ASC';
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin');

		$data['action'] = $this->link('.list', $this->query());

		$this->load->model('catalog/safety_contact');

		$results = $this->model_catalog_safety_contact->getSafetyContacts([
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $limit,
			'limit' => $limit
		]);

		$uses = $this->model_catalog_safety_contact->getUses(array_column($results, 'safety_contact_id'));

		$data['safety_contacts'] = [];

		foreach ($results as $result) {
			$used = $uses[(int)$result['safety_contact_id']];

			$data['safety_contacts'][] = [
				'eu'   => in_array($result['iso_code_2'], \Fcommerce\System\Library\ProductSafety::COUNTRIES, true),
				'uses' => sprintf($this->language->get('text_uses'), $used['brands'], $used['products']),
				'edit' => $this->link('.form', '&safety_contact_id=' . $result['safety_contact_id'] . $this->query())
			] + $result;
		}

		foreach (['name', 'country'] as $column) {
			$data['sort_' . $column] = $this->link('.list', '&sort=' . $column . '&order=' . ($sort == $column && $order == 'ASC' ? 'DESC' : 'ASC'));
		}

		$total = $this->model_catalog_safety_contact->getTotalSafetyContacts();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->link('.list', '&sort=' . $sort . '&order=' . $order . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($total, $page * $limit), $total, ceil($total / $limit));

		$data['sort'] = $sort;
		$data['order'] = $order;

		return $this->load->view('catalog/safety_contact_list', $data);
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('catalog/safety_contact');

		$this->document->setTitle($this->language->get('heading_title'));

		$data = $this->frame($this->query());

		$safety_contact_id = (int)($this->request->get['safety_contact_id'] ?? 0);

		$this->load->model('catalog/safety_contact');

		$data['text_form'] = $safety_contact_id ? $this->language->get('text_edit') : $this->language->get('text_add');

		$data['save'] = $this->link('.save');
		$data['back'] = $this->link('', $this->query());

		$data += ($safety_contact_id ? $this->model_catalog_safety_contact->getSafetyContact($safety_contact_id) : []) + [
			'safety_contact_id' => 0,
			'name'              => '',
			'address'           => '',
			'country_id'        => 0,
			'email'             => '',
			'url'               => ''
		];

		$this->load->model('localisation/country');

		$data['countries'] = $this->model_localisation_country->getCountries();

		$this->response->setOutput($this->load->view('catalog/safety_contact_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('catalog/safety_contact');

		$json = [];

		if (!$this->user->hasPermission('modify', 'catalog/safety_contact')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post_info = array_filter($this->request->post, 'is_scalar') + [
			'safety_contact_id' => 0,
			'name'              => '',
			'address'           => '',
			'country_id'        => 0,
			'email'             => '',
			'url'               => ''
		];

		$this->load->model('catalog/safety_contact');

		foreach ($this->model_catalog_safety_contact->validate($post_info) as $field => $key) {
			$json['error'][$field] = $this->language->get($key);
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			if (!(int)$post_info['safety_contact_id']) {
				$json['safety_contact_id'] = $this->model_catalog_safety_contact->addSafetyContact($post_info);
			} else {
				$this->model_catalog_safety_contact->editSafetyContact((int)$post_info['safety_contact_id'], $post_info);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * One that a brand or a product still names stays
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('catalog/safety_contact');

		$json = [];

		$selected = array_map('intval', array_filter((array)($this->request->post['selected'] ?? []), 'is_scalar'));

		if (!$this->user->hasPermission('modify', 'catalog/safety_contact')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('catalog/safety_contact');

		if (!$json) {
			foreach ($this->model_catalog_safety_contact->getUses($selected) as $safety_contact_id => $uses) {
				if ($uses['brands'] || $uses['products']) {
					$json['error'] = sprintf($this->language->get('error_used'), $this->model_catalog_safety_contact->getSafetyContact($safety_contact_id)['name'] ?? '', $uses['brands'], $uses['products']);
				}
			}
		}

		if (!$json) {
			foreach ($selected as $safety_contact_id) {
				$this->model_catalog_safety_contact->deleteSafetyContact($safety_contact_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * What the page and the form have in common
	 *
	 * @param string $url
	 *
	 * @return array<string, mixed>
	 */
	private function frame(string $url): array {
		return [
			'breadcrumbs' => [
				['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])],
				['text' => $this->language->get('heading_title'), 'href' => $this->link('', $url)]
			],
			'header'      => $this->load->controller('common/header'),
			'column_left' => $this->load->controller('common/column_left'),
			'footer'      => $this->load->controller('common/footer')
		];
	}

	/**
	 * Sorting and page of the list, to come back to
	 *
	 * @return string
	 */
	private function query(): string {
		$url = '';

		foreach (['sort', 'order', 'page'] as $key) {
			if (isset($this->request->get[$key]) && is_string($this->request->get[$key])) {
				$url .= '&' . $key . '=' . urlencode($this->request->get[$key]);
			}
		}

		return $url;
	}

	/**
	 * @param string $method
	 * @param string $url
	 *
	 * @return string
	 */
	private function link(string $method = '', string $url = ''): string {
		return $this->url->link('catalog/safety_contact' . $method, 'user_token=' . $this->session->data['user_token'] . $url);
	}
}
