<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Home
 *
 * Can be called from $this->load->controller('common/home');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Home extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$description = $this->config->get('config_description');
		$language_id = $this->config->get('config_language_id');

		if (isset($description[$language_id])) {
			$this->document->setTitle((string)($description[$language_id]['meta_title'] ?? ''));
			$this->document->setDescription((string)($description[$language_id]['meta_description'] ?? ''));
			$this->document->setKeywords((string)($description[$language_id]['meta_keyword'] ?? ''));
		}

		$this->load->model('design/seo_text');

		$data['heading_title'] = $this->model_design_seo_text->getTexts('route', 'common/home')['heading'] ?: $this->config->get('config_name');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/home', $data));
	}
}
