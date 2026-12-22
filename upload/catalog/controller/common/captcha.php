<?php
namespace Fcommerce\Catalog\Controller\Common;
/**
 * Class Captcha
 *
 * Shows and checks the captcha chosen in System > Settings > Option > Captcha, on the pages ticked there.
 *
 * Can be loaded using $this->load->controller('common/captcha', 'login');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Captcha extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param string $page the page the form is on
	 *
	 * @return string the widget, or '' when the captcha is off for this page
	 */
	public function index(string $page = ''): string {
		$extension_info = $this->extension($page);

		return $extension_info ? (string)$this->load->controller('extension/' . $extension_info['extension'] . '/captcha/' . $extension_info['code'], $page) : '';
	}

	/**
	 * Validate
	 *
	 * @param string $page the page the form is on
	 *
	 * @return string an error message, or '' when the check passed or the captcha is off for this page
	 */
	public function validate(string $page = ''): string {
		$extension_info = $this->extension($page);

		return $extension_info ? (string)$this->load->controller('extension/' . $extension_info['extension'] . '/captcha/' . $extension_info['code'] . '.validate', $page) : '';
	}

	/**
	 * The captcha extension to use on this page
	 *
	 * @param string $page
	 *
	 * @return array<string, mixed>
	 */
	private function extension(string $page): array {
		if ($page === '' || !in_array($page, (array)$this->config->get('config_captcha_page'), true)) {
			return [];
		}

		$code = (string)$this->config->get('config_captcha');

		if (!$code || !$this->config->get('captcha_' . $code . '_status')) {
			return [];
		}

		$this->load->model('setting/extension');

		return $this->model_setting_extension->getExtensionByCode('captcha', $code) ?: [];
	}
}
