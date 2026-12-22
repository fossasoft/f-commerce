<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Checkout;
/**
 * Class Coupon
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Checkout
 */
class Coupon extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		if ($this->config->get('total_coupon_status')) {
			$this->load->language('extension/fcommerce/checkout/coupon');

			$data['save'] = $this->url->link('extension/fcommerce/checkout/coupon.save', 'language=' . $this->config->get('config_language'), true);
			$data['remove'] = $this->url->link('extension/fcommerce/checkout/coupon.remove', 'language=' . $this->config->get('config_language'), true);
			$data['list'] = $this->url->link('checkout/cart.list', 'language=' . $this->config->get('config_language'), true);

			if (isset($this->session->data['coupon'])) {
				$data['coupon'] = $this->session->data['coupon'];
			} else {
				$data['coupon'] = '';
			}

			return $this->load->view('extension/fcommerce/checkout/coupon', $data);
		}

		return '';
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/fcommerce/checkout/coupon');

		$json = [];

		if (isset($this->request->post['coupon']) && is_string($this->request->post['coupon'])) {
			$coupon = $this->request->post['coupon'];
		} else {
			$coupon = '';
		}

		if (!$this->config->get('total_coupon_status')) {
			$json['error'] = $this->language->get('error_status');
		}

		// Codes cannot be guessed one after the other
		if (!$json && !fc_rate_limit($this->cache, 'coupon.' . fc_get_ip(), 30, 600)) {
			$json['error'] = $this->language->get('error_limit');
		}

		if (!$json) {
			$this->load->model('marketing/coupon');

			if (!$this->model_marketing_coupon->getCoupon($coupon)) {
				$json['error'] = $this->language->get('error_coupon');
			}
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_success');

			$this->session->data['coupon'] = $coupon;

			// Their price can depend on the coupon
			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Remove
	 *
	 * @return void
	 */
	public function remove(): void {
		$this->load->language('extension/fcommerce/checkout/coupon');

		$json = [];

		if (!isset($this->session->data['coupon'])) {
			$json['error'] = $this->language->get('error_remove');
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_remove');

			unset($this->session->data['coupon']);

			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
