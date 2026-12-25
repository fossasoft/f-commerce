<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Search
 *
 * Can be called from $this->load->controller('common/search');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Search extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/search');

		$data['text_search'] = $this->language->get('text_search');

		$data['action'] = $this->url->link('common/search.redirect', 'language=' . $this->config->get('config_language'));

		if (isset($this->request->get['search'])) {
			$data['search'] = $this->request->get['search'];
		} else {
			$data['search'] = '';
		}

		// Design > Storefront: results while the visitor types
		$data['suggest'] = $this->config->get('storefront_search') ? $this->url->link('common/search.suggest', 'language=' . $this->config->get('config_language')) : '';
		$data['minimum'] = max(1, (int)$this->config->get('storefront_search_min') ?: 2);

		return $this->load->view('common/search', $data);
	}

	/**
	 * Results while the visitor types: products, categories and brands
	 *
	 * @return void
	 */
	public function suggest(): void {
		$this->load->language('common/search');

		$search = trim((string)($this->request->get['search'] ?? ''));

		if (!$this->config->get('storefront_search') || fc_strlen($search) < max(1, (int)$this->config->get('storefront_search_min')) || fc_strlen($search) > 100) {
			$this->response->setOutput('');

			return;
		}

		$language = 'language=' . $this->config->get('config_language');

		$this->load->model('catalog/product');
		$this->load->model('catalog/search');
		$this->load->model('tool/image');

		$filter_data = ['filter_search' => $search, 'filter_tag' => $search];

		$shown = $this->customer->isLogged() || !$this->config->get('config_customer_price');
		$price = fn (float $value, array $result): string => $this->currency->format((float)$this->tax->calculate($value, $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

		$unit_price = new \Fcommerce\System\Library\UnitPrice($this->registry, 'search');

		$data['products'] = [];

		foreach ($this->model_catalog_product->getProducts($filter_data + ['sort' => 'relevance', 'start' => 0, 'limit' => max(1, min(20, (int)$this->config->get('storefront_search_limit') ?: 6))]) as $result) {
			$image = $result['image'] && is_file(DIR_IMAGE . html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8')) ? $result['image'] : 'placeholder.png';

			$data['products'][] = [
				'name'       => $result['name'],
				'model'      => $result['model'],
				'thumb'      => $this->model_tool_image->resize($image, 80, 80),
				'price'      => $shown ? $price((float)$result['price'], $result) : '',
				'special'    => $shown && (float)$result['special'] ? $price((float)$result['special'], $result) : '',
				'unit_price' => $unit_price->html($unit_price->product($result)),
				'href'       => $this->url->link('product/product', $language . '&product_id=' . $result['product_id'])
			];
		}

		$data['categories'] = [];

		foreach ($this->model_catalog_search->getCategories($search) as $result) {
			$data['categories'][] = ['name' => $result['name'], 'href' => $this->url->link('product/category', $language . '&path=' . $result['path'])];
		}

		$data['manufacturers'] = [];

		foreach ($this->feature->on('manufacturer') ? $this->model_catalog_search->getManufacturers($search) : [] as $result) {
			$data['manufacturers'][] = ['name' => $result['name'], 'href' => $this->url->link('product/manufacturer.info', $language . '&manufacturer_id=' . $result['manufacturer_id'])];
		}

		$total = $data['products'] ? $this->model_catalog_product->getTotalProducts($filter_data) : 0;

		$data['text_all'] = $total > count($data['products']) ? sprintf($this->language->get('text_all'), $total) : '';
		$data['text_nothing'] = sprintf($this->language->get('text_nothing'), $search);
		$data['all'] = $this->url->link('product/search', $language . '&search=' . urlencode(html_entity_decode($search, ENT_QUOTES, 'UTF-8')));

		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($this->load->view('common/search_suggest', $data));
	}

	/**
	 * Redirect
	 */
	public function redirect(): void {
		if (isset($this->request->post['search'])) {
			$search = urlencode(html_entity_decode($this->request->post['search'], ENT_QUOTES, 'UTF-8'));
		} else {
			$search = '';
		}

		$this->response->redirect($this->url->link('product/search', 'language=' . $this->config->get('config_language') . '&search=' . $search, true));
	}
}
