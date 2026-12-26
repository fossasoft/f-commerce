<?php
namespace Fcommerce\System\Library;
/**
 * Class Secret
 *
 * Passwords that the shop has to send to others, such as the one for the price list of a supplier. The database has them locked, and the
 * key is in a file: who has only one of the two can read nothing.
 *
 * @package Fcommerce\System\Library
 */
class Secret {
	/**
	 * @throws \RuntimeException when the key cannot be saved
	 *
	 * @return string for the database, '' for nothing
	 */
	public static function lock(string $text): string {
		if ($text === '') {
			return '';
		}

		$iv = random_bytes(12);
		$tag = '';
		$sealed = openssl_encrypt($text, 'aes-256-gcm', self::key(true), OPENSSL_RAW_DATA, $iv, $tag);

		if ($sealed === false) {
			throw new \RuntimeException('write');
		}

		return base64_encode($iv . $tag . $sealed);
	}

	/**
	 * @return ?string null when it cannot be opened, such as in a copy of the shop without its key
	 */
	public static function open(string $sealed): ?string {
		if ($sealed === '') {
			return '';
		}

		$raw = (string)base64_decode($sealed, true);
		$key = self::key(false);

		if (strlen($raw) < 29 || $key === '') {
			return null;
		}

		$text = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

		return $text === false ? null : $text;
	}

	/**
	 * 32 random bytes in a PHP file, which a web server never shows
	 */
	private static function key(bool $create): string {
		$file = DIR_STORAGE . 'secret-key.php';

		if (!is_file($file) && $create && ($handle = @fopen($file, 'x'))) {
			@chmod($file, 0600);
			fwrite($handle, "<?php\n// Opens the passwords that are saved in the database. Without this file, type them again.\nreturn '" . bin2hex(random_bytes(32)) . "';\n");
			fclose($handle);
		}

		clearstatcache(true, $file);

		// Read as text: opcache could still hold an older file
		if (!is_file($file) || !preg_match("/return '([0-9a-f]{64})';/", (string)@file_get_contents($file), $match)) {
			if ($create) {
				throw new \RuntimeException('write');
			}

			return '';
		}

		return (string)hex2bin($match[1]);
	}
}
