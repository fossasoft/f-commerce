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
	 * The amounts that bring free shipping, in the shop's own currency
	 *
	 * @return array<int, array{amount: float, tax: bool, weight: float}> whether each amount is with tax, and the heaviest order (0 for any)
	 */
	public function getThresholds(): array {
		if (!$this->config->get('storefront_free_status')) {
			return [];
		}

		if ($this->config->get('storefront_free_source') == 'amount') {
			$amount = $this->config->get('storefront_free_amount');

			return $amount === null || $amount === '' ? [] : [['amount' => (float)$amount, 'tax' => true, 'weight' => (float)$this->config->get('storefront_free_weight')]];
		}

		// Extensions > Shipping > Shipping rules
		$thresholds = $this->load->library('checkout/rule', $this->registry)->freeAmounts();

		// The Free Shipping method compares its amount with the sub-total before tax
		if ($this->config->get('shipping_free_status')) {
			$thresholds[] = ['amount' => (float)$this->config->get('shipping_free_total'), 'tax' => false, 'weight' => (float)$this->config->get('shipping_free_weight')];
		}

		return $thresholds;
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
		foreach ($this->getThresholds() as $threshold) {
			if (($threshold['weight'] <= 0 || round($weight, 3) <= $threshold['weight']) && ($threshold['tax'] ? $gross : $net) >= $threshold['amount']) {
				return true;
			}
		}

		return false;
	}

	/**
	 * How far the cart is from free shipping
	 *
	 * @return array{free: bool, percent: int, left: string, text: string}|array{}
	 */
	public function getProgress(): array {
		if (!$this->config->get('storefront_free_status') || ($this->config->get('config_customer_price') && !$this->customer->isLogged())) {
			return [];
		}

		if ($this->cart->hasProducts() && !$this->cart->hasShipping()) {
			return [];
		}

		$net = (float)$this->cart->getSubTotal();
		$gross = $this->config->get('config_tax') ? (float)$this->cart->getTotal() : $net;
		$weight = round($this->cart->getWeight(), 3);

		// The amount that is nearest. Another amount would not help an order that is too heavy for it.
		$left = null;
		$percent = 0;

		foreach ($this->getThresholds() as $threshold) {
			if ($threshold['weight'] > 0 && $weight > $threshold['weight']) {
				continue;
			}

			$have = $threshold['tax'] ? $gross : $net;
			$missing = max(0, $threshold['amount'] - $have);

			// Shown with tax, as the other prices in the cart
			if (!$threshold['tax'] && $net > 0) {
				$missing *= $gross / $net;
			}

			if ($left === null || $missing < $left) {
				$left = $missing;
				$percent = (int)min(99, floor($have / max(0.01, $threshold['amount']) * 100));
			}
		}

		// A product, a weight or a coupon can make it free too
		if ($this->config->get('storefront_free_source') != 'amount' && $this->load->library('checkout/rule', $this->registry)->isFree('shipping')) {
			$left = 0;
		}

		if ($left === null) {
			return [];
		}

		$this->load->language('product/badge', 'badge');

		$free = $left < 0.005;
		$text = $this->currency->format($left, $this->session->data['currency']);

		return [
			'free'    => $free,
			'percent' => $free ? 100 : $percent,
			'left'    => $text,
			'text'    => $free ? (string)$this->language->get('badge_text_shipping_free') : sprintf((string)$this->language->get('badge_text_shipping_left'), $text)
		];
	}
}
