<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\ProductChange;

/**
 * Class Writer
 *
 * Writes what a product has into cells, the way Row reads them: names instead of numbers, and lists as text. The export and the preview use
 * it.
 *
 * @package Fcommerce\System\Library\Import
 */
class Writer {
	/**
	 * Kind => SQL for id, name and what it is in
	 */
	private const SQL = [
		'brand'           => "SELECT `manufacturer_id` AS `id`, `name` FROM `{p}manufacturer`",
		'category'        => "SELECT `c`.`category_id` AS `id`, `cd`.`name`, `c`.`parent_id` AS `parent` FROM `{p}category` `c` LEFT JOIN `{p}category_description` `cd` ON (`cd`.`category_id` = `c`.`category_id` AND `cd`.`language_id` = '{l}')",
		'option'          => "SELECT `option_id` AS `id`, `name` FROM `{p}option_description` WHERE `language_id` = '{l}'",
		'option_value'    => "SELECT `option_value_id` AS `id`, `name` FROM `{p}option_value_description` WHERE `language_id` = '{l}'",
		'attribute_group' => "SELECT `attribute_group_id` AS `id`, `name` FROM `{p}attribute_group_description` WHERE `language_id` = '{l}'",
		'attribute'       => "SELECT `a`.`attribute_id` AS `id`, `ad`.`name`, `a`.`attribute_group_id` AS `parent` FROM `{p}attribute` `a` LEFT JOIN `{p}attribute_description` `ad` ON (`ad`.`attribute_id` = `a`.`attribute_id` AND `ad`.`language_id` = '{l}')",
		'filter_group'    => "SELECT `filter_group_id` AS `id`, `name` FROM `{p}filter_group_description` WHERE `language_id` = '{l}'",
		'filter'          => "SELECT `f`.`filter_id` AS `id`, `fd`.`name`, `f`.`filter_group_id` AS `parent` FROM `{p}filter` `f` LEFT JOIN `{p}filter_description` `fd` ON (`fd`.`filter_id` = `f`.`filter_id` AND `fd`.`language_id` = '{l}')",
		'tax_class'       => "SELECT `tax_class_id` AS `id`, `title` AS `name` FROM `{p}tax_class`",
		'stock_status'    => "SELECT `stock_status_id` AS `id`, `name` FROM `{p}stock_status` WHERE `language_id` = '{l}'",
		'weight_class'    => "SELECT `weight_class_id` AS `id`, `unit` AS `name` FROM `{p}weight_class_description` WHERE `language_id` = '{l}'",
		'length_class'    => "SELECT `length_class_id` AS `id`, `unit` AS `name` FROM `{p}length_class_description` WHERE `language_id` = '{l}'",
		'customer_group'  => "SELECT `customer_group_id` AS `id`, `name` FROM `{p}customer_group_description` WHERE `language_id` = '{l}'",
		'store'           => "SELECT `store_id` AS `id`, `name` FROM `{p}store`",
		'contact'         => "SELECT `safety_contact_id` AS `id`, `name` FROM `{p}safety_contact`"
	];
	/**
	 * Kinds that are inside something else
	 */
	private const INSIDE = ['category' => 'category', 'attribute' => 'attribute_group', 'filter' => 'filter_group'];
	private object $db;
	private int $language_id;
	private int $group;
	/**
	 * @var array<int, array{0: string, 1: array<int, string>|string, 2: int}> what a preview will add
	 */
	private array $missing;
	/**
	 * @var array<string, array<int, array{0: string, 1: int}>>
	 */
	private array $names = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 * @param Fields                            $fields
	 * @param array<int, array<int, mixed>>     $missing  see Row::$missing
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry, Fields $fields, array $missing = []) {
		$this->db = $registry->get('db');
		$this->language_id = $fields->languages()[$fields->language()] ?? 0;
		$this->group = (int)$registry->get('config')->get('config_customer_group_id');
		$this->missing = $missing;
	}

	/**
	 * What something is called, with what it is in: Shoes, Boots
	 *
	 * @return array<int, string> nothing when it is not there
	 */
	public function name(string $kind, int $id): array {
		if ($id < 0) {
			return isset($this->missing[$id]) ? array_values((array)$this->missing[$id][1]) : [];
		}

		$names = [];

		for ($i = 0; $id && $i < 20; $i++) {
			[$name, $parent] = $this->all($kind)[$id] ?? ['', 0];

			if ($name === '') {
				break;
			}

			array_unshift($names, $name);

			$kind = self::INSIDE[$kind] ?? '';
			$id = $kind === '' ? 0 : $parent;
		}

		return $names;
	}

	/**
	 * The same for a cell
	 */
	public function one(string $kind, int $id, string $signs = ''): string {
		$names = $this->name($kind, $id);

		return isset(self::INSIDE[$kind]) ? Cells::writePath($names, $signs) : ($names[0] ?? '');
	}

	/**
	 * Several, with ; between them
	 *
	 * @param array<int, int> $ids
	 */
	public function several(string $kind, array $ids): string {
		return implode('; ', array_filter(array_map(fn (int $id): string => $this->one($kind, $id, ';'), $ids), static fn (string $name): bool => $name !== ''));
	}

	/**
	 * @param array<int, int> $ids
	 */
	public function stores(array $ids): string {
		return implode('; ', array_map(fn (int $id): string => $id ? Cells::escape($this->one('store', $id)) : '0', $ids));
	}

	/**
	 * Size*: S {stock 10}; M {stock 5, price +2}
	 *
	 * @param array<int, array<string, mixed>> $options
	 */
	public function options(array $options): string {
		$lines = [];

		foreach ($options as $option) {
			$values = [];

			foreach ($option['product_option_value'] ?? [] as $value) {
				$value += ProductChange::OPTION_VALUE;
				$words = [];

				if ($value['subtract'] || (int)$value['quantity']) {
					$words[] = 'stock ' . (int)$value['quantity'];
				}

				if (!$value['subtract']) {
					$words[] = 'always';
				}

				foreach (['price', 'weight', 'points'] as $word) {
					if ((float)$value[$word]) {
						$words[] = $word . ' ' . ($value[$word . '_prefix'] == '-' ? '-' : '+') . self::number($value[$word]);
					}
				}

				if ((float)$value['contents']) {
					$words[] = 'contents ' . self::number($value['contents']) . ' ' . $value['contents_unit'];
				}

				$values[] = Cells::escape($this->one('option_value', (int)$value['option_value_id']), ';|{}') . ($words ? ' {' . implode(', ', $words) . '}' : '');
			}

			$name = Cells::escape($this->one('option', (int)$option['option_id']), ':|{}');

			// A name that ends with * is not a required option
			if (str_ends_with($name, '*')) {
				$name = substr($name, 0, -1) . '\\*';
			}

			$lines[] = $name . (!empty($option['required']) ? '*' : '') . ': ' . ($values ? implode('; ', $values) : Cells::escape(self::plain((string)($option['value'] ?? '')), '|{}'));
		}

		return implode("\n", $lines);
	}

	/**
	 * Size: M; Colour: Red
	 *
	 * @param array<int|string, mixed>         $variant
	 * @param array<int, array<string, mixed>> $options of the main product
	 */
	public function variant(array $variant, array $options): string {
		$parts = [];

		foreach ($options as $option) {
			foreach ((array)($variant[$option['product_option_id']] ?? []) as $chosen) {
				$text = self::plain((string)$chosen);

				foreach ($option['product_option_value'] as $value) {
					if ($value['product_option_value_id'] == $chosen) {
						$text = $this->one('option_value', $value['option_value_id']);
					}
				}

				if ($text !== '') {
					$parts[] = Cells::escape($this->one('option', $option['option_id']), ':;|') . ': ' . Cells::escape($text, ';|');
				}
			}
		}

		return implode('; ', $parts);
	}

	/**
	 * 10: 9.50; 50: -5% {group Wholesale}
	 *
	 * @param array<int, array<string, mixed>> $rows
	 */
	public function discounts(array $rows): string {
		$parts = [];

		foreach ($rows as $row) {
			$words = [];

			if ($row['customer_group_id'] != $this->group) {
				$words[] = 'group ' . addcslashes($this->one('customer_group', (int)$row['customer_group_id']), ',{}\\');
			}

			if ($row['priority'] != 1) {
				$words[] = 'priority ' . (int)$row['priority'];
			}

			foreach (['from' => 'date_start', 'to' => 'date_end'] as $word => $key) {
				if (!in_array($row[$key], ['', '0000-00-00'], true)) {
					$words[] = $word . ' ' . $row[$key];
				}
			}

			if ($row['special']) {
				$words[] = 'sale';
			}

			$parts[] = (int)$row['quantity'] . ': ' . self::amount($row) . ($words ? ' {' . implode(', ', $words) . '}' : '');
		}

		return implode('; ', $parts);
	}

	/**
	 * 9.50, -2 or -5%
	 *
	 * @param array<string, mixed> $row
	 */
	public static function amount(array $row): string {
		return ($row['type'] == 'F' ? '' : '-') . self::number($row['price']) . ($row['type'] == 'P' ? '%' : '');
	}

	/**
	 * The sale price that has columns of its own, and all others
	 *
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
	 */
	public function sale(array $rows): array {
		foreach ($rows as $i => $row) {
			if (Row::isSale($row, $this->group)) {
				unset($rows[$i]);

				return [$row, array_values($rows)];
			}
		}

		return [[], $rows];
	}

	/**
	 * Size > Width: 20 cm | Material: Cotton
	 *
	 * @param array<int, ?array<int, string>> $attributes
	 */
	public function attributes(array $attributes, int $language_id): string {
		$lines = [];

		foreach ($attributes as $attribute_id => $texts) {
			$text = (string)preg_replace('/\s*[\r\n]+\s*/', ' ', self::plain($texts[$language_id] ?? ''));

			if ($text !== '') {
				$lines[] = $this->one('attribute', $attribute_id, ':|') . ': ' . Cells::escape($text, '|');
			}
		}

		return implode(' | ', $lines);
	}

	/**
	 * @param array<int, string> $images
	 */
	public static function images(array $images): string {
		return implode("\n", array_map(static fn (string $image): string => Cells::escape(self::plain($image), ';|'), $images));
	}

	/**
	 * A number that nobody reads another way: 9.5 is 9.50, and 1.234 is 1.2340
	 */
	public static function number(mixed $number): string {
		$text = rtrim(rtrim(number_format((float)$number, 8, '.', ''), '0'), '.');
		$places = strlen((string)strrchr($text, '.'));

		return $text . ($places == 2 || $places == 4 ? '0' : '');
	}

	public static function plain(string $text): string {
		return html_entity_decode($text, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @return array<int, array{0: string, 1: int}>
	 */
	private function all(string $kind): array {
		if (!isset($this->names[$kind])) {
			$this->names[$kind] = [];

			foreach (isset(self::SQL[$kind]) ? $this->db->query(strtr(self::SQL[$kind], ['{p}' => DB_PREFIX, '{l}' => (string)$this->language_id]))->rows : [] as $row) {
				$this->names[$kind][(int)$row['id']] = [self::plain((string)$row['name']), (int)($row['parent'] ?? 0)];
			}
		}

		return $this->names[$kind];
	}
}
