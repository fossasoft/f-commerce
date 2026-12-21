<?php
namespace Fcommerce\Install\Controller\Startup;
/**
 * Class Install
 *
 * @package Fcommerce\Install\Controller\Startup
 */
class Install extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		// Document
		$this->registry->set('document', new \Fcommerce\System\Library\Document());

		// URL
		$this->registry->set('url', new \Fcommerce\System\Library\Url(HTTP_SERVER));

		// Language
		if (isset($this->request->get['language']) && $this->request->get['language'] != $this->config->get('language_code')) {
			$language_data = [];

			$languages = glob(DIR_LANGUAGE . '*', GLOB_ONLYDIR);

			if ($languages) {
				foreach ($languages as $language) {
					$language_data[] = basename($language);
				}
			}

			if (in_array($this->request->get['language'], $language_data)) {
				$this->config->set('language_code', $this->request->get['language']);
			}
		}

		$language = new \Fcommerce\System\Library\Language($this->config->get('language_code'));
		$language->addPath(DIR_LANGUAGE);
		$language->load('default');

		$this->registry->set('language', $language);
	}
}
