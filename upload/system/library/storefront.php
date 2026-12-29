<?php
namespace Fcommerce\System\Library;
/**
 * Class Storefront
 *
 * What the shop and the admin share for Design > Storefront: the settings and their defaults.
 */
class Storefront {
	/**
	 * Every setting of Design > Storefront, with the value a new shop starts with
	 */
	public const DEFAULTS = [
		// Cart
		'storefront_cart'              => 'drawer',
		'storefront_after_add'         => 'drawer',
		'storefront_suggest'           => 1,
		'storefront_suggest_limit'     => 3,
		'storefront_suggest_fill'      => 1,
		// Free shipping
		'storefront_free_status'       => 1,
		'storefront_free_source'       => 'method',
		'storefront_free_amount'       => '',
		'storefront_free_weight'       => '',
		// Search
		'storefront_search'            => 1,
		'storefront_search_limit'      => 6,
		'storefront_search_min'        => 2,
		// Lists
		'storefront_list_ajax'         => 1,
		'storefront_list_more'         => 'pages',
		'storefront_list_children'     => 0,
		'storefront_stock'             => 0,
		'storefront_filter_price'      => 1,
		'storefront_filter_brand'      => 1,
		'storefront_filter_stock'      => 1,
		'storefront_filter_special'    => 1,
		// Badges
		'storefront_badge_sale'        => 1,
		'storefront_badge_new'         => 0,
		'storefront_badge_free'        => 1,
		'storefront_badge_cod'         => '',
		'storefront_badge_low'         => 0,
		'storefront_badge_sold_out'    => 1,
		// Checkout
		'storefront_checkout_guarantee' => 'full',
		// Pictures
		'storefront_webp'              => 1
	];

	/**
	 * What a visitor can say yes or no to, besides the cookies that the shop needs
	 */
	public const COOKIES = ['statistics', 'marketing'];

	/**
	 * What the visitor said about cookies
	 *
	 * @param object $config
	 * @param object $request
	 * @param string $kind    statistics or marketing. Without it: a yes to all of them.
	 *
	 * @return bool|null null when the shop asks and the visitor has not answered
	 */
	public static function consent(object $config, object $request, string $kind = ''): ?bool {
		if (!$config->get('config_cookie_id')) {
			return true;
		}

		if (!isset($request->cookie['policy'])) {
			return null;
		}

		// Next to "policy" is what a visitor chose one by one. Code from before 3.2 sees a no, unless it is a yes to all.
		return $request->cookie['policy'] || ($kind !== '' && ($request->cookie['policy_choice'] ?? '') === $kind);
	}

	/**
	 * The kind of cookies of an analytics extension, as System > EU law has it
	 *
	 * @param object $config
	 * @param string $code   of the extension
	 *
	 * @return string statistics or marketing, empty when it waits for a yes to all
	 */
	public static function kind(object $config, string $code): string {
		$kinds = $config->get('legal_cookie_kinds');

		return is_array($kinds) && in_array($kinds[$code] ?? '', self::COOKIES, true) ? $kinds[$code] : '';
	}

	/**
	 * Code that waits for cookies: as it is after a yes, kept aside until the visitor answers, and nothing after a no
	 *
	 * @param string    $html
	 * @param bool|null $consent
	 * @param string    $kind    statistics or marketing, when it does not wait for a yes to all
	 *
	 * @return string
	 */
	public static function afterConsent(string $html, ?bool $consent, string $kind = ''): string {
		if ($consent || trim($html) === '') {
			return $html;
		}

		return $consent === null ? '<template data-fc-consent' . ($kind !== '' ? '="' . $kind . '"' : '') . '>' . $html . '</template>' : '';
	}

	/**
	 * Design > Custom Code: when the code of a place runs. 0 is at once, 1 after a yes to all, 2 and 3 after a yes to one kind.
	 *
	 * @param string $html
	 * @param int    $wait
	 * @param object $config
	 * @param object $request
	 *
	 * @return string
	 */
	public static function customCode(string $html, int $wait, object $config, object $request): string {
		if (!$wait) {
			return $html;
		}

		$kind = [2 => 'statistics', 3 => 'marketing'][$wait] ?? '';

		return self::afterConsent($html, self::consent($config, $request, $kind), $kind);
	}
}
