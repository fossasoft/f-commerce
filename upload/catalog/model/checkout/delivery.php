<?php
namespace Fcommerce\Catalog\Model\Checkout;
/**
 * Class Delivery
 *
 * Where the shop delivers and how somebody can pay, before the checkout starts: EU law asks for it. It is worked out from the
 * shipping and payment methods that are on.
 *
 * An extension with zones of its own changes the answer with an event: catalog/model/checkout/delivery.getCountries/after
 *
 * Can be called using $this->load->model('checkout/delivery');
 *
 * @package Fcommerce\Catalog\Model\Checkout
 */
class Delivery extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Countries
	 *
	 * @return array<int, string> names by country_id, in the order of the checkout. Empty when nothing is delivered.
	 */
	public function getCountries(): array {
		$this->load->model('localisation/country');

		$countries = array_column($this->model_localisation_country->getCountries(), 'name', 'country_id');

		$zones = [];

		foreach ($this->getMethods('shipping') as $extension) {
			// Somebody who comes to the shop is not a delivery
			if ($extension['code'] == 'pickup') {
				continue;
			}

			$geo_zone_ids = $this->getGeoZones('shipping_' . $extension['code']);

			// No zone means everywhere
			if (!$geo_zone_ids) {
				return $countries;
			}

			$zones = array_merge($zones, $geo_zone_ids);
		}

		if (!$zones) {
			return [];
		}

		$country_ids = array_map('intval', array_column($this->db->query("SELECT DISTINCT `country_id` FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` IN (" . implode(',', array_unique($zones)) . ")")->rows, 'country_id'));

		return in_array(0, $country_ids, true) ? $countries : array_intersect_key($countries, array_flip($country_ids));
	}

	/**
	 * Get Payments
	 *
	 * @return array<int, string> names of the payment methods
	 */
	public function getPayments(): array {
		$names = [];

		foreach ($this->getMethods('payment') as $extension) {
			if ($extension['code'] == 'free_checkout') {
				continue;
			}

			$texts = $this->load->texts('extension/' . $extension['extension'] . '/payment/' . $extension['code']);

			$name = trim((string)($texts['heading_title'] ?? $texts['text_title'] ?? ''));

			if ($name !== '') {
				$names[] = $name;
			}
		}

		return array_values(array_unique($names));
	}

	/**
	 * @param string $type shipping or payment
	 *
	 * @return array<int, array<string, mixed>> the extensions that are on, in their order
	 */
	private function getMethods(string $type): array {
		$this->load->model('setting/extension');

		$extensions = array_filter($this->model_setting_extension->getExtensionsByType($type), fn (array $extension): bool => (bool)$this->config->get($type . '_' . $extension['code'] . '_status'));

		usort($extensions, fn (array $a, array $b): int => (int)$this->config->get($type . '_' . $a['code'] . '_sort_order') <=> (int)$this->config->get($type . '_' . $b['code'] . '_sort_order'));

		return $extensions;
	}

	/**
	 * The zones of a shipping method: one for the whole method, or prices for each zone as "weight" has them
	 *
	 * @param string $prefix such as shipping_flat
	 *
	 * @return array<int, int> empty for everywhere
	 */
	private function getGeoZones(string $prefix): array {
		if ((int)$this->config->get($prefix . '_geo_zone_id')) {
			return [(int)$this->config->get($prefix . '_geo_zone_id')];
		}

		$this->load->model('localisation/geo_zone');

		$geo_zone_ids = [];
		$each = false;

		foreach ($this->model_localisation_geo_zone->getGeoZones() as $geo_zone) {
			$key = $prefix . '_' . $geo_zone['geo_zone_id'] . '_status';

			if ($this->config->has($key)) {
				$each = true;

				if ($this->config->get($key)) {
					$geo_zone_ids[] = (int)$geo_zone['geo_zone_id'];
				}
			}
		}

		// Prices for each zone, and all of them off: nothing is delivered. No such zone exists.
		return $each && !$geo_zone_ids ? [-1] : $geo_zone_ids;
	}
}
