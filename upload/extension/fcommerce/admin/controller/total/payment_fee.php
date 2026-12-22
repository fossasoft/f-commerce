<?php
namespace Fcommerce\Admin\Controller\Extension\Fcommerce\Total;
/**
 * Payment fee total: cash on delivery fee and payment-rule amounts.
 */
class PaymentFee extends \Fcommerce\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/fcommerce/total/payment_fee');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=total')
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/fcommerce/total/payment_fee', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/fcommerce/total/payment_fee.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=total');
		$data['total_payment_fee_status'] = $this->config->get('total_payment_fee_status');
		$data['total_payment_fee_sort_order'] = $this->config->get('total_payment_fee_sort_order');
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/fcommerce/total/payment_fee', $data));
	}

	public function save(): void {
		$this->load->language('extension/fcommerce/total/payment_fee');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/fcommerce/total/payment_fee')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('total_payment_fee', $this->request->post);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
