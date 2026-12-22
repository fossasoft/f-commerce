<?php
namespace Fcommerce\Catalog\Controller\Error;
/**
 * Class Not Found
 *
 * @package Fcommerce\Catalog\Controller\Error
 */
class NotFound extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('error/not_found');

		$this->document->setTitle($this->language->get('heading_title'));
		$this->document->setRobots('noindex, follow');

		$this->log();

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		if (isset($this->request->get['route'])) {
			$url_data = $this->request->get;

			$route = $url_data['route'];

			unset($url_data['route']);

			$url = '';

			if ($url_data) {
				$url .= '&' . urldecode(http_build_query($url_data, '', '&'));
			}

			$data['breadcrumbs'][] = [
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link($route, $url)
			];
		}

		$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');

		$this->response->setOutput($this->load->view('error/not_found', $data));
	}

	/**
	 * Remember which pages visitors could not find, for Marketing > SEO > Missing pages
	 *
	 * @return void
	 */
	private function log(): void {
		$uri = html_entity_decode((string)($this->request->server['REQUEST_URI'] ?? ''), ENT_QUOTES, 'UTF-8');
		$path = rawurldecode((string)parse_url('http://shop/' . ltrim($uri, '/'), PHP_URL_PATH));

		// Not robots that look for holes, and not missing pictures
		if (!$this->config->get('seo_not_found_log') || $path == '/' || preg_match('~\.(php\d?|env|git|asp|aspx|jsp|cgi|sql|zip|bak|ini|js|css|map|png|jpe?g|gif|webp|svg|ico|woff2?)\b|/(wp-|\.)|index\.php~i', $path) || !mb_check_encoding($path, 'UTF-8')) {
			return;
		}

		$base = (string)parse_url((string)$this->config->get('config_url'), PHP_URL_PATH);

		if ($base && str_starts_with($path, $base)) {
			$path = substr($path, strlen($base));
		}

		$this->load->model('design/seo_redirect');

		$this->model_design_seo_redirect->addNotFound('/' . trim($path, '/'), html_entity_decode((string)($this->request->server['HTTP_REFERER'] ?? ''), ENT_QUOTES, 'UTF-8'));
	}
}
