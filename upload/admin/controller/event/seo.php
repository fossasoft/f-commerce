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
	 * Called using admin/model/catalog/product.editProduct/after and the like. Saves the page's other texts, and tells search engines about it.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function after(string &$route, array &$args, &$output): void {
		if (!preg_match('~/(\w+)\.(add|edit)(\w+)$~', $route, $match) || strtolower($match[3]) != $match[1] || !isset(Library::PAGES[$match[1]])) {
			return;
		}

		$id = $match[2] == 'add' ? (int)$output : (int)($args[0] ?? 0);

		if (!$id) {
			return;
		}

		$this->texts($match[1], $id);

		// Products are told in change(), also those that no form has saved
		if (!$this->config->get('seo_indexnow') || $match[1] == 'product') {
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

	/**
	 * Change
	 *
	 * Called using admin/product/change. Tells search engines about products that are new or changed. Stock alone is no news, and many
	 * products at once are found in the sitemap.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function change(string &$route, array &$args): void {
		if (!$this->config->get('seo_indexnow')) {
			return;
		}

		$product_ids = array_keys(array_filter((array)($args[0] ?? []), static fn (array $row): bool => $row['action'] != 'delete' && (!$row['fields'] || array_diff($row['fields'], ['quantity', 'override']))));

		if (!$product_ids || count($product_ids) > 100) {
			return;
		}

		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$links = [];

		foreach ($product_ids as $product_id) {
			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$links[] = $this->model_marketing_seo->getLink('product', (string)$product_id, (int)$language['language_id']);
			}
		}

		$this->model_marketing_seo->submit($links);
	}

	/**
	 * The heading, picture description, sharing texts and text for assistants that came with the page's own form
	 *
	 * @param string $type
	 * @param int    $id
	 *
	 * @return void
	 */
	private function texts(string $type, int $id): void {
		$current = (string)($this->request->get['route'] ?? '');

		if ((self::FORMS[$current][0] ?? '') != $type || empty($this->request->post['seo_text']) || !is_array($this->request->post['seo_text'])) {
			return;
		}

		// Saving one product can save others too, such as its variants: these texts are for the one in the form
		$form_id = (int)($this->request->post[Library::PAGES[$type]['id']] ?? 0);

		if ($form_id && $form_id != $id) {
			return;
		}

		$this->load->model('marketing/seo');

		foreach ($this->request->post['seo_text'] as $language_id => $texts) {
			$this->model_marketing_seo->editPage($type, (string)$id, (int)$language_id, array_intersect_key((array)$texts, Library::TEXTS));
		}

		unset($this->request->post['seo_text']);
	}
}
