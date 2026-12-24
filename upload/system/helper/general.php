<?php
/**
 * Other
 *
 * @param int $length
 *
 * @return string
 */
function fc_token(int $length = 32): string {
	return substr(bin2hex(random_bytes($length)), 0, $length);
}

/**
 * The visitor's address
 *
 * Headers such as X-Forwarded-For can be written by anyone, so they are only used when the request comes from
 * a proxy listed in TRUSTED_PROXIES in config.php, for example:
 *
 *   define('TRUSTED_PROXIES', ['127.0.0.1', '10.0.0.0/8']);
 *
 * Behind Cloudflare, list Cloudflare's address ranges (https://www.cloudflare.com/ips/) and also add:
 *
 *   define('TRUSTED_PROXY_HEADER', 'CF-Connecting-IP');
 *
 * Without TRUSTED_PROXY_HEADER, the address comes from X-Forwarded-For. Only the header your proxy sets is read,
 * because a proxy may pass other headers from the visitor through unchanged.
 *
 * @return string
 */
function fc_get_ip(): string {
	$remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');

	$proxies = defined('TRUSTED_PROXIES') ? (array)constant('TRUSTED_PROXIES') : [];

	if (!$proxies || !fc_ip_in($remote, $proxies)) {
		return $remote;
	}

	$header = defined('TRUSTED_PROXY_HEADER') ? strtoupper(str_replace('-', '_', (string)constant('TRUSTED_PROXY_HEADER'))) : 'X_FORWARDED_FOR';

	if ($header !== 'X_FORWARDED_FOR') {
		$ip = trim((string)($_SERVER['HTTP_' . $header] ?? ''));

		return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : $remote;
	}

	// The rightmost address that is not one of our proxies is the one the last trusted proxy saw
	$chain = array_reverse(array_map('trim', explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));

	foreach ($chain as $ip) {
		if (filter_var($ip, FILTER_VALIDATE_IP) && !fc_ip_in($ip, $proxies)) {
			return $ip;
		}
	}

	return $remote;
}

/**
 * Is the address in one of the addresses or ranges (CIDR) in the list?
 *
 * @param string        $ip
 * @param array<string> $list such as ['127.0.0.1', '10.0.0.0/8', '2001:db8::/32']
 *
 * @return bool
 */
function fc_ip_in(string $ip, array $list): bool {
	$address = @inet_pton($ip);

	if ($address === false) {
		return false;
	}

	foreach ($list as $range) {
		$range = trim((string)$range);
		$bits = null;

		if (str_contains($range, '/')) {
			[$range, $bits] = explode('/', $range, 2);

			// A range with a broken prefix such as /abc or /99 is ignored, never read as /0
			if (!ctype_digit($bits)) {
				continue;
			}

			$bits = (int)$bits;
		}

		$subnet = @inet_pton($range);

		if ($subnet === false || strlen($subnet) != strlen($address)) {
			continue;
		}

		if ($bits === null) {
			if ($subnet === $address) {
				return true;
			}

			continue;
		}

		if ($bits > strlen($address) * 8) {
			continue;
		}
		$bytes = intdiv($bits, 8);
		$rest = $bits % 8;

		if (substr($address, 0, $bytes) !== substr($subnet, 0, $bytes)) {
			continue;
		}

		if ($rest) {
			$mask = chr((0xff << (8 - $rest)) & 0xff);

			if ((ord($address[$bytes]) & ord($mask)) !== (ord($subnet[$bytes]) & ord($mask))) {
				continue;
			}
		}

		return true;
	}

	return false;
}

/**
 * Is $url inside $base (same scheme, host and port, and under its path)?
 * Used before redirecting to a URL that came from the request.
 */
function fc_same_site(string $url, string $base): bool {
	if ($url === '' || $base === '' || preg_match('/[\x00-\x20\\\\]/', $url)) {
		return false;
	}

	$a = parse_url($url);
	$b = parse_url($base);

	if (!$a || !$b || empty($a['host']) || empty($b['host'])) {
		return false;
	}

	if (strtolower($a['scheme'] ?? '') !== strtolower($b['scheme'] ?? '') || strtolower($a['host']) !== strtolower($b['host']) || ($a['port'] ?? '') != ($b['port'] ?? '') || isset($a['user']) || isset($a['pass'])) {
		return false;
	}

	return str_starts_with($a['path'] ?? '/', $b['path'] ?? '/');
}

