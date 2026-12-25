<?php
namespace Fcommerce\System\Library\Builder;
/**
 * Class Html
 *
 * Text with bold, links and lists, as the Page Builder allows it. The text is taken apart and written again from the
 * list below: what is not on the list cannot come through, whatever it looks like.
 *
 * @package Fcommerce\System\Library\Builder
 */
class Html {
	/**
	 * Elements that stay
	 */
	private const TAGS = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'strong', 'em', 'u', 's', 'sub', 'sup', 'small', 'a', 'br'];
	/**
	 * Elements that stay in one line of text
	 */
	private const INLINE = ['strong', 'em', 'u', 's', 'sub', 'sup', 'small', 'a', 'br'];
	/**
	 * Other names for the same thing
	 */
	private const ALIAS = ['b' => 'strong', 'i' => 'em', 'del' => 's', 'strike' => 's', 'div' => 'p', 'section' => 'p', 'article' => 'p', 'tr' => 'p', 'dt' => 'p', 'dd' => 'p', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'];
	/**
	 * Elements that go together with everything in them
	 */
	private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'textarea', 'select', 'title', 'noscript', 'noembed', 'noframes', 'svg', 'math', 'head', 'xmp', 'plaintext', 'audio', 'video', 'canvas', 'form'];
	/**
	 * Elements that cannot be inside each other
	 */
	private const BLOCKS = ['p', 'h2', 'h3', 'h4'];

	/**
	 * Clean
	 *
	 * @param string $html
	 * @param bool   $inline only what fits in one line of text: no paragraphs and lists
	 *
	 * @return string
	 */
	public static function clean(string $html, bool $inline = false): string {
		if ($html === '') {
			return '';
		}

		$html = mb_scrub($html, 'UTF-8');

		if (!str_contains($html, '<') && !str_contains($html, '&')) {
			return self::escape($html);
		}

		if (!preg_match_all('~<!--.*?-->|<[!?][^>]*+>|<(/?)([a-zA-Z][a-zA-Z0-9:-]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>|[^<]++|<~s', $html, $tokens, PREG_SET_ORDER)) {
			return self::escape(strip_tags($html));
		}

		$allowed = array_flip($inline ? self::INLINE : self::TAGS);

		$output = '';
		$open = [];
		$drop = '';
		$depth = 0;

		foreach ($tokens as $token) {
			$tag = strtolower($token[2] ?? '');

			// Inside something that goes as a whole: only its own end counts
			if ($drop !== '') {
				if ($tag === $drop) {
					$depth += $token[1] === '/' ? -1 : 1;

					if (!$depth) {
						$drop = '';
					}
				}

				continue;
			}

			if ($tag === '') {
				if ($token[0] === '<' || $token[0][0] !== '<') {
					$output .= self::escape(html_entity_decode($token[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				}

				continue;
			}

			$end = $token[1] === '/';

			if (in_array($tag, self::DROP, true)) {
				if (!$end && $tag !== 'embed' && !str_ends_with(rtrim($token[3]), '/')) {
					$drop = $tag;
					$depth = 1;
				}

				continue;
			}

			$tag = self::ALIAS[$tag] ?? $tag;

			if (!isset($allowed[$tag])) {
				// The words on both sides of what goes must not grow together
				if ($inline && in_array($tag, self::TAGS, true) && $output !== '' && !str_ends_with($output, ' ')) {
					$output .= ' ';
				}

				continue;
			}

			if ($tag === 'br') {
				$output .= '<br>';

				continue;
			}

			if ($end) {
				$at = array_search($tag, array_reverse($open, true), true);

				if ($at !== false) {
					while (count($open) > $at) {
						$output .= '</' . array_pop($open) . '>';
					}
				}

				continue;
			}

			if (count($open) >= 20) {
				continue;
			}

			// A paragraph ends where the next one starts, and so does a list item
			$closes = in_array($tag, self::BLOCKS, true) || in_array($tag, ['ul', 'ol', 'blockquote'], true) ? self::BLOCKS : ($tag === 'li' ? ['li', ...self::BLOCKS] : ($tag === 'a' ? ['a'] : []));

			if ($closes) {
				for ($i = count($open) - 1; $i >= 0; $i--) {
					// Not out of the list or the quote it is in
					if (in_array($open[$i], ['ul', 'ol', 'blockquote'], true) || ($open[$i] === 'li' && $tag !== 'li')) {
						break;
					}

					if (in_array($open[$i], $closes, true)) {
						while (count($open) > $i) {
							$output .= '</' . array_pop($open) . '>';
						}

						break;
					}
				}
			}

			// An item needs a list
			if ($tag === 'li' && !array_intersect(['ul', 'ol'], $open)) {
				$output .= '<ul>';
				$open[] = 'ul';
			}

			if ($tag === 'a') {
				$url = preg_match('~(?:^|\s)href\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $token[3], $match) ? self::url(html_entity_decode($match[4] ?? $match[3] ?? $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';

				if ($url === '') {
					continue;
				}

				$blank = preg_match('~(?:^|\s)target\s*=\s*["\']?_blank~i', $token[3]);

				$output .= '<a href="' . self::escape($url) . '"' . ($blank ? ' target="_blank" rel="noopener"' : '') . '>';
			} else {
				$output .= '<' . $tag . '>';
			}

			$open[] = $tag;
		}

		while ($open) {
			$output .= '</' . array_pop($open) . '>';
		}

		// What a browser leaves behind when a text is emptied
		$output = (string)preg_replace('~<(strong|em|u|s|sub|sup|small|a)(?: [^>]*)?></\1>~', '', $output);

		return trim((string)preg_replace('~^(?:<p>(?:<br>|\s|\x{00a0})*</p>)+$|^(?:<br>)+$~u', '', $output));
	}

	/**
	 * Url
	 *
	 * @param string $url
	 *
	 * @return string an address a link may have, or nothing: web pages, email, telephone and places in this shop
	 */
	public static function url(string $url): string {
		// Browsers skip these inside an address, so "java\nscript:" is what it looks like
		$url = trim((string)preg_replace('/[\x00-\x1f\x{007f}-\x{00a0}\x{200b}-\x{200f}\x{2028}-\x{202e}\x{2060}\x{feff}]+/u', '', mb_scrub($url, 'UTF-8')));

		if ($url === '' || strlen($url) > 2000) {
			return '';
		}

		// With a scheme: only these
		if (preg_match('~^([^/?#]*):~', $url, $match)) {
			$scheme = strtolower($match[1]);

			if (!in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
				return '';
			}

			if ($scheme === 'tel') {
				return str_replace(' ', '', $url);
			}
		}

		return str_replace(' ', '%20', $url);
	}

	/**
	 * Escape
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	public static function escape(string $text): string {
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true);
	}
}
