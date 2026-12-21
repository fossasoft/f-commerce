<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Module;
/**
 * Class HTML
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Module
 */
class HTML extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param array<string, mixed> $setting array of data
	 *
	 * @return string
	 */
	public function index(array $setting): string {
		if (isset($setting['module_description'][$this->config->get('config_language_id')])) {
			$data['heading_title'] = html_entity_decode($setting['module_description'][$this->config->get('config_language_id')]['title'], ENT_QUOTES, 'UTF-8');

			$data['html'] = html_entity_decode($setting['module_description'][$this->config->get('config_language_id')]['description'], ENT_QUOTES, 'UTF-8');

			return $this->load->view('extension/fcommerce/module/html', $data);
		} else {
			return '';
		}
	}
}
