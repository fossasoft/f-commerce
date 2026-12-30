<?php
namespace Fcommerce\System\Library;
/**
 * Class Seo
 *
 * What the shop and the admin share for search engines: the settings and their defaults, and text helpers.
 */
class Seo {
	/**
	 * Every setting of Marketing > SEO, with the value a new shop starts with
	 */
	public const DEFAULTS = [
		// Addresses
		'seo_language_hide'       => 1,
		'seo_product_short'       => 1,
		'seo_redirect'            => 1,
		'seo_auto_url'            => 1,
		'seo_not_found_log'       => 1,
		// Titles and robots
		'seo_title_suffix'        => 0,
		'seo_title_separator'     => '|',
		'seo_noindex_filter'      => 1,
		'seo_noindex_empty'       => 1,
		// Sharing
		'seo_image'               => '',
		'seo_twitter'             => '',
		// Structured data
		'seo_schema'              => 1,
		'seo_schema_faq'          => 1,
		'seo_type'                => 'OnlineStore',
		'seo_legal_name'          => '',
		'seo_vat_id'              => '',
		'seo_street'              => '',
		'seo_city'                => '',
		'seo_region'              => '',
		'seo_postcode'            => '',
		'seo_country'             => '',
		'seo_latitude'            => '',
		'seo_longitude'           => '',
		'seo_hours'               => '',
		'seo_price_range'         => '',
		'seo_profiles'            => '',
		// Delivery and returns
		'seo_shipping_status'     => 0,
		'seo_shipping_countries'  => '',
		'seo_shipping_rate'       => '',
		'seo_shipping_free'       => '',
		'seo_handling_min'        => 0,
		'seo_handling_max'        => 1,
		'seo_transit_min'         => 1,
		'seo_transit_max'         => 3,
		'seo_return_status'       => 0,
		'seo_return_days'         => 14,
		'seo_return_method'       => 'ReturnByMail',
		'seo_return_fees'         => 'ReturnFeesCustomerResponsibility',
		// Files
		'seo_sitemap'             => 1,
		'seo_sitemap_product'     => 1,
		'seo_sitemap_category'    => 1,
		'seo_sitemap_manufacturer' => 1,
		'seo_sitemap_information' => 1,
		'seo_sitemap_article'     => 1,
		'seo_sitemap_image'       => 1,
		'seo_robots'              => '',
		'seo_bots'                => [],
		'seo_llms'                => 1,
		'seo_llms_full'           => 1,
		'seo_llms_intro'          => '',
		'seo_markdown'            => 1,
		'seo_markdown_accept'     => 1,
		// Search engines
		'seo_google'              => '',
		'seo_bing'                => '',
		'seo_yandex'              => '',
		'seo_pinterest'           => '',
		'seo_facebook'            => '',
		'seo_indexnow'            => 0,
		'seo_indexnow_key'        => ''
	];
	/**
	 * AI services that read shops, and what they read them for
	 */
	public const BOTS = [
		'GPTBot'             => 'training',
		'OAI-SearchBot'      => 'search',
		'ChatGPT-User'       => 'search',
		'ClaudeBot'          => 'training',
		'Claude-SearchBot'   => 'search',
		'Claude-User'        => 'search',
		'PerplexityBot'      => 'search',
		'Google-Extended'    => 'training',
		'Applebot-Extended'  => 'training',
		'Meta-ExternalAgent' => 'training',
		'Amazonbot'          => 'search',
		'Bytespider'         => 'training',
		'CCBot'              => 'training'
	];
	/**
	 * Kinds of page with their own texts: the key in seo_url, the table, the id and name columns
	 */
	public const PAGES = [
		'product'      => ['key' => 'product_id', 'id' => 'product_id', 'name' => 'name'],
		'category'     => ['key' => 'path', 'id' => 'category_id', 'name' => 'name'],
		'manufacturer' => ['key' => 'manufacturer_id', 'id' => 'manufacturer_id', 'name' => 'name'],
		'information'  => ['key' => 'information_id', 'id' => 'information_id', 'name' => 'title'],
		'article'      => ['key' => 'article_id', 'id' => 'article_id', 'name' => 'name'],
		'topic'        => ['key' => 'topic_id', 'id' => 'topic_id', 'name' => 'name']
	];
	/**
	 * Pages that search engines may keep, and that have a Markdown version. Everything else, such as the cart and the account, is private.
	 */
	public const INDEX = [
		'common/home',
		'product/product',
		'product/category',
		'product/manufacturer',
		'product/manufacturer.info',
		'product/special',
		'information/information',
		'information/contact',
		'information/sitemap',
		'cms/blog',
		'cms/blog.info'
	];
	/**
	 * What a visitor can choose in a list. With one of these in its address, it is not the page itself any more.
	 */
	public const FILTERS = ['filter', 'sort', 'order', 'limit', 'search', 'tag', 'author', 'price', 'brand', 'stock', 'sale'];
	/**
	 * Where the text of a page's Markdown version can come from: the page itself, the shop's own text, or both
	 */
	public const MODES = ['generated', 'replace', 'append'];
	/**
	 * What a page can have next to its title and description, and the longest it may be
	 */
	public const TEXTS = [
		'heading'           => 255,
		'image_alt'         => 255,
		'share_title'       => 255,
		'share_description' => 500,
		'ai_text'           => 50000
	];
	/**
	 * Greek letters in Latin ones, after ELOT 743
	 */
	private const GREEK = [
		'αυ' => 'av', 'αύ' => 'av', 'ευ' => 'ev', 'εύ' => 'ev', 'ου' => 'ou', 'ού' => 'ou', 'γγ' => 'ng', 'γξ' => 'nx', 'γχ' => 'nch', 'μπ' => 'mp',
		'α' => 'a', 'ά' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'έ' => 'e', 'ζ' => 'z', 'η' => 'i', 'ή' => 'i', 'θ' => 'th', 'ι' => 'i', 'ί' => 'i', 'ϊ' => 'i', 'ΐ' => 'i',
		'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'ό' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'ύ' => 'y', 'ϋ' => 'y', 'ΰ' => 'y',
		'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o', 'ώ' => 'o'
	];
	private const LATIN = [
		'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
		'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ý' => 'y', 'ÿ' => 'y',
		'ă' => 'a', 'ą' => 'a', 'ć' => 'c', 'č' => 'c', 'ď' => 'd', 'đ' => 'd', 'ę' => 'e', 'ě' => 'e', 'ğ' => 'g', 'ı' => 'i', 'ł' => 'l', 'ń' => 'n', 'ň' => 'n', 'ř' => 'r', 'ś' => 's', 'ș' => 's', 'ş' => 's', 'š' => 's',
		'ț' => 't', 'ţ' => 't', 'ť' => 't', 'ů' => 'u', 'ű' => 'u', 'ő' => 'o', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z'
	];
	private const CYRILLIC = [
		'щ' => 'sht', 'ж' => 'zh', 'ч' => 'ch', 'ш' => 'sh', 'ю' => 'yu', 'я' => 'ya', 'ц' => 'ts', 'х' => 'h', 'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'з' => 'z', 'и' => 'i', 'й' => 'y',
		'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'ъ' => 'a', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'і' => 'i', 'ї' => 'yi', 'є' => 'ye'
	];

