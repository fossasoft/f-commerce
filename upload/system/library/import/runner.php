<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\Picture;
use Fcommerce\System\Library\ProductChange;
use Fcommerce\System\Library\ProductImport;

/**
 * Class Runner
 *
 * Goes through the rows of a file and finds out what changes, or changes it. The preview and the import are the same code: the preview only
 * saves nothing but its list.
 *
 *   clear      forget the last preview
 *   products   products that are no variants
 *   variants   their main products are there now
 *   related    all products are there now
 *   links      related products that no row wants any more
 *   pictures   from the web, only when it is not a preview
 *   missing    products that are not in the file
 *
 * A few rows are saved together with what happened to them and where it was. When it breaks off, nothing is half done.
 *
 * @package Fcommerce\System\Library\Import
 */
class Runner {
	/**
	 * Most rows that are saved together
	 */
	private const MOST = 500;
	/**
	 * Pictures that are fetched at the same time
	 */
	private const PICTURES = 8;
	private object $db;
	private \Fcommerce\System\Engine\Registry $registry;
	private ProductImport $import;
	private ProductChange $change;
	private Reader $reader;
	private Fields $fields;
	private Row $row;
	private int $id;
	private bool $live;
	private string $state;
	/**
	 * @var array<string, mixed>
	 */
	private array $setting;
	/**
	 * @var array<string, mixed>
	 */
	private array $rules;
	/**
	 * @var array<string, mixed>
	 */
	private array $position;
	/**
	 * Columns with all that is needed for each row
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $columns = [];
	/**
	 * What has to be read of the products
	 *
	 * @var array<int, string>
	 */
	private array $parts;
	/**
	 * Fields that the file has
	 *
	 * @var array<string, bool>
	 */
	private array $has = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 * @param ProductImport                     $import
	 * @param array<string, mixed>              $batch
	 * @param Reader                            $reader
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry, ProductImport $import, array $batch, Reader $reader) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->import = $import;
		$this->reader = $reader;
		$this->fields = $import->fields();
		$this->id = $batch['product_batch_id'];
		$this->state = $batch['state'];
		$this->live = $batch['state'] == 'run';
		$this->setting = $batch['setting'];
		$this->rules = $batch['setting']['rules'];
		$this->position = $batch['position'] + ['phase' => 'clear', 'offset' => 0, 'row' => 0, 'last' => 0, 'variants' => 0, 'pictures' => 0, 'pieces' => 100, 'missing' => [], 'added' => [], 'open' => null, 'part' => 0.0];
		$this->change = new ProductChange($registry);
		$this->row = new Row($registry, $this->fields, $this->change, $this->rules);

		$languages = $this->fields->languages();
		$parts = [];

		foreach ($this->setting['columns'] as $place => $column) {
			$this->columns[] = $column + ['place' => $place, 'title' => ProductImport::title($this->setting, $place)];
		}

		foreach ($this->setting['fixed'] as $column) {
			$this->columns[] = $column + ['fixed' => true, 'title' => Fields::title($column['field'], $column['arg'], $column['language'])];
		}

		foreach ($this->columns as $i => $column) {
			$this->columns[$i]['language_id'] = $languages[$column['language']] ?? 0;
			$this->has[$column['field']] = true;

			$key = explode('.', Row::key($column['field'], $column['arg'], 1))[0];

			if ($key !== '' && !isset(ProductChange::COLUMNS[$key])) {
				$parts[$key] = true;
			}
		}

		$this->parts = array_keys($parts);

		if (!$this->live) {
			$this->row->missing = array_map(static fn (array $entry): array => [$entry[0], $entry[1], (int)$entry[2]], $this->position['missing']);
		}
	}

	/**
	 * Go on until it is late or done
	 *
	 * @return array<string, mixed> where it is
	 */
	public function go(float $until): array {
		if ($this->live && $this->position['open'] !== null) {
			$this->recover((int)$this->position['open']);
		}

		if ($this->live) {
			$this->position['open'] = $this->last();

			$this->import->mark($this->id, $this->position);
		}

		$start = $end = microtime(true);

		if ($this->live) {
			$until = self::until($until, $this->position);
		}

		ProductChange::$batch = $this->live ? $this->id : 0;

		try {
			$this->change->hold(function () use ($until, &$end): void {
				do {
					match ($this->position['phase']) {
						'clear'    => $this->clear(),
						'links'    => $this->links(),
						'pictures' => $this->pictures($until),
						'missing'  => $this->missing(),
						// The step before this one broke off after the last of it
						'done'     => null,
						default    => $this->pass()
					};
				} while ($this->position['phase'] != 'done' && microtime(true) < $until && $this->import->state($this->id) == $this->state);

				$end = microtime(true);
			});
		} finally {
			ProductChange::$batch = 0;
		}

		// Prices of campaigns and all that is finished too
		$this->position['open'] = null;
		$this->position['after'] = self::after($start, $end);

		$this->import->mark($this->id, $this->position);

		return $this->position;
	}

	/**
	 * When to stop with changes. What follows from them, such as the price history, takes time too: how much, a step learns from the
	 * one before it.
	 *
	 * @param float                $until
	 * @param array<string, mixed> $position
	 */
	public static function until(float $until, array $position): float {
		return microtime(true) + max(0.2, ($until - microtime(true)) / (1.5 + 1.5 * (float)($position['after'] ?? 2)));
	}

	/**
	 * How much longer than the changes that took
	 */
	public static function after(float $start, float $end): float {
		return round(min(50, (microtime(true) - $end) / max(0.05, $end - $start)), 2);
	}

	/**
	 * The step before this one broke off: say again what it saved
	 */
	private function recover(int $open): void {
		$this->change->hold(function () use ($open): void {
			foreach ($this->db->query("SELECT `product_id`, `result`, `after` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_batch_row_id` > '" . $open . "' AND `product_id` > '0' AND `result` IN ('new', 'change', 'follow', 'missing')")->rows as $row) {
				$this->change->saved((int)$row['product_id'], $row['result'] == 'new' ? 'add' : 'change', array_keys((array)json_decode($row['after'] ?: '[]', true)));
			}
		});
	}

	private function last(): int {
		return (int)($this->db->query("SELECT MAX(`product_batch_row_id`) AS `last` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "'")->row['last'] ?? 0);
	}

	/**
	 * What there is to do, in this order
	 *
	 * @return array<int, string>
	 */
	private function phases(): array {
		return array_keys(array_filter([
			'products' => true,
			'variants' => $this->position['variants'] > 0 || isset($this->has['main']),
			'related'  => isset($this->has['related']),
			'links'    => isset($this->has['related']),
			'pictures' => $this->live && (isset($this->has['image']) || isset($this->has['images'])),
			'missing'  => $this->rules['rest'] != 'nothing',
			'done'     => true
		]));
	}

	/**
	 * This part is finished
	 */
	private function next(): void {
		$phases = $this->phases();
		$place = array_search($this->position['phase'], $phases, true);
		$place = $place === false ? 0 : $place + 1;

		if ($phases[$place] == 'variants' && !$this->position['variants']) {
			$place++;
		}

		$this->position = ['phase' => $phases[$place], 'offset' => 0, 'row' => 0, 'last' => 0] + $this->position;

		$this->part(0.0);
	}

	private function part(float $part): void {
		$phases = $this->phases();

		$this->position['part'] = $this->position['phase'] == 'done' ? 1.0 : ((int)array_search($this->position['phase'], $phases, true) + min(1.0, $part)) / (count($phases) - 1);
	}

	/**
	 * Forget the last preview
	 */
	private function clear(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' LIMIT 5000");

		if ($this->db->countAffected() < 5000) {
			$this->next();
		}

		$this->import->mark($this->id, $this->position);
	}

	/**
	 * Some rows of the file
	 */
	private function pass(): void {
		$start = microtime(true);
		$phase = $this->position['phase'];

		[$rows, $offset, $last] = $this->reader->rows($this->position['offset'], $this->position['pieces']);

		$count = count($rows);
		$rows = array_values(array_filter($rows, fn (array $row): bool => $row[0] > $this->setting['header'] && $row[0] > $this->position['row']));

		$end = function () use ($offset, $last): void {
			$this->position['offset'] = $offset;

			if ($last) {
				$this->next();
			} else {
				$this->part($offset / max(1, $this->setting['size']));
			}
		};

		try {
			$this->together(function () use ($rows, $phase, $end): array {
				$records = $rows ? $this->{$phase}($rows) : [];

				$end();

				return $records;
			});
		} catch (\Throwable $e) {
			// One of them is the reason: each one by itself
			foreach (count($rows) > 1 ? $rows : [] as $row) {
				try {
					$this->together(function () use ($row, $phase): array {
						$this->position['row'] = $row[0];

						return $this->{$phase}([$row]);
					});
				} catch (\Throwable $e) {
					$this->broken($row, $e);
				}
			}

			if (count($rows) == 1) {
				$this->broken($rows[0], $e);
			}

			$this->together(static function () use ($end): array {
				$end();

				return [];
			});
		}

		$time = microtime(true) - $start;

		if ($count) {
			// About a second for each piece
			$this->position['pieces'] = (int)max(10, min(self::MOST, $count * min(3, 1 / max(0.05, $time))));
		}
	}

	/**
	 * A row that the database does not take
	 *
	 * @param array{0: int, 1: array<int, mixed>} $row
	 */
	private function broken(array $row, \Throwable $e): void {
		$this->registry->get('log')->write('Import ' . $this->id . ', row ' . $row[0] . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());

		$this->together(function () use ($row): array {
			$this->position['row'] = $row[0];

			return [['row' => $row[0], 'result' => 'error', 'errors' => [['', 'failed', []]], 'before' => $row[1]] + self::record($row[0])];
		});
	}

	/**
	 * Products, what happened to them and where it was: all of it is saved or nothing
	 *
	 * @param callable $task gives back what happened
	 */
	private function together(callable $task): void {
		$position = $this->position;
		$missing = $this->row->missing;
		$again = false;

		try {
			$this->change->transaction(function () use ($task, $position, $missing, &$again): void {
				// It may run again when an order was in the way. What was added the first time is not there any more.
				if ($again) {
					$this->row->forget();
					$this->change->forget();
				}

				$again = true;

				$this->position = $position;
				$this->row->missing = $this->live ? [] : $missing;

				$this->write($task());

				if ($this->live) {
					$this->position['added'] = array_slice([...$position['added'], ...$this->row->added], 0, 1000);
				} else {
					$this->position['missing'] = $this->row->missing;
				}

				$this->import->mark($this->id, $this->position);
			});

			$this->row->added = [];
		} catch (\Throwable $e) {
			$this->position = $position;

			$this->row->forget();
			$this->change->forget();

			$this->row->missing = $missing;

			throw $e;
		}
	}

	/**
	 * What happened to a row, before anything did
	 *
	 * @return array<string, mixed>
	 */
	private static function record(int $row): array {
		return ['row' => $row, 'product_id' => 0, 'result' => '', 'value' => '', 'model' => '', 'name' => '', 'errors' => [], 'notes' => [], 'pictures' => [], 'before' => [], 'after' => []];
	}

	/**
	 * @param array<int, array<string, mixed>> $records
	 */
	private function write(array $records): void {
		// A new product is new, also when a variant after it gave it an option
		$ids = array_filter(array_map(static fn (array $record): int => $record['result'] == 'follow' ? $record['product_id'] : 0, $records));
		$new = !$ids ? [] : array_flip(array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_id` IN (" . implode(',', $ids) . ") AND `result` = 'new'")->rows, 'product_id'));
		$records = !$new ? $records : array_filter($records, static fn (array $record): bool => $record['result'] != 'follow' || !isset($new[$record['product_id']]));

		$lines = [];
		$size = 0;

		$save = function () use (&$lines, &$size): void {
			if ($lines) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_batch_row` (`product_batch_id`, `row`, `product_id`, `result`, `value`, `model`, `name`, `message`, `pictures`, `before`, `after`) VALUES " . implode(', ', $lines));
			}

			$lines = [];
			$size = 0;
		};

		foreach ($records as $record) {
			$message = array_filter(['errors' => array_slice($record['errors'], 0, 20), 'notes' => array_slice($record['notes'], 0, 20)]);

			$values = [$this->id, $record['row'], $record['product_id'], $record['result'], mb_substr($record['value'], 0, 255, 'UTF-8'), mb_substr($record['model'], 0, 64, 'UTF-8'), mb_substr($record['name'], 0, 255, 'UTF-8'), ProductImport::encode($message), ProductImport::encode($record['pictures']), ProductImport::encode($record['before']), ProductImport::encode($record['after'])];
			$line = "('" . implode("', '", array_map(fn (mixed $value): string => $this->db->escape((string)$value), $values)) . "')";

			$lines[] = $line;
			$size += strlen($line);

			if ($size > 500000) {
				$save();
			}
		}

		$save();
	}

	/*
	 * Finding the products
	 */

	/**
	 * What each row is about
	 *
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 *
	 * @return array<int, array<string, mixed>> by number of the row: cells, filled, value, main, ids and record
	 */
	private function items(array $rows): array {
		$items = $values = [];
		$match = $this->rules['match'];

		foreach ($rows as [$number, $line]) {
			$item = ['cells' => [], 'filled' => 0, 'value' => '', 'main' => '', 'ids' => [], 'record' => self::record($number), 'line' => $line];

			foreach ($this->columns as $column) {
				$cell = isset($column['fixed']) ? $column['value'] : $line[$column['place']] ?? '';
				$item['cells'][] = $column + ['cell' => $cell];

				$text = Cells::text($cell);

				if ($text === '' || isset($column['fixed'])) {
					continue;
				}

				$item['filled']++;

				if ($match === ($column['field'] == 'code' ? $column['arg'] : $column['field'])) {
					$item['value'] = $column['field'] == 'code' ? Cells::gtin($column['arg'], $text) : $text;
					$item['title'] = $column['title'];
				}

				if ($column['field'] == 'model') {
					$item['record']['model'] = $text;
				} elseif ($column['field'] == 'main') {
					$item['main'] = $text;
					$item['main_title'] = $column['title'];
				} elseif ($column['field'] == 'name' && ($item['record']['name'] === '' || $column['language'] == $this->fields->language())) {
					$item['record']['name'] = $text;
				}
			}

			$item['record']['value'] = $item['value'];

			// The main product of itself is a main product
			if ($item['main'] !== '' && in_array(mb_strtolower($item['main'], 'UTF-8'), [mb_strtolower($item['value'], 'UTF-8'), mb_strtolower($item['record']['model'], 'UTF-8')], true)) {
				$item['main'] = '';
			}

			if ($item['value'] !== '') {
				$values[$number] = $item['value'];
			}

			$items[$number] = $item;
		}

		$found = $this->search($match, $values);

		foreach ($values as $number => $value) {
			$items[$number]['ids'] = $found[mb_strtolower($value, 'UTF-8')] ?? [];
		}

		return $items;
	}

	/**
	 * Products with these models or codes
	 *
	 * @param string                $match
	 * @param array<int, string>    $values
	 *
	 * @return array<string, array<int, int>> by value in small letters
	 */
	private function search(string $match, array $values): array {
		if ($match == 'id') {
			$values = array_filter($values, static fn (string $value): bool => ctype_digit($value) && strlen($value) < 11);
		}

		$wanted = [];

		foreach ($values as $value) {
			// The form keeps ' as &#039; and the REST API does not
			foreach (array_unique([Row::html($value), htmlspecialchars($value, ENT_COMPAT, 'UTF-8')]) as $text) {
				$wanted[$text] = mb_strtolower($value, 'UTF-8');
			}
		}

		$wanted = array_combine(array_map('strval', array_keys($wanted)), $wanted);
		$found = $this->change->findAll($match, array_map('strval', array_keys($wanted)));
		$ids = [];

		foreach ($wanted as $text => $value) {
			$ids[$value] = array_values(array_unique([...$ids[$value] ?? [], ...$found[fc_strtolower((string)$text)] ?? []]));
		}

		return $ids;
	}

	/**
	 * What to do with a row, when it is clear which product it is
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return array{0: string, 1: array<int, mixed>} change, new, skip or error, and why
	 */
	private function decide(array $item): array {
		$title = $item['title'] ?? $this->matchTitle();

		// A heading between the products of a price list
		if ($item['filled'] < 2 && !$item['ids']) {
			return ['skip', ['', 'heading', []]];
		}

		if ($item['value'] === '') {
			// A variant is known by its main product and its size too
			if ($this->rules['match'] != 'id' && $item['main'] === '') {
				return ['error', [$title, 'no_value', []]];
			}
		} elseif (preg_match(Cells::FAULT, $item['value'])) {
			return ['error', [$title, Row::fault($item['value']), [$item['value']]]];
		} elseif (Cells::isShortened($item['value'])) {
			return ['error', [$title, 'shortened', [$item['value']]]];
		}

		if (count($item['ids']) > 1) {
			return ['error', [$title, 'several_products', [$item['value'], implode(', ', array_slice($item['ids'], 0, 5))]]];
		}

		if ($item['ids']) {
			return $this->rules['mode'] == 'add' ? ['skip', ['', 'there', []]] : ['change', []];
		}

		if ($this->rules['match'] == 'id' && $item['value'] !== '') {
			return ['error', [$title, 'unknown_id', [$item['value']]]];
		}

		return $this->rules['mode'] == 'change' ? ['skip', ['', 'not_there', []]] : ['new', []];
	}

	private function matchTitle(): string {
		foreach ($this->columns as $column) {
			if ($this->rules['match'] === ($column['field'] == 'code' ? $column['arg'] : $column['field'])) {
				return $column['title'];
			}
		}

		return '';
	}

	/**
	 * Rows before these with the same product
	 *
	 * @param array<int, array<string, mixed>> $items
	 *
	 * @return array<int, int> number of the row => number of the one before
	 */
	private function twice(array $items): array {
		$ids = $values = $seen = $twice = [];

		foreach ($items as $item) {
			if (count($item['ids']) == 1) {
				$ids[] = $item['ids'][0];
			} elseif ($item['value'] !== '') {
				$values[] = "'" . $this->db->escape(mb_substr($item['value'], 0, 255, 'UTF-8')) . "'";
			}
		}

		foreach (array_filter(['product_id' => $ids, 'value' => $values]) as $column => $list) {
			foreach ($this->db->query("SELECT `row`, `product_id`, `value` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `" . $column . "` IN (" . implode(', ', $list) . ") AND `result` IN ('new', 'change', 'same') AND `row` > '0'")->rows as $row) {
				$seen[$column == 'product_id' ? 'p' . $row['product_id'] : 'v' . mb_strtolower($row['value'], 'UTF-8')] = (int)$row['row'];
			}
		}

		foreach ($items as $number => $item) {
			$key = count($item['ids']) == 1 ? 'p' . $item['ids'][0] : 'v' . mb_strtolower(mb_substr($item['value'], 0, 255, 'UTF-8'), 'UTF-8');

			if ($key === 'v') {
				continue;
			}

			if (isset($seen[$key]) && $seen[$key] != $number) {
				$twice[$number] = $seen[$key];
			} else {
				$seen[$key] = $number;
			}
		}

		return $twice;
	}

	/*
	 * The passes through the file
	 */

	/**
	 * Products that are no variants
	 *
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 *
	 * @return array<int, array<string, mixed>> what happened
	 */
	private function products(array $rows): array {
		$items = $this->items($rows);
		$states = $this->states($items);

		foreach ($items as $number => $item) {
			// Their turn is later
			if ($item['main'] !== '' || (count($item['ids']) == 1 && !empty($states[$item['ids'][0]]['master_id']))) {
				$this->position['variants']++;

				unset($items[$number]);
			}
		}

		$twice = $this->twice($items);
		$records = $changes = $new = $others = [];

		foreach ($items as $number => $item) {
			[$what, $why] = $this->decide($item);

			$state = $what == 'change' || count($item['ids']) == 1 ? $states[$item['ids'][0]] ?? [] : [];
			$record = $this->about($item, $state);

			if (isset($twice[$number]) && in_array($what, ['change', 'new'], true)) {
				[$what, $why] = ['error', [$item['title'] ?? '', 'twice', [(string)$twice[$number]]]];
			}

			if ($what == 'skip' || $what == 'error') {
				$records[$number] = $this->no($record, $what, [$why], $item);

				continue;
			}

			$missing = count($this->row->missing);

			[$data, $errors, $notes, $from] = $this->row->build($item['cells'], $state);

			if (!$state) {
				$data = $this->begin($data, $item);
			} elseif (isset($data['product_option'])) {
				[$data['product_option'], $kept] = $this->change->keep($state, $data['product_option']);

				if ($kept) {
					$notes[] = [$from['product_option'] ?? '', 'kept_option', [implode(', ', $kept)]];
				}
			}

			$errors = [...$errors, ...$this->check($state, $data, $from, $notes)];

			if ($errors) {
				$records[$number] = $this->no($record, 'error', $errors, $item);

				// Nothing is added for a row that is left out
				$this->row->cut($missing);

				continue;
			}

			$record['notes'] = $notes;
			$record['pictures'] = $this->later($data);

			if ($state) {
				$changes[$state['product_id']] = $data;
			} else {
				$new[$number] = $data;
			}

			$others[$number] = $item;
			$records[$number] = $record;
		}

		return $this->finish($records, $changes, $new, $others);
	}

	/**
	 * Variants, when all main products are there
	 *
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function variants(array $rows): array {
		$items = $this->items($rows);
		$states = $this->states($items);
		$items = array_filter($items, static fn (array $item): bool => $item['main'] !== '' || (count($item['ids']) == 1 && !empty($states[$item['ids'][0]]['master_id'])));

		if (!$items) {
			return [];
		}

		$mains = $this->mains($items, $states);

		// The main products, with what their variants can have from them
		$main_states = $this->change->read(array_filter(array_column($mains, 'id')), [...$this->parts, 'product_option', 'product_discount'], $this->live);

		foreach ($this->overlay(array_keys($main_states)) as $product_id => $list) {
			foreach ($list as $after) {
				$main_states[$product_id] = ProductChange::apply($main_states[$product_id], array_intersect_key($after, $main_states[$product_id]));
			}
		}

		$items = $this->known($items, $mains, $main_states);
		$states += $this->states(array_filter($items, static fn (array $item): bool => count($item['ids']) == 1 && !isset($states[$item['ids'][0]])));
		$twice = $this->twice($items);
		$records = $ready = $wanted = $first = $same = [];

		foreach ($items as $number => $item) {
			[$what, $why] = $this->decide($item);

			$state = count($item['ids']) == 1 ? $states[$item['ids'][0]] ?? [] : [];
			$record = $this->about($item, $state);

			if (isset($twice[$number]) && in_array($what, ['change', 'new'], true)) {
				[$what, $why] = ['error', [$item['title'] ?? '', 'twice', [(string)$twice[$number]]]];
			}

			$main = $mains[$number];

			if ($what == 'change' || $what == 'new') {
				if (isset($main['error'])) {
					[$what, $why] = ['error', [$item['main_title'] ?? '', $main['error'], [$item['main']]]];
				} elseif ($state && !$state['master_id']) {
					[$what, $why] = ['error', [$item['main_title'] ?? '', 'no_variant', []]];
				} elseif ($state && $state['master_id'] != $main['id']) {
					[$what, $why] = ['error', [$item['main_title'] ?? '', 'other_main', [$item['main']]]];
				}
			}

			if ($what == 'skip' || $what == 'error') {
				$records[$number] = $this->no($record, $what, [$why], $item);

				continue;
			}

			// One that is not saved yet, in a preview
			$master = $main_states[$main['id']] ?? $main['state'];
			$missing = count($this->row->missing);

			[$data, $errors, $notes, $from] = $this->row->build($item['cells'], $state, $master);

			$pairs = [];

			foreach ($item['cells'] as $cell) {
				if ($cell['field'] == 'variant' && Cells::text($cell['cell']) !== '') {
					$pairs = $this->row->variant(Cells::text($cell['cell']), $cell['title']);

					if ($pairs === null) {
						$errors = [...$errors, ...$this->row->errors()];
						$pairs = [];
					}

					$from['variant'] = $cell['title'];
				}
			}

			if (!$state && !$pairs && !$errors) {
				$errors[] = [$from['variant'] ?? '', 'no_variant_value', []];
			}

			if (!$state) {
				$data = ['master_id' => $main['id']] + $this->begin($data, $item, $master);
			}

			// All that can be wrong before its size is added to the main product: a row that is left out adds nothing
			$errors = [...$errors, ...$this->check($state, $data, $from, $notes)];

			// Two rows for the same size
			$key = array_map(static fn (array $pair): string => $pair['option_id'] . ':' . ($pair['option_value_id'] ?: $pair['text']), $pairs);

			sort($key);

			$key = $main['id'] . '|' . mb_strtolower($main['id'] ? '' : $item['main'], 'UTF-8') . '|' . implode('|', $key);

			if ($pairs && !$errors && isset($same[$key])) {
				$errors[] = [$from['variant'] ?? '', 'twice', [(string)$same[$key]]];
			}

			if ($errors) {
				$records[$number] = $this->no($record, 'error', $errors, $item);
				$this->row->cut($missing);

				continue;
			}

			if ($pairs) {
				$same[$key] = $number;
			}

			$ready[$number] = ['item' => $item, 'record' => $record, 'state' => $state, 'main' => $main['id'], 'data' => $data, 'pairs' => $pairs, 'from' => $from, 'notes' => $notes];
		}

		// Extensions too say what is wrong before that
		$told = array_map(static fn (array $entry): array => $entry['item'], $ready);
		$about = array_map(static fn (array $entry): array => $entry['record'], $ready);
		$none = [];

		$this->tell($told, $about, $none, $none);

		$records += array_diff_key($about, $told);
		$ready = array_intersect_key($ready, $told);

		foreach ($ready as $number => $entry) {
			$pairs = $entry['pairs'];

			if ($this->live) {
				$pairs = $ready[$number]['pairs'] = array_map(fn (array $pair): array => ['option_id' => $this->row->make($pair['option_id']), 'option_value_id' => $this->row->make($pair['option_value_id'])] + $pair, $pairs);
			}

			if ($pairs && $entry['main']) {
				$wanted[$entry['main']] = [...$wanted[$entry['main']] ?? [], ...$pairs];
				$first[$entry['main']] ??= $number;
			}
		}

		[$main_states, $follow] = $this->extend($main_states, $wanted, $first);

		$changes = $new = $others = [];

		foreach ($ready as $number => $entry) {
			$data = $entry['data'];
			$notes = $entry['notes'];

			if ($entry['pairs']) {
				[$variant, $left] = self::choose($main_states[$entry['main']]['product_option'] ?? [], $entry['pairs']);

				if (!$left) {
					$chosen = ['variant' => $variant] + ($entry['state'] ? [] : ['master_id' => $entry['main']]);

					if ($errors = $this->check($entry['state'], $chosen, $entry['from'], $notes)) {
						$records[$number] = $this->no($entry['record'], 'error', $errors, $entry['item']);

						continue;
					}

					$data['variant'] = $variant;
				}
			}

			$entry['record']['notes'] = $notes;
			$entry['record']['pictures'] = $this->later($data);

			if (!$this->live && $entry['pairs'] && !$entry['state']) {
				$entry['record']['after']['names'] = implode(', ', array_column($entry['pairs'], 'names'));
			}

			if ($entry['state']) {
				$changes[$entry['state']['product_id']] = $data;
			} else {
				$new[$number] = $data;
			}

			$others[$number] = $entry['item'];
			$records[$number] = $entry['record'];
		}

		// The main products first: when this is taken back, the variants go before their sizes do
		return [...$follow, ...$this->finish($records, $changes, $new, $others, true)];
	}

	/**
	 * A row without a code of its own, but with the main product and the size: that is enough to know the variant
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, array<string, mixed>> $mains
	 * @param array<int, array<string, mixed>> $states of the main products
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function known(array $items, array $mains, array $states): array {
		$wanted = [];

		foreach ($items as $number => $item) {
			if ($item['value'] !== '' || empty($mains[$number]['id'])) {
				continue;
			}

			foreach ($item['cells'] as $cell) {
				if ($cell['field'] == 'variant' && ($pairs = $this->row->variant(Cells::text($cell['cell']), ''))) {
					[$variant, $left] = self::choose($states[$mains[$number]['id']]['product_option'] ?? [], $pairs);

					if (!$left) {
						$wanted[$mains[$number]['id']][self::made($variant)] = $number;
					}
				}
			}
		}

		if ($wanted) {
			foreach ($this->db->query("SELECT `product_id`, `master_id`, `variant` FROM `" . DB_PREFIX . "product` WHERE `master_id` IN (" . implode(', ', array_keys($wanted)) . ")")->rows as $row) {
				$number = $wanted[$row['master_id']][self::made((array)json_decode($row['variant'] ?: '[]', true))] ?? null;

				if ($number !== null) {
					$items[$number]['ids'] = [(int)$row['product_id']];
				}
			}
		}

		return $items;
	}

	/**
	 * What a variant is made of, as a text to compare it
	 *
	 * @param array<int|string, mixed> $variant
	 */
	private static function made(array $variant): string {
		$variant = array_map(static function (mixed $values): array {
			$values = array_map('strval', array_filter((array)$values, 'is_scalar'));

			sort($values);

			return $values;
		}, array_filter($variant));

		ksort($variant);

		return (string)json_encode($variant);
	}

	/**
	 * Related products: all of them are there now. A link belongs to both products, and the row of the other one may come later. So this only
	 * adds links and keeps in mind what each row wants, and links() takes away what neither of them does.
	 *
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function related(array $rows): array {
		$wanted = $values = [];

		foreach ($rows as [$number, $line]) {
			foreach ($this->columns as $column) {
				if ($column['field'] != 'related') {
					continue;
				}

				$fixed = isset($column['fixed']);
				$text = Cells::text($fixed ? $column['value'] : $line[$column['place']] ?? '');

				// A value for all rows is for those that say nothing
				if (($text !== '' || $this->rules['empty'] == 'clear') && !($fixed && !empty($wanted[$number]['texts']))) {
					$wanted[$number] = ['texts' => array_map([Cells::class, 'unescape'], Cells::split($text, $this->rules['list'])), 'title' => $column['title'], 'when' => $column['when'], 'fixed' => $fixed];
					$values = [...$values, ...$wanted[$number]['texts']];
				}
			}
		}

		if (!$wanted) {
			return [];
		}

		$have = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `row` IN (" . implode(', ', array_keys($wanted)) . ") AND `result` IN ('new', 'change', 'same')")->rows as $row) {
			$have[(int)$row['row']] = $row;
		}

		$places = $this->places(array_values(array_unique($values)));
		$states = $this->now(array_filter(array_map('intval', array_column($have, 'product_id'))), ['product_related']);
		$changes = $rows = $coming = $notes = $lists = [];

		foreach ($have as $number => $row) {
			['texts' => $texts, 'title' => $title, 'when' => $when, 'fixed' => $fixed] = $wanted[$number];

			$product_id = (int)$row['product_id'];
			$state = $states[$product_id] ?? [];
			$new = $row['result'] == 'new';
			$variant = $state ? $state['master_id'] : isset(((array)json_decode($row['after'] ?: '[]', true))['master_id']);

			if (($when == 'new' && !$new) || (!$texts && $new) || ($fixed && $variant)) {
				continue;
			}

			// Empty for a variant is: the same as the main product
			if (!$texts && $variant) {
				$changes[$product_id] = ['follow' => ['product_related' => 1]];
				$rows[$product_id] = $number;

				continue;
			}

			$ids = $names = [];

			foreach ($texts as $text) {
				$place = $places[mb_strtolower($text, 'UTF-8')] ?? ['error' => 'main_missing'];

				if (!empty($place['id'])) {
					$ids[] = $place['id'];
				} elseif (isset($place['error'])) {
					$notes[$number][] = [$title, 'no_related', [$text]];
				} else {
					// This preview adds it
					$names[] = $text;
				}
			}

			// When one of them is not clear, nobody knows which one is not wanted any more
			$lists[$number] = ['related' => $ids] + (isset($notes[$number]) ? ['keep' => 1] : []);

			$ids = array_values(array_unique([...$state['product_related'] ?? [], ...$ids]));

			if ($product_id) {
				$changes[$product_id] = ['product_related' => $ids];
				$rows[$product_id] = $number;
			}

			if ($names || !$product_id) {
				$coming[$number] = ['product_related' => $ids, 'related_new' => $names];
			}
		}

		$done = $this->save($changes);
		$records = [];

		foreach ($done as $product_id => $result) {
			if (!$result['follow'] && isset($rows[$product_id])) {
				$this->more((int)$have[$rows[$product_id]]['product_batch_row_id'], $result['before'], $result['after']);
			} else {
				$records[] = $this->followed($product_id, $result);
			}
		}

		// Only in a preview
		foreach (array_filter($coming, static fn (array $after): bool => $after['product_related'] || $after['related_new']) as $number => $after) {
			$this->more((int)$have[$number]['product_batch_row_id'], ['product_related' => $states[(int)$have[$number]['product_id']]['product_related'] ?? []], $after);
		}

		foreach ($lists + $notes as $number => $list) {
			$this->note((int)$have[$number]['product_batch_row_id'], $notes[$number] ?? [], $lists[$number] ?? []);
		}

		return $records;
	}

	/**
	 * Take away links to related products that a row does not want any more, unless the row of the other product does
	 */
	private function links(): void {
		$rows = $this->db->query("SELECT `product_batch_row_id`, `product_id`, `message` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_batch_row_id` > '" . (int)$this->position['last'] . "' AND `product_id` > '0' AND `result` IN ('new', 'change', 'same') AND `message` LIKE '%\"related\":%' ORDER BY `product_batch_row_id` LIMIT 200")->rows;

		if (!$rows) {
			$this->next();
			$this->import->mark($this->id, $this->position);

			return;
		}

		$this->together(function () use ($rows): array {
			$wanted = $numbers = $changes = $records = $others = [];

			foreach ($rows as $row) {
				$message = (array)json_decode($row['message'], true);

				$this->position['last'] = (int)$row['product_batch_row_id'];

				if (empty($message['keep'])) {
					$wanted[(int)$row['product_id']] = array_map('intval', $message['related'] ?? []);
					$numbers[(int)$row['product_id']] = (int)$row['product_batch_row_id'];
				}
			}

			$states = $this->now(array_keys($wanted), ['product_related']);
			$gone = array_filter(array_map(static fn (array $state): array => array_diff($state['product_related'], $wanted[$state['product_id']]), $states));

			if ($gone) {
				foreach ($this->db->query("SELECT `product_id`, `message` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_id` IN (" . implode(', ', array_unique(array_merge(...array_values($gone)))) . ") AND `result` IN ('new', 'change', 'same') AND `message` LIKE '%\"related\":%'")->rows as $row) {
					$others[(int)$row['product_id']] = array_map('intval', ((array)json_decode($row['message'], true))['related'] ?? []);
				}
			}

			foreach ($gone as $product_id => $ids) {
				$ids = array_filter($ids, static fn (int $id): bool => !in_array($product_id, $others[$id] ?? [], true));

				if ($ids) {
					$changes[$product_id] = ['product_related' => array_values(array_diff($states[$product_id]['product_related'], $ids))];
				}
			}

			foreach ($this->save($changes) as $product_id => $result) {
				if (!$result['follow'] && isset($numbers[$product_id])) {
					$this->more($numbers[$product_id], $result['before'], $result['after']);
				} else {
					$records[] = $this->followed($product_id, $result);
				}
			}

			$ends = $this->db->query("SELECT MIN(`product_batch_row_id`) AS `first`, MAX(`product_batch_row_id`) AS `last` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "'")->row;

			$this->part(($this->position['last'] - $ends['first']) / max(1, $ends['last'] - $ends['first']));

			return $records;
		});
	}

	/*
	 * Parts of the passes
	 */

	/**
	 * The products of these rows, the way they are now
	 *
	 * @param array<int, array<string, mixed>> $items
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function states(array $items): array {
		return $this->now(array_merge([], ...array_map(static fn (array $item): array => count($item['ids']) == 1 ? $item['ids'] : [], array_values($items))), $this->parts);
	}

	/**
	 * @param array<int, int>    $product_ids
	 * @param array<int, string> $parts
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function now(array $product_ids, array $parts): array {
		$states = $this->change->read($product_ids, $parts, $this->live);

		// In a preview: what the rows before these will change
		foreach ($this->overlay(array_keys($states)) as $product_id => $list) {
			foreach ($list as $after) {
				$states[$product_id] = ProductChange::apply($states[$product_id], array_intersect_key($after, $states[$product_id]));
			}
		}

		return $states;
	}

	/**
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<int, array<string, mixed>>> what was found out about these products before
	 */
	private function overlay(array $product_ids): array {
		$found = [];

		if (!$this->live && $product_ids && $this->position['phase'] != 'products') {
			foreach ($this->db->query("SELECT `product_id`, `after` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_id` IN (" . implode(', ', $product_ids) . ") AND `result` IN ('change', 'follow') ORDER BY `product_batch_row_id`")->rows as $row) {
				$found[(int)$row['product_id']][] = (array)json_decode($row['after'] ?: '[]', true);
			}
		}

		return $found;
	}

	/**
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $state
	 *
	 * @return array<string, mixed>
	 */
	private function about(array $item, array $state): array {
		$record = $item['record'];

		if ($state) {
			$record['product_id'] = $state['product_id'];
			$record['model'] = html_entity_decode($state['model'], ENT_QUOTES, 'UTF-8');
		}

		return $record;
	}

	/**
	 * A row that changes nothing. One with an error keeps its cells, so that it can be put right in a file of its own.
	 *
	 * @param array<string, mixed>          $record
	 * @param string                        $what   skip or error
	 * @param array<int, array<int, mixed>> $why
	 * @param array<string, mixed>          $item
	 *
	 * @return array<string, mixed>
	 */
	private function no(array $record, string $what, array $why, array $item): array {
		return ['result' => $what, $what == 'error' ? 'errors' : 'notes' => $why, 'before' => $what == 'error' ? $item['line'] : [], 'after' => []] + $record;
	}

	/**
	 * What a new product has when the file does not say it
	 *
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $main for a variant
	 *
	 * @return array<string, mixed>
	 */
	private function begin(array $data, array $item, array $main = []): array {
		if (($data['model'] ?? '') === '') {
			$model = $item['value'] !== '' ? Row::html($item['value']) : (string)current($data['product_code'] ?? []);

			// SHOE-1 M Red
			if ($model === '' && $item['main'] !== '') {
				foreach ($item['cells'] as $cell) {
					if ($cell['field'] == 'variant') {
						$model = Row::html(preg_replace('/^#/', '', $item['main']) . ' ' . implode(' ', array_column(Cells::variant(Cells::text($cell['cell'])), 1)));
					}
				}
			}

			$data['model'] = mb_substr($model, 0, 64, 'UTF-8');
		}

		// Off until somebody looked at it. A variant of a product that is off is off with it.
		if ($this->rules['status'] == 'off') {
			if (!$main || !empty($main['status'])) {
				$data['status'] = 0;
			}
		} elseif (!$main) {
			$data += ['status' => 1];
		}

		return $data;
	}

	/**
	 * What is wrong with it
	 *
	 * @param array<string, mixed>          $state
	 * @param array<string, mixed>          $data  an address that another page has is taken out
	 * @param array<string, string>         $from  which column a field came from
	 * @param array<int, array<int, mixed>> $notes
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function check(array $state, array &$data, array $from, array &$notes): array {
		$known = Row::known($data);

		// In a preview the main product is not there yet, so the variant cannot get its name from it
		if (!$state && ($known['master_id'] ?? null) === 0) {
			$known['product_description'][0] = ['name' => '-'];
		}

		// Those from the web get their name later
		foreach (['image', 'product_image'] as $part) {
			if (isset($known[$part]) && array_filter((array)$known[$part], static fn (string $image): bool => Picture::isUrl($image))) {
				unset($known[$part]);
			}
		}

		$errors = [];

		foreach ($this->change->check($state, $known) as $field => $error) {
			$title = $from[$field] ?? $from[explode('.', $field)[0]] ?? ($field == 'contents_unit' ? $from['contents'] ?? '' : '');

			if ($error[0] == 'used' && str_starts_with($field, 'product_seo_url.')) {
				[, $store_id, $language_id] = explode('.', $field);

				unset($data['product_seo_url'][$store_id][$language_id]);

				$notes[] = [$title, 'used', [(string)$error[1]]];
			} else {
				$errors[] = [$title, $error[0], array_map('strval', array_slice($error, 1))];
			}
		}

		return $errors;
	}

	/**
	 * Pictures that have to be fetched first. In a preview they stay where they are.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function later(array &$data): array {
		$pictures = array_intersect_key($data, ['image' => 1, 'product_image' => 1]);
		$urls = array_filter(array_merge((array)($pictures['image'] ?? []), $pictures['product_image'] ?? []), static fn (string $image): bool => Picture::isUrl($image));

		if (!$urls) {
			return [];
		}

		$this->position['pictures'] += count($urls);

		if (!$this->live) {
			return [];
		}

		$data = array_diff_key($data, $pictures);

		return $pictures;
	}

	/**
	 * Save the products of some rows, and say what happened
	 *
	 * @param array<int, array<string, mixed>> $records by number of the row
	 * @param array<int, array<string, mixed>> $changes by product_id
	 * @param array<int, array<string, mixed>> $new     by number of the row
	 * @param array<int, array<string, mixed>> $items   those that are saved, for extensions
	 * @param bool                             $told    the extensions have looked at them already
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function finish(array $records, array $changes, array $new, array $items, bool $told = false): array {
		if (!$told) {
			$this->tell($items, $records, $changes, $new);
		}

		$done = $this->save($changes);
		$rows = [];

		foreach ($records as $number => $record) {
			if ($record['result'] === '' && $record['product_id']) {
				$product_id = $record['product_id'];
				$rows[$product_id] = $number;

				$records[$number] = ['result' => isset($done[$product_id]) ? 'change' : 'same', 'before' => $done[$product_id]['before'] ?? [], 'after' => $done[$product_id]['after'] ?? []] + $record;
			}
		}

		foreach ($new as $number => $data) {
			$product_id = 0;

			if ($this->live) {
				// Two new products of the same file may ask for the same address
				if (isset($data['product_seo_url'])) {
					$this->check([], $data, [], $records[$number]['notes']);
				}

				$data = $this->row->real($data);
				$product_id = $this->change->add($data, false);
			}

			$records[$number] = ['result' => 'new', 'product_id' => $product_id, 'model' => html_entity_decode((string)($data['model'] ?? ''), ENT_QUOTES, 'UTF-8'), 'after' => $data + $records[$number]['after']] + $records[$number];
		}

		foreach ($done as $product_id => $result) {
			if (!isset($rows[$product_id])) {
				$records[] = $this->followed($product_id, $result, $rows[$result['master_id']] ?? 0);
			}
		}

		if ($this->live && $this->fields->others()) {
			$saved = [];

			foreach ($items as $number => $item) {
				if ($records[$number]['product_id']) {
					$saved[$records[$number]['product_id']] = $this->others($item);
				}
			}

			$route = 'import/saved';
			$args = [$saved];

			$this->registry->get('event')->trigger('import/saved', [&$route, &$args]);
		}

		return $records;
	}

	/**
	 * Extensions can say that something is wrong with their own columns
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, array<string, mixed>> $records
	 * @param array<int, array<string, mixed>> $changes
	 * @param array<int, array<string, mixed>> $new
	 */
	private function tell(array &$items, array &$records, array &$changes, array &$new): void {
		if (!$this->fields->others() || !$items) {
			return;
		}

		$rows = $errors = [];

		foreach ($items as $number => $item) {
			$rows[$number] = ['product_id' => $records[$number]['product_id'], 'values' => $this->others($item)];
		}

		$route = 'import/check';
		$args = [$rows, &$errors];

		$this->registry->get('event')->trigger('import/check', [&$route, &$args]);

		foreach (array_intersect_key(array_filter($errors), $items) as $number => $texts) {
			unset($changes[$records[$number]['product_id']], $new[$number]);

			$records[$number] = $this->no($records[$number], 'error', array_map(static fn (mixed $text): array => ['', 'text', [(string)$text]], array_values((array)$texts)), $items[$number]);

			unset($items[$number]);
		}
	}

	/**
	 * The columns of extensions
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return array<string, string> field => what is in the cell
	 */
	private function others(array $item): array {
		$values = [];
		$others = $this->fields->others();

		foreach ($item['cells'] as $cell) {
			if (isset($others[$cell['field']]) && ($cell['when'] != 'new' || !$item['ids']) && (Cells::text($cell['cell']) !== '' || ($this->rules['empty'] == 'clear' && $others[$cell['field']]['clear']))) {
				$values[$cell['field'] . ($cell['arg'] === '' ? '' : ':' . $cell['arg']) . ($cell['language'] === '' ? '' : '|' . $cell['language'])] = Cells::text($cell['cell']);
			}
		}

		return $values;
	}

	/**
	 * @param array<int, array<string, mixed>> $changes
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function save(array $changes): array {
		if (!$changes) {
			return [];
		}

		return $this->live ? $this->change->change(array_map([$this->row, 'real'], $changes)) : $this->change->preview($changes, ['overlay' => fn (array $ids): array => $this->overlay($ids)]);
	}

	/**
	 * A product that changed with another one
	 *
	 * @param array<string, mixed> $result
	 *
	 * @return array<string, mixed>
	 */
	private function followed(int $product_id, array $result, int $row = 0): array {
		return ['product_id' => $product_id, 'result' => 'follow', 'before' => $result['before'], 'after' => $result['after']] + self::record($row);
	}

	/**
	 * The main products of variants
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, array<string, mixed>> $states
	 *
	 * @return array<int, array<string, mixed>> by row: id, and state for one that is not saved yet, or error
	 */
	private function mains(array $items, array $states): array {
		$places = $this->places(array_values(array_unique(array_filter(array_column($items, 'main'), static fn (string $main): bool => $main !== ''))));
		$mains = [];

		foreach ($items as $number => $item) {
			if ($item['main'] === '') {
				$mains[$number] = ['id' => $states[$item['ids'][0]]['master_id']];

				continue;
			}

			$place = $places[mb_strtolower($item['main'], 'UTF-8')] ?? ['error' => 'main_missing'];
			$mains[$number] = empty($place['master']) ? $place : ['error' => 'main_variant'];
		}

		return $mains;
	}

	/**
	 * Products that a cell names: by its number (#12), by what the products of the file are found by, or by model
	 *
	 * @param array<int, string> $texts
	 *
	 * @return array<string, array<string, mixed>> by text in small letters: id and master, state for one that this preview adds, or error
	 */
	private function places(array $texts): array {
		$places = $ids = [];
		$left = array_combine(array_map(static fn (string $text): string => mb_strtolower($text, 'UTF-8'), $texts), $texts);

		foreach ($left as $key => $text) {
			if (preg_match('/^#(\d{1,10})$/', $text, $match)) {
				$ids[$key] = [(int)$match[1]];
			}
		}

		$rest = array_diff_key($left, $ids);

		// Two products that both have it, one as its model and one as its code: nobody knows which is meant
		foreach ($rest ? array_diff(array_unique([$this->rules['match'], 'model', 'SKU']), ['id']) : [] as $match) {
			foreach (array_filter($this->search($match, array_values($rest))) as $key => $list) {
				$ids[$key] = array_values(array_unique([...$ids[$key] ?? [], ...$list]));
			}
		}

		if ($this->rules['match'] == 'id' && ($rest = array_diff_key($left, $ids))) {
			$ids += array_filter($this->search('id', array_values($rest)));
		}

		$masters = [];

		if ($ids) {
			foreach ($this->db->query("SELECT `product_id`, `master_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(', ', array_merge(...array_values($ids))) . ")")->rows as $row) {
				$masters[(int)$row['product_id']] = (int)$row['master_id'];
			}
		}

		foreach ($ids as $key => $list) {
			$list = array_values(array_intersect($list, array_keys($masters)));

			if (count($list) > 1) {
				$places[$key] = ['error' => 'main_several'];
			} elseif ($list) {
				$places[$key] = ['id' => $list[0], 'master' => $masters[$list[0]]];
			}
		}

		$rest = array_diff_key($left, $places);

		if ($rest && !$this->live) {
			$in = implode(', ', array_map(fn (string $text): string => "'" . $this->db->escape($text) . "'", $rest));

			foreach (['value', 'model'] as $column) {
				foreach ($this->db->query("SELECT `" . $column . "` AS `text`, `after` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `result` = 'new' AND `" . $column . "` IN (" . $in . ") ORDER BY `row` DESC")->rows as $row) {
					$key = mb_strtolower($row['text'], 'UTF-8');

					if (isset($rest[$key])) {
						$after = (array)json_decode($row['after'] ?: '[]', true);

						$places[$key] ??= ['id' => 0, 'state' => $after, 'master' => (int)isset($after['master_id'])];
					}
				}
			}

			// By its SKU, when the file has that too and finds the products by something else
			if ($this->rules['match'] != 'SKU' && ($rest = array_diff_key($rest, $places)) && array_filter($this->columns, static fn (array $column): bool => $column['field'] == 'code' && $column['arg'] == 'SKU')) {
				$texts = array_unique(array_merge(...array_map(static fn (string $text): array => [mb_strtolower(Row::html($text), 'UTF-8'), mb_strtolower(htmlspecialchars($text, ENT_COMPAT, 'UTF-8'), 'UTF-8')], array_values($rest))));

				foreach ($this->db->query("SELECT `after` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `result` = 'new' AND LOWER(JSON_UNQUOTE(JSON_EXTRACT(`after`, '$.product_code.SKU'))) IN (" . implode(', ', array_map(fn (string $text): string => "'" . $this->db->escape($text) . "'", $texts)) . ") ORDER BY `row` DESC")->rows as $row) {
					$after = (array)json_decode($row['after'], true);
					$key = mb_strtolower(Writer::plain((string)$after['product_code']['SKU']), 'UTF-8');

					if (isset($rest[$key])) {
						$places[$key] ??= ['id' => 0, 'state' => $after, 'master' => (int)isset($after['master_id'])];
					}
				}
			}
		}

		return $places;
	}

	/**
	 * Options and values that variants need, and their main products do not have
	 *
	 * @param array<int, array<string, mixed>>             $states
	 * @param array<int, array<int, array<string, mixed>>> $wanted by main product
	 * @param array<int, int>                              $first  the first row that needs it, by main product
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} the main products again, and what happened
	 */
	private function extend(array $states, array $wanted, array $first): array {
		$changes = [];

		foreach ($wanted as $product_id => $pairs) {
			$left = self::choose($states[$product_id]['product_option'], $pairs)[1];

			if (!$left) {
				continue;
			}

			$options = [];

			foreach ($states[$product_id]['product_option'] as $option) {
				$options[$option['option_id']] ??= ['product_option_value' => array_map(static fn (array $value): array => ['product_option_value_id' => $value['product_option_value_id'], 'option_value_id' => $value['option_value_id']], $option['product_option_value'])] + $option;
			}

			foreach ($left as $pair) {
				$options[$pair['option_id']] ??= ['option_id' => $pair['option_id'], 'required' => 1, 'value' => '', 'product_option_value' => []];

				// The stock is that of the variants
				if ($pair['option_value_id'] && !in_array($pair['option_value_id'], array_column($options[$pair['option_id']]['product_option_value'], 'option_value_id'), true)) {
					$options[$pair['option_id']]['product_option_value'][] = ['option_value_id' => $pair['option_value_id'], 'subtract' => 0];
				}
			}

			$changes[$product_id] = ['product_option' => array_values($options)];
		}

		if (!$changes) {
			return [$states, []];
		}

		$records = [];

		foreach ($this->save($changes) as $product_id => $result) {
			$records[] = $this->followed($product_id, $result, $first[$product_id] ?? $first[$result['master_id']] ?? 0);

			if (isset($changes[$product_id])) {
				$states[$product_id]['product_option'] = $result['after']['product_option'] ?? $states[$product_id]['product_option'];
			}
		}

		return [$states, $records];
	}

	/**
	 * Which options and values of a main product these are
	 *
	 * @param array<int, array<string, mixed>> $options of the main product
	 * @param array<int, array<string, mixed>> $pairs   from Row::variant()
	 *
	 * @return array{0: array<int, string|array<int, string>>, 1: array<int, array<string, mixed>>} for the field variant, and the pairs
	 *                                                                                              that are not there
	 */
	private static function choose(array $options, array $pairs): array {
		$variant = $left = [];

		foreach ($pairs as $pair) {
			$found = false;

			foreach ($options as $option) {
				if ($option['option_id'] != $pair['option_id'] || !$option['product_option_id']) {
					continue;
				}

				if (!$pair['option_value_id']) {
					$variant[$option['product_option_id']] = $pair['text'];
					$found = true;
				}

				foreach ($option['product_option_value'] as $value) {
					if ($pair['option_value_id'] && $value['option_value_id'] == $pair['option_value_id'] && $value['product_option_value_id']) {
						$found = true;

						// Several of the checkboxes
						if ($option['type'] == 'checkbox') {
							$variant[$option['product_option_id']][] = (string)$value['product_option_value_id'];
						} else {
							$variant[$option['product_option_id']] = (string)$value['product_option_value_id'];
						}
					}
				}
			}

			if (!$found) {
				$left[] = $pair;
			}
		}

		return [$variant, $left];
	}

	/**
	 * Something more changed on a product of a row
	 *
	 * @param array<string, mixed> $before
	 * @param array<string, mixed> $after
	 */
	private function more(int $product_batch_row_id, array $before, array $after): void {
		$row = $this->db->query("SELECT `result`, `before`, `after` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_row_id` = '" . $product_batch_row_id . "'")->row;

		if (!$row) {
			return;
		}

		$before = (array)json_decode($row['before'] ?: '[]', true) + $before;
		$after += (array)json_decode($row['after'] ?: '[]', true);

		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch_row` SET `result` = IF(`result` = 'same', 'change', `result`), " . ($row['result'] == 'new' ? "" : "`before` = '" . $this->db->escape(ProductImport::encode($before)) . "', ") . "`after` = '" . $this->db->escape(ProductImport::encode($after)) . "' WHERE `product_batch_row_id` = '" . $product_batch_row_id . "'");
	}

	/**
	 * @param array<int, array<int, mixed>> $notes
	 * @param array<string, mixed>          $more  what else to keep in mind about the row
	 */
	private function note(int $product_batch_row_id, array $notes, array $more = []): void {
		$message = (array)json_decode($this->db->query("SELECT `message` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_row_id` = '" . $product_batch_row_id . "'")->row['message'] ?? '' ?: '[]', true);

		$message = $more + $message;

		if ($notes) {
			$message['notes'] = array_slice([...$message['notes'] ?? [], ...$notes], 0, 20);
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch_row` SET `message` = '" . $this->db->escape(ProductImport::encode($message)) . "' WHERE `product_batch_row_id` = '" . $product_batch_row_id . "'");
	}

	/*
	 * After the file
	 */

	/**
	 * Pictures from the web
	 */
	private function pictures(float $until): void {
		$rows = $this->db->query("SELECT `product_batch_row_id`, `product_id`, `pictures` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_batch_row_id` > '" . (int)$this->position['last'] . "' AND `pictures` != '' ORDER BY `product_batch_row_id` LIMIT " . self::PICTURES)->rows;

		if (!$rows) {
			$this->next();
			$this->import->mark($this->id, $this->position);

			return;
		}

		$library = new Picture();
		$wanted = $urls = [];

		foreach ($rows as $row) {
			$pictures = array_intersect_key((array)json_decode($row['pictures'], true), ['image' => 1, 'product_image' => 1]);

			foreach (array_merge((array)($pictures['image'] ?? []), $pictures['product_image'] ?? []) as $image) {
				if (Picture::isUrl($image)) {
					$urls[] = html_entity_decode($image, ENT_QUOTES, 'UTF-8');
				}
			}

			$wanted[(int)$row['product_batch_row_id']] = ['product_id' => (int)$row['product_id'], 'pictures' => $pictures];
		}

		$urls = array_unique($urls);
		$failed = array_intersect_key($this->position['failed'] ?? [], array_flip($urls));

		[$found, $wrong] = $library->fetchAll(array_diff($urls, array_keys($failed)), $until);

		$this->position['failed'] = $failed += $wrong;

		// Not all of them in the time that was left: the rest in the next step
		if (count($found) + count($failed) < count($urls)) {
			return;
		}

		$this->together(function () use ($wanted, $found, $failed): array {
			$changes = $rows = $records = [];

			foreach ($wanted as $product_batch_row_id => $entry) {
				$data = $notes = [];

				foreach ($entry['pictures'] as $part => $images) {
					foreach ((array)$images as $image) {
						if (!Picture::isUrl($image)) {
							$data[$part][] = $image;

							continue;
						}

						$url = html_entity_decode($image, ENT_QUOTES, 'UTF-8');

						if (isset($found[$url])) {
							$data[$part][] = Row::html($found[$url]);
						} else {
							$notes[] = ['', 'picture_' . ($failed[$url] ?? 'answer'), [mb_substr($url, 0, 200, 'UTF-8')]];
						}
					}
				}

				// One that did not come does not take away what is there
				if (isset($data['image'])) {
					$data['image'] = $data['image'][0];
				}

				if ($notes) {
					$this->note($product_batch_row_id, $notes);

					if (isset($entry['pictures']['product_image']) && !isset($data['image']) && isset($entry['pictures']['image']) && !empty($data['product_image'])) {
						$data['image'] = array_shift($data['product_image']);
					}
				}

				if ($data) {
					$changes[$entry['product_id']] = $data;
					$rows[$entry['product_id']] = $product_batch_row_id;
				}

				$this->position['last'] = $product_batch_row_id;
			}

			foreach ($this->save($changes) as $product_id => $result) {
				if (isset($rows[$product_id])) {
					$this->more($rows[$product_id], $result['before'], $result['after']);
				} else {
					$records[] = $this->followed($product_id, $result);
				}
			}

			// Counted once: there can be tens of thousands
			$this->position['fetch'] ??= (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `product_batch_row_id` >= '" . array_key_first($wanted) . "' AND `pictures` != ''")->row['total'];
			$this->position['fetched'] = ($this->position['fetched'] ?? 0) + count($wanted);

			$this->part($this->position['fetched'] / max(1, $this->position['fetch']));

			unset($this->position['failed']);

			return $records;
		});
	}

	/**
	 * Products that the file does not have, in the brands and categories that were chosen
	 */
	private function missing(): void {
		$where = [];

		if ($this->rules['brands']) {
			$where[] = "`p`.`manufacturer_id` IN (" . implode(', ', $this->rules['brands']) . ")";
		}

		if ($this->rules['categories']) {
			$where[] = "EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `p2c`.`product_id` = `p`.`product_id` AND `cp`.`path_id` IN (" . implode(', ', $this->rules['categories']) . "))";
		}

		// A file of which the shop had nothing says nothing about the others: it may be the wrong one, or have only the names of its columns
		if (!$this->position['last'] && !$this->db->query("SELECT `product_batch_row_id` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `row` > '0' AND `product_id` > '0' AND `result` NOT IN ('new', 'follow', 'missing') LIMIT 1")->num_rows) {
			$this->together(function (): array {
				$this->next();

				return [['result' => 'skip', 'notes' => [['', 'no_rest', []]]] + self::record(0)];
			});

			return;
		}

		$listed = fn (string $product): string => "EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_batch_row` `r` WHERE `r`.`product_batch_id` = '" . $this->id . "' AND `r`.`product_id` = " . $product . " AND `r`.`row` > '0' AND `r`.`result` NOT IN ('follow', 'missing'))";

		$rows = !$where ? [] : $this->db->query("SELECT `p`.`product_id`, `p`.`master_id` FROM `" . DB_PREFIX . "product` `p` WHERE `p`.`product_id` > '" . (int)$this->position['last'] . "' AND " . implode(" AND ", $where) . " AND NOT " . $listed("`p`.`product_id`") . " ORDER BY `p`.`product_id` LIMIT 200")->rows;

		if (!$rows) {
			$this->next();
			$this->import->mark($this->id, $this->position);

			return;
		}

		$ids = array_map('intval', array_column($rows, 'product_id'));
		$masters = array_unique(array_map(static fn (array $row): int => (int)$row['master_id'] ?: (int)$row['product_id'], $rows));

		// Main products of which a variant is in the file, and those that are in it themselves
		$with = array_flip(array_column($this->db->query("SELECT DISTINCT `s`.`master_id` FROM `" . DB_PREFIX . "product` `s` WHERE `s`.`master_id` IN (" . implode(', ', $masters) . ") AND " . $listed("`s`.`product_id`"))->rows, 'master_id'));
		$there = array_flip(array_column($this->db->query("SELECT DISTINCT `product_id` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $this->id . "' AND `row` > '0' AND `result` NOT IN ('follow', 'missing') AND `product_id` IN (" . implode(', ', $masters) . ")")->rows, 'product_id'));

		$changes = [];

		foreach ($rows as $row) {
			$master_id = (int)$row['master_id'];

			// A file with main products says nothing about their variants. One with variants says nothing about the main product.
			if ($master_id ? isset($there[$master_id]) && !isset($with[$master_id]) : isset($with[$row['product_id']])) {
				continue;
			}

			$changes[(int)$row['product_id']] = $this->rules['rest'] == 'stock' ? ['quantity' => 0] : ['status' => 0];
		}

		$this->together(function () use ($changes, $ids): array {
			$records = [];

			foreach ($this->save($changes) as $product_id => $result) {
				$records[] = ['result' => isset($changes[$product_id]) ? 'missing' : 'follow'] + $this->followed($product_id, $result);
			}

			$this->position['last'] = max($ids);

			$most = (int)($this->db->query("SELECT MAX(`product_id`) AS `most` FROM `" . DB_PREFIX . "product`")->row['most'] ?? 0);

			$this->part($this->position['last'] / max(1, $most));

			return $records;
		});
	}
}
