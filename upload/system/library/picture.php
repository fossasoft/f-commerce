<?php
namespace Fcommerce\System\Library;
/**
 * Class Picture
 *
 * Takes pictures that come from outside into image/catalog/: a file that was sent, or one from a web address. Only real pictures, only
 * from public addresses, and not larger than a shop needs.
 *
 * $picture = new \Fcommerce\System\Library\Picture();
 * $image = $picture->fetch('https://supplier.example.com/box.jpg'); // catalog/import/box-1f0c9a5b7e.jpg
 *
 * A picture that was fetched is not fetched again: the same address gives the same file.
 *
 * Addresses inside the network of the server are refused. A shop that has its pictures there names the hosts in config.php:
 * define('PICTURE_HOSTS', ['pictures.local']);
 */
class Picture {
	/**
	 * Largest file, and most pixels: a small file can be a picture that fills the memory
	 */
	public const BYTES = 15728640;
	public const PIXELS = 60000000;
	private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
	private const REDIRECTS = 3;
	private const TOGETHER = 6;
	/**
	 * Addresses that are not public, besides those that PHP knows
	 */
	private const CLOSED = ['0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.88.99.0/24', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4', '::/96', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8'];
	private string $folder;
	/**
	 * @var array<string, array<int, string>> hosts that were looked up
	 */
	private array $ips = [];

	/**
	 * Constructor
	 *
	 * @param string $folder in image/, such as catalog/import
	 */
	public function __construct(string $folder = 'catalog/import') {
		$parts = array_filter(explode('/', preg_replace('/[^\p{L}\p{N}\/ _-]+/u', '', str_replace('\\', '/', $folder)) ?? ''), static fn (string $part): bool => trim($part) !== '');

		if (reset($parts) !== 'catalog') {
			array_unshift($parts, 'catalog');
		}

		$this->folder = implode('/', array_map('trim', $parts)) . '/';
	}

	/**
	 * Is it a web address, and not a file of the shop?
	 */
	public static function isUrl(string $text): bool {
		return (bool)preg_match('#^https?://#i', trim($text));
	}

	/**
	 * The file of an address that was fetched before
	 *
	 * @return string '' when it is not here
	 */
	public function have(string $url): string {
		$name = $this->name($url);

		foreach (self::TYPES as $type) {
			if (is_file(DIR_IMAGE . $this->folder . $name . '.' . $type)) {
				return $this->folder . $name . '.' . $type;
			}
		}

		return '';
	}

	/**
	 * A picture from a web address
	 *
	 * @throws \RuntimeException with a code of a text: address, private, answer, large, type or write
	 *
	 * @return string path under image/
	 */
	public function fetch(string $url): string {
		[$found, $failed] = $this->fetchAll([$url]);

		return $found[$url] ?? throw new \RuntimeException($failed[$url] ?? 'answer');
	}

	/**
	 * Many pictures, some at the same time
	 *
	 * @param array<int, string> $urls
	 * @param float              $until when to start no more of them: microtime(true)
	 *
	 * @return array{0: array<string, string>, 1: array<string, string>} path under image/ by address, and why others did not come. What
	 *                                                                   is in neither was not tried yet.
	 */
	public function fetchAll(array $urls, float $until = INF): array {
		$found = $failed = $jobs = [];
		$multi = curl_multi_init();
		$urls = array_values(array_unique($urls));

		try {
			while ($urls || $jobs) {
				while ($urls && count($jobs) < self::TOGETHER && microtime(true) < $until) {
					$url = array_shift($urls);
					$have = $this->have($url);

					if ($have) {
						$found[$url] = $have;

						continue;
					}

					$job = (object)['url' => $url, 'next' => trim($url), 'step' => 0, 'file' => (string)tempnam(sys_get_temp_dir(), 'fcp'), 'stream' => null, 'size' => 0, 'curl' => null];

					try {
						$this->open($job);

						curl_multi_add_handle($multi, $job->curl);

						$jobs[spl_object_id($job->curl)] = $job;
					} catch (\RuntimeException $e) {
						$failed[$url] = $e->getMessage();

						$this->close($job);
					}
				}

				if (!$jobs) {
					if (microtime(true) >= $until) {
						break;
					}

					continue;
				}

				curl_multi_exec($multi, $running);

				while ($info = curl_multi_info_read($multi)) {
					$job = $jobs[spl_object_id($info['handle'])];

					curl_multi_remove_handle($multi, $job->curl);

					unset($jobs[spl_object_id($job->curl)]);

					try {
						if ($this->received($job, $info['result'] == CURLE_OK)) {
							$found[$job->url] = $this->keep($job->file, $this->name($job->url));

							$this->close($job);
						} else {
							$this->open($job);

							curl_multi_add_handle($multi, $job->curl);

							$jobs[spl_object_id($job->curl)] = $job;
						}
					} catch (\RuntimeException $e) {
						$failed[$job->url] = $e->getMessage();

						$this->close($job);
					}
				}

				if ($jobs) {
					curl_multi_select($multi, 0.2);
				}
			}
		} finally {
			array_map([$this, 'close'], $jobs);

			curl_multi_close($multi);
		}

		return [$found, $failed];
	}

