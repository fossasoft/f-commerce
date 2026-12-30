<?php
namespace Fcommerce\Admin\Controller\Sale;

use Fcommerce\System\Library\OrderRecords;
use Fcommerce\System\Library\StockMail;

/** Partial shipments on an order. */
class Shipment extends \Fcommerce\System\Engine\Controller {
	public function index(int $order_id = 0): string {
		if (!$order_id || !$this->user->hasPermission('access', 'sale/shipment') || !$this->user->hasPermission('access', 'sale/order')) {
			return '';
		}

		$this->load->language('sale/shipment');
		$this->load->model('sale/order');
		$this->load->model('localisation/order_status');
		$data['statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$data['couriers'] = $this->couriers();
		$data['settings'] = $this->user->hasPermission('modify', 'setting/setting');
		$data['change_status'] = $this->user->hasPermission('modify', 'sale/order');
		$data['edit'] = $this->user->hasPermission('modify', 'sale/shipment');
		$data['action'] = $this->url->link('sale/shipment.save', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $order_id);
		$data['products'] = $this->model_sale_order->getProducts($order_id);
		$records = new OrderRecords($this->registry);
		$data['records'] = $records->records($order_id, 'shipment');

		return $this->load->view('sale/shipment', $data);
	}

	private function couriers(): string {
		return $this->config->has('courier_patterns') ? $this->config->get('courier_patterns') : "DHL|https://www.dhl.com/global-en/home/tracking.html?tracking-id={tracking}\nUPS|https://www.ups.com/track?tracknum={tracking}";
	}

	public function save(): void {
		$this->load->language('sale/shipment');
		$post = $this->request->post;

		foreach ($post as $key => $value) {
			if (is_string($value)) {
				$post[$key] = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
			}
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$id = (int)($post['id'] ?? 0);
		$json = [];
		$stored = false;

		try {
			if (!$post || !$this->user->hasPermission('access', 'sale/order') || !$this->user->hasPermission('access', 'sale/shipment') || !$this->user->hasPermission('modify', 'sale/shipment')) {
				throw new \InvalidArgumentException();
			}

			$records = new OrderRecords($this->registry);

			if (isset($post['patterns'])) {
				if (!$this->user->hasPermission('modify', 'setting/setting')) {
					throw new \InvalidArgumentException();
				}

				$this->load->model('setting/setting');
				$this->model_setting_setting->editSetting('courier', ['courier_patterns' => trim($post['patterns'])]);
			} elseif (!empty($post['remove'])) {
				$records->removeShipment($order_id, $id);
			} else {
				$this->load->model('sale/order');
				$order = $this->model_sale_order->getOrder($order_id);
				$status = (int)($post['order_status_id'] ?? 0);
				$this->load->model('localisation/order_status');

				if (!$order || ($status && (!$this->user->hasPermission('modify', 'sale/order') || !$this->model_localisation_order_status->getOrderStatus($status)))) {
					throw new \InvalidArgumentException();
				}

				foreach (explode("\n", $this->couriers()) as $pattern) {
					[$name, $url] = explode('|', trim($pattern), 2) + [1 => ''];

					if ($name === $post['courier'] && empty($post['tracking_url']) && !empty($post['tracking'])) {
						$post['tracking_url'] = str_replace('{tracking}', rawurlencode($post['tracking']), $url);
					}
				}

				$data = array_intersect_key($post, array_flip(['lines', 'courier', 'tracking', 'tracking_url', 'status', 'date_shipped', 'comment']));
				$data['user_id'] = $this->user->getId();
				$records->shipment($order_id, $data, $id);
				$stored = true;

				if ($status) {
					$this->load->model('setting/store');
					$store = $this->model_setting_store->createStoreInstance((int)$order['store_id'], $order['language_code'], $order['currency_code']);

					try {
						$store->load->model('checkout/order');
						$store->model_checkout_order->addHistory($order_id, $status, '', false);
					} finally {
						$store->session->destroy();
					}
				}

				if (!empty($post['notify'])) {
					$names = array_column($this->model_sale_order->getProducts($order_id), 'name', 'order_product_id');
					$data['products'] = implode("\n", array_map(static fn (int $line, $quantity): string => (int)$quantity . ' × ' . html_entity_decode($names[$line] ?? '', ENT_QUOTES, 'UTF-8'), array_keys(array_filter($data['lines'])), array_filter($data['lines'])));

					unset($data['lines']);

					if (!(new StockMail($this->registry))->send('mail/shipment', $order['email'], ['order_id' => $order_id] + $data, $order)) {
						throw new \RuntimeException();
					}
				}
			}
		} catch (\Throwable $e) {
			$json['error'] = $this->language->get($stored ? 'error_shipment_saved' : 'error_shipment');
			$json['stored'] = $stored;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
