<?php
namespace Fcommerce\System\Cli;
/**
 * Class Kernel
 *
 * Starts the admin application for the command line, the same way admin/index.php does but without a web request,
 * session or login. Commands then call the admin's own models and controllers, so every check the admin makes
 * (permissions, validation, backups) also applies here.
 *
 * Commands run as an admin user: --user=<id, username or email>, or else the first active user who may change
 * user permissions (full control).
 *
 * @package Fcommerce\System\Cli
 */
class Kernel {
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	public \Fcommerce\System\Engine\Registry $registry;

	/**
	 * @param string $root  the shop folder, where index.php is
	 * @param string $admin the admin folder
	 */
	private function __construct(public string $root, public string $admin) {
	}

	/**
	 * Start the admin application
	 *
	 * @param string               $root
	 * @param array<string, mixed> $option admin, user, lang
	 *
	 * @return self
	 */
	public static function boot(string $root, array $option): self {
		$admin = self::findAdmin($root, (string)($option['admin'] ?? ''));

		$kernel = new self($root, $admin);

		if (!defined('FC_CLI')) {
			define('FC_CLI', true);
		}

		if (!defined('VERSION')) {
			define('VERSION', self::version($root));
		}

		// Language of the messages: English unless --lang names another installed language
		$_COOKIE['language'] = (string)($option['lang'] ?? 'en-gb');

		$_GET = [];
		$_POST = [];
		$_FILES = [];

		chdir($admin);

		/** @phpstan-ignore-next-line requireOnce.fileNotFound */
		require_once($admin . 'config.php');

		if (!defined('APPLICATION') || APPLICATION != 'Admin' || !defined('DIR_SYSTEM')) {
			throw new Error($admin . 'config.php is not the config file of an f-commerce admin.');
		}

		// What a web request would have: the shop's own address, from this computer
		$url = parse_url(HTTP_SERVER) ?: [];

		$_SERVER['HTTP_HOST'] = ($url['host'] ?? 'localhost') . (isset($url['port']) ? ':' . $url['port'] : '');
		$_SERVER['SERVER_NAME'] = $url['host'] ?? 'localhost';
		$_SERVER['SERVER_PORT'] = $url['port'] ?? (($url['scheme'] ?? 'http') == 'https' ? 443 : 80);
		$_SERVER['HTTPS'] = ($url['scheme'] ?? 'http') == 'https' ? 'on' : '';
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI'] = ($url['path'] ?? '/') . 'index.php';
		$_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'];
		$_SERVER['HTTP_USER_AGENT'] = 'f-commerce CLI';
		$_SERVER['DOCUMENT_ROOT'] = rtrim(dirname($root), '/');

		require_once(DIR_SYSTEM . 'startup.php');

		// Command line errors: warnings to standard error with --debug, everything serious stops the command
		set_error_handler(static function(int $code, string $message, string $file, int $line) use ($option): bool {
			if (!(error_reporting() & $code)) {
				return false;
			}

			if (in_array($code, [E_WARNING, E_USER_WARNING, E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED], true)) {
				if (!empty($option['debug'])) {
					fwrite(STDERR, 'PHP: ' . $message . ' in ' . $file . ' on line ' . $line . "\n");
				}

				return true;
			}

			throw new \ErrorException($message, 0, $code, $file, $line);
		});

		$kernel->registry = (static function(): \Fcommerce\System\Engine\Registry {
			return require DIR_SYSTEM . 'framework.php';
		})();

		$kernel->login((string)($option['user'] ?? ''));

		return $kernel;
	}

	/**
	 * The admin folder: --admin, or the folder next to index.php with an admin config.php (it may have been renamed)
	 */
	public static function findAdmin(string $root, string $name = ''): string {
		if (!is_file($root . 'config.php')) {
			throw new Error('f-commerce is not installed in ' . $root . '. Install it first: php fc install --help');
		}

		$candidates = $name !== '' ? [$root . trim($name, '/')] : (glob($root . '*', GLOB_ONLYDIR) ?: []);

		foreach ($candidates as $directory) {
			$directory = rtrim($directory, '/') . '/';

			if (is_file($directory . 'config.php') && is_file($directory . 'controller/common/dashboard.php') && str_contains((string)file_get_contents($directory . 'config.php'), "define('APPLICATION', 'Admin')")) {
				return $directory;
			}
		}

		throw new Error($name !== '' ? 'No f-commerce admin in ' . $root . trim($name, '/') . '/.' : 'The admin folder was not found. Name it with --admin=<folder>.');
	}

	/**
	 * The version in the shop's index.php
	 */
	public static function version(string $root): string {
		if (preg_match("/define\('VERSION', '([^']+)'\)/", (string)@file_get_contents($root . 'index.php'), $match)) {
			return $match[1];
		}

		return '';
	}

