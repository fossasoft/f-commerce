<?php
namespace Fcommerce\Admin\Controller\Sale;
/**
 * Class Withdrawal
 *
 * Sales > Withdrawals: customers who withdraw from an order
 *
 * @package Fcommerce\Admin\Controller\Sale
 */
class Withdrawal extends \Fcommerce\System\Engine\Controller {
	/**
	 * Colour of each status
	 */
	private const COLOURS = ['new' => 'warning', 'accepted' => 'info', 'done' => 'success', 'refused' => 'secondary'];

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('sale/withdrawal');
		$this->load->model('sale/withdrawal');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = $this->breadcrumbs();

		$data['all'] = !empty($this->request->get['all']);
		$data['url_new'] = $this->url->link('sale/withdrawal', $token);
		$data['url_all'] = $this->url->link('sale/withdrawal', $token . '&all=1');

		$status = $data['all'] ? '' : 'new';
		$limit = max(1, (int)$this->config->get('config_pagination_admin'));
		$total = $this->model_sale_withdrawal->getTotalWithdrawals($status);
		$page = min(max(1, (int)($this->request->get['page'] ?? 1)), max(1, (int)ceil($total / $limit)));

		$data['withdrawals'] = [];

		foreach ($this->model_sale_withdrawal->getWithdrawals($status, ($page - 1) * $limit, $limit) as $result) {
			$data['withdrawals'][] = [
				'date_added'  => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'status_text' => $this->language->get('text_status_' . $result['status']),
				'colour'      => self::COLOURS[$result['status']] ?? 'secondary',
				'order'       => $this->orderLink((int)$result['order_id']),
				'href'        => $this->url->link('sale/withdrawal.info', $token . '&withdrawal_id=' . $result['withdrawal_id'])
			] + $result;
		}

