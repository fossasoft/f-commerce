<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Footer
 *
 * Can be called from $this->load->controller('common/footer');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Footer extends \Fcommerce\System\Engine\Controller {
	/**
	 * Marks the place of the legal links in a footer that does not have them
	 */
	private const LEGAL = '<!--fc:legal-->';

	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/footer');

		// Article
		$this->load->model('cms/article');

		$article_total = $this->model_cms_article->getTotalArticles();

		if ($article_total && $this->feature->on('blog')) {
			$data['blog'] = $this->url->link('cms/blog', 'language=' . $this->config->get('config_language'));
		} else {
			$data['blog'] = '';
		}

		// Information
		$data['informations'] = [];

		$this->load->model('catalog/information');

		$results = $this->model_catalog_information->getInformations();

		foreach ($results as $result) {
			$data['informations'][] = ['href' => $this->url->link('information/information', 'language=' . $this->config->get('config_language') . '&information_id=' . $result['information_id'])] + $result;
		}

		$data['contact'] = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
		$data['return'] = $this->url->link('account/returns.add', 'language=' . $this->config->get('config_language'));

		// Withdraw from an order, on every page as EU law asks
		$data['withdrawal'] = $this->feature->on('withdrawal', 'footer') ? $this->url->link('account/withdrawal', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : '')) : '';

		// Change the answer about cookies
		$data['cookie_settings'] = $this->config->get('config_cookie_id') ? $this->url->link('common/cookie.settings', 'language=' . $this->config->get('config_language')) : '';

		// Products that are called back, as long as there are any
		$data['recall'] = '';

		if ($this->feature->on('recall', 'footer') && (new \Fcommerce\System\Library\Recall($this->registry))->open()) {
			$data['recall'] = $this->url->link('information/recall', 'language=' . $this->config->get('config_language'));
		}

		// The accessibility statement has its own place, so it is not in the list of pages a second time
		$data['accessibility'] = '';

		foreach ($data['informations'] as $key => $information) {
			if ((int)$information['information_id'] == (int)$this->config->get('legal_accessibility_id')) {
				$data['accessibility'] = $information['href'];
				$data['text_accessibility'] = $information['title'];

				unset($data['informations'][$key]);
			}
		}

		if ($this->config->get('config_gdpr_id')) {
			$data['gdpr'] = $this->url->link('information/gdpr', 'language=' . $this->config->get('config_language'));
		} else {
			$data['gdpr'] = '';
		}

		$data['sitemap'] = $this->url->link('information/sitemap', 'language=' . $this->config->get('config_language'));
		$data['manufacturer'] = $this->url->link('product/manufacturer', 'language=' . $this->config->get('config_language'));

		if ($this->config->get('config_affiliate_status')) {
			$data['affiliate'] = $this->url->link('account/affiliate', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));
		} else {
			$data['affiliate'] = '';
		}

		$data['special'] = $this->url->link('product/special', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));
		$data['account'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));
		$data['order'] = $this->url->link('account/order', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));
		$data['wishlist'] = $this->url->link('account/wishlist', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));
		$data['newsletter'] = $this->url->link('account/newsletter', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));

		// Who the shop is, on every page as EU law asks
		$data['company'] = $this->feature->on('company', 'footer') ? $this->company() : '';

		$data['name'] = $this->config->get('config_name');

		$data['powered'] = sprintf($this->language->get('text_powered'), $this->config->get('config_name'), date('Y', time()));

		// Who's Online
		if ($this->config->get('config_customer_online') && !$this->config->get('builder_preview')) {
			$this->load->model('tool/online');

			if (isset($this->request->server['HTTP_HOST']) && isset($this->request->server['REQUEST_URI'])) {
				$url = (!empty($this->request->server['HTTPS']) ? 'https://' : 'http://') . $this->request->server['HTTP_HOST'] . $this->request->server['REQUEST_URI'];
			} else {
				$url = '';
			}

			if (isset($this->request->server['HTTP_REFERER'])) {
				$referer = $this->request->server['HTTP_REFERER'];
			} else {
				$referer = '';
			}

			$this->model_tool_online->addOnline(fc_get_ip(), $this->customer->getId(), $url, $referer);
		}

		$data['bootstrap'] = fc_asset('catalog/view/javascript/bootstrap/js/bootstrap.bundle.min.js', DIR_FCOMMERCE);
		$data['scripts'] = array_map(static fn (array $file): array => ['href' => fc_asset($file['href'], DIR_FCOMMERCE)] + $file, $this->document->getScripts('footer'));
		$data['cookie'] = $this->config->get('builder_preview') ? '' : $this->load->controller('common/cookie');

		// Design > Custom Code, at the end of the page. It goes with the cookie notice, so every theme shows it.
		if ($this->config->get('custom_code_status') && !$this->config->get('builder_preview')) {
			$code = html_entity_decode((string)$this->config->get('custom_code_body'), ENT_QUOTES, 'UTF-8');

			$data['cookie'] .= \Fcommerce\System\Library\Storefront::customCode($code, (int)$this->config->get('custom_code_body_consent'), $this->config, $this->request);
		}

		// A theme with its own footer may not have these links yet. They go where it prints the cookie notice.
		$data['cookie'] = self::LEGAL . $data['cookie'];

		$output = $this->load->view('common/footer', $data);

		$legal = [
			'withdrawal'      => $data['withdrawal'] && !str_contains($output, 'data-fc-withdrawal') ? $data['withdrawal'] : '',
			'cookie_settings' => $data['cookie_settings'] && !str_contains($output, 'data-fc-cookie') ? $data['cookie_settings'] : '',
			'recall'          => $data['recall'] && !str_contains($output, 'data-fc-recall') ? $data['recall'] : '',
			'accessibility'   => $data['accessibility'] && !str_contains($output, 'data-fc-accessibility') ? $data['accessibility'] : '',
			'company'         => $data['company'] && !str_contains($output, 'data-fc-company') ? $data['company'] : ''
		];

		$strip = array_filter($legal) ? $this->load->view('common/legal', $legal) : '';

		// Not even the cookie notice is in this theme: then at the end of the page
		if ($strip !== '' && !str_contains($output, self::LEGAL)) {
			$end = strripos($output, '</body>');

			return $end === false ? $output . $strip : substr_replace($output, $strip, $end, 0);
		}

		return str_replace(self::LEGAL, $strip, $output);
	}
	/**
	 * The details of the company as small print
	 *
	 * @return string
	 */
	private function company(): string {
		$texts = $this->load->texts('common/company');

		$lines = (new \Fcommerce\System\Library\Legal($this->registry))->company((int)$this->config->get('config_store_id'), (int)$this->config->get('config_language_id'), $texts);

		return $lines ? $this->load->view('common/company', ['lines' => $lines, 'small' => true] + $texts) : '';
	}
}
