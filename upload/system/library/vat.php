<?php
namespace Fcommerce\System\Library;
/**
 * Class Vat
 *
 * EU VAT numbers: how they are written, whether they can be right, and what VIES, the register of the European
 * Commission, says about them.
 */
class Vat {
	/**
	 * How the number looks after the country's letters
	 */
	private const FORMATS = [
		'AT' => 'U\d{8}', 'BE' => '[01]\d{9}', 'BG' => '\d{9,10}', 'CY' => '\d{8}[A-Z]', 'CZ' => '\d{8,10}', 'DE' => '\d{9}', 'DK' => '\d{8}', 'EE' => '\d{9}', 'EL' => '\d{9}',
		'ES' => '[A-Z0-9]\d{7}[A-Z0-9]', 'FI' => '\d{8}', 'FR' => '[A-Z0-9]{2}\d{9}', 'HR' => '\d{11}', 'HU' => '\d{8}', 'IE' => '\d[A-Z0-9+*]\d{5}[A-Z]{1,2}', 'IT' => '\d{11}', 'LT' => '(\d{9}|\d{12})',
		'LU' => '\d{8}', 'LV' => '\d{11}', 'MT' => '\d{8}', 'NL' => '[A-Z0-9+*]{12}', 'PL' => '\d{10}', 'PT' => '\d{9}', 'RO' => '\d{2,10}', 'SE' => '\d{12}', 'SI' => '\d{8}', 'SK' => '\d{10}', 'XI' => '(\d{9}|\d{12}|(GD|HA)\d{3})'
	];

	/**
	 * Splits a VAT number in its country and its number. Spaces, dots and dashes do not matter.
	 *
	 * @param string $vat
	 * @param string $country the country when the number has none, such as GR
	 *
	 * @return array{country: string, number: string} the country as VIES writes it: EL for Greece
	 */
	public static function split(string $vat, string $country): array {
		$vat = strtoupper((string)preg_replace('/[\s.\-\/]/', '', $vat));
		$country = strtoupper($country);

		if (preg_match('/^(GR|EL)(\d.*)$/', $vat, $match)) {
			return ['country' => 'EL', 'number' => $match[2]];
		}

		// Letters in front are the country only when the rest fits: a Spanish number may start with "ES" or with "B"
		if (preg_match('/^([A-Z]{2})(.+)$/', $vat, $match) && isset(self::FORMATS[$match[1]]) && preg_match('/^' . self::FORMATS[$match[1]] . '$/', $match[2])) {
			return ['country' => $match[1], 'number' => $match[2]];
		}

		return ['country' => $country == 'GR' ? 'EL' : $country, 'number' => $vat];
	}

	/**
	 * Is the country in the EU VAT system?
	 *
	 * @param string $country
	 *
	 * @return bool
	 */
	public static function isEu(string $country): bool {
		return isset(self::FORMATS[$country == 'GR' ? 'EL' : $country]);
	}

	/**
	 * Can the number be right? Outside the EU anything with a digit can.
	 *
	 * @param string $country
	 * @param string $number
	 *
	 * @return bool
	 */
	public static function check(string $country, string $number): bool {
		if (!isset(self::FORMATS[$country])) {
			return (bool)preg_match('/^(?=.*\d)[A-Z0-9]{4,20}$/', $number);
		}

		if (!preg_match('/^' . self::FORMATS[$country] . '$/', $number)) {
			return false;
		}

		// The last digit of a Greek number is made from the others
		if ($country == 'EL') {
			$sum = 0;

			for ($i = 0; $i < 8; $i++) {
				$sum += (int)$number[$i] << (8 - $i);
			}

			return (int)$number && $sum % 11 % 10 === (int)$number[8];
		}

		return true;
	}

	/**
	 * Ask VIES about a number
	 *
	 * @param string $country
	 * @param string $number
	 *
	 * @return array{valid: bool, name: string, address: string}|null null when VIES gives no answer
	 */
	public static function lookup(string $country, string $number): ?array {
		if (!isset(self::FORMATS[$country]) || !preg_match('/^[A-Z0-9+*]{2,14}$/', $number)) {
			return null;
		}

		$curl = curl_init('https://ec.europa.eu/taxation_customs/vies/rest-api/ms/' . $country . '/vat/' . rawurlencode($number));

		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 4,
			CURLOPT_TIMEOUT        => 8,
			CURLOPT_PROTOCOLS_STR  => 'https',
			CURLOPT_HTTPHEADER     => ['Accept: application/json']
		]);

		$response = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

		$data = $status == 200 ? json_decode((string)$response, true) : null;

		// A country's own register may be away: that says nothing about the number
		if (!is_array($data) || !in_array($data['userError'] ?? '', ['VALID', 'INVALID'], true)) {
			return null;
		}

		$text = static fn (string $key): string => trim((string)preg_replace('/\s+/u', ' ', str_replace('---', '', (string)($data[$key] ?? ''))));

		// Greece answers with the company's name and its trade name together
		return ['valid' => (bool)$data['isValid'], 'name' => explode('||', $text('name'))[0], 'address' => $text('address')];
	}
}
