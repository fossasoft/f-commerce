<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Cli\Output;
/**
 * Class Package
 *
 * php fc package list | add | install | uninstall | delete | check | update | source
 *
 * Packages are the .fcmod.zip files of Extensions > Installer. There is no marketplace: packages are added by hand,
 * and each can update itself from its own source (GitHub releases or a JSON file).
 *
 * @package Fcommerce\System\Cli\Command
 */
class Package extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Extension packages (.fcmod.zip): add, install, update, remove.',
			'commands' => [
				'list'      => ['List the packages that were added.'],
				'add'       => ['Add a package file. A newer version of an installed package updates it.', '<file.fcmod.zip>', ['--install' => 'Install it right away.']],
				'github'    => ['Install a published GitHub extension package.', '<github-url>', ['--manual-updates' => 'Keep updates manual.']],
				'auto-update' => ['Apply verified updates for installed packages with GitHub automatic updates enabled.'],
				'install'   => ['Copy a package\'s files into place and add its modifications.', '<package>'],
				'uninstall' => ['Remove a package\'s files. The package stays in the list.', '<package>', ['--yes' => 'Do not ask first.']],
				'delete'    => ['Remove an uninstalled package from the list and delete its file.', '<package>', ['--yes' => 'Do not ask first.']],
				'check'     => ['Look for a newer version at the package\'s update source.', '[<package>]'],
				'update'    => ['Update a package from its update source. The files are backed up first.', '<package>', ['--yes' => 'Do not ask first.']],
				'source'    => ['Set where a package looks for updates: github:owner/repo, or the https address of a JSON file. Empty to remove.', '<package> <source>']
			]
		];
	}

	public function list(): void {
		$rows = [];

		foreach ($this->kernel()->model('setting/extension')->getInstalls(['start' => 0, 'limit' => 10000]) as $install) {
			$found = $install['code'] == 'fcommerce' ? ['min' => '', 'tested' => ''] : $this->kernel()->model('plugin/update')->compatibility((string)$install['code']);

			$rows[] = [
				'id'        => $install['extension_install_id'],
				'code'      => $install['code'],
				'name'      => Output::plain($install['name']),
				'version'   => Output::plain($install['version']),
				'installed' => $install['status'] ? 'yes' : 'no',
				'needs'     => $found['min'],
				'tested'    => $found['tested'],
				'source'    => Output::plain($install['source'] ?? ''),
				'author'    => Output::plain($install['author'])
			];
		}

		$this->out()->rows($rows, $this->fields(['id', 'code', 'name', 'version', 'installed', 'needs', 'tested', 'source']));
	}

	public function add(): void {
		$path = $this->arg(0, 'file.fcmod.zip');

		if (!str_ends_with($path, '.fcmod.zip')) {
			throw new Error('A package file ends in .fcmod.zip.');
		}

		$json = $this->kernel()->controller('plugin/installer.upload', [], [], ['file' => $this->upload($path)]);

		$this->out()->success(Output::plain($json['success'] ?? 'Added.'));

		if ($this->flag('install')) {
			$code = basename($path, '.fcmod.zip');
			$install = $this->kernel()->model('setting/extension')->getInstallByCode($code);

			if ($install && !$install['status']) {
				$this->args = [$code];

				$this->install();
			}
		}
	}

	public function github(): void {
		$kernel = $this->kernel();
		$json = $kernel->follow('plugin/installer.github', [], [
			'github_url'  => $this->arg(0, 'github-url'),
			'auto_update' => $this->flag('manual-updates') ? '0' : '1'
		], function (string $text): void {
			$this->out()->progress($text);
		});

		$this->out()->success(Output::plain($json['success'] ?? 'Installed.'));
	}

	public function autoUpdate(): int {
		$this->can('modify', 'plugin/installer');

		$kernel = $this->kernel();
		$failed = false;
		$refresh = false;

		foreach ($kernel->model('plugin/update')->getAutoUpdates() as $install) {
			try {
				$result = $kernel->controller('plugin/installer.update', [], [
					'extension_install_id' => (int)$install['extension_install_id'],
					'automatic'            => '1'
				]);

				if (!empty($result['updated'])) {
					$this->out()->success($install['code'] . ': ' . Output::plain($result['success']));
					$refresh = $refresh || !empty($result['refresh']);
				}
			} catch (Error $error) {
				$this->out()->warning($install['code'] . ': ' . $error->getMessage());
				$failed = true;
			}
		}

		if ($refresh) {
			$kernel->controller('plugin/modification.refresh');
		}

		return $failed ? 1 : 0;
	}

	public function install(): void {
		$install = $this->find($this->arg(0, 'package'));

		if ($install['status']) {
			throw new Error($install['code'] . ' is already installed.');
		}

		$kernel = $this->kernel();

		$json = $kernel->follow('plugin/installer.install', ['extension_install_id' => (int)$install['extension_install_id']], [], function(string $text): void {
			$this->out()->progress($text);
		});

		// Modifications of the package take effect after a refresh, like the button in Extensions > Modifications
		$kernel->controller('plugin/modification.refresh');

		$this->out()->success(Output::plain($json['success'] ?? 'Installed.') . ' Install its extensions with: php fc extension list --type=<type>');
	}

	public function uninstall(): void {
		$install = $this->find($this->arg(0, 'package'));

		if (!$install['status']) {
			throw new Error($install['code'] . ' is not installed.');
		}

		$this->out()->confirm('Remove the files of ' . $install['code'] . '? Uninstall its extensions first.', $this->yes());

		$kernel = $this->kernel();

		$json = $kernel->follow('plugin/installer.uninstall', ['extension_install_id' => (int)$install['extension_install_id']], [], function(string $text): void {
			$this->out()->progress($text);
		});

		$kernel->controller('plugin/modification.refresh');

		$this->out()->success(Output::plain($json['success'] ?? 'Uninstalled.'));
	}

	public function delete(): void {
		$install = $this->find($this->arg(0, 'package'));

		$this->out()->confirm('Delete the package ' . $install['code'] . '?', $this->yes());

		$json = $this->kernel()->controller('plugin/installer.delete', ['extension_install_id' => (int)$install['extension_install_id']]);

		$this->out()->success(Output::plain($json['success'] ?? 'Deleted.'));
	}

	public function check(): int {
		$installs = isset($this->args[0]) ? [$this->find($this->args[0])] : $this->kernel()->model('setting/extension')->getInstalls(['start' => 0, 'limit' => 10000]);

		$rows = [];
		$updates = 0;

		foreach ($installs as $install) {
			try {
				$json = $this->kernel()->controller('plugin/installer.check', ['extension_install_id' => (int)$install['extension_install_id']]);

				$update = !empty($json['version']);

				$rows[] = ['code' => $install['code'], 'version' => Output::plain($install['version']), 'latest' => $update ? Output::plain($json['version']) : Output::plain($install['version']), 'update' => $update ? 'yes' : 'no', 'note' => !empty($json['needs']) ? Output::plain($json['text']) : ($update && empty($json['verified']) ? 'no checksum' : '')];

				$updates += (int)$update;
			} catch (Error $e) {
				$rows[] = ['code' => $install['code'], 'version' => Output::plain($install['version']), 'latest' => '', 'update' => '', 'note' => $e->getMessage()];
			}
		}

		$this->out()->rows($rows, $this->fields(['code', 'version', 'latest', 'update', 'note']));

		// Exit code 2 when an update is out, for scripts
		return $updates ? 2 : 0;
	}

	public function update(): void {
		$install = $this->find($this->arg(0, 'package'));

		$check = $this->kernel()->controller('plugin/installer.check', ['extension_install_id' => (int)$install['extension_install_id']]);

		if (!empty($check['needs'])) {
			throw new Error(Output::plain($check['text']));
		}

		if (empty($check['version'])) {
			$this->out()->success(Output::plain($check['text'] ?? 'No newer version.'));

			return;
		}

		if (empty($check['verified'])) {
			$this->out()->warning('This release has no SHA-256 checksum, so the download cannot be checked.');
		}

		$this->out()->confirm('Update ' . $install['code'] . ' from ' . Output::plain($install['version']) . ' to ' . Output::plain($check['version']) . '?', $this->yes());

		$json = $this->kernel()->controller('plugin/installer.update', [], ['extension_install_id' => (int)$install['extension_install_id']]);

		$this->out()->success(Output::plain($json['success'] ?? 'Updated.'));
	}

	public function source(): void {
		$install = $this->find($this->arg(0, 'package'));

		$json = $this->kernel()->controller('plugin/installer.source', [], ['extension_install_id' => (int)$install['extension_install_id'], 'source' => (string)($this->args[1] ?? '')]);

		$this->out()->success(Output::plain($json['success'] ?? 'Saved.'));
	}

	/**
	 * A package by id or code
	 *
	 * @return array<string, mixed>
	 */
	private function find(string $who): array {
		$model = $this->kernel()->model('setting/extension');

		$install = ctype_digit($who) ? $model->getInstall((int)$who) : [];

		if (!$install) {
			$install = $model->getInstallByCode($who);
		}

		if (!$install) {
			throw new Error('There is no package ' . $who . '. See: php fc package list');
		}

		return $install;
	}
}
