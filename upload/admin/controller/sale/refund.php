<?php
namespace Fcommerce\Admin\Controller\Sale;

use Fcommerce\System\Library\OrderRecords;

/** Record payments already returned by the merchant. */
class Refund extends \Fcommerce\System\Engine\Controller {
	public function index(int $order_id = 0): string {
		if (!$order_id || !$this->user->hasPermission('access', 'sale/refund') || !$this->user->hasPermission('access', 'sale/order')) {
			return '';
		}

		$this->load->language('sale/refund');
		$this->load->model('sale/order');
		$order = $this->model_sale_order->getOrder($order_id);

		if (!$order) {
			return '';
		}

		$data['edit'] = $this->user->hasPermission('modify', 'sale/refund');
		$data['action'] = $this->url->link('sale/refund.save', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $order_id);
		$data['products'] = $this->model_sale_order->getProducts($order_id);
		$records = new OrderRecords($this->registry);
		$data['records'] = $records->records($order_id, 'refund');
		$data['currency'] = $order['currency_code'];
		$data['balance'] = $records->balance($order, $data['records']);
		$data['remaining'] = $this->currency->format((float)$data['balance'], $order['currency_code'], 1);

		foreach ($data['records'] as &$record) {
			$record['sum'] = $this->currency->format((float)$record['amount'], $order['currency_code'], 1);
			$record['date'] = date($this->language->get('date_format_short'), strtotime($record['date_added']));
		}

		unset($record);

		return $this->load->view('sale/refund', $data);
	}

	public function save(): void {
		$this->load->language('sale/refund');
		$post = $this->request->post;

		foreach ($post as $key => $value) {
			if (is_string($value)) {
				$post[$key] = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
			}
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$json = [];

		try {
			if (!$post || !$this->user->hasPermission('access', 'sale/order') || !$this->user->hasPermission('access', 'sale/refund') || !$this->user->hasPermission('modify', 'sale/refund')) {
				throw new \InvalidArgumentException();
			}

			$records = new OrderRecords($this->registry);

			if (!empty($post['remove'])) {
				$records->undoRefund($order_id, (int)$post['id']);
			} else {
				$records->refund($order_id, ['user_id' => $this->user->getId()] + array_intersect_key($post, array_flip(['amount', 'method', 'reason', 'reference', 'lines', 'restock'])));
			}
		} catch (\Throwable $e) {
			$json['error'] = $this->language->get('error_refund');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
