<?php
namespace Fcommerce\Admin\Controller\Startup;
/**
 * Class Extension
 *
 * @package Fcommerce\Admin\Controller\Startup
 */
class Extension extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		// Add extension paths from the DB
		$this->load->model('setting/extension');

		$results = $this->model_setting_extension->getInstalls();

		foreach ($results as $result) {
			$extension = str_replace(['_', '/'], ['', '\\'], ucwords($result['code'], '_/'));

			// Register controllers, models and system extension folders
			$this->autoloader->register('Fcommerce\Admin\Controller\Extension\\' . $extension, DIR_EXTENSION . $result['code'] . '/admin/controller/');
			$this->autoloader->register('Fcommerce\Admin\Model\Extension\\' . $extension, DIR_EXTENSION . $result['code'] . '/admin/model/');
			$this->autoloader->register('Fcommerce\System\Library\Extension\\' . $extension, DIR_EXTENSION . $result['code'] . '/system/library/');

			// Template directory
			$this->template->addPath('extension/' . $result['code'], DIR_EXTENSION . $result['code'] . '/admin/view/template/');

			// Language directory
			$this->language->addPath('extension/' . $result['code'], DIR_EXTENSION . $result['code'] . '/admin/language/');

			// Config directory
			$this->config->addPath('extension/' . $result['code'], DIR_EXTENSION . $result['code'] . '/system/config/');
		}

		$this->feature->extensions(array_column($results, 'code'));

		// Subscriptions that run are paid again, also while the feature is off: there has to be a page to stop them
		if (!$this->feature->on('subscription') && $this->db->query("SELECT `subscription_id` FROM `" . DB_PREFIX . "subscription` LIMIT 1")->num_rows) {
			$this->feature->open('sale/subscription');
		}

		// Register FCMOD
		$this->autoloader->register('Fcommerce\Admin\Controller\Extension\Fcmod', DIR_EXTENSION . 'fcmod/admin/controller/');
		$this->autoloader->register('Fcommerce\Admin\Model\Extension\Fcmod', DIR_EXTENSION . 'fcmod/admin/model/');
		$this->autoloader->register('Fcommerce\System\Library\Extension\Fcmod', DIR_EXTENSION . 'fcmod/system/library/');

		$this->template->addPath('extension/fcmod', DIR_EXTENSION . 'fcmod/admin/view/template/');
		$this->language->addPath('extension/fcmod', DIR_EXTENSION . 'fcmod/admin/language/');
		$this->config->addPath('extension/fcmod', DIR_EXTENSION . 'fcmod/system/config/');

		foreach ($results as $result) {
			$extension = str_replace(['_', '/'], ['', '\\'], ucwords($result['code'], '_/'));

			// Register FCMOD extension folders
			$this->autoloader->register('Fcommerce\Admin\Controller\Extension\Fcmod\Extension\\' . $extension, DIR_EXTENSION . 'fcmod/extension/' . $result['code'] . '/admin/controller/');
			$this->autoloader->register('Fcommerce\Admin\Model\Extension\Fcmod\Extension\\' . $extension, DIR_EXTENSION . 'fcmod/extension/' . $result['code'] . '/admin/model/');
			$this->autoloader->register('Fcommerce\System\Library\Extension\Fcmod\Extension\\' . $extension, DIR_EXTENSION . 'fcmod/extension/' . $result['code'] . '/system/library/');

			// Template directory
			$this->template->addPath('extension/fcmod/extension/' . $result['code'], DIR_EXTENSION . 'fcmod/extension/' . $result['code'] . '/admin/view/template/');

			// Language directory
			$this->language->addPath('extension/fcmod/extension/' . $result['code'], DIR_EXTENSION . 'fcmod/extension/' . $result['code'] . '/admin/language/');

			// Config directory
			$this->config->addPath('extension/fcmod/extension/' . $result['code'], DIR_EXTENSION . 'fcmod/extension/' . $result['code'] . '/system/config/');
		}
	}
}
