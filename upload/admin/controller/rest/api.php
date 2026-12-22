<?php
namespace Fcommerce\Admin\Controller\Rest;
use Fcommerce\System\Library\Rest\Problem;
/**
 * Class Api
 *
 * Front door of the REST API: admin/rest.php/v1/... (or admin/rest.php?path=/v1/...).
 * It checks the key, its scope, address list and rate limit, calls the resource
 * in admin/model/rest/ and answers in JSON. Settings: System > REST API.
 *
 * @package Fcommerce\Admin\Controller\Rest
 */
class Api extends \Fcommerce\System\Engine\Controller {
	/**
	 * @return void
	 */
	public function index(): void {
		$start = microtime(true);
		$method = strtoupper((string)($this->request->server['REQUEST_METHOD'] ?? 'GET'));
		$path = '/' . trim((string)($_SERVER['PATH_INFO'] ?? $_GET['path'] ?? ''), '/');
		$ip = fc_get_ip(); // REMOTE_ADDR, or the visitor behind a proxy listed in TRUSTED_PROXIES
		$key = [];
		$status = 200;
		$body = null;

		$this->cors();

		if ($method == 'OPTIONS') {
			$this->send(204, null);

			return;
		}

		$this->load->model('rest/key');

		try {
			if (!$this->config->get('rest_status')) {
				throw new Problem(503, 'disabled', 'The REST API is turned off. Turn it on in the admin under System > REST API.');
			}

			if ($path == '/' || $path == '/v1') {
				$body = $this->index_page();
			} elseif ($path == '/v1/openapi.json') {
				$this->load->model('rest/spec');
				$body = $this->model_rest_spec->openapi($this->base() . '/v1');
			} elseif (!str_starts_with($path, '/v1/')) {
				throw new Problem(404, 'not_found', 'Unknown address. The API lives under /v1, see /v1/openapi.json.');
			} else {
				$this->load->model('rest/spec');

				[$endpoint, $id, $exists] = $this->model_rest_spec->match($method, substr($path, 3));

				if (!$endpoint) {
					throw $exists ? new Problem(405, 'method_not_allowed', 'This address does not take ' . $method . ' requests.') : new Problem(404, 'not_found', 'Unknown address, see /v1/openapi.json.');
				}

				$key = $this->authenticate($ip);

				$scope = $key['scope'][$endpoint['scope']] ?? 'none';

				if ($scope == 'none' || ($endpoint['access'] == 'write' && $scope != 'write')) {
					throw new Problem(403, 'forbidden', 'This key cannot ' . $endpoint['access'] . ' ' . $endpoint['scope'] . '. Change its scope in System > REST API.');
				}

				$this->load->model('rest/' . $endpoint['model']);
				$model = $this->{'model_rest_' . $endpoint['model']};

				$query = $_GET;
				unset($query['route'], $query['path']);

				$args = match ($endpoint['call']) {
					'list'       => [$query],
					'get', 'delete', 'history' => $id === null ? [] : [$id],
					'create'     => [$this->input()],
					default      => [$id, $this->input()]
				};

				$body = $model->{$endpoint['call']}(...$args);

				if ($endpoint['call'] == 'create') {
					$status = 201;
					header('Location: ' . $this->base() . '/v1' . $endpoint['path'] . '/' . $body['data']['id']);
				} elseif ($endpoint['call'] == 'delete') {
					$status = 204;
					$body = null;
				}
			}
		} catch (Problem $e) {
			$status = $e->status;
			$body = ['error' => array_filter(['code' => $e->error, 'message' => $e->getMessage(), 'fields' => $e->fields ?: null])];
		} catch (\Throwable $e) {
			$this->log->write('REST ' . $method . ' ' . $path . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
			$status = 500;
			$body = ['error' => ['code' => 'server_error', 'message' => 'Something went wrong on the server. The error log has the details.']];
		}

		// Log only while the API is on. Calls without a valid key are capped, so a script cannot fill the database.
		if ($this->config->get('rest_status') && $this->setting('rest_log', '1') && $path != '/v1/openapi.json' && $method != 'OPTIONS' && (!empty($key['rest_key_id']) || (fc_rate_limit($this->cache, 'rest.log.' . $ip, 20, 60) && fc_rate_limit($this->cache, 'rest.log.anonymous', 300, 60)))) {
			try {
				$this->model_rest_key->addLog((int)($key['rest_key_id'] ?? 0), $method, $path . ($_GET ? '?' . http_build_query(array_diff_key($_GET, ['route' => 1, 'path' => 1])) : ''), $status, $ip, (int)round((microtime(true) - $start) * 1000));
			} catch (\Throwable $e) {
				// The answer matters more than the log
			}
		}

		$this->send($status, $body);
	}

	/**
	 * Runs after the settings load: PHP warnings must never be printed into JSON
	 *
	 * @return void
	 */
	public function prepare(): void {
		$this->config->set('config_error_display', 0);

		// Some startup code expects a session. The API keeps nothing between requests.
		$this->registry->set('session', new class {
			public array $data = [];

			public function getId(): string {
				return '';
			}

			public function start(string $session_id = ''): string {
				return '';
			}

			public function close(): void {}

			public function destroy(): void {
				$this->data = [];
			}

			public function gc(): void {}
		});
	}

	/**
	 * Unknown route inside the REST application
	 *
	 * @return void
	 */
	public function notFound(): void {
		$this->send(404, ['error' => ['code' => 'not_found', 'message' => 'Unknown address, see /v1/openapi.json.']]);
	}

	/**
	 * The key of this request, checked
	 *
	 * @return array<string, mixed>
	 */
	private function authenticate(string $ip): array {
		$header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');

		// Apache does not always hand the header to PHP
		if ($header === '' && function_exists('getallheaders')) {
			$header = (string)(array_change_key_case(getallheaders())['authorization'] ?? '');
		}

		if (preg_match('/^Bearer\s+(\S+)$/i', $header, $match)) {
			$secret = $match[1];
		} else {
			$secret = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
		}

		if ($secret === '') {
			throw new Problem(401, 'unauthorized', 'Send your key as "Authorization: Bearer <key>".');
		}

		$key = $this->model_rest_key->getKeyBySecret($secret);

		if (!$key || !$key['status']) {
			throw new Problem(401, 'unauthorized', 'This key is not valid or has been turned off.');
		}

		if ($key['date_expire'] && strtotime($key['date_expire'] . ' 23:59:59') < time()) {
			throw new Problem(401, 'unauthorized', 'This key expired on ' . $key['date_expire'] . '.');
		}

		if (!$this->model_rest_key->allows($key['ip'], $ip)) {
			throw new Problem(403, 'forbidden', 'This key cannot be used from ' . $ip . '.');
		}

		$limit = (int)$this->setting('rest_rate_limit', '120');

		if ($limit > 0) {
			$count = $this->model_rest_key->hit((int)$key['rest_key_id']);

			header('X-RateLimit-Limit: ' . $limit);
			header('X-RateLimit-Remaining: ' . max(0, $limit - $count));

			if ($count > $limit) {
				header('Retry-After: ' . (60 - time() % 60));

				throw new Problem(429, 'too_many_requests', 'This key made more than ' . $limit . ' requests this minute. Wait a moment.');
			}
		}

		$this->model_rest_key->touch((int)$key['rest_key_id']);

		return $key;
	}

	/**
	 * The JSON body of the request
	 *
	 * @return array<string, mixed>
	 */
	private function input(): array {
		$raw = (string)file_get_contents('php://input', false, null, 0, 2097152);

		if (trim($raw) === '') {
			return [];
		}

		$data = json_decode($raw, true);

		if (!is_array($data) || array_is_list($data) && $data) {
			throw new Problem(400, 'bad_request', 'The body must be a JSON object.');
		}

		return $data;
	}

	/**
	 * GET /v1: what is here
	 *
	 * @return array<string, mixed>
	 */
	private function index_page(): array {
		return [
			'name'    => 'f-commerce REST API',
			'version' => 'v1',
			'shop'    => VERSION,
			'openapi' => $this->base() . '/v1/openapi.json',
			'auth'    => 'Authorization: Bearer <key>'
		];
	}

	/**
	 * Address of this entry point, such as https://shop.example/admin/rest.php
	 */
	private function base(): string {
		return rtrim(HTTP_SERVER, '/') . '/rest.php';
	}

	/**
	 * Browser access from the origins listed in the settings
	 */
	private function cors(): void {
		$origin = (string)($this->request->server['HTTP_ORIGIN'] ?? '');

		if ($origin === '') {
			return;
		}

		$allowed = preg_split('/\s+/', (string)$this->config->get('rest_cors'), -1, PREG_SPLIT_NO_EMPTY);

		if (in_array('*', $allowed, true) || in_array(rtrim($origin, '/'), array_map(fn ($o) => rtrim($o, '/'), $allowed), true)) {
			header('Access-Control-Allow-Origin: ' . $origin);
			header('Vary: Origin');
			header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
			header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Api-Key');
			header('Access-Control-Max-Age: 600');
			header('Access-Control-Expose-Headers: Location, X-RateLimit-Limit, X-RateLimit-Remaining, Retry-After');
		}
	}

	private function setting(string $key, string $default): string {
		$value = $this->config->get($key);

		return $value === null || $value === '' ? $default : (string)$value;
	}

	/**
	 * @param mixed $body
	 */
	private function send(int $status, mixed $body): void {
		// The response class only sends headers with a body, so the status is set here
		http_response_code($status);
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');

		if ($body !== null) {
			header('Content-Type: application/json; charset=utf-8');
			$this->response->setOutput(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT));
		}
	}
}
