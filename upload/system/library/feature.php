<?php
namespace Fcommerce\System\Library;
/**
 * Class Feature
 *
 * What the shop can do, and what of it is switched on. System > Features changes it, for the whole shop or for one store, and
 * the list is in system/config/feature.php.
 *
 * While a feature is off, its pages are not found, links to them are empty, its controllers give nothing and its places in the
 * admin are gone. What was saved stays, so it can come back as it was.
 *
 * @example
 *
 * if ($this->feature->on('unit_price', 'cart')) {
 *     ...
 * }
 */
class Feature {
	/**
	 * How the groups follow each other in System > Features
	 */
	public const GROUPS = ['eu', 'product', 'order', 'customer', 'page', 'seo', 'system', 'extension'];
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	private \Fcommerce\System\Engine\Registry $registry;
	/**
	 * @var array<string, array<string, mixed>> the list, by code
	 */
	private array $features = [];
	/**
	 * @var array<string, bool> what is on in this store. In the admin: what is on in at least one store.
	 */
	private array $on = [];
	/**
	 * @var array<string, string> controllers that are gone, with the feature they belong to
	 */
	private array $blocked = [];
	/**
	 * @var array<int, array<string, mixed>>|null what the stores have saved, only in the admin
	 */
	private ?array $saved = null;
	/**
	 * @var array<string, array<string, string>> language files with the names of the features
	 */
	private array $texts = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->features = require(DIR_SYSTEM . 'config/feature.php');

