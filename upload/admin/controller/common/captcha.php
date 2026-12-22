<?php
namespace Fcommerce\Admin\Controller\Common;
use Fcommerce\System\Library\Captcha as Library;
/**
 * Class Captcha
 *
 * Google reCAPTCHA or Cloudflare Turnstile on the admin login and forgotten password pages,
 * when they are chosen and ticked in System > Settings > Option > Captcha.
 *
 * Can be loaded using $this->load->controller('common/captcha', 'admin_login');
 *
 * @package Fcommerce\Admin\Controller\Common
 */
class Captcha extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param string $page admin_login or admin_forgotten
	 *
	 * @return string the widget, or ''
	 */
	public function index(string $page = ''): string {
		$captcha = new Library($this->config);

		if (!in_array($page, Library::ADMIN_PAGES, true) || !$captcha->active($page)) {
			return '';
		}

		return $captcha->widget($page, substr((string)$this->config->get('config_language_admin'), 0, 2) ?: 'en');
	}

	/**
	 * Validate
	 *
	 * @param string $page admin_login or admin_forgotten
	 *
	 * @return string an error message, or '' when the check passed or the captcha is off
	 */
	public function validate(string $page = ''): string {
		$captcha = new Library($this->config);

		if (!in_array($page, Library::ADMIN_PAGES, true) || !$captcha->active($page)) {
			return '';
		}

		$result = $captcha->verify($this->request->post, $page, fc_get_ip(), (string)($this->request->server['HTTP_HOST'] ?? ''));

		if ($result === '') {
			return '';
		}

		if ($result == 'config' || $result == 'unreachable') {
			$this->log->write('Captcha ' . $captcha->provider() . ' on ' . $page . ': ' . $result);
		}

		$this->load->language('extension/fcommerce/captcha/' . $captcha->provider(), 'captcha');

		return (string)$this->language->get('captcha_error_' . $result);
	}
}
