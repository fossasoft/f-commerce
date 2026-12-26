<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\ProductChange;
use Fcommerce\System\Library\ProductImport;

/**
 * Class Undo
 *
 * Takes an import back, the last row first. What somebody changed since then stays the way it is now. Of the stock the difference is taken
 * back, so that what was sold since then stays sold. It never goes below 0: then somebody changed it by hand, and has to look at it.
 *
 * A new product is deleted, or switched off when somebody ordered or changed it. Brands, categories and pictures that the import added stay.
 *
 * What becomes of a row: undone, kept (all or a part of it was changed since) or off.
 *
 * @package Fcommerce\System\Library\Import
 */
class Undo {
	private object $db;
	private \Fcommerce\System\Engine\Registry $registry;
	private ProductImport $import;
	private ProductChange $change;
	private int $id;
	/**
	 * @var array<string, mixed>
	 */
	private array $position;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 * @param ProductImport                     $import
	 * @param array<string, mixed>              $batch
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry, ProductImport $import, array $batch) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->import = $import;
		$this->change = new ProductChange($registry);
		$this->id = $batch['product_batch_id'];
		$this->position = $batch['position'] + ['phase' => 'undo', 'last' => 0, 'part' => 0.0];

		$registry->get('load')->model('catalog/product');
	}

	/**
	 * Go on until it is late or done
	 *
	 * @return array<string, mixed> where it is
	 */
	public function go(float $until): array {
		$start = $end = microtime(true);
		$until = Runner::until($until, $this->position);

		ProductChange::$batch = $this->id;

		$this->change->hold(function () use ($until, &$end): void {
			// The one before this broke off: prices of campaigns and all that follows from a change are looked at again
			if (!empty($this->position['open'])) {
				foreach ($this->db->query("SELECT DISTINCT `r`.`product_id` FROM `" . DB_PREFIX . "product_batch_row` `r` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `r`.`product_id`) WHERE `r`.`product_batch_id` = '" . $this->id . "' AND `r`.`undo` != ''")->rows as $row) {
					$this->change->saved((int)$row['product_id'], 'change', ['price', 'status', 'quantity']);
				}
			}

			$this->position['open'] = 1;

			$this->import->mark($this->id, $this->position);

			do {
				$this->some();
			} while ($this->position['phase'] != 'done' && microtime(true) < $until);

			$end = microtime(true);
		});

		ProductChange::$batch = 0;

		$this->position['open'] = null;
		$this->position['after'] = Runner::after($start, $end);

		$this->import->mark($this->id, $this->position);

		return $this->position;
	}

	private function some(): void {
		$rows = $this->db->query("SELECT `product_batch_row_id`, `product_id`, `result`, `before`, `after`, (SELECT `p`.`master_id` FROM `" . DB_PREFIX . "product` `p` WHERE `p`.`product_id` = `r`.`product_id`) AS `master_id` FROM `" . DB_PREFIX . "product_batch_row` `r` WHERE `product_batch_id` = '" . $this->id . "'" . ($this->position['last'] ? " AND `product_batch_row_id` < '" . (int)$this->position['last'] . "'" : "") . " AND `result` IN ('new', 'change', 'follow', 'missing') AND `undo` = '' ORDER BY `product_batch_row_id` DESC LIMIT 100")->rows;

		if (!$rows) {
			$this->position['phase'] = 'done';
			$this->position['part'] = 1.0;

			return;
		}

		$position = $this->position;

		$this->change->transaction(function () use ($rows, $position): void {
			$this->position = $position;

			$changes = $results = [];

			foreach ($rows as $row) {
				$id = (int)$row['product_batch_row_id'];
				$product_id = (int)$row['product_id'];

				$after = (array)json_decode($row['after'] ?: '[]', true);

				// The same product again, the main product of a variant, or what a variant is made of: what came later has to be back first
				if (isset($changes[$product_id]) || isset($changes[(int)$row['master_id']]) || $row['result'] == 'new' || isset($after['product_option']) || isset($after['variant'])) {
					$this->change->change($changes, ['raw' => true]);

					$changes = [];
				}

				if ($row['result'] == 'new') {
					$results[$this->remove($product_id, $id)][] = $id;
				} else {
					[$changes[$product_id], $all] = $this->back($product_id, (array)json_decode($row['before'] ?: '[]', true), $after);

					$results[$all ? 'undone' : 'kept'][] = $id;
				}
			}

			$this->change->change($changes, ['raw' => true]);

			foreach ($results as $result => $ids) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_batch_row` SET `undo` = '" . $result . "' WHERE `product_batch_row_id` IN (" . implode(', ', $ids) . ")");
			}

			$first = (int)$this->db->query("SELECT MIN(`product_batch_row_id`) AS `first` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "'")->row['first'];
			$last = (int)$this->db->query("SELECT MAX(`product_batch_row_id`) AS `last` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "'")->row['last'];

			$this->position['last'] = (int)end($rows)['product_batch_row_id'];
			$this->position['part'] = ($last - $this->position['last']) / max(1, $last - $first + 1);

			$this->import->mark($this->id, $this->position);
		});
	}

	/**
	 * A product that the import added
	 *
	 * @param int $product_id
	 * @param int $product_batch_row_id
	 *
	 * @return string what became of it
	 */
	private function remove(int $product_id, int $product_batch_row_id): string {
		$model = $this->registry->get('model_catalog_product');

		if (!$this->change->read([$product_id], [], true)) {
			return 'undone';
		}

		// Who changed it a moment ago is finished now, and has left a mark
		$edited = str_contains($this->db->query("SELECT `before` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_row_id` = '" . $product_batch_row_id . "' FOR UPDATE")->row['before'] ?? '', '"edited"');

		$needed = $edited || $this->db->query("SELECT `order_product_id` FROM `" . DB_PREFIX . "order_product` WHERE `product_id` = '" . $product_id . "' OR `master_id` = '" . $product_id . "' LIMIT 1")->num_rows || $this->db->query("SELECT `subscription_product_id` FROM `" . DB_PREFIX . "subscription_product` WHERE `product_id` = '" . $product_id . "' LIMIT 1")->num_rows;

		// Its variants of this import are gone already: these are others, or they were ordered
		if ($needed || $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `master_id` = '" . $product_id . "' LIMIT 1")->num_rows) {
			$this->change->change([$product_id => ['status' => 0]], ['raw' => true]);

			return 'off';
		}

		$model->deleteProduct($product_id);

		return 'undone';
	}

	/**
	 * What a product gets back
	 *
	 * @param array<string, mixed> $before
	 * @param array<string, mixed> $after
	 *
	 * @return array{0: array<string, mixed>, 1: bool} the fields, and whether that is all of them
	 */
	private function back(int $product_id, array $before, array $after): array {
		$state = $this->change->read([$product_id], array_keys($after), true)[$product_id] ?? [];

		if (!$state) {
			return [[], true];
		}

		$back = [];
		$all = true;

		foreach ($after as $key => $value) {
			$was = $before[$key] ?? null;

			if ($key == 'quantity') {
				[$back[$key], $whole] = self::stock((int)$was, (int)$value, (int)$state[$key]);

				$all = $all && $whole;
			} elseif ($key == 'product_option') {
				[$options, $whole] = $this->options((array)$was, (array)$value, (array)$state[$key]);

				if ($options !== null) {
					// A variant that somebody added since then needs its size
					[$back[$key], $kept] = $this->change->keep($state, $options);

					$whole = $whole && !$kept;
				}

				$all = $all && $whole;
			} elseif ($key == 'product_description' || $key == 'product_seo_url') {
				foreach ((array)$value as $id => $entries) {
					foreach ($entries as $name => $entry) {
						if (self::same($state[$key][$id][$name] ?? '', $entry)) {
							$back[$key][$id][$name] = $was[$id][$name] ?? '';
						} else {
							$all = false;
						}
					}
				}
			} elseif (in_array($key, ['product_code', 'product_attribute', 'product_safety'], true)) {
				foreach ((array)$value as $name => $entry) {
					$now = $state[$key][$name] ?? null;

					// A language without any text is not kept
					if ($key == 'product_safety' && $name == 'description') {
						[$now, $entry] = array_map(static fn (mixed $texts): array => array_filter((array)$texts, static fn (mixed $row): bool => (bool)array_filter((array)$row, static fn (mixed $text): bool => (string)$text !== '')), [$now, $entry]);
					}

					if (self::same($now, $entry)) {
						$back[$key][$name] = $was[$name] ?? ($key == 'product_attribute' ? null : '');
					} else {
						$all = false;
					}
				}
			} elseif ($key == 'product_related') {
				$related = $this->related((array)$was, (array)$value, (array)$state[$key], (bool)$state['master_id']);

				if ($related !== null) {
					$back[$key] = $related;
				} else {
					$all = false;
				}
			} elseif (array_key_exists($key, $state) && $key != 'override') {
				if (self::same($state[$key], $value)) {
					$back[$key] = $was;
				} else {
					$all = false;
				}
			}
		}

		// Another page may have the old address now, the old brand may be gone, and another variant may have the old size
		foreach (array_keys($this->change->check($state, array_diff_key($back, ['product_option' => 1] + (empty($back['variant']) ? ['variant' => 1] : [])))) as $field) {
			$part = explode('.', $field);

			if (count($part) == 3) {
				unset($back[$part[0]][$part[1]][$part[2]]);
			} elseif (count($part) == 2) {
				unset($back[$part[0]][$part[1]]);
			} else {
				unset($back[$part[0]]);
			}

			$all = false;
		}

		if (isset($after['override'])) {
			$back['override'] = self::own((array)($before['override'] ?? []), $after, $back, $state['override']);

			if ($state['master_id']) {
				[$back, $whole] = $this->follow($state, $after, $back);

				$all = $all && $whole;
			}
		}

		return [$back, $all];
	}

	/**
	 * A variant that follows its main product again gets what that has now, not what it had before the import
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $after
	 * @param array<string, mixed> $back
	 *
	 * @return array{0: array<string, mixed>, 1: bool} what it gets back, and whether it follows in all of it
	 */
	private function follow(array $state, array $after, array $back): array {
		$fields = [];

		foreach (array_keys(array_diff_key(self::paths($state['override']), self::paths($back['override']))) as $path) {
			$parts = explode('.', $path);

			if (count($parts) == 1) {
				$fields[$path] = 1;
			} elseif (count($parts) == 3) {
				$fields[$parts[0]][$parts[1]][$parts[2]] = 1;
			}
		}

		if (!$fields) {
			return [$back, true];
		}

		[$inherited, $master] = $this->change->inherited($state, $fields);

		if (!$master) {
			return [$back, true];
		}

		$whole = true;

		// Attributes and codes have one word for all of them. When somebody gave the variant another one since then, they stay its own.
		foreach (array_intersect(['product_attribute', 'product_code'], array_keys(array_intersect_key($fields, $after))) as $key) {
			$others = array_diff_key($state[$key], $after[$key]);

			if (!self::same($others, $key == 'product_code' ? array_intersect_key($master[$key], $others) : array_diff_key($master[$key], $after[$key]))) {
				$back['override'][$key] = 1;

				unset($inherited[$key]);

				$whole = false;
			}
		}

		foreach (array_intersect_key($inherited, $back) as $key => $value) {
			if ($key == 'product_description') {
				foreach ($value as $language_id => $texts) {
					$back[$key][$language_id] = array_intersect_key($texts, $back[$key][$language_id] ?? []) + ($back[$key][$language_id] ?? []);
				}
			} else {
				// One that was off by itself stays off
				$back[$key] = $key == 'status' ? min((int)$back[$key], (int)$value) : $value;
			}
		}

		return [$back, $whole];
	}

	/**
	 * What a variant has by itself: only what the import changed goes back, together with its value
	 *
	 * @param array<string, mixed> $before what it had by itself before the import
	 * @param array<string, mixed> $after  all that the import changed
	 * @param array<string, mixed> $back   what gets its old value again
	 * @param array<string, mixed> $now    what it has by itself now
	 *
	 * @return array<string, mixed>
	 */
	private static function own(array $before, array $after, array $back, array $now): array {
		$was = self::paths($before);
		$given = self::paths((array)$after['override']);

		foreach (array_keys(array_diff_key($was, $given) + array_diff_key($given, $was)) as $path) {
			$parts = explode('.', $path);
			$key = $parts[0];

			// Those that are one thing: the form has another name for the brand, and an amount has a unit
			$fields = ['manufacturer' => ['manufacturer_id' => 1], 'contents' => ['contents' => 1, 'contents_unit' => 1], 'contents_unit' => ['contents' => 1, 'contents_unit' => 1]][$key] ?? [$key => 1];

			// Somebody changed it since then
			if (match (true) {
				$key == 'product_description' => isset($after[$key][$parts[1]][$parts[2]]) && !isset($back[$key][$parts[1]][$parts[2]]),
				$key == 'product_code', $key == 'product_attribute' => (bool)array_diff_key($after[$key] ?? [], $back[$key] ?? []),
				default                       => (bool)array_diff_key(array_intersect_key($after, $fields), $back)
			}) {
				continue;
			}

			$place = &$now;

			foreach (array_slice($parts, 0, -1) as $part) {
				if (!is_array($place[$part] ?? null)) {
					$place[$part] = [];
				}

				$place = &$place[$part];
			}

			if (isset($was[$path])) {
				$place[end($parts)] = 1;
			} else {
				unset($place[end($parts)]);
			}

			unset($place);
		}

		// Without languages that have nothing left
		$full = static function (array $list) use (&$full): array {
			return array_filter(array_map(static fn (mixed $value): mixed => is_array($value) ? $full($value) : $value, $list));
		};

		return $full($now);
	}

	/**
	 * @param array<int|string, mixed> $list
	 *
	 * @return array<string, true> such as product_description.1.name
	 */
	private static function paths(array $list, string $in = ''): array {
		$paths = [];

		foreach ($list as $key => $value) {
			if (is_array($value)) {
				$paths += self::paths($value, $in . $key . '.');
			} elseif ($value) {
				$paths[$in . $key] = true;
			}
		}

		return $paths;
	}

	/**
	 * Related products: those that the import added go, those that it took away come back, and all others stay. Both products have the link,
	 * so another row may have added one here too, and new products of the import are gone already, with their links.
	 *
	 * @param array<int, int> $before
	 * @param array<int, int> $after
	 * @param array<int, int> $now
	 * @param bool            $variant it has all of them by itself, or none
	 *
	 * @return ?array<int, int> null when somebody changed those of a variant
	 */
	private function related(array $before, array $after, array $now, bool $variant): ?array {
		$ids = array_map('intval', [...$before, ...$after]);
		$there = $ids ? array_map('intval', array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(', ', $ids) . ")")->rows, 'product_id')) : [];

		$before = array_intersect($before, $there);
		$after = array_intersect($after, $there);

		if ($variant && (array_diff($now, $after) || array_diff($after, $now))) {
			return null;
		}

		return array_values(array_unique([...array_diff($now, array_diff($after, $before)), ...array_diff($before, $after)]));
	}

	/**
	 * The stock without what the import added or took. More may be gone since then than there was.
	 *
	 * @return array{0: int, 1: bool} how many, and whether that is right for sure
	 */
	private static function stock(int $was, int $given, int $now): array {
		$left = $now - ($given - $was);

		return $left < 0 && $was >= 0 ? [min(0, $now), false] : [$left, true];
	}

	/**
	 * Options as they were, with what was sold since then taken off
	 *
	 * @param array<int, array<string, mixed>> $before
	 * @param array<int, array<string, mixed>> $after
	 * @param array<int, array<string, mixed>> $now
	 *
	 * @return array{0: ?array<int, array<string, mixed>>, 1: bool} null when somebody changed them, and whether that is right for sure
	 */
	private function options(array $before, array $after, array $now): array {
		$stock = static function (array $options): array {
			$quantities = [];

			foreach ($options as $option) {
				foreach ($option['product_option_value'] ?? [] as $value) {
					$quantities[(int)$value['product_option_value_id']] = (int)$value['quantity'];
				}
			}

			return $quantities;
		};

		$rest = static function (array $options): array {
			foreach ($options as $key => $option) {
				$options[$key]['product_option_value'] = array_column(array_map(static fn (array $value): array => ['quantity' => 0] + $value, $option['product_option_value'] ?? []), null, 'product_option_value_id');
			}

			return array_column($options, null, 'product_option_id');
		};

		if (!self::same($rest($now), $rest($after))) {
			return [null, false];
		}

		$sold = $stock($now);
		$given = $stock($after);
		$all = true;

		foreach ($before as $key => $option) {
			// Somebody deleted it from the options of the shop
			$type = $this->change->optionTypes()[(int)$option['option_id']] ?? '';
			$values = array_filter($option['product_option_value'] ?? [], fn (array $value): bool => ($this->change->optionValues()[(int)$value['option_value_id']] ?? 0) == $option['option_id']);

			if (count($values) != count($option['product_option_value'] ?? [])) {
				$option['product_option_value'] = $before[$key]['product_option_value'] = array_values($values);
				$all = false;
			}

			if ($type === '' || (!$values && in_array($type, ['select', 'radio', 'checkbox'], true))) {
				unset($before[$key]);

				$all = false;

				continue;
			}

			foreach ($option['product_option_value'] ?? [] as $value_key => $value) {
				$id = (int)$value['product_option_value_id'];

				if (isset($sold[$id], $given[$id])) {
					[$before[$key]['product_option_value'][$value_key]['quantity'], $whole] = self::stock((int)$value['quantity'], $given[$id], $sold[$id]);

					$all = $all && $whole;
				}
			}
		}

		return [array_values($before), $all];
	}

	/**
	 * The same value, whatever order it is in
	 */
	private static function same(mixed $a, mixed $b): bool {
		$flat = static function (mixed $value) use (&$flat): mixed {
			if (!is_array($value)) {
				return html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
			}

			if (!array_is_list($value)) {
				ksort($value);
			}

			return array_map($flat, $value);
		};

		return $flat($a) === $flat($b);
	}
}
