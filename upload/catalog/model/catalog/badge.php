<?php
namespace Fcommerce\Catalog\Model\Catalog;
/**
 * Class Badge
 *
 * The small labels on a product: sale, new, free shipping, low stock and more. Set in Design > Storefront.
 *
 * Can be called using $this->load->model('catalog/badge');
 *
 * @package Fcommerce\Catalog\Model\Catalog
 */
class Badge extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Badges
	 *
	 * @param array<string, mixed> $product a record from getProduct() or getProducts()
	 *
	 * @return array<int, array{code: string, text: string}>
	 */
	public function getBadges(array $product): array {
		$this->load->language('product/badge', 'badge');

		$text = fn (string $key): string => (string)$this->language->get('badge_text_' . $key);

		$badges = [];
		$shown = $this->customer->isLogged() || !$this->config->get('config_customer_price');
		$price = (float)($product['price_value'] ?? 0);
		$special = (float)($product['special_value'] ?? 0);
		$quantity = (int)($product['quantity'] ?? 0);
		$sold_out = isset($product['quantity']) && $quantity <= 0 && (int)($product['subtract'] ?? 1);

		if ($sold_out && $this->config->get('storefront_badge_sold_out')) {
			$badges[] = ['code' => 'sold-out', 'text' => $text('sold_out')];
		}

		if ($shown && $special > 0 && $special < $price && $this->config->get('storefront_badge_sale')) {
			$badges[] = ['code' => 'sale', 'text' => '-' . max(1, (int)round(($price - $special) / $price * 100)) . '%'];
		}

		$days = (int)$this->config->get('storefront_badge_new');

		if ($days && !empty($product['date_added']) && strtotime((string)$product['date_added']) > strtotime('-' . $days . ' days')) {
			$badges[] = ['code' => 'new', 'text' => $text('new')];
		}

		$low = (int)$this->config->get('storefront_badge_low');

		if ($low && !$sold_out && $quantity > 0 && $quantity <= $low) {
			$badges[] = ['code' => 'low', 'text' => sprintf($text('low'), $quantity)];
		}

		if ($shown && !$sold_out && !empty($product['shipping'])) {
			$net = $special > 0 ? $special : $price;
			$gross = (float)$this->tax->calculate($net, (int)($product['tax_class_id'] ?? 0), $this->config->get('config_tax'));

			if ($this->config->get('storefront_badge_free')) {
				$this->load->model('checkout/free_shipping');

				if ($this->model_checkout_free_shipping->isFree($net, $gross, (float)$this->weight->convert((float)($product['weight'] ?? 0), (int)($product['weight_class_id'] ?? 0), (int)$this->config->get('config_weight_class_id')))) {
					$badges[] = ['code' => 'free-shipping', 'text' => $text('free_shipping')];
				}
			}

			$cod = $this->config->get('storefront_badge_cod');

			if ($cod !== null && $cod !== '' && $gross >= (float)$cod) {
				$badges[] = ['code' => 'free-cod', 'text' => $text('free_cod')];
			}
		}

		return $badges;
	}

	/**
	 * Badges of the shipping and payment rules, for the product page or the cart. Set in Extensions > Shipping and Payments.
	 *
	 * @param array<string, mixed>                     $product a record from getProduct(), or empty for the cart
	 * @param array<int, array{code: string, text: string}> $badges  the badges to add them to
	 *
	 * @return array<int, array<string, string>>
	 */
	public function getRuleBadges(array $product = [], array $badges = []): array {
		if (!$this->customer->isLogged() && $this->config->get('config_customer_price')) {
			return $badges;
		}

		if (isset($product['quantity']) && (int)$product['quantity'] <= 0 && (int)($product['subtract'] ?? 1)) {
			return $badges;
		}

		$rules = $this->load->library('checkout/rule', $this->registry);

		foreach (['shipping' => 'free-shipping', 'payment' => 'free-cod'] as $type => $code) {
			$found = $rules->badges($type, $product);

			// The rule's own text takes the place of the general one
			if ($found) {
				$badges = array_merge(array_filter($badges, fn (array $badge): bool => $badge['code'] != $code), $found);
			}
		}

		return array_values($badges);
	}
}
