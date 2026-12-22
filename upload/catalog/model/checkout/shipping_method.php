<?php
namespace Fcommerce\Catalog\Model\Checkout;
/**
 * Class Shipping Method
 *
 * Can be called using $this->load->model('checkout/shipping_method');
 *
 * @package Fcommerce\Catalog\Model\Checkout
 */
class ShippingMethod extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Methods
	 *
	 * @param array<string, mixed> $shipping_address array of data
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function getMethods(array $shipping_address): array {
		$method_data = [];

		// Extension
		$this->load->model('setting/extension');

		$results = $this->model_setting_extension->getExtensionsByType('shipping');

		foreach ($results as $result) {
			if ($this->config->get('shipping_' . $result['code'] . '_status')) {
				$this->load->model('extension/' . $result['extension'] . '/shipping/' . $result['code']);

				$key = 'model_extension_' . $result['extension'] . '_shipping_' . $result['code'];

				if (isset($this->{$key}->getQuote)) {
					$quote = $this->{$key}->getQuote($shipping_address);

					if ($quote) {
						$method_data[$result['code']] = $quote;
					}
				}
			}
		}

		$sort_order = [];

		foreach ($method_data as $key => $value) {
			$sort_order[$key] = $value['sort_order'];
		}

		array_multisort($sort_order, SORT_ASC, $method_data);

		$rules = $this->load->library('checkout/rule', $this->registry);

		return $rules->applyShipping($method_data, $shipping_address);
	}
}