		$data['active'] = (bool)$this->config->get('config_withdrawal_status');
		$data['setting'] = $this->user->hasPermission('access', 'setting/setting') ? $this->url->link('setting/setting', $token) : '';

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('sale/withdrawal', $token . ($data['all'] ? '&all=1' : '') . '&page={page}')
		]);

		$data['results'] = $total ? sprintf($this->language->get('text_pagination'), ($page - 1) * $limit + 1, min($page * $limit, $total), $total, ceil($total / $limit)) : '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('sale/withdrawal', $data));
	}

	/**
	 * One statement
	 *
	 * @return \Fcommerce\System\Engine\Action|null
	 */
	public function info(): ?\Fcommerce\System\Engine\Action {
		$this->load->language('sale/withdrawal');
		$this->load->model('sale/withdrawal');

		$withdrawal_info = $this->model_sale_withdrawal->getWithdrawal((int)($this->request->get['withdrawal_id'] ?? 0));

		if (!$withdrawal_info) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['heading_title'] = sprintf($this->language->get('text_withdrawal'), $withdrawal_info['withdrawal_id']);

		$this->document->setTitle($data['heading_title']);

		$data['breadcrumbs'] = $this->breadcrumbs();
		$data['breadcrumbs'][] = [
			'text' => $data['heading_title'],
			'href' => $this->url->link('sale/withdrawal.info', $token . '&withdrawal_id=' . $withdrawal_info['withdrawal_id'])
		];

		$data['back'] = $this->url->link('sale/withdrawal', $token . ($withdrawal_info['status'] == 'new' ? '' : '&all=1'));
		$data['save'] = $this->url->link('sale/withdrawal.save', $token . '&withdrawal_id=' . $withdrawal_info['withdrawal_id']);
		$data['can_save'] = $this->user->hasPermission('modify', 'sale/withdrawal');

		$format = $this->language->get('date_format_short');
		$added = strtotime($withdrawal_info['date_added']);

		$data['date_added'] = date($this->language->get('datetime_format'), $added);
		$data['date_refund'] = $withdrawal_info['status'] == 'new' || $withdrawal_info['status'] == 'accepted' ? date($format, strtotime('+14 days', $added)) : '';
		$data['text_mail'] = $withdrawal_info['date_mailed'] ? sprintf($this->language->get('text_mailed'), date($this->language->get('datetime_format'), strtotime($withdrawal_info['date_mailed']))) : $this->language->get('text_not_mailed');

		// The order, and if the statement came in time
		$data['order'] = [];

		$this->load->model('sale/order');

		$order_info = $withdrawal_info['order_id'] ? $this->model_sale_order->getOrder((int)$withdrawal_info['order_id']) : [];

		if ($order_info) {
			$complete = $this->model_sale_withdrawal->getDateComplete((int)$order_info['order_id']);
			$days = max(1, (int)($this->config->get('config_withdrawal_days') ?: 14));

			if ($complete === '') {
				$data['text_time_result'] = $this->language->get('text_time_open');
			} else {
				$passed = (int)(new \DateTime(date('Y-m-d', strtotime($complete))))->diff(new \DateTime(date('Y-m-d', $added)))->format('%r%a');

				$data['text_time_result'] = $passed > 0 ? sprintf($this->language->get($passed > $days ? 'text_time_late' : 'text_time_ok'), date($format, strtotime($complete)), $passed, $days) : sprintf($this->language->get('text_time_before'), date($format, strtotime($complete)));
			}

			// What was downloaded with consent cannot be given back
			$consent = (new \Fcommerce\System\Library\Legal($this->registry))->getOrder((int)$order_info['order_id'])['download'] ?? [];

			$data['text_download'] = $consent ? sprintf($this->language->get('text_download_consent'), date($this->language->get('datetime_format'), strtotime($consent['date_added']))) : '';

			$data['order'] = [
				'href'       => $this->orderLink((int)$order_info['order_id']),
				'date_added' => date($format, strtotime($order_info['date_added'])),
				'customer'   => trim($order_info['firstname'] . ' ' . $order_info['lastname']),
				'total'      => $this->currency->format((float)$order_info['total'], $order_info['currency_code'], (float)$order_info['currency_value'])
			] + $order_info;
		}

		$data['statuses'] = [];

		foreach (\Fcommerce\Admin\Model\Sale\Withdrawal::STATUSES as $status) {
			$data['statuses'][] = ['code' => $status, 'name' => $this->language->get('text_status_' . $status)];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('sale/withdrawal_info', $data + $withdrawal_info));

		return null;
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('sale/withdrawal');
		$this->load->model('sale/withdrawal');

		$json = [];

		if (!$this->user->hasPermission('modify', 'sale/withdrawal')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$withdrawal_info = $this->model_sale_withdrawal->getWithdrawal((int)($this->request->get['withdrawal_id'] ?? 0));

		if (!$json && !$withdrawal_info) {
			$json['error']['warning'] = $this->language->get('error_withdrawal');
		}

		$post = [];

		foreach (['order_id', 'status', 'comment', 'notify'] as $key) {
			$post[$key] = isset($this->request->post[$key]) && is_string($this->request->post[$key]) ? trim($this->request->post[$key]) : '';
		}

		if (!$json) {
			if (!in_array($post['status'], \Fcommerce\Admin\Model\Sale\Withdrawal::STATUSES, true)) {
				$json['error']['status'] = $this->language->get('error_status');
			}

			if (fc_strlen($post['comment']) > 5000) {
				$json['error']['comment'] = $this->language->get('error_comment');
			}

			$this->load->model('sale/order');

			if ((int)$post['order_id'] && (int)$post['order_id'] != (int)$withdrawal_info['order_id'] && !$this->model_sale_order->getOrder((int)$post['order_id'])) {
				$json['error']['order_id'] = $this->language->get('error_order');
			}
		}

		if (!$json) {
			$this->model_sale_withdrawal->editWithdrawal((int)$withdrawal_info['withdrawal_id'], $post);

			$json['success'] = $this->language->get('text_success');

			if ($post['notify']) {
				$sent = $this->load->controller('mail/withdrawal', (int)$withdrawal_info['withdrawal_id']);

				if ($sent === true) {
					$json['success'] = sprintf($this->language->get('text_success_mail'), $withdrawal_info['email']);
				} else {
					unset($json['success']);

					$json['error']['warning'] = $this->language->get('error_mail');
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * On the page of an order: the withdrawals from it
	 *
	 * @param int $order_id
	 *
	 * @return string
	 */
	public function order(int $order_id = 0): string {
		if (!$order_id || !$this->user->hasPermission('access', 'sale/withdrawal')) {
			return '';
		}

		$this->load->language('sale/withdrawal', 'withdrawal');
		$this->load->model('sale/withdrawal');

		$data['withdrawals'] = [];

		foreach ($this->model_sale_withdrawal->getWithdrawalsByOrderId($order_id) as $result) {
			$data['withdrawals'][] = [
				'text' => sprintf($this->language->get($result['products'] ? 'withdrawal_text_order_some' : 'withdrawal_text_order_all'), date($this->language->get('datetime_format'), strtotime($result['date_added'])), $this->language->get('withdrawal_text_status_' . $result['status'])),
				'href' => $this->url->link('sale/withdrawal.info', 'user_token=' . $this->session->data['user_token'] . '&withdrawal_id=' . $result['withdrawal_id'])
			] + $result;
		}

		$data['button_view'] = $this->language->get('withdrawal_button_open');

		return $data['withdrawals'] ? $this->load->view('sale/withdrawal_order', $data) : '';
	}

	/**
	 * @return array<int, array{text: string, href: string}>
	 */
	private function breadcrumbs(): array {
		$token = 'user_token=' . $this->session->data['user_token'];

		return [
			[
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/dashboard', $token)
			],
			[
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link('sale/withdrawal', $token)
			]
		];
	}

	/**
	 * @param int $order_id
	 *
	 * @return string empty when this person cannot open orders
	 */
	private function orderLink(int $order_id): string {
		return $order_id && $this->user->hasPermission('access', 'sale/order') ? $this->url->link('sale/order.info', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $order_id) : '';
	}
}
