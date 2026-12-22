<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class Extension
 *
 * php fc extension list | install | uninstall | enable | disable
 *
 * Extensions are the payment, shipping, total, module, captcha, theme... parts in Extensions > Extensions.
 * They come in packages (php fc package), and one package can hold many extensions.
 *
 * @package Fcommerce\System\Cli\Command
 */
class Extension extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Payment, shipping, totals, modules, themes and other extensions.',
			'commands' => [
				'list'      => ['List the extensions, whether they are installed and on.', '', ['--type=<type>' => 'Only one type: ' . implode(', ', self::types()) . '.', '--installed' => 'Only installed extensions.']],
				'install'   => ['Install an extension, like the green + button in Extensions > Extensions.', '<type> <code>'],
				'uninstall' => ['Uninstall an extension. Its settings are deleted.', '<type> <code>', ['--yes' => 'Do not ask first.']],
				'enable'    => ['Turn an installed extension on (its "status" setting). A theme becomes the look of the store.', '<type> <code>', ['--store=<id>' => 'For a theme: the store, 0 (the default) for the main shop.']],
				'disable'   => ['Turn an installed extension off.', '<type> <code>']
			]
		];
	}

	/**
	 * Types of extension: the pages in admin/controller/extension
	 *
	 * @return array<int, string>
	 */
	private static function types(): array {
		$types = [];

		foreach (glob(dirname(__DIR__, 3) . '/admin/controller/extension/*.php') ?: [] as $file) {
			$types[] = basename($file, '.php');
		}

		// The admin folder may have been renamed: the usual types
		return $types ?: ['analytics', 'captcha', 'currency', 'dashboard', 'feed', 'fraud', 'language', 'module', 'other', 'payment', 'report', 'shipping', 'theme', 'total'];
	}

	public function list(): void {
		$kernel = $this->kernel();
		$config = $kernel->config();

		$installed = [];

		foreach ($kernel->db()->query("SELECT `extension`, `type`, `code` FROM `" . DB_PREFIX . "extension`")->rows as $extension) {
			$installed[$extension['type'] . '/' . $extension['code']] = $extension['extension'];
		}

		$types = [];

		foreach (glob(DIR_APPLICATION . 'controller/extension/*.php') ?: [] as $file) {
			$types[] = basename($file, '.php');
		}

		if ($this->option('type')) {
			if (!in_array($this->option('type'), $types, true)) {
				throw new Error('Unknown type. Types: ' . implode(', ', $types) . '.');
			}

			$types = [(string)$this->option('type')];
		}

		$rows = [];

		foreach ($types as $type) {
			foreach (glob(DIR_EXTENSION . '*/admin/controller/' . $type . '/*.php') ?: [] as $file) {
				$code = basename($file, '.php');
				$extension = basename(dirname($file, 4));
				$is = isset($installed[$type . '/' . $code]);

				if ($this->flag('installed') && !$is) {
					continue;
				}

				$rows[] = [
					'type'      => $type,
					'code'      => $code,
					'package'   => $extension,
					'installed' => $is ? 'yes' : 'no',
					'status'    => $is ? ($type == 'module' ? '-' : ($config->get($type . '_' . $code . '_status') ? 'on' : 'off')) : ''
				];
			}
		}

		$this->out()->rows($rows, $this->fields(['type', 'code', 'package', 'installed', 'status']));
	}

	public function install(): void {
		[$type, $code, $extension] = $this->find();

		$this->kernel()->controller('extension/' . $type . '.install', ['extension' => $extension, 'code' => $code]);

		$this->out()->success($type . ' ' . $code . ' installed.' . match ($type) {
			'module' => ' Set it up in Extensions > Extensions > Modules.',
			'language' => ' Choose it for the shop or the admin in System > Settings.',
			default => ' Turn it on with: php fc extension enable ' . $type . ' ' . $code
		});
	}

	public function uninstall(): void {
		[$type, $code, $extension] = $this->find();

		$this->out()->confirm('Uninstall ' . $type . ' ' . $code . '? Its settings are deleted.', $this->yes());

		$this->kernel()->controller('extension/' . $type . '.uninstall', ['extension' => $extension, 'code' => $code]);

		$this->out()->success($type . ' ' . $code . ' uninstalled.');
	}

	public function enable(): void {
		$this->status(true);
	}

	public function disable(): void {
		$this->status(false);
	}

	private function status(bool $status): void {
		[$type, $code] = $this->find();

		if ($type == 'module') {
			throw new Error('Modules are turned on and off per module in Extensions > Extensions > Modules.');
		}

		if (!$this->kernel()->model('setting/extension')->getExtensionByCode($type, $code)) {
			throw new Error($type . ' ' . $code . ' is not installed. Install it first: php fc extension install ' . $type . ' ' . $code);
		}

		// A store has one theme, so there is nothing to turn off: another one takes its place
		if ($type == 'theme') {
			if (!$status) {
				throw new Error('A store always has a theme. Turn on the one you want instead: php fc extension enable theme basic');
			}

			$store_id = (int)$this->option('store', 0);

			if ($store_id && !$this->kernel()->model('setting/store')->getStore($store_id)) {
				throw new Error('There is no store ' . $store_id . '.');
			}

			$this->kernel()->model('design/theme_installer')->setTheme($store_id, $code);

			$this->out()->success('The store now uses the theme ' . $code . '.');

			return;
		}

		Setting::put($this->kernel(), $type . '_' . $code, $type . '_' . $code . '_status', $status ? '1' : '0');

		$this->out()->success($type . ' ' . $code . ' is ' . ($status ? 'on' : 'off') . '.');
	}

	/**
	 * The type, code and package folder of the extension named on the command line
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	private function find(): array {
		$this->kernel();

		$type = $this->arg(0, 'type');
		$code = $this->arg(1, 'code');

		if (!preg_match('/^[a-z0-9_]+$/D', $type) || !is_file(DIR_APPLICATION . 'controller/extension/' . $type . '.php')) {
			throw new Error('Unknown type ' . $type . '. See: php fc extension list');
		}

		if (!preg_match('/^[a-z0-9_]+$/D', $code)) {
			throw new Error('Unknown extension ' . $code . '.');
		}

		$files = glob(DIR_EXTENSION . '*/admin/controller/' . $type . '/' . $code . '.php') ?: [];

		if (!$files) {
			throw new Error('There is no ' . $type . ' extension ' . $code . '. See: php fc extension list --type=' . $type);
		}

		$installed = $this->kernel()->model('setting/extension')->getExtensionByCode($type, $code);

		return [$type, $code, $installed ? $installed['extension'] : basename(dirname($files[0], 4))];
	}
}
