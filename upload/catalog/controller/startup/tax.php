<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Tax
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Tax extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->registry->set('tax', new \Fcommerce\System\Library\Cart\Tax($this->registry));

		if (isset($this->session->data['shipping_address'])) {
			$this->tax->setShippingAddress((int)$this->session->data['shipping_address']['country_id'], (int)$this->session->data['shipping_address']['zone_id'], (string)($this->session->data['shipping_address']['postcode'] ?? ''));
		} elseif ($this->config->get('config_tax_default') == 'shipping') {
			$this->tax->setShippingAddress((int)$this->config->get('config_country_id'), (int)$this->config->get('config_zone_id'));
		}

		if (isset($this->session->data['payment_address'])) {
			$this->tax->setPaymentAddress((int)$this->session->data['payment_address']['country_id'], (int)$this->session->data['payment_address']['zone_id'], (string)($this->session->data['payment_address']['postcode'] ?? ''));
		} elseif ($this->config->get('config_tax_default') == 'payment') {
			$this->tax->setPaymentAddress((int)$this->config->get('config_country_id'), (int)$this->config->get('config_zone_id'));
		}

		$this->tax->setStoreAddress((int)$this->config->get('config_country_id'), (int)$this->config->get('config_zone_id'));

		// Invoice to a business in another EU country: no tax when the goods go to another EU country too
		if (!empty($this->session->data['business']['exempt'])) {
			$address = $this->session->data['shipping_address'] ?? $this->session->data['payment_address'] ?? [];

			$this->tax->setExempt($address && (int)$address['country_id'] != (int)$this->config->get('config_country_id') && \Fcommerce\System\Library\Vat::isEu((string)($address['iso_code_2'] ?? '')));
		}
	}
}
