<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\Seo;

/**
 * Class Fields
 *
 * What a column of a file can be, and which columns of this file are what. The names of the columns are known in every language that is
 * installed: the texts field_* and alias_* of catalog/import in the admin.
 *
 * An extension adds fields with the event import/fields: $args[0]['my_field'] = ['group' => 'text', 'label' => 'My field', 'alias' => 'my field'].
 * See docs/extensions.md.
 *
 * @package Fcommerce\System\Library\Import
 */
class Fields {
	/**
	 * Field => what it is
	 *
	 *   group     where it is in the list
	 *   language  it is there once for each language
	 *   arg       it needs one more word: which code, which attribute
	 *   clear     an empty cell can empty it
	 */
	public const FIELDS = [
		'id'               => ['group' => 'find'],
		'model'            => ['group' => 'find'],
		'code'             => ['group' => 'find', 'arg' => 'code', 'clear' => true],
		'main'             => ['group' => 'find'],
		'variant'          => ['group' => 'find'],
		'name'             => ['group' => 'text', 'language' => true],
		'description'      => ['group' => 'text', 'language' => true, 'clear' => true],
		'tag'              => ['group' => 'text', 'language' => true, 'clear' => true],
		'meta_title'       => ['group' => 'text', 'language' => true],
		'meta_description' => ['group' => 'text', 'language' => true, 'clear' => true],
		'meta_keyword'     => ['group' => 'text', 'language' => true, 'clear' => true],
		'seo_url'          => ['group' => 'text', 'language' => true],
		'price'            => ['group' => 'price'],
		'sale_price'       => ['group' => 'price', 'clear' => true],
		'sale_start'       => ['group' => 'price', 'clear' => true],
		'sale_end'         => ['group' => 'price', 'clear' => true],
		'discounts'        => ['group' => 'price', 'clear' => true],
		'tax_class'        => ['group' => 'price', 'clear' => true],
		'points'           => ['group' => 'price'],
		'quantity'         => ['group' => 'stock'],
		'stock_status'     => ['group' => 'stock'],
		'status'           => ['group' => 'stock'],
		'subtract'         => ['group' => 'stock'],
		'minimum'          => ['group' => 'stock'],
		'date_available'   => ['group' => 'stock'],
		'location'         => ['group' => 'stock', 'clear' => true],
		'brand'            => ['group' => 'place', 'clear' => true],
		'categories'       => ['group' => 'place', 'clear' => true],
		'stores'           => ['group' => 'place'],
		'related'          => ['group' => 'place', 'clear' => true],
		'sort_order'       => ['group' => 'place'],
		'image'            => ['group' => 'picture', 'clear' => true],
		'images'           => ['group' => 'picture', 'clear' => true],
		'options'          => ['group' => 'detail'],
		'attribute'        => ['group' => 'detail', 'language' => true, 'arg' => 'attribute', 'clear' => true],
		'attributes'       => ['group' => 'detail', 'language' => true, 'clear' => true],
		'filters'          => ['group' => 'detail', 'clear' => true],
		'weight'           => ['group' => 'size', 'clear' => true],
		'weight_class'     => ['group' => 'size'],
		'length'           => ['group' => 'size', 'clear' => true],
		'width'            => ['group' => 'size', 'clear' => true],
		'height'           => ['group' => 'size', 'clear' => true],
		'length_class'     => ['group' => 'size'],
		'shipping'         => ['group' => 'size'],
		'contents'         => ['group' => 'size', 'clear' => true],
		'contents_unit'    => ['group' => 'size'],
		'maker'            => ['group' => 'safety', 'clear' => true],
		'responsible'      => ['group' => 'safety', 'clear' => true],
		'batch'            => ['group' => 'safety', 'clear' => true],
		'warnings'         => ['group' => 'safety', 'clear' => true],
		'warning_text'     => ['group' => 'safety', 'language' => true, 'clear' => true],
		'safety_exempt'    => ['group' => 'safety'],
		'guarantee_years'  => ['group' => 'safety', 'clear' => true]
	];
	public const GROUPS = ['find', 'text', 'price', 'stock', 'place', 'picture', 'detail', 'size', 'safety', 'other'];
	private \Fcommerce\System\Engine\Registry $registry;
	private object $db;
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $fields;
	/**
	 * @var array<string, int> code => language_id
	 */
	private array $languages = [];
	private string $language;
	/**
	 * @var array<int, string>
	 */
	private array $codes;
	/**
	 * @var array<string, array<string, string>> texts of catalog/import by language
	 */
	private array $texts = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');

