<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Captcha;
/**
 * Class Google
 *
 * Google reCAPTCHA for the shop's forms. The work is done by \Fcommerce\System\Library\Captcha.
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Captcha
 */
class Google extends \Fcommerce\System\Engine\Controller {
	protected const PROVIDER = 'google';

	/**
	 * Index
	 *
	 * @param string $page the page the form is on, one of \Fcommerce\System\Library\Captcha::PAGES
	 *
	 * @return string the widget
	 */
	public function index(string $page = ''): string {
		$captcha = new \Fcommerce\System\Library\Captcha($this->config);

		return $captcha->widget($this->page($page), substr((string)$this->config->get('config_language'), 0, 2), static::PROVIDER);
	}

	/**
	 * Validate
	 *
	 * @param string $page the page the form is on
	 *
	 * @return string an error message, or '' when the check passed
	 */
	public function validate(string $page = ''): string {
		$this->load->language('extension/fcommerce/captcha/' . static::PROVIDER);

		$captcha = new \Fcommerce\System\Library\Captcha($this->config);

		$result = $captcha->verify($this->request->post, $this->page($page), fc_get_ip(), (string)($this->request->server['HTTP_HOST'] ?? ''), static::PROVIDER);

		if ($result === '') {
			return '';
		}

		if ($result == 'config' || $result == 'unreachable') {
			$this->log->write('Captcha ' . static::PROVIDER . ': ' . $result);
		}

		return $this->language->get('error_' . $result) ?: $this->language->get('error_captcha');
	}

	/**
	 * The page the form is on, sent to the provider as the action. Callers name it; older callers are mapped from the route.
	 *
	 * @param string $page
	 *
	 * @return string
	 */
	protected function page(string $page = ''): string {
		if (in_array($page, \Fcommerce\System\Library\Captcha::PAGES, true)) {
			return $page;
		}

		$route = (string)($this->request->get['route'] ?? '');
		$route = preg_replace('/[.|].*$/', '', $route);

		$pages = [
			'account/register'     => 'register',
			'checkout/register'    => 'guest',
			'product/review'       => 'review',
			'product/product'      => 'review',
			'cms/comment'          => 'comment',
			'cms/blog'             => 'comment',
			'account/returns'      => 'returns',
			'information/contact'  => 'contact',
			'account/login'        => 'login',
			'checkout/login'       => 'login',
			'account/forgotten'    => 'forgotten',
			'checkout/checkout'    => 'guest'
		];

		return $pages[$route] ?? 'form';
	}
}
