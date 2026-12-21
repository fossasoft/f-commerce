<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Total;
/**
 * Class Shipping
 *
 * Can be called from $this->load->model('extension/fcommerce/total/shipping');
 *
 * @package Fcommerce\Catalog\Model\Extension\Fcommerce\Total
 */
class Shipping extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Total
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param array<int, float>                $taxes
	 * @param float                            $total
	 *
	 * @return void
	 */
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if ($this->cart->hasShipping() && isset($this->session->data['shipping_method'])) {
			$totals[] = [
				'extension'  => 'fcommerce',
				'code'       => 'shipping',
				'title'      => $this->session->data['shipping_method']['name'],
				'value'      => $this->session->data['shipping_method']['cost'],
				'sort_order' => (int)$this->config->get('total_shipping_sort_order')
			];

			if (isset($this->session->data['shipping_method']) && isset($this->session->data['shipping_method']['tax_class_id'])) {
				$tax_rates = $this->tax->getRates($this->session->data['shipping_method']['cost'], $this->session->data['shipping_method']['tax_class_id']);

				foreach ($tax_rates as $tax_rate) {
					if (!isset($taxes[$tax_rate['tax_rate_id']])) {
						$taxes[(int)$tax_rate['tax_rate_id']] = (float)$tax_rate['amount'];
					} else {
						$taxes[(int)$tax_rate['tax_rate_id']] += (float)$tax_rate['amount'];
					}
				}
			}

			$total += $this->session->data['shipping_method']['cost'];
		}
	}
}
