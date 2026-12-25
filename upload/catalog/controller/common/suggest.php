<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Suggest
 *
 * Products that go with the cart: the related products of what is in it, then others from the same categories.
 *
 * Can be called from $this->load->controller('common/suggest', $product_id);
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Suggest extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param int $product_id the product that was just added, or 0 for the whole cart
	 *
	 * @return string
	 */
	public function index(int $product_id = 0): string {
		$this->load->language('common/cart');

		$limit = max(1, min(12, (int)$this->config->get('storefront_suggest_limit') ?: 3));

		$have = array_map('intval', array_column($this->cart->getProducts(), 'product_id'));
		$sources = $product_id ? [$product_id] : array_slice(array_reverse($have), 0, 5);
		$have[] = $product_id;

		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$found = [];

		$add = function (array $results) use (&$found, $have, $limit): void {
			foreach ($results as $result) {
				if (count($found) < $limit && !in_array((int)$result['product_id'], $have, true) && (int)$result['quantity'] > 0) {
					$found[(int)$result['product_id']] = $result;
				}
			}
		};

		foreach ($sources as $source) {
			$add($this->model_catalog_product->getRelated($source));
		}

		if (count($found) < $limit && $this->config->get('storefront_suggest_fill')) {
			foreach ($sources as $source) {
				foreach (array_reverse($this->model_catalog_product->getCategories($source)) as $category) {
					if (count($found) < $limit) {
						$add($this->model_catalog_product->getProducts([
							'filter_category_id'     => (int)$category['category_id'],
							'filter_not_product_ids' => $have,
							'filter_stock'           => true,
							'start'                  => 0,
							'limit'                  => $limit
						]));
					}
				}
			}
		}

		if (!$found) {
			return '';
		}

		$shown = $this->customer->isLogged() || !$this->config->get('config_customer_price');
		$price = fn (float $value, array $result): string => $this->currency->format((float)$this->tax->calculate($value, $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

		$unit_price = new \Fcommerce\System\Library\UnitPrice($this->registry, 'cart');

		$data['products'] = [];

		foreach ($found as $result) {
			$image = $result['image'] && is_file(DIR_IMAGE . html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8')) ? $result['image'] : 'placeholder.png';

			$data['products'][] = [
				'product_id' => $result['product_id'],
				'name'       => $result['name'],
				'thumb'      => $this->model_tool_image->resize($image, 120, 120),
				'price'      => $shown ? $price((float)$result['price'], $result) : '',
				'special'    => $shown && (float)$result['special'] ? $price((float)$result['special'], $result) : '',
				'unit_price' => $unit_price->html($unit_price->product($result)),
				'choose'     => $this->mustChoose((int)$result['product_id'], (int)$result['master_id']),
				'minimum'    => max(1, (int)$result['minimum']),
				'href'       => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $result['product_id'])
			];
		}

		$data['cart_add'] = $this->url->link('checkout/cart.add', 'language=' . $this->config->get('config_language'));
		$data['cart_load'] = $this->url->link('common/cart.info', 'language=' . $this->config->get('config_language'));

		return $this->load->view('common/suggest', $data);
	}

	/**
	 * Does the visitor have to choose something first, such as a size?
	 *
	 * @param int $product_id
	 * @param int $master_id
	 *
	 * @return bool
	 */
	private function mustChoose(int $product_id, int $master_id): bool {
		foreach ($this->model_catalog_product->getOptions($master_id ?: $product_id) as $option) {
			if ($option['required']) {
				return true;
			}
		}

		return (bool)$this->model_catalog_product->getSubscriptions($product_id);
	}
}