	/**
	 * Small letters without accents, and Greek and Cyrillic ones as Latin: "Crème Brûlée" becomes "creme brulee"
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	public static function latin(string $text): string {
		$text = strtr(mb_strtolower($text, 'UTF-8'), self::GREEK + self::LATIN + self::CYRILLIC);

		return (string)preg_replace('/[\x{0300}-\x{036f}\'’`]/u', '', $text);
	}

	/**
	 * A page address made from a name: "Crème Brûlée 2" becomes "creme-brulee-2"
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	public static function slug(string $text): string {
		$text = self::latin(self::plain($text));
		$text = (string)preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);

		return trim(mb_substr(trim($text, '-'), 0, 100, 'UTF-8'), '-');
	}

	/**
	 * Text without HTML, on one line
	 *
	 * @param string $html as the database has it
	 * @param int    $limit the longest it may be, cut at a word; 0 for all
	 *
	 * @return string
	 */
	public static function plain(string $html, int $limit = 0): string {
		$text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = (string)preg_replace('~<(script|style)\b.*?</\1>~is', ' ', $text);
		$text = strip_tags((string)preg_replace('~<(/?(p|div|li|ul|ol|h[1-6]|tr|td|th|table|section)\b|br)~i', ' <$1', $text));
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = trim((string)preg_replace('/[\s\x{00a0}]+/u', ' ', $text));

		if ($limit && mb_strlen($text, 'UTF-8') > $limit) {
			$text = mb_substr($text, 0, $limit - 1, 'UTF-8');
			$space = mb_strrpos($text, ' ', 0, 'UTF-8');

			if ($space !== false && $space > $limit / 2) {
				$text = mb_substr($text, 0, $space, 'UTF-8');
			}

			$text = rtrim($text, " ,.;:-") . '…';
		}

		return $text;
	}

