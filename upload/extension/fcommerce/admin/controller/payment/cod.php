<?php
namespace Fcommerce\Admin\Controller\Extension\Fcommerce\Payment;
/**
 * Class Cod
 *
 * @package Fcommerce\Admin\Controller\Extension\Fcommerce\Payment
 */
class Cod extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/fcommerce/payment/cod');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/fcommerce/payment/cod', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/fcommerce/payment/cod.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

		// Order Status
		$data['payment_cod_order_status_id'] = (int)$this->config->get('payment_cod_order_status_id');

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		// Geo Zone
		$data['payment_cod_geo_zone_id'] = $this->config->get('payment_cod_geo_zone_id');

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['payment_cod_fee'] = $this->config->get('payment_cod_fee');
		$data['payment_cod_status'] = $this->config->get('payment_cod_status');
		$data['payment_cod_sort_order'] = $this->config->get('payment_cod_sort_order');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/fcommerce/payment/cod', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/fcommerce/payment/cod');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/fcommerce/payment/cod')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			// Setting
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('payment_cod', $this->request->post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
