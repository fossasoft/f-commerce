<?php
namespace Fcommerce\Admin\Controller\Customer;
/**
 * Class Cookie
 *
 * Customers > Cookie answers: the proof of what visitors agreed to
 *
 * @package Fcommerce\Admin\Controller\Customer
 */
class Cookie extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('customer/cookie');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('customer/cookie', $token)]
		];

		$this->load->model('customer/cookie');

		$data['totals'] = [];

		foreach ($this->model_customer_cookie->getTotals(30) as $answer => $total) {
			$data['totals'][] = ['name' => $this->language->get('text_' . $answer), 'total' => $total];
		}

		$data['text_info'] = sprintf($this->language->get('text_info'), (int)$this->config->get('legal_cookie_months') ?: 24);
		$data['list'] = $this->getList();
		$data['list_url'] = $this->url->link('customer/cookie.list', $token, true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('customer/cookie', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('customer/cookie');

		$this->response->setOutput($this->getList());
	}

	/**
	 * @return string
	 */
	private function getList(): string {
		$this->load->model('customer/cookie');

		$reference = (string)preg_replace('/[^a-f0-9]/', '', strtolower((string)($this->request->get['filter_reference'] ?? '')));
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = max(1, (int)$this->config->get('config_pagination_admin'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['answers'] = [];

		foreach ($this->model_customer_cookie->getAnswers($reference, ($page - 1) * $limit, $limit) as $result) {
			$answer = $result['statistics'] ? ($result['marketing'] ? 'all' : 'statistics') : ($result['marketing'] ? 'marketing' : 'none');

			$data['answers'][] = [
				'date_added'  => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'answer'      => $answer,
				'answer_text' => $this->language->get('text_' . $answer),
				'store'       => $result['store_id'] ? $result['store'] : $this->config->get('config_name'),
				'text'        => $this->url->link('customer/cookie.text', $token . '&legal_text_id=' . $result['legal_text_id'], true)
			] + $result;
		}

		$total = $this->model_customer_cookie->getTotalAnswers($reference);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('customer/cookie.list', $token . ($reference !== '' ? '&filter_reference=' . $reference : '') . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? ($page - 1) * $limit + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));

		return $this->load->view('customer/cookie_list', $data);
	}

	/**
	 * The notice that an answer was for, as it was then
	 *
	 * @return void
	 */
	public function text(): void {
		$this->load->language('customer/cookie');
		$this->load->model('customer/cookie');

		$text = $this->model_customer_cookie->getText((int)($this->request->get['legal_text_id'] ?? 0));

		if (!$text) {
			$this->response->setOutput($this->language->get('text_no_results'));

			return;
		}

		// Only the words: nothing of a saved text runs in the admin
		$this->response->setOutput('<div class="modal fade" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">' . htmlspecialchars(strip_tags(html_entity_decode($text['title'], ENT_QUOTES, 'UTF-8')), ENT_QUOTES, 'UTF-8') . '</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . $this->language->get('button_close') . '"></button></div><div class="modal-body">' . htmlspecialchars(html_entity_decode(strip_tags($text['text']), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8') . '</div></div></div></div>');
	}
}
