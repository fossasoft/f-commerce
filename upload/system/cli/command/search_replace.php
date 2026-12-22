<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class SearchReplace
 *
 * php fc search-replace <old> <new> [--dry-run]
 *
 * Replaces text in every text column of the shop's tables, for example the shop's address after a move. The text is
 * also replaced where it is saved HTML-escaped (as the admin's forms save it) and JSON-escaped (as lists in settings
 * are saved, with \/ for /), so those stay valid. Case matters.
 *
 * @package Fcommerce\System\Cli\Command
 */
class SearchReplace extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Replace text everywhere in the database, such as an old address.',
			'single'   => true,
			'commands' => [
				'run' => ['Replace text in every text column of the shop\'s tables. Also finds the HTML-escaped and JSON-escaped forms.', '<old> <new>', [
					'--dry-run'       => 'Only count what would change.',
					'--tables=<a,b>'  => 'Only these tables (with or without the prefix).',
					'--yes'           => 'Do not ask first.'
				]]
			]
		];
	}

	public function run(): void {
		$this->can('modify', 'tool/backup');
		$this->can('modify', 'setting/setting');

		$old = $this->arg(0, 'old');

		if (!array_key_exists(1, $this->args)) {
			throw new Error('Missing <new>. See: php fc help search-replace');
		}

		$new = $this->args[1];

		if ($old === $new) {
			throw new Error('<old> and <new> are the same.');
		}

		$dry = $this->flag('dry-run');

		if (!$dry) {
			$this->out()->confirm('Replace "' . $old . '" with "' . $new . '" in the whole database? Make a backup first (php fc db export).', $this->yes());
		}

		$db = $this->kernel()->db();

		// The forms the text can be saved in, each with its replacement
		$forms = [$old => $new];

		$escaped = htmlspecialchars($old, ENT_QUOTES, 'UTF-8');
		$forms[$escaped] = htmlspecialchars($new, ENT_QUOTES, 'UTF-8');

		foreach ([$old, $escaped] as $text) {
			$json = substr((string)json_encode($text), 1, -1);
			$forms[$json] = substr((string)json_encode($text === $old ? $new : htmlspecialchars($new, ENT_QUOTES, 'UTF-8')), 1, -1);
		}

		$only = [];

		if ($this->option('tables')) {
			foreach (explode(',', (string)$this->option('tables')) as $name) {
				$name = trim($name);
				$only[] = str_starts_with($name, DB_PREFIX) ? $name : DB_PREFIX . $name;
			}
		}

		$rows = [];
		$total = 0;

		$tables = $db->query("SELECT `TABLE_NAME` AS `table`, `COLUMN_NAME` AS `column` FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` LIKE '" . $db->escape(str_replace(['_', '%'], ['\_', '\%'], DB_PREFIX)) . "%' AND `DATA_TYPE` IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext') ORDER BY `TABLE_NAME`, `ORDINAL_POSITION`")->rows;

		foreach ($tables as $item) {
			if ($only && !in_array($item['table'], $only, true)) {
				continue;
			}

			$table = '`' . str_replace('`', '``', $item['table']) . '`';
			$column = '`' . str_replace('`', '``', $item['column']) . '`';

			$changed = 0;

			foreach ($forms as $from => $to) {
				$like = "BINARY " . $column . " LIKE BINARY '%" . $db->escape(str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string)$from)) . "%'";

				if ($dry) {
					$changed += (int)$db->query("SELECT COUNT(*) AS `total` FROM " . $table . " WHERE " . $like)->row['total'];
				} else {
					$db->query("UPDATE " . $table . " SET " . $column . " = REPLACE(" . $column . ", '" . $db->escape((string)$from) . "', '" . $db->escape((string)$to) . "') WHERE " . $like);

					$changed += $db->countAffected();
				}
			}

			if ($changed) {
				$rows[] = ['table' => $item['table'], 'column' => $item['column'], 'rows' => $changed];
				$total += $changed;
			}
		}

		$this->out()->rows($rows, $this->fields(['table', 'column', 'rows']));

		if ($dry) {
			$this->out()->success($total . ' values would change. Nothing was changed (--dry-run).');
		} else {
			$this->kernel()->controller('common/developer.cache');

			$this->out()->success($total . ' values changed.');
		}
	}
}
