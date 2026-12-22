<?php
namespace Fcommerce\System\Library;
/**
 * Class Postcode
 *
 * Lists of postcodes in geo zones: 10431, 104* (starts with), 10000-10999 (from, to) and !18010 (not this one), with
 * commas, spaces or new lines between them.
 */
class Postcode {
	/**
	 * Is the postcode in the list? An empty list has every postcode.
	 *
	 * @param string $list
	 * @param string $postcode
	 *
	 * @return bool
	 */
	public static function match(string $list, string $postcode): bool {
		$rules = self::rules($list);

		if (!$rules) {
			return true;
		}

		$postcode = self::clean($postcode);
		$found = false;
		$only = false;

		foreach ($rules as $rule) {
			$not = $rule[0] == '!';
			$rule = $not ? substr($rule, 1) : $rule;

			$same = $postcode !== '' && self::is($rule, $postcode);

			if ($not) {
				if ($same) {
					return false;
				}
			} else {
				$only = true;
				$found = $found || $same;
			}
		}

		// Only exceptions: every other postcode is in
		return $only ? $found : true;
	}

	/**
	 * The first part of a list that cannot be read, or an empty string
	 *
	 * @param string $list
	 *
	 * @return string
	 */
	public static function error(string $list): string {
		foreach (self::rules($list) as $rule) {
			if (!preg_match('/^!?([A-Z0-9]+\*?|\d+-\d+)$/', $rule)) {
				return $rule;
			}
		}

		return '';
	}

	/**
	 * @param string $list
	 *
	 * @return array<int, string>
	 */
	private static function rules(string $list): array {
		// "100 - 200" is one rule
		$list = (string)preg_replace(['/\s*-\s*/', '/!\s+/'], ['-', '!'], strtoupper($list));

		return array_values(array_filter((array)preg_split('/[\s,;]+/', $list), fn ($rule): bool => $rule !== '' && $rule !== '!'));
	}

	/**
	 * @param string $rule
	 * @param string $postcode
	 *
	 * @return bool
	 */
	private static function is(string $rule, string $postcode): bool {
		if (str_ends_with($rule, '*')) {
			return str_starts_with($postcode, rtrim($rule, '*'));
		}

		if (preg_match('/^(\d+)-(\d+)$/', $rule, $match)) {
			return ctype_digit($postcode) && strlen($postcode) == strlen($match[1]) && (int)$postcode >= (int)$match[1] && (int)$postcode <= (int)$match[2];
		}

		return $rule === $postcode;
	}

	/**
	 * @param string $postcode
	 *
	 * @return string
	 */
	private static function clean(string $postcode): string {
		return strtoupper((string)preg_replace('/[\s\-]/', '', $postcode));
	}
}