/**
 * Refuse uploads that a web server could run or a browser could render as a page,
 * whatever the shop's allowed-extension settings say. Every part of the name counts
 * (shell.php.jpg is refused) and the file's real content type is checked.
 */
function fc_upload_denied(string $filename, string $tmp_name = ''): bool {
	$deny = ['php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'pgif', 'shtml', 'htaccess', 'htpasswd', 'ini', 'user', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'sh', 'svg', 'svgz', 'html', 'htm', 'xhtml', 'xht', 'xml', 'js', 'mjs', 'hta', 'swf', 'exe', 'com', 'bat'];

	$parts = explode('.', strtolower($filename));

	array_shift($parts);

	foreach ($parts as $part) {
		if (in_array(trim($part), $deny, true)) {
			return true;
		}
	}

	if (str_starts_with($filename, '.')) {
		return true;
	}

	if ($tmp_name && is_file($tmp_name)) {
		if (function_exists('finfo_open')) {
			$finfo = finfo_open(FILEINFO_MIME_TYPE);
			$mime = (string)finfo_file($finfo, $tmp_name);

			if (preg_match('#(php|html|svg|javascript|x-sh|x-msdownload|xml)#i', $mime)) {
				return true;
			}
		}

		$head = (string)file_get_contents($tmp_name, false, null, 0, 2048);

		if (stripos($head, '<?php') !== false || stripos($head, '<?=') !== false) {
			return true;
		}
	}

	return false;
}

/**
 * Count a request against a limit, such as 5 password resets an hour from one address
 *
 * @param object $cache   the registry's cache
 * @param string $key     what is counted, such as 'forgotten.ip.' . $ip
 * @param int    $max     how many are allowed
 * @param int    $seconds in how many seconds
 *
 * @return bool true when this request is still within the limit
 */
function fc_rate_limit(object $cache, string $key, int $max, int $seconds): bool {
	$hash = hash('sha256', $key);
	$name = 'limit.' . $hash;

	// One at a time, or requests that arrive together all read the same count. A few files serve all keys.
	$lock = @fopen(DIR_CACHE . 'limit-' . $hash[0] . '.lock', 'c');

	if ($lock) {
		flock($lock, LOCK_EX);
	}

	$hits = $cache->get($name);
	$hits = is_array($hits) ? array_filter($hits, static fn ($time): bool => is_int($time) && $time > time() - $seconds) : [];

	$allowed = count($hits) < $max;

	if ($allowed) {
		$hits[] = time();

		$cache->set($name, array_values($hits), $seconds);
	}

	if ($lock) {
		fclose($lock);
	}

	return $allowed;
}

// Sting functions

/**
 * @param string $string
 *
 * @return int
 */
function fc_strlen(string $string): int {
	return mb_strlen($string);
}

/**
 * @param string $string
 * @param string $needle
 * @param int    $offset
 *
 * @return false|int
 */
function fc_strpos(string $string, string $needle, int $offset = 0) {
	return mb_strpos($string, $needle, $offset);
}

/**
 * @param string $string
 * @param string $needle
 * @param int    $offset
 *
 * @return false|int
 */
function fc_strrpos(string $string, string $needle, int $offset = 0) {
	return mb_strrpos($string, $needle, $offset);
}

/**
 * @param string $string
 * @param int    $offset
 * @param ?int   $length
 *
 * @return string
 */
function fc_substr(string $string, int $offset, ?int $length = null): string {
	return mb_substr($string, $offset, $length);
}

/**
 * @param string $string
 *
 * @return string
 */
function fc_strtoupper(string $string): string {
	return mb_strtoupper($string);
}

/**
 * @param string $string
 *
 * @return string
 */
function fc_strtolower(string $string): string {
	return mb_strtolower($string);
}

/**
 * @param string $pattern
 * @param int    $flags
 *
 * @return array<int, string>
 */
function fc_glob(string $pattern, int $flags = 0): array {
	if (strpos($pattern, '{') === false) {
		$result = glob($pattern, $flags);

		return is_array($result) ? $result : [];
	}

	$matches = [];
	if (preg_match('/\{([^}]+)\}/', $pattern, $m)) {
		$options = explode(',', $m[1]);
		foreach ($options as $opt) {
			$newPattern = str_replace($m[0], $opt, $pattern);
			// Now safe because fc_glob always returns an array
			$matches = array_merge($matches, fc_glob($newPattern, $flags));
		}
	}

	$matches = array_unique($matches);
	sort($matches);

	return $matches;
}

/**
 * Move an uploaded file into place. The command line (php fc) hands over a copy of a local file instead of an
 * upload, so there move_uploaded_file() would refuse it: only there, and only for files in the temp folder, a
 * plain rename is used.
 *
 * @param string $from the temporary file
 * @param string $to
 *
 * @return bool
 */
function fc_move_upload(string $from, string $to): bool {
	if (PHP_SAPI === 'cli' && defined('FC_CLI')) {
		$temp = realpath(sys_get_temp_dir());
		$real = realpath($from);

		return $temp && $real && str_starts_with($real, $temp . DIRECTORY_SEPARATOR) && is_file($real) && rename($real, $to);
	}

	return move_uploaded_file($from, $to);
}

/**
 * Deferred
 *
 * Work that runs after the page has been sent, such as an email the visitor should not wait for. A password reset
 * then answers just as fast for an email address that has an account as for one that has none.
 *
 * @param string    $action add, take (returns the waiting tasks and empties the list) or count
 * @param ?callable $task
 *
 * @return array<int, callable>
 */
function fc_deferred(string $action, ?callable $task = null): array {
	static $tasks = [];
	static $registered = false;

	if ($action == 'add' && $task) {
		if (!$registered) {
			// Keep going when the visitor closes the page
			ignore_user_abort(true);

			register_shutdown_function('fc_run_deferred');

			$registered = true;
		}

		$tasks[] = $task;
	}

	if ($action == 'take') {
		$list = $tasks;
		$tasks = [];

		return $list;
	}

	return $tasks;
}

/**
 * Asset
 *
 * The address of a stylesheet or script with its date, so browsers can keep it for a year and still get a new one at once
 *
 * @param string $href
 * @param string $directory the folder that the address starts from
 *
 * @return string
 */
function fc_asset(string $href, string $directory): string {
	if ($href === '' || str_contains($href, '?') || str_contains($href, '//') || !is_file($directory . $href)) {
		return $href;
	}

	return $href . '?v=' . filemtime($directory . $href);
}

/**
 * The size of a resized picture for its <img> tag, so the page does not move when the picture arrives.
 * The size is in the name of the file: shoe-400x400.jpg
 *
 * @param string $url from the model tool/image
 *
 * @return string width="400" height="400", or empty for another picture
 */
function fc_image_size(string $url): string {
	return preg_match('/-(\d+)x(\d+)\.[a-z.]+(\?|$)/i', $url, $match) ? 'width="' . $match[1] . '" height="' . $match[2] . '"' : '';
}

/**
 * Defer
 *
 * @param callable $task
 *
 * @return void
 */
function fc_defer(callable $task): void {
	fc_deferred('add', $task);
}

/**
 * Run Deferred
 *
 * Ends the response first, so the visitor gets the page, then runs the tasks.
 *
 * @return void
 */
function fc_run_deferred(): void {
	if (!fc_deferred('count')) {
		return;
	}

	if (function_exists('fastcgi_finish_request')) {
		fastcgi_finish_request();
	} elseif (function_exists('litespeed_finish_request')) {
		litespeed_finish_request();
	} else {
		// The response sent its length and "Connection: close", so the browser stops waiting once this is out
		while (ob_get_level() > 0 && @ob_end_flush()) {
		}

		flush();
	}

	// A task may add another one
	while ($tasks = fc_deferred('take')) {
		foreach ($tasks as $task) {
			try {
				$task();
			} catch (\Throwable $e) {
				if (defined('DIR_LOGS')) {
					@file_put_contents(DIR_LOGS . 'error.log', date('Y-m-d H:i:s') . ' - Deferred task failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine() . PHP_EOL, FILE_APPEND | LOCK_EX);
				}
			}
		}
	}
}
