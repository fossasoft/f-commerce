<?php
namespace Fcommerce\System\Library;

use Fcommerce\System\Library\Import\Fields;
use Fcommerce\System\Library\Import\Row;
use Fcommerce\System\Library\Import\Writer;

/**
 * Class ProductExport
 *
 * Products as a file that ProductImport reads: all fields in all languages, and each variant in a row of its own after its main product. A
 * cell of a variant is empty when it follows its main product. Importing the same file again changes nothing.
 *
 * $export = new \Fcommerce\System\Library\ProductExport($this->registry);
 * $file = $export->write($export->ids(), 'xlsx'); // a temporary file: send it, then delete it
 */
class ProductExport {
	/**
	 * Products that are read together
	 */
	private const PIECE = 200;
	/**
	 * What Excel takes in a cell
	 */
	private const CELL = 32000;
	/**
	 * How many texts are too long for Excel. Their cells are empty, so that the import leaves them alone.
	 */
	public int $long = 0;
	private \Fcommerce\System\Engine\Registry $registry;
	private object $db;
	private Fields $fields;
	private Writer $writer;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->fields = new Fields($registry);
		$this->writer = new Writer($registry, $this->fields);
	}

	/**
	 * All products
	 *
	 * @return array<int, int>
	 */
	public function ids(): array {
		return $this->order(array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product`")->rows, 'product_id'));
	}

	/**
	 * Main products by their number, each one with its variants after it
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return array<int, int>
	 */
	public function order(array $product_ids): array {
		$product_ids = array_map('intval', $product_ids);
		$ids = [];

		foreach (array_chunk($product_ids, 5000) as $piece) {
			foreach ($this->db->query("SELECT `product_id`, `master_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(',', $piece) . ")")->rows as $row) {
				$ids[] = [(int)$row['master_id'] ?: (int)$row['product_id'], (int)(bool)$row['master_id'], (int)$row['product_id']];
			}
		}

		sort($ids);

		return array_column($ids, 2);
	}

	/**
	 * @param array<int, int>    $product_ids from ids() or order()
	 * @param string             $kind        xlsx or csv
	 * @param array<int, string> $groups      some of Fields::GROUPS, or nothing for all. How the products are found is always there.
	 *
	 * @return string path of a temporary file
	 */
	public function write(array $product_ids, string $kind = 'xlsx', array $groups = []): string {
		$columns = $this->columns($groups);

		return $this->save($this->rows($product_ids, $columns), $columns, $kind);
	}

	/**
	 * Two products that show how the columns are filled in
	 *
	 * @param array<int, array<string, mixed>> $rows field, or field:arg => value
	 */
	public function example(array $rows, string $kind = 'xlsx'): string {
		$columns = array_values(array_filter($this->columns([]), static fn (array $column): bool => $column['field'] != 'id'));

		$lines = array_map(function (array $row) use ($columns): array {
			return array_map(fn (array $column): mixed => $column['language'] === '' || $column['language'] == $this->fields->language() ? $row[$column['field'] . ($column['arg'] === '' ? '' : ':' . $column['arg'])] ?? '' : '', $columns);
		}, $rows);

		return $this->save($lines, $columns, $kind);
	}

	/**
	 * @param array<int, string> $groups
	 *
	 * @return array<int, array{field: string, arg: string, language: string}>
	 */
	private function columns(array $groups): array {
		$columns = [];

		foreach (Fields::FIELDS as $field => $setting) {
			if (($groups && $setting['group'] != 'find' && !in_array($setting['group'], $groups, true)) || $field == 'attribute') {
				continue;
			}

			foreach (($setting['arg'] ?? '') == 'code' ? $this->fields->codes() : [''] as $arg) {
				foreach (empty($setting['language']) ? [''] : array_keys($this->fields->languages()) as $language) {
					$columns[] = ['field' => $field, 'arg' => $arg, 'language' => (string)$language];
				}
			}
		}

		return $columns;
	}

	/**
	 * @param iterable<int, array<int, mixed>>                                 $rows
	 * @param array<int, array{field: string, arg: string, language: string}> $columns
	 */
	private function save(iterable $rows, array $columns, string $kind): string {
		$titles = array_map(static fn (array $column): string => Fields::title($column['field'], $column['arg'], $column['language']), $columns);

		if ($kind == 'csv') {
			$file = (string)tempnam(sys_get_temp_dir(), 'fcx');
			$handle = fopen($file, 'w');

			if (!$handle) {
				throw new \RuntimeException('Could not write a temporary file.');
			}

			// So that Excel knows which letters these are
			fwrite($handle, "\xEF\xBB\xBF");
			fputcsv($handle, $titles, ';', '"', '');

			foreach ($rows as $row) {
				fputcsv($handle, array_map([self::class, 'cell'], $row), ';', '"', '');
			}

			fclose($handle);

			return $file;
		}

		$sheet = new Spreadsheet('Products');

		$sheet->row($titles, true);

		foreach ($rows as $row) {
			foreach ($row as $i => $cell) {
				if (is_string($cell) && mb_strlen($cell, 'UTF-8') > self::CELL) {
					$row[$i] = '';
					$this->long++;
				}
			}

			$sheet->row($row);
		}

		return $sheet->save();
	}

	/**
	 * A text that Excel would take for a formula gets a ' in front. The import takes it away again.
	 */
	public static function cell(mixed $cell): string {
		if (is_int($cell) || is_float($cell)) {
			return Writer::number($cell);
		}

		return preg_match('/^[=+\-@\t\r]/', (string)$cell) ? "'" . $cell : (string)$cell;
	}

	/**
	 * @param array<int, int>                                                  $product_ids
	 * @param array<int, array{field: string, arg: string, language: string}> $columns
	 *
	 * @return \Generator<int, array<int, mixed>>
	 */
	private function rows(array $product_ids, array $columns): \Generator {
		$change = new ProductChange($this->registry);
		$languages = $this->fields->languages();
		$parts = [];

		foreach ($columns as $column) {
			$field = $column['field'];
			$part = $field == 'related' ? 'product_related' : explode('.', Row::key($field), 2)[0];

			if (str_starts_with($part, 'product_')) {
				$parts[$part] = $part;
			}
		}

		foreach (array_chunk($product_ids, self::PIECE) as $piece) {
			$states = $change->read($piece, array_values($parts));

			// How others name them: by model, or by number when it is not clear which one a model means
			$masters = array_unique(array_filter(array_column($states, 'master_id')));
			$mains = $change->read($masters, ['product_option', 'product_code']);
			$names = [];
			$related = array_unique(array_merge($masters, ...array_column($states, 'product_related')));

			if ($related) {
				$models = array_column($this->db->query("SELECT `product_id`, `model` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(',', $related) . ")")->rows, 'model', 'product_id');
				$found = [];

				// The import looks for it among the codes too: one product may have as SKU what another one has as model
				foreach (['model', ...$this->fields->codes()] as $match) {
					foreach ($change->findAll($match, array_values($models)) as $value => $ids) {
						$found[$value] = array_values(array_unique([...$found[$value] ?? [], ...$ids]));
					}
				}

				foreach ($models as $product_id => $model) {
					$plain = Writer::plain($model);

					$names[$product_id] = ($found[fc_strtolower($model)] ?? []) === [(int)$product_id] && $plain !== '' && $plain[0] != '#' ? $plain : '#' . $product_id;
				}
			}

			foreach ($piece as $product_id) {
				$state = $states[$product_id] ?? [];

				if ($state) {
					yield array_map(fn (array $column): mixed => $this->value($state, $mains[$state['master_id']] ?? [], $column['field'], $column['arg'], $languages[$column['language']] ?? 0, $names), $columns);
				}
			}
		}
	}

	/**
	 * One cell
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $main  of a variant
	 * @param array<int, string>   $names how other products are called
	 */
	private function value(array $state, array $main, string $field, string $arg, int $language_id, array $names): mixed {
		$text = static fn (mixed $value): string => Writer::plain((string)$value);

		// Follows its main product
		if ($state['master_id'] && !$this->own($state, $main, $field, $arg, $language_id)) {
			return '';
		}

		if ($field == 'sale_price' || $field == 'sale_start' || $field == 'sale_end' || $field == 'discounts') {
			[$sale, $others] = $this->writer->sale($state['product_discount']);

			if ($field == 'discounts') {
				return $this->writer->discounts($others);
			}

			if (!$sale) {
				return '';
			}

			if ($field == 'sale_price') {
				return $sale['type'] == 'F' ? (float)$sale['price'] : Writer::amount($sale);
			}

			$date = $sale[$field == 'sale_start' ? 'date_start' : 'date_end'];

			return $date == '0000-00-00' ? '' : $date;
		}

		return match ($field) {
			'id'              => $state['product_id'],
			'code'            => $text($state['product_code'][$arg] ?? ''),
			'main'            => $state['master_id'] ? $names[$state['master_id']] ?? '#' . $state['master_id'] : '',
			'variant'         => $state['master_id'] ? $this->writer->variant($state['variant'], $main['product_option'] ?? []) : '',
			'name', 'description', 'tag', 'meta_title', 'meta_description', 'meta_keyword' => $text($state['product_description'][$language_id][$field] ?? ''),
			'seo_url'         => $text($state['product_seo_url'][0][$language_id] ?? ''),
			'price', 'weight', 'length', 'width', 'height' => (float)$state[$field],
			'contents'        => (float)$state['contents'] ?: '',
			'quantity', 'minimum', 'points', 'sort_order', 'status', 'subtract', 'shipping' => $state[$field],
			'tax_class'       => $this->writer->one('tax_class', $state['tax_class_id']),
			'stock_status'    => $this->writer->one('stock_status', $state['stock_status_id']),
			'weight_class'    => $this->writer->one('weight_class', $state['weight_class_id']),
			'length_class'    => $this->writer->one('length_class', $state['length_class_id']),
			'brand'           => $this->writer->one('brand', $state['manufacturer_id']),
			'date_available'  => $state['date_available'] == '0000-00-00' ? '' : $state['date_available'],
			'categories'      => $this->writer->several('category', $state['product_category']),
			'filters'         => $this->writer->several('filter', $state['product_filter']),
			'stores'          => $this->writer->stores($state['product_store']),
			'related'         => implode('; ', array_map(static fn (int $id): string => \Fcommerce\System\Library\Import\Cells::escape($names[$id] ?? '#' . $id), $state['product_related'])),
			'images'          => Writer::images($state['product_image']),
			'options'         => $this->writer->options($state['product_option']),
			'attributes'      => $this->writer->attributes($state['product_attribute'], $language_id),
			'maker'           => $this->writer->one('contact', $state['product_safety']['maker_id']),
			'responsible'     => $this->writer->one('contact', $state['product_safety']['responsible_id']),
			'batch'           => $text($state['product_safety']['batch']),
			'warnings'        => implode('; ', $state['product_safety']['warnings']),
			'warning_text'    => $text($state['product_safety']['description'][$language_id]['warning'] ?? ''),
			'safety_exempt'   => $state['product_safety']['exempt'],
			'guarantee_years' => $state['product_safety']['guarantee_years'] ?: '',
			default           => $text($state[$field] ?? '')
		};
	}

	/**
	 * Does a variant have this by itself?
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $main
	 */
	private function own(array $state, array $main, string $field, string $arg, int $language_id): bool {
		if (in_array($field, ['id', 'model', 'main', 'variant', 'quantity', 'seo_url'], true)) {
			return true;
		}

		$key = explode('.', Row::key($field, $arg, $language_id));

		// The form copies the codes of the main product
		if ($field == 'code') {
			return !empty($state['override']['product_code']) || ($state['product_code'][$arg] ?? '') !== ($main['product_code'][$arg] ?? '');
		}

		if ($key[0] == 'product_option' || $key[0] == 'product_safety') {
			return false;
		}

		return $key[0] == 'product_description' ? !empty($state['override']['product_description'][$language_id][$field]) : !empty($state['override'][$field == 'related' ? 'product_related' : $key[0]]);
	}
}
