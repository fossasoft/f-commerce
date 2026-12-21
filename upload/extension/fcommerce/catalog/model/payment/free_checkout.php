<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Payment;
/**
 * Class Free Checkout
 *
 * Can be called from $this->load->model('extension/fcommerce/payment/free_checkout');
 *
 * @package Fcommerce\Catalog\Model\Extension\Fcommerce\Payment
 */
class FreeCheckout extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Methods
	 *
	 * @param array<string, mixed> $address array of data
	 *
	 * @return array<string, mixed>
	 */
	public function getMethods(array $address = []): array {
		$this->load->language('extension/fcommerce/payment/free_checkout');

		// Order Totals
		$totals = [];
		$taxes = $this->cart->getTaxes();
		$total = 0;

		// Cart
		$this->load->model('checkout/cart');

		($this->model_checkout_cart->getTotals)($totals, $taxes, $total);

		$status = ($total <= 0.00) && !$this->cart->hasSubscription();

		$method_data = [];

		if ($status) {
			$option_data['free_checkout'] = [
				'code' => 'free_checkout.free_checkout',
				'name' => $this->language->get('heading_title')
			];

			$method_data = [
				'code'       => 'free_checkout',
				'name'       => $this->language->get('heading_title'),
				'option'     => $option_data,
				'sort_order' => $this->config->get('payment_free_checkout_sort_order')
			];
		}

		return $method_data;
	}
}
