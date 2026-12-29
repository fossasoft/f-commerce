<?php
namespace Fcommerce\Admin\Controller\Rest;
use Fcommerce\System\Library\Rest\Problem;
use Fcommerce\System\Library\Rest\Mcp;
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
	 * Largest JSON body
	 */
	private const BYTES = 2097152;
	/**
	 * Calls for products that are saved together with their answer: all of it is there, or nothing
	 */
	private const WHOLE = ['create', 'addVariant', 'editStock'];
	/**
	 * The body as it was sent
	 */
	private string $raw = '';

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
		$claim = '';
		$owner = bin2hex(random_bytes(16));
		$whole = false;

		$mcp = $path === '/mcp' ? new Mcp() : null;
		$token = '';

		if (!$mcp) {
			$this->cors();
		}

		if ($method == 'OPTIONS') {
			$this->send(204, null);

			return;
		}

		$this->load->model('rest/key');

		try {
			if (!$this->config->get('rest_status')) {
				throw new Problem(503, 'disabled', 'The REST API is turned off. Turn it on in the admin under System > REST API.');
			}

			if ($mcp) {
				$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
				$server = parse_url(HTTP_SERVER);
				$expected = $server['scheme'] . '://' . $server['host'] . (isset($server['port']) ? ':' . $server['port'] : '');

				if ($origin !== '' && $origin !== $expected) {
					throw new Problem(403, 'forbidden', 'Invalid origin.');
				}

				if ($method !== 'POST') {
					header('Allow: POST, OPTIONS');
					throw new Problem(405, 'method_not_allowed', 'MCP accepts POST requests.');
				}

				$key = $this->authenticate($ip);

				if (isset($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) && !in_array($_SERVER['HTTP_MCP_PROTOCOL_VERSION'], Mcp::VERSIONS, true)) {
					throw new Problem(400, 'bad_version', 'Unsupported MCP protocol version.');
				}

				if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
					throw new Problem(415, 'content_type', 'Send application/json.');
				}

				$raw = (string)file_get_contents('php://input', false, null, 0, self::BYTES + 1);

				if (strlen($raw) > self::BYTES) {
					throw new Problem(413, 'too_large', 'MCP requests must fit in 2 MB.');
				}

				$this->load->model('rest/spec');
				$body = $mcp->receive($raw, fn () => $this->model_rest_spec->tools($key['scope']));

				if ($body === []) {
					$status = 202;
					$body = null;
				} elseif ($body === null) {
					$request = $this->model_rest_spec->toolRequest($mcp->name, $mcp->arguments, $key['scope']);

					if (!$request) {
						$body = $mcp->error(-32602, 'Unknown tool, insufficient scope or invalid arguments.');
					} else {
						[$method, $path, $query, $input, $token] = $request;
						$this->raw = json_encode($input);
					}
				}
			}

			if ($path === '/mcp') {
				// Protocol message handled above. A tool call follows the normal REST path below.
			} elseif ($path == '/' || $path == '/v1') {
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

				if (!$mcp) {
					$key = $this->authenticate($ip);
				}

				if (!$this->model_rest_spec->allowed($endpoint, $key['scope'])) {
					throw new Problem(403, 'forbidden', 'This key cannot ' . $endpoint['access'] . ' ' . $endpoint['scope'] . '. Change its scope in System > REST API.');
				}

				$this->load->model('rest/' . $endpoint['model']);
				$model = $this->{'model_rest_' . $endpoint['model']};

				if (!$mcp) {
					$query = $_GET;
					unset($query['route'], $query['path']);

					if ($lists = array_filter($query, 'is_array')) {
						throw new Problem(422, 'invalid', 'Some fields are not valid.', array_fill_keys(array_keys($lists), 'takes one value, not a list'));
					}

					$input = $method == 'POST' || $method == 'PATCH' ? $this->input($endpoint['path'] == '/images') : [];
				}

				if ($method == 'POST') {
					$claim = $this->claim((int)$key['rest_key_id'], $path, $owner, $token);
				}

				$done = is_array($claim) ? $claim : null;

				if ($done) {
					// The same request again: nothing is done twice
					$status = $done['status'];
					$body = $done['body'];

					header('Idempotent-Replayed: true');
				} else {
					$status = match ($endpoint['call']) {
						'create', 'addVariant' => 201,
						'delete'               => 204,
						default                => 200
					};

					$call = static fn (): mixed => $model->{$endpoint['call']}(...match ($endpoint['call']) {
						'list', 'stock'     => [$query],
						'get', 'variants'   => $id === null ? [] : [$id, $query],
						'delete', 'history' => [$id],
						default             => $id === null ? [$input] : [$id, $input]
					});

					$finish = function (mixed $body) use ($claim, $owner, $status): void {
						if ($claim && !$this->model_rest_key->finishRequest($claim, $owner, $status, $body)) {
							throw new Problem(409, 'in_progress', 'The same request was sent again, and that one is done now. Ask again in a moment.');
						}
					};

					// When the server stops in the middle, the stock is not changed and the same request may come again
					$whole = $claim && $endpoint['model'] == 'product' && in_array($endpoint['call'], self::WHOLE, true);

					if ($whole) {
						$body = (new \Fcommerce\System\Library\ProductChange($this->registry))->transaction(static function () use ($call, $finish): mixed {
							$body = $call();

							$finish($body);

							return $body;
						});
					} else {
						$body = $call();

						$finish($body);
					}

					$claim = '';

					if ($status == 204) {
						$body = null;
					}
				}

				$created = $status == 201 ? ((object)((array)$body)['data'])->id ?? 0 : 0;

				if ($created && !$mcp) {
					header('Location: ' . $this->base() . '/v1' . ($endpoint['call'] == 'addVariant' ? '/products' : $endpoint['path']) . '/' . $created);
				}
			}
		} catch (Problem $e) {
			$status = $e->status;
			$body = ['error' => array_filter(['code' => $e->error, 'message' => $e->getMessage(), 'fields' => $e->fields ?: null])];
		} catch (\Throwable $e) {
			$this->log->write('REST ' . $method . ' ' . $path . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
			$status = 500;
			$body = ['error' => ['code' => 'server_error', 'message' => 'Something went wrong on the server. The error log has the details.']];

			// A part of it may be done. The same request gets the same answer, so that nothing is done twice.
			if (is_string($claim) && $claim !== '' && !$whole) {
				$this->model_rest_key->finishRequest($claim, $owner, $status, $body);

				$claim = '';
			}
		}

		// Nothing was done, so the same request may be tried again
		if (is_string($claim) && $claim !== '') {
			$this->model_rest_key->dropRequest($claim, $owner);
		}

		// Log only while the API is on. Calls without a valid key are capped, so a script cannot fill the database.
		if ($this->config->get('rest_status') && $this->setting('rest_log', '1') && $path != '/v1/openapi.json' && $method != 'OPTIONS' && (!empty($key['rest_key_id']) || (fc_rate_limit($this->cache, 'rest.log.' . $ip, 20, 60) && fc_rate_limit($this->cache, 'rest.log.anonymous', 300, 60)))) {
			try {
				$this->model_rest_key->addLog((int)($key['rest_key_id'] ?? 0), $method, ($mcp ? '/mcp' . ($path === '/mcp' ? '' : $path) : $path) . ($_GET && !$mcp ? '?' . http_build_query(array_diff_key($_GET, ['route' => 1, 'path' => 1])) : ''), $status, $ip, (int)round((microtime(true) - $start) * 1000));
			} catch (\Throwable $e) {
				// The answer matters more than the log
			}
		}

		if ($mcp && $path !== '/mcp') {
			$body = $mcp->result(json_encode($body ?? ['success' => true], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE), $status >= 400);
			$status = 200;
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
	 * @param bool $file also takes a form with a file in it
	 *
	 * @return array<string, mixed>
	 */
	private function input(bool $file = false): array {
		$length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);

		if ($file && str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data')) {
			// PHP throws away a form that is larger than it allows
			if ($length && !$_POST && !$_FILES) {
				throw new Problem(413, 'too_large', 'This file is larger than the server takes (post_max_size ' . ini_get('post_max_size') . ').');
			}

			return array_filter($_POST, 'is_scalar') + ['file' => $_FILES['file'] ?? null];
		}

		$most = $file ? 22020096 : self::BYTES;
		$raw = $length > $most ? '' : (string)file_get_contents('php://input', false, null, 0, $most + 1);

		if ($length > $most || strlen($raw) > $most) {
			throw new Problem(413, 'too_large', 'The body is larger than ' . $most / 1048576 . ' MB. Send it in several requests.');
		}

		$this->raw = $raw;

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
	 * A POST with an Idempotency-Key is done once: when the answer got lost, the same request with the same key gives that answer again
	 *
	 * @return array<string, mixed>|string the answer of before, or what to finish afterwards ('' without a key)
	 */
	private function claim(int $rest_key_id, string $path, string $owner, string $token): array|string {
		$name = trim($token !== '' ? $token : (string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));

		if ($name === '') {
			return '';
		}

		if (strlen($name) > 255 || preg_match('/[^\x20-\x7e]/', $name)) {
			throw new Problem(400, 'bad_request', 'The Idempotency-Key needs 1 to 255 letters, numbers or signs.');
		}

		$file = $_FILES['file']['tmp_name'] ?? '';
		$content = $this->raw . json_encode([$path, $_GET, $_POST]);

		if (is_string($file) && is_uploaded_file($file)) {
			$content .= hash('sha256', (string)$_FILES['file']['name']) . hash_file('sha256', $file);
		}

		$claim = hash('sha256', $rest_key_id . "\n" . $name);
		$request = $this->model_rest_key->addRequest($claim, hash('sha256', $content), $owner);

		if (!$request) {
			return $claim;
		}

		if (!hash_equals($request['request_hash'], hash('sha256', $content))) {
			throw new Problem(422, 'idempotency_key_used', 'This Idempotency-Key was used for another request. Use a new one for each request.');
		}

		if (!$request['status']) {
			throw new Problem(409, 'in_progress', 'The same request is still running. Ask again in a moment.');
		}

		// Objects stay objects: {} is not []
		return ['status' => (int)$request['status'], 'body' => json_decode((string)$request['response'])];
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
			header('Access-Control-Allow-Headers: Authorization, Content-Type, Idempotency-Key, X-Api-Key');
			header('Access-Control-Max-Age: 600');
			header('Access-Control-Expose-Headers: Location, Idempotent-Replayed, X-RateLimit-Limit, X-RateLimit-Remaining, Retry-After');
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
			$this->response->addHeader('Content-Type: application/json; charset=utf-8');
			$this->response->setOutput(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT));
		}
	}
}
