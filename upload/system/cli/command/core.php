<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Cli\Kernel;
use Fcommerce\System\Cli\Output;
/**
 * Class Core
 *
 * php fc core version | check-update | update | update-db | verify-checksums
 *
 * @package Fcommerce\System\Cli\Command
 */
class Core extends \Fcommerce\System\Cli\Command {
	private const STEPS = ['download', 'extract', 'backup', 'install', 'migrate'];

	public static function describe(): array {
		return [
			'summary'  => 'Version, updates and a check of the core files.',
			'commands' => [
				'version'          => ['Show the f-commerce version.', '', ['--extra' => 'Also PHP, database and folders.']],
				'check-update'     => ['Look for a newer release on GitHub.', '', ['--force' => 'Do not use the answer saved in the last 12 hours.']],
				'update'           => ['Update the core to the latest release, the same way as System > Maintenance > Updates.', '[--yes]', ['--yes' => 'Do not ask first.']],
				'update-db'        => ['Make the database changes and run the upgrade scripts after files were copied by hand.'],
				'verify-checksums' => ['Compare the core files with the release they came from: changed, missing and unknown PHP files.', '', ['--all' => 'List unknown files of every type, not only PHP.']],
				'update-step'      => ['(used by update) Run one update step.', '<download|extract|backup|install|migrate>']
			]
		];
	}

	public function version(): void {
		if (!$this->flag('extra')) {
			$this->out()->line(Kernel::version($this->app->root()));

			return;
		}

		$kernel = $this->kernel();

		$this->out()->item([
			'f-commerce' => VERSION,
			'php'        => PHP_VERSION,
			'database'   => (string)($kernel->db()->query("SELECT VERSION() AS `version`")->row['version'] ?? ''),
			'shop'       => HTTP_CATALOG,
			'admin'      => HTTP_SERVER,
			'folder'     => DIR_FCOMMERCE,
			'storage'    => DIR_STORAGE,
			'prefix'     => DB_PREFIX
		], $this->fields());
	}

	public function checkUpdate(): int {
		$json = $this->kernel()->controller('tool/update.check', $this->flag('force') ? ['force' => 1] : []);

		if ($this->out()->format == 'json') {
			$this->out()->item(['current' => VERSION, 'latest' => Output::plain($json['version'] ?? ''), 'update' => !empty($json['update']), 'url' => $json['url'] ?? '', 'size' => $json['size'] ?? '', 'verified' => !empty($json['verified'])]);
		} else {
			$this->out()->line(Output::plain($json['text'] ?? ''));

			if (!empty($json['update']) && !empty($json['url'])) {
				$this->out()->info('Release notes: ' . $json['url']);
			}

			if (!empty($json['extensions_text'])) {
				$this->out()->warning(Output::plain($json['extensions_text']));
			}
		}

		// Exit code 0 when up to date, 2 when an update is out, for scripts
		return !empty($json['update']) ? 2 : 0;
	}

	public function update(): int {
		$json = $this->kernel()->controller('tool/update.check', ['force' => 1]);

		if (empty($json['update'])) {
			$this->out()->success(Output::plain($json['text'] ?? 'f-commerce is up to date.'));

			return 0;
		}

		if (!empty($json['extensions_text'])) {
			$this->out()->warning(Output::plain($json['extensions_text']));
		}

		$this->out()->confirm('Update f-commerce from ' . VERSION . ' to ' . Output::plain($json['version']) . '? Files are backed up first.', $this->yes());

		// Each step runs in its own PHP process: after the files are copied, the last step must run the new code
		foreach (self::STEPS as $step) {
			$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->app->root() . 'fc') . ' core update-step ' . $step . ' --path=' . escapeshellarg(rtrim($this->app->root(), '/'));

			foreach (['admin', 'user', 'lang', 'debug'] as $name) {
				if (isset($this->option[$name])) {
					$command .= ' --' . $name . ($this->option[$name] === true ? '' : '=' . escapeshellarg((string)$this->option[$name]));
				}
			}

			passthru($command, $code);

			if ($code !== 0) {
				throw new Error('The update stopped at the ' . $step . ' step.' . (in_array($step, ['install', 'migrate'], true) ? ' Restore the backup from System > Maintenance > Updates, or run: php fc core update-step ' . $step : ' Nothing was changed.'));
			}
		}

