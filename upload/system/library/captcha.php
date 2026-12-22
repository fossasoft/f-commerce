<?php
namespace Fcommerce\System\Library;
/**
 * Class Captcha
 *
 * Google reCAPTCHA (v2 checkbox, v2 invisible, v3) and Cloudflare Turnstile for the shop and the admin.
 * The shop uses it through the captcha extensions extension/fcommerce/captcha/google and
 * extension/fcommerce/captcha/turnstile. The admin login and password reset use it directly.
 *
 * Settings (System > Settings > Option > Captcha, and each captcha extension):
 *   config_captcha        google, turnstile (or basic, which this class does not handle)
 *   config_captcha_page   pages to protect: register, guest, review, comment, returns, contact,
 *                         login, forgotten, admin_login, admin_forgotten
 *   captcha_google_*      status, site_key, secret_key, version (v2, invisible, v3), score, theme
 *   captcha_turnstile_*   status, site_key, secret_key, theme, size, appearance
 *
 * If a wrong key locks you out of the admin, add define('FC_ADMIN_CAPTCHA', false); to admin/config.php.
 *
 * @package Fcommerce\System\Library
 */
class Captcha {
	public const PROVIDERS = ['google', 'turnstile'];

	public const PAGES = ['register', 'guest', 'review', 'comment', 'returns', 'contact', 'login', 'forgotten', 'admin_login', 'admin_forgotten'];

	public const ADMIN_PAGES = ['admin_login', 'admin_forgotten'];

	public const GOOGLE_VERSIONS = ['v2', 'invisible', 'v3'];

	private const VERIFY = [
		'google'    => 'https://www.google.com/recaptcha/api/siteverify',
		'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
	];

	private const FIELD = [
		'google'    => 'g-recaptcha-response',
		'turnstile' => 'cf-turnstile-response'
	];

	/**
	 * @var \Fcommerce\System\Engine\Config
	 */
	private object $config;

	/**
	 * Constructor
	 *
	 * @param object $config the registry's config
	 */
	public function __construct(object $config) {
		$this->config = $config;
	}

	/**
	 * The provider that is chosen, turned on and has both keys, or ''
	 *
	 * @param string $provider check this provider instead of the chosen one
	 *
	 * @return string
	 */
	public function provider(string $provider = ''): string {
		$code = $provider ?: (string)$this->config->get('config_captcha');

		if (!in_array($code, self::PROVIDERS, true) || !$this->config->get('captcha_' . $code . '_status')) {
			return '';
		}

		if (!self::validKey((string)$this->config->get('captcha_' . $code . '_site_key')) || !self::validKey((string)$this->config->get('captcha_' . $code . '_secret_key'))) {
			return '';
		}

		return $code;
	}

	/**
	 * Is the captcha on for this page?
	 *
	 * @param string $page one of PAGES
	 *
	 * @return bool
	 */
	public function active(string $page): bool {
		if (!in_array($page, self::PAGES, true) || !$this->provider()) {
			return false;
		}

		if (in_array($page, self::ADMIN_PAGES, true) && defined('FC_ADMIN_CAPTCHA') && !constant('FC_ADMIN_CAPTCHA')) {
			return false;
		}

		return in_array($page, (array)$this->config->get('config_captcha_page'), true);
	}