		foreach ($this->db->query("SELECT `language_id`, `code`, `extension` FROM `" . DB_PREFIX . "language` ORDER BY `sort_order`, `name`")->rows as $row) {
			$this->languages[$row['code']] = (int)$row['language_id'];
			$this->texts[$row['code']] = $this->load($row['code'], (string)$row['extension']);
		}

		// English is always there
		$this->texts += ['en-gb' => $this->load('en-gb', '')];

		$default = (string)$registry->get('config')->get('config_language_catalog');

		$this->language = isset($this->languages[$default]) ? $default : (string)array_key_first($this->languages);
		$this->codes = array_column($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "identifier` ORDER BY `identifier_id`")->rows, 'code');

		$fields = self::FIELDS;
		$route = 'import/fields';
		$args = [&$fields];

		$registry->get('event')->trigger('import/fields', [&$route, &$args]);

		$this->fields = array_map(static fn (array $field): array => $field + ['group' => 'other', 'language' => false, 'arg' => '', 'clear' => false], array_filter($fields, 'is_array'));
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		return $this->fields;
	}

	/**
	 * Fields of extensions
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function others(): array {
		return array_diff_key($this->fields, self::FIELDS);
	}

	/**
	 * @return array<string, int> code => language_id
	 */
	public function languages(): array {
		return $this->languages;
	}

	/**
	 * The language of a column that does not say one
	 */
	public function language(): string {
		return $this->language;
	}

	/**
	 * @return array<int, string> SKU, EAN and so on
	 */
	public function codes(): array {
		return $this->codes;
	}

	/**
	 * Words for yes and no in all languages of the shop
	 *
	 * @return array<string, array<int, string>>
	 */
	public function words(): array {
		$words = [];

		foreach (['yes', 'no'] as $key) {
			$words[$key] = array_values(array_unique(array_merge(...array_values(array_map(static fn (array $texts): array => self::list($texts['word_' . $key] ?? ''), $this->texts)))));
		}

		return $words;
	}

	/**
	 * How units are written: "gr" is g
	 *
	 * @return array<string, string> word in small letters => unit of UnitPrice
	 */
	public function units(): array {
		$units = [];

		foreach (array_keys(\Fcommerce\System\Library\UnitPrice::UNITS) as $unit) {
			$units[$unit] = $unit;

			foreach ($this->texts as $texts) {
				$units += array_fill_keys(self::list($texts['word_' . $unit] ?? ''), $unit);
			}
		}

		return $units;
	}

	/**
	 * What a column that somebody chose is, checked
	 *
	 * @param mixed $column
	 *
	 * @return ?array{field: string, arg: string, language: string, when: string}
	 */
	public function clean(mixed $column): ?array {
		$field = is_array($column) && is_string($column['field'] ?? null) ? $column['field'] : '';

		if (!isset($this->fields[$field])) {
			return null;
		}

		$arg = is_string($column['arg'] ?? null) ? trim(mb_substr($column['arg'], 0, 255, 'UTF-8')) : '';
		$language = is_string($column['language'] ?? null) ? $column['language'] : '';

		if ($this->fields[$field]['arg'] == 'code') {
			$arg = array_values(array_filter($this->codes, static fn (string $code): bool => strcasecmp($code, $arg) == 0))[0] ?? '';
		} elseif (!$this->fields[$field]['arg']) {
			$arg = '';
		}

		if ($this->fields[$field]['arg'] && $arg === '') {
			return null;
		}

		return [
			'field'    => $field,
			'arg'      => $arg,
			'language' => !$this->fields[$field]['language'] ? '' : (isset($this->languages[$language]) ? $language : $this->language),
			'when'     => ($column['when'] ?? '') === 'new' ? 'new' : ''
		];
	}

	/**
	 * What the columns are, from their names
	 *
	 * @param array<int, mixed> $names
	 *
	 * @return array<int, array{field: string, arg: string, language: string, when: string}> by place, without those that are not known
	 */
	public function recognise(array $names): array {
		$known = $this->known();
		$columns = [];
		$used = [];

		foreach ($names as $place => $name) {
			$column = $this->guess(Cells::text($name), $known);

			if (!$column) {
				continue;
			}

			$key = $column['field'] . '|' . Seo::latin($column['arg']) . '|' . $column['language'];

			if (!isset($used[$key])) {
				$used[$key] = true;
				$columns[$place] = $column;
			}
		}

		return $columns;
	}

	/**
	 * How the export calls a column: the same name is recognised in every shop
	 */
	public static function title(string $field, string $arg = '', string $language = ''): string {
		return ($field == 'code' ? $arg : $field . ($arg === '' ? '' : ': ' . $arg)) . ($language === '' ? '' : ' (' . $language . ')');
	}

	/**
	 * @param array<string, array{0: string, 1: string}> $known
	 *
	 * @return ?array{field: string, arg: string, language: string, when: string}
	 */
	private function guess(string $name, array $known): ?array {
		if ($name === '' || strlen($name) > 300) {
			return null;
		}

		$language = '';

		// "name (en-gb)"
		if (preg_match('/^(.+?)\s*[(\[]([a-z]{2,3}(?:-[a-z0-9]{2,8})*)[)\]]$/i', $name, $match)) {
			$code = strtolower($match[2]);

			foreach (array_keys($this->languages) as $own) {
				if (strtolower($own) == $code || explode('-', strtolower($own))[0] == $code) {
					$language = $own;
					$name = $match[1];

					break;
				}
			}

			// A text in a language that this shop does not have
			if ($language === '' && str_contains($code, '-')) {
				return null;
			}
		}

		// "attribute: Size > Width"
		if (preg_match('/^([\w ]+?)\s*:\s*(.+)$/u', $name, $match) && ($found = $known[self::normal($match[1])] ?? null) && $this->fields[$found[0]]['arg']) {
			return $this->clean(['field' => $found[0], 'arg' => $match[2], 'language' => $language]);
		}

		$found = $known[self::normal($name)] ?? null;

		if ($found && ($this->fields[$found[0]]['arg'] === '' || $found[1] !== '')) {
			return $this->clean(['field' => $found[0], 'arg' => $found[1], 'language' => $language]);
		}

		// The name of an attribute of the shop
		if (!$found && (new \Fcommerce\System\Library\ProductNames($this->registry))->find('attribute', $name) > 0) {
			return $this->clean(['field' => 'attribute', 'arg' => $name, 'language' => $language]);
		}

		return null;
	}

	/**
	 * All names that are known
	 *
	 * @return array<string, array{0: string, 1: string}> name => field and which code
	 */
	private function known(): array {
		$known = [];

		foreach ($this->codes as $code) {
			$known[self::normal($code)] = ['code', $code];
		}

		// "Code" alone does not say which one: it is another name of the model
		$fields = array_filter($this->fields, static fn (array $setting): bool => !$setting['arg']);

		foreach (array_keys($fields) as $field) {
			$known += [self::normal($field) => [$field, '']];
		}

		// What a field is called goes before its other names, so that one of these can never hide it
		foreach (['field', 'alias'] as $type) {
			foreach ($fields as $field => $setting) {
				foreach ([...array_map(static fn (array $texts): string => $texts[$type . '_' . $field] ?? '', $this->texts), (string)($setting[$type == 'field' ? 'label' : 'alias'] ?? '')] as $names) {
					foreach ($type == 'field' ? [$names] : self::list($names) as $name) {
						if (self::normal($name) !== '') {
							$known += [self::normal($name) => [$field, '']];
						}
					}
				}
			}
		}

		// Names of codes, such as Barcode
		foreach ($this->texts as $texts) {
			foreach ($this->codes as $code) {
				foreach (self::list($texts['alias_code_' . strtolower($code)] ?? '') as $name) {
					$known += [self::normal($name) => ['code', $code]];
				}
			}
		}

		// "attribute: Colour" needs these too
		foreach (array_diff_key($this->fields, $fields) as $field => $setting) {
			foreach ([$field, (string)($setting['label'] ?? ''), ...array_map(static fn (array $texts): string => $texts['field_' . $field] ?? '', array_values($this->texts))] as $name) {
				if (self::normal($name) !== '') {
					$known += [self::normal($name) => [$field, '']];
				}
			}
		}

		return $known;
	}

	private static function normal(string $name): string {
		return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', Seo::latin($name));
	}

	/**
	 * @return array<int, string>
	 */
	private static function list(string $text): array {
		return array_values(array_filter(array_map(static fn (string $name): string => mb_strtolower(trim($name), 'UTF-8'), explode(',', $text)), static fn (string $name): bool => $name !== ''));
	}

	/**
	 * @return array<string, string>
	 */
	private function load(string $code, string $extension): array {
		// A scheduled task runs in the shop, and these are texts of the admin
		$file = ($extension === '' ? ($this->registry->get('config')->get('directory_language') ?: DIR_APPLICATION . 'language/') : DIR_EXTENSION . basename($extension) . '/admin/language/') . basename($code) . '/catalog/import.php';

		return is_file($file) ? (static function () use ($file): array {
			$_ = [];

			require $file;

			return $_;
		})() : [];
	}
}
