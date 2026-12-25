<?php
namespace Fcommerce\Catalog\Controller\Account;
/**
 * Class Newsletter
 *
 * @package Fcommerce\Catalog\Controller\Account
 */
class Newsletter extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('account/newsletter');

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/newsletter', 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));
		}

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

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_newsletter'),
			'href' => $this->url->link('account/newsletter', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'])
		];

		$data['save'] = $this->url->link('account/newsletter.save', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);
		$data['back'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);

		$data['newsletter'] = $this->customer->getNewsletter();

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/newsletter', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('account/newsletter');

		$json = [];

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/newsletter', 'language=' . $this->config->get('config_language'));

			$json['redirect'] = $this->url->link('account/login', 'language=' . $this->config->get('config_language'), true);
		}

		if (!$json) {
			// Customer
			$this->load->model('account/customer');

			$this->model_account_customer->editNewsletter($this->customer->getId(), !empty($this->request->post['newsletter']));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Stop the emails, from the link in one of them. Opening it only asks: programs that check mail open every link. The button
	 * does it, and so does the one-click button of a mail program, which sends the same request.
	 *
	 * @return void
	 */
	public function unsubscribe(): void {
		$this->load->language('account/unsubscribe');

		$library = new \Fcommerce\System\Library\Unsubscribe($this->registry);

		$email = html_entity_decode((string)($this->request->get['email'] ?? ''), ENT_QUOTES, 'UTF-8');
		$code = (string)($this->request->get['code'] ?? '');
		$shown = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');

		$data['action'] = '';
		$data['heading_title'] = $this->language->get('heading_title');

		if (!$library->valid($email, $code)) {
			$data['text_message'] = $this->language->get('text_invalid');
		} elseif (($this->request->server['REQUEST_METHOD'] ?? '') == 'POST') {
			$library->stop($email);

			$data['heading_title'] = $this->language->get('heading_success');
			$data['text_message'] = sprintf($this->language->get('text_success'), $shown);
		} else {
			$data['text_message'] = sprintf($this->language->get('text_unsubscribe'), $shown);
			$data['action'] = $this->url->link('account/newsletter.unsubscribe', 'language=' . $this->config->get('config_language') . '&email=' . urlencode($email) . '&code=' . urlencode($code));
		}

		$this->document->setTitle($data['heading_title']);

		// The address is in the link: no search engine and no other site gets it
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->addHeader('Referrer-Policy: no-referrer');

		$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/unsubscribe', $data));
	}
}
