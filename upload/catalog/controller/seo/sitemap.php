<?php
namespace Fcommerce\Catalog\Controller\Seo;
/**
 * Class Sitemap
 *
 * sitemap.xml lists one file for each kind of page. Each of those lists the pages in every language, with their pictures.
 *
 * @package Fcommerce\Catalog\Controller\Seo
 */
class Sitemap extends \Fcommerce\System\Engine\Controller {
	/**
	 * Pages in one file. With many languages and pictures the file stays far below the 50 MB that search engines take.
	 */
	private const LIMIT = 2000;
	private const TYPES = ['page', 'category', 'product', 'manufacturer', 'information', 'article'];

	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		if (!$this->config->get('seo_sitemap')) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$this->load->model('design/sitemap');

		$xml = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach (self::TYPES as $type) {
			if ($type != 'page' && !$this->config->get('seo_sitemap_' . $type)) {
				continue;
			}

			$info = $type == 'page' ? ['total' => 1, 'modified' => ''] : $this->model_design_sitemap->getTotal($type);

			for ($page = 1; $page <= ceil($info['total'] / self::LIMIT); $page++) {
				$xml .= '<sitemap><loc>' . $this->escape($this->config->get('config_url') . 'sitemap-' . $type . '-' . $page . '.xml') . '</loc>' . $this->modified((string)$info['modified']) . "</sitemap>\n";
			}
		}

		$this->output($xml . '</sitemapindex>');

		return null;
	}

	/**
	 * Part
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function part(): ?\Fcommerce\System\Engine\Action {
		$type = (string)($this->request->get['type'] ?? '');
		$page = (int)($this->request->get['page'] ?? 1);

		if (!$this->config->get('seo_sitemap') || !in_array($type, self::TYPES) || $page < 1 || ($type == 'page' && $page > 1) || ($type != 'page' && !$this->config->get('seo_sitemap_' . $type))) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$this->load->model('design/sitemap');
		$this->load->model('localisation/language');

		if ($type == 'page') {
			$items = [];

			foreach ($this->model_design_sitemap->getRoutes() as $route) {
				$items[] = ['route' => $route, 'args' => '', 'modified' => '', 'images' => []];
			}
		} else {
			$items = $this->model_design_sitemap->getItems($type, ($page - 1) * self::LIMIT, self::LIMIT, (bool)$this->config->get('seo_sitemap_image'));
		}

		if (!$items) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$languages = $this->model_localisation_language->getLanguages();
		$language_id = $this->config->get('config_language_id');

		// Every page's address in every language
		$links = [];

		foreach ($languages as $language) {
			$this->config->set('config_language_id', $language['language_id']);

			if ($this->registry->has('seo_url')) {
				$this->registry->get('seo_url')->preload(['route', 'language', ['category' => 'path', 'page' => 'route'][$type] ?? $type . '_id']);
			}

			foreach ($items as $key => $item) {
				$links[$key][$language['code']] = $this->escape($this->url->link($item['route'], 'language=' . $language['code'] . $item['args'], true));
			}
		}

		$this->config->set('config_language_id', $language_id);

		$codes = array_keys($languages);
		$shorts = array_count_values(array_map(static fn (string $code): string => explode('-', $code)[0], $codes));

		$xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		foreach ($items as $key => $item) {
			$alternates = '';

			if (count($links[$key]) > 1) {
				foreach ($links[$key] as $code => $link) {
					$parts = explode('-', $code);

					$alternates .= '<xhtml:link rel="alternate" hreflang="' . ($shorts[$parts[0]] > 1 ? $parts[0] . '-' . strtoupper($parts[1] ?? $parts[0]) : $parts[0]) . '" href="' . $link . '"/>';
				}

				$default = $links[$key][$this->config->get('config_language_catalog')] ?? '';

				if ($default) {
					$alternates .= '<xhtml:link rel="alternate" hreflang="x-default" href="' . $default . '"/>';
				}
			}

			$images = '';

			foreach ($item['images'] as $image) {
				$images .= '<image:image><image:loc>' . $this->escape($this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', html_entity_decode($image, ENT_QUOTES, 'UTF-8'))))) . '</image:loc></image:image>';
			}

			foreach (array_unique($links[$key]) as $link) {
				$xml .= '<url><loc>' . $link . '</loc>' . $this->modified((string)$item['modified']) . $alternates . $images . "</url>\n";
			}
		}

		$this->output($xml . '</urlset>');

		return null;
	}

	/**
	 * Style
	 *
	 * Makes the sitemap readable for people who open it
	 *
	 * @return void
	 */
	public function style(): void {
		$this->load->language('information/sitemap');

		$this->response->addHeader('Content-Type: text/xsl; charset=utf-8');
		$this->response->addHeader('Cache-Control: public, max-age=86400');
		$this->response->setOutput($this->load->view('common/sitemap_style', ['name' => $this->config->get('config_name'), 'heading_title' => $this->language->get('heading_title')]));
	}

	/**
	 * @param string $xml
	 *
	 * @return void
	 */
	private function output(string $xml): void {
		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->addHeader('Cache-Control: public, max-age=3600');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . $this->escape($this->config->get('config_url') . 'sitemap.xsl') . '"?>' . "\n" . $xml . "\n");
	}

	/**
	 * @param string $date
	 *
	 * @return string
	 */
	private function modified(string $date): string {
		$time = $date && !str_starts_with($date, '0000') ? strtotime($date) : 0;

		return $time ? '<lastmod>' . date('c', $time) . '</lastmod>' : '';
	}

	/**
	 * @param string $text
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}
}
