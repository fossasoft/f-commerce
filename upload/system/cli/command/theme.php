<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Library\ThemeBuilder as Builder;
/**
 * Class Theme
 *
 * php fc theme export | import | presets | reset
 *
 * The settings of Design > Theme Builder as a JSON file, to copy a look from one shop to another.
 *
 * @package Fcommerce\System\Cli\Command
 */
class Theme extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		$store = ['--store=<id>' => 'The store, 0 (the default) for the main shop.'];

		return [
			'summary'  => 'Theme Builder settings: export, import, presets.',
			'commands' => [
				'export'  => ['Write the Theme Builder settings as JSON.', '[<file>]', $store],
				'import'  => ['Load Theme Builder settings from a JSON file made by export, or a preset name.', '<file|preset>', $store],
				'presets' => ['List the built-in presets.'],
				'reset'   => ['Go back to the default look.', '', $store + ['--yes' => 'Do not ask first.']]
			]
		];
	}

	public function export(): void {
		$this->kernel();

		$setting = $this->kernel()->model('setting/setting')->getSetting('theme_builder', (int)$this->option('store', 0));

		$json = (string)json_encode(Builder::clean($setting['theme_builder_data'] ?? null), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		if (!isset($this->args[0]) || $this->args[0] === '-') {
			$this->out()->line($json);

			return;
		}

		$file = $this->app->path($this->args[0]);

		if (file_put_contents($file, $json . "\n") === false) {
			throw new Error('Could not write ' . $file . '.');
		}

		$this->out()->success('Theme Builder settings written to ' . $file . '.');
	}

	public function import(): void {
		$source = $this->arg(0, 'file|preset');

		$this->kernel();

		$presets = Builder::presets();

		if (isset($presets[$source]) && !is_file($this->app->path($source))) {
			$theme = ['preset' => $source] + $presets[$source] + Builder::defaults();
		} else {
			$theme = json_decode($this->readFile($source), true);

			if (!is_array($theme)) {
				throw new Error($source . ' is not a JSON file of Theme Builder settings, nor a preset. See: php fc theme presets');
			}
		}

		$this->save($theme);

		$this->out()->success('Theme Builder settings loaded from ' . $source . '.');
	}

	public function presets(): void {
		$this->kernel();

		$rows = [];

		foreach (Builder::presets() as $name => $preset) {
			$rows[] = ['preset' => $name, 'primary' => $preset['light']['primary'] ?? '', 'font' => $preset['font'] ?? '', 'radius' => $preset['radius'] ?? ''];
		}

		$this->out()->rows($rows, $this->fields(['preset', 'primary', 'font', 'radius']));
	}

	public function reset(): void {
		$this->out()->confirm('Go back to the default look?', $this->yes());

		$this->kernel();

		$this->save(Builder::defaults());

		$this->out()->success('Theme Builder settings reset.');
	}

	/**
	 * @param array<string, mixed> $theme
	 */
	private function save(array $theme): void {
		$this->kernel()->controller('design/theme_builder.save', ['store_id' => (int)$this->option('store', 0)], ['theme' => (string)json_encode($theme)]);
	}
}
