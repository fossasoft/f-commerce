<?php
namespace Fcommerce\Admin\Controller\Extension\Fcommerce\Captcha;
use Fcommerce\System\Library\Captcha;
/**
 * Class Google
 *
 * Settings for Google reCAPTCHA. Turnstile uses the same page with its own fields.
 *
 * @package Fcommerce\Admin\Controller\Extension\Fcommerce\Captcha
 */
class Google extends \Fcommerce\System\Engine\Controller {
	protected const PROVIDER = 'google';

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$code = static::PROVIDER;
		$route = 'extension/fcommerce/captcha/' . $code;
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->language($route);

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', $token)
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('plugin/extension', $token . '&type=captcha')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link($route, $token)
		];

		$data['provider'] = $code;
		$data['save'] = $this->url->link($route . '.save', $token);
		$data['test'] = $this->url->link($route . '.test', $token);
		$data['back'] = $this->url->link('plugin/extension', $token . '&type=captcha');
		$data['setting'] = $this->url->link('setting/setting', $token);

		$data['status'] = (int)$this->config->get('captcha_' . $code . '_status');
		$data['site_key'] = (string)$this->config->get('captcha_' . $code . '_site_key');
		$data['has_secret'] = (string)$this->config->get('captcha_' . $code . '_secret_key') !== '';

		$data['version'] = (string)($this->config->get('captcha_google_version') ?: 'v2');
		$data['score'] = (string)($this->config->get('captcha_google_score') ?: '0.5');
		$data['google_theme'] = (string)($this->config->get('captcha_google_theme') ?: 'light');

		$data['turnstile_theme'] = (string)($this->config->get('captcha_turnstile_theme') ?: 'auto');
		$data['size'] = (string)($this->config->get('captcha_turnstile_size') ?: 'flexible');
		$data['appearance'] = (string)($this->config->get('captcha_turnstile_appearance') ?: 'always');

		$data['active'] = $this->config->get('config_captcha') == $code;
		$data['pages'] = [];

		foreach (array_intersect(Captcha::PAGES, (array)$this->config->get('config_captcha_page')) as $page) {
			$data['pages'][] = $this->language->get('text_page_' . $page);
		}

		$captcha = new Captcha($this->config);

		$data['widget'] = $captcha->widget('test', substr((string)$this->config->get('config_language_admin'), 0, 2) ?: 'en', $code);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/fcommerce/captcha/captcha', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$code = static::PROVIDER;
		$route = 'extension/fcommerce/captcha/' . $code;

		$this->load->language($route);

		$json = [];

		if (!$this->user->hasPermission('modify', $route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$site_key = trim((string)($post['site_key'] ?? ''));
		$secret_key = trim((string)($post['secret_key'] ?? ''));

		// An empty secret keeps the saved one, so the secret is never sent back to the browser
		if ($secret_key === '') {
			$secret_key = (string)$this->config->get('captcha_' . $code . '_secret_key');
		}

		$status = !empty($post['status']);

		if (!$json) {
			if (($status || $site_key !== '') && !Captcha::validKey($site_key)) {
				$json['error']['site-key'] = $this->language->get('error_site_key');
			}

			if (($status || $secret_key !== '') && !Captcha::validKey($secret_key)) {
				$json['error']['secret-key'] = $this->language->get('error_secret_key');
			}
		}

		if (!$json) {
			$setting = [
				'captcha_' . $code . '_status'     => (int)$status,
				'captcha_' . $code . '_site_key'   => $site_key,
				'captcha_' . $code . '_secret_key' => $secret_key
			];

			if ($code == 'google') {
				$version = (string)($post['version'] ?? 'v2');
				$score = round((float)($post['score'] ?? 0.5), 1);

				$setting['captcha_google_version'] = in_array($version, Captcha::GOOGLE_VERSIONS, true) ? $version : 'v2';
				$setting['captcha_google_score'] = (string)max(0.1, min(0.9, $score));
				$setting['captcha_google_theme'] = ($post['theme'] ?? '') == 'dark' ? 'dark' : 'light';
			} else {
				$theme = (string)($post['theme'] ?? 'auto');
				$size = (string)($post['size'] ?? 'flexible');
				$appearance = (string)($post['appearance'] ?? 'always');

				$setting['captcha_turnstile_theme'] = in_array($theme, ['auto', 'light', 'dark'], true) ? $theme : 'auto';
				$setting['captcha_turnstile_size'] = in_array($size, ['normal', 'flexible', 'compact'], true) ? $size : 'flexible';
				$setting['captcha_turnstile_appearance'] = in_array($appearance, ['always', 'interaction-only'], true) ? $appearance : 'always';
			}

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('captcha_' . $code, $setting);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Test the saved keys with the widget on the settings page
	 *
	 * @return void
	 */
	public function test(): void {
		$code = static::PROVIDER;
		$route = 'extension/fcommerce/captcha/' . $code;

		$this->load->language($route);

		$json = [];

		if (!$this->user->hasPermission('modify', $route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$captcha = new Captcha($this->config);

			$result = $captcha->verify($this->request->post, 'test', fc_get_ip(), (string)($this->request->server['HTTP_HOST'] ?? ''), $code);

			if ($result === '') {
				$json['success'] = $this->language->get('text_test_success');
			} else {
				$json['error'] = $this->language->get('error_' . $result);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
