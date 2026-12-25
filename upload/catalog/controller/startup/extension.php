<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Extension
 *
 * @package Fcommerce\Catalog\Controller\Startup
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

		$results = $this->model_setting_extension->getExtensions();

		foreach ($results as $result) {
			$extension = str_replace(['_', '/'], ['', '\\'], ucwords($result['extension'], '_/'));

			// Register controllers, models and system extension folders
			$this->autoloader->register('Fcommerce\Catalog\Controller\Extension\\' . $extension, DIR_EXTENSION . $result['extension'] . '/catalog/controller/');
			$this->autoloader->register('Fcommerce\Catalog\Model\Extension\\' . $extension, DIR_EXTENSION . $result['extension'] . '/catalog/model/');
			$this->autoloader->register('Fcommerce\System\Library\Extension\\' . $extension, DIR_EXTENSION . $result['extension'] . '/system/library/');

			// Template directory
			$this->template->addPath('extension/' . $result['extension'], DIR_EXTENSION . $result['extension'] . '/catalog/view/template/');

			// Language directory
			$this->language->addPath('extension/' . $result['extension'], DIR_EXTENSION . $result['extension'] . '/catalog/language/');

			// Config directory
			$this->config->addPath('extension/' . $result['extension'], DIR_EXTENSION . $result['extension'] . '/system/config/');
		}

		$this->feature->extensions(array_column($results, 'extension'));

		// Register FCMOD
		$this->autoloader->register('Fcommerce\Catalog\Controller\Extension\Fcmod', DIR_EXTENSION . 'fcmod/catalog/controller/');
		$this->autoloader->register('Fcommerce\Catalog\Model\Extension\Fcmod', DIR_EXTENSION . 'fcmod/catalog/model/');
		$this->autoloader->register('Fcommerce\System\Library\Extension\Fcmod', DIR_EXTENSION . 'fcmod/system/library/');
		$this->template->addPath('extension/fcmod', DIR_EXTENSION . 'fcmod/catalog/view/template/');
		$this->language->addPath('extension/fcmod', DIR_EXTENSION . 'fcmod/catalog/language/');
		$this->config->addPath('extension/fcmod', DIR_EXTENSION . 'fcmod/system/config/');
	}
}
