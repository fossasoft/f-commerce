<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Module;
/**
 * Class Filter
 *
 * Price, brand, stock, sale and the category's own filters, on every list of products. What it offers is set in
 * Design > Storefront.
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Module
 */
class Filter extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		if (!$this->config->get('module_filter_status')) {
			return '';
		}

		$this->load->model('catalog/listing');

		$scope = $this->model_catalog_listing->getScope();

		if (!$scope) {
			return '';
		}

		$this->load->language('extension/fcommerce/module/filter');

		$this->load->model('catalog/product');

		$chosen = $this->model_catalog_listing->getFilters();
		$rate = (float)$this->currency->getValue($this->session->data['currency']) ?: 1.0;

		// Each group counts with what is chosen in the other groups
		$others = fn (array $names): array => $scope + array_diff_key($chosen, array_flip($names));

		$data['filter_groups'] = [];

		if ((string)$this->request->get['route'] == 'product/category') {
			$this->load->model('catalog/category');

			$active = explode(',', $chosen['filter_filter'] ?? '');
			$filter_groups = $this->model_catalog_category->getFilters($scope['filter_category_id']);
			$filter_ids = array_map('intval', array_column(array_merge(...array_values(array_column($filter_groups, 'filter'))), 'filter_id'));

			$totals = $this->config->get('config_product_count') ? $this->model_catalog_product->getFilterTotals($others(['filter_filter']), $filter_ids) : [];

			foreach ($filter_groups as $filter_group) {
				$children = [];

				foreach ($filter_group['filter'] as $filter) {
					$children[] = [
						'filter_id' => $filter['filter_id'],
						'name'      => $filter['name'],
						'total'     => $totals[(int)$filter['filter_id']] ?? 0,
						'checked'   => in_array($filter['filter_id'], $active)
					];
				}

				$data['filter_groups'][] = ['filter' => $children] + $filter_group;
			}
		}

		// Brands
		$data['manufacturers'] = [];

		if ($this->config->get('storefront_filter_brand') && !isset($scope['filter_manufacturer_id'])) {
			$active = $chosen['filter_manufacturers'] ?? [];

			foreach ($this->model_catalog_product->getFacets($others(['filter_manufacturers']))['manufacturers'] as $manufacturer) {
				$data['manufacturers'][] = ['checked' => in_array((int)$manufacturer['manufacturer_id'], $active)] + $manufacturer;
			}

			if (count($data['manufacturers']) < 2 && !$active) {
				$data['manufacturers'] = [];
			}
		}

		// Price
		$data['price'] = [];

		$shown = $this->customer->isLogged() || !$this->config->get('config_customer_price');

		if ($shown && $this->config->get('storefront_filter_price')) {
			$facets = $this->model_catalog_product->getFacets($others(['filter_price_min', 'filter_price_max']));

			$min = (int)floor($facets['price_min'] * $rate);
			$max = (int)ceil($facets['price_max'] * $rate);

			if ($max - $min > 1 || isset($chosen['filter_price_min'])) {
				$value = fn (string $key): string => !empty($chosen[$key]) ? (string)round($chosen[$key] * $rate, 2) : '';

				$data['price'] = ['min' => $min, 'max' => $max, 'from' => $value('filter_price_min'), 'to' => $value('filter_price_max')];
			}
		}

		// Stock and sale: only when they would change the list
		$facets = $this->model_catalog_product->getFacets($others(['filter_stock', 'filter_special']));

		$data['stock'] = !empty($chosen['filter_stock']);
		$data['stock_show'] = $this->config->get('storefront_filter_stock') && ($data['stock'] || ($facets['stock'] && $facets['stock'] < $facets['total']));

		$data['sale'] = !empty($chosen['filter_special']);
		$data['sale_show'] = $this->config->get('storefront_filter_special') && !isset($scope['filter_special']) && ($data['sale'] || ($facets['special'] && $facets['special'] < $facets['total']));

		if (!$data['filter_groups'] && !$data['manufacturers'] && !$data['price'] && !$data['stock_show'] && !$data['sale_show']) {
			return '';
		}

		$data['chosen'] = (bool)$chosen;
		$data['clear'] = $this->model_catalog_listing->getLink();
		$data['counts'] = (bool)$this->config->get('config_product_count');

		// Without JavaScript the form sends itself: it needs the rest of the address too
		$parts = explode('?', html_entity_decode($data['clear'], ENT_QUOTES, 'UTF-8'), 2);

		$data['action'] = $parts[0];
		$data['hidden'] = [];

		parse_str($parts[1] ?? '', $query);

		foreach ($query as $name => $value) {
			if (is_string($value)) {
				$data['hidden'][] = ['name' => $name, 'value' => $value];
			}
		}

		return $this->load->view('extension/fcommerce/module/filter', $data);
	}
}
