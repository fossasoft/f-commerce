<?php
namespace Fcommerce\System\Library\Import;
/**
 * Class Cells
 *
 * What is written in a cell: numbers, dates, yes and no, and lists with their own small grammar. The export writes what the import reads.
 *
 *   categories   Shoes > Sandals; Sale
 *   options      Size*: S {stock 10}; M {stock 5, price +2}     one option on each line (or with |), * for a required one
 *   variant      Size: M; Colour: Red
 *   discounts    10: 9.50; 50: -5% {group Wholesale, from 2026-01-01, to 2026-01-31}
 *   attributes   Size > Width: 20 cm | Material: Cotton
 *
 * A sign that belongs to a name has \ in front of it: "Nuts \; bolts".
 *
 * @package Fcommerce\System\Library\Import
 */
class Cells {
	/**
	 * What Excel leaves in a cell when a formula does not work
	 */
	public const FAULT = '/^#(?:N\/A|REF!|VALUE!|DIV\/0!|NAME\?|NUM!|NULL!|SPILL!|CALC!|FORMULA!)$/i';
	/**
	 * A formula without its result, which the reader finds. It is one of the faults.
	 */
	public const FORMULA = '#FORMULA!';

	/**
	 * @return string without the spaces around it
	 */
	public static function text(mixed $cell): string {
		return mb_trim(is_scalar($cell) ? (string)$cell : '', " \t\n\r\0\x0B\u{00a0}\u{feff}\u{200b}", 'UTF-8');
	}

	/**
	 * 1.234,50 and 1,234.50 and 12.5 €. Only "1.234" can be two things: then the decimal sign of the file says which.
	 *
	 * @param mixed  $cell
	 * @param string $decimal . or ,
	 *
	 * @return ?float null when it is not a number
	 */
	public static function number(mixed $cell, string $decimal = '.'): ?float {
		if (is_int($cell) || is_float($cell)) {
			return is_finite((float)$cell) ? (float)$cell : null;
		}

		$text = (string)preg_replace('/[\s\x{00a0}\x{202f}\x{2009}\'’]+|\p{Sc}|\b(?:EUR|USD|GBP|CHF|PLN|RON|BGN|SEK|DKK|NOK|CZK|HUF|TRY)\b/iu', '', self::text($cell));
		$text = str_replace("\u{2212}", '-', $text);

		if (!preg_match('/^([+-]?)(\d[\d.,]*|[.,]\d+)(-?)$/', $text, $match) || ($match[1] !== '' && $match[3] !== '')) {
			return preg_match('/^[+-]?\d+(?:[.,]\d+)?E[+-]?\d+$/i', $text) ? (float)str_replace(',', '.', $text) : null;
		}

		$digits = $match[2];
		$point = strrpos($digits, '.');
		$comma = strrpos($digits, ',');

		if ($point !== false && $comma !== false) {
			// The last one is the decimal sign, the others part the thousands
			$sign = $point > $comma ? '.' : ',';
			$other = $sign == '.' ? ',' : '.';

			if (substr_count($digits, $sign) > 1 || !preg_match('/^\d{1,3}(?:' . preg_quote($other, '/') . '\d{3})*$/', substr($digits, 0, (int)strrpos($digits, $sign)))) {
				return null;
			}

			$digits = str_replace([$other, $sign], ['', '.'], $digits);
		} elseif ($point !== false || $comma !== false) {
			$sign = $point !== false ? '.' : ',';

			if (preg_match('/^[1-9]\d{0,2}(?:' . preg_quote($sign, '/') . '\d{3})+$/', $digits) && (substr_count($digits, $sign) > 1 || $sign != $decimal)) {
				$digits = str_replace($sign, '', $digits);
			} elseif (substr_count($digits, $sign) > 1) {
				return null;
			} else {
				$digits = str_replace($sign, '.', $digits);
			}
		}

		return (float)((($match[1] ?: $match[3]) == '-' ? '-' : '') . $digits);
	}

	/**
	 * 5.2E+12: what Excel makes of a long number. The last digits are gone.
	 */
	public static function isShortened(string $text): bool {
		return (bool)preg_match('/^\d(?:[.,]\d+)?E\+\d+$/i', $text);
	}

