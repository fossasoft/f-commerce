<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class SeoUrl
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class SeoUrl extends \Fcommerce\System\Engine\Controller {
	/**
	 * The page that a part of an address belongs to, when the address does not name the page itself
	 */
	private const ROUTES = [
		'product_id'      => 'product/product',
		'path'            => 'product/category',
		'manufacturer_id' => 'product/manufacturer.info',
		'information_id'  => 'information/information',
		'article_id'      => 'cms/blog.info',
		'topic_id'        => 'cms/blog'
	];
	/**
	 * Files that f-commerce writes on request. A real file with the same name in the shop's folder wins.
	 */
	private const FILES = [
		'~^robots\.txt$~'                            => 'seo/robots',
		'~^llms\.txt$~'                              => 'seo/llms',
		'~^llms-full\.txt$~'                         => 'seo/llms.full',
		'~^indexnow-[a-f0-9]{32}\.txt$~'             => 'seo/robots.indexnow',
		'~^sitemap\.xml$~'                           => 'seo/sitemap',
		'~^sitemap\.xsl$~'                           => 'seo/sitemap.style',
		'~^sitemap-([a-z]+)-([0-9]{1,5})\.xml$~'     => 'seo/sitemap.part'
	];
	/**
	 * @var array<int, array<string, array<string, string>>>
	 */
	private array $data = [];
	/**
	 * @var array<int, array<string, bool>> kinds of page whose addresses are all loaded, per language
	 */
	private array $complete = [];
	/**
	 * @var array<string, bool> kinds of page that have addresses at all
	 */
	private array $used = [];
	/**
	 * @var array<int, array<string, int>> how many addresses were looked up one by one, per language and kind
	 */
	private array $asked = [];
	/**
	 * @var array<int, string> the full path of categories that a link named without it
	 */
	private array $paths = [];

	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		$this->load->model('design/seo_url');

		// Lets the sitemap load many addresses at once
		$this->registry->set('seo_url', $this);

		// Add rewrite to URL class
		if ($this->config->get('config_seo_url')) {
			$this->url->addRewrite($this);
		}

		// Decode URL. This also runs when SEO URLs are off, so links that are already out there keep working.
		$this->load->controller('startup/seo.redirect');

		$path = trim(html_entity_decode((string)($this->request->get['_route_'] ?? ''), ENT_QUOTES, 'UTF-8'), '/');

		if ($path === '' || $path == 'index.php') {
			return null;
		}

		foreach (self::FILES as $pattern => $route) {
			if (preg_match($pattern, $path, $match)) {
				$this->request->get['route'] = $route;

				if (isset($match[2])) {
					$this->request->get['type'] = $match[1];
					$this->request->get['page'] = $match[2];
				}

				return null;
			}
		}

		// The Markdown version of a page: its address with .md at the end, and /index.md for the home page
		$markdown = str_ends_with($path, '.md') && $this->config->get('seo_markdown');

		if ($markdown) {
			$path = trim((string)preg_replace('~(^|/)index$~', '', substr($path, 0, -3)), '/');
		}

		$found = [];
		$missing = false;

		$parts = array_values(array_filter(explode('/', $path), 'strlen'));

		// No page is this deep, and every part costs a look in the database
		if (count($parts) > 10) {
			$parts = array_slice($parts, 0, 1);
			$missing = true;
		}

		for ($i = 0; $i < count($parts); $i++) {
			$seo_url_info = [];

			// The longest match first: "men/shoes" is one category, not the "shoes" of another one
			for ($length = count($parts) - $i; $length > 1 && !$seo_url_info; $length--) {
				$seo_url_info = $this->model_design_seo_url->getSeoUrlByWords(implode('/', array_slice($parts, $i, $length)));

				if ($seo_url_info) {
					$i += $length - 1;
				}
			}

			$seo_url_info = $seo_url_info ?: $this->model_design_seo_url->getSeoUrlByKeyword($parts[$i]);

			// An address this shop used before: it still finds the page, and startup/seo sends it on to the new one
			if (!$seo_url_info) {
				$seo_url_info = $this->model_design_seo_url->getOldSeoUrlByKeyword($parts[$i]);
			}

			if ($seo_url_info) {
				$found[$seo_url_info['key']] = html_entity_decode($seo_url_info['value'], ENT_QUOTES, 'UTF-8');
			} else {
				$missing = true;
			}
		}

		if ($missing) {
			// The page that says so is in the language of the address
			if (isset($found['language'])) {
				$this->request->get['language'] = $found['language'];
			}

			$this->request->get['route'] = $this->config->get('action_error');

			return null;
		}

		foreach ($found as $key => $value) {
			$this->request->get[$key] = $value;
		}

		if (!isset($found['route'])) {
			foreach (self::ROUTES as $key => $route) {
				if (isset($found[$key])) {
					$this->request->get['route'] = $route;

					break;
				}
			}
		}

		if (!isset($this->request->get['route'])) {
			$this->request->get['route'] = $this->config->get('action_default');
		}

		if ($markdown) {
			$this->request->get['of'] = $this->request->get['route'];
			$this->request->get['route'] = 'seo/markdown';
		}

		return null;
	}

	/**
	 * Scope
	 *
	 * @return string whose addresses these are: a store and a language
	 */
	private function scope(): string {
		return (int)$this->config->get('config_store_id') . '-' . (int)$this->config->get('config_language_id');
	}

	/**
	 * Load every address of some kinds of page with one query, for pages that link to many of them
	 *
	 * @param array<int, string> $keys
	 *
	 * @return void
	 */
	public function preload(array $keys): void {
		$this->load->model('design/seo_url');

		$scope = $this->scope();

		foreach ($this->model_design_seo_url->getSeoUrlsByKeys($keys) as $result) {
			$this->data[$scope][$result['key'] . '=' . $result['value']] ??= $result;
		}

		foreach ($keys as $key) {
			$this->complete[$scope][$key] = true;
		}
	}

	/**
	 * Load the addresses of some pages with one query, for lists that link to them
	 *
	 * @param string                 $key
	 * @param array<int, int|string> $values
	 *
	 * @return void
	 */
	public function prefetch(string $key, array $values): void {
		$scope = $this->scope();

		if (!$this->config->get('config_seo_url') || isset($this->complete[$scope][$key])) {
			return;
		}

		$this->load->model('design/seo_url');

		$values = array_filter(array_unique(array_map('strval', $values)), fn (string $value): bool => !isset($this->data[$scope][$key . '=' . $value]));

		foreach (array_chunk($values, 500) as $chunk) {
			foreach ($this->model_design_seo_url->getSeoUrlsByValues($key, $chunk) as $result) {
				$this->data[$scope][$key . '=' . $result['value']] ??= $result;
			}

			// The ones without an address do not have to be looked up again either
			foreach ($chunk as $value) {
				$this->data[$scope][$key . '=' . $value] ??= [];
			}
		}
	}

	/**
	 * Find
	 *
	 * @param string $key
	 * @param string $value
	 *
	 * @return array<string, mixed>
	 */
	private function find(string $key, string $value): array {
		$scope = $this->scope();

		// Few of these, and every page needs most of them
		if (!isset($this->complete[$scope])) {
			$this->complete[$scope] = [];

			$this->preload(['route', 'language', 'information_id', 'topic_id']);
		}

		$index = $key . '=' . $value;

		if (!isset($this->data[$scope][$index])) {
			if (isset($this->complete[$scope][$key])) {
				return [];
			}

			// A menu links to all categories: from the sixth one on, load them all
			if (in_array($key, ['path', 'manufacturer_id']) && ($this->asked[$scope][$key] = ($this->asked[$scope][$key] ?? 0) + 1) > 5) {
				$this->preload([$key]);

				return $this->data[$scope][$index] ?? [];
			}

			// Sorting, page numbers and the like never have an address of their own
			$this->used[$key] ??= $this->model_design_seo_url->hasKey($key);

			$this->data[$scope][$index] = $this->used[$key] ? $this->model_design_seo_url->getSeoUrlByKeyValue($key, $value) : [];
		}

		return $this->data[$scope][$index];
	}

	/**
	 * Path
	 *
	 * @param string $path of a category, such as 26 or 99_26
	 *
	 * @return string the path of that category from the top, such as 20_26
	 */
	private function path(string $path): string {
		$parts = explode('_', $path);
		$category_id = (int)end($parts);

		if (!isset($this->paths[$category_id])) {
			$this->load->model('design/seo_url');

			$this->paths[$category_id] = $this->model_design_seo_url->getCategoryPath($category_id);
		}

		return $this->paths[$category_id];
	}

	/**
	 * Rewrite
	 *
	 * @param string $link
	 *
	 * @return string
	 */
	public function rewrite(string $link): string {
		$link = str_replace('&amp;', '&', $link);

		// One address for a product, whichever list links to it
		if ($this->config->get('seo_product_short') && str_contains($link, 'route=product/product&')) {
			$link = (string)preg_replace('/&(path|sort|order|page|limit|filter|manufacturer_id|search|tag|sub_category|description|category_id)=[^&]*/', '', $link);
		}

		$url_info = parse_url($link);

		if (!is_array($url_info)) {
			return $link;
		}

		// Build the url
		$url = '';

		if (!empty($url_info['scheme'])) {
			$url .= $url_info['scheme'];
		}

		$url .= '://';

		if (!empty($url_info['host'])) {
			$url .= $url_info['host'];
		}

		if (isset($url_info['port'])) {
			$url .= ':' . $url_info['port'];
		}

		$query = [];

		if (!empty($url_info['query'])) {
			parse_str($url_info['query'], $query);
		}

		// "path" can be the category alone, or its place in the menu before it was moved. Only the full path has an address.
		if (($query['route'] ?? '') === 'product/category' && isset($query['path']) && is_string($query['path']) && !$this->find('path', $query['path'])) {
			$path = $this->path($query['path']);

			if ($path !== '' && $this->find('path', $path)) {
				$url_info['query'] = (string)preg_replace('/(^|&)path=[^&]*/', '${1}path=' . $path, $url_info['query']);
				$query['path'] = $path;
			}
		}

		// Start changing the URL query into a path
		$paths = [];

		// Parse the query into its separate parts
		$parts = !empty($url_info['query']) ? explode('&', $url_info['query']) : [];

		foreach ($parts as $part) {
			$pair = explode('=', $part);

			if (isset($pair[0])) {
				$key = (string)$pair[0];
			}

			if (isset($pair[1])) {
				$value = (string)$pair[1];
			} else {
				$value = '';
			}

			$found = $this->find((string)$key, $value);

			// The word for categories is no page by itself, and "catalog" is also a folder of the shop
			if ($key === 'route' && $value === 'product/category' && !$this->find('path', is_string($query['path'] ?? null) ? $query['path'] : '')) {
				continue;
			}

			if ($found) {
				$paths[] = $found;

				unset($query[$key]);
			}
		}

		// The home page is the shop's address itself
		if (($query['route'] ?? '') === $this->config->get('action_default')) {
			unset($query['route']);
		}

		// The default language can go without its own part in the address
		if ($this->config->get('seo_language_hide')) {
			$default = $this->config->get('config_language_catalog');

			if (($query['language'] ?? '') === $default) {
				unset($query['language']);
			}

			$paths = array_values(array_filter($paths, static fn (array $path): bool => $path['key'] != 'language' || $path['value'] != $default));
		}

		$sort_order = [];

		foreach ($paths as $key => $value) {
			$sort_order[$key] = $value['sort_order'];
		}

		array_multisort($sort_order, SORT_ASC, $paths);

		// Build the path
		$url .= str_replace('/index.php', '', $url_info['path'] ?? '');

		foreach ($paths as $result) {
			$url .= '/' . $result['keyword'];
		}

		if (!$paths) {
			$url .= '/';
		}

		// Rebuild the URL query
		if ($query) {
			$url .= '?' . str_replace(['%2F'], ['/'], http_build_query($query));
		}

		return $url;
	}
}
