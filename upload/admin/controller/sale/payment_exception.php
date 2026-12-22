<?php
namespace Fcommerce\Admin\Controller\Sale;

class PaymentException extends \Fcommerce\System\Engine\Controller {
	public function index(): void {
		$data = $this->load->language('sale/payment_exception');
		$this->document->setTitle($data['heading_title']);
		$this->load->model('sale/payment_exception');
		$this->load->model('setting/extension');

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['home'] = $this->url->link('common/dashboard', $token);
		$data['open'] = $this->url->link('sale/payment_exception', $token);
		$data['reviewed_url'] = $this->url->link('sale/payment_exception', $token . '&reviewed=1');
		$data['action'] = $this->url->link('sale/payment_exception.review', $token);
		$data['can_review'] = $this->user->hasPermission('modify', 'sale/payment_exception') && $this->user->hasPermission('modify', 'sale/order');
		$data['reviewed'] = ($this->request->get['reviewed'] ?? '') === '1';
		$data['success'] = $this->session->data['payment_exception_success'] ?? '';
		$data['error'] = $this->session->data['payment_exception_error'] ?? '';
		unset($this->session->data['payment_exception_success'], $this->session->data['payment_exception_error']);

		$providers = $this->model_sale_payment_exception->getProviders();
		$data['providers'] = $providers;
		$limit = 25;
		$total = $this->model_sale_payment_exception->getTotalExceptions($providers, $data['reviewed']);
		$page = min(max(1, (int)($this->request->get['page'] ?? 1)), max(1, (int)ceil($total / $limit)));
		$data['payments'] = [];
		$links = [];

		foreach ($providers as $code => $name) {
			$extension = $this->model_setting_extension->getExtensionByCode('payment', $code);

			if ($extension && $this->user->hasPermission('access', 'extension/' . $extension['extension'] . '/payment/' . $code)) {
				$links[$code] = true;
			}
		}

		foreach ($this->model_sale_payment_exception->getExceptions($providers, ($page - 1) * $limit, $limit, $data['reviewed']) as $row) {
			$row['name'] = $providers[$row['provider']];
			$row['order_decimals'] = $this->currency->getDecimalPlace((string)$row['order_currency']);
			$row['status_label'] = $data['text_payment_' . $row['payment_status']] ?? $row['payment_status'];
			$row['reason'] = $data['text_reason_' . $row['reason']] ?? $data['text_reviewed'];
			$row['href'] = '';

			if ($row['order_exists'] && $this->user->hasPermission('access', 'sale/order')) {
				$row['href'] = $this->url->link('sale/order.info', $token . '&order_id=' . (int)$row['order_id']);

				if (isset($links[$row['provider']])) {
					$row['href'] .= '&amp;payment_tab=' . rawurlencode($row['provider']) . '#order-tabs';
					$row['payment_tab'] = true;
				}
			}

			$data['payments'][] = $row;
		}

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('sale/payment_exception', $token . ($data['reviewed'] ? '&reviewed=1' : '') . '&page={page}')
		]);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('sale/payment_exception', $data));
	}

	public function review(): void {
		$this->load->language('sale/payment_exception');

		$provider = $this->request->post['provider'] ?? '';
		$reference = $this->request->post['reference'] ?? '';

		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->user->hasPermission('modify', 'sale/payment_exception') || !$this->user->hasPermission('modify', 'sale/order')) {
			$this->session->data['payment_exception_error'] = $this->language->get('error_permission');
		} elseif (!is_string($provider) || !is_string($reference) || $reference === '' || strlen($reference) > 64) {
			$this->session->data['payment_exception_error'] = $this->language->get('error_payment');
		} else {
			$this->load->model('sale/payment_exception');

			if ($this->model_sale_payment_exception->review($provider, $reference, $this->user->getId())) {
				$this->session->data['payment_exception_success'] = $this->language->get('text_review_saved');
			} else {
				$this->session->data['payment_exception_error'] = $this->language->get('error_payment');
			}
		}

		$this->response->redirect($this->url->link('sale/payment_exception', 'user_token=' . $this->session->data['user_token']));
	}
}
