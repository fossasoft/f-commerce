<?php
namespace Fcommerce\Install\Controller\Common;
/**
 * Class Header
 *
 * @package Fcommerce\Install\Controller\Common
 */
class Header extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/header');

		$data['lang'] = substr((string)$this->config->get('language_code'), 0, 2);
		$data['home'] = $this->url->link('install/setup', 'language=' . $this->config->get('language_code'));
		$data['title'] = $this->document->getTitle();
		$data['description'] = $this->document->getDescription();
		$data['base'] = HTTP_SERVER;
		$data['links'] = $this->document->getLinks();
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts();

		return $this->load->view('common/header', $data);
	}
}
