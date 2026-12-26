<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\Builder\Html;
use Fcommerce\System\Library\Picture;
use Fcommerce\System\Library\ProductChange;
use Fcommerce\System\Library\ProductNames;
use Fcommerce\System\Library\ProductSafety;
use Fcommerce\System\Library\Seo;
use Fcommerce\System\Library\UnitPrice;

/**
 * Class Row
 *
 * Makes the fields of ProductChange out of the cells of a row, with the rules of the import. It saves nothing: a brand or category that is
 * missing gets a number below 0, and real() adds it when the row is saved.
 *
 * What is wrong is a list of [name of the column, code, more words]. The texts are error_* of catalog/import.
 *
 * @package Fcommerce\System\Library\Import
 */
class Row {
	/**
	 * What is one column of the table product, and how it is written
	 */
	private const SIMPLE = ['quantity' => 'whole', 'minimum' => 'whole', 'points' => 'whole', 'sort_order' => 'whole', 'subtract' => 'bool', 'shipping' => 'bool', 'status' => 'bool', 'length' => 'number', 'width' => 'number', 'height' => 'number'];
	/**
	 * What is found by its name: kind and column
	 */
	private const NAMED = ['brand' => ['brand', 'manufacturer_id'], 'stock_status' => ['stock_status', 'stock_status_id'], 'weight_class' => ['weight_class', 'weight_class_id'], 'length_class' => ['length_class', 'length_class_id']];
	/**
	 * Numbers below 0 => what they stand for: kind, name and what it is in
	 *
	 * @var array<int, array{0: string, 1: array<int, string>|string, 2: int}>
	 */
	public array $missing = [];
	/**
	 * The same the other way round, to find them
	 *
	 * @var array<string, int>
	 */
	private array $places = [];
	/**
	 * What was added: kind and name
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public array $added = [];
	private \Fcommerce\System\Engine\Registry $registry;
	private Fields $fields;
	private ProductNames $names;
	private ProductChange $change;
	/**
	 * @var array<string, mixed>
	 */
	private array $rules;
	/**
	 * @var array<string, array<int, string>>
	 */
	private array $words;
	/**
	 * @var array<string, string>
	 */
	private array $units;
	private int $group;
	/**
	 * @var array<int, array{0: float, 1: float}>
	 */
	private array $taxes = [];
	private ?\Fcommerce\System\Library\Cart\Tax $tax = null;
	private Picture $picture;
	/**
	 * @var array<int, array<int, mixed>>
	 */
	private array $errors = [];
	/**
	 * @var array<int, array<int, mixed>>
	 */
	private array $notes = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 * @param Fields                            $fields
	 * @param ProductChange                     $change
	 * @param array<string, mixed>              $rules    see ProductImport::RULES
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry, Fields $fields, ProductChange $change, array $rules) {
		$this->registry = $registry;
		$this->fields = $fields;
		$this->change = $change;
		$this->rules = $rules;
		$this->names = new ProductNames($registry);
		$this->picture = new Picture();
		$this->words = $fields->words();
		$this->units = $fields->units();
		$this->group = (int)$registry->get('config')->get('config_customer_group_id');
	}

	/**
	 * The fields of a product, or of a variant when $main is there
	 *
	 * @param array<int, array<string, mixed>> $cells  what ProductImport::cells() gives
	 * @param array<string, mixed>             $state  the product now, or nothing for a new one
	 * @param array<string, mixed>             $main   the main product of a variant, as far as it is there
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, array<int, mixed>>, 2: array<int, array<int, mixed>>, 3: array<string, string>}
	 *         fields, errors, notes, and which column each field came from
	 */
	public function build(array $cells, array $state, array $main = []): array {
		$this->errors = $this->notes = [];

		$data = $from = $sale = $said = [];
		$variant = $main || !empty($state['master_id']);
		$simple = self::SIMPLE;

		foreach ($cells as $cell) {
			['field' => $field, 'arg' => $arg, 'language_id' => $language_id, 'cell' => $raw, 'title' => $title] = $cell;

			$text = Cells::text($raw);
			$key = self::key($field, $arg, $language_id);

			// A value for all rows is for those that say nothing
			if ($key === '' || ($cell['when'] == 'new' && $state) || (!empty($cell['fixed']) && isset($said[$field . '|' . $arg . '|' . $language_id]))) {
				continue;
			}

			// The rest a variant has from its main product, and that has the value already
			if ($variant && !empty($cell['fixed']) && !in_array(explode('.', $key)[0], ['quantity', 'product_safety'], true)) {
				continue;
			}

			if ($text !== '') {
				$said[$field . '|' . $arg . '|' . $language_id] = true;
			}

			if (preg_match(Cells::FAULT, $text)) {
				$this->error($title, self::fault($text), $text);

				continue;
			}

			if ($text === '') {
				if ($this->rules['empty'] != 'clear' || !$this->fields->all()[$field]['clear'] || !$state) {
					continue;
				}

				// Empty for a variant is: the same as the main product
				if ($variant && !str_starts_with($key, 'product_code') && !str_starts_with($key, 'product_safety')) {
					$this->follow($data, $key);

					continue;
				}
			}

			$from[$key] ??= $title;

			if (isset($simple[$field])) {
				$this->simple($data, $field, $simple[$field], $raw, $title);
			} elseif (isset(self::NAMED[$field])) {
				[$kind, $column] = self::NAMED[$field];

				$id = $text === '' ? 0 : (str_ends_with($kind, '_class') && ($unit = $this->unit($kind, $text)) > 0 ? $unit : $this->find($kind, $text, $title));

				if ($id !== null) {
					$data[$column] = $id;
				}
			} else {
				switch ($field) {
					case 'model':
						$data['model'] = self::html($text);
						break;
					case 'location':
						$data['location'] = self::html($text);
						break;
					case 'code':
						// Excel shows long numbers like this, and saves them like this in a text file
						if (Cells::isShortened($text)) {
							$this->error($title, 'shortened', $text);
						} else {
							$data['product_code'][$arg] = self::html(Cells::gtin($arg, $text));
						}
						break;
					case 'name':
					case 'tag':
					case 'meta_title':
					case 'meta_description':
					case 'meta_keyword':
						$data['product_description'][$language_id][$field] = self::html((string)preg_replace('/\s*[\r\n]+\s*/', ' ', $text));
						break;
					case 'description':
						$data['product_description'][$language_id]['description'] = $this->description($text, (string)($state['product_description'][$language_id]['description'] ?? ''));
						break;
					case 'seo_url':
						$data['product_seo_url'][0][$language_id] = fc_validate_path($text) ? $text : Seo::slug($text);
						break;
					case 'date_available':
						$date = Cells::date($raw, $this->rules['dates']);

						if ($date === null) {
							$this->error($title, 'date', $text);
						} else {
							$data['date_available'] = $date;
						}
						break;
					case 'price':
						$number = $this->number($raw, $title);

						if ($number !== null) {
							$data['price'] = $number;
						}
						break;
					case 'sale_price':
					case 'sale_start':
					case 'sale_end':
						$sale[$field] = [$raw, $title];
						break;
					case 'discounts':
						$discounts = $this->discounts($text, $title);

						if ($discounts !== null) {
							$data['discounts'] = $discounts;
						}
						break;
					case 'tax_class':
						$id = $text === '' ? 0 : $this->taxClass($text, $title);

						if ($id !== null) {
							$data['tax_class_id'] = $id;
						}
						break;
					case 'categories':
						$data['product_category'] = $this->several('category', $text, $title);
						break;
					case 'filters':
						$data['product_filter'] = $this->several('filter', $text, $title);
						break;
					case 'stores':
						$data['product_store'] = $this->stores($text, $title);
						break;
					case 'image':
						$data['image'] = $text === '' ? '' : self::html($this->picture($text, $title));
						break;
					case 'images':
						$data['product_image'] = array_map(fn (string $image): string => self::html($this->picture($image, $title)), self::pictures($text));
						break;
					case 'options':
						$data['product_option'] = $this->options($text, $title, $state['product_option'] ?? []);
						break;
					case 'attribute':
						$id = $this->find('attribute', Cells::path($arg), $title);

						if ($id !== null) {
							$data['product_attribute'][$id][$language_id] = self::html($text);
						}
						break;
					case 'attributes':
						$this->attributes($data, $text, $language_id, $title, $state);
						break;
					case 'weight':
						$this->weight($data, $raw, $title);
						break;
					case 'contents':
						$this->contents($data, $raw, $title);
						break;
					case 'contents_unit':
						$unit = $this->units[mb_strtolower($text, 'UTF-8')] ?? '';

						if ($unit === '') {
							$this->error($title, 'unit', $text, implode(', ', array_keys(UnitPrice::UNITS)));
						} else {
							$data['contents_unit'] = $unit;
						}
						break;
					case 'maker':
					case 'responsible':
						$id = $text === '' ? 0 : $this->find('contact', $text, $title);

						if ($id !== null) {
							$data['product_safety'][$field . '_id'] = $id;
						}
						break;
					case 'batch':
						$data['product_safety']['batch'] = self::html($text);
						break;
					case 'warnings':
						$codes = array_map('strtolower', Cells::split($text, ';,|'));

						if ($wrong = array_diff($codes, ProductSafety::WARNINGS)) {
							$this->error($title, 'warning', implode(', ', $wrong), implode(', ', ProductSafety::WARNINGS));
						} else {
							$data['product_safety']['warnings'] = array_values(array_intersect(ProductSafety::WARNINGS, $codes));
						}
						break;
					case 'warning_text':
						$data['product_safety']['description'][$language_id]['warning'] = self::html($text);
						break;
					case 'safety_exempt':
						$exempt = Cells::bool($raw, $this->words);

						if ($exempt === null) {
							$this->error($title, 'bool', $text);
						} else {
							$data['product_safety']['exempt'] = (int)$exempt;
						}
						break;
					case 'guarantee_years':
						$years = $text === '' ? 0.0 : Cells::number($raw, $this->rules['decimal']);

						if ($years === null || $years < 0 || $years > 99 || floor($years) != $years) {
							$this->error($title, 'whole', $text);
						} else {
							$data['product_safety']['guarantee_years'] = (int)$years;
						}
						break;
				}
			}
		}

		$this->prices($data, $sale, $state, $main);

		// Without a column for the main picture it is the first of the others
		if (isset($data['product_image']) && $data['product_image'] && !isset($from['image']) && !array_filter($cells, static fn (array $cell): bool => $cell['field'] == 'image')) {
			$data['image'] = array_shift($data['product_image']);
		}

		// The details of a variant are on its main product
		if ($variant) {
			unset($data['product_safety'], $data['product_option']);
		}

		// So many grams and no word about it: the unit it has, or none
		if (isset($data['contents']) && !isset($data['contents_unit'])) {
			$data['contents_unit'] = (float)$data['contents'] > 0 ? $state['contents_unit'] ?? '' : '';
		}

		return [$data, $this->errors, $this->notes, $from];
	}

	/**
	 * What a variant is made of, or what it needs: pairs of an option and a value
	 *
	 * @return ?array<int, array<string, mixed>> option_id, option_value_id (0 for a text), text and names, or null when something is wrong
	 */
	public function variant(string $text, string $title): ?array {
		$this->errors = [];
		$pairs = [];

		foreach (Cells::variant($text) as [$option, $value]) {
			if ($option === '' || $value === '') {
				$this->error($title, 'variant', $text);

				return null;
			}

			$option_id = $this->find('option', [$option], $title);

			if ($option_id === null) {
				return null;
			}

			$type = $option_id < 0 ? 'select' : $this->change->optionTypes()[$option_id] ?? '';
			$choice = in_array($type, ['select', 'radio', 'checkbox'], true);

			// Only of checkboxes a variant can have several
			if ($type != 'checkbox' && in_array($option_id, array_column($pairs, 'option_id'), true)) {
				$this->error($title, 'variant', $text);

				return null;
			}

			$option_value_id = $choice ? $this->find('option_value', [$value], $title, $option_id) : 0;

			if ($option_value_id === null) {
				return null;
			}

			$pairs[] = ['option_id' => $option_id, 'option_value_id' => $option_value_id, 'text' => self::html($value), 'names' => $option . ': ' . $value];
		}

		return $pairs;
	}

	/**
	 * @return array<int, array<int, mixed>> of the last variant()
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Add what is missing, and put its real number in the place of the one below 0
	 *
	 * @param array<int|string, mixed> $data
	 *
	 * @return array<int|string, mixed>
	 */
	public function real(array $data): array {
		foreach (['manufacturer_id'] as $key) {
			if (($data[$key] ?? 0) < 0) {
				$data[$key] = $this->make($data[$key]);
			}
		}

		foreach (['product_category', 'product_filter'] as $key) {
			if (isset($data[$key])) {
				$data[$key] = array_map([$this, 'make'], $data[$key]);
			}
		}

		if (isset($data['product_attribute'])) {
			$attributes = [];

			foreach ($data['product_attribute'] as $id => $texts) {
				$attributes[$this->make($id)] = $texts;
			}

			$data['product_attribute'] = $attributes;
		}

		foreach ($data['product_option'] ?? [] as $i => $option) {
			$data['product_option'][$i]['option_id'] = $this->make($option['option_id']);

			foreach ($option['product_option_value'] ?? [] as $j => $value) {
				$data['product_option'][$i]['product_option_value'][$j]['option_value_id'] = $this->make($value['option_value_id']);
			}
		}

		return $data;
	}

	/**
	 * The same for one number
	 */
	public function make(int $id): int {
		if ($id >= 0 || !isset($this->missing[$id])) {
			return max(0, $id);
		}

		[$kind, $name, $parent] = $this->missing[$id];

		$parent = $this->make($parent);
		$made = $this->names->find($kind, $name, $parent);

		if ($made <= 0) {
			$made = max(0, $this->names->add($kind, $name, $parent));

			$this->added[] = [$kind, is_array($name) ? implode(' > ', $name) : $name];
			$this->change->forget();
		}

		return $made;
	}

	/**
	 * What was added is not there after all: the database took it back
	 *
	 * @return void
	 */
	public function forget(): void {
		$this->missing = $this->added = $this->places = [];
		$this->names->forget();
	}

	/**
	 * Without the numbers below 0, for ProductChange::check()
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	public static function known(array $data): array {
		if (($data['manufacturer_id'] ?? 0) < 0) {
			unset($data['manufacturer_id']);
		}

		foreach (['product_category', 'product_filter', 'product_related'] as $key) {
			if (isset($data[$key])) {
				$data[$key] = array_filter($data[$key], static fn (int $id): bool => $id > 0);
			}
		}

		if (isset($data['product_attribute'])) {
			$data['product_attribute'] = array_filter($data['product_attribute'], static fn (int $id): bool => $id > 0, ARRAY_FILTER_USE_KEY);
		}

		foreach ($data['product_option'] ?? [] as $option) {
			if ($option['option_id'] < 0 || array_filter($option['product_option_value'] ?? [], static fn (array $value): bool => $value['option_value_id'] < 0)) {
				unset($data['product_option']);

				break;
			}
		}

		return $data;
	}

	/**
	 * Which entry of the data a field goes to, such as product_description.1.name. Nothing for those that are no data.
	 */
	public static function key(string $field, string $arg = '', int $language_id = 0): string {
		return match ($field) {
			'id', 'main', 'variant', 'related' => '',
			'code' => 'product_code.' . $arg,
			'name', 'description', 'tag', 'meta_title', 'meta_description', 'meta_keyword' => 'product_description.' . $language_id . '.' . $field,
			'seo_url' => 'product_seo_url.0.' . $language_id,
			'sale_price', 'sale_start', 'sale_end', 'discounts' => 'product_discount',
			'tax_class' => 'tax_class_id',
			'brand' => 'manufacturer_id',
			'stock_status', 'weight_class', 'length_class' => $field . '_id',
			'categories' => 'product_category',
			'filters' => 'product_filter',
			'stores' => 'product_store',
			'images' => 'product_image',
			'options' => 'product_option',
			'attribute', 'attributes' => 'product_attribute',
			'maker', 'responsible', 'batch', 'warnings', 'warning_text', 'safety_exempt', 'guarantee_years' => 'product_safety',
			default => isset(Fields::FIELDS[$field]) ? $field : ''
		};
	}

	/**
	 * Pictures of a cell. Suppliers part addresses with commas or spaces too.
	 *
	 * @return array<int, string>
	 */
	public static function pictures(string $text): array {
		$pictures = [];

		foreach (Cells::split((string)preg_replace('#[,\s]+(?=https?://)#i', ';', $text), ';|') as $part) {
			$pictures[] = Cells::unescape($part);
		}

		return $pictures;
	}

	/**
	 * Letters the way the form saves them
	 */
	public static function html(string $text): string {
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * What is wrong with a cell that has a fault of Excel in it
	 */
	public static function fault(string $text): string {
		return $text === Cells::FORMULA ? 'formula' : 'fault';
	}

	/**
	 * Forget what was going to be added after the first ones, for a row that is left out
	 */
	public function cut(int $count): void {
		while (count($this->missing) > $count) {
			array_pop($this->missing);
		}
	}

	private function error(string $title, string $code, string ...$words): void {
		$this->errors[] = [$title, $code, array_map(static fn (string $word): string => mb_substr($word, 0, 200, 'UTF-8'), $words)];
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function follow(array &$data, string $key): void {
		$part = explode('.', $key);

		if ($part[0] == 'product_description') {
			$data['follow'][$part[0]][(int)$part[1]][$part[2]] = 1;
		} else {
			$data['follow'][$part[0]] = 1;
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function simple(array &$data, string $field, string $kind, mixed $raw, string $title): void {
		if ($kind == 'bool') {
			$value = Cells::bool($raw, $this->words);

			if ($value === null) {
				$this->error($title, 'bool', Cells::text($raw));
			} else {
				$data[$field] = (int)$value;
			}

			return;
		}

		$number = Cells::text($raw) === '' ? 0.0 : Cells::number($raw, $this->rules['decimal']);

		if ($number === null) {
			$this->error($title, 'number', Cells::text($raw));
		} elseif ($kind == 'whole' && floor($number) != $number) {
			$this->error($title, 'whole', Cells::text($raw));
		} elseif ($kind == 'whole' && abs($number) > 2147483647) {
			$this->error($title, 'high', Cells::text($raw));
		} else {
			$data[$field] = $kind == 'whole' ? (int)$number : $number;
		}
	}

	private function number(mixed $raw, string $title): ?float {
		$number = Cells::number($raw, $this->rules['decimal']);

		if ($number === null || $number < 0) {
			$this->error($title, 'number', Cells::text($raw));

			return null;
		}

		return $number;
	}

	/**
	 * Something by its name. When there is none it is added later, or it is an error.
	 *
	 * @param array<int, string>|string $name
	 */
	private function find(string $kind, array|string $name, string $title, int $parent = 0): ?int {
		$text = is_array($name) ? implode(' > ', $name) : $name;
		$id = $parent < 0 ? 0 : $this->names->find($kind, $name, $parent);

		if ($id > 0) {
			return $id;
		}

		if ($id < 0) {
			$this->error($title, 'several', $text);

			return null;
		}

		if ($this->rules['missing'] != 'create' || !isset(ProductNames::ADD[$kind])) {
			$this->error($title, isset(ProductNames::ADD[$kind]) ? 'missing' : 'missing_here', $text);

			return null;
		}

		// Somebody who may not add brands does not add them with a file either
		if (!in_array($kind, $this->rules['create'], true)) {
			$this->error($title, 'no_right', $text);

			return null;
		}

		$wanted = [$kind, $name, $parent];
		$same = static fn (array $entry): string => mb_strtolower($entry[0] . '|' . $entry[2] . '|' . implode(' > ', (array)$entry[1]), 'UTF-8');
		$key = $same($wanted);

		// Those that the steps before this one found
		if (!$this->places) {
			$this->places = array_flip(array_map($same, $this->missing));
		}

		$number = $this->places[$key] ?? 0;

		// The list is cut again after a row that is left out
		if (!isset($this->missing[$number]) || $same($this->missing[$number]) !== $key) {
			$number = -count($this->missing) - 1;

			$this->missing[$number] = $wanted;
			$this->places[$key] = $number;
		}

		return $number;
	}

	/**
	 * @return array<int, int>
	 */
	private function several(string $kind, string $text, string $title): array {
		$ids = [];

		foreach (Cells::split($text, $this->rules['list']) as $part) {
			$path = Cells::path($part, $this->rules['path']);
			$id = $path ? $this->find($kind, $path, $title) : null;

			if ($id !== null) {
				$ids[] = $id;
			}
		}

		return array_values(array_unique($ids));
	}

	/**
	 * @return array<int, int>
	 */
	private function stores(string $text, string $title): array {
		$ids = [];
		$first = html_entity_decode((string)$this->registry->get('config')->get('config_name'), ENT_QUOTES, 'UTF-8');

		foreach (Cells::split($text, $this->rules['list']) as $part) {
			$name = Cells::unescape($part);

			if (in_array(mb_strtolower($name, 'UTF-8'), ['0', 'default', mb_strtolower($first, 'UTF-8')], true)) {
				$ids[] = 0;
			} elseif (($id = $this->find('store', $name, $title)) !== null) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * By its name, or by its percentage: 24
	 */
	private function taxClass(string $text, string $title): ?int {
		$number = Cells::number(rtrim($text, '% '), $this->rules['decimal']);

		if ($this->names->find('tax_class', $text) || $number === null) {
			return $this->find('tax_class', $text, $title);
		}

		if ($number == 0.0) {
			return 0;
		}

		$found = [];

		foreach ($this->registry->get('db')->query("SELECT `tax_class_id` FROM `" . DB_PREFIX . "tax_class` ORDER BY `tax_class_id`")->rows as $row) {
			[$percent, $fixed] = $this->tax((int)$row['tax_class_id']);

			if (abs($percent - $number) < 0.001 && !$fixed) {
				$found[] = (int)$row['tax_class_id'];
			}
		}

		if (count($found) != 1) {
			$this->error($title, $found ? 'several_taxes' : 'no_tax', $text);

			return null;
		}

		return $found[0];
	}

	/**
	 * What a tax class adds in the country of the shop
	 *
	 * @return array{0: float, 1: float} percent and a fixed amount
	 */
	private function tax(int $tax_class_id): array {
		if (isset($this->taxes[$tax_class_id])) {
			return $this->taxes[$tax_class_id];
		}

		if (!$this->tax) {
			$config = $this->registry->get('config');

			$this->tax = new \Fcommerce\System\Library\Cart\Tax($this->registry);

			foreach (['setStoreAddress', 'setShippingAddress', 'setPaymentAddress'] as $method) {
				$this->tax->{$method}((int)$config->get('config_country_id'), (int)$config->get('config_zone_id'), (string)$config->get('config_postcode'));
			}
		}

		$rates = $tax_class_id ? $this->tax->getRates(100, $tax_class_id) : [];
		$sum = static fn (string $type): float => array_sum(array_map(static fn (array $rate): float => (float)$rate['rate'], array_filter($rates, static fn (array $rate): bool => $rate['type'] == $type)));

		return $this->taxes[$tax_class_id] = [$sum('P'), $sum('F')];
	}

	/**
	 * The rules for prices: how much more, rounded, and without the VAT that is in it
	 */
	private function price(float $price, int $tax_class_id, bool $fixed = true): float {
		if ((float)$this->rules['percent'] != 0.0) {
			$price *= 1 + (float)$this->rules['percent'] / 100;
		}

		$step = $this->rules['round'];

		if ($step !== '' && $price > 0) {
			if (str_starts_with($step, '.')) {
				// Up to the next price that ends like this
				$end = (float)('0' . $step);
				$price = ceil(round($price - $end, 6)) + $end;
			} else {
				$price = round($price / (float)$step) * (float)$step;
			}
		}

		if ($this->rules['tax'] == 'with') {
			[$percent, $more] = $this->tax($tax_class_id);

			$price = max(0.0, ($price - ($fixed ? $more : 0.0)) / (1 + $percent / 100));
		}

		return round($price, 4);
	}

	/**
	 * Price, sale price and discounts, when all is known that they depend on
	 *
	 * @param array<string, mixed>                       $data
	 * @param array<string, array{0: mixed, 1: string}>  $sale
	 * @param array<string, mixed>                       $state
	 * @param array<string, mixed>                       $main
	 */
	private function prices(array &$data, array $sale, array $state, array $main): void {
		$tax_class_id = (int)($data['tax_class_id'] ?? $state['tax_class_id'] ?? $main['tax_class_id'] ?? 0);

		if (isset($data['price'])) {
			$data['price'] = $this->price($data['price'], $tax_class_id);
		}

		if (!$sale && !isset($data['discounts'])) {
			return;
		}

		$have = $state['product_discount'] ?? $main['product_discount'] ?? [];
		$place = null;

		// The sale price of everybody has columns of its own
		foreach ($have as $i => $row) {
			if ($place === null && self::isSale($row, $this->group)) {
				$place = $i;
			}
		}

		$now = $place === null ? [] : $have[$place];
		$others = $have;

		if ($place !== null) {
			unset($others[$place]);
		}

		if (isset($data['discounts'])) {
			$others = array_map(fn (array $row): array => ['price' => $row['type'] == 'P' ? $row['price'] : $this->price((float)$row['price'], $tax_class_id, $row['type'] == 'F')] + $row, $data['discounts']);

			unset($data['discounts']);
		}

		if ($sale) {
			$now = $this->sale($sale, $now, $tax_class_id);
		}

		$data['product_discount'] = array_values(array_merge($now ? [$now] : [], $others));
	}

	/**
	 * Is it the sale price that has columns of its own? One of 0 is not: in that column 0 is no sale. It is with the discounts.
	 *
	 * @param array<string, mixed> $row
	 */
	public static function isSale(array $row, int $group): bool {
		return $row['special'] && (float)$row['price'] > 0 && $row['quantity'] == 1 && $row['priority'] == 1 && $row['customer_group_id'] == $group;
	}

	/**
	 * @param array<string, array{0: mixed, 1: string}> $sale
	 * @param array<string, mixed>                      $now
	 *
	 * @return array<string, mixed> nothing when there is no sale any more
	 */
	private function sale(array $sale, array $now, int $tax_class_id): array {
		$row = $now ?: ['customer_group_id' => $this->group, 'quantity' => 1, 'priority' => 1, 'price' => 0, 'type' => 'F', 'special' => 1, 'date_start' => '0000-00-00', 'date_end' => '0000-00-00'];

		if (isset($sale['sale_price'])) {
			[$raw, $title] = $sale['sale_price'];

			$amount = Cells::text($raw) === '' ? [0.0, 'F'] : Cells::amount($raw, $this->rules['decimal']);

			if ($amount === null) {
				$this->error($title, 'number', Cells::text($raw));

				return $now;
			}

			if (!$amount[0]) {
				return [];
			}

			$row['price'] = $amount[1] == 'P' ? $amount[0] : $this->price($amount[0], $tax_class_id, $amount[1] == 'F');
			$row['type'] = $amount[1];

			// A new price, and no word about its dates: those of a sale that is over do not count
			if (!isset($sale['sale_end']) && !in_array($row['date_end'], ['', '0000-00-00'], true) && $row['date_end'] < date('Y-m-d')) {
				$row['date_start'] = $row['date_end'] = '0000-00-00';
			}
		} elseif (!$now) {
			return [];
		}

		foreach (['sale_start' => 'date_start', 'sale_end' => 'date_end'] as $field => $key) {
			if (isset($sale[$field])) {
				[$raw, $title] = $sale[$field];

				$date = in_array(Cells::text($raw), ['', '0', '-'], true) ? '0000-00-00' : Cells::date($raw, $this->rules['dates']);

				if ($date === null) {
					$this->error($title, 'date', Cells::text($raw));
				} else {
					$row[$key] = $date;
				}
			}
		}

		return $row;
	}

	/**
	 * @return ?array<int, array<string, mixed>>
	 */
	private function discounts(string $text, string $title): ?array {
		$rows = [];

		foreach (Cells::split($text, ';|', true) as $part) {
			[$line, $words] = Cells::braces($part);
			[$quantity, $price] = Cells::cut($line);

			$amount = $price === null ? null : Cells::amount($price, $this->rules['decimal']);

			if (!ctype_digit($quantity) || (int)$quantity < 1 || (int)$quantity > 2147483647 || $amount === null) {
				$this->error($title, 'discount', $part);

				return null;
			}

			$group = $this->group;

			if (isset($words['group'])) {
				$group = $this->find('customer_group', $words['group'], $title);

				if ($group === null) {
					return null;
				}
			}

			$dates = [];

			foreach (['from', 'to'] as $word) {
				$dates[$word] = isset($words[$word]) ? Cells::date($words[$word], $this->rules['dates']) : '0000-00-00';

				if ($dates[$word] === null) {
					$this->error($title, 'date', $words[$word]);

					return null;
				}
			}

			if ($wrong = array_diff(array_keys($words), ['group', 'priority', 'from', 'to', 'sale'])) {
				$this->error($title, 'word', implode(', ', $wrong), 'group, priority, from, to, sale');

				return null;
			}

			$rows[] = ['customer_group_id' => $group, 'quantity' => (int)$quantity, 'priority' => max(0, min(2147483647, (int)($words['priority'] ?? 1))), 'price' => $amount[0], 'type' => $amount[1], 'special' => (int)isset($words['sale']), 'date_start' => $dates['from'], 'date_end' => $dates['to']];
		}

		return $rows;
	}

	/**
	 * @param string                           $text
	 * @param string                           $title
	 * @param array<int, array<string, mixed>> $have  options that the product has
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function options(string $text, string $title, array $have): array {
		$options = [];
		$old = array_column(array_merge([], ...array_column($have, 'product_option_value')), 'option_value_id');

		foreach (Cells::options($text) as $line) {
			$option_id = $this->find('option', [$line['option']], $title);

			if ($option_id === null) {
				continue;
			}

			$option = ['option_id' => $option_id, 'required' => (int)$line['required'], 'value' => '', 'product_option_value' => []];

			if (!in_array($option_id < 0 ? 'select' : $this->change->optionTypes()[$option_id] ?? '', ['select', 'radio', 'checkbox'], true)) {
				$option['value'] = self::html($line['text']);
				$options[] = $option;

				continue;
			}

			foreach ($line['values'] as $value) {
				$option_value_id = $this->find('option_value', [$value['name']], $title, $option_id);

				if ($option_value_id !== null) {
					$option['product_option_value'][] = ['option_value_id' => $option_value_id] + $this->optionValue($value['words'], $title, !in_array($option_value_id, $old, true));
				}
			}

			$options[] = $option;
		}

		return $options;
	}

	/**
	 * "M" alone keeps all that it has. "M {stock 5}" says all: it has no price of its own then.
	 *
	 * @param array<string, string> $words
	 * @param string                $title
	 * @param bool                  $new   the product does not have this value yet
	 *
	 * @return array<string, mixed>
	 */
	private function optionValue(array $words, string $title, bool $new): array {
		$row = [];

		foreach ($words as $word => $text) {
			if ($word == 'always') {
				$row['subtract'] = 0;

				continue;
			}

			if ($word == 'contents' && preg_match('/^([\d.,]+)\s*(\D.*)$/u', $text, $match) && ($unit = $this->units[mb_strtolower(trim($match[2]), 'UTF-8')] ?? '') !== '') {
				$row['contents_unit'] = $unit;
				$text = $match[1];
			}

			$number = in_array($word, ['stock', 'price', 'weight', 'points', 'contents'], true) ? Cells::number($text, $this->rules['decimal']) : null;

			if ($number === null) {
				$this->error($title, 'word', $word . ' ' . $text, 'stock, price, weight, points, contents, always');

				continue;
			}

			if (in_array($word, ['stock', 'points'], true) && floor($number) != $number) {
				$this->error($title, 'whole', $text);

				continue;
			}

			if (abs($number) > 2147483647) {
				$this->error($title, 'high', $text);

				continue;
			}

			if ($word == 'stock') {
				$row['quantity'] = (int)$number;
				$row['subtract'] ??= 1;
			} elseif ($word == 'contents') {
				$row['contents'] = $number;
			} else {
				$row[$word] = abs($number);
				$row[$word . '_prefix'] = $number < 0 ? '-' : '+';
			}
		}

		if ($words) {
			$row += ['price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'contents' => 0, 'contents_unit' => ''];
		}

		// No word about the stock of a new one: it always is there
		return $row + ($new ? ['subtract' => 0] : []);
	}

	/**
	 * "Size > Width: 20 cm | Material: Cotton": all attributes in this language
	 *
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $state
	 */
	private function attributes(array &$data, string $text, int $language_id, string $title, array $state): void {
		$texts = array_fill_keys(array_keys($state['product_attribute'] ?? []), '');

		foreach (Cells::split($text, '|') as $line) {
			[$name, $value] = Cells::cut($line);

			if ($value === null) {
				$this->error($title, 'attribute', $line);

				continue;
			}

			$id = $this->find('attribute', Cells::path($name), $title);

			if ($id !== null) {
				$texts[$id] = self::html(Cells::unescape($value));
			}
		}

		foreach ($texts as $id => $value) {
			$data['product_attribute'][$id][$language_id] = $value;
		}
	}

	/**
	 * A unit of weight or length by its name, or by a word for it in one of the languages, such as kilos
	 */
	private function unit(string $kind, string $text): int {
		$text = rtrim($text, '.');

		return $this->names->find($kind, $text) ?: $this->names->find($kind, $this->units[mb_strtolower($text, 'UTF-8')] ?? $text);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function weight(array &$data, mixed $raw, string $title): void {
		$text = Cells::text($raw);

		// "1.2 kg"
		if (is_string($raw) && preg_match('/^([\d.,\s]+?)\s*(\p{L}[\p{L}.]*)$/u', $text, $match)) {
			$id = $this->unit('weight_class', $match[2]);

			if ($id > 0) {
				$data['weight_class_id'] = $id;
				$raw = $match[1];
			}
		}

		$number = $text === '' ? 0.0 : $this->number($raw, $title);

		if ($number !== null) {
			$data['weight'] = $number;
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function contents(array &$data, mixed $raw, string $title): void {
		$text = Cells::text($raw);

		if (is_string($raw) && preg_match('/^([\d.,\s]+?)\s*(\p{L}[\p{L}\d².³]*)$/u', $text, $match)) {
			$unit = $this->units[mb_strtolower(rtrim($match[2], '.'), 'UTF-8')] ?? '';

			if ($unit !== '') {
				$data['contents_unit'] = $unit;
				$raw = $match[1];
			}
		}

		$number = $text === '' ? 0.0 : $this->number($raw, $title);

		if ($number !== null) {
			$data['contents'] = $number;
		}
	}

	/**
	 * A text with HTML stays as it is when nothing changed. A new one is cleaned, and one without HTML gets its paragraphs.
	 */
	private function description(string $text, string $now): string {
		if ($text === '' || $text === trim(html_entity_decode($now, ENT_QUOTES, 'UTF-8'))) {
			return $text === '' ? '' : $now;
		}

		if (!preg_match('/<[a-z!\/][^>]*>/i', $text)) {
			$text = '<p>' . implode('</p><p>', array_map(static fn (string $part): string => str_replace("\n", '<br>', self::html(trim($part))), preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", $text)) ?: [])) . '</p>';
		} elseif ($this->rules['html'] != 'keep') {
			$text = Html::safe($text);
		}

		return self::html($text);
	}

	/**
	 * A picture of the file manager, or of the web. One from the web that is not here yet stays an address: it is fetched after the products.
	 */
	private function picture(string $text, string $title): string {
		if (Picture::isUrl($text)) {
			return $this->picture->have($text) ?: $text;
		}

		$path = ltrim(str_replace('\\', '/', $text), '/');
		$path = str_starts_with($path, 'image/') ? substr($path, 6) : $path;
		$path = str_starts_with($path, 'catalog/') ? $path : 'catalog/' . $path;

		if (str_contains('/' . $path . '/', '/../') || !is_file(DIR_IMAGE . $path)) {
			$this->notes[] = [$title, 'no_picture', [mb_substr($text, 0, 200, 'UTF-8')]];
		}

		return $path;
	}
}
