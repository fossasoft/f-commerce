<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Cookie
 *
 * The cookie notice. The answer can be changed later with the same two buttons, from "Cookie settings" in the footer: EU law
 * asks that a no is as easy as a yes, at any time.
 *
 * Can be called from $this->load->controller('common/cookie');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Cookie extends \Fcommerce\System\Engine\Controller {
	/**
	 * Cookies that analytics and advertising leave behind. After a no they are removed.
	 */
	private const TRACKING = '/^(_ga|_gid|_gat|_gcl|_gac|_dc_gtm|_fbp|_fbc|_ttp|_tt_|ttclid|ttcsid|_uet|_clck|_clsk|_hj|_pin_|tracking$)/';

	/**
	 * Index
	 *
	 * @return string the notice for a visitor who has not answered
	 */
	public function index(): string {
		// Analytics may have written its cookies again while the page was closing
		if (isset($this->session->data['cookie_forget'])) {
			unset($this->session->data['cookie_forget']);

			$this->forget();
		}

		return isset($this->request->cookie['policy']) ? '' : $this->notice();
	}

	/**
	 * The notice again, to change the answer
	 *
	 * @return void
	 */
	public function settings(): void {
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($this->notice());
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$json = [];

		$agree = !empty($this->request->get['agree']) ? '1' : '0';
		$before = \Fcommerce\System\Library\Storefront::consent($this->config, $this->request);

		// Only the shop's own page can give or change an answer, not a link somewhere else
		$own = ($this->request->server['HTTP_SEC_FETCH_SITE'] ?? '') !== 'cross-site';

		if ($this->config->get('config_cookie_id') && $own && ($before === null || !empty($this->request->server['HTTP_X_REQUESTED_WITH']))) {
			$this->load->language('common/cookie');

			$option = [
				'expires'  => time() + 60 * 60 * 24 * 365,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => 'Lax'
			];

			setcookie('policy', $agree, $option);

			if (!$agree) {
				$this->forget();

				unset($this->session->data['tracking'], $this->session->data['tracking_counted']);

				if ($before) {
					$this->session->data['cookie_forget'] = true;
				}
			}

			$json['success'] = $this->language->get('text_success');
			$json['agree'] = (bool)$agree;

			// Code that already runs stops, and code that was left out comes back, only with a new page
			$json['reload'] = $before !== null && $before !== (bool)$agree;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The notice, with the answer so far
	 *
	 * @return string
	 */
	private function notice(): string {
		if (!$this->config->get('config_cookie_id')) {
			return '';
		}

		// Information
		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_cookie_id'));

		if (!$information_info) {
			return '';
		}

		$this->load->language('common/cookie');

		$data['text_cookie'] = sprintf($this->language->get('text_cookie'), $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . $information_info['information_id']));

		$data['agree'] = $this->url->link('common/cookie.confirm', 'language=' . $this->config->get('config_language') . '&agree=1');
		$data['disagree'] = $this->url->link('common/cookie.confirm', 'language=' . $this->config->get('config_language') . '&agree=0');

		$data['answer'] = '';

		if (isset($this->request->cookie['policy'])) {
			$data['answer'] = $this->language->get($this->request->cookie['policy'] ? 'text_agreed' : 'text_disagreed');
		}

		return $this->load->view('common/cookie', $data);
	}

	/**
	 * Remove what analytics left in the browser. Such cookies belong to the shop's address or to the domain above it.
	 *
	 * @return void
	 */
	private function forget(): void {
		$host = explode('.', (string)preg_replace('/:\d+$/', '', (string)($this->request->server['HTTP_HOST'] ?? '')));
		$domains = [''];

		while (count($host) > 1) {
			$domains[] = implode('.', $host);

			array_shift($host);
		}

		foreach (array_keys($this->request->cookie) as $name) {
			if (!preg_match(self::TRACKING, (string)$name)) {
				continue;
			}

			foreach ($domains as $domain) {
				foreach (array_unique(['/', (string)$this->config->get('session_path')]) as $path) {
					setcookie((string)$name, '', ['expires' => 1, 'path' => $path] + ($domain !== '' ? ['domain' => $domain] : []));
				}
			}
		}
	}
}
