<?php
namespace Fcommerce\Catalog\Controller\Checkout;

use Fcommerce\System\Library\Business as Library;
use Fcommerce\System\Library\Vat;

/**
 * Class Business
 *
 * Receipt or invoice, and the business details for an invoice
 *
 * Can be loaded using $this->load->controller('checkout/business');
 *
 * @package Fcommerce\Catalog\Controller\Checkout
 */
class Business extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		if (!$this->config->get('business_status')) {
			return '';
		}

		$this->load->language('checkout/business');

		$data = $this->session->data['business'] ?? [];

		$data['invoice'] = !empty($data['invoice']);

		// What the customer gave last time
		if (empty($data['company']) && $this->customer->isLogged()) {
			$data = array_merge($data, array_intersect_key((new Library($this->registry))->getCustomer((int)$this->customer->getId()), array_flip(Library::FIELDS)));
		}

		$data['fields'] = [];

		foreach (Library::FIELDS as $field) {
			$mode = in_array($field, ['company', 'vat_id']) ? 2 : (int)$this->config->get('business_' . $field);

			if ($mode) {
				$data['fields'][] = ['name' => $field, 'id' => str_replace('_', '-', $field), 'label' => $this->language->get('entry_' . $field), 'value' => $data[$field] ?? '', 'required' => $mode == 2];
			}
		}

		// The number first: it can fill in the rest
		usort($data['fields'], fn (array $a, array $b): int => (int)($b['name'] == 'vat_id') <=> (int)($a['name'] == 'vat_id'));

		$data['lookup'] = $this->config->get('business_vies') ? $this->url->link('checkout/business.lookup', 'language=' . $this->config->get('config_language')) : '';
		$data['save'] = $this->url->link('checkout/business.save', 'language=' . $this->config->get('config_language'));
		$data['confirm'] = $this->url->link('checkout/confirm.confirm', 'language=' . $this->config->get('config_language'));

		return $this->load->view('checkout/business', $data);
	}

	/**
	 * Lookup
	 *
	 * The name and address of a VAT number
	 *
	 * @return void
	 */
	public function lookup(): void {
		$this->load->language('checkout/business');

		$json = [];

		$vat = $this->read('vat_id');

		if (!$this->config->get('business_status') || !$this->config->get('business_vies') || !$this->cart->hasProducts()) {
			$json['error'] = $this->language->get('error_lookup');
		} elseif (!Vat::check($vat['country'], $vat['number'])) {
			$json['error'] = $this->language->get('error_vat_id');
		} else {
			$result = $this->ask($vat['country'], $vat['number']);

			if ($result === null) {
				$json['error'] = $this->language->get('error_lookup');
			} elseif (!$result['valid']) {
				$json['error'] = $this->language->get('error_unknown');
			} else {
				$json = ['success' => $this->language->get('text_found'), 'company' => $result['name'], 'address' => $result['address']];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('checkout/business');

		$json = [];
		$before = !empty($this->session->data['business']['exempt']);

		if (!$this->config->get('business_status') || empty($this->request->post['invoice'])) {
			unset($this->session->data['business']);
		} else {
			$data = ['invoice' => true, 'complete' => false, 'verified' => false, 'exempt' => false];

			foreach (Library::FIELDS as $field) {
				$mode = in_array($field, ['company', 'vat_id']) ? 2 : (int)$this->config->get('business_' . $field);

				$data[$field] = $mode ? trim(fc_substr((string)($this->request->post[$field] ?? ''), 0, 255)) : '';

				if ($mode == 2 && $data[$field] === '') {
					$json['error'][$field] = $this->language->get($field == 'vat_id' ? 'error_vat_empty' : 'error_' . $field);
				}
			}

			if ($data['vat_id'] !== '') {
				$vat = $this->read('vat_id');

				if (!Vat::check($vat['country'], $vat['number'])) {
					$json['error']['vat_id'] = $this->language->get('error_vat_id');
				} else {
					// Greek numbers are written without letters at home
					$data['vat_id'] = ($vat['country'] == $this->home() ? '' : $vat['country']) . $vat['number'];
					$data['vat_country'] = $vat['country'];

					if ($this->config->get('business_vies') && Vat::isEu($vat['country'])) {
						$result = $this->ask($vat['country'], $vat['number']);

						$data['verified'] = $result && $result['valid'];

						// When VIES is away the order goes on: the shop sees that the number was not checked
						if ($result && !$result['valid'] && $this->config->get('business_strict')) {
							$json['error']['vat_id'] = $this->language->get('error_unknown');
						}
					}
				}
			}

			$data['complete'] = !$json;

			// A business in another EU country with a valid number accounts for the tax itself
			$data['exempt'] = $data['complete'] && $data['verified'] && $this->config->get('business_exempt') && $data['vat_country'] != $this->home() && Vat::isEu($this->home());

			$this->session->data['business'] = $data;
		}

		// With or without tax the methods may cost something else
		if ($before != !empty($this->session->data['business']['exempt'])) {
			unset($this->session->data['shipping_method'], $this->session->data['shipping_methods'], $this->session->data['payment_method'], $this->session->data['payment_methods']);

			$json['reload'] = true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @param string $name
	 *
	 * @return array{country: string, number: string}
	 */
	private function read(string $name): array {
		$country = $this->session->data['payment_address']['iso_code_2'] ?? $this->session->data['shipping_address']['iso_code_2'] ?? '';

		return Vat::split((string)($this->request->post[$name] ?? ''), $country ?: $this->home());
	}

	/**
	 * The shop's own country, as VIES writes it
	 *
	 * @return string
	 */
	private function home(): string {
		$this->load->model('localisation/country');

		$country_info = $this->model_localisation_country->getCountry((int)$this->config->get('config_country_id'));

		$code = (string)($country_info['iso_code_2'] ?? '');

		return $code == 'GR' ? 'EL' : $code;
	}

	/**
	 * Ask VIES once for each number of the visit, and at most 20 times
	 *
	 * @param string $country
	 * @param string $number
	 *
	 * @return array{valid: bool, name: string, address: string}|null
	 */
	private function ask(string $country, string $number): ?array {
		$known = $this->session->data['business_known'] ?? [];

		if (!isset($known[$country . $number])) {
			$tries = (int)($this->session->data['business_tries'] ?? 0);

			if ($tries >= 20) {
				return null;
			}

			$this->session->data['business_tries'] = $tries + 1;

			$result = Vat::lookup($country, $number);

			if ($result === null) {
				return null;
			}

			$known[$country . $number] = $result;

			$this->session->data['business_known'] = array_slice($known, -5, null, true);
		}

		return $known[$country . $number];
	}
}
