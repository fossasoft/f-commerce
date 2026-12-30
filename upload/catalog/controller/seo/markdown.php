<?php
namespace Fcommerce\Catalog\Controller\Seo;

use Fcommerce\System\Library\Markdown as Library;
use Fcommerce\System\Library\Seo;

/**
 * Class Markdown
 *
 * Every page of the shop as plain text in Markdown, for AI assistants: its address with .md at the end.
 *
 * @package Fcommerce\Catalog\Controller\Seo
 */
class Markdown extends \Fcommerce\System\Engine\Controller {
	private const LIMIT = 200;

	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		$page = $this->config->get('seo_markdown') && !$this->config->get('config_maintenance') ? $this->_render((string)($this->request->get['of'] ?? '')) : [];

		if (!$page) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		// startup/markdown sends assistants here from the address of the page itself: that answer is theirs alone
		$shared = !$this->customer->isLogged() && !$this->config->get('markdown_accept');

		$this->response->addHeader('Content-Type: text/markdown; charset=utf-8');
		$this->response->addHeader('Content-Language: ' . $this->config->get('config_language'));
		$this->response->addHeader('Cache-Control: ' . ($shared ? 'public, max-age=3600' : 'private, no-store'));
		$this->response->addHeader('Link: <' . $page['link'] . '>; rel="canonical"');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($page['before'] . ($page['body'] !== '' ? $page['body'] . "\n\n" : '') . $page['after']);

