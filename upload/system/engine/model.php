<?php
/**
 * @package		f-commerce
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 */

/**
 * Model class
 */
namespace Fcommerce\System\Engine;
/**
 * Class Model
 *
 * @mixin \Fcommerce\System\Engine\Registry
 */
class Model {
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	protected \Fcommerce\System\Engine\Registry $registry;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
	}

	/**
	 * __get
	 *
	 * @param string $key
	 *
	 * @throws \Exception
	 *
	 * @return object
	 */
	public function __get(string $key): object {
		if ($this->registry->has($key)) {
			return $this->registry->get($key);
		} else {
			throw new \Exception('Error: Could not call registry key ' . $key . '!');
		}
	}

	/**
	 * __set
	 *
	 * @param string $key
	 * @param object $value
	 *
	 * @return void
	 */
	public function __set(string $key, object $value): void {
		$this->registry->set($key, $value);
	}

	/**
	 * __isset
	 *
	 * https://www.php.net/manual/en/language.oop5.overloading.php#object.set
	 *
	 * @param string $key
	 *
	 * @return bool
	 */
	public function __isset(string $key): bool {
		return $this->registry->has($key);
	}
}
