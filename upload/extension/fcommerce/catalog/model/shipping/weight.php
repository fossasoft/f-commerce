<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Shipping;
/**
 * Class Weight
 *
 * Can be called from $this->load->model('extension/fcommerce/shipping/weight');
 *
 * @package Fcommerce\Catalog\Model\Extension\Fcommerce\Shipping
 */
class Weight extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Quote
	 *
	 * @param array<string, mixed> $address array of data
	 *
	 * @return array<string, mixed>
	 */
	public function getQuote(array $address): array {
		$this->load->language('extension/fcommerce/shipping/weight');

		$quote_data = [];

		// Geo Zone
		$this->load->model('localisation/geo_zone');

		$geo_zones = $this->model_localisation_geo_zone->getGeoZones();

		$weight = $this->cart->getWeight();

		foreach ($geo_zones as $result) {
			if ($this->config->get('shipping_weight_' . $result['geo_zone_id'] . '_status')) {
				$match = $this->model_localisation_geo_zone->getGeoZone($result['geo_zone_id'], $address['country_id'], $address['zone_id']);

				$status = (bool)$match;
			} else {
				$status = false;
			}

			if ($status) {
				$cost = '';

				$rates = explode(',', $this->config->get('shipping_weight_' . $result['geo_zone_id'] . '_rate'));

				foreach ($rates as $rate) {
					$data = explode(':', $rate);

					if ($data[0] >= $weight) {
						if (isset($data[1])) {
							$cost = $data[1];
						}
						break;
					}
				}

				// Heavier than the last rate: its cost, and more for each started kilo above it
				$extra = (string)$this->config->get('shipping_weight_' . $result['geo_zone_id'] . '_extra');

				if ((string)$cost == '' && $extra !== '') {
					$last = [];

					foreach ($rates as $rate) {
						$data = explode(':', $rate);

						if (isset($data[1]) && (!$last || (float)$data[0] > (float)$last[0])) {
							$last = $data;
						}
					}

					if ($last && $weight > (float)$last[0]) {
						$cost = (float)$last[1] + ceil(round($weight - (float)$last[0], 3)) * (float)$extra;
					}
				}

				if ((string)$cost != '') {
					$quote_data['weight_' . $result['geo_zone_id']] = [
						'code'         => 'weight.weight_' . $result['geo_zone_id'],
						'name'         => $result['name'] . ' (' . $this->language->get('text_weight') . ' ' . $this->weight->format($weight, $this->config->get('config_weight_class_id')) . ')',
						'cost'         => $cost,
						'tax_class_id' => (int)$this->config->get('shipping_weight_tax_class_id'),
						'text'         => $this->currency->format($this->tax->calculate((float)$cost, (int)$this->config->get('shipping_weight_tax_class_id'), $this->config->get('config_tax')), $this->session->data['currency'])
					];
				}
			}
		}

		$method_data = [];

		if ($quote_data) {
			$method_data = [
				'code'       => 'weight',
				'name'       => $this->language->get('heading_title'),
				'quote'      => $quote_data,
				'sort_order' => $this->config->get('shipping_weight_sort_order'),
				'error'      => false
			];
		}

		return $method_data;
	}
}
