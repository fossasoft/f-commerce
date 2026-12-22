<?php
namespace Fcommerce\Admin\Controller\Report;
/**
 * Class Online
 *
 * @package Fcommerce\Admin\Controller\Report
 */
class Online extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('report/online');

		$this->document->setTitle($this->language->get('heading_title'));

		$url = '';

		if (isset($this->request->get['filter_customer'])) {
			$url .= '&filter_customer=' . urlencode(html_entity_decode((string)$this->request->get['filter_customer'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_ip'])) {
			$url .= '&filter_ip=' . $this->request->get['filter_ip'];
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
			'href' => $this->url->link('report/online', 'user_token=' . $this->session->data['user_token'])
		];

		$data['list'] = $this->getList();
		$data['carts'] = $this->getCarts();
		$data['status'] = (bool)$this->config->get('config_customer_online');
		$data['setting'] = $this->url->link('setting/setting', 'user_token=' . $this->session->data['user_token']);
		$data['carts_url'] = $this->url->link('report/online.carts', 'user_token=' . $this->session->data['user_token'], true);

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('report/online', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('report/online');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		if (isset($this->request->get['filter_customer'])) {
			$filter_customer = $this->request->get['filter_customer'];
		} else {
			$filter_customer = '';
		}

		if (isset($this->request->get['filter_ip'])) {
			$filter_ip = $this->request->get['filter_ip'];
		} else {
			$filter_ip = '';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		// Customer
		$data['customers'] = [];

		$filter_data = [
			'filter_customer' => $filter_customer,
			'filter_ip'       => $filter_ip,
			'start'           => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit'           => $this->config->get('config_pagination_admin')
		];

		// Online
		$this->load->model('report/online');

		$this->load->model('customer/customer');

		$results = $this->model_report_online->getOnline($filter_data);

		foreach ($results as $result) {
			$customer_info = $this->model_customer_customer->getCustomer($result['customer_id']);

			if ($customer_info) {
				$customer = $customer_info['firstname'] . ' ' . $customer_info['lastname'];
			} else {
				$customer = $this->language->get('text_guest');
			}

			$data['customers'][] = [
				'customer'   => $customer,
				'live'       => strtotime($result['date_added']) > time() - 300,
				'device'     => $this->device((string)$result['user_agent']),
				'cart'       => $result['items'] ? $this->currency->format((float)$result['total'], $this->config->get('config_currency')) : '',
				// Only web addresses become links: a stored javascript: address must not run when clicked
				'referer'    => preg_match('#^https?://#i', html_entity_decode((string)$result['referer'], ENT_QUOTES, 'UTF-8')) ? $result['referer'] : '',
				'url'        => preg_match('#^https?://#i', html_entity_decode((string)$result['url'], ENT_QUOTES, 'UTF-8')) ? $result['url'] : '',
				'date_added' => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'edit'       => $this->url->link('customer/customer.form', 'user_token=' . $this->session->data['user_token'] . '&customer_id=' . $result['customer_id'])
			] + $result;
		}

		$url = '';

		if (isset($this->request->get['filter_customer'])) {
			$url .= '&filter_customer=' . urlencode($this->request->get['filter_customer']);
		}

		if (isset($this->request->get['filter_ip'])) {
			$url .= '&filter_ip=' . $this->request->get['filter_ip'];
		}

		$customer_total = $this->model_report_online->getTotalOnline($filter_data);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $customer_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('report/online.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($customer_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($customer_total - $this->config->get('config_pagination_admin'))) ? $customer_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $customer_total, ceil($customer_total / $this->config->get('config_pagination_admin')));

		$summary = $this->model_report_online->getSummary();

		$data['summary'] = sprintf($this->language->get('text_summary'), $summary['visitors'], $summary['carts'], $summary['items']);

		return $this->load->view('report/online_list', $data);
	}

	/**
	 * Carts
	 *
	 * @return void
	 */
	public function carts(): void {
		$this->load->language('report/online');

		$this->response->setOutput($this->getCarts());
	}

	/**
	 * What is in the carts of visitors now
	 *
	 * @return string
	 */
	private function getCarts(): string {
		$this->load->model('report/online');

		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 20;
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['carts'] = [];

		foreach ($this->model_report_online->getCarts(($page - 1) * $limit, $limit) as $result) {
			$total = 0;

			foreach ($result['products'] as $key => $product) {
				$total += $product['price'] * $product['quantity'];

				$result['products'][$key]['edit'] = $this->url->link('catalog/product.form', $token . '&product_id=' . $product['product_id']);
			}

			$data['carts'][] = [
				'customer'   => $result['customer_id'] ? $result['customer'] : $this->language->get('text_guest'),
				'edit'       => $result['customer_id'] ? $this->url->link('customer/customer.form', $token . '&customer_id=' . $result['customer_id']) : '',
				'email'      => $result['email'],
				'telephone'  => $result['telephone'],
				'products'   => $result['products'],
				'total'      => $this->currency->format($total, $this->config->get('config_currency')),
				'date_added' => date($this->language->get('datetime_format'), strtotime($result['date_added']))
			];
		}

		$total = $this->model_report_online->getTotalCarts();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('report/online.carts', $token . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));

		return $this->load->view('report/online_cart', $data);
	}

	/**
	 * @param string $agent
	 *
	 * @return string such as "Safari, iPhone"
	 */
	private function device(string $agent): string {
		$find = static function (array $names) use ($agent): string {
			foreach ($names as $key => $name) {
				if (str_contains($agent, $key)) {
					return $name;
				}
			}

			return '';
		};

		$browser = $find(['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox', 'FxiOS' => 'Firefox', 'FBAN' => 'Facebook', 'Instagram' => 'Instagram', 'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari']);
		$system = $find(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux']);

		return implode(', ', array_filter([$browser, $system]));
	}
}
