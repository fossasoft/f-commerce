<?php
/**
 * @package		f-commerce
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 */
namespace Fcommerce\System\Engine;
/**
 * Class Event
 *
 * https://github.com/fcommerce/fcommerce/wiki/Events-(script-notifications)-2.2.x.x
 */
class Event {
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	protected \Fcommerce\System\Engine\Registry $registry;
	/**
	 * @var array<int, array<string, mixed>>
	 */
	protected array $data = [];
	/**
	 * @var bool
	 */
	protected bool $sorted = true;
	/**
	 * @var array<string, array<int, \Fcommerce\System\Engine\Action>>
	 */
	protected array $match = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
	}

	/**
	 * Register
	 *
	 * @param string                         $trigger
	 * @param \Fcommerce\System\Engine\Action $action
	 * @param int                            $priority
	 *
	 * @return void
	 */
	public function register(string $trigger, \Fcommerce\System\Engine\Action $action, int $priority = 0): void {
		$this->data[] = [
			'trigger'  => $trigger,
			'action'   => $action,
			'priority' => $priority
		];

		$this->sorted = false;
		$this->match = [];
	}

	/**
	 * Trigger
	 *
	 * @param string       $event
	 * @param array<mixed> $args
	 *
	 * @return mixed
	 */
	public function trigger(string $event, array $args = []) {
		foreach ($this->actions($event) as $action) {
			$action->execute($this->registry, $args);
		}

		return '';
	}

	/**
	 * Has
	 *
	 * @param string $event
	 * @param string $except the route of an action that does not count
	 *
	 * @return bool whether anything listens to it
	 */
	public function has(string $event, string $except = ''): bool {
		foreach ($this->actions($event) as $action) {
			if ($action->getId() !== $except) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Actions
	 *
	 * @param string $event
	 *
	 * @return array<int, \Fcommerce\System\Engine\Action>
	 */
	private function actions(string $event): array {
		if (!$this->sorted) {
			// Same priority: in the order they came
			usort($this->data, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

			$this->sorted = true;
		}

		// Which actions belong to an event is worked out once
		if (!isset($this->match[$event])) {
			$this->match[$event] = [];

			foreach ($this->data as $value) {
				if (preg_match('/^' . str_replace(['\*', '\?'], ['.*', '.'], preg_quote($value['trigger'], '/')) . '/', $event)) {
					$this->match[$event][] = $value['action'];
				}
			}
		}

		return $this->match[$event];
	}

	/**
	 * Unregister
	 *
	 * @param string $trigger
	 * @param string $route
	 *
	 * @return void
	 */
	public function unregister(string $trigger, string $route): void {
		foreach ($this->data as $key => $value) {
			if ($trigger == $value['trigger'] && $value['action']->getId() == $route) {
				unset($this->data[$key]);

				$this->match = [];
			}
		}
	}

	/**
	 * Clear
	 *
	 * @param string $trigger
	 *
	 * @return void
	 */
	public function clear(string $trigger): void {
		foreach ($this->data as $key => $value) {
			if ($trigger == $value['trigger']) {
				unset($this->data[$key]);

				$this->match = [];
			}
		}
	}
}
