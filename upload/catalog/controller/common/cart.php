<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Cart
 *
 * Can be called from $this->load->controller('common/cart');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Cart extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		return $this->load->view('common/cart', $this->getData());
	}

	/**
	 * Everything the cart button and the cart panel show
	 *
	 * @return array<string, mixed>
	 */
	private function getData(): array {
		$this->load->language('common/cart');

		$data = [];

		$totals = [];
		$taxes = $this->cart->getTaxes();
		$total = 0;

		// Cart
		$this->load->model('checkout/cart');

		// Image
		$this->load->model('tool/image');

		// Upload
		$this->load->model('tool/upload');

		// Display prices
		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			($this->model_checkout_cart->getTotals)($totals, $taxes, $total);

			$price_status = true;
		} else {
			$price_status = false;
		}

		$data['text_items'] = sprintf($this->language->get('text_items'), $this->cart->countProducts(), $this->currency->format($total, $this->session->data['currency']));

		// The loop over the totals below uses the name again
		$total_value = $total;

		// Products
		$data['products'] = [];

		$products = $this->model_checkout_cart->getProducts();

		foreach ($products as $product) {
			if ($product['option']) {
				foreach ($product['option'] as $key => $option) {
					if ($option['type'] != 'file') {
						$value = $option['value'];
					} else {
						$upload_info = $this->model_tool_upload->getUploadByCode($option['value']);

						if ($upload_info) {
							$value = $upload_info['name'];
						} else {
							$value = '';
						}
					}

					$product['option'][$key]['value'] = (fc_strlen($value) > 20 ? fc_substr($value, 0, 20) . '..' : $value);
				}
			}

			$subscription = '';

			if ($product['subscription'] && $price_status) {
				if ($product['subscription']['duration']) {
					$subscription .= sprintf($this->language->get('text_subscription_duration'), $product['subscription']['price_text'], $product['subscription']['cycle'], $product['subscription']['frequency'], $product['subscription']['duration']);
				} else {
					$subscription .= sprintf($this->language->get('text_subscription_cancel'), $product['subscription']['price_text'], $product['subscription']['cycle'], $product['subscription']['frequency']);
				}
			}

			$data['products'][] = [
				'thumb'        => $this->model_tool_image->resize($product['image'], $this->config->get('config_image_cart_width'), $this->config->get('config_image_cart_height')),
				'subscription' => $subscription,
				'price'        => $price_status ? $product['price_text'] : '',
				'total'        => $price_status ? $product['total_text'] : '',
				'href'         => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product['product_id'])
			] + $product;
		}

		// Totals
		$data['totals'] = [];

		foreach ($totals as $total) {
			$data['totals'][] = ['text' => $this->currency->format($total['value'], $this->session->data['currency'])] + $total;
		}

		$data['list'] = $this->url->link('common/cart.info', 'language=' . $this->config->get('config_language'));
		$data['remove'] = $this->url->link('common/cart.remove', 'language=' . $this->config->get('config_language'));

		$data['cart'] = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'));
		$data['checkout'] = $this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'));

		$data['count'] = $this->cart->countProducts();
		$data['total'] = $price_status ? $this->currency->format($total_value, $this->session->data['currency']) : '';

		// Design > Storefront: the cart opens as a panel at the side, or as a menu under the button
		$data['mode'] = $this->config->get('storefront_cart') ?: 'dropdown';
		$data['panel'] = $this->url->link('common/cart.panel', 'language=' . $this->config->get('config_language'));

		return $data;
	}

	/**
	 * The slide-out cart
	 *
	 * @return void
	 */
	public function panel(): void {
		$data = $this->getData();

		$data['edit'] = $this->url->link('checkout/cart.edit', 'language=' . $this->config->get('config_language'));
		$data['home'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$this->load->model('checkout/free_shipping');

		$data['shipping'] = $this->model_checkout_free_shipping->getProgress();

		$data['suggestions'] = $this->config->get('storefront_suggest') && $data['products'] ? $this->load->controller('common/suggest') : '';

		$this->response->setOutput($this->load->view('common/cart_panel', $data));
	}

	/**
	 * What the pop-up after "Add to cart" shows
	 *
	 * @return void
	 */
	public function added(): void {
		// Not "product_id": clean addresses would turn that into the product's page
		$product_id = (int)($this->request->get['item'] ?? 0);

		$data = $this->getData();

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			$this->response->setOutput('');

			return;
		}

		$image = $product_info['image'] && is_file(DIR_IMAGE . html_entity_decode($product_info['image'], ENT_QUOTES, 'UTF-8')) ? $product_info['image'] : 'placeholder.png';

		$data['name'] = $product_info['name'];
		$data['thumb'] = $this->model_tool_image->resize($image, 120, 120);

		$this->load->model('checkout/free_shipping');

		$data['shipping'] = $this->model_checkout_free_shipping->getProgress();
		$data['suggestions'] = $this->config->get('storefront_suggest') ? $this->load->controller('common/suggest', $product_id) : '';

		$this->response->setOutput($this->load->view('common/cart_added', $data));
	}

	/**
	 * Info
	 *
	 * @return void
	 */
	public function info(): void {
		$this->response->setOutput($this->index());
	}

	/**
	 * Remove Product
	 *
	 * @return void
	 */
	public function remove(): void {
		$this->load->language('checkout/cart');

		$json = [];

		if (isset($this->request->post['key'])) {
			$key = (int)$this->request->post['key'];
		} else {
			$key = 0;
		}

		if (!$this->cart->has($key)) {
			$json['error'] = $this->language->get('error_product');
		}

		if (!$json) {
			$this->cart->remove($key);

			$json['success'] = $this->language->get('text_remove');

			unset($this->session->data['order_id']);
			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
			unset($this->session->data['reward']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
