<?php
namespace Fcommerce\Admin\Controller\Catalog;
/**
 * Class Product
 *
 * Can be loaded using $this->load->controller('catalog/product');
 *
 * @package Fcommerce\Admin\Controller\Catalog
 */
class Product extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('catalog/product');

		if (isset($this->request->get['filter_name'])) {
			$filter_name = $this->request->get['filter_name'];
		} else {
			$filter_name = '';
		}

		if (isset($this->request->get['filter_model'])) {
			$filter_model = $this->request->get['filter_model'];
		} else {
			$filter_model = '';
		}

		if (isset($this->request->get['filter_category_id'])) {
			$filter_category_id = $this->request->get['filter_category_id'];
		} else {
			$filter_category_id = '';
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$filter_manufacturer_id = $this->request->get['filter_manufacturer_id'];
		} else {
			$filter_manufacturer_id = '';
		}

		if (isset($this->request->get['filter_price_from'])) {
			$filter_price_from = $this->request->get['filter_price_from'];
		} else {
			$filter_price_from = '';
		}

		if (isset($this->request->get['filter_price_to'])) {
			$filter_price_to = $this->request->get['filter_price_to'];
		} else {
			$filter_price_to = '';
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$filter_quantity_from = $this->request->get['filter_quantity_from'];
		} else {
			$filter_quantity_from = '';
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$filter_quantity_to = $this->request->get['filter_quantity_to'];
		} else {
			$filter_quantity_to = '';
		}

		if (isset($this->request->get['filter_status'])) {
			$filter_status = $this->request->get['filter_status'];
		} else {
			$filter_status = '';
		}

		// contents or safety: what the product still needs
		$filter_missing = in_array($this->request->get['filter_missing'] ?? '', ['contents', 'safety'], true) ? $this->request->get['filter_missing'] : '';

		$this->document->setTitle($this->language->get('heading_title'));

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$url .= '&filter_manufacturer_id=' . $this->request->get['filter_manufacturer_id'];
		}

		if (isset($this->request->get['filter_price_from'])) {
			$url .= '&filter_price_from=' . $this->request->get['filter_price_from'];
		}

		if (isset($this->request->get['filter_price_to'])) {
			$url .= '&filter_price_to=' . $this->request->get['filter_price_to'];
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$url .= '&filter_quantity_from=' . $this->request->get['filter_quantity_from'];
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$url .= '&filter_quantity_to=' . $this->request->get['filter_quantity_to'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (!empty($this->request->get['filter_low'])) {
			$url .= '&filter_low=1';
		}

		if (isset($this->request->get['filter_missing']) && is_string($this->request->get['filter_missing'])) {
			$url .= '&filter_missing=' . urlencode($this->request->get['filter_missing']);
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

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['add'] = $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['copy'] = $this->url->link('catalog/product.copy', 'user_token=' . $this->session->data['user_token']);
		$data['delete'] = $this->url->link('catalog/product.delete', 'user_token=' . $this->session->data['user_token']);
		$data['contents'] = $this->url->link('catalog/product.contents', 'user_token=' . $this->session->data['user_token']);
		$data['units'] = $this->units();
		$data['import'] = $this->user->hasPermission('access', 'catalog/import') ? $this->url->link('catalog/import', 'user_token=' . $this->session->data['user_token']) : '';

		$data['list'] = $this->load->controller('catalog/product.getList');

		$data['filter_name'] = $filter_name;
		$data['filter_model'] = $filter_model;
		$data['filter_category_id'] = $filter_category_id;
		$data['filter_manufacturer_id'] = $filter_manufacturer_id;
		$data['filter_price_from'] = $filter_price_from;
		$data['filter_price_to'] = $filter_price_to;
		$data['filter_quantity_from'] = $filter_quantity_from;
		$data['filter_quantity_to'] = $filter_quantity_to;
		$data['filter_status'] = $filter_status;
		$data['filter_missing'] = $filter_missing;
		$data['filter_low'] = !empty($this->request->get['filter_low']);
		$data['filter_category'] = '';
		$data['filter_manufacturer'] = '';

		// Category
		if (!empty($filter_category_id)) {
			$this->load->model('catalog/category');

			$category_info = $this->model_catalog_category->getCategory($filter_category_id);

			$data['filter_category'] = !empty($category_info['name']) ? (!empty($category_info['path']) ? implode(' > ', [$category_info['path'], $category_info['name']]) : $category_info['name']) : '';
		}

		// Manufacturer
		if (!empty($filter_manufacturer_id)) {
			$this->load->model('catalog/manufacturer');

			$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($filter_manufacturer_id);

			$data['filter_manufacturer'] = !empty($manufacturer_info['name']) ? $manufacturer_info['name'] : '';
		}

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/product', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('catalog/product');

		$this->response->setOutput($this->load->controller('catalog/product.getList'));
	}

	/**
	 * @return string
	 */
	public function getList(): string {
		if (isset($this->request->get['filter_name'])) {
			$filter_name = $this->request->get['filter_name'];
		} else {
			$filter_name = '';
		}

		if (isset($this->request->get['filter_model'])) {
			$filter_model = $this->request->get['filter_model'];
		} else {
			$filter_model = '';
		}

		if (isset($this->request->get['filter_category_id'])) {
			$filter_category_id = $this->request->get['filter_category_id'];
		} else {
			$filter_category_id = '';
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$filter_manufacturer_id = $this->request->get['filter_manufacturer_id'];
		} else {
			$filter_manufacturer_id = '';
		}

		if (isset($this->request->get['filter_price_from'])) {
			$filter_price_from = $this->request->get['filter_price_from'];
		} else {
			$filter_price_from = '';
		}

		if (isset($this->request->get['filter_price_to'])) {
			$filter_price_to = $this->request->get['filter_price_to'];
		} else {
			$filter_price_to = '';
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$filter_quantity_from = $this->request->get['filter_quantity_from'];
		} else {
			$filter_quantity_from = '';
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$filter_quantity_to = $this->request->get['filter_quantity_to'];
		} else {
			$filter_quantity_to = '';
		}

		if (isset($this->request->get['filter_status'])) {
			$filter_status = $this->request->get['filter_status'];
		} else {
			$filter_status = '';
		}

		// contents or safety: what the product still needs
		$filter_missing = in_array($this->request->get['filter_missing'] ?? '', ['contents', 'safety'], true) ? $this->request->get['filter_missing'] : '';

		if (isset($this->request->get['sort'])) {
			$sort = (string)$this->request->get['sort'];
		} else {
			$sort = 'pd.name';
		}

		if (isset($this->request->get['order'])) {
			$order = (string)$this->request->get['order'];
		} else {
			$order = 'ASC';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$url .= '&filter_manufacturer_id=' . $this->request->get['filter_manufacturer_id'];
		}

		if (isset($this->request->get['filter_price_from'])) {
			$url .= '&filter_price_from=' . $this->request->get['filter_price_from'];
		}

		if (isset($this->request->get['filter_price_to'])) {
			$url .= '&filter_price_to=' . $this->request->get['filter_price_to'];
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$url .= '&filter_quantity_from=' . $this->request->get['filter_quantity_from'];
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$url .= '&filter_quantity_to=' . $this->request->get['filter_quantity_to'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (!empty($this->request->get['filter_low'])) {
			$url .= '&filter_low=1';
		}

		if (isset($this->request->get['filter_missing']) && is_string($this->request->get['filter_missing'])) {
			$url .= '&filter_missing=' . urlencode($this->request->get['filter_missing']);
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['action'] = $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . $url);

		// Product
		$data['products'] = [];

		$filter_data = [
			'filter_name'            => $filter_name,
			'filter_model'           => $filter_model,
			'filter_category_id'     => $filter_category_id,
			'filter_manufacturer_id' => $filter_manufacturer_id,
			'filter_price_from'      => $filter_price_from,
			'filter_price_to'        => $filter_price_to,
			'filter_quantity_from'   => $filter_quantity_from,
			'filter_quantity_to'     => $filter_quantity_to,
			'filter_status'          => $filter_status,
			'filter_missing'         => $filter_missing,
			'filter_low'             => !empty($this->request->get['filter_low']),
			'sort'                   => $sort,
			'order'                  => $order,
			'start'                  => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit'                  => $this->config->get('config_pagination_admin')
		];

		$this->load->model('catalog/product');

		// Image
		$this->load->model('tool/image');

		$results = $this->model_catalog_product->getProducts($filter_data);

		foreach ($results as $result) {
			if ($result['image'] && is_file(DIR_IMAGE . html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8'))) {
				$image = $result['image'];
			} else {
				$image = 'no_image.png';
			}

			$special = '';

			$product_discounts = $this->model_catalog_product->getDiscounts($result['product_id'], true);

			foreach ($product_discounts as $product_discount) {
				// A price for ten pieces is not a sale
				if ($product_discount['special'] && $product_discount['quantity'] == 1 && $product_discount['customer_group_id'] == $this->config->get('config_customer_group_id') && ($product_discount['date_start'] == '0000-00-00' || strtotime($product_discount['date_start']) < time()) && ($product_discount['date_end'] == '0000-00-00' || strtotime($product_discount['date_end']) > time())) {
					switch ($product_discount['type']) {
						case 'P':
							$price = $result['price'] - ($result['price'] * ($product_discount['price'] / 100));
							break;
						case 'S':
							$price = $result['price'] - $product_discount['price'];
							break;
						case 'F':
						default:
							$price = $product_discount['price'];
							break;
					}

					$special = $this->currency->format($price, $this->config->get('config_currency'));
					break;
				}
			}

			$data['products'][] = [
				'image'   => $this->model_tool_image->resize($image, 40, 40),
				'price'   => $this->currency->format($result['price'], $this->config->get('config_currency')),
				'special' => $special,
				'edit'    => $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $result['product_id'] . ($result['master_id'] ? '&master_id=' . $result['master_id'] : '') . $url),
				'variant' => (!$result['master_id'] ? $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&master_id=' . $result['product_id'] . $url) : '')
			] + $result;
		}

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$url .= '&filter_manufacturer_id=' . $this->request->get['filter_manufacturer_id'];
		}

		if (isset($this->request->get['filter_price_from'])) {
			$url .= '&filter_price_from=' . $this->request->get['filter_price_from'];
		}

		if (isset($this->request->get['filter_price_to'])) {
			$url .= '&filter_price_to=' . $this->request->get['filter_price_to'];
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$url .= '&filter_quantity_from=' . $this->request->get['filter_quantity_from'];
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$url .= '&filter_quantity_to=' . $this->request->get['filter_quantity_to'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (!empty($this->request->get['filter_low'])) {
			$url .= '&filter_low=1';
		}

		if (isset($this->request->get['filter_missing']) && is_string($this->request->get['filter_missing'])) {
			$url .= '&filter_missing=' . urlencode($this->request->get['filter_missing']);
		}

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		$data['sort_name'] = $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . '&sort=pd.name' . $url);
		$data['sort_model'] = $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . '&sort=p.model' . $url);
		$data['sort_price'] = $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . '&sort=p.price' . $url);
		$data['sort_quantity'] = $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . '&sort=p.quantity' . $url);
		$data['sort_order'] = $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . '&sort=p.sort_order' . $url);

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$url .= '&filter_manufacturer_id=' . $this->request->get['filter_manufacturer_id'];
		}

		if (isset($this->request->get['filter_price_from'])) {
			$url .= '&filter_price_from=' . $this->request->get['filter_price_from'];
		}

		if (isset($this->request->get['filter_price_to'])) {
			$url .= '&filter_price_to=' . $this->request->get['filter_price_to'];
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$url .= '&filter_quantity_from=' . $this->request->get['filter_quantity_from'];
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$url .= '&filter_quantity_to=' . $this->request->get['filter_quantity_to'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (!empty($this->request->get['filter_low'])) {
			$url .= '&filter_low=1';
		}

		if (isset($this->request->get['filter_missing']) && is_string($this->request->get['filter_missing'])) {
			$url .= '&filter_missing=' . urlencode($this->request->get['filter_missing']);
		}

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		$product_total = $this->model_catalog_product->getTotalProducts($filter_data);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $product_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('catalog/product.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($product_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($product_total - $this->config->get('config_pagination_admin'))) ? $product_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $product_total, ceil($product_total / $this->config->get('config_pagination_admin')));

		$data['sort'] = $sort;
		$data['order'] = $order;

		return $this->load->view('catalog/product_list', $data);
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('catalog/product');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->document->addScript('view/javascript/ckeditor/ckeditor.js');
		$this->document->addScript('view/javascript/ckeditor/adapters/jquery.js');

		$data['text_form'] = !isset($this->request->get['product_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), $this->config->get('config_file_max_size'));

		$data['config_file_max_size'] = ((int)$this->config->get('config_file_max_size') * 1024 * 1024);

		if (isset($this->request->get['master_id'])) {
			$this->load->model('catalog/product');

			$url = $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $this->request->get['master_id']);

			$data['text_variant'] = sprintf($this->language->get('text_variant'), $url, $url);
		} else {
			$data['text_variant'] = '';
		}

		$url = '';

		if (isset($this->request->get['master_id'])) {
			$url .= '&master_id=' . $this->request->get['master_id'];
		}

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$url .= '&filter_manufacturer_id=' . $this->request->get['filter_manufacturer_id'];
		}

		if (isset($this->request->get['filter_price_from'])) {
			$url .= '&filter_price_from=' . $this->request->get['filter_price_from'];
		}

		if (isset($this->request->get['filter_price_to'])) {
			$url .= '&filter_price_to=' . $this->request->get['filter_price_to'];
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$url .= '&filter_quantity_from=' . $this->request->get['filter_quantity_from'];
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$url .= '&filter_quantity_to=' . $this->request->get['filter_quantity_to'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (!empty($this->request->get['filter_low'])) {
			$url .= '&filter_low=1';
		}

		if (isset($this->request->get['filter_missing']) && is_string($this->request->get['filter_missing'])) {
			$url .= '&filter_missing=' . urlencode($this->request->get['filter_missing']);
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

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['filter_manufacturer_id'])) {
			$url .= '&filter_manufacturer_id=' . $this->request->get['filter_manufacturer_id'];
		}

		if (isset($this->request->get['filter_price_from'])) {
			$url .= '&filter_price_from=' . $this->request->get['filter_price_from'];
		}

		if (isset($this->request->get['filter_price_to'])) {
			$url .= '&filter_price_to=' . $this->request->get['filter_price_to'];
		}

		if (isset($this->request->get['filter_quantity_from'])) {
			$url .= '&filter_quantity_from=' . $this->request->get['filter_quantity_from'];
		}

		if (isset($this->request->get['filter_quantity_to'])) {
			$url .= '&filter_quantity_to=' . $this->request->get['filter_quantity_to'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (!empty($this->request->get['filter_low'])) {
			$url .= '&filter_low=1';
		}

		if (isset($this->request->get['filter_missing']) && is_string($this->request->get['filter_missing'])) {
			$url .= '&filter_missing=' . urlencode($this->request->get['filter_missing']);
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

		$data['save'] = $this->url->link('catalog/product.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['upload'] = $this->url->link('tool/upload.upload', 'user_token=' . $this->session->data['user_token']);

		if (isset($this->request->get['product_id'])) {
			$data['product_id'] = (int)$this->request->get['product_id'];
		} else {
			$data['product_id'] = 0;
		}

		// If the product_id is the master_id, we need to get the variant info
		if (isset($this->request->get['product_id'])) {
			$product_id = (int)$this->request->get['product_id'];
		} elseif (isset($this->request->get['master_id'])) {
			$product_id = (int)$this->request->get['master_id'];
		} else {
			$product_id = 0;
		}

		if ($product_id) {
			$this->load->model('catalog/product');

			$product_info = $this->model_catalog_product->getProduct($product_id);
		}

		if (isset($this->request->get['master_id'])) {
			$data['master_id'] = (int)$this->request->get['master_id'];
		} elseif (!empty($product_info)) {
			$data['master_id'] = $product_info['master_id'];
		} else {
			$data['master_id'] = 0;
		}

		// Language
		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		if (!empty($product_info)) {
			$data['product_description'] = $this->model_catalog_product->getDescriptions($product_id);
		} else {
			$data['product_description'] = [];
		}

		if (!empty($product_info)) {
			$data['model'] = $product_info['model'];
		} else {
			$data['model'] = '';
		}

		// Product Identifiers
		$this->load->model('catalog/identifier');

		$data['identifiers'] = $this->model_catalog_identifier->getIdentifiers();

		// Filter
		if (!empty($product_info)) {
			$data['product_codes'] = $this->model_catalog_product->getCodes($product_id);
		} else {
			$data['product_codes'] = [];
		}

		if (!empty($product_info)) {
			$data['price'] = $product_info['price'];
		} else {
			$data['price'] = '';
		}

		// Tax Class
		$this->load->model('localisation/tax_class');

		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		if (!empty($product_info)) {
			$data['tax_class_id'] = $product_info['tax_class_id'];
		} else {
			$data['tax_class_id'] = 0;
		}

		if (!empty($product_info)) {
			$data['quantity'] = $product_info['quantity'];
			$data['low_threshold'] = $product_info['low_threshold'];
		} else {
			$data['quantity'] = 1;
		}

		if (!empty($product_info)) {
			$data['minimum'] = $product_info['minimum'];
		} else {
			$data['minimum'] = 1;
		}

		if (!empty($product_info)) {
			$data['subtract'] = $product_info['subtract'];
		} else {
			$data['subtract'] = 1;
		}

		// Stock Status
		$this->load->model('localisation/stock_status');

		$data['stock_statuses'] = $this->model_localisation_stock_status->getStockStatuses();

		if (!empty($product_info)) {
			$data['stock_status_id'] = $product_info['stock_status_id'];
		} else {
			$data['stock_status_id'] = 0;
		}

		if (!empty($product_info)) {
			$data['location'] = $product_info['location'];
		} else {
			$data['location'] = '';
		}

		if (!empty($product_info)) {
			$data['date_available'] = ($product_info['date_available'] != '0000-00-00') ? $product_info['date_available'] : '';
		} else {
			$data['date_available'] = date('Y-m-d');
		}

		if (!empty($product_info)) {
			$data['shipping'] = $product_info['shipping'];
		} else {
			$data['shipping'] = 1;
		}

		if (!empty($product_info)) {
			$data['length'] = $product_info['length'];
		} else {
			$data['length'] = '';
		}

		if (!empty($product_info)) {
			$data['width'] = $product_info['width'];
		} else {
			$data['width'] = '';
		}

		if (!empty($product_info)) {
			$data['height'] = $product_info['height'];
		} else {
			$data['height'] = '';
		}

		// Length Class
		$this->load->model('localisation/length_class');

		$data['length_classes'] = $this->model_localisation_length_class->getLengthClasses();

		if (!empty($product_info)) {
			$data['length_class_id'] = $product_info['length_class_id'];
		} else {
			$data['length_class_id'] = (int)$this->config->get('config_length_class_id');
		}

		// Weight Class
		if (!empty($product_info)) {
			$data['weight'] = $product_info['weight'];
		} else {
			$data['weight'] = '';
		}

		$this->load->model('localisation/weight_class');

		$data['weight_classes'] = $this->model_localisation_weight_class->getWeightClasses();

		if (!empty($product_info)) {
			$data['weight_class_id'] = $product_info['weight_class_id'];
		} else {
			$data['weight_class_id'] = (int)$this->config->get('config_weight_class_id');
		}

		// Contents, for the price per unit
		$data['contents'] = !empty($product_info) && (float)$product_info['contents'] ? (float)$product_info['contents'] : '';
		$data['contents_unit'] = $product_info['contents_unit'] ?? '';
		$data['units'] = $this->units();

		// Safety
		$data['safety'] = $this->getSafety((int)$data['product_id'], (int)$data['master_id']);

		if (!empty($product_info)) {
			$data['status'] = $product_info['status'];
		} else {
			$data['status'] = true;
		}

		if (!empty($product_info)) {
			$data['sort_order'] = $product_info['sort_order'];
		} else {
			$data['sort_order'] = 1;
		}

		// Manufacturer
		$this->load->model('catalog/manufacturer');

		if (!empty($product_info)) {
			$data['manufacturer_id'] = $product_info['manufacturer_id'];
		} else {
			$data['manufacturer_id'] = 0;
		}

		if (!empty($product_info)) {
			$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($product_info['manufacturer_id']);

			if ($manufacturer_info) {
				$data['manufacturer'] = $manufacturer_info['name'];
			} else {
				$data['manufacturer'] = '';
			}
		} else {
			$data['manufacturer'] = '';
		}

		// Category
		$this->load->model('catalog/category');

		if ($product_id) {
			$categories = $this->model_catalog_product->getCategories($product_id);
		} else {
			$categories = [];
		}

		$data['product_categories'] = [];

		foreach ($categories as $category_id) {
			$category_info = $this->model_catalog_category->getCategory($category_id);

			if ($category_info) {
				$data['product_categories'][] = ['name' => ($category_info['path'] ? $category_info['path'] . ' &gt; ' . $category_info['name'] : $category_info['name'])] + $category_info;
			}
		}

		// Filter
		$this->load->model('catalog/filter');

		if (!empty($product_info)) {
			$filters = $this->model_catalog_product->getFilters($product_id);
		} else {
			$filters = [];
		}

		$data['product_filters'] = [];

		foreach ($filters as $filter_id) {
			$filter_info = $this->model_catalog_filter->getFilter($filter_id);

			if ($filter_info) {
				$data['product_filters'][] = ['name' => $filter_info['group'] . ' &gt; ' . $filter_info['name']] + $filter_info;
			}
		}

		// Stores
		$stores = [];

		$stores[] = [
			'store_id' => 0,
			'name'     => $this->config->get('config_name')
		];

		$this->load->model('setting/store');

		$data['stores'] = array_merge($stores, $this->model_setting_store->getStores());

		if ($product_id) {
			$data['product_store'] = $this->model_catalog_product->getStores($product_id);
		} else {
			$data['product_store'] = [0];
		}

		// Download
		$this->load->model('catalog/download');

		if ($product_id) {
			$product_downloads = $this->model_catalog_product->getDownloads($product_id);
		} else {
			$product_downloads = [];
		}

		$data['product_downloads'] = [];

		foreach ($product_downloads as $download_id) {
			$download_info = $this->model_catalog_download->getDownload($download_id);

			if ($download_info) {
				$data['product_downloads'][] = $download_info;
			}
		}

		// Related
		if ($product_id) {
			$product_relateds = $this->model_catalog_product->getRelated($product_id);
		} else {
			$product_relateds = [];
		}

		$data['product_relateds'] = [];

		foreach ($product_relateds as $related_id) {
			$related_info = $this->model_catalog_product->getProduct($related_id);

			if ($related_info) {
				$data['product_relateds'][] = $related_info;
			}
		}

		// Attribute
		$this->load->model('catalog/attribute');

		if ($product_id) {
			$product_attributes = $this->model_catalog_product->getAttributes($product_id);
		} else {
			$product_attributes = [];
		}

		$data['product_attributes'] = [];

		foreach ($product_attributes as $product_attribute) {
			$attribute_info = $this->model_catalog_attribute->getAttribute($product_attribute['attribute_id']);

			if ($attribute_info) {
				$data['product_attributes'][] = ['name' => $attribute_info['name']] + $product_attribute;
			}
		}

		// Customer Group
		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		// Option
		$this->load->model('catalog/option');

		if ($product_id) {
			$product_options = $this->model_catalog_product->getOptions($product_id);
		} else {
			$product_options = [];
		}

		$this->load->model('tool/image');

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', (int)$this->config->get('config_image_default_width'), (int)$this->config->get('config_image_default_height'));

		$data['product_options'] = [];

		foreach ($product_options as $product_option) {
			$product_option_value_data = [];

			if (isset($product_option['product_option_value'])) {
				foreach ($product_option['product_option_value'] as $product_option_value) {
					$option_value_info = $this->model_catalog_option->getValue($product_option_value['option_value_id']);

					if ($option_value_info) {
						$product_option_value_data[] = [
							'name'   => $option_value_info['name'],
							'points' => round($product_option_value['points']),
							'weight' => (float)$product_option_value['weight'],
							'contents' => (float)$product_option_value['contents'] ?: '',
							'contents_name' => (float)$product_option_value['contents'] ? (float)$product_option_value['contents'] . ' ' . ($data['units'][$product_option_value['contents_unit']] ?? '') : ''
						] + $product_option_value;
					}
				}
			}

			$data['product_options'][] = [
				'product_option_value' => $product_option_value_data,
				'value'                => $product_option['value'] ?? '',
			] + $product_option;
		}

		$data['option_values'] = [];

		foreach ($data['product_options'] as $product_option) {
			if (in_array($product_option['type'], ['select', 'radio', 'checkbox'])) {
				if (!isset($data['option_values'][$product_option['option_id']])) {
					$data['option_values'][$product_option['option_id']] = $this->model_catalog_option->getValues($product_option['option_id']);
				}
			}
		}

		// Variants
		if (!empty($product_info)) {
			$data['variant'] = $product_info['variant'];
		} else {
			$data['variant'] = [];
		}

		// Overrides
		if (!empty($product_info)) {
			$data['override'] = $product_info['override'];
		} else {
			$data['override'] = [];
		}

		$data['options'] = [];

		if (isset($this->request->get['master_id'])) {
			$product_options = $this->model_catalog_product->getOptions($this->request->get['master_id']);

			foreach ($product_options as $product_option) {
				$product_option_value_data = [];

				foreach ($product_option['product_option_value'] as $product_option_value) {
					$option_value_info = $this->model_catalog_option->getValue($product_option_value['option_value_id']);

					if ($option_value_info) {
						if ($option_value_info['image'] && is_file(DIR_IMAGE . html_entity_decode($option_value_info['image'], ENT_QUOTES, 'UTF-8'))) {
							$image = $option_value_info['image'];
						} else {
							$image = 'no_image.png';
						}

						$product_option_value_data[] = [
							'name'  => $option_value_info['name'],
							'image' => $this->model_tool_image->resize($image, 50, 50),
							'price' => (float)$product_option_value['price'] ? $product_option_value['price'] : false,
						] + $product_option_value;
					}
				}

				$option_info = $this->model_catalog_option->getOption($product_option['option_id']);

				$data['options'][] = [
					'product_option_value' => $product_option_value_data,
					'name'                 => $option_info['name'],
					'type'                 => $option_info['type'],
					'value'                => !empty($data['variant'][$product_option['product_option_id']]) ? $product_option['value'] : ''
				] + $product_option;
			}
		}

		// Subscription Plan
		$this->load->model('catalog/subscription_plan');

		$data['subscription_plans'] = $this->model_catalog_subscription_plan->getSubscriptionPlans();

		if ($product_id) {
			$data['product_subscriptions'] = $this->model_catalog_product->getSubscriptions($product_id);
		} else {
			$data['product_subscriptions'] = [];
		}

		// Discount
		if ($product_id) {
			$product_discounts = $this->model_catalog_product->getDiscounts($product_id);
		} else {
			$product_discounts = [];
		}

		$data['product_discounts'] = [];

		foreach ($product_discounts as $product_discount) {
			$data['product_discounts'][] = [
				'date_start' => ($product_discount['date_start'] != '0000-00-00' ? $product_discount['date_start'] : ''),
				'date_end'   => ($product_discount['date_end'] != '0000-00-00' ? $product_discount['date_end'] : '')
			] + $product_discount;
		}

		// Price history, of the group that visitors have
		$data['price_history'] = [];
		$data['price_sale'] = '';

		if ($product_id) {
			$customer_group_id = (int)$this->config->get('config_customer_group_id');
			$history = new \Fcommerce\System\Library\PriceHistory($this->registry);

			foreach ($history->getHistory($product_id, $customer_group_id) as $row) {
				$data['price_history'][] = [
					'price'      => $this->currency->format((float)$row['price'], $this->config->get('config_currency')),
					'date_start' => date($this->language->get('datetime_format'), strtotime($row['date_start'])),
					'date_end'   => $row['date_end'] ? date($this->language->get('datetime_format'), strtotime($row['date_end'])) : ''
				];
			}

			// What the shop shows for the sale of now
			$price = $history->getPrice($product_id, $customer_group_id);

			if ($this->config->get('config_price_lowest') && $price && (float)$price['special'] > 0) {
				$lowest = $history->lowest([$product_id => round((float)$price['special'], 4)], $customer_group_id)[$product_id] ?? null;
				$shown = \Fcommerce\System\Library\PriceHistory::compare($price['price'], (float)$price['special'], $lowest);

				if ($lowest === null) {
					$data['price_sale'] = $this->language->get('text_price_unknown');
				} elseif ($shown['sale'] === null) {
					$data['price_sale'] = sprintf($this->language->get('text_price_no_sale'), $this->currency->format((float)$lowest, $this->config->get('config_currency')));
				} elseif (abs($shown['price'] - $price['price']) >= 0.0001) {
					$data['price_sale'] = sprintf($this->language->get('text_price_sale'), $this->currency->format($shown['price'], $this->config->get('config_currency')));
				}
			}
		}

		// Image
		if (!empty($product_info)) {
			$data['image'] = $product_info['image'];
		} else {
			$data['image'] = '';
		}

		if ($data['image'] && is_file(DIR_IMAGE . html_entity_decode($data['image'], ENT_QUOTES, 'UTF-8'))) {
			$data['thumb'] = $this->model_tool_image->resize($data['image'], (int)$this->config->get('config_image_default_width'), (int)$this->config->get('config_image_default_height'));
		} else {
			$data['thumb'] = $data['placeholder'];
		}

		// Images
		if ($product_id) {
			$product_images = $this->model_catalog_product->getImages($product_id);
		} else {
			$product_images = [];
		}

		$data['product_images'] = [];

		foreach ($product_images as $product_image) {
			if ($product_image['image'] && is_file(DIR_IMAGE . html_entity_decode($product_image['image'], ENT_QUOTES, 'UTF-8'))) {
				$image = $product_image['image'];
				$thumb = $product_image['image'];
			} else {
				$image = '';
				$thumb = 'no_image.png';
			}

			$data['product_images'][] = [
				'image' => $image,
				'thumb' => $this->model_tool_image->resize($thumb, (int)$this->config->get('config_image_default_width'), (int)$this->config->get('config_image_default_height')),
			] + $product_image;
		}

		// Points
		if (!empty($product_info)) {
			$data['points'] = $product_info['points'];
		} else {
			$data['points'] = '';
		}

		// Rewards
		if ($product_id) {
			$data['product_reward'] = $this->model_catalog_product->getRewards($product_id);
		} else {
			$data['product_reward'] = [];
		}

		// SEO
		if ($product_id) {
			$this->load->model('design/seo_url');

			$data['product_seo_url'] = $this->model_design_seo_url->getSeoUrlsByKeyValue('product_id', (string)$product_id);
		} else {
			$data['product_seo_url'] = [];
		}

		// Layout
		$this->load->model('design/layout');

		$data['layouts'] = $this->model_design_layout->getLayouts();

		if ($product_id) {
			$data['product_layout'] = $this->model_catalog_product->getLayouts($product_id);
		} else {
			$data['product_layout'] = [];
		}

		// A page of its own in the Page Builder
		$data['builder'] = '';

		if ($product_id && $this->feature->on('product_page') && $this->user->hasPermission('access', 'design/page_builder')) {
			$this->load->model('design/page_builder');

			$token = 'user_token=' . $this->session->data['user_token'];
			$names = [];

			// With more than one store there can be more than one
			foreach ($this->model_design_page_builder->getTemplatesByTarget('product', 'product', $product_id) as $template) {
				$names[] = '<a href="' . $this->url->link('design/page_builder.edit', $token . '&kind=product&target_id=' . $template['template_id'] . '&product_id=' . $product_id) . '" class="alert-link">' . $template['name'] . '</a>';
			}

			$data['builder'] = $this->url->link('design/page_builder', $token . '&product_id=' . $product_id);
			$data['text_builder'] = $names ? sprintf($this->language->get('text_builder_used'), implode(', ', $names)) : $this->language->get('text_builder');
			$data['builder_used'] = (bool)$names;
		}

		$data['report'] = $this->getReport();

		$data['user_token'] = $this->session->data['user_token'];

		$data['seo_fields'] = $this->load->controller('marketing/seo_page.fields', 'product', (int)$data['product_id']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/product_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('catalog/product');

		$json = [];

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$required = [
			'product_id'          => 0,
			'master_id'           => 0,
			'product_description' => [],
			'model'               => '',
			'product_code'        => [],
			'location'            => '',
			'variant'             => [],
			'override'            => [],
			'quantity'            => 0,
			'minimum'             => 0,
			'subtract'            => 0,
			'stock_status_id'     => 0,
			'date_available'      => '',
			'manufacturer_id'     => 0,
			'shipping'            => 0,
			'price'               => 0.0,
			'points'              => 0,
			'weight'              => 0.0,
			'weight_class_id'     => 0,
			'length'              => 0.0,
			'length_class_id'     => 0,
			'status'              => 0,
			'tax_class_id'        => 0,
			'sort_order'          => 0
		];

		$post_info = $this->request->post + $required;

		// empty variant checks
		$variant = [];
		foreach ($post_info['variant'] as $key => $value) {
			if (!empty($value)) {
				$variant[$key] = $value;
			}
		}
		$post_info['variant'] = $variant;

		foreach ($post_info['product_description'] as $language_id => $value) {
			if (!fc_validate_length($value['name'], 1, 255)) {
				$json['error']['name_' . $language_id] = $this->language->get('error_name');
			}

			if (!fc_validate_length($value['meta_title'], 1, 255)) {
				$json['error']['meta_title_' . $language_id] = $this->language->get('error_meta_title');
			}
		}

		if (!fc_validate_length($post_info['model'], 1, 64)) {
			$json['error']['model'] = $this->language->get('error_model');
		}

		// How much without of what is nothing
		$contents = static function (array &$data): bool {
			$number = \Fcommerce\System\Library\UnitPrice::number($data['contents'] ?? '');

			if ($number === null || ($number > 0 && !isset(\Fcommerce\System\Library\UnitPrice::UNITS[$data['contents_unit'] ?? '']))) {
				return false;
			}

			if (isset($data['contents'])) {
				$data['contents'] = $number;
			}

			return true;
		};

		if (!$contents($post_info)) {
			$json['error']['contents'] = $this->language->get('error_contents');
		}

		foreach ($post_info['product_option'] ?? [] as $row => $product_option) {
			foreach ($product_option['product_option_value'] ?? [] as $value_row => $product_option_value) {
				if (!$contents($post_info['product_option'][$row]['product_option_value'][$value_row])) {
					$json['error']['option-row-' . $row] = $this->language->get('error_contents');
				}
			}
		}

		// Amount and unit are one thing
		if (!empty($post_info['override']['contents'])) {
			$post_info['override']['contents_unit'] = 1;
		}

		if ((int)($post_info['product_safety']['guarantee_years'] ?? 0) > 99) {
			$json['error']['guarantee_years'] = $this->language->get('error_guarantee_years');
		}

		// Identifier
		$this->load->model('catalog/identifier');

		foreach ($post_info['product_code'] as $key => $product_code) {
			$identifier_info = $this->model_catalog_identifier->getIdentifierByCode($product_code['code']);

			if ($identifier_info && $identifier_info['validation'] && !fc_validate_regex($product_code['value'], $identifier_info['validation'])) {
				$json['error']['code_' . $key] = sprintf($this->language->get('error_regex'), $product_code['code']);
			}
		}

		$this->load->model('catalog/product');

		if ($post_info['master_id']) {
			$product_options = $this->model_catalog_product->getOptions($post_info['master_id']);

			foreach ($product_options as $row_idx => $product_option) {
				if (isset($post_info['override']['variant'][$product_option['product_option_id']]) && $product_option['required'] && empty($post_info['variant'][$product_option['product_option_id']])) {
					$json['error']['option-row-' . $row_idx] = sprintf($this->language->get('error_required'), $product_option['name']);
				}
			}
		}

		// Options
		if (!empty($post_info['product_option'])) {
			foreach ($post_info['product_option'] as $row_idx => $option) {
				if ((in_array($option['type'], ['select', 'radio', 'checkbox'])) && empty($option['product_option_value'])) {
					$json['error']['option-row-' . $row_idx] = sprintf($this->language->get('error_option_value'), $option['name']);
				}
			}
		}

		// What a variant is made of cannot go. A value that was taken away and chosen again is still the same one.
		if ($post_info['product_id'] && !$post_info['master_id']) {
			[$product_option, $models] = (new \Fcommerce\System\Library\ProductChange($this->registry))->numbered((int)$post_info['product_id'], (array)($post_info['product_option'] ?? []));

			if ($product_option) {
				$post_info['product_option'] = $product_option;
			}

			if ($models) {
				$json['error']['warning'] = sprintf($this->language->get('error_option_variant'), htmlspecialchars(implode(', ', $models), ENT_QUOTES, 'UTF-8'));
			}
		}

		// SEO
		if ($post_info['product_seo_url']) {
			$this->load->model('design/seo_url');

			foreach ($post_info['product_seo_url'] as $store_id => $language) {
				foreach ($language as $language_id => $keyword) {
					if (!fc_validate_length($keyword, 1, 64)) {
						$json['error']['keyword_' . $store_id . '_' . $language_id] = $this->language->get('error_keyword');
					}

					if (!fc_validate_path($keyword)) {
						$json['error']['keyword_' . $store_id . '_' . $language_id] = $this->language->get('error_keyword_character');
					}

					$seo_url_info = $this->model_design_seo_url->getSeoUrlByKeyword($keyword, $store_id);

					if ($seo_url_info && ($seo_url_info['key'] != 'product_id' || !isset($post_info['product_id']) || $seo_url_info['value'] != (int)$post_info['product_id'])) {
						$json['error']['keyword_' . $store_id . '_' . $language_id] = $this->language->get('error_keyword_exists');
					}
				}
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$change = new \Fcommerce\System\Library\ProductChange($this->registry);

			$json = $change->transaction(function () use ($change, $post_info): array {
				$product_id = (int)$post_info['product_id'];
				$master_id = (int)$post_info['master_id'];

				// Nobody else changes it, or gives it another variant, until it is saved
				$change->read(array_filter([$product_id, $master_id]), [], true);

				if (!$product_id) {
					return ['product_id' => $master_id ? $this->model_catalog_product->addVariant($master_id, $post_info) : $this->model_catalog_product->addProduct($post_info)];
				}

				if (!$master_id) {
					// Somebody may have added a variant since this was checked above
					[$product_option, $models] = $change->numbered($product_id, (array)($post_info['product_option'] ?? []));

					if ($models) {
						return ['error' => ['warning' => sprintf($this->language->get('error_option_variant'), htmlspecialchars(implode(', ', $models), ENT_QUOTES, 'UTF-8'))]];
					}

					if ($product_option) {
						$post_info['product_option'] = $product_option;
					}

					$this->model_catalog_product->editProduct($product_id, $post_info);
				} else {
					$this->model_catalog_product->editVariant($master_id, $product_id, $post_info);
				}

				// Variant products edit if master product is edited
				$this->model_catalog_product->editVariants($product_id, $post_info);

				return [];
			});

			if (!isset($json['error'])) {
				$json['success'] = $this->language->get('text_success');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('catalog/product');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			// Product
			$this->load->model('catalog/product');

			foreach ($selected as $product_id) {
				$this->model_catalog_product->deleteProduct((int)$product_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Status
	 *
	 * @return void
	 */
	public function status(): void {
		$this->load->language('catalog/product');

		$json = [];

		$product_id = (int)($this->request->post['product_id'] ?? 0);
		$status = !empty($this->request->post['status']) ? 1 : 0;

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('catalog/product');

		if (!$json && !$this->model_catalog_product->getProduct($product_id)) {
			$json['error'] = $this->language->get('error_product');
		}

		if (!$json) {
			$this->model_catalog_product->editStatus($product_id, $status);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Copy
	 *
	 * @return void
	 */
	public function copy(): void {
		$this->load->language('catalog/product');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('catalog/product');

			foreach ($selected as $product_id) {
				$this->model_catalog_product->copyProduct((int)$product_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Report
	 *
	 * @return void
	 */
	public function report(): void {
		$this->load->language('catalog/product');

		$this->response->setOutput($this->getReport());
	}

	/**
	 * Get Report
	 *
	 * @return string
	 */
	public function getReport(): string {
		if (isset($this->request->get['product_id'])) {
			$product_id = (int)$this->request->get['product_id'];
		} else {
			$product_id = 0;
		}

		if (isset($this->request->get['page']) && $this->request->get['route'] == 'catalog/product.report') {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$limit = 10;

		$data['reports'] = [];

		// Product
		$this->load->model('catalog/product');

		// Store
		$this->load->model('setting/store');

		$results = $this->model_catalog_product->getReports($product_id, ($page - 1) * $limit, $limit);

		foreach ($results as $result) {
			$store_info = $this->model_setting_store->getStore($result['store_id']);

			if ($store_info) {
				$store = $store_info['name'];
			} elseif (!$result['store_id']) {
				$store = $this->config->get('config_name');
			} else {
				$store = '';
			}

			$data['reports'][] = [
				'ip'         => $result['ip'],
				'store'      => $store,
				'country'    => $result['country'],
				'date_added' => date($this->language->get('datetime_format'), strtotime($result['date_added']))
			];
		}

		$report_total = $this->model_catalog_product->getTotalReports($product_id);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $report_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('catalog/product.report', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $product_id . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($report_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($report_total - $limit)) ? $report_total : ((($page - 1) * $limit) + $limit), $report_total, ceil($report_total / $limit));

		return $this->load->view('catalog/product_report', $data);
	}

	/**
	 * The units a package can be measured in
	 *
	 * @return array<string, string> name by code
	 */
	private function units(): array {
		$units = [];

		foreach (array_keys(\Fcommerce\System\Library\UnitPrice::UNITS) as $unit) {
			$units[$unit] = $this->language->get('text_unit_' . $unit);
		}

		return $units;
	}

	/**
	 * The tab Safety
	 *
	 * @param int $product_id
	 * @param int $master_id
	 *
	 * @return string
	 */
	private function getSafety(int $product_id, int $master_id): string {
		$data['master'] = $master_id ? $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $master_id) : '';

		$data['product_safety'] = (new \Fcommerce\System\Library\ProductSafety($this->registry))->get($product_id);

		$data['warnings'] = [];

		foreach (\Fcommerce\System\Library\ProductSafety::WARNINGS as $code) {
			$data['warnings'][$code] = $this->language->get('text_warning_' . $code);
		}

		$this->load->model('catalog/safety_contact');

		$data['safety_contacts'] = $this->model_catalog_safety_contact->getSafetyContacts();
		$data['safety_contact'] = $this->user->hasPermission('access', 'catalog/safety_contact') ? $this->url->link('catalog/safety_contact', 'user_token=' . $this->session->data['user_token']) : '';

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		$data['upload'] = $this->url->link('catalog/product.document', 'user_token=' . $this->session->data['user_token']);
		$data['view'] = HTTP_CATALOG . 'index.php?route=product/safety.document&product_document_id=';
		$data['guarantee_picture'] = HTTP_CATALOG . 'catalog/view/image/guarantee/garan.webp';

		return $this->load->view('catalog/product_safety', $data);
	}

	/**
	 * Document
	 *
	 * Takes a PDF for the tab Safety
	 *
	 * @return void
	 */
	public function document(): void {
		$this->load->language('catalog/product');

		$json = [];

		$file = $this->request->files['file'] ?? [];

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!isset($file['error'], $file['tmp_name'], $file['name']) || is_array($file['error']) || $file['error'] != UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
			$json['error'] = $this->language->get('error_document');
		} elseif (file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-') {
			$json['error'] = $this->language->get('error_document_type');
		}

		if (!$json) {
			$name = html_entity_decode($file['name'], ENT_QUOTES, 'UTF-8');

			$filename = (new \Fcommerce\System\Library\ProductSafety($this->registry))->store($file['tmp_name'], $name);

			if ($filename) {
				$json['filename'] = $filename;
				$json['name'] = fc_substr(preg_replace('/\.pdf$/i', '', $name), 0, 100);
				$json['success'] = $this->language->get('text_document_upload');
			} else {
				$json['error'] = $this->language->get('error_document');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Contents
	 *
	 * Writes what is in the package for several products at once: the same for all, or from the weight of each. First it only
	 * says what would change.
	 *
	 * @return void
	 */
	public function contents(): void {
		$this->load->language('catalog/product');

		$json = [];

		$post = $this->request->post;

		$selected = array_slice(array_unique(array_filter(array_map('intval', array_filter((array)($post['selected'] ?? []), 'is_scalar')))), 0, 1000);

		$weight = !empty($post['weight']);

		$number = \Fcommerce\System\Library\UnitPrice::number($post['contents'] ?? '');

		[$contents, $unit] = \Fcommerce\System\Library\UnitPrice::clean((float)$number, is_string($post['contents_unit'] ?? '') ? $post['contents_unit'] ?? '' : '');

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$selected) {
			$json['error'] = $this->language->get('error_selected');
		} elseif (!$weight && ($number === null || ($number > 0 && !$unit))) {
			$json['error'] = $this->language->get('error_contents');
		}

		if (!$json) {
			$this->load->model('catalog/product');

			$units = $this->units();

			// How the language of the admin writes grams and kilos
			$words = [];

			foreach (['g', 'kg'] as $code) {
				$words[$code] = [$units[$code], ...explode(',', $this->language->get('text_weight_' . $code))];
			}

			$json['products'] = [];

			$changed = 0;

			foreach ($selected as $product_id) {
				$product_info = $this->model_catalog_product->getProduct($product_id);

				if (!$product_info) {
					continue;
				}

				$new = $weight ? \Fcommerce\System\Library\UnitPrice::weight((float)$product_info['weight'], $this->weight->getUnit((int)$product_info['weight_class_id']), $words) : [$contents, $unit];

				// Without a weight there is nothing to write
				$change = !($weight && !$new[1]) && ($new[0] != (float)$product_info['contents'] || $new[1] != $product_info['contents_unit']);

				if ($change) {
					$changed++;

					if (empty($post['preview'])) {
						$this->model_catalog_product->changeContents($product_id, $new[0], $new[1]);
					}
				}

				$show = static fn (float $amount, string $code): string => $amount > 0 ? $amount . ' ' . ($units[$code] ?? $code) : '—';

				$json['products'][] = [
					'name'   => $product_info['name'],
					'before' => $show((float)$product_info['contents'], $product_info['contents_unit']),
					'after'  => $change ? $show($new[0], $new[1]) : ''
				];
			}

			$json['changed'] = $changed;
			$json['summary'] = sprintf($this->language->get('text_contents_summary'), $changed, count($json['products']));

			if (empty($post['preview'])) {
				$json['success'] = sprintf($this->language->get('text_contents_success'), $changed);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Export
	 *
	 * The products of the list, with its filters, as an Excel file
	 *
	 * @return void
	 */
	public function export(): void {
		$this->load->language('catalog/product');

		if (!$this->user->hasPermission('access', 'catalog/product')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		set_time_limit(0);

		$filter_data = ['sort' => 'pd.name', 'order' => 'ASC'];

		foreach (['name', 'model', 'category_id', 'manufacturer_id', 'price_from', 'price_to', 'quantity_from', 'quantity_to', 'status', 'missing'] as $key) {
			$filter_data['filter_' . $key] = (string)($this->request->get['filter_' . $key] ?? '');
		}

		$this->load->model('catalog/product');
		$this->load->model('localisation/stock_status');
		$this->load->model('localisation/tax_class');
		$this->load->model('setting/store');

		$text = static fn (mixed $value): string => html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');

		$language_id = (int)$this->config->get('config_language_id');
		$statuses = array_column($this->model_localisation_stock_status->getStockStatuses(), 'name', 'stock_status_id');
		$taxes = array_column($this->model_localisation_tax_class->getTaxClasses(), 'title', 'tax_class_id');
		$manufacturers = array_column($this->db->query("SELECT `manufacturer_id`, `name` FROM `" . DB_PREFIX . "manufacturer`")->rows, 'name', 'manufacturer_id');

		// "Shoes > Sandals"
		$categories = array_column($this->db->query("SELECT `cp`.`category_id`, GROUP_CONCAT(`cd`.`name` ORDER BY `cp`.`level` SEPARATOR ' > ') AS `name` FROM `" . DB_PREFIX . "category_path` `cp` INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `cp`.`path_id`) WHERE `cd`.`language_id` = '" . $language_id . "' GROUP BY `cp`.`category_id`")->rows, 'name', 'category_id');

		// The maker of a product, or of its brand
		$contacts = array_column($this->db->query("SELECT `safety_contact_id`, `name` FROM `" . DB_PREFIX . "safety_contact`")->rows, 'name', 'safety_contact_id');
		$makers = array_column($this->db->query("SELECT `manufacturer_id`, `maker_id` FROM `" . DB_PREFIX . "manufacturer` WHERE `maker_id` > 0")->rows, 'maker_id', 'manufacturer_id');

		$codes = array_column($this->db->query("SELECT DISTINCT `code` FROM `" . DB_PREFIX . "product_code` WHERE `value` != '' ORDER BY `code`")->rows, 'code');

		$sheet = new \Fcommerce\System\Library\Spreadsheet((string)$this->language->get('heading_title'));

		$sheet->row(array_merge(['ID', $this->language->get('entry_name'), $this->language->get('entry_model')], $codes, array_map(fn (string $key): string => (string)$this->language->get($key), ['entry_manufacturer', 'entry_category', 'entry_price', 'text_export_special', 'entry_tax_class', 'entry_quantity', 'entry_stock_status', 'entry_weight', 'entry_status', 'entry_date_available', 'column_date_added', 'text_export_link', 'text_export_image', 'entry_contents', 'entry_contents_unit', 'text_maker'])), true);

		$this->load->model('marketing/seo');

		for ($start = 0; $products = $this->model_catalog_product->getProducts($filter_data + ['start' => $start, 'limit' => 500]); $start += 500) {
			$ids = implode(',', array_map('intval', array_column($products, 'product_id')));

			$in = $code = $special = [];

			foreach ($this->db->query("SELECT `product_id`, `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` IN (" . $ids . ")")->rows as $row) {
				$in[$row['product_id']][] = $categories[$row['category_id']] ?? '';
			}

			foreach ($this->db->query("SELECT `product_id`, `code`, `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` IN (" . $ids . ")")->rows as $row) {
				$code[$row['product_id']][$row['code']] = $row['value'];
			}

			// The sale price of now for the default customer group
			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` IN (" . $ids . ") AND `special` = '1' AND `quantity` = '1' AND `customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND (`date_start` = '0000-00-00' OR `date_start` < NOW()) AND (`date_end` = '0000-00-00' OR `date_end` > NOW()) ORDER BY `priority`, `price`")->rows as $row) {
				$special[$row['product_id']] ??= $row;
			}

			$own = array_column($this->db->query("SELECT `product_id`, `maker_id` FROM `" . DB_PREFIX . "product_safety` WHERE `product_id` IN (" . $ids . ") AND `maker_id` > 0")->rows, 'maker_id', 'product_id');

			foreach ($products as $product) {
				$product_id = (int)$product['product_id'];
				$price = (float)$product['price'];
				$sale = '';

				if (isset($special[$product_id])) {
					$value = (float)$special[$product_id]['price'];
					$sale = round(['P' => $price - $price * $value / 100, 'S' => $price - $value][$special[$product_id]['type']] ?? $value, 4);
				}

				$row = [$product_id, $text($product['name']), $text($product['model'])];

				foreach ($codes as $key) {
					$row[] = $text($code[$product_id][$key] ?? '');
				}

				$sheet->row(array_merge($row, [
					$text($manufacturers[$product['manufacturer_id']] ?? ''),
					$text(implode("\n", array_filter($in[$product_id] ?? []))),
					$price,
					$sale,
					$text($taxes[$product['tax_class_id']] ?? ''),
					(int)$product['quantity'],
					$text($statuses[$product['stock_status_id']] ?? ''),
					(float)$product['weight'],
					$this->language->get($product['status'] ? 'text_enabled' : 'text_disabled'),
					$product['date_available'],
					$product['date_added'],
					$text($this->model_marketing_seo->getLink('product', (string)$product_id, $language_id)),
					$product['image'] ? HTTP_CATALOG . 'image/' . $text($product['image']) : '',
					(float)$product['contents'] ?: '',
					$product['contents_unit'],
					$text($contacts[$own[$product_id] ?? $makers[$product['manufacturer_id']] ?? 0] ?? '')
				]));
			}
		}

		$file = $sheet->save();

		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="products-' . date('Y-m-d') . '.xlsx"');
		header('Content-Length: ' . filesize($file));
		header('Cache-Control: no-store');

		while (ob_get_level()) {
			ob_end_clean();
		}

		readfile($file);
		unlink($file);

		exit();
	}

	/**
	 * Autocomplete
	 *
	 * @return void
	 */
	public function autocomplete(): void {
		$this->load->language('catalog/product');

		$json = [];

		if (isset($this->request->get['filter_name'])) {
			$filter_name = $this->request->get['filter_name'];
		} else {
			$filter_name = '';
		}

		if (isset($this->request->get['filter_model'])) {
			$filter_model = $this->request->get['filter_model'];
		} else {
			$filter_model = '';
		}

		if (isset($this->request->get['limit'])) {
			$limit = (int)$this->request->get['limit'];
		} else {
			$limit = $this->config->get('config_autocomplete_limit');
		}

		$filter_data = [
			'filter_name'  => $filter_name,
			'filter_model' => $filter_model,
			'start'        => 0,
			'limit'        => $limit
		];

		// Product
		$this->load->model('catalog/product');

		// Option
		$this->load->model('catalog/option');

		// Subscription Plan
		$this->load->model('catalog/subscription_plan');

		$results = $this->model_catalog_product->getProducts($filter_data);

		foreach ($results as $result) {
			$option_data = [];

			// Check if product is variant
			if ($result['master_id']) {
				$master_id = (int)$result['master_id'];
			} else {
				$master_id = (int)$result['product_id'];
			}

			$product_options = $this->model_catalog_product->getOptions($master_id);

			foreach ($product_options as $product_option) {
				$override = isset($result['override']['variant'][$product_option['product_option_id']]);

				$option_info = $this->model_catalog_option->getOption($product_option['option_id']);

				if ($option_info) {
					$product_option_value_data = [];

					foreach ($product_option['product_option_value'] as $product_option_value) {
						$option_value_info = $this->model_catalog_option->getValue($product_option_value['option_value_id']);

						if ($option_value_info) {
							$product_option_value_data[] = [
								'product_option_value_id' => $product_option_value['product_option_value_id'],
								'option_value_id'         => $product_option_value['option_value_id'],
								'name'                    => $option_value_info['name'],
								'price'                   => (float)$product_option_value['price'] ? $this->currency->format($product_option_value['price'], $this->config->get('config_currency')) : false,
								'price_prefix'            => $product_option_value['price_prefix']
							];
						}
					}

					$option_data[] = [
						'product_option_id'    => $product_option['product_option_id'],
						'product_option_value' => $product_option_value_data,
						'option_id'            => $product_option['option_id'],
						'name'                 => $option_info['name'],
						'type'                 => $option_info['type'],
						'value'                => $override ? $result['variant'][$product_option['product_option_id']] : $product_option['value'],
						'required'             => $override ? false : $product_option['required'],
						'disabled'             => $override
					];

				}
			}

			$subscription_plan_data = [];

			$product_subscriptions = $this->model_catalog_product->getSubscriptions($result['product_id']);

			foreach ($product_subscriptions as $product_subscription) {
				$subscription_plan_info = $this->model_catalog_subscription_plan->getSubscriptionPlan($product_subscription['subscription_plan_id']);

				if ($subscription_plan_info) {
					$price = $this->currency->format($product_subscription['price'], $this->config->get('config_currency'));
					$cycle = $subscription_plan_info['cycle'];
					$frequency = $this->language->get('text_' . $subscription_plan_info['frequency']);
					$duration = $subscription_plan_info['duration'];

					if ($subscription_plan_info['duration']) {
						$description = sprintf($this->language->get('text_subscription_duration'), $price, $cycle, $frequency, $duration);
					} else {
						$description = sprintf($this->language->get('text_subscription_cancel'), $price, $cycle, $frequency);
					}

					$subscription_plan_data[] = [
						'subscription_plan_id' => $subscription_plan_info['subscription_plan_id'],
						'customer_group_id'    => $product_subscription['customer_group_id'],
						'name'                 => $subscription_plan_info['name'],
						'description'          => $description
					];
				}
			}

			$json[] = [
				'product_id'   => $result['product_id'],
				'name'         => strip_tags(html_entity_decode($result['name'], ENT_QUOTES, 'UTF-8')),
				'model'        => $result['model'],
				'option'       => $option_data,
				'subscription' => $subscription_plan_data,
				'price'        => $result['price']
			];
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
