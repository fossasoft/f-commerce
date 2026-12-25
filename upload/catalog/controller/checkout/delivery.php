<?php
namespace Fcommerce\Catalog\Controller\Checkout;
/**
 * Class Delivery
 *
 * Where the shop delivers and how somebody can pay, for the cart and the start of the checkout
 *
 * Can be loaded using $this->load->controller('checkout/delivery', 'cart');
 *
 * @package Fcommerce\Catalog\Controller\Checkout
 */
class Delivery extends \Fcommerce\System\Engine\Controller {
	/**
	 * More countries than this are behind a click
	 */
	private const LIMIT = 12;

	/**
	 * Index
	 *
	 * @param string $place cart or checkout
	 *
	 * @return string empty when it is switched off or there is nothing to say
	 */
	public function index(string $place = 'cart'): string {
		if (!$this->feature->on('delivery_info', $place) || !$this->cart->hasProducts()) {
			return '';
		}

		$data = $this->load->texts('checkout/legal');

		$text = (new \Fcommerce\System\Library\Legal($this->registry))->text('legal_delivery_text', (int)$this->config->get('config_store_id'), (int)$this->config->get('config_language_id'));

		$data['text'] = nl2br($text, false);
		$data['countries'] = '';
		$data['more'] = '';
		$data['payments'] = '';

		if ($text === '') {
			$this->load->model('checkout/delivery');

			if ($this->cart->hasShipping()) {
				$countries = $this->model_checkout_delivery->getCountries();

				if ($countries) {
					$data['countries'] = sprintf($data['text_delivery_to'], implode(', ', $countries));

					if (count($countries) > self::LIMIT) {
						$data['more'] = sprintf($data['text_delivery_count'], count($countries));
					}
				}
			}

			$payments = $this->model_checkout_delivery->getPayments();

			if ($payments) {
				$data['payments'] = sprintf($data['text_delivery_pay'], implode(', ', $payments));
			}
		}

		return $data['text'] !== '' || $data['countries'] !== '' || $data['payments'] !== '' ? $this->load->view('checkout/delivery', $data) : '';
	}
}