	/**
	 * The HTML for the widget. Put it inside the form: the token is sent with the form.
	 *
	 * @param string $page     one of PAGES, sent to the provider as the action
	 * @param string $language two letter language code for the widget, such as en or el
	 * @param string $provider show this provider instead of the chosen one (for the test on the settings page)
	 *
	 * @return string
	 */
	public function widget(string $page, string $language = 'en', string $provider = ''): string {
		$code = $this->provider($provider);

		if (!$code) {
			return '';
		}

		$e = static fn ($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

		$key = (string)$this->config->get('captcha_' . $code . '_site_key');
		$action = preg_replace('/[^a-z_]/', '', $page);
		$language = preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $language) ? strtolower($language) : 'en';
		$id = 'fc-captcha-' . bin2hex(random_bytes(4));

		if ($code == 'google') {
			$version = (string)$this->config->get('captcha_google_version');

			if (!in_array($version, self::GOOGLE_VERSIONS, true)) {
				$version = 'v2';
			}

			$theme = $this->config->get('captcha_google_theme') == 'dark' ? 'dark' : 'light';

			if ($version == 'v3') {
				$script = 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode($key) . '&hl=' . rawurlencode($language);
				$attributes = 'data-version="v3"';
			} else {
				$script = 'https://www.google.com/recaptcha/api.js?render=explicit&onload=fcCaptchaReady&hl=' . rawurlencode($language);
				$attributes = 'data-version="' . $version . '" data-theme="' . $theme . '"';
			}
		} else {
			$theme = (string)$this->config->get('captcha_turnstile_theme');
			$size = (string)$this->config->get('captcha_turnstile_size');
			$appearance = (string)$this->config->get('captcha_turnstile_appearance');

			$theme = in_array($theme, ['auto', 'light', 'dark'], true) ? $theme : 'auto';
			$size = in_array($size, ['normal', 'flexible', 'compact'], true) ? $size : 'flexible';
			$appearance = in_array($appearance, ['always', 'interaction-only'], true) ? $appearance : 'always';

			$script = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=fcCaptchaReady';
			$attributes = 'data-theme="' . $theme . '" data-size="' . $size . '" data-appearance="' . $appearance . '" data-language="' . $e($language) . '"';
		}

		$html  = '<div class="mb-3 fc-captcha" id="input-captcha">';
		$html .= '<div id="' . $id . '" class="fc-captcha-widget" data-provider="' . $code . '" data-sitekey="' . $e($key) . '" data-action="' . $e($action) . '" data-src="' . $e($script) . '" ' . $attributes . '></div>';
		$html .= '<div id="error-captcha" class="invalid-feedback"></div>';
		$html .= '</div>';
		$html .= '<script>' . self::script() . '</script>';

		return $html;
	}

	/**
	 * Check the token the form sent
	 *
	 * @param array<string, mixed> $post     the form fields
	 * @param string               $page     the page the widget was shown on
	 * @param string               $ip       the visitor's address
	 * @param string               $host     the host name the form was sent to
	 * @param string               $provider check this provider instead of the chosen one
	 *
	 * @return string '' when the check passed, or why it failed: missing, invalid, expired, action, score, host, unreachable, config
	 */
	public function verify(array $post, string $page, string $ip = '', string $host = '', string $provider = ''): string {
		$code = $this->provider($provider);

		if (!$code) {
			return 'config';
		}

		$token = $post[self::FIELD[$code]] ?? '';

		if (!is_string($token) || $token === '' || strlen($token) > 4096) {
			return 'missing';
		}

		$fields = [
			'secret'   => (string)$this->config->get('captcha_' . $code . '_secret_key'),
			'response' => $token
		];

		if (filter_var($ip, FILTER_VALIDATE_IP)) {
			$fields['remoteip'] = $ip;
		}

		if ($code == 'turnstile') {
			$fields['idempotency_key'] = sprintf('%08x-%04x-4%03x-%04x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0x8000, 0xbfff), random_int(0, 0xffffffffffff));
		}

		$result = self::post(self::VERIFY[$code], $fields);

		if ($result === null) {
			return 'unreachable';
		}

		if (empty($result['success'])) {
			$errors = (array)($result['error-codes'] ?? []);

			if (array_intersect($errors, ['timeout-or-duplicate'])) {
				return 'expired';
			}

			if (array_intersect($errors, ['invalid-input-secret', 'missing-input-secret'])) {
				return 'config';
			}

			return 'invalid';
		}

		$action = preg_replace('/[^a-z_]/', '', $page);
		$v3 = $code == 'google' && $this->config->get('captcha_google_version') == 'v3';

		// The providers' public test keys pass every token and report no action and a fixed host name
		$test = self::testKey($code, (string)$this->config->get('captcha_' . $code . '_secret_key'));

		// Google sends the action only for v3. Turnstile sends the action the widget was given.
		if (($v3 || $code == 'turnstile') && !$test && (!isset($result['action']) || $result['action'] !== $action)) {
			return 'action';
		}

		if ($v3) {
			$minimum = (float)($this->config->get('captcha_google_score') ?: 0.5);

			if (!isset($result['score']) || (float)$result['score'] < max(0.1, min(0.9, $minimum))) {
				return 'score';
			}
		}

		// The token must have been made on this site. A test key reports a fixed host name, so it is skipped then.
		if (!$test && ($host === '' || empty($result['hostname']))) {
			return 'host';
		}

		if (!$test) {
			$host = strtolower(preg_replace('/:\d+$/', '', $host));
			$from = strtolower((string)$result['hostname']);

			if ($from !== $host && 'www.' . $from !== $host && $from !== 'www.' . $host) {
				return 'host';
			}
		}

		return '';
	}

	/**
	 * Site and secret keys are short strings of letters, digits, - and _
	 *
	 * @param string $key
	 *
	 * @return bool
	 */
	/**
	 * Is this one of the providers' public test secret keys? They accept every token.
	 *
	 * @param string $code
	 * @param string $secret
	 *
	 * @return bool
	 */
	public static function testKey(string $code, string $secret): bool {
		if ($code == 'google') {
			return $secret === '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
		}

		return (bool)preg_match('/^[123]x0{31}AA$/D', $secret);
	}

		public static function validKey(string $key): bool {
		return (bool)preg_match('/^[A-Za-z0-9_\-.]{10,200}$/', $key);
	}

	/**
	 * POST a form to the provider over HTTPS and decode the JSON answer
	 *
	 * @param string               $url
	 * @param array<string, mixed> $fields
	 *
	 * @return ?array<string, mixed>
	 */
	private static function post(string $url, array $fields): ?array {
		if (!function_exists('curl_init')) {
			return null;
		}

		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => http_build_query($fields),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 10,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_HTTPHEADER     => ['Accept: application/json'],
			CURLOPT_USERAGENT      => 'f-commerce'
		]);

