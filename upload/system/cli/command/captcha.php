<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Library\Captcha as Library;
/**
 * Class Captcha
 *
 * php fc captcha status | enable | disable | configure | pages
 *
 * The way back in when a wrong key locks the admin login: php fc captcha disable --admin-only
 *
 * @package Fcommerce\System\Cli\Command
 */
class Captcha extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Google reCAPTCHA and Cloudflare Turnstile.',
			'commands' => [
				'status'    => ['Show the chosen captcha, whether it is ready and the pages it protects.'],
				'enable'    => ['Choose a captcha and turn it on. Its keys must be saved (configure).', '<google|turnstile>'],
				'disable'   => ['Turn the captcha off everywhere, or only on the admin pages.', '', ['--admin-only' => 'Only the admin login and forgotten password pages.']],
				'configure' => ['Save the keys of a captcha.', '<google|turnstile>', [
					'--site-key=<key>'   => 'The site key.',
					'--secret-key=<key>' => 'The secret key, or - to read it from standard input.',
					'--version=<v>'      => 'Google only: v2, invisible or v3.',
					'--score=<0.1-0.9>'  => 'Google v3 only: the lowest score let through.'
				]],
				'pages'     => ['Choose the pages the captcha protects: register, guest, review, comment, returns, contact, login, forgotten, admin_login, admin_forgotten.', '<page,page,...>']
			]
		];
	}

	public function status(): void {
		$this->can('access', 'setting/setting');

		$config = $this->kernel()->config();
		$captcha = new Library($config);

		$chosen = (string)$config->get('config_captcha');
		$pages = (array)$config->get('config_captcha_page');

		$item = [
			'captcha' => $chosen ?: 'none',
			'ready'   => $captcha->provider() ? 'yes' : 'no',
			'pages'   => implode(', ', array_values(array_intersect(Library::PAGES, $pages))),
			'admin'   => $captcha->active('admin_login') || $captcha->active('admin_forgotten') ? 'protected' : 'not protected'
		];

		foreach (Library::PROVIDERS as $provider) {
			$item[$provider] = ($config->get('captcha_' . $provider . '_status') ? 'on' : 'off') . ', ' . ($config->get('captcha_' . $provider . '_site_key') && $config->get('captcha_' . $provider . '_secret_key') ? 'keys saved' : 'no keys');
		}

		if (defined('FC_ADMIN_CAPTCHA') && !constant('FC_ADMIN_CAPTCHA')) {
			$item['admin'] .= ' (FC_ADMIN_CAPTCHA is false in admin/config.php)';
		}

		$this->out()->item($item, $this->fields());
	}

	public function enable(): void {
		$this->can('modify', 'setting/setting');

		$provider = $this->provider();
		$config = $this->kernel()->config();

		if (!$config->get('captcha_' . $provider . '_site_key') || !$config->get('captcha_' . $provider . '_secret_key')) {
			throw new Error('Save the keys first: php fc captcha configure ' . $provider . ' --site-key=... --secret-key=...');
		}

		Setting::put($this->kernel(), 'config', 'config_captcha', $provider);
		Setting::put($this->kernel(), 'captcha_' . $provider, 'captcha_' . $provider . '_status', '1');

		$this->out()->success(ucfirst($provider) . ' is on. Pages: ' . (implode(', ', (array)$config->get('config_captcha_page')) ?: 'none yet, choose them with php fc captcha pages'));
	}

	public function disable(): void {
		$this->can('modify', 'setting/setting');

		$config = $this->kernel()->config();

		if ($this->flag('admin-only')) {
			$pages = array_values(array_diff((array)$config->get('config_captcha_page'), Library::ADMIN_PAGES));

			Setting::put($this->kernel(), 'config', 'config_captcha_page', $pages);

			$this->out()->success('The admin login and forgotten password pages no longer ask for a captcha.');

			return;
		}

		foreach (Library::PROVIDERS as $provider) {
			if ($config->get('captcha_' . $provider . '_status')) {
				Setting::put($this->kernel(), 'captcha_' . $provider, 'captcha_' . $provider . '_status', '0');
			}
		}

		$this->out()->success('The captcha is off on every page.');
	}

	public function configure(): void {
		$this->can('modify', 'setting/setting');

		$provider = $this->provider();

		$site = (string)$this->option('site-key', '');
		$secret = (string)$this->option('secret-key', '');

		if ($secret === '-') {
			$secret = trim((string)fgets(STDIN));
		}

		if ($site === '' || $secret === '') {
			throw new Error('Give both --site-key and --secret-key.');
		}

		if (!Library::validKey($site) || !Library::validKey($secret)) {
			throw new Error('These keys do not look like ' . $provider . ' keys.');
		}

		$kernel = $this->kernel();
		$code = 'captcha_' . $provider;

		Setting::put($kernel, $code, $code . '_site_key', $site);
		Setting::put($kernel, $code, $code . '_secret_key', $secret);

		if ($provider == 'google' && $this->option('version') !== null) {
			if (!in_array($this->option('version'), Library::GOOGLE_VERSIONS, true)) {
				throw new Error('--version must be one of ' . implode(', ', Library::GOOGLE_VERSIONS) . '.');
			}

			Setting::put($kernel, $code, $code . '_version', (string)$this->option('version'));
		}

		if ($provider == 'google' && $this->option('score') !== null) {
			$score = (float)$this->option('score');

			if ($score < 0.1 || $score > 0.9) {
				throw new Error('--score must be between 0.1 and 0.9.');
			}

			Setting::put($kernel, $code, $code . '_score', (string)$score);
		}

		$this->out()->success(ucfirst($provider) . ' keys saved. Turn it on with: php fc captcha enable ' . $provider);
	}

	public function pages(): void {
		$this->can('modify', 'setting/setting');

		$this->kernel();

		$pages = array_values(array_filter(array_map('trim', explode(',', $this->arg(0, 'page,page,...')))));

		foreach ($pages as $page) {
			if (!in_array($page, Library::PAGES, true)) {
				throw new Error('Unknown page ' . $page . '. Pages: ' . implode(', ', Library::PAGES) . '.');
			}
		}

		Setting::put($this->kernel(), 'config', 'config_captcha_page', $pages);

		$this->out()->success('The captcha protects: ' . implode(', ', $pages) . '.');
	}

	private function provider(): string {
		$this->kernel();

		$provider = $this->arg(0, 'google|turnstile');

		if (!in_array($provider, Library::PROVIDERS, true)) {
			throw new Error('Use google or turnstile.');
		}

		return $provider;
	}
}
