<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Seo
 *
 * Sends visitors and search engines to the one address of each page.
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Seo extends \Fcommerce\System\Engine\Controller {
	/**
	 * Pages that search engines keep. Only these move to their clean address by themselves.
	 */
	private const ROUTES = [
		'common/home',
		'product/product',
		'product/category',
		'product/manufacturer',
		'product/manufacturer.info',
		'product/special',
		'information/information',
		'information/contact',
		'information/sitemap',
		'cms/blog',
		'cms/blog.info'
	];

	/**
	 * Index
	 *
	 * An old or long address of a page moves to its current one, such as index.php?route=product/product&product_id=50 to /product/fossa-mug
	 *
	 * @return void
	 */
	public function index(): void {
		// A preview of the Page Builder stays at the address it was opened with
		if (!$this->config->get('config_seo_url') || !$this->config->get('seo_redirect') || !$this->plain() || isset($this->request->get['builder'])) {
			return;
		}

		$route = (string)($this->request->get['route'] ?? $this->config->get('action_default'));

		if (!in_array($route, self::ROUTES)) {
			return;
		}

		$args = [];

		foreach ($this->request->get as $key => $value) {
			if ($key != '_route_' && $key != 'route') {
				$args[$key] = is_array($value) ? $value : html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
			}
		}

		if (!isset($args['language'])) {
			$args['language'] = $this->config->get('config_language');
		}

		$link = $this->url->link($route, $args, true);

		$current = rawurldecode((string)parse_url('http://shop' . $this->uri(), PHP_URL_PATH));
		$wanted = rawurldecode((string)parse_url($link, PHP_URL_PATH)) ?: '/';

		if ($current !== $wanted || (isset($_GET['route']) && !str_contains($link, 'route='))) {
			// Nothing to move to: the page that says so, at the address that was asked for
			if (!$this->exists($route)) {
				$this->request->get['route'] = $this->config->get('action_error');

				return;
			}

			$this->response->redirect($link, 301);
		}
	}

	/**
	 * @param string $route
	 *
	 * @return bool the shop shows this product, category and so on
	 */
	private function exists(string $route): bool {
		[$model, $method, $key] = [
			'product/product'           => ['catalog/product', 'getProduct', 'product_id'],
			'product/category'          => ['catalog/category', 'getCategory', 'path'],
			'product/manufacturer.info' => ['catalog/manufacturer', 'getManufacturer', 'manufacturer_id'],
			'information/information'   => ['catalog/information', 'getInformation', 'information_id'],
			'cms/blog.info'             => ['cms/article', 'getArticle', 'article_id'],
			'cms/blog'                  => ['cms/topic', 'getTopic', 'topic_id']
		][$route] ?? ['', '', ''];

		// The blog itself has no topic
		if (!$model || ($route == 'cms/blog' && empty($this->request->get['topic_id']))) {
			return true;
		}

		$parts = explode('_', (string)($this->request->get[$key] ?? ''));

		$this->load->model($model);

		return (bool)$this->{'model_' . str_replace('/', '_', $model)}->{$method}((int)end($parts));
	}

	/**
	 * Redirect
	 *
	 * The redirects of Marketing > SEO > Redirects
	 *
	 * @return void
	 */
	public function redirect(): void {
		if (!$this->plain()) {
			return;
		}

		$parts = explode('?', $this->uri(), 2);
		$base = (string)parse_url((string)$this->config->get('config_url'), PHP_URL_PATH);

		$path = rawurldecode($parts[0]);

		if ($base && str_starts_with($path, $base)) {
			$path = substr($path, strlen($base));
		}

		$path = '/' . trim($path, '/');
		$query = $parts[1] ?? '';

		$this->load->model('design/seo_redirect');

		$redirect_info = $this->model_design_seo_redirect->getRedirect($path, $query);

		if (!$redirect_info) {
			return;
		}

		$this->model_design_seo_redirect->addHit((int)$redirect_info['seo_redirect_id']);

		if ((int)$redirect_info['code'] == 410) {
			// Gone: tell search engines to forget the page
			$this->response->addHeader(($this->request->server['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 410 Gone');

			http_response_code(410);
			header('Content-Type: text/plain; charset=utf-8');

			exit('410 Gone');
		}

		$target = (string)$redirect_info['target'];

		if (!preg_match('~^https?://~i', $target)) {
			$target = rtrim((string)$this->config->get('config_url'), '/') . '/' . ltrim($target, '/');
		}

		// Keep tags such as utm_source, unless the redirect was made for this very query
		if ($query !== '' && !str_contains((string)$redirect_info['source'], '?') && !str_contains($target, '?')) {
			$target .= '?' . $query;
		}

		$this->response->redirect($target, (int)$redirect_info['code'] == 302 ? 302 : 301);
	}

	/**
	 * A normal page visit, not a form or a script's call
	 *
	 * @return bool
	 */
	private function plain(): bool {
		return in_array($this->request->server['REQUEST_METHOD'] ?? '', ['GET', 'HEAD']) && ($this->request->server['HTTP_X_REQUESTED_WITH'] ?? '') != 'XMLHttpRequest';
	}

	/**
	 * The address as the visitor sent it
	 *
	 * @return string
	 */
	private function uri(): string {
		$uri = html_entity_decode((string)($this->request->server['REQUEST_URI'] ?? '/'), ENT_QUOTES, 'UTF-8');

		return '/' . ltrim((string)preg_replace('~^https?://[^/]+~i', '', $uri), '/');
	}
}