		return 0;
	}

	public function updateStep(): void {
		$step = $this->arg(0, 'step');

		if (!in_array($step, self::STEPS, true)) {
			throw new Error('Unknown step ' . $step . '.');
		}

		$json = $this->kernel()->controller('tool/update.step', [], ['step' => $step]);

		if (!empty($json['warning'])) {
			$this->out()->warning(Output::plain($json['warning']) . (!empty($json['files']) ? ' ' . Output::plain(implode(', ', (array)$json['files'])) : ''));
		}

		$this->out()->info(ucfirst($step) . ': ' . Output::plain($json['text'] ?? ''));

		if (!empty($json['success'])) {
			$this->out()->success(Output::plain($json['success']));
		}
	}

	public function updateDb(): void {
		$json = $this->kernel()->controller('tool/update.database');

		$this->out()->success(Output::plain($json['success'] ?? ''));
	}

	public function verifyChecksums(): int {
		$kernel = $this->kernel();

		$file = DIR_SYSTEM . 'manifest.json';

		$manifest = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

		if (!is_array($manifest) || empty($manifest['files'])) {
			throw new Error('system/manifest.json is missing: it comes with every release zip, not with a copy of the code from git.');
		}

		$update = $kernel->model('tool/update');

		$rows = [];
		$known = [];

		// Files of other languages that earlier releases had, and that the shop still has unchanged
		foreach ($manifest['removed'] ?? [] as $path => $hashes) {
			$target = $update->target((string)$path);

			if ($target !== null && \Fcommerce\Admin\Model\Tool\Update::languageFile((string)$path) && is_file($target) && in_array(hash_file('sha256', $target), (array)$hashes, true)) {
				$known[$target] = true;
			}
		}

		foreach ($manifest['files'] as $path => $hash) {
			$target = $update->target($path);

			if ($target === null) {
				continue;
			}

			$known[$target] = true;

			if (!is_file($target)) {
				$rows[] = ['file' => $path, 'status' => 'missing'];
			} elseif (!hash_equals((string)$hash, (string)hash_file('sha256', $target))) {
				$rows[] = ['file' => $path, 'status' => 'changed'];
			}
		}

		// Files that are not part of the release, in the folders the release owns. A PHP file there that nobody
		// put there on purpose is worth a look: it is how break-ins usually stay.
		$folders = [DIR_APPLICATION, DIR_CATALOG, DIR_SYSTEM, DIR_EXTENSION . 'fcommerce/'];
		$skip = [DIR_STORAGE, DIR_SYSTEM . 'storage/'];

		foreach ($folders as $folder) {
			if (!is_dir($folder)) {
				continue;
			}

			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));

			foreach ($iterator as $item) {
				$path = str_replace('\\', '/', $item->getPathname());

				if (!$item->isFile() || isset($known[$path]) || $path == DIR_APPLICATION . 'config.php') {
					continue;
				}

				foreach ($skip as $prefix) {
					if (str_starts_with($path, $prefix)) {
						continue 2;
					}
				}

				if ($this->flag('all') || preg_match('/\.(php|phtml|phar|php\d)$/i', $path)) {
					$rows[] = ['file' => substr($path, strlen(DIR_FCOMMERCE)), 'status' => 'unknown'];
				}
			}
		}

		foreach (glob(DIR_FCOMMERCE . '*.php') ?: [] as $path) {
			if (!isset($known[$path]) && basename($path) != 'config.php') {
				$rows[] = ['file' => basename($path), 'status' => 'unknown'];
			}
		}

		if (!$rows) {
			$this->out()->success('Every core file matches f-commerce ' . ($manifest['version'] ?? VERSION) . '.');

			return 0;
		}

		$this->out()->rows($rows, $this->fields(['file', 'status']));
		$this->out()->warning(count($rows) . ' files differ from f-commerce ' . ($manifest['version'] ?? VERSION) . '.');

		return 1;
	}
}
