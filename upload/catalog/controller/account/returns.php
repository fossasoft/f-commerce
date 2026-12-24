<?php
namespace Fcommerce\Catalog\Controller\Account;
/**
 * Class Returns
 *
 * @package Fcommerce\Catalog\Controller\Account
 */
class Returns extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('account/returns');

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/returns', 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));
		}

		$limit = 10;

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_account'),
			'href' => $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'])
		];

		$url = '';

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('account/returns', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . $url)
		];

		$data['returns'] = [];

		$this->load->model('account/returns');

		$results = $this->model_account_returns->getReturns(($page - 1) * $limit, $limit);

		foreach ($results as $result) {
			$data['returns'][] = [
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'href'       => $this->url->link('account/returns.info', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . '&return_id=' . $result['return_id'] . $url)
			] + $result;
		}

		$return_total = $this->model_account_returns->getTotalReturns();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $return_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('account/returns', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($return_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($return_total - $limit)) ? $return_total : ((($page - 1) * $limit) + $limit), $return_total, ceil($return_total / $limit));

		$data['continue'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/returns_list', $data));
	}

	/**
	 * Info
	 *
	 * @return \Fcommerce\System\Engine\Action|null
	 */
	public function info(): ?\Fcommerce\System\Engine\Action {
		$this->load->language('account/returns');

		if (isset($this->request->get['return_id'])) {
			$return_id = (int)$this->request->get['return_id'];
		} else {
			$return_id = 0;
		}

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/returns.info', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));
		}

		$this->load->model('account/returns');

		$return_info = $this->model_account_returns->getReturn($return_id);

		if ($return_info) {
			$this->document->setTitle($this->language->get('text_return'));

			$data['breadcrumbs'] = [];

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
			];

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('text_account'),
				'href' => $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'])
			];

			$url = '';

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link('account/returns', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . $url)
			];

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('text_return'),
				'href' => $this->url->link('account/returns.info', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . '&return_id=' . $return_id . $url)
			];

			$data['return_id'] = $return_info['return_id'];
			$data['order_id'] = $return_info['order_id'];
			$data['date_ordered'] = date($this->language->get('date_format_short'), strtotime($return_info['date_ordered']));
			$data['date_added'] = date($this->language->get('date_format_short'), strtotime($return_info['date_added']));

			$data['customer_id'] = $return_info['customer_id'];
			$data['firstname'] = $return_info['firstname'];
			$data['lastname'] = $return_info['lastname'];
			$data['email'] = $return_info['email'];
			$data['telephone'] = $return_info['telephone'];

			$data['product'] = $return_info['product'];
			$data['model'] = $return_info['model'];
			$data['quantity'] = $return_info['quantity'];
			$data['reason'] = $return_info['reason'];
			$data['opened'] = $return_info['opened'] ? $this->language->get('text_yes') : $this->language->get('text_no');
			$data['action'] = $return_info['action'];
			$data['comment'] = nl2br($return_info['comment']);

			// History
			$data['history'] = $this->getHistory();

			$data['continue'] = $this->url->link('account/returns', 'language=' . $this->config->get('config_language') . $url . '&customer_token=' . $this->session->data['customer_token']);

			$data['column_left'] = $this->load->controller('common/column_left');
			$data['column_right'] = $this->load->controller('common/column_right');
			$data['content_top'] = $this->load->controller('common/content_top');
			$data['content_bottom'] = $this->load->controller('common/content_bottom');
			$data['footer'] = $this->load->controller('common/footer');
			$data['header'] = $this->load->controller('common/header');

			$this->response->setOutput($this->load->view('account/returns_info', $data));
		} else {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		return null;
	}

	/**
	 * Add
	 *
	 * @return void
	 */
	public function add(): void {
		$this->load->language('account/returns');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_account'),
			'href' => $this->url->link('account/account', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('account/returns.add', 'language=' . $this->config->get('config_language'))
		];

		$data['config_telephone_display'] = $this->config->get('config_telephone_display');
		$data['config_telephone_required'] = $this->config->get('config_telephone_required');

		$this->session->data['return_token'] = fc_token(26);

		$data['save'] = $this->url->link('account/returns.save', 'language=' . $this->config->get('config_language') . '&return_token=' . $this->session->data['return_token']);

		// Order
		$order_info = [];

		if (isset($this->request->get['order_id'])) {
			$this->load->model('account/order');

			$order_info = $this->model_account_order->getOrder((int)$this->request->get['order_id']) ?: [];
		}

		// Product
		$product_info = [];

		if (isset($this->request->get['product_id'])) {
			$this->load->model('catalog/product');

			$product_info = $this->model_catalog_product->getProduct((int)$this->request->get['product_id']) ?: [];
		}

		$data['order_id'] = $order_info ? $order_info['order_id'] : '';

		// Who changed their mind does not need this form
		$data['withdrawal'] = $this->config->get('config_withdrawal_status') ? $this->url->link('account/withdrawal', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : '') . ($order_info ? '&order_id=' . $order_info['order_id'] : '')) : '';
		$data['product_id'] = $product_info ? $product_info['product_id'] : '';
		$data['date_ordered'] = $order_info ? date('Y-m-d', strtotime($order_info['date_added'])) : '';
		$data['firstname'] = $order_info ? $order_info['firstname'] : $this->customer->getFirstName();
		$data['lastname'] = $order_info ? $order_info['lastname'] : $this->customer->getLastName();
		$data['email'] = $order_info ? $order_info['email'] : $this->customer->getEmail();
		$data['telephone'] = $order_info ? $order_info['telephone'] : $this->customer->getTelephone();
		$data['product'] = $product_info ? $product_info['name'] : '';
		$data['model'] = $product_info ? $product_info['model'] : '';

		// Return Reason
		$this->load->model('localisation/return_reason');

		$data['return_reasons'] = $this->model_localisation_return_reason->getReturnReasons();

		// Captcha
		$this->load->model('setting/extension');

		$extension_info = $this->model_setting_extension->getExtensionByCode('captcha', $this->config->get('config_captcha'));

		if ($extension_info && $this->config->get('captcha_' . $this->config->get('config_captcha') . '_status') && in_array('returns', (array)$this->config->get('config_captcha_page'))) {
			$data['captcha'] = $this->load->controller('extension/' . $extension_info['extension'] . '/captcha/' . $extension_info['code'], 'returns');
		} else {
			$data['captcha'] = '';
		}

		// Information
		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_return_id'));

		if ($information_info) {
			$data['text_agree'] = sprintf($this->language->get('text_agree'), $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . $this->config->get('config_return_id')), $information_info['title']);
		} else {
			$data['text_agree'] = '';
		}

		$data['back'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/returns_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('account/returns');

		$json = [];

		if (!isset($this->request->get['return_token']) || !isset($this->session->data['return_token']) || !hash_equals((string)$this->session->data['return_token'], (string)$this->request->get['return_token'])) {
			$json['redirect'] = $this->url->link('account/returns.add', 'language=' . $this->config->get('config_language'), true);
		}

		if (!$json) {
			$required = [
				'order_id'         => 0,
				'firstname'        => '',
				'lastname'         => '',
				'email'            => '',
				'telephone'        => '',
				'product'          => '',
				'model'            => '',
				'return_reason_id' => 0,
				'quantity'         => 1,
				'opened'           => 0,
				'comment'          => '',
				'date_ordered'     => '',
				'agree'            => 0
			];

			$post_info = $this->request->post + $required;

			if (!$post_info['order_id']) {
				$json['error']['order_id'] = $this->language->get('error_order_id');
			}

			if (!fc_validate_length($post_info['firstname'], 1, 32)) {
				$json['error']['firstname'] = $this->language->get('error_firstname');
			}

			if (!fc_validate_length($post_info['lastname'], 1, 32)) {
				$json['error']['lastname'] = $this->language->get('error_lastname');
			}

			if (!fc_validate_email($post_info['email'])) {
				$json['error']['email'] = $this->language->get('error_email');
			}

			if ($this->config->get('config_telephone_required') && !fc_validate_length($post_info['telephone'], 3, 32)) {
				$json['error']['telephone'] = $this->language->get('error_telephone');
			}

			if (!fc_validate_length($post_info['product'], 1, 255)) {
				$json['error']['product'] = $this->language->get('error_product');
			}

			if (!fc_validate_length($post_info['model'], 1, 64)) {
				$json['error']['model'] = $this->language->get('error_model');
			}

			if (empty($post_info['return_reason_id'])) {
				$json['error']['reason'] = $this->language->get('error_reason');
			}

			// The order must exist and belong to this email address, and to this customer when logged in
			if (!isset($json['error']['order_id']) && !isset($json['error']['email'])) {
				$order = $this->db->query("SELECT `customer_id`, `email` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$post_info['order_id'] . "' AND `order_status_id` > '0'")->row;

				$plain = static fn ($text): string => fc_strtolower(trim(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')));

				// An order placed from an account can only be returned by that customer, logged in. A guest order needs its email.
				if (!$order || $plain($order['email']) !== $plain($post_info['email']) || ((int)$order['customer_id'] && (int)$order['customer_id'] != $this->customer->getId()) || (!(int)$order['customer_id'] && $this->customer->isLogged())) {
					$json['error']['order_id'] = $this->language->get('error_order_match');
				} elseif (!isset($json['error']['product']) && !isset($json['error']['model'])) {
					// One order line: the one whose model and name both match, else the model, else the name.
					// When two different products match equally well, nothing is guessed.
					$line = [];
					$rank = 0;
					$ambiguous = false;

					foreach ($this->db->query("SELECT `product_id`, `name`, `model` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$post_info['order_id'] . "'")->rows as $order_product) {
						$score = ($plain($order_product['model']) === $plain($post_info['model']) ? 2 : 0) + ($plain($order_product['name']) === $plain($post_info['product']) ? 1 : 0);

						if ($score > $rank) {
							$line = $order_product;
							$rank = $score;
							$ambiguous = false;
						} elseif ($score && $score == $rank && (int)$order_product['product_id'] != (int)$line['product_id']) {
							$ambiguous = true;
						}
					}

					if (!$line || $ambiguous) {
						$json['error']['product'] = $this->language->get('error_product_match');
					} elseif (!ctype_digit((string)$post_info['quantity']) || (int)$post_info['quantity'] < 1) {
						$json['error']['product'] = $this->language->get('error_quantity_match');
					} else {
						// Save the product as it is on the order
						$post_info['product_id'] = (int)$line['product_id'];
						$post_info['product'] = $line['name'];
						$post_info['model'] = $line['model'];
						$post_info['quantity'] = (int)$post_info['quantity'];
					}
				}
			}

			// Checked again just before saving, under a lock, so two forms sent at once cannot return more than was bought
			if (!$json && !$this->remaining((int)$post_info['order_id'], (int)$post_info['product_id'], (int)$post_info['quantity'])) {
				$json['error']['product'] = $this->language->get('error_quantity_match');
			}

			// Captcha
			$this->load->model('setting/extension');

			$extension_info = $this->model_setting_extension->getExtensionByCode('captcha', $this->config->get('config_captcha'));

			if ($extension_info && $this->config->get('captcha_' . $this->config->get('config_captcha') . '_status') && in_array('returns', (array)$this->config->get('config_captcha_page'))) {
				$captcha = $this->load->controller('extension/' . $extension_info['extension'] . '/captcha/' . $extension_info['code'] . '.validate', 'returns');

				if ($captcha) {
					$json['error']['captcha'] = $captcha;
				}
			}

			if ($this->config->get('config_return_id')) {
				// Information
				$this->load->model('catalog/information');

				$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_return_id'));

				if ($information_info && !$post_info['agree']) {
					$json['error']['warning'] = sprintf($this->language->get('error_agree'), $information_info['title']);
				}
			}
		}

		if (!$json) {
			$this->load->model('account/returns');

			$lock = DB_PREFIX . 'returns';

			if (!(int)($this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 10) AS `ok`")->row['ok'] ?? 0)) {
				$json['error']['warning'] = $this->language->get('error_quantity_match');
			} else {
				try {
					if ($this->remaining((int)$post_info['order_id'], (int)$post_info['product_id'], (int)$post_info['quantity'])) {
						$this->model_account_returns->addReturn($post_info);
					} else {
						$json['error']['product'] = $this->language->get('error_quantity_match');
					}
				} finally {
					$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')");
				}
			}
		}

		if (!$json) {
			// Remove form token
			unset($this->session->data['return_token']);

			$json['redirect'] = $this->url->link('account/returns.success', 'language=' . $this->config->get('config_language'), true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Is there still this quantity of the product to return: bought on the order, less returns already made?
	 *
	 * @param int $order_id
	 * @param int $product_id
	 * @param int $quantity
	 *
	 * @return bool
	 */
	private function remaining(int $order_id, int $product_id, int $quantity): bool {
		$bought = (int)$this->db->query("SELECT SUM(`quantity`) AS `total` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$order_id . "' AND `product_id` = '" . (int)$product_id . "'")->row['total'];
		$returned = (int)$this->db->query("SELECT SUM(`quantity`) AS `total` FROM `" . DB_PREFIX . "return` WHERE `order_id` = '" . (int)$order_id . "' AND `product_id` = '" . (int)$product_id . "'")->row['total'];

		return $quantity >= 1 && $quantity <= $bought - $returned;
	}

	/**
	 * Success
	 *
	 * @return void
	 */
	public function success(): void {
		$this->load->language('account/returns');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('account/returns.add', 'language=' . $this->config->get('config_language'))
		];

		$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/success', $data));
	}

	/**
	 * History
	 *
	 * @return void
	 */
	public function history(): void {
		$this->load->language('account/returns');

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/returns', 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));
		}

		$this->response->setOutput($this->getHistory());
	}

	/**
	 * Get History
	 *
	 * @return string
	 */
	protected function getHistory(): string {
		if (isset($this->request->get['return_id'])) {
			$return_id = (int)$this->request->get['return_id'];
		} else {
			$return_id = 0;
		}

		if (isset($this->request->get['page']) && isset($this->request->get['route']) && $this->request->get['route'] == 'account/returns.history') {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$limit = 10;

		if (!$this->load->controller('account/login.validate')) {
			return '';
		}

		$data['histories'] = [];

		$this->load->model('account/returns');

		$results = $this->model_account_returns->getHistories($return_id);

		foreach ($results as $result) {
			$data['histories'][] = [
				'comment'    => nl2br($result['comment']),
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added']))
			] + $result;
		}

		$return_total = $this->model_account_returns->getTotalHistories($return_id);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $return_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('account/returns.history', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . '&return_id=' . $return_id . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($return_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($return_total - $limit)) ? $return_total : ((($page - 1) * $limit) + $limit), $return_total, ceil($return_total / $limit));

		return $this->load->view('account/returns_history', $data);
	}
}