	/**
	 * Run as this admin user
	 */
	private function login(string $who): void {
		$db = $this->registry->get('db');

		if ($who !== '') {
			$user = $db->query("SELECT `user_id`, `status` FROM `" . DB_PREFIX . "user` WHERE " . (ctype_digit($who) ? "`user_id` = '" . (int)$who . "'" : "LCASE(`username`) = '" . $db->escape(strtolower($who)) . "' OR LCASE(`email`) = '" . $db->escape(strtolower($who)) . "'"))->row;

			if (!$user) {
				throw new Error('There is no admin user ' . $who . '.');
			}

			if (!$user['status']) {
				throw new Error('The admin user ' . $who . ' is turned off.');
			}

			$user_id = (int)$user['user_id'];
		} else {
			$user_id = 0;

			foreach ($db->query("SELECT `u`.`user_id`, `g`.`permission` FROM `" . DB_PREFIX . "user` `u` LEFT JOIN `" . DB_PREFIX . "user_group` `g` ON (`u`.`user_group_id` = `g`.`user_group_id`) WHERE `u`.`status` = '1' ORDER BY `u`.`user_id`")->rows as $row) {
				$permission = json_decode((string)$row['permission'], true);

				if (in_array('user/user_permission', (array)($permission['modify'] ?? []), true)) {
					$user_id = (int)$row['user_id'];

					break;
				}
			}

			if (!$user_id) {
				throw new Error('No active admin user has full control. Name one with --user=<username>.');
			}
		}

		$session = $this->registry->get('session');
		$session->data['user_id'] = $user_id;
		$session->data['user_token'] = bin2hex(random_bytes(16));

		$this->registry->set('user', new \Fcommerce\System\Library\Cart\User($this->registry));
	}

	/**
	 * A model of the admin, loaded
	 *
	 * @param string $route such as setting/setting
	 *
	 * @return object
	 */
	public function model(string $route): object {
		$this->registry->get('load')->model($route);

		return $this->registry->get('model_' . str_replace('/', '_', $route));
	}

	/**
	 * Call an admin controller that answers in JSON, as the admin page would with fetch()
	 *
	 * @param string               $route such as tool/backup.backup
	 * @param array<string, mixed> $get
	 * @param array<string, mixed> $post
	 * @param array<string, mixed> $files
	 *
	 * @return array<string, mixed> the decoded answer; an "error" in it is thrown as an Error
	 */
	public function controller(string $route, array $get = [], array $post = [], array $files = []): array {
		$request = $this->registry->get('request');
		$response = $this->registry->get('response');

		// The same cleaning a web request gets
		$request->get = $request->clean($get);
		$request->get['route'] = $route;
		$request->get['user_token'] = $this->registry->get('session')->data['user_token'];
		$request->post = $request->clean($post);
		$request->files = $files;
		$request->server['REQUEST_METHOD'] = $post || $files ? 'POST' : 'GET';

		$response->setOutput('');

		$this->registry->get('load')->controller($route);

		$output = $response->getOutput();
		$json = json_decode($output, true);

		if (!is_array($json)) {
			throw new Error('Unexpected answer from ' . $route . ': ' . mb_strimwidth(Output::plain($output), 0, 300, '…'));
		}

		if (!empty($json['error'])) {
			if (is_array($json['error'])) {
				$lines = [];

				foreach ($json['error'] as $field => $text) {
					$lines[] = (is_int($field) || $field == 'warning' ? '' : str_replace('_', ' ', (string)$field) . ': ') . Output::plain($text);
				}

				throw new Error(implode("\n  ", $lines));
			}

			throw new Error(Output::plain($json['error']));
		}

		return $json;
	}

	/**
	 * Call a controller and follow its "next" steps until it has finished, as the admin pages do
	 *
	 * @param string               $route
	 * @param array<string, mixed> $get
	 * @param array<string, mixed> $post  sent again with every step, like the admin's forms
	 * @param callable|null        $progress gets the text of each step
	 *
	 * @return array<string, mixed> the last answer
	 */
	public function follow(string $route, array $get = [], array $post = [], ?callable $progress = null): array {
		for ($step = 0; $step < 100000; $step++) {
			$json = $this->controller($route, $get, $post);

			if (empty($json['next'])) {
				return $json;
			}

			if ($progress && !empty($json['text'])) {
				$progress(Output::plain($json['text']));
			}

			parse_str((string)parse_url(html_entity_decode((string)$json['next'], ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $query);

			$route = (string)($query['route'] ?? '');

			unset($query['route'], $query['user_token']);

			if ($route === '') {
				throw new Error('Unexpected next step.');
			}

			$get = $query;
		}

		throw new Error('Too many steps.');
	}

	public function db(): object {
		return $this->registry->get('db');
	}

	public function feature(): \Fcommerce\System\Library\Feature {
		return $this->registry->get('feature');
	}

	public function config(): object {
		return $this->registry->get('config');
	}
}