	/**
	 * A picture that was sent to the shop
	 *
	 * @param string $file with the picture. It is moved.
	 * @param string $name what it was called
	 *
	 * @throws \RuntimeException the same as fetch()
	 *
	 * @return string path under image/
	 */
	public function add(string $file, string $name): string {
		// The same picture twice is one file
		return $this->keep($file, $this->clean(pathinfo($name, PATHINFO_FILENAME)) . '-' . substr((string)hash_file('sha256', $file), 0, 10));
	}

	private function name(string $url): string {
		return $this->clean(pathinfo(rawurldecode((string)parse_url(trim($url), PHP_URL_PATH)), PATHINFO_FILENAME)) . '-' . substr(hash('sha256', trim($url)), 0, 10);
	}

	private function clean(string $name): string {
		return trim(mb_substr((string)preg_replace('/[^a-z0-9]+/', '-', Seo::latin(mb_scrub($name, 'UTF-8'))), 0, 60), '-') ?: 'picture';
	}

	/**
	 * @throws \RuntimeException
	 */
	private function keep(string $file, string $name): string {
		if ((int)filesize($file) > self::BYTES) {
			throw new \RuntimeException('large');
		}

		$info = @getimagesize($file);

		if (!$info || !isset(self::TYPES[$info[2]]) || $info[0] < 1 || $info[1] < 1 || fc_upload_denied($name . '.' . self::TYPES[$info[2]], $file)) {
			throw new \RuntimeException('type');
		}

		if ($info[0] * $info[1] > self::PIXELS) {
			throw new \RuntimeException('large');
		}

		$path = $this->folder . $name . '.' . self::TYPES[$info[2]];

		if (!is_dir(DIR_IMAGE . $this->folder) && !@mkdir(DIR_IMAGE . $this->folder, 0755, true) && !is_dir(DIR_IMAGE . $this->folder)) {
			throw new \RuntimeException('write');
		}

		// A folder that is a link to somewhere else
		if (!str_starts_with(str_replace('\\', '/', (string)realpath(DIR_IMAGE . $this->folder)) . '/', str_replace('\\', '/', (string)realpath(DIR_IMAGE . 'catalog')) . '/')) {
			throw new \RuntimeException('write');
		}

		if (!is_file(DIR_IMAGE . $path)) {
			// Under another name first: when it breaks off there is no half picture that looks like a whole one
			$part = DIR_IMAGE . $this->folder . '.' . $name . '.' . bin2hex(random_bytes(4)) . '.part';

			if (!@copy($file, $part) || !@chmod($part, 0644) || !@rename($part, DIR_IMAGE . $path)) {
				@unlink($part);

				throw new \RuntimeException('write');
			}
		}

		return $path;
	}