	/**
	 * A title or description made from a pattern: "{name} | {brand}" becomes "Fossa Mug | Fossa", and "Fossa Mug" for a product without a brand
	 *
	 * @param string                $pattern
	 * @param array<string, string> $values  plain text by name; {text|80} takes up to 80 letters of it
	 *
	 * @return string empty when there was nothing to put in it
	 */
	public static function pattern(string $pattern, array $values): string {
		$found = false;

		$text = (string)preg_replace_callback('/\{(\w+)(?:\|(\d{1,3}))?\}/', static function (array $match) use ($values, &$found): string {
			$value = trim($values[$match[1]] ?? '');

			$found = $found || ($value !== '' && $match[1] != 'shop');

			return isset($match[2]) ? self::plain(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'), max(10, (int)$match[2])) : $value;
		}, $pattern);

		if (!$found) {
			return '';
		}

		// What stood between a value and one that is missing goes too
		$text = (string)preg_replace('/\s+/u', ' ', str_replace(['()', '( )'], '', $text));
		$text = (string)preg_replace('/(?:(?:^|\s)[|\/,:·–—-]+)+(?=\s[|\/,:·–—-]+(?:\s|$))/u', '', $text);

		return (string)preg_replace('/^[\s|\/,:·–—-]+|[\s|\/,:·–—-]+$/u', '', $text);
	}

	/**
	 * Questions and answers in a text: every heading, or bold line, that ends in a question mark, with the text up to the next one
	 *
	 * @param string $html as the database has it
	 *
	 * @return array<int, array{question: string, answer: string}>
	 */
	public static function questions(string $html): array {
		$html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$parts = preg_split('~(<h[2-6]\b[^>]*>.*?</h[2-6]>|<summary\b[^>]*>.*?</summary>|<p\b[^>]*>\s*<(?:strong|b)\b[^>]*>[^<]*</(?:strong|b)>\s*</p>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
		$questions = [];

		for ($i = 1; $i < count((array)$parts); $i += 2) {
			$question = self::plain($parts[$i]);
			$answer = self::plain($parts[$i + 1] ?? '');

			// ";" and "·"-less U+037E are question marks in Greek
			if ($answer !== '' && preg_match('/[?;\x{037e}？]$/u', $question)) {
				$questions[] = ['question' => $question, 'answer' => $answer];
			}
		}

		return $questions;
	}

	/**
	 * JSON that is safe inside a <script> element
	 *
	 * @param array<mixed> $data
	 *
	 * @return string
	 */
	public static function json(array $data): string {
		return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 * The lines of a text setting
	 *
	 * @param mixed $text
	 *
	 * @return array<int, string>
	 */
	public static function lines($text): array {
		return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')) ?: []), 'strlen'));
	}
}
