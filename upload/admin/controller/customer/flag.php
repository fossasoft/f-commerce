<?php
namespace Fcommerce\Admin\Controller\Customer;

use Fcommerce\System\Library\CustomerFlag as Library;
use Fcommerce\System\Library\SettingForm;

/**
 * Class Flag
 *
 * Customers > Flags: notes about customers that show in their orders
 *
 * @package Fcommerce\Admin\Controller\Customer
 */
class Flag extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('customer/flag');

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['add'] = $this->url->link('customer/flag.form', $token);
		$data['delete'] = $this->url->link('customer/flag.delete', $token);
		$data['list_url'] = $this->url->link('customer/flag.list', $token, true);
		$data['list'] = $this->getList();

		$this->page('customer/flag', $data);
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('customer/flag');

		$this->response->setOutput($this->getList());
	}

	/**
	 * @return string
	 */
	private function getList(): string {
		$this->load->model('customer/flag');

		$token = 'user_token=' . $this->session->data['user_token'];
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 20;
		$search = (string)($this->request->get['search'] ?? '');

		$data['flags'] = [];

		foreach ($this->model_customer_flag->getFlags($search, ($page - 1) * $limit, $limit) as $result) {
			$data['flags'][] = [
				'type_text'  => $this->language->get('text_type_' . $result['type']),
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'edit'       => $this->url->link('customer/flag.form', $token . '&customer_flag_id=' . $result['customer_flag_id'])
			] + $result;
		}

		$total = $this->model_customer_flag->getTotalFlags($search);
		$url = '&search=' . urlencode(html_entity_decode($search, ENT_QUOTES, 'UTF-8'));

		$data['action'] = $this->url->link('customer/flag.list', $token . $url . '&page=' . $page);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('customer/flag.list', $token . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));

		return $this->load->view('customer/flag_list', $data);
	}

	/**
	 * Form
	 *
	 * With an order_id the form starts with that customer
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('customer/flag');
		$this->load->model('customer/flag');

		$token = 'user_token=' . $this->session->data['user_token'];

		$values = $this->model_customer_flag->getFlag((int)($this->request->get['customer_flag_id'] ?? 0));

		$data['customer_flag_id'] = $values['customer_flag_id'] ?? 0;
		$data['text_form'] = $this->language->get($values ? 'text_edit' : 'text_add');
		$data['back'] = $this->url->link('customer/flag', $token);

		if (!$values && !empty($this->request->get['order_id'])) {
			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder((int)$this->request->get['order_id']);

			if ($order_info) {
				$values = ['email' => $order_info['email'], 'telephone' => $order_info['telephone']];

				$data['back'] = $this->url->link('sale/order.info', $token . '&order_id=' . $order_info['order_id']);
			}
		}

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $values, '');
		$data['save'] = $this->url->link('customer/flag.save', $token);

		$this->page('customer/flag_form', $data);
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('customer/flag');

		$json = [];

		if (!$this->user->hasPermission('modify', 'customer/flag')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post);

		if ($values['email'] === '' && Library::phone($values['telephone']) === '') {
			$json['error']['email'] = $this->language->get('error_person');
		}

		if (!$json) {
			$this->load->model('customer/flag');

			$json['customer_flag_id'] = $this->model_customer_flag->setFlag((int)($this->request->post['customer_flag_id'] ?? 0), $values);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('customer/flag');

		$json = [];

		if (!$this->user->hasPermission('modify', 'customer/flag')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('customer/flag');

			foreach ((array)($this->request->post['selected'] ?? []) as $customer_flag_id) {
				$this->model_customer_flag->deleteFlag((int)$customer_flag_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * What an order shows about its customer: flags, and how the other orders went
	 *
	 * @param array<string, mixed> $order_info
	 *
	 * @return string
	 */
	public function order(array $order_info = []): string {
		if (!$order_info || !$this->user->hasPermission('access', 'customer/flag')) {
			return '';
		}

		$this->load->language('customer/flag', 'flag');
		$this->load->model('customer/flag');

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['flags'] = [];

		foreach ((new Library($this->registry))->find($order_info['email'], $order_info['telephone']) as $flag) {
			$data['flags'][] = [
				'type'    => $flag['type'],
				'name'    => $this->language->get('flag_text_type_' . $flag['type']),
				'comment' => nl2br($flag['comment']),
				'no_cod'  => $flag['no_cod'] ? $this->language->get('flag_text_no_cod') : '',
				'edit'    => $this->url->link('customer/flag.form', $token . '&customer_flag_id=' . $flag['customer_flag_id'])
			];
		}

		$history = $this->model_customer_flag->getHistory((int)$order_info['order_id'], $order_info['email'], $order_info['telephone']);

		$data['history'] = $history ? sprintf($this->language->get('flag_text_history'), array_sum(array_column($history, 'total'))) . ' ' . implode(', ', array_map(fn (array $row): string => $row['total'] . ' ' . $row['name'], $history)) : $this->language->get('flag_text_first');
		$data['orders'] = $history ? $this->url->link('sale/order', $token . '&filter_customer=' . urlencode(html_entity_decode($order_info['firstname'] . ' ' . $order_info['lastname'], ENT_QUOTES, 'UTF-8'))) : '';
		$data['add'] = $this->url->link('customer/flag.form', $token . '&order_id=' . $order_info['order_id']);
		$data['text_add'] = $this->language->get('flag_text_add');

		return $this->load->view('customer/flag_order', $data);
	}

	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		return [
			'general' => [
				'type'      => ['type' => 'select', 'options' => array_combine(Library::TYPES, array_map(fn (string $type): string => $this->language->get('text_type_' . $type), Library::TYPES))],
				'email'     => ['type' => 'text'],
				'telephone' => ['type' => 'text'],
				'comment'   => ['type' => 'textarea'],
				'no_cod'    => ['type' => 'switch']
			]
		];
	}

	/**
	 * @param string               $view
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(string $view, array $data): void {
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('customer/flag', $token)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($view, $data));
	}
}
