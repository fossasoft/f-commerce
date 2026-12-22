<?php
namespace Fcommerce\Admin\Model\Plugin;
/**
 * Class Github
 *
 * The shop's own connection to GitHub, for themes and extensions in private repositories.
 *
 * Two ways to connect, both read only:
 *
 *   a GitHub App of the shop's own     GitHub makes it in the owner's account; they pick the repositories it may read
 *   a fine-grained access token        made on github.com and pasted here
 *
 * Nobody but the owner has a key to either: there is no app of f-commerce that all shops share.
 *
 * Tokens and keys are encrypted in the database. The key for that is a file in the storage folder, so neither a copy
 * of the database nor a copy of the files is enough to read them. They are only ever sent to api.github.com.
 *
 * @package Fcommerce\Admin\Model\Plugin
 */
class Github extends \Fcommerce\System\Engine\Model {
	private const SETTING = 'github_connection';

	/**
	 * What the admin shows about the connection. Never holds the token.
	 *
	 * @return array{connected: bool, login: string, type: string, ended: bool, install_url: string}
	 */
	public function status(): array {
		$data = $this->read();

		return [
			'connected'   => (!empty($data['token']) || !empty($data['key'])) && empty($data['ended']),
			'login'       => (string)($data['login'] ?? ''),
			'type'        => (string)($data['type'] ?? ''),
			'ended'       => !empty($data['ended']),
			'install_url' => !empty($data['slug']) ? 'https://github.com/apps/' . $data['slug'] . '/installations/new' : ''
		];
	}

	/**
	 * A token that works now, or an empty string. The token of an app lasts an hour, so this makes new ones.
	 */
	public function token(bool $fresh = false): string {
		$data = $this->read();

		if (!empty($data['ended'])) {
			return '';
		}

		if (empty($data['key'])) {
			return (string)($data['token'] ?? '');
		}

		if (!$fresh && !empty($data['token']) && $data['expires'] > time() + 300) {
			return (string)$data['token'];
		}

		$headers = ['Accept: application/vnd.github+json', 'Authorization: Bearer ' . $this->jwt((string)$data['client_id'], (string)$data['key'])];

		[$status, $installations] = $this->send('https://api.github.com/app/installations', $headers);

		if ($status == 401 || $status == 404) {
			// The app was deleted, or its key was taken back
			$this->write(['login' => $data['login'], 'type' => 'app', 'ended' => 1]);

			return '';
		}

		// The app is private, so it can only be installed in the account that owns it
		$installation = array_find($installations, fn ($item) => is_array($item) && !empty($item['id']) && empty($item['suspended_at']));

		if (!$installation) {
			return '';
		}

		[, $answer] = $this->send('https://api.github.com/app/installations/' . (int)$installation['id'] . '/access_tokens', $headers, []);

		if (empty($answer['token'])) {
			return '';
		}

		$data['token'] = (string)$answer['token'];
		$data['expires'] = strtotime((string)($answer['expires_at'] ?? '')) ?: time() + 3000;

		$this->write($data);

		return $data['token'];
	}

	/**
	 * Take over the app that GitHub just made for this shop
	 *
	 * @param string $code the one-time code GitHub sent back
	 *
	 * @return array<string, mixed> login; or error
	 */
	public function register(string $code): array {
		if (!preg_match('/\A[A-Za-z0-9_-]{10,200}\z/', $code)) {
			return ['error' => 'github_answer'];
		}

		[, $app] = $this->send('https://api.github.com/app-manifests/' . $code . '/conversions', ['Accept: application/vnd.github+json'], []);

		$login = (string)($app['owner']['login'] ?? $app['owner']['slug'] ?? '');

		if (empty($app['client_id']) || empty($app['pem']) || !openssl_pkey_get_private((string)$app['pem']) || !preg_match('/\A[a-z0-9-]+\z/', (string)($app['slug'] ?? '')) || !preg_match('/\A[\w-]+\z/', $login)) {
			return ['error' => 'github_answer'];
		}

		$this->write(['type' => 'app', 'login' => $login, 'slug' => (string)$app['slug'], 'client_id' => (string)$app['client_id'], 'key' => (string)$app['pem']]);

		return ['login' => $login];
	}

	/**
	 * Connect with a token that was made on github.com
	 *
	 * @return array<string, mixed> login; or error
	 */
	public function connectToken(string $token): array {
		if (!preg_match('/\Agithub_pat_[A-Za-z0-9_]{20,250}\z/', $token)) {
			return ['error' => 'github_token'];
		}

		[$status, $user] = $this->api('/user', $token);

		if ($status != 200 || !preg_match('/\A[\w-]+\z/', (string)($user['login'] ?? ''))) {
			return ['error' => $status == 401 ? 'github_token' : 'github_answer'];
		}

		$this->write(['type' => 'token', 'login' => (string)$user['login'], 'token' => $token]);

		return ['login' => (string)$user['login']];
	}

