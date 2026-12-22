<?php
namespace Fcommerce\Catalog\Controller\Seo;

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

		$this->load->model('design/sitemap');
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');
		$this->load->model('catalog/information');
		$this->load->model('cms/article');

		$meta = $this->config->get('config_description')[$this->config->get('config_language_id')] ?? [];
		$currency = (string)$this->config->get('config_currency');

		$text = '# ' . $this->line((string)$this->config->get('config_name')) . "\n\n";

		$about = $this->line((string)$this->config->get('seo_llms_intro')) ?: $this->line((string)($meta['meta_description'] ?? ''));

		if ($about) {
			$text .= '> ' . $about . "\n\n";
		}

		// Facts an assistant gets asked about
		$facts = [
			'text_website'   => (string)$this->config->get('config_url'),
			'text_email'     => (string)$this->config->get('config_email'),
			'text_telephone' => (string)$this->config->get('config_telephone'),
			'text_address'   => implode(', ', array_filter([(string)$this->config->get('seo_street'), (string)$this->config->get('seo_postcode'), (string)$this->config->get('seo_city'), (string)$this->config->get('seo_country')])),
			'text_currency'  => $currency
		];

		if ($this->config->get('seo_shipping_status')) {
			$rate = number_format((float)$this->config->get('seo_shipping_rate'), 2, '.', '') . ' ' . $currency;

			if ((string)$this->config->get('seo_shipping_free') !== '') {
				$rate .= ', ' . sprintf($this->language->get('text_free_over'), number_format((float)$this->config->get('seo_shipping_free'), 2, '.', '') . ' ' . $currency);
			}

			$facts['text_shipping'] = $rate . ', ' . sprintf($this->language->get('text_days'), (int)$this->config->get('seo_handling_min') + (int)$this->config->get('seo_transit_min'), (int)$this->config->get('seo_handling_max') + (int)$this->config->get('seo_transit_max'));
		}

		if ($this->config->get('seo_return_status')) {
			$facts['text_returns'] = (int)$this->config->get('seo_return_days') ? sprintf($this->language->get('text_return_days'), (int)$this->config->get('seo_return_days')) : $this->language->get('text_no_returns');
		}

		foreach ($facts as $key => $value) {
			if ($this->line($value) !== '') {
				$text .= '- ' . $this->language->get($key) . ': ' . $this->line($value) . "\n";
			}
		}

		$text .= "\n";

		// Categories
		$items = $this->model_design_sitemap->getItems('category', 0, 500, false);

		if ($items) {
			$text .= '## ' . $this->language->get('text_categories') . "\n\n";

			foreach ($items as $item) {
				$category_info = $this->model_catalog_category->getCategory($item['id']);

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

			foreach ($items as $item) {
				$product_info = $this->model_catalog_product->getProduct($item['id']);

				if (!$product_info) {
					continue;
				}

				$notes = [];

				if (!$this->config->get('config_customer_price')) {
					$price = fn (float $amount): string => number_format((float)$this->tax->calculate($amount, (int)$product_info['tax_class_id'], (bool)$this->config->get('config_tax')), 2, '.', '') . ' ' . $currency;

					$notes[] = (float)$product_info['special'] ? sprintf($this->language->get('text_special'), $price((float)$product_info['special']), $price((float)$product_info['price'])) : $price((float)$product_info['price']);
				}

				$notes[] = $this->language->get((int)$product_info['quantity'] > 0 ? 'text_in_stock' : 'text_out_of_stock');

				if (!$full) {
					$text .= $this->item($item, implode(', ', $notes) . '. ' . $product_info['meta_description']);

					continue;
				}

				$text .= '### [' . $this->line($item['name']) . '](' . $this->link($item) . ")\n\n";
				$text .= '- ' . $this->language->get('text_price') . ': ' . implode(', ', $notes) . "\n";
				$text .= '- ' . $this->language->get('text_model') . ': ' . $this->line($product_info['model']) . "\n";

				foreach ($this->model_catalog_product->getAttributes($item['id']) as $attribute_group) {
					foreach ($attribute_group['attribute'] as $attribute) {
						$text .= '- ' . $this->line($attribute['name']) . ': ' . $this->line($attribute['text']) . "\n";
					}
				}

				$text .= "\n" . Seo::plain($product_info['description'], 2000) . "\n\n";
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

				$text .= $full ? '### [' . $this->line($item['name']) . '](' . $this->link($item) . ")\n\n" . Seo::plain($information_info['description'], 6000) . "\n\n" : $this->item($item, (string)$information_info['meta_description']);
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

				$text .= $full ? '### [' . $this->line($item['name']) . '](' . $this->link($item) . ")\n\n" . Seo::plain($article_info['description'], 6000) . "\n\n" : $this->item($item, (string)$article_info['meta_description']);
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
		$description = Seo::plain($description, 200);

		return '- [' . $this->line($item['name']) . '](' . $this->link($item) . ')' . ($description ? ': ' . $description : '') . "\n";
	}

	/**
	 * @param array<string, mixed> $item
	 *
	 * @return string
	 */
	private function link(array $item): string {
		return $this->url->link($item['route'], 'language=' . $this->config->get('config_language') . $item['args'], true);
	}

	/**
	 * @param string $text
	 *
	 * @return string one line that cannot break the Markdown around it
	 */
	private function line(string $text): string {
		return str_replace(['[', ']'], ['(', ')'], Seo::plain($text));
	}
}