		$body = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		curl_close($curl);

		if (!is_string($body) || $status != 200) {
			return null;
		}

		$json = json_decode($body, true);

		return is_array($json) ? $json : null;
	}

	/**
	 * The script that draws every widget on the page, also in forms loaded later, and gets a new token
	 * after each form is sent, because a token works only once.
	 *
	 * @return string
	 */
	private static function script(): string {
		return <<<'JS'
(function(){
if(window.fcCaptcha){window.fcCaptcha.start();return;}
var C=window.fcCaptcha={ids:{},tick:null,
load:function(src){if(!document.querySelector('script[src="'+src.replace(/"/g,'')+'"]')){var s=document.createElement('script');s.src=src;s.async=true;s.defer=true;document.head.appendChild(s);}},
start:function(){document.querySelectorAll('.fc-captcha-widget:not([data-done])').forEach(function(el){C.load(el.getAttribute('data-src'));});C.render();clearInterval(C.tick);var n=0;C.tick=setInterval(function(){C.render();if(++n>60||!document.querySelector('.fc-captcha-widget:not([data-done])'))clearInterval(C.tick);},500);},
render:function(){document.querySelectorAll('.fc-captcha-widget:not([data-done])').forEach(function(el){
var p=el.getAttribute('data-provider'),v=el.getAttribute('data-version'),k=el.getAttribute('data-sitekey'),a=el.getAttribute('data-action');
if(p=='turnstile'){if(!window.turnstile||!turnstile.render)return;el.setAttribute('data-done',1);
C.ids[el.id]=turnstile.render(el,{sitekey:k,action:a,theme:el.getAttribute('data-theme'),size:el.getAttribute('data-size'),appearance:el.getAttribute('data-appearance'),language:el.getAttribute('data-language'),'response-field-name':'cf-turnstile-response'});
}else if(v=='v3'){if(!window.grecaptcha||!grecaptcha.execute)return;el.setAttribute('data-done',1);
var i=document.createElement('input');i.type='hidden';i.name='g-recaptcha-response';el.appendChild(i);
var get=function(){grecaptcha.ready(function(){grecaptcha.execute(k,{action:a}).then(function(t){i.value=t;});});};
get();el.fcRefresh=get;setInterval(get,100000);
}else{if(!window.grecaptcha||!grecaptcha.render)return;el.setAttribute('data-done',1);
var o={sitekey:k,theme:el.getAttribute('data-theme')};if(v=='invisible'){o.size='invisible';o.badge='inline';}
var id=C.ids[el.id]=grecaptcha.render(el,o);
if(v=='invisible'){var f=el.closest('form');if(f){f.addEventListener('submit',function(e){if(grecaptcha.getResponse(id))return;
e.preventDefault();e.stopImmediatePropagation();grecaptcha.execute(id);
var w=setInterval(function(){if(grecaptcha.getResponse(id)){clearInterval(w);if(f.requestSubmit)f.requestSubmit();else f.submit();}},200);setTimeout(function(){clearInterval(w);},120000);},true);}}
}});},
reset:function(){document.querySelectorAll('.fc-captcha-widget[data-done]').forEach(function(el){var id=C.ids[el.id];
if(el.fcRefresh){el.fcRefresh();}else if(el.getAttribute('data-provider')=='turnstile'){if(window.turnstile)turnstile.reset(id);}else if(window.grecaptcha){grecaptcha.reset(id);}});}};
window.fcCaptchaReady=C.render;
if(window.jQuery){jQuery(document).ajaxComplete(function(e,x,s){if(s&&typeof s.data=='string'&&/(g-recaptcha|cf-turnstile)-response=/.test(s.data))C.reset();});}
C.start();
})();
JS;
	}
}
