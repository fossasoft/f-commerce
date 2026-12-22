<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class Cron
 *
 * php fc cron list | run [<code>] | enable <code> | disable <code>
 *
 * @package Fcommerce\System\Cli\Command
 */
class Cron extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Scheduled tasks (Extensions > Cron Jobs).',
			'commands' => [
				'list'    => ['List the tasks, whether they are on and when they last ran.'],
				'run'     => ['Run the tasks that are due, like cron.php. With a code, run that task now.', '[<code>]'],
				'enable'  => ['Turn a task on.', '<code>'],
				'disable' => ['Turn a task off.', '<code>']
			]
		];
	}

	public function list(): void {
		$this->can('access', 'plugin/cron');

		$rows = [];

		foreach ($this->kernel()->model('setting/cron')->getCrons() as $cron) {
			$rows[] = [
				'code'     => $cron['code'],
				'status'   => $cron['status'] ? 'on' : 'off',
				'cycle'    => $cron['cycle'],
				'last_run' => $cron['date_modified'],
				'action'   => $cron['action']
			];
		}

		$this->out()->rows($rows, $this->fields(['code', 'status', 'cycle', 'last_run', 'action']));
	}

	public function run(): int {
		$this->can('modify', 'plugin/cron');

		$code = $this->args[0] ?? '';

		if ($code !== '') {
			$this->task($code);
		}

		// cron.php runs the shop side, where the tasks live, in its own process
		$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->app->root() . 'cron.php') . ($code !== '' ? ' --task=' . escapeshellarg($code) : '');

		passthru($command, $exit);

		if ($exit === 0) {
			$this->out()->success($code !== '' ? 'Ran ' . $code . '.' : 'Ran the tasks that were due.');
		}

		return $exit;
	}

	public function enable(): void {
		$this->can('modify', 'plugin/cron');

		$cron = $this->task($this->arg(0, 'code'));

		$this->kernel()->model('setting/cron')->editStatus((int)$cron['cron_id'], true);

		$this->out()->success($cron['code'] . ' is on.');
	}

	public function disable(): void {
		$this->can('modify', 'plugin/cron');

		$cron = $this->task($this->arg(0, 'code'));

		$this->kernel()->model('setting/cron')->editStatus((int)$cron['cron_id'], false);

		$this->out()->success($cron['code'] . ' is off.');
	}

	/**
	 * @return array<string, mixed>
	 */
	private function task(string $code): array {
		$cron = $this->kernel()->model('setting/cron')->getCronByCode($code);

		if (!$cron) {
			throw new Error('There is no task ' . $code . '. See: php fc cron list');
		}

		return $cron;
	}
}