	/**
	 * Each address on the way is checked, and the connection goes to the address that was checked: a name that answers with another
	 * one a moment later changes nothing.
	 *
	 * @throws \RuntimeException
	 */
	private function open(object $job): void {
		if ($job->step++ > self::REDIRECTS) {
			throw new \RuntimeException('answer');
		}

		[$url, $resolve] = $this->check($job->next);

		if (is_resource($job->stream)) {
			fclose($job->stream);
		}

		$job->stream = fopen($job->file, 'w');
		$job->size = 0;

		if (!$job->stream) {
			throw new \RuntimeException('write');
		}

		$job->curl = curl_init($url);

		curl_setopt_array($job->curl, [
			CURLOPT_RESOLVE         => [$resolve],
			CURLOPT_PROXY           => '',
			CURLOPT_FOLLOWLOCATION  => false,
			CURLOPT_PROTOCOLS_STR   => 'http,https',
			CURLOPT_CONNECTTIMEOUT  => 5,
			CURLOPT_TIMEOUT         => 15,
			CURLOPT_LOW_SPEED_LIMIT => 1000,
			CURLOPT_LOW_SPEED_TIME  => 8,
			CURLOPT_USERAGENT       => 'f-commerce',
			CURLOPT_HTTPHEADER      => ['Accept: image/webp,image/png,image/jpeg,image/gif'],
			CURLOPT_WRITEFUNCTION   => static function ($curl, string $data) use ($job): int {
				$job->size += strlen($data);

				// Less than was given stops it
				return $job->size > self::BYTES ? 0 : (int)fwrite($job->stream, $data);
			}
		]);
	}

	/**
	 * @throws \RuntimeException
	 *
	 * @return bool false when it is at another address
	 */
	private function received(object $job, bool $done): bool {
		$status = (int)curl_getinfo($job->curl, CURLINFO_RESPONSE_CODE);
		$next = (string)curl_getinfo($job->curl, CURLINFO_REDIRECT_URL);

		fclose($job->stream);

		if ($job->size > self::BYTES) {
			throw new \RuntimeException('large');
		}

		if ($done && $status >= 300 && $status < 400 && $next !== '') {
			$job->next = $next;

			return false;
		}

		if (!$done || $status != 200 || !$job->size) {
			throw new \RuntimeException('answer');
		}

		clearstatcache(true, $job->file);

		return true;
	}

	private function close(object $job): void {
		if (is_resource($job->stream)) {
			fclose($job->stream);
		}

		if (is_file($job->file)) {
			unlink($job->file);
		}
	}

	/**
	 * @throws \RuntimeException
	 *
	 * @return array{0: string, 1: string} the address, and host:port:ip for curl
	 */
	private function check(string $url): array {
		// Letters of other alphabets in a path are sent the way a browser does
		$url = (string)preg_replace_callback('/[^\x21-\x7e]/', static fn (array $match): string => rawurlencode($match[0]), $url);
		$part = parse_url($url);
		$scheme = strtolower($part['scheme'] ?? '');
		$host = strtolower(trim($part['host'] ?? '', '[]'));

		if (!$part || !in_array($scheme, ['http', 'https'], true) || $host === '' || isset($part['user']) || isset($part['pass']) || preg_match('/[^a-z0-9.:_-]/', $host)) {
			throw new \RuntimeException('address');
		}

		$own = defined('PICTURE_HOSTS') && in_array($host, array_map('strtolower', (array)PICTURE_HOSTS), true);
		$port = $part['port'] ?? ($scheme == 'https' ? 443 : 80);

		if (!$own && !in_array($port, [80, 443], true)) {
			throw new \RuntimeException('address');
		}

		$ips = $this->ips[$host] ??= filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));

		if (!$ips) {
			throw new \RuntimeException('answer');
		}

		foreach ($own ? [] : $ips as $ip) {
			if (!self::isPublic($ip)) {
				throw new \RuntimeException('private');
			}
		}

		// Written again from its parts, so that nobody reads another host in it
		$url = $scheme . '://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port . ($part['path'] ?? '/') . (isset($part['query']) ? '?' . $part['query'] : '');

		return [$url, $host . ':' . $port . ':' . (str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0])];
	}

	/**
	 * An address that everybody on the internet can reach
	 */
	public static function isPublic(string $ip): bool {
		return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false && !fc_ip_in($ip, self::CLOSED);
	}
}
