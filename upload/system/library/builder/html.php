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
	 * What a description from somebody else may have besides, and the attributes of any element
	 */
	private const RICH = ['b', 'i', 'del', 'div', 'span', 'h1', 'h5', 'h6', 'table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'img', 'figure', 'figcaption', 'hr', 'pre', 'code', 'dl', 'dt', 'dd', 'section', 'article', 'abbr', 'cite', 'q', 'mark', 'details', 'summary', 'center', 'font'];
	private const EMPTY = ['br', 'hr', 'img', 'col'];
	private const ATTRIBUTES = ['class', 'title', 'alt', 'lang', 'dir', 'align', 'valign', 'width', 'height', 'colspan', 'rowspan', 'scope', 'border', 'color', 'face', 'size', 'start', 'type', 'loading'];
	private const STYLES = ['color', 'background-color', 'text-align', 'vertical-align', 'font-size', 'font-weight', 'font-style', 'font-family', 'line-height', 'text-decoration', 'text-transform', 'width', 'max-width', 'height', 'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom', 'padding', 'padding-left', 'padding-right', 'padding-top', 'padding-bottom', 'border', 'border-collapse', 'border-color', 'border-width', 'border-style', 'border-radius', 'float', 'clear', 'list-style', 'list-style-type', 'white-space'];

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
	 * A description that somebody else wrote, such as a supplier: with its tables, pictures and colours, without programs, forms and
	 * frames. The same as in clean(): what is not on the lists above cannot come through.
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	public static function safe(string $html): string {
		$html = mb_scrub($html, 'UTF-8');

		if (!preg_match_all('~<!--.*?-->|<[!?][^>]*+>|<(/?)([a-zA-Z][a-zA-Z0-9:-]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>|[^<]++|<~s', $html, $tokens, PREG_SET_ORDER)) {
			return self::escape(strip_tags($html));
		}

		$allowed = array_flip([...self::TAGS, ...self::RICH]);
		$output = $drop = '';
		$open = [];
		$depth = 0;

		foreach ($tokens as $token) {
			$tag = strtolower($token[2] ?? '');

			if ($drop !== '') {
				if ($tag === $drop) {
					$depth += $token[1] === '/' ? -1 : 1;
					$drop = $depth ? $drop : '';
				}

				continue;
			}

			if ($tag === '') {
				// Text keeps its entities, and a sign that begins nothing is only a sign
				if ($token[0] === '<') {
					$output .= '&lt;';
				} elseif ($token[0][0] !== '<') {
					$output .= str_replace('>', '&gt;', $token[0]);
				}

				continue;
			}

			if (in_array($tag, self::DROP, true)) {
				if ($token[1] !== '/' && $tag !== 'embed' && !str_ends_with(rtrim($token[3]), '/')) {
					$drop = $tag;
					$depth = 1;
				}

				continue;
			}

			if (!isset($allowed[$tag])) {
				continue;
			}

			if ($token[1] === '/') {
				$at = array_search($tag, array_reverse($open, true), true);

				while ($at !== false && count($open) > $at) {
					$output .= '</' . array_pop($open) . '>';
				}

				continue;
			}

			$attributes = self::attributes($tag, $token[3]);

			// A picture without an address
			if ($tag === 'img' && !str_contains($attributes, ' src=')) {
				continue;
			}

			$output .= '<' . $tag . $attributes . '>';

			if (!in_array($tag, self::EMPTY, true)) {
				$open[] = $tag;
			}
		}

		while ($open) {
			$output .= '</' . array_pop($open) . '>';
		}

		return trim($output);
	}

	/**
	 * The attributes of an element that may stay, written again
	 */
	private static function attributes(string $tag, string $text): string {
		preg_match_all('~([a-zA-Z][a-zA-Z0-9_:-]*+)\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\'>]++))~', $text, $found, PREG_SET_ORDER);

		$attributes = [];

		foreach ($found as $match) {
			$name = strtolower($match[1]);
			$value = html_entity_decode($match[4] ?? $match[3] ?? $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

			if (isset($attributes[$name])) {
				continue;
			}

			if ($name === 'style') {
				$value = self::style($value);
			} elseif (($name === 'href' && $tag === 'a') || ($name === 'src' && $tag === 'img')) {
				$value = self::url($value);

				if ($name === 'src' && preg_match('~^(?:mailto|tel):~i', $value)) {
					$value = '';
				}
			} elseif ($name === 'target' && $tag === 'a') {
				$value = strtolower($value) === '_blank' ? '_blank' : '';
			} elseif (!in_array($name, self::ATTRIBUTES, true)) {
				continue;
			}

			if ($value !== '' || $name === 'alt') {
				$attributes[$name] = $name . '="' . self::escape($value) . '"';
			}
		}

		if (isset($attributes['target'])) {
			$attributes['rel'] = 'rel="noopener"';
		}

		return $attributes ? ' ' . implode(' ', $attributes) : '';
	}

	/**
	 * Colours and sizes, nothing that loads something or lies over the page
	 */
	private static function style(string $style): string {
		$rules = [];

		foreach (explode(';', $style) as $rule) {
			[$name, $value] = array_map('trim', explode(':', $rule, 2) + [1 => '']);

			if (in_array(strtolower($name), self::STYLES, true) && $value !== '' && preg_match('/^[\p{L}\p{N}\s#%.,!()\'"-]+$/u', $value) && !preg_match('/url|expression|image|var|env|attr/i', $value)) {
				$rules[] = strtolower($name) . ': ' . $value;
			}
		}

		return implode('; ', $rules);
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
