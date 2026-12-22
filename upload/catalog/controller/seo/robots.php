<?php
namespace Fcommerce\Catalog\Controller\Seo;

use Fcommerce\System\Library\Seo;

/**
 * Class Robots
 *
 * robots.txt
 *
 * @package Fcommerce\Catalog\Controller\Seo
 */
class Robots extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$base = (string)parse_url((string)$this->config->get('config_url'), PHP_URL_PATH) ?: '/';

		$rules = [];

		if (!$this->config->get('config_maintenance')) {
			foreach (['system/storage/', 'install/', '*route=account/', '*route=checkout/', '*route=api/', '*route=tool/', '*route=product/compare', '*route=product/search', '*customer_token=', '*sort=', '*limit=', '*filter='] as $path) {
				$rules[] = 'Disallow: ' . ($path[0] == '*' ? '/*' . substr($path, 1) : $base . $path);
			}

			// Addresses of the same pages with words
			if ($this->config->get('config_seo_url')) {
				foreach (['account/account', 'account/login', 'account/register', 'account/wishlist', 'checkout/cart', 'checkout/checkout', 'product/compare', 'product/search'] as $route) {
					$path = (string)parse_url($this->url->link($route, 'language=' . $this->config->get('config_language'), true), PHP_URL_PATH);

					if ($path && $path != $base && !str_contains($this->url->link($route, 'language=' . $this->config->get('config_language'), true), 'route=')) {
						$rules[] = 'Disallow: ' . $path;
					}
				}
			}
		} else {
			$rules[] = 'Disallow: /';
		}

		$lines = ['User-agent: *'];

		foreach (array_unique($rules) as $rule) {
			$lines[] = $rule;
		}

		// AI services the shop does not want
		$blocked = array_intersect((array)$this->config->get('seo_bots'), array_keys(Seo::BOTS));

		if ($blocked) {
			$lines[] = '';

			foreach ($blocked as $bot) {
				$lines[] = 'User-agent: ' . $bot;
			}

			$lines[] = 'Disallow: /';
		}

		$own = Seo::lines($this->config->get('seo_robots'));

		if ($own) {
			$lines[] = '';
			$lines = array_merge($lines, $own);
		}

		if ($this->config->get('seo_sitemap') && !$this->config->get('config_maintenance')) {
			$lines[] = '';
			$lines[] = 'Sitemap: ' . $this->config->get('config_url') . 'sitemap.xml';
		}

		$this->output(implode("\n", $lines) . "\n");
	}

	/**
	 * Index Now
	 *
	 * The file that proves to IndexNow that this shop sent its addresses
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function indexnow(): ?\Fcommerce\System\Engine\Action {
		$key = (string)$this->config->get('seo_indexnow_key');

		if (!$key || !hash_equals('indexnow-' . $key . '.txt', (string)($this->request->get['_route_'] ?? ''))) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$this->output($key);

		return null;
	}

	/**
	 * @param string $text
	 *
	 * @return void
	 */
	private function output(string $text): void {
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('Cache-Control: public, max-age=3600');
		$this->response->setOutput($text);
	}
}
