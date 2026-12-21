<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Module;
/**
 * Class Information
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Module
 */
class Information extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		// Information
		$this->load->language('extension/fcommerce/module/information');

		$this->load->model('catalog/information');

		$data['informations'] = [];

		foreach ($this->model_catalog_information->getInformations() as $result) {
			$data['informations'][] = [
				'title' => $result['title'],
				'href'  => $this->url->link('information/information', 'language=' . $this->config->get('config_language') . '&information_id=' . $result['information_id'])
			];
		}

		$data['contact'] = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
		$data['sitemap'] = $this->url->link('information/sitemap', 'language=' . $this->config->get('config_language'));

		return $this->load->view('extension/fcommerce/module/information', $data);
	}
}
