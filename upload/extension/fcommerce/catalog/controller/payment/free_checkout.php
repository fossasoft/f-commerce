<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Payment;
/**
 * Class Free Checkout
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Payment
 */
class FreeCheckout extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('extension/fcommerce/payment/free_checkout');

		$data['language'] = $this->config->get('config_language');

		return $this->load->view('extension/fcommerce/payment/free_checkout', $data);
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->load->language('extension/fcommerce/payment/free_checkout');

		$json = [];

		// Order
		if (isset($this->session->data['order_id'])) {
			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

			if (!$order_info) {
				$json['redirect'] = $this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true);

				unset($this->session->data['order_id']);
			}
		} else {
			$json['error'] = $this->language->get('error_order');
		}

		if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] != 'free_checkout.free_checkout') {
			$json['error'] = $this->language->get('error_payment_method');
		}

		// The total can change after the method was chosen, for example when reward points are removed (CVE-2026-119558)
		if (!empty($order_info) && (float)$order_info['total'] > 0) {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			// Order
			$this->load->model('checkout/order');

			if ($this->model_checkout_order->place((int)$this->session->data['order_id'], (int)$this->config->get('payment_free_checkout_order_status_id'))) {
				$json['redirect'] = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
			} else {
				$this->load->language('checkout/order');

				$this->session->data['error'] = $this->language->get('error_place');

				$json['redirect'] = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'), true);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
