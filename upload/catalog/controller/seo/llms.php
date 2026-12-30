<?php
namespace Fcommerce\Catalog\Controller\Seo;

use Fcommerce\System\Library\Markdown;
use Fcommerce\System\Library\Seo;

/**
 * Class Llms
 *
 * llms.txt: a short guide to the shop for AI assistants, in Markdown (llmstxt.org). llms-full.txt has the texts and prices too.
 *
 * @package Fcommerce\Catalog\Controller\Seo
 */
class Llms extends \Fcommerce\System\Engine\Controller {
	private const PRODUCTS = 500;

	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		return $this->write(false);
	}

	/**
	 * Full
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function full(): ?\Fcommerce\System\Engine\Action {
		return $this->write(true);
	}

	/**
	 * @param bool $full
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	private function write(bool $full): ?\Fcommerce\System\Engine\Action {
		if (!$this->config->get($full ? 'seo_llms_full' : 'seo_llms') || $this->config->get('config_maintenance')) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$this->load->language('seo/llms');

		$this->load->model('design/markdown');
		$this->load->model('design/builder');
		$this->load->model('design/seo_text');
		$this->load->model('design/sitemap');
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');
		$this->load->model('catalog/information');
		$this->load->model('cms/article');

		$meta = $this->config->get('config_description')[$this->config->get('config_language_id')] ?? [];

		$text = '# ' . Markdown::line((string)$this->config->get('config_name')) . "\n\n";

		$about = Markdown::line((string)$this->config->get('seo_llms_intro')) ?: Markdown::line((string)($meta['meta_description'] ?? ''));

		if ($about) {
			$text .= '> ' . $about . "\n\n";
		}

		$text .= $this->model_design_markdown->getList($this->model_design_markdown->getFacts()) . "\n";

		if ($this->config->get('seo_markdown') && $this->config->get('config_seo_url')) {
			$text .= $this->language->get('text_markdown') . "\n\n";
		}

		// Categories
		$items = $this->model_design_sitemap->getItems('category', 0, 500, false);

		if ($items) {
			$text .= '## ' . $this->language->get('text_categories') . "\n\n";

			$categories = $this->model_catalog_category->getDescriptions(array_column($items, 'id'));

			foreach ($items as $item) {
				$category_info = $categories[(int)$item['id']] ?? [];

				if ($category_info) {
					$text .= $this->item($item, $category_info['meta_description'] ?: $category_info['description']);
				}
			}

			$text .= "\n";
		}

		// Products
		$items = $this->model_design_sitemap->getItems('product', 0, self::PRODUCTS, false);

		if ($items) {
			$text .= '## ' . $this->language->get('text_products') . "\n\n";

			$ids = array_column($items, 'id');

			$products = $this->model_catalog_product->getProductsByIds($ids);
			$attributes = $full ? $this->model_catalog_product->getAttributesByIds($ids) : [];

			if ($full) {
				$this->model_design_seo_text->preload('product', $ids);
			}

			foreach ($items as $item) {
				$product_info = $products[(int)$item['id']] ?? [];

				if (!$product_info) {
					continue;
				}

				if (!$full) {
					$text .= $this->model_design_markdown->getProductItem($product_info, $this->link($item));

					continue;
				}

				$text .= '### [' . Markdown::line($item['name']) . '](' . $this->link($item) . ")\n\n";
				$text .= '- ' . $this->language->get('text_price') . ': ' . implode(', ', array_filter([$this->model_design_markdown->getPrice($product_info), $this->model_design_markdown->getStock($product_info)])) . "\n";
				$text .= '- ' . $this->language->get('text_model') . ': ' . Markdown::line($product_info['model']) . "\n";

				foreach ($attributes[(int)$item['id']] ?? [] as $attribute_group) {
					foreach ($attribute_group['attribute'] as $attribute) {
						$text .= '- ' . Markdown::line($attribute['name']) . ': ' . Markdown::line($attribute['text']) . "\n";
					}
				}

				$text .= "\n" . $this->body('product', $item, $product_info['description'], 2000) . "\n\n";
			}

			$text .= "\n";
		}

		// Information pages
		$items = $this->model_design_sitemap->getItems('information', 0, 100, false);

		if ($items) {
			$text .= '## ' . $this->language->get('text_information') . "\n\n";

			foreach ($items as $item) {
				$information_info = $this->model_catalog_information->getInformation($item['id']);

				if (!$information_info) {
					continue;
				}

				$text .= $full ? '### [' . Markdown::line($item['name']) . '](' . $this->link($item) . ")\n\n" . $this->body('information', $item, $this->model_design_builder->getText('information', (int)$item['id'], $information_info['description']), 6000) . "\n\n" : $this->item($item, (string)$information_info['meta_description']);
			}

			$text .= "\n";
		}

		// Blog
		$items = $this->model_design_sitemap->getItems('article', 0, 100, false);

		if ($items) {
			$text .= '## ' . $this->language->get('text_articles') . "\n\n";

			foreach ($items as $item) {
				$article_info = $this->model_cms_article->getArticle($item['id']);

				if (!$article_info) {
					continue;
				}

				$text .= $full ? '### [' . Markdown::line($item['name']) . '](' . $this->link($item) . ")\n\n" . $this->body('article', $item, $article_info['description'], 6000) . "\n\n" : $this->item($item, (string)$article_info['meta_description']);
			}

			$text .= "\n";
		}

		// Optional
		$text .= '## ' . $this->language->get('text_optional') . "\n\n";

		if (!$full && $this->config->get('seo_llms_full')) {
			$text .= '- [' . $this->language->get('text_full') . '](' . $this->config->get('config_url') . "llms-full.txt)\n";
		}

		if ($this->config->get('seo_sitemap')) {
			$text .= '- [' . $this->language->get('text_sitemap') . '](' . $this->config->get('config_url') . "sitemap.xml)\n";
		}

		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('Cache-Control: public, max-age=3600');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($text);

		return null;
	}

	/**
	 * @param array<string, mixed> $item
	 * @param string               $description
	 *
	 * @return string
	 */
	private function item(array $item, string $description): string {
		return $this->model_design_markdown->getItem($item['name'], $this->link($item), $description);
	}

	/**
	 * @param string               $type
	 * @param array<string, mixed> $item
	 * @param string               $description
	 * @param int                  $limit
	 *
	 * @return string the page's text, with the shop's own one for assistants in its place or after it
	 */
	private function body(string $type, array $item, string $description, int $limit): string {
		return Markdown::body($this->model_design_seo_text->getTexts($type, (string)$item['id']), Seo::plain($description, $limit));
	}

	/**
	 * @param array<string, mixed> $item
	 *
	 * @return string
	 */
	private function link(array $item): string {
		return $this->url->link($item['route'], 'language=' . $this->config->get('config_language') . $item['args'], true);
	}
}
