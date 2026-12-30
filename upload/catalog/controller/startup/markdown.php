<?php
namespace Fcommerce\Catalog\Controller\Startup;

use Fcommerce\System\Library\Markdown as Library;
use Fcommerce\System\Library\Seo;

/**
 * Class Markdown
 *
 * An AI assistant that asks for text/markdown gets the Markdown version of a page at the page's own address
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Markdown extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$route = (string)($this->request->get['route'] ?? $this->config->get('action_default'));

		if (!$this->config->get('seo_markdown') || !$this->config->get('seo_markdown_accept') || $this->config->get('config_maintenance') || !in_array($route, Seo::INDEX)) {
			return;
		}

		if (!in_array($this->request->server['REQUEST_METHOD'] ?? '', ['GET', 'HEAD']) || isset($this->request->get['builder']) || (int)($this->request->get['page'] ?? 1) > 1) {
			return;
		}

		foreach (Seo::FILTERS as $name) {
			if (!empty($this->request->get[$name])) {
				return;
			}
		}

		// Caches on the way keep the two versions apart
		$this->response->addHeader('Vary: Accept');

		if (Library::preferred((string)($this->request->server['HTTP_ACCEPT'] ?? ''))) {
			$this->config->set('markdown_accept', true);

			$this->request->get['of'] = $route;
			$this->request->get['route'] = 'seo/markdown';
		}
	}
}