		$this->update();
	}

	/**
	 * Add the features of an extension
	 *
	 * @param array<int, string> $extensions codes of the installed extensions
	 *
	 * @return void
	 */
	public function extensions(array $extensions): void {
		$before = count($this->features);

		foreach (array_unique($extensions) as $extension) {
			$file = DIR_EXTENSION . $extension . '/system/config/feature.php';

			if (!preg_match('/^[a-z0-9_]+$/D', $extension) || !is_file($file)) {
				continue;
			}

			try {
				$features = (static fn (string $file): mixed => require($file))($file);
			} catch (\Throwable $e) {
				error_log('f-commerce: the features of ' . $extension . ' were left out: ' . $e->getMessage());

				continue;
			}

			foreach (is_array($features) ? $features : [] as $code => $feature) {
				// The code of the extension comes first, so two extensions never mean the same switch
				$code = str_starts_with((string)$code, $extension . '_') ? (string)$code : $extension . '_' . $code;

				if (is_array($feature) && preg_match('/^[a-z0-9_]{1,60}$/D', $code) && !isset($this->features[$code])) {
					$this->features[$code] = ['group' => 'extension', 'package' => $extension] + $feature;
				}
			}
		}

		if (count($this->features) != $before) {
			$this->update();
		}
	}

	/**
	 * What the list says about a feature
	 *
	 * @param string $code
	 *
	 * @return array<string, mixed> empty when there is none with this code
	 */
	public function get(string $code): array {
		return $this->features[$code] ?? [];
	}

	/**
	 * Whether a feature is on
	 *
	 * @param string $code
	 * @param string $place one of its places, such as "cart"
	 *
	 * @return bool
	 */
	public function on(string $code, string $place = ''): bool {
		if (!isset($this->features[$code])) {
			return true;
		}

		return $this->on[$code] && ($place === '' || !in_array($place, $this->hidden($code), true));
	}

	/**
	 * Whether a feature is on in one store, for code that runs outside of it, such as an email from the admin
	 *
	 * @param string $code
	 * @param int    $store_id
	 * @param string $place
	 *
	 * @return bool
	 */
	public function in(string $code, int $store_id, string $place = ''): bool {
		if (!isset($this->features[$code])) {
			return true;
		}

		$saved = $this->saved();

		if (!$this->state($code, $store_id, $saved)) {
			return false;
		}

		return $place === '' || !in_array($place, (array)($saved[$store_id]['feature_' . $code . '_hide'] ?? $saved[0]['feature_' . $code . '_hide'] ?? []), true);
	}

	/**
	 * The feature that is off and that a controller belongs to
	 *
	 * @param string $route such as "account/wishlist.add"
	 *
	 * @return string its code, or empty when the controller can be used
	 */
	public function blocks(string $route): string {
		if (!$this->blocked) {
			return '';
		}

		$pos = strrpos($route, '.');
		$controller = $pos === false ? $route : substr($route, 0, $pos);

		return $this->blocked[$controller] ?? $this->blocked[$controller . '.' . ($pos === false ? 'index' : substr($route, $pos + 1))] ?? '';
	}

	/**
	 * Keep one controller of a feature that is off, for this request: what somebody has already paid for stays within reach
	 *
	 * @param string $route as in the list, such as "account/download"
	 *
	 * @return void
	 */
	public function open(string $route): void {
		unset($this->blocked[$route]);
	}

	/**
	 * Take the links and buttons without an address out of a page: a theme from before version 3.2.0 does not know that a
	 * feature can be off
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	public function clean(string $html): string {
		if (!$this->blocked || !preg_match('/\b(?:href|formaction)=""/', $html)) {
			return $html;
		}

		return (string)(preg_replace([
			'~<li\b[^<>]*>\s*<a\b[^<>]*\shref=""[^<>]*>(?:(?!</a>).)*</a>\s*</li>~is',
			'~<a\b[^<>]*\shref=""[^<>]*>(?:(?!</a>).)*</a>~is',
			'~<button\b[^<>]*\sformaction=""[^<>]*>(?:(?!</button>).)*</button>~is'
		], '', $html) ?? $html);
	}

	/**
	 * CSS that hides what belongs to features that are off: elements with data-fc-feature="unit_price", or with several codes
	 * when all of them have to be off. The fields are still sent, so saving a form does not empty them.
	 *
	 * @return string empty when everything is on
	 */
	public function css(): string {
		$on = array_keys(array_filter($this->on));

		if (count($on) == count($this->on)) {
			return '';
		}

		return '[data-fc-feature]:not(' . implode(',', array_map(static fn (string $code): string => '[data-fc-feature~="' . $code . '"]', $on ?: ['-'])) . '){display:none!important}';
	}

	/**
	 * The list, for the admin
	 *
	 * @param int $store_id
	 *
	 * @return array<string, array<string, mixed>> with "on", "own" (null when a store follows the main store), "hide" (places
	 *                                             that are off), "missing" (features it needs that are off) and "empty" (the
	 *                                             setting that it waits for is empty)
	 */
	public function all(int $store_id = 0): array {
		$saved = $this->saved();
		$features = [];

		foreach ($this->features as $code => $feature) {
			if (isset($feature['extension']) && !$this->installed(...$feature['extension'])) {
				continue;
			}

			if ($store_id && !empty($feature['global'])) {
				continue;
			}

			$missing = array_values(array_filter($feature['needs'] ?? [], fn (string $need): bool => !$this->state($need, $store_id, $saved)));
			$ready = $feature['ready'] ?? '';

			$features[$code] = $feature + [
				'on'      => $this->switched($code, $store_id, $saved),
				'own'     => $store_id && isset($saved[$store_id]) ? $this->own($code, $store_id, $saved) : null,
				'hide'    => array_values(array_intersect($feature['places'] ?? [], (array)($saved[$store_id]['feature_' . $code . '_hide'] ?? $saved[0]['feature_' . $code . '_hide'] ?? []))),
				'missing' => $missing,
				'empty'   => $ready !== '' && empty($saved[$store_id][$ready]) && empty($saved[0][$ready])
			];
		}

		return $features;
	}

	/**
	 * Switch a feature
	 *
	 * @param string $code
	 * @param ?bool  $on       null: a store does what the main store does, also with the places
	 * @param int    $store_id
	 *
	 * @throws \InvalidArgumentException
	 *
	 * @return void
	 */
	public function save(string $code, ?bool $on, int $store_id = 0): void {
		$feature = $this->features[$code] ?? null;

		if (!$feature || ($store_id && !empty($feature['global']))) {
			throw new \InvalidArgumentException('There is no feature "' . $code . '"');
		}

		$setting = $feature['setting'] ?? [];

		if ($on === null) {
			if ($store_id) {
				$this->write('feature', 'feature_' . $code, null, $store_id);
				$this->write('feature', 'feature_' . $code . '_hide', null, $store_id);

				if ($setting) {
					$this->write($setting[0], $setting[1], null, $store_id);
				}
			}
		} elseif ($setting && (!$store_id || array_key_exists($setting[1], $this->saved()[$store_id] ?? []))) {
			// One switch, wherever somebody presses it
			$this->write($setting[0], $setting[1], (string)(int)$on, $store_id);
			$this->write('feature', 'feature_' . $code, null, $store_id);
		} else {
			$this->write('feature', 'feature_' . $code, (string)(int)$on, $store_id);
		}

		$this->saved = null;

		$this->update();
	}

	/**
	 * Say where a feature is not shown, and leave its switch alone: a store can have places of its own and still follow the
	 * switch of the main store
	 *
	 * @param string             $code
	 * @param array<int, string> $hide     places that are off
	 * @param int                $store_id
	 *
	 * @throws \InvalidArgumentException
	 *
	 * @return void
	 */
	public function saveHidden(string $code, array $hide, int $store_id = 0): void {
		$feature = $this->features[$code] ?? null;

		if (!$feature || ($store_id && !empty($feature['global']))) {
			throw new \InvalidArgumentException('There is no feature "' . $code . '"');
		}

		$hide = array_values(array_intersect($feature['places'] ?? [], $hide));

		$this->write('feature', 'feature_' . $code . '_hide', $hide || $store_id ? $hide : null, $store_id);

		$this->saved = null;

		$this->update();
	}

	/**
	 * What has to follow a switch, after one or more of them were saved
	 *
	 * @return void
	 */
	public function changed(): void {
		// Prices of campaigns come and go with them
		(new Campaign($this->registry))->refresh();

		$this->registry->get('cache')->delete('product');
	}

	/**
	 * Name and help of a feature, in the language of the admin
	 *
	 * @param string $code
	 *
	 * @return array<string, string> name and help, and the other texts of the file they come from
	 */
	public function texts(string $code): array {
		$package = $this->features[$code]['package'] ?? '';
		$route = $package ? 'extension/' . $package . '/feature' : 'setting/feature';

		$this->texts[$route] ??= $this->registry->get('load')->texts($route);

		// In the file of an extension the code goes without the name of the extension
		$short = $package && str_starts_with($code, $package . '_') ? substr($code, strlen($package) + 1) : $code;

		return [
			'name' => $this->texts[$route]['feature_' . $code] ?? $this->texts[$route]['feature_' . $short] ?? $code,
			'help' => $this->texts[$route]['help_' . $code] ?? $this->texts[$route]['help_' . $short] ?? ''
		] + $this->texts[$route];
	}

	/**
	 * Work out what is on
	 *
	 * @return void
	 */
	private function update(): void {
		$config = $this->registry->get('config');
		$catalog = $config->get('application') == 'Catalog';

		$this->on = [];
		$this->blocked = [];

		$saved = $catalog ? [] : $this->saved();

		foreach (array_keys($this->features) as $code) {
			if ($catalog) {
				$this->on[$code] = $this->running($code);
			} else {
				$this->on[$code] = (bool)array_filter(array_keys($saved), fn (int $store_id): bool => $this->state($code, $store_id, $saved));
			}
		}

		foreach ($this->features as $code => $feature) {
			if (!$this->on[$code]) {
				foreach ($feature[$catalog ? 'catalog' : 'admin'] ?? [] as $route) {
					$this->blocked[$route] ??= $code;
				}
			}

			// Code from before the features reads the setting itself
			if ($catalog) {
				if (isset($feature['setting'])) {
					$config->set($feature['setting'][1], (string)(int)$this->on[$code]);
				}

				if (!$this->on[$code]) {
					foreach ($feature['clear'] ?? [] as $key => $value) {
						$config->set($key, $value);
					}
				}
			}
		}
	}

	/**
	 * In the shop: from the settings that are loaded, those of the store over those of the main store
	 *
	 * @param string             $code
	 * @param array<int, string> $seen
	 *
	 * @return bool
	 */
	private function running(string $code, array $seen = []): bool {
		if (isset($this->on[$code])) {
			return $this->on[$code];
		}

		$feature = $this->features[$code] ?? null;

		if (!$feature || in_array($code, $seen, true)) {
			return true;
		}

		$config = $this->registry->get('config');

		if ($config->has('feature_' . $code)) {
			$on = (bool)$config->get('feature_' . $code);
		} elseif (isset($feature['setting'])) {
			$on = (bool)$config->get($feature['setting'][1]);
		} else {
			$on = (bool)($feature['default'] ?? true);
		}

		foreach ($feature['needs'] ?? [] as $need) {
			$on = $on && $this->running($need, [...$seen, $code]);
		}

		return $on;
	}

	/**
	 * In the admin: the same for any store
	 *
	 * @param string                           $code
	 * @param int                              $store_id
	 * @param array<int, array<string, mixed>> $saved
	 * @param array<int, string>               $seen
	 *
	 * @return bool
	 */
	private function state(string $code, int $store_id, array $saved, array $seen = []): bool {
		$feature = $this->features[$code] ?? null;

		if (!$feature || in_array($code, $seen, true)) {
			return true;
		}

		$on = $this->switched($code, $store_id, $saved);

		foreach ($feature['needs'] ?? [] as $need) {
			$on = $on && $this->state($need, $store_id, $saved, [...$seen, $code]);
		}

		return $on;
	}

	/**
	 * The switch by itself, without what the feature needs
	 *
	 * @param string                           $code
	 * @param int                              $store_id
	 * @param array<int, array<string, mixed>> $saved
	 *
	 * @return bool
	 */
	private function switched(string $code, int $store_id, array $saved): bool {
		$own = $store_id ? $this->own($code, $store_id, $saved) : null;

		if ($own !== null) {
			return $own;
		}

		return $this->own($code, 0, $saved) ?? (isset($this->features[$code]['setting']) ? false : (bool)($this->features[$code]['default'] ?? true));
	}

	/**
	 * What one store has saved about a switch
	 *
	 * @param string                           $code
	 * @param int                              $store_id
	 * @param array<int, array<string, mixed>> $saved
	 *
	 * @return ?bool null when it has not
	 */
	private function own(string $code, int $store_id, array $saved): ?bool {
		$value = $saved[$store_id]['feature_' . $code] ?? $saved[$store_id][$this->features[$code]['setting'][1] ?? ''] ?? null;

		return $value === null ? null : (bool)$value;
	}

	/**
	 * @param string $code
	 *
	 * @return array<int, string> places of a feature that are off here
	 */
	private function hidden(string $code): array {
		$config = $this->registry->get('config');

		return $config->has('feature_' . $code . '_hide') ? (array)$config->get('feature_' . $code . '_hide') : [];
	}

	/**
	 * What every store has saved about the features
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function saved(): array {
		if ($this->saved !== null) {
			return $this->saved;
		}

		$db = $this->registry->get('db');

		$this->saved = [0 => []];

		foreach ($db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows as $store) {
			$this->saved[(int)$store['store_id']] = [];
		}

		$keys = [];

		foreach ($this->features as $feature) {
			$keys[] = $feature['setting'][1] ?? '';
			$keys[] = $feature['ready'] ?? '';
		}

		$keys = array_map(static fn (string $key): string => "'" . $db->escape($key) . "'", array_unique(array_filter($keys)));

		foreach ($db->query("SELECT `store_id`, `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `code` = 'feature' OR `key` IN (" . implode(', ', $keys) . ")")->rows as $row) {
			if (isset($this->saved[(int)$row['store_id']])) {
				$this->saved[(int)$row['store_id']][$row['key']] = $row['serialized'] ? json_decode($row['value'], true) : $row['value'];
			}
		}

		return $this->saved;
	}

	/**
	 * @param string $type
	 * @param string $code
	 *
	 * @return bool
	 */
	private function installed(string $type, string $code): bool {
		$db = $this->registry->get('db');

		return (bool)$db->query("SELECT `extension_id` FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $db->escape($type) . "' AND `code` = '" . $db->escape($code) . "'")->num_rows;
	}

	/**
	 * Save one setting and leave the others of its group alone
	 *
	 * @param string                         $group
	 * @param string                         $key
	 * @param array<int, string>|string|null $value    null removes it
	 * @param int                            $store_id
	 *
	 * @return void
	 */
	private function write(string $group, string $key, array|string|null $value, int $store_id): void {
		$db = $this->registry->get('db');

		$db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `key` = '" . $db->escape($key) . "'");

		if ($value !== null) {
			$db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = '" . $db->escape($group) . "', `key` = '" . $db->escape($key) . "', `value` = '" . $db->escape(is_array($value) ? (string)json_encode($value) : $value) . "', `serialized` = '" . (int)is_array($value) . "'");
		}

		// The page that is being made now sees it too
		if (!$store_id) {
			$this->registry->get('config')->set($key, $value ?? '');
		}
	}
}
