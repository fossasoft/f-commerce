<?php
namespace Fcommerce\Catalog\Controller\Product;
/**
 * Class Product
 *
 * @package Fcommerce\Catalog\Controller\Product
 */
class Product extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		$product_id = (int)($this->request->get['product_id'] ?? 0);

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		// A page for this product, its category or all products from Design > Page Builder
		$this->load->model('design/builder');

		$page = $this->model_design_builder->getTemplate('product', $product_info);
		$preview = $page && $page['preview'];

		if ($preview) {
			// No visitor sees this, so nothing is counted
			$this->config->set('builder_preview', true);
		} else {
			$this->document->addEvent((new \Fcommerce\System\Library\Tracking($this->registry))->product('view_item', $product_info));
		}

		$this->document->setTitle($product_info['meta_title']);
		$this->document->setDescription($product_info['meta_description']);
		$this->document->setKeywords($product_info['meta_keyword']);
		$this->document->addLink($this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id), 'canonical');

		$data = $this->data($product_info);

		if (!$preview && $this->config->get('config_product_report_status')) {
			$this->model_catalog_product->addReport($product_id, fc_get_ip());
		}

		if ($page && $this->load->controller('common/builder.page', $page, ['page_id' => 'product-info', 'heading_title' => $data['heading_title'], 'breadcrumbs' => $data['breadcrumbs'], 'product' => $data]) === true) {
			return null;
		}

		$this->document->addScript('catalog/view/javascript/jquery/magnific/jquery.magnific-popup.min.js');
		$this->document->addStyle('catalog/view/javascript/jquery/magnific/magnific-popup.css');

		$data['review'] = $this->load->controller('product/review');
		$data['related'] = $this->load->controller('product/related');

		$data['language'] = $this->config->get('config_language');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->complete($this->load->view('product/product', $data), $data));

		return null;
	}

	/**
	 * Data
	 *
	 * Everything that is known about a product, as the product page and the blocks of the Page Builder show it. Reviews and
	 * related products are read by who shows them.
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return array<string, mixed>
	 */
	public function data(array $product_info): array {
		$this->load->language('product/product');

		$this->load->model('catalog/product');

		$product_id = (int)$product_info['product_id'];

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		// Category
		$this->load->model('catalog/category');

		if (!isset($this->request->get['path']) && !isset($this->request->get['manufacturer_id']) && !isset($this->request->get['search']) && !isset($this->request->get['tag'])) {
			foreach ($this->model_catalog_product->getMainCategories($product_id) as $category) {
				$data['breadcrumbs'][] = [
					'text' => $category['name'],
					'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $category['path'])
				];
			}
		}

		if (isset($this->request->get['path'])) {
			$path = '';

			$parts = explode('_', (string)$this->request->get['path']);

			$category_id = (int)array_pop($parts);

			foreach ($parts as $path_id) {
				if (!$path) {
					$path = $path_id;
				} else {
					$path .= '_' . $path_id;
				}

				$category_info = $this->model_catalog_category->getCategory((int)$path_id);

				if ($category_info) {
					$data['breadcrumbs'][] = [
						'text' => $category_info['name'],
						'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $path)
					];
				}
			}

			// Set the last category breadcrumb
			$category_info = $this->model_catalog_category->getCategory($category_id);

			if ($category_info) {
				$url = '';

				if (isset($this->request->get['sort'])) {
					$url .= '&sort=' . $this->request->get['sort'];
				}

				if (isset($this->request->get['order'])) {
					$url .= '&order=' . $this->request->get['order'];
				}

				if (isset($this->request->get['page'])) {
					$url .= '&page=' . $this->request->get['page'];
				}

				if (isset($this->request->get['limit'])) {
					$url .= '&limit=' . $this->request->get['limit'];
				}

				$data['breadcrumbs'][] = [
					'text' => $category_info['name'],
					'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $this->request->get['path'] . $url)
				];
			}
		}

		// Manufacturer
		$this->load->model('catalog/manufacturer');

		if (isset($this->request->get['manufacturer_id'])) {
			$data['breadcrumbs'][] = [
				'text' => $this->language->get('text_brand'),
				'href' => $this->url->link('product/manufacturer', 'language=' . $this->config->get('config_language'))
			];

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			if (isset($this->request->get['limit'])) {
				$url .= '&limit=' . $this->request->get['limit'];
			}

			$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($this->request->get['manufacturer_id']);

			if ($manufacturer_info) {
				$data['breadcrumbs'][] = [
					'text' => $manufacturer_info['name'],
					'href' => $this->url->link('product/manufacturer.info', 'language=' . $this->config->get('config_language') . '&manufacturer_id=' . $this->request->get['manufacturer_id'] . $url)
				];
			}
		}

		if (isset($this->request->get['search']) || isset($this->request->get['tag'])) {
			$url = '';

			if (isset($this->request->get['search'])) {
				$url .= '&search=' . $this->request->get['search'];
			}

			if (isset($this->request->get['tag'])) {
				$url .= '&tag=' . $this->request->get['tag'];
			}

			if (isset($this->request->get['description'])) {
				$url .= '&description=' . $this->request->get['description'];
			}

			if (isset($this->request->get['category_id'])) {
				$url .= '&category_id=' . $this->request->get['category_id'];
			}

			if (isset($this->request->get['sub_category'])) {
				$url .= '&sub_category=' . $this->request->get['sub_category'];
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			if (isset($this->request->get['limit'])) {
				$url .= '&limit=' . $this->request->get['limit'];
			}

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('text_search'),
				'href' => $this->url->link('product/search', 'language=' . $this->config->get('config_language') . $url)
			];
		}

		$url = '';

		if (isset($this->request->get['path'])) {
			$url .= '&path=' . $this->request->get['path'];
		}

		if (isset($this->request->get['filter'])) {
			$url .= '&filter=' . $this->request->get['filter'];
		}

		if (isset($this->request->get['manufacturer_id'])) {
			$url .= '&manufacturer_id=' . $this->request->get['manufacturer_id'];
		}

		if (isset($this->request->get['search'])) {
			$url .= '&search=' . $this->request->get['search'];
		}

		if (isset($this->request->get['tag'])) {
			$url .= '&tag=' . $this->request->get['tag'];
		}

		if (isset($this->request->get['description'])) {
			$url .= '&description=' . $this->request->get['description'];
		}

		if (isset($this->request->get['category_id'])) {
			$url .= '&category_id=' . $this->request->get['category_id'];
		}

		if (isset($this->request->get['sub_category'])) {
			$url .= '&sub_category=' . $this->request->get['sub_category'];
		}

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		if (isset($this->request->get['limit'])) {
			$url .= '&limit=' . $this->request->get['limit'];
		}

		$data['breadcrumbs'][] = [
			'text' => $product_info['name'],
			'href' => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . $url . '&product_id=' . $product_id)
		];

		// Marketing > SEO > Pages: a heading and a picture description of its own
		$this->load->model('design/seo_text');

		$texts = $this->model_design_seo_text->getTexts('product', (string)$product_id);

		$data['heading_title'] = $texts['heading'] ?: $product_info['name'];
		$data['image_alt'] = $texts['image_alt'] ?: $product_info['name'];

		$data['text_minimum'] = sprintf($this->language->get('text_minimum'), $product_info['minimum']);
		$data['text_login'] = sprintf($this->language->get('text_login'), $this->url->link('account/login', 'language=' . $this->config->get('config_language')), $this->url->link('account/register', 'language=' . $this->config->get('config_language')));
		$data['text_reviews'] = sprintf($this->language->get('text_reviews'), (int)$product_info['reviews']);

		$data['tab_review'] = sprintf($this->language->get('tab_review'), $product_info['reviews']);

		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), $this->config->get('config_file_max_size'));

		$data['config_file_max_size'] = ((int)$this->config->get('config_file_max_size') * 1024 * 1024);

		// Staff who build a page keep the one of the product page they have open
		if (empty($this->config->get('builder_preview')) || empty($this->session->data['upload_token'])) {
			$this->session->data['upload_token'] = fc_token(32);
		}

		$data['upload'] = $this->url->link('tool/upload', 'language=' . $this->config->get('config_language') . '&upload_token=' . $this->session->data['upload_token']);

		$data['product_id'] = $product_id;

		// Sale, new, free shipping...
		$this->load->model('catalog/badge');

		$data['badges'] = $this->model_catalog_badge->getRuleBadges($product_info, $this->model_catalog_badge->getBadges($product_info));

		$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($product_info['manufacturer_id']);

		if ($manufacturer_info) {
			$data['manufacturer'] = $manufacturer_info['name'];
		} else {
			$data['manufacturer'] = '';
		}

		$data['manufacturers'] = $this->url->link('product/manufacturer.info', 'language=' . $this->config->get('config_language') . '&manufacturer_id=' . $product_info['manufacturer_id']);
		$data['model'] = $product_info['model'];

		$data['product_codes'] = [];

		$results = $this->model_catalog_product->getCodes($product_id);

		foreach ($results as $result) {
			if ($result['status']) {
				$data['product_codes'][] = $result;
			}
		}

		$data['reward'] = $this->feature->on('reward') ? $product_info['reward'] : 0;
		$data['points'] = $product_info['points'];
		$data['description'] = html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8');

		// Stock Status
		$this->load->model('localisation/stock_status');

		$availability = $this->model_localisation_stock_status->getAvailability($product_info, $this->hasRequiredOptionsWithoutStock($product_info));

		$data['stock'] = $availability['name'];
		$data['stock_color'] = $availability['color'];
		$data['stock_wait'] = $this->load->controller('product/stock', $product_id);

		$data['rating'] = $product_info['rating'];
		$data['review_status'] = (int)$this->config->get('config_review_status');

		$data['wishlist_add'] = !$this->feature->on('wishlist', 'product') ? '' : $this->url->link('account/wishlist.add', 'language=' . $this->config->get('config_language'));
		$data['compare_add'] = !$this->feature->on('compare', 'product') ? '' : $this->url->link('product/compare.add', 'language=' . $this->config->get('config_language'));

		// Image
		$this->load->model('tool/image');

		if ($product_info['image'] && is_file(DIR_IMAGE . html_entity_decode($product_info['image'], ENT_QUOTES, 'UTF-8'))) {
			$data['popup'] = $this->model_tool_image->resize($product_info['image'], $this->config->get('config_image_popup_width'), $this->config->get('config_image_popup_height'));
			$data['thumb'] = $this->model_tool_image->resize($product_info['image'], $this->config->get('config_image_thumb_width'), $this->config->get('config_image_thumb_height'));
		} else {
			$data['popup'] = '';
			$data['thumb'] = '';
		}

		$data['thumb_size'] = fc_image_size($data['thumb']);

		$data['images'] = [];

		$results = $this->model_catalog_product->getImages($product_id);

		foreach ($results as $result) {
			if ($result['image'] && is_file(DIR_IMAGE . html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8'))) {
				$data['images'][] = [
					'image' => $result['image'],
					'alt'   => $result['alt'] ?: $data['image_alt'],
					'popup' => $this->model_tool_image->resize($result['image'], $this->config->get('config_image_popup_width'), $this->config->get('config_image_popup_height')),
					'thumb' => $this->model_tool_image->resize($result['image'], $this->config->get('config_image_additional_width'), $this->config->get('config_image_additional_height'))
				];
			}
		}

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$data['price'] = $this->currency->format($this->tax->calculate($product_info['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		} else {
			$data['price'] = false;
		}

		if ((float)$product_info['special']) {
			$data['special'] = $this->currency->format($this->tax->calculate($product_info['special'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		} else {
			$data['special'] = false;
		}

		// The crossed-out price is the lowest of the 30 days before the sale
		$data['price_lowest'] = $data['special'] && !empty($product_info['price_lowest']);

		if ($this->config->get('config_tax')) {
			$data['tax'] = $this->currency->format((float)$product_info['special'] ? $product_info['special'] : $product_info['price'], $this->session->data['currency']);
		} else {
			$data['tax'] = false;
		}

		$discounts = $this->model_catalog_product->getDiscounts($product_id);

		$data['discounts'] = [];

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			foreach ($discounts as $discount) {
				$data['discounts'][] = [
					'price'      => $this->currency->format($this->tax->calculate($discount['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']),
					'unit_price' => ''
				] + $discount;
			}
		}

		$data['options'] = [];

		// Check if product is variant
		if ($product_info['master_id']) {
			$master_id = (int)$product_info['master_id'];
		} else {
			$master_id = (int)$product_id;
		}

		$product_options = $this->model_catalog_product->getOptions($master_id);

		// Subscriptions
		$subscriptions = $this->model_catalog_product->getSubscriptions($product_id);

		// The price of one kilogram, litre or piece. It follows the chosen size, quantity and subscription.
		$sizes = array_filter($product_options, static fn (array $option): bool => (bool)array_filter(array_column($option['product_option_value'], 'contents'), 'floatval'));

		$data['contents'] = '';
		$data['unit_price'] = '';

		if ($sizes || (float)$product_info['contents'] > 0) {
			$unit_price = new \Fcommerce\System\Library\UnitPrice($this->registry, 'product');

			$units = $this->units($product_id, (int)$product_info['minimum']);

			$data['contents'] = $units['contents'];

			if ($data['price']) {
				$live = $product_options || $data['discounts'] || $subscriptions;

				$data['unit_price'] = $unit_price->html($units['text'], $live ? $this->url->link('product/product.unit', 'language=' . $this->config->get('config_language')) : '');

				foreach ($data['discounts'] as $key => $discount) {
					$data['discounts'][$key]['unit_price'] = $unit_price->html($units['discounts'][$key] ?? '');
				}
			}
		}

		foreach ($product_options as $option) {
			if ($product_id && !isset($product_info['override']['variant'][$option['product_option_id']])) {
				$product_option_value_data = [];

				foreach ($option['product_option_value'] as $option_value) {
					if (!$option_value['subtract'] || ($option_value['quantity'] > 0)) {
						if ((($this->config->get('config_customer_price') && $this->customer->isLogged()) || !$this->config->get('config_customer_price')) && (float)$option_value['price']) {
							$price = $this->currency->format($this->tax->calculate($option_value['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
						} else {
							$price = false;
						}

						if ($option_value['image'] && is_file(DIR_IMAGE . html_entity_decode($option_value['image'], ENT_QUOTES, 'UTF-8'))) {
							$image = $option_value['image'];
						} else {
							$image = '';
						}

						$product_option_value_data[] = [
							'image' => $this->model_tool_image->resize($image, 50, 50),
							'price' => $price
						] + $option_value;
					}
				}

				$data['options'][] = ['product_option_value' => $product_option_value_data] + $option;
			}
		}

		$data['subscription_plans'] = [];

		foreach ($subscriptions as $result) {
			$description = '';

			if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
				if ($result['duration']) {
					$price = ($product_info['special'] ?: $product_info['price']) / $result['duration'];
				} else {
					$price = ($product_info['special'] ?: $product_info['price']);
				}

				$price = $this->currency->format($this->tax->calculate($price, $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
				$cycle = $result['cycle'];
				$frequency = $this->language->get('text_' . $result['frequency']);
				$duration = $result['duration'];

				if ($duration) {
					$description = sprintf($this->language->get('text_subscription_duration'), $price, $cycle, $frequency, $duration);
				} else {
					$description = sprintf($this->language->get('text_subscription_cancel'), $price, $cycle, $frequency);
				}
			}

			$data['subscription_plans'][] = ['description' => $description] + $result;
		}

		if ($product_info['minimum']) {
			$data['minimum'] = $product_info['minimum'];
		} else {
			$data['minimum'] = 1;
		}

		$data['share'] = $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id);

		$data['attribute_groups'] = $this->model_catalog_product->getAttributes($product_id);

		// Who makes it and what is dangerous about it, the guarantee of the maker and the one of the law
		$this->load->model('catalog/safety');

		$safety = $this->model_catalog_safety->getSafety($product_info);

		$data['safety'] = $this->load->controller('product/safety', $product_info);
		$data['safety_link'] = '/' . ltrim((string)($this->request->server['REQUEST_URI'] ?? ''), '/');
		$data['guarantee'] = $this->feature->on('guarantee_label', 'product') ? $this->load->controller('product/guarantee.label', $safety['guarantee']) : '';
		$data['guarantee_notice'] = $product_info['shipping'] && $this->feature->on('guarantee_notice', 'product') ? $this->load->controller('product/guarantee.notice', true) : '';

		// Called back, or a safety warning. While it is not for sale there is no button.
		$data['recall'] = $this->load->controller('information/recall.product', $product_id);
		$data['stopped'] = !empty($product_info['recall_id']) || (!$this->feature->on('subscription') && $this->model_catalog_product->hasSubscriptions($product_id));

		$data['tags'] = [];

		if ($product_info['tag']) {
			$tags = explode(',', $product_info['tag']);

			foreach ($tags as $tag) {
				$data['tags'][] = [
					'tag'  => trim($tag),
					'href' => $this->url->link('product/search', 'language=' . $this->config->get('config_language') . '&tag=' . trim($tag))
				];
			}
		}

		$data['product_info'] = $product_info;

		return $data;
	}

	/**
	 * Unit
	 *
	 * The price of one kilogram, litre or piece for the chosen options and quantity
	 *
	 * @return void
	 */
	public function unit(): void {
		$this->load->model('catalog/product');

		$option = $this->request->post['option'] ?? [];

		$json = $this->units((int)($this->request->post['product_id'] ?? 0), (int)($this->request->post['quantity'] ?? 1), is_array($option) ? array_filter($option) : [], (int)($this->request->post['subscription_plan_id'] ?? 0));

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * What is in the package and the price of one kilogram, litre or piece, as in the cart
	 *
	 * @param int                  $product_id
	 * @param int                  $quantity
	 * @param array<string, mixed> $option
	 * @param int                  $subscription_plan_id
	 *
	 * @return array{text: string, contents: string, discounts: array<int, string>} with one price for each quantity discount
	 */
	private function units(int $product_id, int $quantity, array $option = [], int $subscription_plan_id = 0): array {
		$line = $this->cart->quote($product_id, $quantity, $option, $subscription_plan_id);

		if (!$line) {
			return ['text' => '', 'contents' => '', 'discounts' => []];
		}

		$unit_price = new \Fcommerce\System\Library\UnitPrice($this->registry, 'product');

		$text = static fn (array $line): string => $unit_price->text((float)$line['price'], (int)$line['tax_class_id'], (float)$line['contents'], $line['contents_unit']);

		$totals = array_map('intval', array_column($this->model_catalog_product->getDiscounts($product_id), 'quantity'));

		return [
			'text'      => $text($line),
			'contents'  => $unit_price->contents((float)$line['contents'], $line['contents_unit']),
			'discounts' => $totals ? array_map($text, $this->cart->quotes($product_id, $totals, 1, $option, $subscription_plan_id)) : []
		];
	}

	/**
	 * A theme with a product page of its own from before 3.1 does not have these. They get a place that every theme has.
	 *
	 * @param string               $output the page
	 * @param array<string, mixed> $data   what it was made with
	 *
	 * @return string
	 */
	private function complete(string $output, array $data): string {
		$missing = false;

		if ($data['unit_price'] && !str_contains($output, 'data-fc-unit-price')) {
			$data[$data['special'] ? 'special' : 'price'] .= ' ' . $data['unit_price'];

			foreach ($data['discounts'] as $key => $discount) {
				$data['discounts'][$key]['price'] .= ' ' . $discount['unit_price'];
			}

			$missing = true;
		}

		if ($data['recall'] && !str_contains($output, 'data-fc-recall-notice')) {
			$data['content_top'] = $data['recall'] . $data['content_top'];

			$missing = true;
		}

		$extra = '';

		foreach (['guarantee' => 'data-fc-garan', 'guarantee_notice' => 'data-fc-guarantee', 'safety' => 'id="product-safety"'] as $key => $mark) {
			if ($data[$key] && !str_contains($output, $mark)) {
				$extra .= $data[$key];
			}
		}

		if ($extra) {
			$data['content_bottom'] = $extra . $data['content_bottom'];

			$missing = true;
		}

		return $missing ? $this->load->view('product/product', $data) : $output;
	}

	/**
	 * Check to make sure that none of the required product options is without stock
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return bool
	 */
	protected function hasRequiredOptionsWithoutStock(array $product_info): bool {
		if ($product_info['master_id']) {
			$master_id = (int)$product_info['master_id'];
		} else {
			$master_id = (int)$product_info['product_id'];
		}

		$product_options = $this->model_catalog_product->getOptions($master_id);

		foreach ($product_options as $product_option) {
			if (!$product_option['required']) {
				continue;
			}
			$product_option_id = $product_option['product_option_id'];

			$has_stock = false;

			$type = $product_option['type'];
			if ($type == 'select' || $type == 'radio' || $type == 'checkbox') {
				foreach ($product_option['product_option_value'] as $product_option_value) {
					$product_option_value_id = $product_option_value['product_option_value_id'];
					if (!empty($product_info['override']['variant'][$product_option_id])) {
						if (!isset($product_info['variant'][$product_option_id])) {
							// option value is not used in variant product
							continue;
						}
						$value = $product_info['variant'][$product_option_id];
						if (!is_array($value)) {
							$value = [$value];
						}
						if (!in_array($product_option_value_id, $value)) {
							// option value is not used in variant product
							continue;
						}
					}
					if (!$product_option_value['subtract']) {
						// at least one required product option value can still be chosen
						$has_stock = true;
						break;
					}
					if ($product_option_value['quantity'] > 0) {
						// at least one required product option value still has some stock
						$has_stock = true;
						break;
					}
				}
				if (!$has_stock) {
					return true;
				}
			} else {
				$has_stock = true;
			}

			if (!$has_stock) {
				return true;
			}
		}

		return false;
	}
}
