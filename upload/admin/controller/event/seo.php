<?php
namespace Fcommerce\Admin\Controller\Event;

use Fcommerce\System\Library\Seo as Library;

/**
 * Class Seo
 *
 * @package Fcommerce\Admin\Controller\Event
 */
class Seo extends \Fcommerce\System\Engine\Controller {
	/**
	 * The forms that have an address for each store and language: the page's kind, its address field and its name field
	 */
	private const FORMS = [
		'catalog/product.save'      => ['product', 'product_seo_url', 'product_description', 'name'],
		'catalog/category.save'     => ['category', 'category_seo_url', 'category_description', 'name'],
		'catalog/manufacturer.save' => ['manufacturer', 'manufacturer_seo_url', '', 'name'],
		'catalog/information.save'  => ['information', 'information_seo_url', 'information_description', 'title'],
		'cms/article.save'          => ['article', 'article_seo_url', 'article_description', 'name'],
		'cms/topic.save'            => ['topic', 'topic_seo_url', 'topic_description', 'name']
	];

	/**
	 * Before
	 *
	 * Called using admin/controller/catalog/product.save/before and the like. Fills in the addresses that were left empty.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function before(string &$route, array &$args): void {
		if (!isset(self::FORMS[$route]) || !$this->config->get('seo_auto_url')) {
			return;
		}

		[$type, $field, $description, $name] = self::FORMS[$route];

		if (empty($this->request->post[$field]) || !is_array($this->request->post[$field])) {
			return;
		}

		$this->load->model('marketing/seo');

		['key' => $key, 'id' => $column] = Library::PAGES[$type];

		$id = (int)($this->request->post[$column] ?? 0);
		$value = $type == 'category' && $id ? $this->model_marketing_seo->getPath($id) : (string)$id;

		foreach ($this->request->post[$field] as $store_id => $languages) {
			foreach ((array)$languages as $language_id => $keyword) {
				if (trim((string)$keyword) !== '') {
					continue;
				}

				$text = $description ? ($this->request->post[$description][$language_id][$name] ?? '') : ($this->request->post[$name] ?? '');
				$slug = mb_substr(Library::slug((string)$text), 0, 60, 'UTF-8');

				if ($slug !== '') {
					$this->request->post[$field][$store_id][$language_id] = $this->model_marketing_seo->getFreeKeyword(trim($slug, '-'), $key, $value, (int)$store_id, (int)$language_id);
				}
			}
		}
	}

	/**
	 * After
	 *
	 * Called using admin/model/catalog/product.editProduct/after and the like. Tells search engines about the page.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function after(string &$route, array &$args, &$output): void {
		if (!$this->config->get('seo_indexnow') || !preg_match('~/(\w+)\.(add|edit)(\w+)$~', $route, $match) || strtolower($match[3]) != $match[1] || !isset(Library::PAGES[$match[1]])) {
			return;
		}

		$id = $match[2] == 'add' ? (int)$output : (int)($args[0] ?? 0);

		if (!$id) {
			return;
		}

		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$links = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$links[] = $this->model_marketing_seo->getLink($match[1], (string)$id, (int)$language['language_id']);
		}

		$this->model_marketing_seo->submit($links);
	}
}
