<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Startup
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Startup extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		// Load startup actions
		$this->load->model('setting/startup');

		$results = $this->model_setting_startup->getStartups();

		foreach ($results as $result) {
			if (substr($result['action'], 0, 8) == 'catalog/') {
				$this->load->controller(substr($result['action'], 8));
			}
		}
	}
}
