<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Maintenance
 *
 * php fc maintenance on | off | status
 *
 * In maintenance mode visitors see a "back soon" page. Logged in admin users still see the shop.
 *
 * @package Fcommerce\System\Cli\Command
 */
class Maintenance extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Turn maintenance mode on or off.',
			'commands' => [
				'on'     => ['Show visitors the maintenance page.'],
				'off'    => ['Open the shop again.'],
				'status' => ['Show whether maintenance mode is on. Exit code 0 when on, 1 when off.']
			]
		];
	}

	public function on(): void {
		$this->can('modify', 'setting/setting');

		Setting::put($this->kernel(), 'config', 'config_maintenance', '1');

		$this->out()->success('Maintenance mode is on.');
	}

	public function off(): void {
		$this->can('modify', 'setting/setting');

		Setting::put($this->kernel(), 'config', 'config_maintenance', '0');

		$this->out()->success('Maintenance mode is off.');
	}

	public function status(): int {
		$on = (bool)$this->kernel()->model('setting/setting')->getValue('config_maintenance');

		$this->out()->line($on ? 'on' : 'off');

		return $on ? 0 : 1;
	}
}
