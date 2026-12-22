<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Total;
/**
 * Adds the cash-on-delivery fee and any payment-rule amount to the order.
 */
class PaymentFee extends \Fcommerce\System\Engine\Model {
	/**
	 * @param array<int, array<string, mixed>> $totals
	 * @param array<int, float>                $taxes
	 */
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		$rules = $this->load->library('checkout/rule', $this->registry);
		$fee = (float)$rules->paymentFee();

		if ($fee <= 0) {
			return;
		}

		$this->load->language('extension/fcommerce/total/payment_fee');

		$method = explode('.', (string)($this->session->data['payment_method']['code'] ?? ''))[0];
		$title = $method === 'cod' ? $this->language->get('text_cod_fee') : $this->language->get('text_payment_fee');

		$totals[] = [
			'extension'  => 'fcommerce',
			'code'       => 'payment_fee',
			'title'      => $title,
			'value'      => $fee,
			'sort_order' => (int)$this->config->get('total_payment_fee_sort_order')
		];

		$total += $fee;
	}
}