		return null;
	}

	/**
	 * Render
	 *
	 * The Markdown of a page in its parts. Marketing > SEO > Pages shows it too, with a text that is not saved yet. The name
	 * starts with _ because it is no page of its own.
	 *
	 * @param string                     $route the page; its id comes from the request
	 * @param array<string, string>|null $draft ai_text and ai_mode to use instead of the saved ones
	 *
	 * @return array{}|array{link: string, before: string, automatic: string, body: string, after: string} empty when the shop does not show the page
	 */
	public function _render(string $route, ?array $draft = null): array {
		if (!in_array($route, Seo::INDEX) || $this->feature->blocks($route)) {
			return [];
		}

		$this->load->language('seo/llms');

		$this->load->model('design/markdown');
		$this->load->model('design/seo_text');
		$this->load->model('design/sitemap');

		$page = match ($route) {
			'product/product'           => $this->product((int)($this->request->get['product_id'] ?? 0)),
			'product/category'          => $this->category((string)($this->request->get['path'] ?? '')),
			'product/manufacturer.info' => $this->manufacturer((int)($this->request->get['manufacturer_id'] ?? 0)),
			'information/information'   => $this->information((int)($this->request->get['information_id'] ?? 0)),
			'cms/blog.info'             => $this->article((int)($this->request->get['article_id'] ?? 0)),
			'cms/blog'                  => $this->blog((int)($this->request->get['topic_id'] ?? 0)),
			'product/special'           => $this->special(),
			'product/manufacturer'      => $this->manufacturers(),
			'information/contact'       => $this->contact(),
			'information/sitemap'       => $this->sitemap(),
			default                     => $this->home()
		};

		if (!$page) {
			return [];
		}

		$page += ['args' => '', 'description' => '', 'facts' => [], 'text' => '', 'lists' => []];
		$texts = $this->model_design_seo_text->getTexts($page['type'], (string)$page['id']);
		$link = $this->link($route, $page['args']);

		$before = '# ' . Library::line($texts['heading'] ?: $page['name']) . "\n\n";

		$description = Library::line($texts['meta_description'] ?: (string)$page['description']);

		if ($description !== '') {
			$before .= '> ' . $description . "\n\n";
		}

		$before .= $this->model_design_markdown->getList([(string)$this->language->get('text_page') => $link] + $page['facts']) . "\n";

		$automatic = Library::html((string)$page['text'], (string)$this->config->get('config_url'));

		$after = '';

		foreach ($page['lists'] as $name => $list) {
			if ($list !== '') {
				$after .= '## ' . $name . "\n\n" . $list . "\n";
			}
		}

		$after .= "---\n\n" . Library::line((string)$this->config->get('config_name')) . ': ' . $this->config->get('config_url') . ($this->config->get('seo_llms') ? ', ' . $this->config->get('config_url') . 'llms.txt' : '') . "\n";

		return ['link' => $link, 'before' => $before, 'automatic' => $automatic, 'body' => Library::body($draft ?? $texts, $automatic), 'after' => $after];
	}

	/**
	 * @param int $product_id
	 *
	 * @return array<string, mixed>
	 */
	private function product(int $product_id): array {
		$this->load->model('catalog/product');
		$this->load->model('catalog/manufacturer');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			return [];
		}

		$text = fn (string $key): string => (string)$this->language->get($key);

		$facts = [
			$text('text_price')   => $this->model_design_markdown->getPrice($product_info),
			$text('text_stock')   => $this->model_design_markdown->getStock($product_info),
			$text('text_model')   => (string)$product_info['model']
		];

		$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer((int)$product_info['manufacturer_id']);

		if ($manufacturer_info) {
			$facts[$text('text_manufacturer')] = (string)$manufacturer_info['name'];
		}

		foreach ($this->model_catalog_product->getCodes($product_id) as $code) {
			if ($code['status'] && (string)$code['value'] !== '') {
				// Such as EAN or MPN; a product can have more than one
				$facts[(string)$code['code']] = implode(', ', array_filter([$facts[(string)$code['code']] ?? '', (string)$code['value']], 'strlen'));
			}
		}

		if ((float)$product_info['weight'] > 0) {
			$facts[$text('text_weight')] = (float)$product_info['weight'] . ' ' . $this->weight->getUnit((int)$product_info['weight_class_id']);
		}

		$facts[$text('text_contents')] = (new \Fcommerce\System\Library\UnitPrice($this->registry))->contents((float)$product_info['contents'], $product_info['contents_unit']);
		$facts[$text('text_unit_price')] = $this->model_design_markdown->getUnitPrice($product_info);

		foreach ($this->model_design_markdown->getSafety($product_info) as $key => $value) {
			$facts[$text('text_' . $key)] = $value;
		}

		if ($this->config->get('config_review_status') && (int)$product_info['reviews']) {
			$facts[$text('text_rating')] = sprintf($text('text_rating_value'), round((float)$product_info['rating'], 1), (int)$product_info['reviews']);
		}

		// What can be chosen, and what it adds to the price
		foreach ($this->model_catalog_product->getOptions((int)$product_info['master_id'] ?: $product_id) as $option) {
			$values = [];

			foreach ($option['product_option_value'] as $value) {
				if (!$value['subtract'] || (int)$value['quantity'] > 0 || $this->cart->isStockCheckout((int)$product_info['stock_status_id'])) {
					$price = (float)$value['price'] && !$this->config->get('config_customer_price') ? ' (' . $value['price_prefix'] . number_format((float)$this->tax->calculate((float)$value['price'], (int)$product_info['tax_class_id'], (bool)$this->config->get('config_tax')), 2, '.', '') . ')' : '';

					$values[] = $value['name'] . $price;
				}
			}

			if ($values) {
				$facts[(string)$option['name']] = implode(', ', $values);
			}
		}

		foreach ($this->model_catalog_product->getAttributes($product_id) as $attribute_group) {
			foreach ($attribute_group['attribute'] as $attribute) {
				$facts[(string)$attribute['name']] = (string)$attribute['text'];
			}
		}

		if ($product_info['shipping']) {
			$facts += $this->model_design_markdown->getFacts(false);
		}

		if ($product_info['image'] && is_file(DIR_IMAGE . html_entity_decode($product_info['image'], ENT_QUOTES, 'UTF-8'))) {
			$facts[$text('text_picture')] = $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', html_entity_decode($product_info['image'], ENT_QUOTES, 'UTF-8'))));
		}

		return [
			'type'        => 'product',
			'id'          => $product_id,
			'args'        => '&product_id=' . $product_id,
			'name'        => $product_info['name'],
			'description' => $product_info['meta_description'],
			'facts'       => $facts,
			'text'        => $product_info['description']
		];
	}

	/**
	 * @param string $path
	 *
	 * @return array<string, mixed>
	 */
	private function category(string $path): array {
		$this->load->model('catalog/category');

		$category_id = (int)substr((string)strrchr('_' . $path, '_'), 1);
		$category_info = $this->model_catalog_category->getCategory($category_id);

		if (!$category_info) {
			return [];
		}

		$path = implode('_', array_map('intval', explode('_', $path)));
		$categories = '';

		foreach ($this->model_catalog_category->getCategories($category_id) as $result) {
			$categories .= $this->model_design_markdown->getItem($result['name'], $this->link('product/category', '&path=' . $path . '_' . $result['category_id']), (string)$result['meta_description']);
		}

		return [
			'type'        => 'category',
			'id'          => $category_id,
			'args'        => '&path=' . $path,
			'name'        => $category_info['name'],
			'description' => $category_info['meta_description'],
			'text'        => $category_info['description'],
			'lists'       => [
				(string)$this->language->get('text_categories') => $categories,
				(string)$this->language->get('text_products')   => $this->products(['filter_category_id' => $category_id, 'filter_sub_category' => true])
			]
		];
	}

	/**
	 * @param int $manufacturer_id
	 *
	 * @return array<string, mixed>
	 */
	private function manufacturer(int $manufacturer_id): array {
		$this->load->model('catalog/manufacturer');

		$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($manufacturer_id);

		return $manufacturer_info ? [
			'type'  => 'manufacturer',
			'id'    => $manufacturer_id,
			'args'  => '&manufacturer_id=' . $manufacturer_id,
			'name'  => $manufacturer_info['name'],
			'lists' => [(string)$this->language->get('text_products') => $this->products(['filter_manufacturer_id' => $manufacturer_id])]
		] : [];
	}

	/**
	 * @param int $information_id
	 *
	 * @return array<string, mixed>
	 */
	private function information(int $information_id): array {
		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation($information_id);

		$this->load->model('design/builder');

		return $information_info ? [
			'type'        => 'information',
			'id'          => $information_id,
			'args'        => '&information_id=' . $information_id,
			'name'        => $information_info['title'],
			'description' => $information_info['meta_description'],
			'text'        => $this->model_design_builder->getText('information', $information_id, $information_info['description'])
		] : [];
	}

	/**
	 * @param int $article_id
	 *
	 * @return array<string, mixed>
	 */
	private function article(int $article_id): array {
		$this->load->model('cms/article');

		$article_info = $this->model_cms_article->getArticle($article_id);

		return $article_info ? [
			'type'        => 'article',
			'id'          => $article_id,
			'args'        => '&article_id=' . $article_id,
			'name'        => $article_info['name'],
			'description' => $article_info['meta_description'],
			'facts'       => [
				(string)$this->language->get('text_author') => (string)$article_info['author'],
				(string)$this->language->get('text_date')   => date('Y-m-d', (int)strtotime($article_info['date_added']))
			],
			'text'        => $article_info['description']
		] : [];
	}

	/**
	 * @param int $topic_id
	 *
	 * @return array<string, mixed>
	 */
	private function blog(int $topic_id): array {
		$this->load->model('cms/article');
		$this->load->model('cms/topic');

		$lists = [];

		if ($topic_id) {
			$topic_info = $this->model_cms_topic->getTopic($topic_id);

			if (!$topic_info) {
				return [];
			}

			$page = ['type' => 'topic', 'id' => $topic_id, 'args' => '&topic_id=' . $topic_id, 'name' => $topic_info['name'], 'description' => $topic_info['meta_description'], 'text' => $topic_info['description']];
		} else {
			$page = ['type' => 'route', 'id' => 'cms/blog', 'name' => $this->title('cms/blog')];

			$topics = '';

			foreach ($this->model_cms_topic->getTopics() as $result) {
				$topics .= $this->model_design_markdown->getItem($result['name'], $this->link('cms/blog', '&topic_id=' . $result['topic_id']), (string)$result['meta_description']);
			}

			$lists[(string)$this->language->get('text_topics')] = $topics;
		}

		$articles = '';

		foreach ($this->model_cms_article->getArticles(['filter_topic_id' => $topic_id, 'sort' => 'date_added', 'order' => 'DESC', 'start' => 0, 'limit' => self::LIMIT]) as $result) {
			$articles .= $this->model_design_markdown->getItem($result['name'], $this->link('cms/blog.info', '&article_id=' . $result['article_id']), (string)$result['meta_description']);
		}

		$lists[(string)$this->language->get('text_articles')] = $articles;

		return $page + ['lists' => $lists];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function special(): array {
		return [
			'type'  => 'route',
			'id'    => 'product/special',
			'name'  => $this->title('product/special'),
			'lists' => [(string)$this->language->get('text_products') => $this->products(['filter_special' => true])]
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function manufacturers(): array {
		return [
			'type'  => 'route',
			'id'    => 'product/manufacturer',
			'name'  => $this->title('product/manufacturer'),
			'lists' => [(string)$this->language->get('text_manufacturers') => $this->items('manufacturer')]
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function contact(): array {
		$this->load->model('localisation/location');

		$facts = $this->model_design_markdown->getFacts();

		$facts[(string)$this->language->get('text_address')] = (string)$this->config->get('config_address') ?: ($facts[(string)$this->language->get('text_address')] ?? '');
		$facts[(string)$this->language->get('text_open')] = (string)$this->config->get('config_open');

		$locations = '';

		foreach ((array)$this->config->get('config_location') as $location_id) {
			$location_info = $this->model_localisation_location->getLocation((int)$location_id);

			if ($location_info) {
				$locations .= '- ' . implode(', ', array_filter([Library::line($location_info['name']), Library::line($location_info['address']), Library::line($location_info['telephone']), Library::line((string)$location_info['open'])], 'strlen')) . "\n";
			}
		}

		return [
			'type'  => 'route',
			'id'    => 'information/contact',
			'name'  => $this->title('information/contact'),
			'facts' => $facts,
			'lists' => [(string)$this->language->get('text_locations') => $locations]
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function sitemap(): array {
		return [
			'type'  => 'route',
			'id'    => 'information/sitemap',
			'name'  => $this->title('information/sitemap'),
			'lists' => [
				(string)$this->language->get('text_categories')    => $this->items('category'),
				(string)$this->language->get('text_manufacturers') => $this->items('manufacturer'),
				(string)$this->language->get('text_information')   => $this->items('information'),
				(string)$this->language->get('text_articles')      => $this->items('article')
			]
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function home(): array {
		$meta = $this->config->get('config_description')[$this->config->get('config_language_id')] ?? [];

		return [
			'type'        => 'route',
			'id'          => 'common/home',
			'name'        => (string)$this->config->get('config_name'),
			'description' => (string)$this->config->get('seo_llms_intro') ?: (string)($meta['meta_description'] ?? ''),
			'facts'       => array_slice($this->model_design_markdown->getFacts(), 1),
			'lists'       => [
				(string)$this->language->get('text_categories')  => $this->items('category'),
				(string)$this->language->get('text_information') => $this->items('information'),
				(string)$this->language->get('text_articles')    => $this->items('article')
			]
		];
	}

	/**
	 * @param array<string, mixed> $filter
	 *
	 * @return string
	 */
	private function products(array $filter): string {
		$this->load->model('catalog/product');

		$this->registry->get('seo_url')?->preload(['product_id']);

		$text = '';

		foreach ($this->model_catalog_product->getProducts($filter + ['sort' => 'p.sort_order', 'order' => 'ASC', 'start' => 0, 'limit' => self::LIMIT]) as $result) {
			$text .= $this->model_design_markdown->getProductItem($result, $this->link('product/product', '&product_id=' . $result['product_id']));
		}

		return $text;
	}

	/**
	 * @param string $type
	 *
	 * @return string every page of one kind that search engines may keep
	 */
	private function items(string $type): string {
		$text = '';

		foreach ($this->model_design_sitemap->getItems($type, 0, self::LIMIT, false) as $item) {
			$text .= $this->model_design_markdown->getItem($item['name'], $this->link($item['route'], $item['args']));
		}

		return $text;
	}

	/**
	 * @param string $route
	 *
	 * @return string the heading of a page of the shop itself
	 */
	private function title(string $route): string {
		$this->load->language($route, 'page');

		return (string)$this->language->get('page_heading_title');
	}

	/**
	 * @param string $route
	 * @param string $args
	 *
	 * @return string
	 */
	private function link(string $route, string $args = ''): string {
		return $this->url->link($route, 'language=' . $this->config->get('config_language') . $args, true);
	}
}
