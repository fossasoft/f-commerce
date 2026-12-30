<?php
namespace Fcommerce\Catalog\Controller\Product;
/**
 * Class Thumb
 *
 * Can be loaded using $this->load->controller('product/thumb', $product_data);
 *
 * @example
 *
 * $product_data = [
 *     'description' => '',
 *     'thumb'       => '',
 *     'price'       => 1.00,
 *     'special'     => 0.00,
 *     'price_lowest' => false,
 *     'tax'         => 0.00,
 *     'contents'    => 750.00,
 *     'contents_unit' => 'ml',
 *     'minimum'     => 1,
 *     'href'        => ''
 * ];
 *
 * @package Fcommerce\Catalog\Controller\Product
 */
class Thumb extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param array<string, mixed> $data array of data
	 *
	 * @return string
	 */
	public function index(array $data): string {
		$this->load->language('product/thumb');

		$data['cart'] = $this->url->link('common/cart.info', 'language=' . $this->config->get('config_language'));

		$data['cart_add'] = !empty($data['recall_id']) ? '' : $this->url->link('checkout/cart.add', 'language=' . $this->config->get('config_language'));
		$data['wishlist_add'] = !$this->feature->on('wishlist', 'list') ? '' : $this->url->link('account/wishlist.add', 'language=' . $this->config->get('config_language'));
		$data['compare_add'] = !$this->feature->on('compare', 'list') ? '' : $this->url->link('product/compare.add', 'language=' . $this->config->get('config_language'));

		$data['review_status'] = (int)$this->config->get('config_review_status');

		// Pictures further down wait until they are scrolled to. The first ones are what a visitor sees first in a list.
		static $shown = 0;

		$data['thumb_size'] = fc_image_size((string)($data['thumb'] ?? ''));
		$data['thumb_lazy'] = ++$shown > 2 || ($this->request->get['route'] ?? '') == 'product/product';

		// Marketing > SEO > Pages: what the picture shows
		$data['image_alt'] = (string)($data['name'] ?? '');

		if (!empty($data['product_id'])) {
			$this->load->model('design/seo_text');

			$data['image_alt'] = $this->model_design_seo_text->getTexts('product', (string)(int)$data['product_id'])['image_alt'] ?: $data['image_alt'];
		}

		// Sale, new, free shipping...
		$this->load->model('catalog/badge');

		$data['badges'] = $this->model_catalog_badge->getBadges($data);

		// Design > Storefront: the stock status under the name
		$data['availability'] = [];

		if ($this->config->get('storefront_stock') && isset($data['quantity'], $data['stock_status_id'])) {
			$this->load->model('localisation/stock_status');

			$data['availability'] = $this->model_localisation_stock_status->getAvailability($data);
		}

		// The price of one kilogram, litre or piece
		$data['unit_price'] = '';

		if (!empty($data['price'])) {
			// A module may pass only what it shows
			if (!isset($data['contents'], $data['contents_unit'], $data['price_value']) && !empty($data['product_id'])) {
				$this->load->model('catalog/product');

				$data += array_intersect_key($this->model_catalog_product->getProduct((int)$data['product_id']), array_flip(['contents', 'contents_unit', 'price_value', 'special_value', 'tax_class_id']));
			}

			$unit_price = new \Fcommerce\System\Library\UnitPrice($this->registry, 'list');

			$data['unit_price'] = $unit_price->html($unit_price->product($data));
		}

		// A theme with a card of its own from before 3.1 does not show it. There it goes behind the price.
		static $append = false;

		$price = !empty($data['special']) ? 'special' : 'price';

		if ($append && $data['unit_price']) {
			$data[$price] .= ' ' . $data['unit_price'];
		}

		$output = $this->load->view('product/thumb', $data);

		if (!$append && $data['unit_price'] && !str_contains($output, 'price-unit')) {
			$append = true;

			$data[$price] .= ' ' . $data['unit_price'];

			$output = $this->load->view('product/thumb', $data);
		}

		return $output;
	}
}
