<?php
namespace Fcommerce\Catalog\Controller\Information;
/**
 * Class Information
 *
 * @package Fcommerce\Catalog\Controller\Information
 */
class Information extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		$this->load->language('information/information');

		if (isset($this->request->get['information_id'])) {
			$information_id = (int)$this->request->get['information_id'];
		} else {
			$information_id = 0;
		}

		$this->load->model('catalog/information');

		// Design > Page Builder. Asked first: a campaign page may start at this moment.
		$this->load->model('design/builder');

		$page = $this->model_design_builder->getPage('information', $information_id);

		$information_info = !empty($page['preview']) ? $this->model_design_builder->getDraftInformation($information_id) : $this->model_catalog_information->getInformation($information_id);

		if ($information_info) {
			$this->document->setTitle($information_info['meta_title']);
			$this->document->setDescription($information_info['meta_description']);
			$this->document->setKeywords($information_info['meta_keyword']);

			$data['breadcrumbs'] = [];

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
			];

			$data['breadcrumbs'][] = [
				'text' => $information_info['title'],
				'href' => $this->url->link('information/information', 'language=' . $this->config->get('config_language') . '&information_id=' . $information_id)
			];

			// Marketing > SEO > Pages: a heading and a picture description of its own
			$this->load->model('design/seo_text');

			$texts = $this->model_design_seo_text->getTexts('information', (string)$information_id);

			$data['heading_title'] = $texts['heading'] ?: $information_info['title'];
			$data['image_alt'] = $texts['image_alt'] ?: $information_info['title'];

			$data['description'] = html_entity_decode($information_info['description'], ENT_QUOTES, 'UTF-8');

			$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

			if ($page && $this->load->controller('common/builder.page', $page, ['page_id' => 'information-information', 'heading_title' => $data['heading_title'], 'breadcrumbs' => $data['breadcrumbs'], 'content' => $data['description']]) === true) {
				return null;
			}

			$data['column_left'] = $this->load->controller('common/column_left');
			$data['column_right'] = $this->load->controller('common/column_right');
			$data['content_top'] = $this->load->controller('common/content_top');
			$data['content_bottom'] = $this->load->controller('common/content_bottom');
			$data['footer'] = $this->load->controller('common/footer');
			$data['header'] = $this->load->controller('common/header');

			$this->response->setOutput($this->load->view('information/information', $data));
		} else {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		return null;
	}

	/**
	 * Info
	 *
	 * @return void
	 */
	public function info(): void {
		if (isset($this->request->get['information_id'])) {
			$information_id = (int)$this->request->get['information_id'];
		} else {
			$information_id = 0;
		}

		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation($information_id);

		if ($information_info) {
			$this->load->model('design/builder');

			$data['title'] = $information_info['title'];
			$data['description'] = html_entity_decode($this->model_design_builder->getText('information', $information_id, $information_info['description']), ENT_QUOTES, 'UTF-8');

			$this->response->addHeader('X-Robots-Tag: noindex');
			$this->response->setOutput($this->load->view('information/information_info', $data));
		}
	}
}
