<?php
namespace Fcommerce\System\Library;
/**
 * Class Compatibility
 *
 * Which f-commerce an extension is made for, as its install.json says:
 *
 *   "fcommerce": {"min": "3.6.0", "tested": "3.11.0"}
 *
 * An extension that needs a newer f-commerce is not installed. "tested" never stops anything: new versions with the same
 * first number keep working with older extensions.
 *
 * @package Fcommerce\System\Library
 */
class Compatibility {
	/**
	 * @param mixed $info install.json, or another list with "fcommerce"
	 *
	 * @return array{min: string, tested: string} empty when the extension does not say, or not in a way that can be read
	 */
	public static function read(mixed $info): array {
		$says = is_array($info) && is_array($info['fcommerce'] ?? null) ? $info['fcommerce'] : [];
		$found = [];

		foreach (['min', 'tested'] as $key) {
			$version = is_string($says[$key] ?? null) ? trim($says[$key]) : '';

			$found[$key] = preg_match('/\A\d{1,4}(\.\d{1,4}){0,2}\z/', $version) ? $version : '';
		}

		return $found;
	}

	/**
	 * The f-commerce version this extension needs, when the shop's is older
	 *
	 * @param array{min: string, tested: string} $found
	 * @param string                             $shop
	 *
	 * @return string empty when the shop is new enough
	 */
	public static function needs(array $found, string $shop = VERSION): string {
		return $found['min'] !== '' && version_compare(self::full($shop), self::full($found['min']), '<') ? $found['min'] : '';
	}

	/**
	 * Has a version with another first number come out since the extension was tested? Then something in it may have to
	 * change. An extension that does not say counts as not tested.
	 *
	 * @param array{min: string, tested: string} $found
	 * @param string                             $shop
	 *
	 * @return bool
	 */
	public static function untested(array $found, string $shop = VERSION): bool {
		return $found['tested'] === '' || (int)$found['tested'] < (int)$shop;
	}

	/**
	 * 3.6 is 3.6.0
	 */
	private static function full(string $version): string {
		return $version . str_repeat('.0', max(0, 2 - substr_count($version, '.')));
	}
}
