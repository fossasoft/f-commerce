<?php
namespace Fcommerce\Admin\Controller\Plugin;
/**
 * Class Github
 *
 * Connects the shop to a GitHub account, so it can install and update from private repositories.
 * The panel is part of Extensions > Installer and Design > Themes.
 *
 * @package Fcommerce\Admin\Controller\Plugin
 */
class Github extends \Fcommerce\System\Engine\Controller {
	/**
	 * The panel again, after something changed
	 *
	 * @return void
	 */
	public function index(): void {
		$this->response->setOutput($this->view(false));
	}

	/**
	 * The panel for another page, with its script. Empty when the user may not see the connection.
	 *
	 * @return string
	 */
	public function panel(): string {
		return $this->user->hasPermission('access', 'plugin/github') && function_exists('curl_init') ? $this->view(true) : '';
	}

	/**
	 * What GitHub needs to make an app for this shop. The browser sends it there, so the user confirms it on GitHub.
	 *
	 * @return void
	 */
	public function start(): void {
		$json = $this->allowed();

		if (!$json) {
			$this->session->data['github_state'] = bin2hex(random_bytes(16));

			$host = (string)parse_url(HTTP_CATALOG, PHP_URL_HOST);

			// Names of apps are unique on GitHub and have at most 34 characters
			$json = [
				'state'    => $this->session->data['github_state'],
				'manifest' => [
					'name'                => trim(substr('f-commerce ' . $host, 0, 29), ' .-') . ' ' . bin2hex(random_bytes(2)),
					'url'                 => HTTP_CATALOG,
					'description'         => 'Lets the f-commerce shop at ' . $host . ' install and update themes and extensions.',
					'public'              => false,
					'default_permissions' => ['contents' => 'read', 'metadata' => 'read'],
					'setup_on_update'     => true
				]
			];
		}

		$this->json($json);
	}

	/**
	 * GitHub made the app and sent the browser back with a one-time code
	 *
	 * @return void
	 */
	public function register(): void {
		$json = $this->allowed();

		$state = $this->request->post['state'] ?? '';
		$code = $this->request->post['code'] ?? '';

		if (!$json && (!is_string($state) || !is_string($code) || empty($this->session->data['github_state']) || !hash_equals((string)$this->session->data['github_state'], $state))) {
			$json['error'] = $this->language->get('error_github_answer');
		}

		if (!$json) {
			unset($this->session->data['github_state']);

			$json = $this->result($this->attempt(fn () => $this->model_plugin_github->register($code)));

			if (isset($json['success'])) {
				$json['next'] = $this->model_plugin_github->status()['install_url'];
			}
		}

		$this->json($json);
	}

	/**
	 * Connect with an access token made on github.com
	 *
	 * @return void
	 */
	public function token(): void {
		$json = $this->allowed();

		if (!$json) {
			$token = $this->request->post['token'] ?? '';

			$json = $this->result($this->attempt(fn () => $this->model_plugin_github->connectToken(is_string($token) ? trim($token) : '')));
		}

		$this->json($json);
	}

	/**
	 * The private repositories the shop can read
	 *
	 * @return void
	 */
	public function repositories(): void {
		$this->load->model('plugin/github');

		$this->json(['repositories' => $this->model_plugin_github->repositories()]);
	}

	/**
	 * Forget the connection
	 *
	 * @return void
	 */
	public function disconnect(): void {
		$json = $this->allowed();

		if (!$json) {
			$app = $this->model_plugin_github->status()['type'] == 'app';

			$this->model_plugin_github->disconnect();
			$this->cache->delete('plugin.check');

			$json['success'] = $this->language->get('text_disconnected') . ($app ? ' ' . $this->language->get('text_delete_app') : '');
		}

		$this->json($json);
	}

	/**
	 * @return array<string, string> an error, or nothing
	 */
	private function allowed(): array {
		$this->load->language('plugin/github');
		$this->load->model('plugin/github');

		if (!$this->user->hasPermission('modify', 'plugin/github')) {
			return ['error' => $this->language->get('error_permission')];
		}

		if (($this->request->server['REQUEST_METHOD'] ?? '') != 'POST') {
			return ['error' => $this->language->get('error_github_answer')];
		}

		return [];
	}

	/**
	 * @param callable(): array<string, mixed> $connect
	 *
	 * @return array<string, mixed>
	 */
	private function attempt(callable $connect): array {
		try {
			return $connect();
		} catch (\RuntimeException $error) {
			$this->log->write('GitHub connection: ' . $error->getMessage());

			return ['error' => 'github_storage'];
		}
	}

	/**
	 * @param array<string, mixed> $result
	 *
	 * @return array<string, string>
	 */
	private function result(array $result): array {
		if (isset($result['error'])) {
			return ['error' => $this->language->get('error_' . $result['error'])];
		}

		// What was not found before may be found now
		$this->cache->delete('plugin.check');

		return ['success' => sprintf($this->language->get('text_connected'), $result['login'])];
	}

	private function view(bool $script): string {
		// With a prefix: the panel is part of a page that has its own heading and errors
		$this->load->language('plugin/github', 'github');
		$this->load->model('plugin/github');

		$data = $this->model_plugin_github->status();

		$data['script'] = $script;
		$data['modify'] = $this->user->hasPermission('modify', 'plugin/github');
		$data['user_token'] = $this->session->data['user_token'];

		return $this->load->view('plugin/github', $data);
	}

	/**
	 * @param array<string, mixed> $json
	 */
	private function json(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
