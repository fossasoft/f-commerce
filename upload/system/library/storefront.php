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
		// Pictures
		'storefront_webp'              => 1
	];

	/**
	 * What the visitor said about cookies
	 *
	 * @param object $config
	 * @param object $request
	 *
	 * @return bool|null null when the shop asks and the visitor has not answered
	 */
	public static function consent(object $config, object $request): ?bool {
		if (!$config->get('config_cookie_id')) {
			return true;
		}

		return isset($request->cookie['policy']) ? (bool)$request->cookie['policy'] : null;
	}

	/**
	 * Code that waits for cookies: as it is after a yes, kept aside until the visitor answers, and nothing after a no
	 *
	 * @param string    $html
	 * @param bool|null $consent
	 *
	 * @return string
	 */
	public static function afterConsent(string $html, ?bool $consent): string {
		if ($consent || trim($html) === '') {
			return $html;
		}

		return $consent === null ? '<template data-fc-consent>' . $html . '</template>' : '';
	}
}