	/**
	 * GitHub no longer takes the token: it ran out or its owner took it back
	 */
	public function end(): void {
		$data = $this->read();

		if (!empty($data['key'])) {
			// The app can still be there, only taken off the account. Its key says so the next time.
			unset($data['token'], $data['expires']);

			$this->write($data);
		} elseif ($data) {
			$this->write(['login' => $data['login'] ?? '', 'type' => $data['type'] ?? '', 'ended' => 1]);
		}
	}

	public function disconnect(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = '" . self::SETTING . "'");
	}

	/**
	 * The private repositories the connection can read
	 *
	 * @return array<int, string> owner/repository
	 */
	public function repositories(): array {
		// Fresh, because the owner may have just changed what it can read
		$token = $this->token(true);

		if ($token === '') {
			return [];
		}

		if ($this->status()['type'] === 'token') {
			$found = $this->api('/user/repos?visibility=private&sort=updated&per_page=100', $token)[1];
		} else {
			$found = $this->api('/installation/repositories?per_page=100', $token)[1]['repositories'] ?? [];
		}

		$names = [];

		foreach (is_array($found) ? $found : [] as $repository) {
			$name = is_array($repository) && !empty($repository['private']) ? (string)($repository['full_name'] ?? '') : '';

			if (preg_match('#\A[\w.-]+/[\w.-]+\z#', $name)) {
				$names[] = $name;
			}
		}

		$names = array_values(array_unique($names));

		sort($names, SORT_NATURAL | SORT_FLAG_CASE);

		return $names;
	}

	/**
	 * How an app proves who it is: a short note signed with its private key
	 */
	private function jwt(string $client_id, string $key): string {
		$encode = fn (string $text): string => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');

		// A minute back, in case this clock is ahead of GitHub's
		$note = $encode((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $encode((string)json_encode(['iat' => time() - 60, 'exp' => time() + 540, 'iss' => $client_id]));

		openssl_sign($note, $signature, $key, OPENSSL_ALGO_SHA256);

		return $note . '.' . $encode((string)$signature);
	}

	/**
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	private function api(string $path, string $token): array {
		return $this->send('https://api.github.com' . $path, ['Accept: application/vnd.github+json', 'Authorization: Bearer ' . $token]);
	}

	/**
	 * @param array<int, string>         $headers
	 * @param array<string, string>|null $post
	 *
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	protected function send(string $url, array $headers, ?array $post = null): array {
		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 20,
			CURLOPT_USERAGENT      => 'f-commerce/' . VERSION,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS
		]);

		if ($post !== null) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
		}

		$body = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		unset($curl);

		$data = is_string($body) ? json_decode($body, true) : null;

		return [$status, is_array($data) ? $data : []];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function read(): array {
		$query = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = '" . self::SETTING . "' AND `key` = '" . self::SETTING . "'");

		$raw = base64_decode((string)($query->row['value'] ?? ''), true);
		$key = $raw ? $this->key(false) : '';

		if (!$raw || strlen($raw) < 29 || $key === '') {
			return [];
		}

		$plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
		$data = $plain === false ? null : json_decode($plain, true);

		return is_array($data) ? $data : [];
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function write(array $data): void {
		$iv = random_bytes(12);
		$tag = '';
		$sealed = openssl_encrypt((string)json_encode($data), 'aes-256-gcm', $this->key(true), OPENSSL_RAW_DATA, $iv, $tag);

		if ($sealed === false) {
			throw new \RuntimeException('The GitHub connection could not be saved.');
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting(self::SETTING, [self::SETTING => base64_encode($iv . $tag . $sealed)]);
	}

	/**
	 * The encryption key: 32 random bytes in a PHP file, which a web server never shows
	 */
	private function key(bool $create): string {
		$file = DIR_STORAGE . 'github-key.php';

		if (!is_file($file)) {
			if (!$create) {
				return '';
			}

			$handle = @fopen($file, 'x');

			if ($handle !== false) {
				@chmod($file, 0600);
				fwrite($handle, "<?php\n// Opens the GitHub connection saved in the database. Without this file, connect again.\nreturn '" . bin2hex(random_bytes(32)) . "';\n");
				fclose($handle);
			}
		}

		clearstatcache(true, $file);

		// Read as text: opcache could still hold an older file
		if (!preg_match("/return '([0-9a-f]{64})';/", (string)@file_get_contents($file), $match)) {
			if ($create) {
				throw new \RuntimeException('The storage folder is not writable, so the GitHub connection could not be saved.');
			}

			return '';
		}

		return (string)hex2bin($match[1]);
	}
}
