<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Module;
/**
 * Class Store
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Module
 */
class Store extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$status = true;

		if ($this->config->get('module_store_admin')) {
			$this->user = new \Fcommerce\System\Library\Cart\User($this->registry);

			$status = $this->user->isLogged();
		}

		if ($status) {
			// Store
			$this->load->language('extension/fcommerce/module/store');

			$data['store_id'] = $this->config->get('config_store_id');

			$data['stores'] = [];

			$data['stores'][] = [
				'store_id' => 0,
				'name'     => $this->language->get('text_default'),
				'url'      => HTTP_SERVER . 'index.php?route=common/home&session_id=' . $this->session->getId()
			];

			$this->load->model('setting/store');

			$results = $this->model_setting_store->getStores();

			foreach ($results as $result) {
				$data['stores'][] = [
					'store_id' => $result['store_id'],
					'name'     => $result['name'],
					'url'      => $result['url'] . 'index.php?route=common/home&session_id=' . $this->session->getId()
				];
			}

			return $this->load->view('extension/fcommerce/module/store', $data);
		} else {
			return '';
		}
	}
}
