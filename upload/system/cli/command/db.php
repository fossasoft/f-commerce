<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Cli\Output;
/**
 * Class Db
 *
 * php fc db tables | size | query | export | import
 *
 * Export and import use System > Maintenance > Backup / Restore, so a file from one works in the other and the
 * same safety rules apply (a restore only runs lines in the exact format backups are written in).
 *
 * @package Fcommerce\System\Cli\Command
 */
class Db extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Database tables, queries, export and import.',
			'commands' => [
				'tables' => ['List the shop\'s tables with their rows and size.'],
				'size'   => ['Show the size of the shop\'s tables together.'],
				'query'  => ['Run one SQL statement and show what it returns.', '<sql>', ['--yes' => 'Run statements that change data without asking.']],
				'export' => ['Back up the database to a file, in the format of System > Maintenance > Backup.', '[<file>|-]', ['--tables=<a,b>' => 'Only these tables (with or without the prefix).', '--keep' => 'Also keep the backup in the admin\'s backup list.']],
				'import' => ['Restore a backup file made by export or by the admin.', '<file>', ['--yes' => 'Do not ask first.']]
			]
		];
	}

	public function tables(): void {
		$this->can('access', 'tool/backup');

		$rows = [];

		foreach ($this->status() as $row) {
			$rows[] = ['table' => $row['Name'], 'rows' => (int)$row['Rows'], 'size' => $this->bytes((int)$row['Data_length'] + (int)$row['Index_length']), 'engine' => $row['Engine']];
		}

		$this->out()->rows($rows, $this->fields(['table', 'rows', 'size', 'engine']));
	}

	public function size(): void {
		$this->can('access', 'tool/backup');

		$size = 0;
		$tables = 0;

		foreach ($this->status() as $row) {
			$size += (int)$row['Data_length'] + (int)$row['Index_length'];
			$tables++;
		}

		$this->out()->item(['database' => DB_DATABASE, 'tables' => $tables, 'size' => $this->bytes($size), 'bytes' => $size], $this->fields());
	}

	public function query(): void {
		$this->can('modify', 'tool/backup');

		$sql = trim($this->arg(0, 'sql'));

		if (!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\b/i', $sql)) {
			$this->out()->confirm('This statement can change the database. Run it?', $this->yes());
		}

		$db = $this->kernel()->db();

		$result = $db->query($sql);

		if (is_object($result) && isset($result->rows)) {
			$this->out()->rows($result->rows, $this->fields());
		} else {
			$this->out()->success($db->countAffected() . ' rows changed.');
		}
	}

	public function export(): void {
		$kernel = $this->kernel();

		$all = $kernel->model('tool/backup')->getTables();

		if ($this->option('tables')) {
			$tables = [];

			foreach (explode(',', (string)$this->option('tables')) as $name) {
				$name = trim($name);
				$table = in_array($name, $all, true) ? $name : DB_PREFIX . $name;

				if (!in_array($table, $all, true)) {
					throw new Error('There is no table ' . $name . '.');
				}

				$tables[] = $table;
			}
		} else {
			$tables = $all;
		}

		if (!$tables) {
			throw new Error('No tables to back up.');
		}

		$name = date('Y-m-d H.i.s') . '-' . bin2hex(random_bytes(6)) . '.sql';
		$file = DIR_STORAGE . 'backup/' . $name;

		$kernel->follow('tool/backup.backup', ['filename' => $name, 'table' => $tables[0], 'page' => 1], ['backup' => $tables], function(string $text): void {
			$this->out()->progress($text);
		});

		if (!is_file($file)) {
			throw new Error('The backup was not written.');
		}

		$target = $this->args[0] ?? 'f-commerce-' . date('Y-m-d-His') . '.sql';

		if ($target === '-') {
			readfile($file);

			if (!$this->flag('keep')) {
				unlink($file);
			}

			return;
		}

		$target = $this->app->path($target);

		if (is_file($target)) {
			$this->out()->confirm($target . ' exists. Replace it?', $this->yes());
		}

		if (!($this->flag('keep') ? copy($file, $target) : rename($file, $target) || (copy($file, $target) && unlink($file)))) {
			throw new Error('Could not write ' . $target . '. The backup is in ' . $file . '.');
		}

		$this->out()->success(count($tables) . ' tables backed up to ' . $target . ' (' . $this->bytes((int)filesize($target)) . ').');
	}

	public function import(): void {
		$path = $this->arg(0, 'file');

		$this->out()->confirm('Restore ' . $path . '? Tables in the file are emptied and filled from it.', $this->yes());

		$kernel = $this->kernel();

		$name = 'cli-import-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql';

		$kernel->controller('tool/backup.upload', [], [], ['upload' => $this->upload($path, $name)]);

		try {
			$json = $kernel->follow('tool/backup.restore', ['filename' => $name, 'position' => 0], [], function(string $text): void {
				$this->out()->progress($text);
			});
		} finally {
			if (is_file(DIR_STORAGE . 'backup/' . $name)) {
				unlink(DIR_STORAGE . 'backup/' . $name);
			}
		}

		$this->out()->success(Output::plain($json['success'] ?? 'Restored.'));
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function status(): array {
		return $this->kernel()->db()->query("SHOW TABLE STATUS LIKE '" . $this->kernel()->db()->escape(str_replace(['_', '%'], ['\_', '\%'], DB_PREFIX)) . "%'")->rows;
	}

	private function bytes(int $bytes): string {
		foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
			if ($bytes < 1024 || $unit == 'GB') {
				return ($unit == 'B' ? $bytes : round($bytes, 1)) . ' ' . $unit;
			}

			$bytes /= 1024;
		}

		return '';
	}
}
