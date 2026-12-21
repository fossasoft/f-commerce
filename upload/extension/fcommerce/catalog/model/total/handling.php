<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Total;
/**
 * Class Handling
 *
 * Can be called from $this->load->model('extension/fcommerce/total/handling');
 *
 * @package Fcommerce\Catalog\Model\Extension\Fcommerce\Total
 */
class Handling extends \Fcommerce\System\Engine\Model {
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
		if (($this->cart->getSubTotal() > (float)$this->config->get('total_handling_total')) && ($this->cart->getSubTotal() > 0)) {
			$this->load->language('extension/fcommerce/total/handling');

			$totals[] = [
				'extension'  => 'fcommerce',
				'code'       => 'handling',
				'title'      => $this->language->get('text_handling'),
				'value'      => (float)$this->config->get('total_handling_fee'),
				'sort_order' => (int)$this->config->get('total_handling_sort_order')
			];

			if ($this->config->get('total_handling_tax_class_id')) {
				$tax_rates = $this->tax->getRates((float)$this->config->get('total_handling_fee'), (int)$this->config->get('total_handling_tax_class_id'));

				foreach ($tax_rates as $tax_rate) {
					if (!isset($taxes[$tax_rate['tax_rate_id']])) {
						$taxes[(int)$tax_rate['tax_rate_id']] = (float)$tax_rate['amount'];
					} else {
						$taxes[(int)$tax_rate['tax_rate_id']] += (float)$tax_rate['amount'];
					}
				}
			}

			$total += (float)$this->config->get('total_handling_fee');
		}
	}
}