	/**
	 * An EAN or UPC that lost its zeros in Excel gets them back, when the last digit says that they belong there
	 */
	public static function gtin(string $code, string $text): string {
		$length = ['EAN' => 13, 'UPC' => 12][strtoupper($code)] ?? 0;

		if (!$length || !ctype_digit($text) || strlen($text) >= $length || strlen($text) == 8 || strlen($text) < 6) {
			return $text;
		}

		$whole = str_pad($text, $length, '0', STR_PAD_LEFT);
		$sum = 0;

		foreach (array_reverse(str_split(substr($whole, 0, -1))) as $i => $digit) {
			$sum += (int)$digit * ($i % 2 ? 1 : 3);
		}

		return (10 - $sum % 10) % 10 == (int)substr($whole, -1) ? $whole : $text;
	}

	/**
	 * Which decimal sign these texts have
	 *
	 * @param array<int, mixed> $cells
	 *
	 * @return string . or , or nothing when they do not say
	 */
	public static function decimal(array $cells): string {
		$found = ['.' => 0, ',' => 0];

		foreach ($cells as $cell) {
			if (is_string($cell) && preg_match('/^[^\d]*\d[\d.,\s]*?([.,])(\d+)[^\d]*$/u', $cell, $match) && strlen($match[2]) != 3) {
				$found[$match[1]]++;
			}
		}

		return $found['.'] == $found[','] ? '' : ($found['.'] > $found[','] ? '.' : ',');
	}

