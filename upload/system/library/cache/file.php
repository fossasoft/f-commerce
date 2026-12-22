<?php
namespace Fcommerce\System\Library\Cache;
/**
 * Class File
 *
 * @package Fcommerce\System\Library\Cache
 */
class File {
	/**
	 * @var int
	 */
	private int $expire;

	/**
	 * Constructor
	 *
	 * @param int $expire
	 */
	public function __construct(int $expire = 3600) {
		$this->expire = $expire;
	}

	/**
	 * Name
	 *
	 * One key is always the same file, so reading it does not have to search the folder
	 *
	 * @param string $key
	 *
	 * @return string
	 */
	private function name(string $key): string {
		return DIR_CACHE . 'cache.' . preg_replace('/[^A-Z0-9\._-]/i', '', $key) . '.data';
	}

	/**
	 * Get
	 *
	 * @param string $key
	 *
	 * @return mixed
	 */
	public function get(string $key) {
		$file = $this->name($key);

		$content = is_file($file) ? @file_get_contents($file) : false;

		if ($content === false) {
			return [];
		}

		// The first line is the time it ends
		$pos = strpos($content, "\n");

		if ($pos === false || (int)substr($content, 0, $pos) < time()) {
			return [];
		}

		$data = json_decode(substr($content, $pos + 1), true);

		return $data !== null ? $data : [];
	}

	/**
	 * Set
	 *
	 * @param string $key
	 * @param mixed  $value
	 * @param int    $expire
	 *
	 * @return void
	 */
	public function set(string $key, $value, int $expire = 0): void {
		$file = $this->name($key);
		$time = time() + ($expire ?: $this->expire);
		$temp = DIR_CACHE . 'temp.' . bin2hex(random_bytes(8));

		// Written next to it and then moved into place: nobody reads half a file
		if (@file_put_contents($temp, $time . "\n" . json_encode($value)) === false) {
			@unlink($temp);

			return;
		}

		// The clean-up goes by the date of the file
		@touch($temp, $time);

		if (!@rename($temp, $file)) {
			@unlink($temp);
		}
	}

	/**
	 * Delete
	 *
	 * Also deletes the keys below it: "product" takes "product.list" with it
	 *
	 * @param string $key
	 *
	 * @return void
	 */
	public function delete(string $key): void {
		foreach (glob(DIR_CACHE . 'cache.' . preg_replace('/[^A-Z0-9\._-]/i', '', $key) . '.*') ?: [] as $file) {
			@unlink($file);
		}

		clearstatcache();
	}

	/**
	 * Clear
	 *
	 * Clear all cache
	 *
	 * @return void
	 */
	public function clear(): void {
		foreach (glob(DIR_CACHE . '{cache,temp}.*', GLOB_BRACE) ?: [] as $file) {
			if (is_file($file)) {
				@unlink($file);
			}
		}

		clearstatcache();
	}

	/**
	 * Destructor
	 */
	public function __destruct() {
		if (mt_rand(1, 500) == 1) {
			foreach (glob(DIR_CACHE . '{cache,temp}.*', GLOB_BRACE) ?: [] as $file) {
				// Files of versions before 2.14 have the time in their name and the day they were made as date
				if ((int)@filemtime($file) < time() - 3600) {
					@unlink($file);
				}
			}
		}
	}
}
