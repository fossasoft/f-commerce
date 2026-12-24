<?php
namespace Fcommerce\Install\Controller\Install;
/**
 * Class Setup
 *
 * The six install screens: welcome, check, database, shop, email, done. Plain forms, no JavaScript needed.
 *
 * @package Fcommerce\Install\Controller\Install
 */
class Setup extends \Fcommerce\System\Engine\Controller {
	private const STEPS = 6;

	/**
	 * Welcome
	 *
	 * @return void
	 */
	public function index(): void {
		$this->page('welcome', 1, ['next' => $this->link('check')]);
	}

	/**
	 * Check
	 *
	 * @return void
	 */
	public function check(): void {
		$requirements = \Setup::requirements();
		$folders = \Setup::folders();

		$this->page('check', 2, [
			'requirements' => $requirements,
			'folders'      => $folders,
			'php_version'  => PHP_VERSION,
			'https'        => str_starts_with(HTTP_SERVER, 'https://'),
			'ready'        => !in_array(false, $requirements, true) && !in_array(false, $folders, true),
			'retry'        => $this->link('check'),
			'back'         => $this->link('index'),
			'next'         => $this->link('database')
		]);
	}

	/**
	 * Unlock
	 *
	 * @return void
	 */
	public function unlock(): void {
		$installed = \Setup::configured() && !\Setup::pending();
		$error = '';

		// Nothing to unlock any more, and a finished shop needs no code file
		if ($installed && !\Setup::mailing()) {
			$this->response->redirect($this->link('done', true));
		}

		if (!\Setup::folder()) {
			$this->load->language('install/setup');

			$this->page('unlock', $installed ? 0 : 3, ['error' => $this->language->get('error_storage'), 'installed' => $installed, 'blocked' => true]);

			return;
		}

		$code = \Setup::code();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (hash_equals($code, strtoupper(trim((string)($this->request->post['code'] ?? ''))))) {
				setcookie('fc_setup', \Setup::pass($code), [
					'expires'  => 0,
					'path'     => rtrim(dirname($this->request->server['SCRIPT_NAME']), '/') . '/',
					'secure'   => str_starts_with(HTTP_SERVER, 'https://'),
					'httponly' => true,
					'samesite' => 'Strict'
				]);

				$this->response->redirect($this->url->link('install/setup.database', 'language=' . $this->config->get('language_code'), true));
			}

			sleep(1);

			$error = 'error_code';
		}