	/**
	 * @param mixed  $cell
	 * @param string $order dmy or mdy, for 3/4/2026
	 *
	 * @return ?string 2026-12-31, or null when it is no date
	 */
	public static function date(mixed $cell, string $order = 'dmy'): ?string {
		$text = self::text($cell);

		if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[T\s].*)?$/', $text, $match) || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $text, $match)) {
			[, $year, $month, $day] = $match;
		} elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})(?:[T\s,].*)?$/', $text, $match)) {
			[, $day, $month, $year] = $match;

			if ($order == 'mdy') {
				[$day, $month] = [$month, $day];
			}

			$year = strlen($year) == 2 ? '20' . $year : $year;
		} else {
			return null;
		}

		return checkdate((int)$month, (int)$day, (int)$year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
	}

	/**
	 * @param array<int, mixed> $cells
	 *
	 * @return string dmy or mdy
	 */
	public static function order(array $cells): string {
		foreach ($cells as $cell) {
			if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.]\d{2,4}\b/', self::text($cell), $match)) {
				if ((int)$match[1] > 12) {
					return 'dmy';
				}

				if ((int)$match[2] > 12) {
					return 'mdy';
				}
			}
		}

		return 'dmy';
	}

	/**
	 * @param mixed                             $cell
	 * @param array<string, array<int, string>> $words yes and no, in small letters
	 *
	 * @return ?bool
	 */
	public static function bool(mixed $cell, array $words = []): ?bool {
		$text = mb_strtolower(self::text($cell), 'UTF-8');

		return match (true) {
			in_array($text, ['1', 'yes', 'y', 'true', 'on', 'x', ...$words['yes'] ?? []], true) => true,
			in_array($text, ['0', 'no', 'n', 'false', 'off', ...$words['no'] ?? []], true)      => false,
			default                                                                             => null
		};
	}

	/**
	 * Cut a list where one of the signs is, unless it has \ in front. A new line always cuts.
	 *
	 * @param string $text
	 * @param string $signs
	 * @param bool   $braces do not cut inside { }
	 *
	 * @return array<int, string> still with their \
	 */
	public static function split(string $text, string $signs = ';', bool $braces = false): array {
		$parts = [''];
		$inside = false;

		// Pieces instead of letters: a description can be long
		foreach (preg_split('/(\\\\.|[' . preg_quote($signs, '/') . '\r\n{}])/su', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
			if ($braces && ($piece === '{' || $piece === '}')) {
				$inside = $piece === '{';
			} elseif (!$inside && ($piece === "\n" || $piece === "\r" || (strlen($piece) == 1 && str_contains($signs, $piece)))) {
				$parts[] = '';

				continue;
			}

			$parts[count($parts) - 1] .= $piece;
		}

		return array_values(array_filter(array_map(static fn (string $part): string => self::text($part), $parts), static fn (string $part): bool => $part !== ''));
	}

	/**
	 * "Name: the rest" cut at the first sign that has no \ in front
	 *
	 * @return array{0: string, 1: ?string}
	 */
	public static function cut(string $text, string $sign = ':'): array {
		if (preg_match('/^((?:\\\\.|[^\\\\' . preg_quote($sign, '/') . '])*)' . preg_quote($sign, '/') . '(.*)$/su', $text, $match)) {
			return [self::text($match[1]), self::text($match[2])];
		}

		return [self::text($text), null];
	}

	public static function unescape(string $text): string {
		return (string)preg_replace('/\\\\(.)/su', '$1', $text);
	}

	/**
	 * @param string $text
	 * @param string $signs that mean something where the text goes
	 */
	public static function escape(string $text, string $signs = ';'): string {
		return (string)preg_replace('/[\\\\' . preg_quote($signs, '/') . ']/u', '\\\\$0', trim((string)preg_replace('/\s*[\r\n]+\s*/', ' ', $text)));
	}

	/**
	 * "Shoes > Sandals"
	 *
	 * @return array<int, string>
	 */
	public static function path(string $text, string $sign = '>'): array {
		return array_map([self::class, 'unescape'], self::split($text, $sign));
	}

	/**
	 * @param array<int, string> $names
	 */
	public static function writePath(array $names, string $more = ';'): string {
		return implode(' > ', array_map(static fn (string $name): string => self::escape($name, '>' . $more), $names));
	}

	/**
	 * What is in { }: "stock 10, price +2"
	 *
	 * @return array{0: string, 1: array<string, string>} the text in front, and word => what comes after it
	 */
	public static function braces(string $text): array {
		if (!preg_match('/^((?:\\\\.|[^\\\\{])*)\{(.*)\}\s*$/su', $text, $match)) {
			return [$text, []];
		}

		$words = [];

		// A comma between digits is part of a number
		foreach (preg_split('/(?<!\\\\),(?!\d)/', $match[2]) ?: [] as $part) {
			[$word, $value] = preg_split('/\s+/', self::text($part), 2) + [1 => ''];

			if ($word === '') {
				continue;
			}

			$words[mb_strtolower($word, 'UTF-8')] = self::unescape($value);
		}

		return [self::text($match[1]), $words];
	}

	/**
	 * Options of a product
	 *
	 * @return array<int, array<string, mixed>> option, required, text (all of it, for an option without a list), values: name and words
	 */
	public static function options(string $text): array {
		$options = [];

		foreach (self::split($text, '|', true) as $line) {
			[$name, $rest] = self::cut($line);

			$required = str_ends_with($name, '*') && !str_ends_with($name, '\\*');
			$values = [];

			foreach (self::split((string)$rest, ';', true) as $value) {
				[$value, $words] = self::braces($value);

				$values[] = ['name' => self::unescape($value), 'words' => $words];
			}

			$options[] = ['option' => self::unescape($required ? rtrim(substr($name, 0, -1)) : $name), 'required' => $required, 'text' => self::unescape((string)$rest), 'values' => $values];
		}

		return $options;
	}

	/**
	 * What a variant is made of
	 *
	 * @return array<int, array{0: string, 1: string}> option and value
	 */
	public static function variant(string $text): array {
		return array_map(static function (string $part): array {
			[$name, $value] = self::cut($part);

			return [self::unescape($name), self::unescape((string)$value)];
		}, self::split($text, ';|'));
	}

	/**
	 * A price, or how much less: 9.50, -2 or -5%
	 *
	 * @return ?array{0: float, 1: string} amount and type (F, S or P)
	 */
	public static function amount(mixed $cell, string $decimal = '.'): ?array {
		$text = self::text($cell);

		if (preg_match('/^-?\s*(.+?)\s*%$/', $text, $match)) {
			$number = self::number($match[1], $decimal);

			return $number === null || $number < 0 || $number > 100 ? null : [$number, 'P'];
		}

		$number = self::number($cell, $decimal);

		return $number === null ? null : [abs($number), $number < 0 ? 'S' : 'F'];
	}
}
