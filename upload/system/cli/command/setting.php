<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Cli\Kernel;
/**
 * Class Setting
 *
 * php fc setting list | get <key> | set <key> <value> | delete <key>
 *
 * Values are saved the way the admin's forms save them (text is HTML-escaped), and shown as plain text.
 *
 * @package Fcommerce\System\Cli\Command
 */
class Setting extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		$store = ['--store=<id>' => 'The store, 0 (the default) for the main shop.'];

		return [
			'summary'  => 'Read and change settings.',
			'commands' => [
				'list'   => ['List settings.', '[<search>]', $store + ['--code=<code>' => 'Only this group, such as config or payment_cod.', '--raw' => 'Show values as they are saved.']],
				'get'    => ['Show one setting.', '<key>', $store + ['--raw' => 'The value as it is saved.']],
				'set'    => ['Change a setting, or add it.', '<key> <value>', $store + ['--json' => 'The value is JSON (a list or object).', '--code=<code>' => 'The group, for a new setting that does not start with config_.']],
				'delete' => ['Delete a setting.', '<key>', $store + ['--yes' => 'Do not ask first.']]
			]
		];
	}

	public function list(): void {
		$this->can('access', 'setting/setting');

		$db = $this->kernel()->db();

		$where = ["`store_id` = '" . (int)$this->option('store', 0) . "'"];

		if (isset($this->args[0])) {
			$where[] = "`key` LIKE '%" . $db->escape(str_replace(['\\', '_', '%'], ['\\\\', '\_', '\%'], $this->args[0])) . "%'";
		}

		if ($this->option('code')) {
			$where[] = "`code` = '" . $db->escape((string)$this->option('code')) . "'";
		}

		$rows = [];

		foreach ($db->query("SELECT `code`, `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE " . implode(" AND ", $where) . " ORDER BY `code`, `key`")->rows as $row) {
			$rows[] = ['key' => $row['key'], 'value' => $this->show($row), 'code' => $row['code']];
		}

		$this->out()->rows($rows, $this->fields(['key', 'value', 'code']));
	}

	public function get(): int {
		$this->can('access', 'setting/setting');

		$key = $this->arg(0, 'key');

		$row = $this->kernel()->db()->query("SELECT `code`, `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$this->option('store', 0) . "' AND `key` = '" . $this->kernel()->db()->escape($key) . "'")->row;

		if (!$row) {
			throw new Error('There is no setting ' . $key . '.');
		}

		$value = $this->show($row);

		if ($this->out()->format == 'json') {
			$this->out()->line((string)json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		} else {
			$this->out()->line(is_array($value) ? (string)json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string)$value);
		}

		return 0;
	}

	public function set(): void {
		$this->can('modify', 'setting/setting');

		$key = $this->arg(0, 'key');

		if (!array_key_exists(1, $this->args)) {
			throw new Error('Missing <value>. See: php fc help setting set');
		}

		$value = $this->args[1];

		if ($this->flag('json')) {
			$value = json_decode($value, true);

			if (!is_array($value)) {
				throw new Error('The value is not a JSON list or object.');
			}
		}

		if (!preg_match('/^[a-z0-9_]{1,128}$/D', $key)) {
			throw new Error('A setting key uses small letters, numbers and _.');
		}

		$code = self::put($this->kernel(), (string)$this->option('code', ''), $key, $value, (int)$this->option('store', 0), true);

		$this->out()->success($key . ' (' . $code . ') saved.');
	}

	public function delete(): void {
		$this->can('modify', 'setting/setting');

		$key = $this->arg(0, 'key');
		$db = $this->kernel()->db();

		$this->out()->confirm('Delete the setting ' . $key . '?', $this->yes());

		$db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$this->option('store', 0) . "' AND `key` = '" . $db->escape($key) . "'");

		if (!$db->countAffected()) {
			throw new Error('There is no setting ' . $key . '.');
		}

		$this->out()->success($key . ' deleted.');
	}

	/**
	 * Save a setting: change it if it exists, else add it. Text is escaped like the admin's forms do it.
	 *
	 * @return string the group (code) it is saved in
	 */
	public static function put(Kernel $kernel, string $code, string $key, mixed $value, int $store_id = 0, bool $add = true): string {
		$db = $kernel->db();

		$value = $kernel->registry->get('request')->clean($value);

		$row = $db->query("SELECT `setting_id`, `code` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `key` = '" . $db->escape($key) . "'")->row;

		$text = is_array($value) ? (string)json_encode($value) : (string)$value;

		if ($row) {
			$db->query("UPDATE `" . DB_PREFIX . "setting` SET `value` = '" . $db->escape($text) . "', `serialized` = '" . (int)is_array($value) . "' WHERE `setting_id` = '" . (int)$row['setting_id'] . "'");

			return $row['code'];
		}

		if (!$add) {
			throw new Error('There is no setting ' . $key . '.');
		}

		if ($code === '') {
			if (str_starts_with($key, 'config_')) {
				$code = 'config';
			} else {
				throw new Error('A new setting needs its group: --code=<code>, such as payment_cod for payment_cod_status.');
			}
		}

		$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = '" . $db->escape($code) . "', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape($text) . "', `serialized` = '" . (int)is_array($value) . "'");

		return $code;
	}

	/**
	 * A saved value for showing: plain text, lists decoded
	 *
	 * @param array<string, mixed> $row
	 */
	private function show(array $row): mixed {
		if ($row['serialized']) {
			$value = json_decode((string)$row['value'], true);

			if (!$this->flag('raw') && is_array($value)) {
				array_walk_recursive($value, function(&$item): void {
					if (is_string($item)) {
						$item = html_entity_decode($item, ENT_QUOTES, 'UTF-8');
					}
				});
			}

			return $value;
		}

		return $this->flag('raw') ? $row['value'] : html_entity_decode((string)$row['value'], ENT_QUOTES, 'UTF-8');
	}
}
