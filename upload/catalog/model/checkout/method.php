<?php
namespace Fcommerce\Catalog\Model\Checkout;
/**
 * Class Method
 *
 * What the checkout shows next to each delivery and payment method: the picture and the text of Design > Storefront, and what a
 * payment costs. Only for the page. The session and the order keep the methods as they were.
 *
 * Can be called using $this->load->model('checkout/method');
 *
 * @package Fcommerce\Catalog\Model\Checkout
 */
class Method extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Shipping
	 *
	 * @param array<string, array<string, mixed>> $methods of model/checkout/shipping_method
	 *
	 * @return array<string, array<string, mixed>> with image and help in each quote
	 */
	public function getShipping(array $methods): array {
		foreach ($methods as $code => $method) {
			foreach ((array)($method['quote'] ?? []) as $key => $quote) {
				$methods[$code]['quote'][$key] = $this->look('shipping', (string)$code) + $quote + ['image' => '', 'help' => ''];
			}
		}

		return $methods;
	}

	/**
	 * Get Payment
	 *
	 * @param array<string, array<string, mixed>> $methods of model/checkout/payment_method
	 *
	 * @return array<string, array<string, mixed>> with image, help, instruction, cost and text in each option
	 */
	public function getPayment(array $methods): array {
		$rule = $this->load->library('checkout/rule', $this->registry);

		foreach ($methods as $code => $method) {
			foreach ((array)($method['option'] ?? []) as $key => $option) {
				$cost = $rule->paymentFee((string)$code);

				$methods[$code]['option'][$key] = $this->look('payment', (string)$code) + [
					// Where to send the money, for a page that shows it next to the method
					'instruction' => $code == 'bank_transfer' ? nl2br(trim((string)$this->config->get('payment_bank_transfer_bank_' . $this->config->get('config_language_id')))) : '',
					'cost'        => $cost,
					'text'        => $this->currency->format($cost, $this->session->data['currency'])
				] + $option + ['image' => '', 'help' => ''];
			}
		}

		return $methods;
	}

	/**
	 * @param string $type shipping or payment
	 * @param string $code of the extension
	 *
	 * @return array<string, string> image and help, when the admin has set them. Otherwise an extension can have its own.
	 */
	private function look(string $type, string $code): array {
		$prefix = 'storefront_method_' . $type . '_' . $code;

		$image = (string)$this->config->get($prefix . '_image');

		if ($image !== '') {
			$this->load->model('tool/image');

			$image = $this->model_tool_image->resize($image, 112, 112);
		}

		return array_filter([
			'image' => $image,
			'help'  => (string)(((array)$this->config->get($prefix . '_text'))[(int)$this->config->get('config_language_id')] ?? '')
		], static fn (string $value): bool => $value !== '');
	}
}
