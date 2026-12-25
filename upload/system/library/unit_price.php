<?php
namespace Fcommerce\System\Library;
/**
 * Class Unit Price
 *
 * The price for one kilogram, litre, metre or piece, next to the price of what is in the package (directive 98/6/EC). It comes
 * from the price as the shop shows it: with tax, in the chosen currency and rounded.
 *
 * @example
 *
 * $unit_price = new \Fcommerce\System\Library\UnitPrice($this->registry);
 *
 * $data['unit_price'] = $unit_price->html($unit_price->product($product_info));
 */
class UnitPrice {
	/**
	 * What a package can be measured in: the unit of its price, and how many of the one are in the other
	 */
	public const UNITS = [
		'g'     => ['kg', 1000],
		'kg'    => ['kg', 1],
		'ml'    => ['l', 1000],
		'cl'    => ['l', 100],
		'l'     => ['l', 1],
		'cm'    => ['m', 100],
		'm'     => ['m', 1],
		'm2'    => ['m2', 1],
		'm3'    => ['m3', 1],
		'piece' => ['piece', 1],
		'wash'  => ['wash', 1]
	];
	/**
	 * The codes of UN/CEFACT, for search engines
	 */
	public const CODES = ['kg' => 'KGM', 'l' => 'LTR', 'm' => 'MTR', 'm2' => 'MTK', 'm3' => 'MTQ', 'piece' => 'C62'];
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	private \Fcommerce\System\Engine\Registry $registry;
	/**
	 * @var bool System > Features can switch it off, everywhere or in one place
	 */
	private bool $on;
	/**
	 * @var array<string, array<string, string>> texts by language code
	 */
	private static array $texts = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 * @param string                            $place    where it goes: product, list, search, cart or checkout
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry, string $place = '') {
		$this->registry = $registry;
		$this->on = !$registry->has('feature') || $registry->get('feature')->on('unit_price', $place);
	}

	/**
	 * A number as somebody writes it: 0.75 and 0,75
	 *
	 * @param mixed $value
	 *
	 * @return ?float null when it is not a number, 0 when it is empty
	 */
	public static function number(mixed $value): ?float {
		$value = is_scalar($value) ? trim((string)$value) : '';

		if ($value === '') {
			return 0.0;
		}

		return preg_match('/^\d+(?:[.,]\d+)?$/D', $value) ? (float)str_replace(',', '.', $value) : null;
	}

	/**
	 * What to save: a number and a known unit, or neither
	 *
	 * @param float  $contents
	 * @param string $unit
	 *
	 * @return array{0: float, 1: string}
	 */
	public static function clean(float $contents, string $unit): array {
		$contents = is_finite($contents) ? round(min($contents, 99999999), 4) : 0.0;

		return $contents > 0 && isset(self::UNITS[$unit]) ? [$contents, $unit] : [0.0, ''];
	}

	/**
	 * Contents from a weight, in grams or kilograms
	 *
	 * @param float                             $weight
	 * @param string                            $unit   of the weight class, such as kg
	 * @param array<string, array<int, string>> $words  how another language writes g and kg, from its language pack
	 *
	 * @return array{0: float, 1: string} like clean()
	 */
	public static function weight(float $weight, string $unit, array $words = []): array {
		$plain = static fn (string $text): string => rtrim(mb_strtolower(trim(html_entity_decode($text, ENT_QUOTES, 'UTF-8'))), '.');

		$unit = $plain($unit);

		if ($unit === '') {
			return [0.0, ''];
		}

		$words = array_map(static fn (array $list): array => array_map($plain, $list), $words);

		return match (true) {
			in_array($unit, ['g', 'gr', ...$words['g'] ?? []], true)    => self::clean($weight, 'g'),
			in_array($unit, ['kg', 'kgr', ...$words['kg'] ?? []], true) => self::clean($weight, 'kg'),
			in_array($unit, ['lb', 'lbs'], true)                        => self::clean(round($weight * 453.59237), 'g'),
			$unit === 'oz'                                              => self::clean(round($weight * 28.349523), 'g'),
			default                                                     => [0.0, '']
		};
	}

	/**
	 * How much is in a package, in the unit of its price
	 *
	 * @param float  $contents such as 750
	 * @param string $unit     such as ml
	 *
	 * @return array{amount: float, unit: string} such as 0.75 and l. Without a unit when there is no price to show: nothing is
	 *                                            known, or the package holds exactly one and costs the same.
	 */
	public static function base(float $contents, string $unit): array {
		if ($contents <= 0 || !isset(self::UNITS[$unit])) {
			return ['amount' => 0.0, 'unit' => ''];
		}

		$amount = $contents / self::UNITS[$unit][1];

		return ['amount' => $amount, 'unit' => abs($amount - 1) < 0.000001 ? '' : self::UNITS[$unit][0]];
	}

	/**
	 * The price of one unit, as a number in the chosen currency
	 *
	 * @param float  $price        without tax, in the currency of the shop
	 * @param int    $tax_class_id
	 * @param float  $contents
	 * @param string $unit
	 *
	 * @return array{value: float, unit: string} without a unit when there is nothing to show
	 */
	public function value(float $price, int $tax_class_id, float $contents, string $unit): array {
		$base = self::base($contents, $unit);

		if (!$this->on || !$base['unit'] || $price <= 0) {
			return ['value' => 0.0, 'unit' => ''];
		}

		$currency = (string)$this->registry->get('session')->data['currency'];

		$shown = (float)$this->registry->get('currency')->format((float)$this->registry->get('tax')->calculate($price, $tax_class_id, (bool)$this->registry->get('config')->get('config_tax')), $currency, 0, false);

		$value = $shown / $base['amount'];

		return ['value' => round($value, self::places($value, (int)$this->registry->get('currency')->getDecimalPlace($currency))), 'unit' => $base['unit']];
	}

	/**
	 * The price of one unit as text, such as 13,20 € / l
	 *
	 * @param float  $price
	 * @param int    $tax_class_id
	 * @param float  $contents
	 * @param string $unit
	 *
	 * @return string empty when there is nothing to show
	 */
	public function text(float $price, int $tax_class_id, float $contents, string $unit): string {
		$config = $this->registry->get('config');

		// Who may not see the price may not see this one
		if ($config->get('config_customer_price') && !$this->registry->get('customer')->isLogged()) {
			return '';
		}

		$result = $this->value($price, $tax_class_id, $contents, $unit);

		if (!$result['unit'] || $result['value'] <= 0) {
			return '';
		}

		$currency = $this->registry->get('currency');
		$language = $this->registry->get('language');
		$code = (string)$this->registry->get('session')->data['currency'];

		$amount = $currency->getSymbolLeft($code) . number_format($result['value'], self::places($result['value'], (int)$currency->getDecimalPlace($code)), $language->get('decimal_point'), $language->get('thousand_point')) . $currency->getSymbolRight($code);

		return sprintf($this->texts()['text_per_' . $result['unit']], $amount);
	}

	/**
	 * The price of one unit of a product, for what it costs now
	 *
	 * @param array<string, mixed> $product from the product model
	 *
	 * @return string empty when there is nothing to show
	 */
	public function product(array $product): string {
		if (!isset($product['contents'], $product['contents_unit'], $product['price_value'])) {
			return '';
		}

		return $this->text((float)($product['special_value'] ?? 0) ?: (float)$product['price_value'], (int)($product['tax_class_id'] ?? 0), (float)$product['contents'], (string)$product['contents_unit']);
	}

	/**
	 * What is in the package, such as 750 ml
	 *
	 * @param float  $contents
	 * @param string $unit
	 *
	 * @return string
	 */
	public function contents(float $contents, string $unit): string {
		if (!$this->on || $contents <= 0 || !isset(self::UNITS[$unit])) {
			return '';
		}

		$language = $this->registry->get('language');

		$number = number_format($contents, 4, $language->get('decimal_point'), $language->get('thousand_point'));

		// 0,7500 is 0,75 and 750,0000 is 750
		$number = rtrim(rtrim($number, '0'), $language->get('decimal_point'));

		return sprintf($this->texts()['text_' . $unit], $number);
	}

	/**
	 * The text ready for a page. System > Settings decides whether it is as large as the price: some countries ask for that.
	 *
	 * @param string $text
	 * @param ?string $url for the main price of a product page: where to ask again when another size is chosen, empty when it
	 *                     cannot change
	 *
	 * @return string
	 */
	public function html(string $text, ?string $url = null): string {
		if ($text === '' && !$url) {
			return '';
		}

		return '<span class="price-unit' . ($this->registry->get('config')->get('config_unit_price_large') ? ' price-unit-large' : '') . '"' . ($url !== null ? ' data-fc-unit-price="' . $url . '"' : '') . ($url ? ' aria-live="polite"' : '') . '>' . $text . '</span>';
	}

	/**
	 * How many decimals a price for one unit has: those of the currency, and four when they say too little. One screw of a
	 * thousand costs half a cent.
	 *
	 * @param float $value
	 * @param int   $places of the currency
	 *
	 * @return int
	 */
	public static function places(float $value, int $places): int {
		return $value < 0.1 && round($value, $places) != round($value, 4) ? 4 : $places;
	}

	/**
	 * The texts in the language of the page
	 *
	 * @return array<string, string>
	 */
	private function texts(): array {
		$code = (string)$this->registry->get('config')->get('config_language');

		self::$texts[$code] ??= $this->registry->get('load')->texts('product/unit');

		return self::$texts[$code];
	}
}
