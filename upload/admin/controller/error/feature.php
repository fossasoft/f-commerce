<?php
namespace Fcommerce\Admin\Controller\Error;
/**
 * Class Feature
 *
 * A page of a feature that is switched off, with a way to switch it on
 *
 * @package Fcommerce\Admin\Controller\Error
 */
class Feature extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('error/feature');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('common/dashboard', $token)]
		];

		$code = $this->feature->blocks((string)($this->request->get['route'] ?? ''));

		$texts = $code ? $this->feature->texts($code) : [];

		$data['text_feature'] = sprintf($this->language->get('text_feature'), $texts['name'] ?? '');
		$data['feature'] = $code && $this->user->hasPermission('access', 'setting/feature') ? $this->url->link('setting/feature', $token . '&code=' . $code) : '';

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('error/feature', $data));
	}
}
