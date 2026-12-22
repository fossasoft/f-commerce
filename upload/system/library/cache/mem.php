<?php
namespace Fcommerce\System\Library\Cache;
/**
 * Class Mem
 *
 * @package Fcommerce\System\Library\Cache
 */
class Mem {
	/**
	 * @var \Memcache
	 */
	private \Memcache $memcache;
	/**
	 * @var int
	 */
	private int $expire;
	/**
	 * @var array<string, string>
	 */
	private array $groups = [];

	public const CACHEDUMP_LIMIT = 9999;

	/**
	 * Constructor
	 *
	 * @param int $expire
	 */
	public function __construct(int $expire = 3600) {
		$this->expire = $expire;

		$this->memcache = new \Memcache();
		$this->memcache->pconnect(CACHE_HOSTNAME, CACHE_PORT);
	}

	/**
	 * Get
	 *
	 * @param string $key
	 *
	 * @return mixed
	 */
	public function get(string $key) {
		return $this->memcache->get($this->name($key));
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
		if (!$expire) {
			$expire = $this->expire;
		}

		$this->memcache->set($this->name($key), $value, MEMCACHE_COMPRESSED, $expire);
	}

	/**
	 * Delete
	 *
	 * @param string $key
	 *
	 * @return void
	 */
	public function delete(string $key): void {
		// Memcached cannot list its keys. A new number for the group makes all of its old keys unreachable.
		$this->renew(explode('.', $key)[0]);
	}

	/**
	 * Clear
	 *
	 * Clear all cache
	 *
	 * @return void
	 */
	public function clear(): void {
		// Every key has the number of the shop's cache in its name. Other sites on the same server keep theirs.
		$this->renew('');
	}

	/**
	 * Name
	 *
	 * @param string $key
	 *
	 * @return string the key with the number of the whole cache and of its group, which is the part before the first dot
	 */
	private function name(string $key): string {
		return CACHE_PREFIX . $key . '@' . $this->group('') . $this->group(explode('.', $key)[0]);
	}

	/**
	 * Group
	 *
	 * @param string $group
	 *
	 * @return string its number. One that was lost gets a new number, so old keys never come back.
	 */
	private function group(string $group): string {
		if (!isset($this->groups[$group])) {
			$name = CACHE_PREFIX . 'group.' . $group;

			$number = (string)$this->memcache->get($name);

			if ($number === '') {
				$number = bin2hex(random_bytes(6));

				// Another request may have been first
				if (!$this->memcache->add($name, $number, 0, 0)) {
					$number = (string)$this->memcache->get($name) ?: $number;
				}
			}

			$this->groups[$group] = $number;
		}

		return $this->groups[$group];
	}

	/**
	 * Renew
	 *
	 * @param string $group
	 *
	 * @return void
	 */
	private function renew(string $group): void {
		$this->groups[$group] = bin2hex(random_bytes(6));

		$this->memcache->set(CACHE_PREFIX . 'group.' . $group, $this->groups[$group], 0, 0);
	}
}
