<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\WebAddress;

/**
 * Class Fetch
 *
 * The file of a supplier from a web address. A shop that gets it from its own network names the hosts in config.php:
 * define('IMPORT_HOSTS', ['stock.local']);
 *
 * @package Fcommerce\System\Library\Import
 */
class Fetch {
	private const REDIRECTS = 5;
	private const PORTS = [80, 443, 8080, 8443];

	/**
	 * @param string             $url
	 * @param string             $username
	 * @param string             $password
	 * @param string             $file     where it is saved
	 * @param array<int, string> $kinds    endings that can be read
	 *
	 * @throws \RuntimeException with the code of a text: address, private, answer:404, login, large, write, empty, page, xml, old or ods
	 *
	 * @return string its name, with an ending that says what it is
	 */
	public static function get(string $url, string $username, string $password, string $file, array $kinds): string {
		$address = new WebAddress(defined('IMPORT_HOSTS') ? (array)IMPORT_HOSTS : [], self::PORTS);
		$first = '';

		for ($step = 0; $step <= self::REDIRECTS; $step++) {
			[$link, $resolve, $origin] = $address->check($url);

			$first = $first ?: $origin;
			$next = self::load($link, $resolve, $origin === $first ? $username : '', $origin === $first ? $password : '', $file, $name);

			if ($next === '') {
				return self::name($name !== '' ? $name : rawurldecode(basename((string)parse_url($link, PHP_URL_PATH))), $file, $kinds);
			}

			$url = $next;
		}

		throw new \RuntimeException('answer');
	}

	/**
	 * @param ?string $name that the server gives the file
	 *
	 * @throws \RuntimeException
	 *
	 * @return string where it is instead, or '' when it is here
	 */
	private static function load(string $url, string $resolve, string $username, string $password, string $file, ?string &$name): string {
		$name = '';
		$size = 0;
		$full = false;
		$stream = @fopen($file, 'w');

		if (!$stream) {
			throw new \RuntimeException('write');
		}

		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_RESOLVE         => [$resolve],
			CURLOPT_PROXY           => '',
			CURLOPT_FOLLOWLOCATION  => false,
			CURLOPT_PROTOCOLS_STR   => 'http,https',
			CURLOPT_CONNECTTIMEOUT  => 10,
			CURLOPT_TIMEOUT         => 180,
			CURLOPT_LOW_SPEED_LIMIT => 100,
			CURLOPT_LOW_SPEED_TIME  => 45,
			CURLOPT_USERAGENT       => 'f-commerce',
			CURLOPT_ENCODING        => '',
			CURLOPT_HEADERFUNCTION  => static function ($curl, string $line) use (&$name): int {
				if (preg_match('/^content-disposition:.*?filename\*?=(?:utf-8\'\')?"?([^";\r\n]+)/i', $line, $match)) {
					$name = rawurldecode(trim($match[1]));
				}

				return strlen($line);
			},
			CURLOPT_WRITEFUNCTION   => static function ($curl, string $data) use ($stream, &$size, &$full): int {
				$size += strlen($data);

				// Less than was given stops it
				if ($size > Reader::BYTES) {
					return 0;
				}

				$saved = (int)fwrite($stream, $data);
				$full = $saved < strlen($data);

				return $saved;
			}
		]);

		if ($username !== '' || $password !== '') {
			curl_setopt_array($curl, [CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_USERNAME => $username, CURLOPT_PASSWORD => $password]);
		}

		$done = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$next = (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL);

		if (!fclose($stream) || $full) {
			throw new \RuntimeException('write');
		}

		if ($size > Reader::BYTES) {
			throw new \RuntimeException('large');
		}

		if ($done && $status >= 300 && $status < 400 && $next !== '') {
			return $next;
		}

		if ($done && in_array($status, [401, 403], true)) {
			throw new \RuntimeException('login');
		}

		// Also when it broke off: half a list looks like one with fewer products
		if (!$done || $status != 200) {
			throw new \RuntimeException('answer' . ($done && $status ? ':' . $status : ''));
		}

		if (!$size) {
			throw new \RuntimeException('empty');
		}

		return '';
	}

	/**
	 * Servers often say nothing useful about a file, so it is looked at
	 *
	 * @param array<int, string> $kinds
	 *
	 * @throws \RuntimeException
	 */
	private static function name(string $name, string $file, array $kinds): string {
		$name = trim(basename(str_replace('\\', '/', mb_scrub($name, 'UTF-8')))) ?: 'list';
		$ending = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		$start = (string)file_get_contents($file, false, null, 0, 4096);
		$known = in_array($ending, array_map('strtolower', $kinds), true);

		// An extension reads this kind, and makes a CSV of it
		if ($known && !in_array($ending, ['xlsx', 'xlsm', 'csv', 'tsv', 'txt'], true)) {
			return $name;
		}

		if (str_starts_with($start, "PK\x03\x04")) {
			if (str_contains($start, 'opendocument')) {
				throw new \RuntimeException('ods');
			}

			return in_array($ending, ['xlsx', 'xlsm'], true) ? $name : $name . '.xlsx';
		}

		if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
			throw new \RuntimeException('old');
		}

		$text = strtolower(ltrim(str_replace("\0", '', $start), "\xEF\xBB\xBF\xFE\xFF \t\r\n"));

		// Often the page where one has to log in
		if (preg_match('/^<(!doctype html|html|head|body)/', $text) || (str_starts_with($text, '<?xml') && str_contains($text, '<html'))) {
			throw new \RuntimeException('page');
		}

		if (str_starts_with($text, '<')) {
			throw new \RuntimeException('xml');
		}

		return in_array($ending, ['csv', 'tsv', 'txt'], true) ? $name : $name . '.csv';
	}
}
