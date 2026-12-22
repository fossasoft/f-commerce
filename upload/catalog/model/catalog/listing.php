<?php
namespace Fcommerce\Catalog\Model\Catalog;
/**
 * Class Listing
 *
 * What a visitor chose on a list of products: filters, brands, price, stock and sale. The same names are in the address
 * of the page, so a chosen list can be shared and reloaded.
 *
 * Can be called using $this->load->model('catalog/listing');
 *
 * @package Fcommerce\Catalog\Model\Catalog
 */
class Listing extends \Fcommerce\System\Engine\Model {
	/**
	 * The choices as filters for getProducts() and getTotalProducts()
	 *
	 * @return array<string, mixed>
	 */
	public function getFilters(): array {
		$get = $this->request->get;
		$data = [];

		$filters = $this->numbers('filter');

		if ($filters) {
			$data['filter_filter'] = implode(',', $filters);
		}

		$brands = $this->numbers('brand');

		if ($brands) {
			$data['filter_manufacturers'] = $brands;
		}

		// Prices are chosen in the currency the visitor sees
		if (isset($get['price']) && is_string($get['price']) && preg_match('/^(\d{0,9}(?:\.\d{1,2})?)-(\d{0,9}(?:\.\d{1,2})?)$/', $get['price'], $match)) {
			$rate = (float)$this->currency->getValue($this->session->data['currency'] ?? $this->config->get('config_currency')) ?: 1.0;

			$data['filter_price_min'] = (float)$match[1] / $rate;
			$data['filter_price_max'] = (float)$match[2] / $rate;
		}

		if (!empty($get['stock'])) {
			$data['filter_stock'] = true;
		}

		if (!empty($get['sale'])) {
			$data['filter_special'] = true;
		}

		return $data;
	}

	/**
	 * The choices as part of an address
	 *
	 * @param array<int, string> $skip names to leave out
	 *
	 * @return string
	 */
	public function getQuery(array $skip = []): string {
		$filters = $this->getFilters();
		$url = '';

		if (isset($filters['filter_filter'])) {
			$url .= in_array('filter', $skip) ? '' : '&filter=' . $filters['filter_filter'];
		}

		if (isset($filters['filter_manufacturers'])) {
			$url .= in_array('brand', $skip) ? '' : '&brand=' . implode(',', $filters['filter_manufacturers']);
		}

		if (isset($filters['filter_price_min'])) {
			$url .= in_array('price', $skip) ? '' : '&price=' . $this->request->get['price'];
		}

		if (isset($filters['filter_stock'])) {
			$url .= in_array('stock', $skip) ? '' : '&stock=1';
		}

		if (isset($filters['filter_special'])) {
			$url .= in_array('sale', $skip) ? '' : '&sale=1';
		}

		return $url;
	}

	/**
	 * The products of the page without the visitor's choices
	 *
	 * @return array<string, mixed>|null null when the page is not a list of products
	 */
	public function getScope(): ?array {
		$get = $this->request->get;

		switch ((string)($get['route'] ?? '')) {
			case 'product/category':
				$parts = explode('_', (string)($get['path'] ?? ''));

				return ['filter_category_id' => (int)end($parts), 'filter_sub_category' => (bool)$this->config->get('storefront_list_children')];
			case 'product/manufacturer.info':
				return ['filter_manufacturer_id' => (int)($get['manufacturer_id'] ?? 0)];
			case 'product/special':
				return ['filter_special' => true];
			case 'product/search':
				if (empty($get['search']) && empty($get['tag'])) {
					return null;
				}

				return [
					'filter_search'       => (string)($get['search'] ?? ''),
					'filter_tag'          => (string)($get['tag'] ?? $get['search'] ?? ''),
					'filter_description'  => (int)($get['description'] ?? 0),
					'filter_category_id'  => (int)($get['category_id'] ?? 0),
					'filter_sub_category' => (int)($get['sub_category'] ?? 0)
				];
		}

		return null;
	}

	/**
	 * The address of the page with other choices, or with none
	 *
	 * @param string $url what to add, such as &price=10-20
	 *
	 * @return string
	 */
	public function getLink(string $url = ''): string {
		$args = 'language=' . $this->config->get('config_language');

		foreach ($this->request->get as $key => $value) {
			if (is_string($value) && !in_array($key, ['route', '_route_', 'language', 'page', 'filter', 'brand', 'price', 'stock', 'sale'])) {
				$args .= '&' . $key . '=' . urlencode(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
			}
		}

		return $this->url->link((string)$this->request->get['route'], $args . $url);
	}

	/**
	 * What every list's template needs
	 *
	 * @return array<string, mixed>
	 */
	public function getView(): array {
		$this->load->language('product/listing', 'list');

		return [
			'list_ajax'     => $this->config->get('storefront_list_ajax') ? 1 : 0,
			'list_filtered' => (bool)$this->getFilters(),
			'list_clear'    => $this->getLink()
		];
	}

	/**
	 * Numbers separated by commas in the address, each one once
	 *
	 * @param string $name
	 *
	 * @return array<int, int>
	 */
	private function numbers(string $name): array {
		$value = $this->request->get[$name] ?? '';

		if (!is_array($value)) {
			$value = explode(',', (string)$value);
		}

		return array_slice(array_values(array_unique(array_filter(array_map(fn (mixed $id): int => is_scalar($id) ? (int)$id : 0, $value), fn (int $id): bool => $id > 0))), 0, 50);
	}
}
