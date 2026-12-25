<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\ProductChange;

/**
 * Class Show
 *
 * What happened to a row in words: which field had what, and has what now, and what is wrong. The texts are those of catalog/import.
 *
 * @package Fcommerce\System\Library\Import
 */
class Show {
	/**
	 * Column or part of a product => field of the import
	 */
	private const FIELDS = ['manufacturer_id' => 'brand', 'tax_class_id' => 'tax_class', 'stock_status_id' => 'stock_status', 'weight_class_id' => 'weight_class', 'length_class_id' => 'length_class', 'product_category' => 'categories', 'product_filter' => 'filters', 'product_store' => 'stores', 'product_related' => 'related', 'product_image' => 'images', 'product_option' => 'options'];
	private const SAFETY = ['maker_id' => 'maker', 'responsible_id' => 'responsible', 'exempt' => 'safety_exempt'];
	private const YES = ['status', 'subtract', 'shipping', 'exempt'];
	private object $db;
	private object $language;
	private Fields $fields;
	private Writer $writer;
	/**
	 * @var array<int, string> language_id => name
	 */
	private array $languages = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry with the texts of catalog/import loaded
	 * @param Fields                            $fields
	 * @param array<int, array<int, mixed>>     $missing  what a preview will add
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry, Fields $fields, array $missing = []) {
		$this->db = $registry->get('db');
		$this->language = $registry->get('language');
		$this->fields = $fields;
		$this->writer = new Writer($registry, $fields, $missing);

		foreach ($this->db->query("SELECT `language_id`, `name` FROM `" . DB_PREFIX . "language`")->rows as $row) {
			$this->languages[(int)$row['language_id']] = $row['name'];
		}
	}

	/**
	 * Name of a field, or of a column of an extension
	 */
	public function field(string $field, string $arg = '', int $language_id = 0): string {
		$text = $field == 'code' ? $arg : (string)$this->language->get('field_' . $field);

		if ($text === 'field_' . $field) {
			$text = (string)($this->fields->all()[$field]['label'] ?? $field);
		}

		return $text . ($field != 'code' && $arg !== '' ? ': ' . $arg : '') . ($language_id && count($this->languages) > 1 ? ' (' . ($this->languages[$language_id] ?? $language_id) . ')' : '');
	}

	/**
	 * What is wrong with a row, and what is worth to know about it
	 *
	 * @param array<string, mixed> $message
	 *
	 * @return array{errors: array<int, string>, notes: array<int, string>}
	 */
	public function messages(array $message): array {
		$lines = ['errors' => [], 'notes' => []];

		foreach (['errors' => 'row_', 'notes' => 'note_'] as $type => $prefix) {
			foreach ($message[$type] ?? [] as [$title, $code, $words]) {
				$text = (string)$this->language->get($prefix . $code);

				if ($text === $prefix . $code) {
					$text = (string)$this->language->get(($prefix == 'row_' ? 'note_' : 'row_') . $code);
				}

				$lines[$type][] = ($title === '' ? '' : $title . ': ') . vsprintf($text, array_pad($words, substr_count($text, '%s'), ''));
			}
		}

		return $lines;
	}

	/**
	 * @param array<string, mixed> $row from ProductImport::rows()
	 *
	 * @return array<int, array{label: string, before: string, after: string}>
	 */
	public function changes(array $row): array {
		$lines = [];
		$new = $row['result'] == 'new';
		$after = $row['after'];

		if (isset($after['names'])) {
			$lines[] = ['label' => $this->field('variant'), 'before' => '', 'after' => (string)$after['names']];
		}

		foreach ($after as $key => $value) {
			$before = $row['before'][$key] ?? null;

			if ($key == 'product_description' || $key == 'product_seo_url') {
				foreach ((array)$value as $id => $entries) {
					foreach ($entries as $name => $text) {
						$lines[] = $key == 'product_seo_url' ? $this->line('seo_url', '', (int)$name, $before[$id][$name] ?? '', $text) : $this->line((string)$name, '', (int)$id, $before[$id][$name] ?? '', $text);
					}
				}
			} elseif ($key == 'product_code') {
				foreach ((array)$value as $code => $text) {
					$lines[] = $this->line('code', (string)$code, 0, $before[$code] ?? '', $text);
				}
			} elseif ($key == 'product_attribute') {
				foreach ((array)$value as $id => $texts) {
					$name = implode(' > ', $this->writer->name('attribute', (int)$id));

					foreach (array_unique([...array_keys((array)$texts), ...array_keys((array)($before[$id] ?? []))]) as $language_id) {
						$line = $this->line('attribute', $name, (int)$language_id, $before[$id][$language_id] ?? '', $texts[$language_id] ?? '');

						if ($line['before'] !== $line['after']) {
							$lines[] = $line;
						}
					}
				}
			} elseif ($key == 'product_safety') {
				foreach ((array)$value as $name => $entry) {
					if ($name == 'description') {
						foreach ((array)$entry as $language_id => $texts) {
							if (($texts['warning'] ?? '') !== ($before[$name][$language_id]['warning'] ?? '')) {
								$lines[] = $this->line('warning_text', '', (int)$language_id, $before[$name][$language_id]['warning'] ?? '', $texts['warning'] ?? '');
							}
						}
					} else {
						$lines[] = $this->line(self::SAFETY[$name] ?? $name, '', 0, $this->value($name, $before[$name] ?? ''), $this->value($name, $entry));
					}
				}
			} elseif ($key == 'product_discount') {
				[$sale, $others] = $this->writer->sale((array)$value);
				[$old_sale, $old_others] = $this->writer->sale((array)$before);

				$lines[] = $this->line('sale_price', '', 0, $this->sale($old_sale), $this->sale($sale));
				$lines[] = $this->line('discounts', '', 0, $this->writer->discounts($old_others), $this->writer->discounts($others));
			} elseif ($key == 'variant') {
				$lines[] = $this->line('variant', '', 0, $this->variant((array)$before), $this->variant((array)$value));
			} elseif ($key == 'master_id') {
				if ($value) {
					$lines[] = $this->line('main', '', 0, '', $this->products([(int)$value]));
				}
			} elseif ($key == 'product_related') {
				$lines[] = $this->line('related', '', 0, $this->products((array)$before), implode('; ', array_filter([$this->products((array)$value), ...(array)($after['related_new'] ?? [])])));
			} elseif ($key != 'override' && $key != 'names' && $key != 'related_new') {
				$lines[] = $this->line(self::FIELDS[$key] ?? $key, '', 0, $new && $before === null ? '' : $this->value($key, $before), $this->value($key, $value));
			}
		}

		$lines = array_values(array_filter($lines, static fn (array $line): bool => $line['before'] !== $line['after']));

		// Only what belongs to the variant itself changed
		if (!$lines && isset($after['override'])) {
			$gone = array_diff_key((array)($row['before']['override'] ?? []), (array)$after['override']);

			foreach (array_keys($gone) as $key) {
				$lines[] = ['label' => $this->field(self::FIELDS[$key] ?? $key), 'before' => '', 'after' => (string)$this->language->get('text_follow')];
			}
		}

		return $lines;
	}

	/**
	 * @param array<int, int> $product_ids
	 */
	private function products(array $product_ids): string {
		$product_ids = array_map('intval', $product_ids);

		return !$product_ids ? '' : implode('; ', array_map(static fn (array $row): string => Writer::plain($row['model']), $this->db->query("SELECT `model` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(', ', $product_ids) . ") ORDER BY `product_id` LIMIT 20")->rows));
	}

	/**
	 * @param array<int|string, mixed> $variant
	 */
	private function variant(array $variant): string {
		$variant = array_filter($variant);

		if (!$variant) {
			return '';
		}

		$parts = [];

		foreach ($this->db->query("SELECT `product_option_id`, `option_id` FROM `" . DB_PREFIX . "product_option` WHERE `product_option_id` IN (" . implode(', ', array_map('intval', array_keys($variant))) . ")")->rows as $row) {
			foreach (array_filter((array)$variant[$row['product_option_id']], 'is_scalar') as $value) {
				$found = $this->db->query("SELECT `option_value_id` FROM `" . DB_PREFIX . "product_option_value` WHERE `product_option_value_id` = '" . (int)$value . "' AND `product_option_id` = '" . (int)$row['product_option_id'] . "'")->row;

				$parts[] = $this->writer->one('option', (int)$row['option_id']) . ': ' . ($found ? $this->writer->one('option_value', (int)$found['option_value_id']) : Writer::plain((string)$value));
			}
		}

		return implode(', ', $parts);
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function sale(array $row): string {
		if (!$row) {
			return '';
		}

		$dates = array_map(static fn (string $date): string => $date == '0000-00-00' ? '' : $date, [$row['date_start'], $row['date_end']]);

		return Writer::amount($row) . (array_filter($dates) ? ' (' . $dates[0] . ' – ' . $dates[1] . ')' : '');
	}

	private function value(string $key, mixed $value): string {
		if ($value === null) {
			return '';
		}

		if (in_array($key, self::YES, true)) {
			return (string)$this->language->get($value ? 'text_yes' : 'text_no');
		}

		return match (true) {
			is_array($value) && in_array($key, ['product_category', 'product_filter'], true) => $this->writer->several($key == 'product_category' ? 'category' : 'filter', array_map('intval', $value)),
			$key == 'product_store'   => implode('; ', array_map(fn (mixed $id): string => (int)$id ? $this->writer->one('store', (int)$id) : (string)$this->language->get('text_default_store'), (array)$value)),
			$key == 'product_image'   => implode("\n", array_map(static fn (mixed $image): string => Writer::plain((string)$image), (array)$value)),
			$key == 'product_option'  => $this->writer->options((array)$value),
			$key == 'maker_id', $key == 'responsible_id' => $this->name('contact', (int)$value),
			isset(self::FIELDS[$key]) => $this->name(self::FIELDS[$key], (int)$value),
			isset(ProductChange::COLUMNS[$key]) && ProductChange::COLUMNS[$key][0] == 'number' => Writer::number($value),
			$key == 'date_available'  => $value == '0000-00-00' ? '' : (string)$value,
			is_array($value)          => implode('; ', array_filter($value, 'is_scalar')),
			default                   => Writer::plain((string)$value)
		};
	}

	private function name(string $kind, int $id): string {
		if (!$id) {
			return '';
		}

		$name = $this->writer->one($kind, $id);

		return $name !== '' ? $name : sprintf((string)$this->language->get('text_value_unknown'), $id);
	}

	/**
	 * @return array{label: string, before: string, after: string}
	 */
	private function line(string $field, string $arg, int $language_id, mixed $before, mixed $after): array {
		$short = static function (mixed $text) use ($field): string {
			$text = Writer::plain((string)$text);

			// The tags of a description say nothing to who looks at it
			if ($field == 'description') {
				$text = trim((string)preg_replace('/\s+/u', ' ', strip_tags(str_replace('<', ' <', $text))));
			}

			return mb_strlen($text, 'UTF-8') > 300 ? mb_substr($text, 0, 300, 'UTF-8') . ' …' : $text;
		};

		return ['label' => $this->field($field, $arg, $language_id), 'before' => $short($before), 'after' => $short($after)];
	}
}
