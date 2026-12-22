<?php
namespace Fcommerce\Catalog\Model\Checkout;
/**
 * Class Free Shipping
 *
 * How much is missing for free shipping. Set in Design > Storefront: from the Free Shipping method, or an own amount.
 *
 * Can be called using $this->load->model('checkout/free_shipping');
 *
 * @package Fcommerce\Catalog\Model\Checkout
 */
class FreeShipping extends \Fcommerce\System\Engine\Model {
	/**
	 * The amount an order needs, in the shop's own currency
	 *
	 * @return array{amount: float, tax: bool, weight: float}|null whether the amount is with tax, and the heaviest order (0 for any); null when there is no free shipping
	 */
	public function getThreshold(): ?array {
		if (!$this->config->get('storefront_free_status')) {
			return null;
		}

		if ($this->config->get('storefront_free_source') == 'amount') {
			$amount = $this->config->get('storefront_free_amount');

			return $amount === null || $amount === '' ? null : ['amount' => (float)$amount, 'tax' => true, 'weight' => (float)$this->config->get('storefront_free_weight')];
		}

		// The Free Shipping method compares its amount with the sub-total before tax
		if ($this->config->get('shipping_free_status')) {
			return ['amount' => (float)$this->config->get('shipping_free_total'), 'tax' => false, 'weight' => (float)$this->config->get('shipping_free_weight')];
		}

		return null;
	}

	/**
	 * Is an amount enough on its own?
	 *
	 * @param float $net   before tax
	 * @param float $gross as shown
	 * @param float $weight in the shop's weight unit
	 *
	 * @return bool
	 */
	public function isFree(float $net, float $gross, float $weight = 0): bool {
		$threshold = $this->getThreshold();

		if ($threshold && $threshold['weight'] > 0 && round($weight, 3) > $threshold['weight']) {
			return false;
		}

		return $threshold && ($threshold['tax'] ? $gross : $net) >= $threshold['amount'];
	}

	/**
	 * How far the cart is from free shipping
	 *
	 * @return array{free: bool, percent: int, left: string, text: string}|array{}
	 */
	public function getProgress(): array {
		$threshold = $this->getThreshold();

		if (!$threshold || ($this->config->get('config_customer_price') && !$this->customer->isLogged())) {
			return [];
		}

		if ($this->cart->hasProducts() && !$this->cart->hasShipping()) {
			return [];
		}

		// Too heavy: another amount would not make it free
		if ($threshold['weight'] > 0 && round($this->cart->getWeight(), 3) > $threshold['weight']) {
			return [];
		}

		$net = (float)$this->cart->getSubTotal();
		$gross = $this->config->get('config_tax') ? (float)$this->cart->getTotal() : $net;
		$have = $threshold['tax'] ? $gross : $net;
		$left = max(0, $threshold['amount'] - $have);

		// Shown with tax, as the other prices in the cart
		if (!$threshold['tax'] && $net > 0) {
			$left *= $gross / $net;
		}

		$this->load->language('product/badge', 'badge');

		$free = $left < 0.005;
		$text = $this->currency->format($left, $this->session->data['currency']);

		return [
			'free'    => $free,
			'percent' => $free ? 100 : (int)min(99, floor($have / max(0.01, $threshold['amount']) * 100)),
			'left'    => $text,
			'text'    => $free ? (string)$this->language->get('badge_text_shipping_free') : sprintf((string)$this->language->get('badge_text_shipping_left'), $text)
		];
	}
}
