<?php
namespace Fcommerce\Admin\Controller\Sale;

/** Availability requests show counts only. */
class Stock extends \Fcommerce\System\Engine\Controller {
	public function index(): void {
		$data = $this->load->language('sale/stock');
		$this->document->setTitle($data['heading_title']);
		$data['action'] = $this->url->link('sale/stock', 'user_token=' . $this->session->data['user_token']);
		$data['edit'] = $this->user->hasPermission('modify', 'sale/stock') && $this->user->hasPermission('modify', 'setting/setting');

		if ($data['edit'] && isset($this->request->post['threshold'])) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('stock', ['stock_threshold' => max(0, (int)$this->request->post['threshold'])]);
			$this->response->redirect($data['action']);
		}

		$data['threshold'] = (new \Fcommerce\System\Library\StockAlert($this->registry))->threshold();
		$data['waiting'] = $this->db->query("SELECT w.product_id, d.name, COUNT(*) AS waiting FROM `" . DB_PREFIX . "stock_wait` w LEFT JOIN `" . DB_PREFIX . "product_description` d ON d.product_id = w.product_id AND d.language_id = " . (int)$this->config->get('config_language_id') . " GROUP BY w.product_id, d.name ORDER BY waiting DESC")->rows;

		foreach (['header', 'column_left', 'footer'] as $part) {
			$data[$part] = $this->load->controller('common/' . $part);
		}

		$this->response->setOutput($this->load->view('sale/stock', $data));
	}
}
