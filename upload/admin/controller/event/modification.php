<?php
namespace Fcommerce\Admin\Controller\Event;
/**
 * Class Modification
 *
 * Adds event handling of modification fcmod controllers, models, views and libraries easier
 *
 * @package Fcommerce\Admin\Controller\Event
 */
class Modification extends \Fcommerce\System\Engine\Controller {
	/**
	 * Controller
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function controller(string &$route, array &$args): void {
		if (str_starts_with($route, 'extension/fcmod/')) {
			return;
		}

		$class = $this->prepareClassName($route, 'Fcommerce\Admin\Controller\Extension\Fcmod\\');

		if (class_exists($class)) {
			$route = 'extension/fcmod/' . $route;
		}
	}

	/**
	 * Model
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function model(string &$route, array &$args): void {
		if (str_starts_with($route, 'extension/fcmod/')) {
			return;
		}

		$class = $this->prepareClassName($route, 'Fcommerce\Admin\Model\Extension\Fcmod\\');

		if (class_exists($class)) {
			$route = 'extension/fcmod/' . $route;
		}
	}

	/**
	 * View
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function view(string &$route, array &$args): void {
		if (str_starts_with($route, 'extension/fcmod/')) {
			return;
		}

		if (!str_starts_with($route, 'extension/')) {
			$file = DIR_EXTENSION . 'fcmod/admin/view/template/' . $route . '.twig';
		} else {
			$file = DIR_EXTENSION . 'fcmod/extension/' . substr($route, 10, strpos($route, '/', 10) - 10) . '/admin/view/template/' . substr($route, strpos($route, '/', 10) + 1) . '.twig';
		}

		if (is_file($file)) {
			$route = 'extension/fcmod/' . $route;
		}
	}

	/**
	 * Library
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function library(string &$route, array &$args): void {
		if (str_starts_with($route, 'extension/fcmod/')) {
			return;
		}

		$class = $this->prepareClassName($route, 'Fcommerce\System\Library\Extension\Fcmod\\');

		if (class_exists($class)) {
			$route = 'extension/fcmod/' . $route;
		}
	}

	protected function prepareClassName(string $route, string $classPrefix): string {
		$pos = strrpos($route, '.');
		$route = $pos ? substr($route, 0, $pos) : $route;

		$classPart = str_replace(['_', '/'], ['', '\\'], ucwords($route, '_/'));

		if (str_starts_with($route, 'extension/')) {
			$classPrefix .= 'Extension\\';
		}

		return $classPrefix . $classPart;
	}
}