		$this->page('unlock', $installed ? 0 : 3, [
			'error'     => $error,
			'installed' => $installed,
			'file'      => \Setup::codeFile(),
			'action'    => $this->link('unlock')
		]);
	}

	/**
	 * Database
	 *
	 * @return void
	 */
	public function database(): void {
		// The guard checks this too: never rely on one check alone
		if (!\Fcommerce\Install\Controller\Startup\Guard::unlocked($this->request)) {
			$this->response->redirect($this->link('unlock', true));
		}

		$data = [
			'db_driver'   => extension_loaded('mysqli') ? 'mysqli' : 'pdo',
			'db_hostname' => 'localhost',
			'db_username' => '',
			'db_password' => '',
			'db_database' => '',
			'db_port'     => '3306',
			'db_prefix'   => 'fc_',
			'db_ssl_key'  => '',
			'db_ssl_cert' => '',
			'db_ssl_ca'   => ''
		];

		$error = '';
		$files = [];

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (['db_hostname', 'db_username', 'db_password', 'db_database', 'db_port', 'db_prefix', 'db_ssl_ca'] as $key) {
				$data[$key] = $this->input($key, $key != 'db_password');
			}

			if ($data['db_hostname'] === '' || $data['db_username'] === '' || $data['db_database'] === '') {
				$error = 'error_db_required';
			} elseif (!preg_match('/^[a-z][a-z0-9_]{0,19}$/', $data['db_prefix'])) {
				$error = 'error_db_prefix';
			} elseif (!ctype_digit($data['db_port'])) {
				$error = 'error_db_port';
			} else {
				$error = \Setup::test($data);
			}

			if (!$error) {
				$this->load->helper('db_schema');

				$db = \Setup::connect($data);

				if (\Setup::tables($db, $data['db_prefix']) && !\Setup::owns($db, $data['db_prefix'], \Setup::pending())) {
					$error = 'error_db_tables';
				}
			}

			if (!$error) {
				\Setup::begin();

				foreach (\Setup::config($data, HTTP_FCOMMERCE) as $file => $content) {
					if (!\Setup::write(DIR_FCOMMERCE . $file, $content)) {
						$files[$file] = $content;
					}
				}

				if (!$files) {
					$this->response->redirect($this->link('shop', true));
				}
			}
		}

		$this->page('database', 3, [
			'error'  => $error,
			'files'  => $files,
			'values' => array_diff_key($data, ['db_password' => '']),
			'action' => $this->link('database'),
			'back'   => $this->link('check'),
			'next'   => $this->link('shop')
		]);
	}

	/**
	 * Shop
	 *
	 * @return void
	 */
	public function shop(): void {
		if (!\Fcommerce\Install\Controller\Startup\Guard::unlocked($this->request)) {
			$this->response->redirect($this->link('unlock', true));
		}

		if (!\Setup::written()) {
			$this->response->redirect($this->link('database', true));
		}

		$language = $this->config->get('language_code');

		$data = [
			'name'       => '',
			'firstname'  => '',
			'lastname'   => '',
			'username'   => 'admin',
			'email'      => '',
			'country_id' => '84',
			'currency'   => 'EUR',
			'language'   => 'en-gb',
			'demo'       => '0'
		];

		$error = '';
		$countries = \Setup::countries($language);

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($data) as $key) {
				$data[$key] = $this->input($key);
			}

			// Shops start in English; other languages are added later with language packs
			$data['language'] = 'en-gb';

			$password = $this->input('password', false);

			if ($data['name'] === '' || $data['firstname'] === '' || $data['lastname'] === '') {
				$error = 'error_shop_required';
			} elseif (!preg_match('/^[\p{L}0-9._@-]{3,20}$/u', $data['username'])) {
				$error = 'error_username';
			} elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 96) {
				$error = 'error_email';
			} elseif (mb_strlen($password) < 10 || strlen($password) > 72) {
				$error = 'error_password';
			} elseif (!isset($countries[(int)$data['country_id']]) || !isset(\Setup::currencies()[$data['currency']])) {
				$error = 'error_country';
			} else {
				$this->load->helper('db_schema');

				// The shop escapes text when it is saved, so stored values follow the same rule
				$shop = array_map(fn (string $value): string => htmlspecialchars($value, ENT_COMPAT, 'UTF-8'), $data);
				$shop['password'] = $password;

				try {
					\Setup::install(\Setup::readConfig(), $shop, \Setup::begin());
					\Setup::finish(true);

					$this->response->redirect($this->link('email', true));
				} catch (\Throwable $e) {
					error_log('f-commerce setup: ' . $e->getMessage());

					$error = match ($e->getMessage()) {
						'busy'   => 'error_busy',
						'tables' => 'error_db_tables',
						default  => 'error_install'
					};
				}
			}
		}

		$this->page('shop', 4, [
			'error'     => $error,
			'values'    => $data,
			'countries'  => $countries,
			'currencies' => \Setup::currencies(),
			'action'     => $this->link('shop'),
			'back'      => $this->link('database')
		]);
	}

	/**
	 * Email
	 *
	 * The mail server of the new shop. The shop is ready by now, so this screen can be skipped.
	 *
	 * @return void
	 */
	public function email(): void {
		if (!\Setup::mailing() || !\Fcommerce\Install\Controller\Startup\Guard::unlocked($this->request)) {
			$this->response->redirect($this->link('done', true));
		}

		$config = \Setup::readConfig();
		$db = \Setup::connect($config);
		$shop = \Setup::sender($db, $config['db_prefix']);

		$data = [
			'hostname' => '',
			'security' => 'tls',
			'port'     => '',
			'username' => $shop['email'],
			'password' => ''
		];

		$error = '';

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (isset($this->request->post['skip'])) {
				\Setup::finish();

				$this->response->redirect($this->link('done', true) . '&mail=off');
			}

			foreach (array_keys($data) as $key) {
				$data[$key] = $this->input($key, $key != 'password');
			}

			$data = \Fcommerce\System\Library\SmtpSettings::clean($data);
			$error = \Fcommerce\System\Library\SmtpSettings::check($data);

			if (!$error) {
				$this->load->language('install/setup');

				$error = \Fcommerce\System\Library\SmtpSettings::test($data, $shop['email'], $shop['name'], sprintf($this->language->get('mail_subject'), $shop['name']), $this->language->get('mail_text'));
			}

			if (!$error) {
				\Setup::mail($db, $config['db_prefix'], $data);
				\Setup::finish();

				$this->response->redirect($this->link('done', true) . '&mail=on');
			}
		}

		// The usual port follows the security, so do not hold on to it when only the security changes
		if ($data['port'] === (string)(\Fcommerce\System\Library\SmtpSettings::PORTS[$data['security']] ?? '')) {
			$data['port'] = '';
		}

		$this->page('email', 5, [
			'error'  => $error ? 'error_mail_' . $error : '',
			'values' => ['password' => ''] + $data,
			'email'  => $shop['email'],
			'action' => $this->link('email')
		]);
	}

	/**
	 * Done
	 *
	 * @return void
	 */
	public function done(): void {
		if (!\Setup::configured() || \Setup::pending()) {
			$this->response->redirect($this->link('index', true));
		}

		$this->page('done', self::STEPS, [
			'shop'  => HTTP_FCOMMERCE,
			'admin' => is_dir(DIR_FCOMMERCE . 'admin') ? HTTP_FCOMMERCE . 'admin/' : '',
			'mail'  => in_array($this->request->get['mail'] ?? '', ['on', 'off'], true) ? $this->request->get['mail'] : ''
		]);
	}

	/**
	 * Input
	 *
	 * @param string $key
	 * @param bool   $trim
	 *
	 * @return string
	 */
	private function input(string $key, bool $trim = true): string {
		$value = $this->request->post[$key] ?? '';
		$value = is_string($value) ? html_entity_decode($value, ENT_QUOTES, 'UTF-8') : '';

		return $trim ? trim($value) : $value;
	}

	/**
	 * Link
	 *
	 * @param string $screen
	 * @param bool   $raw
	 *
	 * @return string
	 */
	private function link(string $screen, bool $raw = false): string {
		return $this->url->link('install/setup' . ($screen == 'index' ? '' : '.' . $screen), 'language=' . $this->config->get('language_code'), $raw);
	}

	/**
	 * Page
	 *
	 * @param string               $screen
	 * @param int                  $step
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(string $screen, int $step, array $data): void {
		$this->load->language('install/setup');

		$this->document->setTitle($this->language->get('heading_' . $screen));

		$text = $this->language->all();

		if (!empty($data['error'])) {
			$data['error'] = $this->language->get($data['error']);
		}

		$data['step'] = $step;
		$data['steps'] = self::STEPS;
		$data['progress'] = $step ? sprintf($text['text_step'], $step, self::STEPS) : '';
		$data['header'] = $this->load->controller('common/header');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput($this->load->view('install/' . $screen, $data + $text));
	}
}
