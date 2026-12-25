<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class Feature
 *
 * php fc feature list | on | off | reset
 *
 * The switches of System > Features, for the whole shop or for one store.
 *
 * @package Fcommerce\System\Cli\Command
 */
class Feature extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		$store = ['--store=<id>' => 'Only for this store. Without it: the main store, and the stores that follow it.'];
		$place = ['--place=<place>' => 'Only in one place, such as "cart". The list shows the places of each feature.'];

		return [
			'summary'  => 'Switch features of the shop on and off.',
			'commands' => [
				'list'  => ['List the features, whether they are on, and the places where they are off.', '', ['--group=<group>' => 'Only one group: eu, product, order, customer, page, seo, system or extension.', '--off' => 'Only those that are off.'] + $store],
				'on'    => ['Switch features on.', '<code>...', $store + $place],
				'off'   => ['Switch features off. Nothing that was saved is deleted.', '<code>...', $store + $place],
				'reset' => ['Let a store do what the main store does.', '<code>...', ['--store=<id>' => 'The store.']]
			]
		];
	}

	public function list(): void {
		$rows = [];

		foreach ($this->features()->all($this->store()) as $code => $feature) {
			$on = $feature['on'] && !$feature['missing'];

			if (($this->flag('off') && $on) || ($this->option('group') && $feature['group'] != $this->option('group'))) {
				continue;
			}

			$rows[] = [
				'code'   => $code,
				'group'  => $feature['group'],
				'status' => $on ? 'on' : 'off',
				'places' => implode(',', array_map(static fn (string $place): string => $place . (in_array($place, $feature['hide'], true) ? '=off' : ''), $feature['places'] ?? [])),
				'note'   => $feature['missing'] ? 'needs ' . implode(', ', $feature['missing']) : ($feature['empty'] && $on ? 'waits for its settings' : ($feature['own'] !== null ? 'own switch of the store' : '')),
				'name'   => $this->features()->texts($code)['name']
			];
		}

		$this->out()->rows($rows, $this->fields(['code', 'group', 'status', 'places', 'note', 'name']));
	}

	public function on(): void {
		$this->switch(true);
	}

	public function off(): void {
		$this->switch(false);
	}

	public function reset(): void {
		if (!$this->store()) {
			throw new Error('Name the store: --store=<id>. The main store has no other store to follow.');
		}

		$this->switch(null);
	}

	private function switch(?bool $on): void {
		$features = $this->features();
		$store_id = $this->store();
		$all = $features->all($store_id);
		$place = (string)$this->option('place', '');

		$this->arg(0, 'code');

		foreach ($this->args as $code) {
			if (!isset($all[$code])) {
				throw new Error('There is no feature "' . $code . '"' . ($store_id ? ' for a single store' : '') . '. See: php fc feature list');
			}

			if ($place !== '' && !in_array($place, $all[$code]['places'] ?? [], true)) {
				throw new Error('The feature "' . $code . '" has no place "' . $place . '".' . (empty($all[$code]['places']) ? '' : ' Its places: ' . implode(', ', $all[$code]['places']) . '.'));
			}
		}

		foreach ($this->args as $code) {
			if ($place !== '' && $on !== null) {
				$hide = array_diff($all[$code]['hide'], [$place]);

				$features->saveHidden($code, $on ? $hide : [...$hide, $place], $store_id);
			} else {
				$features->save($code, $on, $store_id);
			}

			$this->out()->success($code . ($place !== '' ? ' (' . $place . ')' : '') . ($on === null ? ' follows the main store again.' : ' is ' . ($on ? 'on' : 'off') . '.'));
		}

		$features->changed();
	}

	private function features(): \Fcommerce\System\Library\Feature {
		return $this->kernel()->feature();
	}

	private function store(): int {
		$store_id = (int)$this->option('store', 0);

		if ($store_id && !$this->kernel()->model('setting/store')->getStore($store_id)) {
			throw new Error('There is no store ' . $store_id . '.');
		}

		return $store_id;
	}
}
