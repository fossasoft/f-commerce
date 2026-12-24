<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Module;
/**
 * Class Blog
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Module
 */
class Blog extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param array<string, mixed> $setting array of filters
	 *
	 * @return string
	 */
	public function index(array $setting): string {
		$this->load->language('extension/fcommerce/module/blog');

		$data['blogs'] = [];

		// Blog
		$this->load->model('extension/fcommerce/module/blog');

		// Image
		$this->load->model('tool/image');

		$filter_data = [
			'sort'  => $setting['sort'],
			'order' => $setting['order'],
			'start' => 0,
			'limit' => $setting['limit']
		];

		$results = $this->model_extension_fcommerce_module_blog->getArticles($filter_data);

		if ($results) {
			foreach ($results as $result) {
				if ($result['image']) {
					$image = $this->model_tool_image->resize(html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8'), $setting['width'], $setting['height']);
				} else {
					$image = $this->model_tool_image->resize('placeholder.png', $setting['width'], $setting['height']);
				}

				$data['blogs'][] = [
					'article_id'  => $result['article_id'],
					'thumb'       => $image,
					'thumb_size'  => fc_image_size((string)$image),
					'name'        => $result['name'],
					'description' => fc_substr(trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8'))), 0, $this->config->get('config_article_description_length')) . '..',
					'href'        => $this->url->link('cms/blog.info', 'language=' . $this->config->get('config_language') . '&article_id=' . $result['article_id'])
				];
			}

			return $this->load->view('extension/fcommerce/module/blog', $data);
		} else {
			return '';
		}
	}
}
