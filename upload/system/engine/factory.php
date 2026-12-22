<?php
/**
 * @package        f-commerce
 *
 * @author         Daniel Kerr
 * @copyright      Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license        https://opensource.org/licenses/GPL-3.0
 *
 */
namespace Fcommerce\System\Engine;
/**
 * Class Factory
 */
class Factory {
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
	 * Controller
	 *
	 * @param string $route
	 *
	 * @return \Exception|\Fcommerce\System\Engine\Controller
	 */
	public function controller(string $route): object {
		// Refuse names with other characters instead of removing them, so a check on the name cannot be passed by
		if (!preg_match('#^[a-zA-Z0-9_]+(/[a-zA-Z0-9_]+)*$#D', $route)) {
			return new \Exception('Error: Invalid name ' . preg_replace('/[^a-zA-Z0-9_\/.]/', '', $route) . '!');
		}

		// Class path
		$class = 'Fcommerce\\' . $this->registry->get('config')->get('application') . '\Controller\\' . str_replace(['_', '/'], ['', '\\'], ucwords($route, '_/'));

		if (class_exists($class)) {
			return new $class($this->registry);
		} else {
			return new \Exception('Error: Could not load controller ' . $route . '!');
		}
	}

	/**
	 * Model
	 *
	 * @param string $route
	 *
	 * @return \Exception|\Fcommerce\System\Engine\Model
	 */
	public function model(string $route): object {
		// Refuse names with other characters instead of removing them, so a check on the name cannot be passed by
		if (!preg_match('#^[a-zA-Z0-9_]+(/[a-zA-Z0-9_]+)*$#D', $route)) {
			return new \Exception('Error: Invalid name ' . preg_replace('/[^a-zA-Z0-9_\/.]/', '', $route) . '!');
		}

		// Generate the class
		$class = 'Fcommerce\\' . $this->registry->get('config')->get('application') . '\Model\\' . str_replace(['_', '/'], ['', '\\'], ucwords($route, '_/'));

		// Check if the requested model is already stored in the registry.
		if (class_exists($class)) {
			return new $class($this->registry);
		} else {
			return new \Exception('Error: Could not load model ' . $route . '!');
		}
	}

	/**
	 * Library
	 *
	 * @param string       $route
	 * @param array<mixed> $args
	 *
	 * @return object
	 */
	public function library(string $route, array $args): object {
		// Refuse names with other characters instead of removing them, so a check on the name cannot be passed by
		if (!preg_match('#^[a-zA-Z0-9_]+(/[a-zA-Z0-9_]+)*$#D', $route)) {
			return new \Exception('Error: Invalid name ' . preg_replace('/[^a-zA-Z0-9_\/.]/', '', $route) . '!');
		}

		// Generate the class
		$class = 'Fcommerce\System\Library\\' . str_replace(['_', '/'], ['', '\\'], ucwords($route, '_/'));

		// Check if the requested model is already stored in the registry.
		if (class_exists($class)) {
			return new $class(...$args);
		} else {
			return new \Exception('Error: Could not load library ' . $route . '!');
		}
	}
}
