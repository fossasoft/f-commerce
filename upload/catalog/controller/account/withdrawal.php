<?php
namespace Fcommerce\Catalog\Controller\Account;
/**
 * Class Withdrawal
 *
 * Withdraw from an order without a reason, in two steps: the statement, then the button that confirms it. EU law asks for it
 * (directive 2011/83/EU, article 11a). It works without an account.
 *
 * @package Fcommerce\Catalog\Controller\Account
 */
class Withdrawal extends \Fcommerce\System\Engine\Controller {
	/**
	 * How many statements a visitor can work on at the same time, for example in more than one tab
	 */
	private const DRAFTS = 10;
	/**
	 * Statements in an hour from one address, for visitors who are not logged in
	 */
	private const LIMIT = 30;

	/**
	 * The statement
	 *
	 * @return \Fcommerce\System\Engine\Action|null
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		if (!$this->config->get('config_withdrawal_status')) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$this->load->language('account/withdrawal');
		$this->load->model('account/withdrawal');

		$data['check'] = $this->link('.check', '&withdrawal_token=' . $this->token());

		// Back from the second step: what was written is still there
		$draft = $this->session->data['withdrawal'][$this->draftId()] ?? [];

		$number = isset($this->request->get['order_id']) && is_string($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
		$number = $number > 0 ? (string)$number : '';

		$data['order_number'] = $draft['order_number'] ?? $number;

		$order_info = $this->model_account_withdrawal->getOrder((int)$data['order_number']);
		$own = $order_info && $this->model_account_withdrawal->isOwn($order_info);

		$data['name'] = $draft['name'] ?? trim($own ? $order_info['firstname'] . ' ' . $order_info['lastname'] : $this->customer->getFirstName() . ' ' . $this->customer->getLastName());
		$data['email'] = $draft['email'] ?? ($own ? $order_info['email'] : $this->customer->getEmail());

		// The products, for a customer who is logged in. Others write which ones they mean.
		$data['products'] = [];

		foreach ($own ? $this->model_account_withdrawal->getProducts((int)$order_info['order_id']) : [] as $order_product_id => $product) {
			$chosen = $draft['lines'][$order_product_id] ?? 0;

			$data['products'][] = [
				'order_product_id' => $order_product_id,
				'selected'         => (bool)$chosen,
				'chosen'           => $chosen ?: $product['quantity']
			] + $product;
		}

		$data['some'] = !empty($draft['lines']) || !empty($draft['detail']);
		$data['detail'] = $draft['detail'] ?? '';

		// Other orders of the customer
		$data['orders'] = [];

		foreach ($this->model_account_withdrawal->getOrders() as $order) {
			if (!$own || (int)$order['order_id'] != (int)$order_info['order_id']) {
				$data['orders'][] = [
					'text' => sprintf($this->language->get('text_order_choice'), $order['order_id'], date($this->language->get('date_format_short'), strtotime($order['date_added'])), $this->currency->format((float)$order['total'], $order['currency_code'], (float)$order['currency_value'])),
					'href' => $this->link('', '&order_id=' . $order['order_id'])
				];
			}
		}

		$data['text_intro'] = sprintf($this->language->get('text_intro'), $this->model_account_withdrawal->getDays());

		// The shop's own page about returns
		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_return_id'));

		$data['terms'] = $information_info ? $this->url->link('information/information', 'language=' . $this->config->get('config_language') . '&information_id=' . $information_info['information_id']) : '';
		$data['terms_title'] = $information_info['title'] ?? '';

		$this->page('account/withdrawal_form', $data);

		return null;
	}

	/**
	 * Check the statement and go on to the second step
	 *
	 * @return void
	 */
	public function check(): void {
		$this->load->language('account/withdrawal');
		$this->load->model('account/withdrawal');

		$json = [];

		if (!$this->config->get('config_withdrawal_status') || !$this->isToken()) {
			$json['redirect'] = $this->link('', '', true);
		}

		if (!$json) {
			$post = array_map(static fn ($value): string => is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '', array_intersect_key($this->request->post, ['name' => 0, 'order_number' => 0, 'email' => 0, 'scope' => 0, 'detail' => 0]));
			$post += ['name' => '', 'order_number' => '', 'email' => '', 'scope' => 'all', 'detail' => ''];

			// The confirmation goes to an address that a visitor typed, so it must not be of use to send advertising
			$link = static fn (string $text): bool => (bool)preg_match('~://|www\.|\bhttps?\b|\.(com|net|org|info|gr|eu|io|ru|cn|xyz|top)\b~i', $text);

			if (!fc_validate_length($post['name'], 2, 96) || $link($post['name'])) {
				$json['error']['name'] = $this->language->get('error_name');
			}

			if (!fc_validate_length($post['order_number'], 1, 32) || !preg_match('/\d/', $post['order_number']) || $link($post['order_number'])) {
				$json['error']['order_number'] = $this->language->get('error_order_number');
			}

			if (!fc_validate_email($post['email']) || fc_strlen($post['email']) > 96) {
				$json['error']['email'] = $this->language->get('error_email');
			}

			// The number may be written as #123
			$order_id = preg_match('/^\D*(\d{1,9})\D*$/', $post['order_number'], $match) ? (int)$match[1] : 0;

			$order_info = $order_id ? $this->model_account_withdrawal->getOrder($order_id, $post['email']) : [];

			$lines = [];

			if ($post['scope'] == 'some') {
				if ($order_info && $this->model_account_withdrawal->isOwn($order_info) && isset($this->request->post['lines'])) {
					$bought = $this->model_account_withdrawal->getProducts($order_id);
					$quantity = (array)($this->request->post['quantity'] ?? []);

					foreach ((array)$this->request->post['lines'] as $order_product_id) {
						$order_product_id = is_scalar($order_product_id) ? (int)$order_product_id : 0;

						if (isset($bought[$order_product_id])) {
							$number = $quantity[$order_product_id] ?? 1;

							$lines[$order_product_id] = min($bought[$order_product_id]['quantity'], max(1, is_scalar($number) ? (int)$number : 1));
						}
					}

					$post['detail'] = '';

					if (!$lines) {
						$json['error']['detail'] = $this->language->get('error_detail');
					} elseif (array_sum($lines) == array_sum(array_column($bought, 'quantity'))) {
						// All of everything is the whole order
						$lines = [];
					}
				} elseif (!fc_validate_length($post['detail'], 2, 500) || $link($post['detail'])) {
					$json['error']['detail'] = $this->language->get('error_detail');
				}
			} else {
				$post['detail'] = '';
			}
		}

		if (!$json) {
			$draft_id = fc_token(26);

			$this->session->data['withdrawal'] = array_slice([$draft_id => [
				'order_id'     => $order_info ? $order_id : 0,
				// As it was written, also when the order is found: the next page must not tell a stranger that it exists
				'order_number' => $post['order_number'],
				'name'         => $post['name'],
				'email'        => $post['email'],
				'lines'        => $lines,
				'detail'       => $post['detail']
			]] + (array)($this->session->data['withdrawal'] ?? []), 0, self::DRAFTS, true);

			$json['redirect'] = $this->link('.confirm', '&draft=' . $draft_id, true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The second step: the statement as it will be sent, and the button that sends it
	 *
	 * @return void
	 */
	public function confirm(): void {
		$draft_id = $this->draftId();
		$statement = $this->config->get('config_withdrawal_status') ? $this->statement($draft_id) : [];

		if (!$statement) {
			$this->response->redirect($this->link('', '', true));
		}

		$this->load->language('account/withdrawal');

		$data['save'] = $this->link('.save', '&draft=' . $draft_id . '&withdrawal_token=' . $this->token());
		$data['back'] = $this->link('', '&draft=' . $draft_id);

		$this->page('account/withdrawal_confirm', $statement + $data);
	}

	/**
	 * Take the statement, and confirm it by email
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('account/withdrawal');

		$this->load->model('account/withdrawal');

		$json = [];

		$draft_id = $this->draftId();
		$statement = [];

		if (!$this->config->get('config_withdrawal_status') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->isToken()) {
			$json['redirect'] = $this->link('', '', true);
		} elseif (isset($this->session->data['withdrawal_sent'][$draft_id])) {
			// The button was pressed twice
			$json['redirect'] = $this->link('.success', '&draft=' . $draft_id, true);
		} else {
			$statement = $this->statement($draft_id);

			if (!$statement) {
				$json['redirect'] = $this->link('', '', true);
			}
		}

		// A customer's own order is always taken. Others only write a number and an email address, so there is a limit.
		if (!$json && !$this->model_account_withdrawal->isTaken((int)$statement['order_id']) && !fc_rate_limit($this->cache, 'withdrawal.' . fc_get_ip(), self::LIMIT, 3600)) {
			$json['error'] = sprintf($this->language->get('error_limit'), $this->config->get('config_email'));
		}

		if (!$json) {
			$withdrawal_id = $this->model_account_withdrawal->addWithdrawal($statement + ['code' => $draft_id]);

			// Two at the same time: the other one sends the emails
			$new = $withdrawal_id > 0;

			if (!$new) {
				$withdrawal_id = $this->model_account_withdrawal->getWithdrawalIdByCode($draft_id);
			}

			unset($this->session->data['withdrawal'][$draft_id]);

			$this->session->data['withdrawal_sent'] = array_slice([$draft_id => $withdrawal_id] + (array)($this->session->data['withdrawal_sent'] ?? []), 0, self::DRAFTS, true);

			if ($new) {
				$this->load->controller('mail/withdrawal', $withdrawal_id);
				$this->load->controller('mail/withdrawal.alert', $withdrawal_id);
			}

			$json['redirect'] = $this->link('.success', '&draft=' . $draft_id, true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * What was sent, with its number, date and time
	 *
	 * @return void
	 */
	public function success(): void {
		$this->load->language('account/withdrawal');
		$this->load->model('account/withdrawal');

		$withdrawal_info = $this->model_account_withdrawal->getWithdrawal((int)($this->session->data['withdrawal_sent'][$this->draftId()] ?? 0));

		if (!$withdrawal_info) {
			$this->response->redirect($this->link('', '', true));
		}

		$data['text_received'] = sprintf($this->language->get('text_received'), $withdrawal_info['withdrawal_id']);
		$data['text_mail'] = sprintf($this->language->get($withdrawal_info['date_mailed'] ? 'text_mailed' : 'text_not_mailed'), $withdrawal_info['email']);
		$data['date_added'] = date($this->language->get('datetime_format') . ' (\U\T\CP)', strtotime($withdrawal_info['date_added']));
		$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$this->page('account/withdrawal_success', $data + $withdrawal_info);
	}

	/**
	 * @param string $view
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(string $view, array $data): void {
		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			[
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
			],
			[
				'text' => $this->language->get('heading_title'),
				'href' => $this->link()
			]
		];

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view($view, $data));
	}

	/**
	 * @param string $method such as .check
	 * @param string $args
	 * @param bool   $js     for a redirect
	 *
	 * @return string
	 */
	private function link(string $method = '', string $args = '', bool $js = false): string {
		return $this->url->link('account/withdrawal' . $method, 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : '') . $args, $js);
	}

	/**
	 * What a visitor wrote, with the products they chose
	 *
	 * @param string $draft_id
	 *
	 * @return array<string, mixed> empty when there is none, or when none of the products is in the order any more
	 */
	private function statement(string $draft_id): array {
		$draft = $this->session->data['withdrawal'][$draft_id] ?? [];

		if (!$draft) {
			return [];
		}

		$draft['products'] = $draft['detail'] !== '' ? [['text' => $draft['detail']]] : [];

		if ($draft['lines']) {
			$this->load->model('account/withdrawal');

			foreach (array_intersect_key($this->model_account_withdrawal->getProducts((int)$draft['order_id']), $draft['lines']) as $order_product_id => $product) {
				$draft['products'][] = ['quantity' => $draft['lines'][$order_product_id]] + $product;
			}

			// No products means the whole order, and that is not what they asked for
			if (!$draft['products']) {
				return [];
			}
		}

		return $draft;
	}

	/**
	 * @return string which statement the page is about
	 */
	private function draftId(): string {
		$draft_id = $this->request->get['draft'] ?? '';

		return is_string($draft_id) ? $draft_id : '';
	}

	/**
	 * @return string the same one for every tab
	 */
	private function token(): string {
		return $this->session->data['withdrawal_token'] ??= fc_token(26);
	}

	/**
	 * @return bool the request comes from the page before
	 */
	private function isToken(): bool {
		$token = $this->request->get['withdrawal_token'] ?? '';

		return is_string($token) && $token !== '' && isset($this->session->data['withdrawal_token']) && hash_equals((string)$this->session->data['withdrawal_token'], $token);
	}
}
