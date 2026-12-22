<?php
namespace Fcommerce\Catalog\Controller\Event;
/**
 * Class Language
 *
 * @package Fcommerce\Catalog\Controller\Event
 */
class Language extends \Fcommerce\System\Engine\Controller {
	/**
	 * @var array<int, array{0: string, 1: array<string, string>}> the texts of the controllers that are still running
	 */
	private static array $backup = [];

	/**
	 * Index
	 *
	 * Dump all the language vars into the template.
	 *
	 * view/ * /before
	 *
	 * @param string                $route
	 * @param array<string, string> $args
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args): void {
		foreach ($this->language->all() as $key => $value) {
			if (!isset($args[$key])) {
				$args[$key] = $value;
			}
		}
	}

	/**
	 * Before
	 *
	 * 1. Before controller load store all current loaded language data
	 *
	 * controller/ * /before
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function before(string &$route, array &$args): void {
		self::$backup[] = [$route, $this->language->all()];
	}

	/**
	 * After
	 *
	 * 2. After controller load restore old language data
	 *
	 * controller/ * /after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function after(string &$route, array &$args, &$output): void {
		// A controller that ended early has no "after": skip what it left behind
		for ($i = count(self::$backup) - 1; $i >= 0; $i--) {
			if (self::$backup[$i][0] === $route) {
				$data = self::$backup[$i][1];

				self::$backup = array_slice(self::$backup, 0, $i);

				if ($data) {
					$this->language->replace($data);
				}

				return;
			}
		}
	}
}
