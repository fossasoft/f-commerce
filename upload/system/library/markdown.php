<?php
namespace Fcommerce\System\Library;
/**
 * Class Markdown
 *
 * Writes the shop's texts as Markdown, for llms.txt and the .md version of each page.
 */
class Markdown {
	private const SKIP = ['script', 'style', 'noscript', 'template', 'form', 'button', 'input', 'select', 'textarea', 'svg', 'canvas', 'object', 'embed', 'head', 'title'];
	private const BLOCKS = ['p', 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'figcaption', 'address', 'details', 'summary', 'dl', 'dt', 'dd', 'center', 'fieldset'];

	/**
	 * One line that cannot break the Markdown around it
	 *
	 * @param string $text as the database has it
	 * @param int    $limit
	 *
	 * @return string
	 */
	public static function line(string $text, int $limit = 0): string {
		return str_replace(['[', ']'], ['(', ')'], Seo::plain($text, $limit));
	}

	/**
	 * HTML as Markdown: headings, lists, tables, links and pictures stay
	 *
	 * @param string $html as the database has it
	 * @param string $base the shop's address, for links without one
	 *
	 * @return string
	 */
	public static function html(string $html, string $base = ''): string {
		$html = trim(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($html === '') {
			return '';
		}

		if (!class_exists(\Dom\HTMLDocument::class)) {
			return Seo::plain($html);
		}

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR, 'UTF-8');

		return self::tidy($document->body ? self::children($document->body, $base) : '');
	}

	/**
	 * Text that someone wrote as Markdown, without what does not belong in it
	 *
	 * @param string $text as the database has it
	 *
	 * @return string
	 */
	public static function text(string $text): string {
		return self::tidy(str_replace(["\r\n", "\r"], "\n", html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	}

	/**
	 * The text of a page: its own one, unless the shop wrote something in its place or after it
	 *
	 * @param array<string, string> $texts     ai_text and ai_mode, as the model design/seo_text gives them
	 * @param string                $automatic
	 *
	 * @return string
	 */
	public static function body(array $texts, string $automatic): string {
		$own = self::text((string)($texts['ai_text'] ?? ''));

		if ($own === '') {
			return $automatic;
		}

		return ($texts['ai_mode'] ?? '') == 'append' && $automatic !== '' ? $automatic . "\n\n" . $own : $own;
	}

	/**
	 * What an assistant that asks for text/markdown gets: only when it prefers it to HTML, which no browser does
	 *
	 * @param string $accept the Accept header
	 *
	 * @return bool
	 */
	public static function preferred(string $accept): bool {
		$weights = ['text/markdown' => 0.0, 'text/html' => null, 'text/*' => null, '*/*' => null];

		foreach (explode(',', strtolower($accept)) as $part) {
			$options = array_map('trim', explode(';', $part));
			$type = array_shift($options);

			if (!array_key_exists($type, $weights)) {
				continue;
			}

			$weight = 1.0;

			foreach ($options as $option) {
				if (preg_match('/^q\s*=\s*([\d.]+)$/', $option, $match)) {
					$weight = min(1.0, (float)$match[1]);
				}
			}

			$weights[$type] = max((float)$weights[$type], $weight);
		}

		// The exact name counts before text/* and */*
		return $weights['text/markdown'] > (float)($weights['text/html'] ?? $weights['text/*'] ?? $weights['*/*'] ?? 0);
	}

	/**
	 * The address of a page's Markdown version: /product/red-shoes.md, and /index.md for the home page
	 *
	 * @param string $url  of the page, without HTML escaping
	 * @param string $base the shop's address
	 *
	 * @return string
	 */
	public static function link(string $url, string $base): string {
		$parts = explode('?', $url, 2);
		$query = $parts[1] ?? '';
		$path = rtrim($parts[0], '/');

		// Without clean addresses, or a page that has none
		if (str_ends_with($path, '/index.php') || preg_match('~(^|&)route=~', $query)) {
			return $path . (str_ends_with($path, '.php') ? '' : '/') . '?' . preg_replace('~(^|&)route=~', '$1route=seo/markdown&of=', $query ?: 'route=common/home');
		}

		return ($path === rtrim($base, '/') ? $path . '/index' : $path) . '.md' . ($query !== '' ? '?' . $query : '');
	}

	/**
	 * @param string $text
	 *
	 * @return string
	 */
	private static function tidy(string $text): string {
		$text = (string)preg_replace('/[ \t]+$/m', '', $text);
		$text = (string)preg_replace('/\n{3,}/', "\n\n", $text);

		return trim($text, "\n");
	}

	/**
	 * @param \Dom\Node $node
	 * @param string    $base
	 *
	 * @return string
	 */
	private static function children(\Dom\Node $node, string $base): string {
		$text = '';

		foreach ($node->childNodes as $child) {
			$text .= self::node($child, $base);
		}

		return $text;
	}

	/**
	 * @param \Dom\Node $node
	 * @param string    $base
	 *
	 * @return string
	 */
	private static function node(\Dom\Node $node, string $base): string {
		if ($node instanceof \Dom\Text) {
			return (string)preg_replace('/[\s\x{00a0}]+/u', ' ', $node->data);
		}

		if (!$node instanceof \Dom\Element) {
			return '';
		}

		$name = strtolower($node->localName);

		if (in_array($name, self::SKIP)) {
			return '';
		}

		switch ($name) {
			case 'br':
				return "\n";
			case 'hr':
				return "\n\n---\n\n";
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$text = self::inline($node, $base);

				// The page's own heading is the only one of the first level
				return $text === '' ? '' : "\n\n" . str_repeat('#', max(2, (int)$name[1])) . ' ' . $text . "\n\n";
			case 'strong':
			case 'b':
				return self::around($node, $base, '**');
			case 'em':
			case 'i':
				return self::around($node, $base, '*');
			case 'code':
				return self::around($node, $base, '`');
			case 'a':
				$text = self::inline($node, $base);
				$link = self::address((string)$node->getAttribute('href'), $base);

				return $text === '' || $link === '' ? $text : '[' . $text . '](' . $link . ')';
			case 'img':
				$link = self::address((string)$node->getAttribute('src'), $base);

				return $link === '' ? '' : '![' . self::line((string)$node->getAttribute('alt')) . '](' . $link . ')';
			case 'iframe':
				$link = self::address((string)$node->getAttribute('src'), $base);

				return $link === '' ? '' : "\n\n<" . $link . ">\n\n";
			case 'ul':
			case 'ol':
				return "\n\n" . self::list($node, $base, $name == 'ol') . "\n\n";
			case 'table':
				return "\n\n" . self::table($node, $base) . "\n\n";
			case 'blockquote':
				return "\n\n" . preg_replace('/^/m', '> ', self::tidy(self::children($node, $base))) . "\n\n";
		}

		$text = self::children($node, $base);

		return in_array($name, self::BLOCKS) ? "\n\n" . (string)preg_replace('/^ +/m', '', trim($text, ' ')) . "\n\n" : $text;
	}

	/**
	 * @param \Dom\Element $node
	 * @param string       $base
	 *
	 * @return string everything inside, on one line
	 */
	private static function inline(\Dom\Element $node, string $base): string {
		return trim((string)preg_replace('/\s+/u', ' ', self::children($node, $base)));
	}

	/**
	 * @param \Dom\Element $node
	 * @param string       $base
	 * @param string       $mark
	 *
	 * @return string
	 */
	private static function around(\Dom\Element $node, string $base, string $mark): string {
		$text = self::children($node, $base);

		// Around paragraphs or nothing at all, the marks would only be noise
		if (trim($text) === '' || str_contains(trim($text), "\n")) {
			return $text;
		}

		preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $match);

		return $match[1] . $mark . trim($match[2], '*`') . $mark . $match[3];
	}

	/**
	 * @param \Dom\Element $node
	 * @param string       $base
	 * @param bool         $numbers
	 *
	 * @return string
	 */
	private static function list(\Dom\Element $node, string $base, bool $numbers): string {
		$lines = [];

		foreach ($node->childNodes as $child) {
			if (!$child instanceof \Dom\Element || strtolower($child->localName) != 'li') {
				continue;
			}

			$mark = $numbers ? (count($lines) + 1) . '. ' : '- ';
			$text = (string)preg_replace('/\n{2,}/', "\n", self::tidy(ltrim(self::children($child, $base))));

			if (trim($text) !== '') {
				$lines[] = $mark . str_replace("\n", "\n" . str_repeat(' ', strlen($mark)), $text);
			}
		}

		return implode("\n", $lines);
	}

	/**
	 * @param \Dom\Element $node
	 * @param string       $base
	 *
	 * @return string
	 */
	private static function table(\Dom\Element $node, string $base): string {
		$rows = [];

		foreach ($node->querySelectorAll('tr') as $row) {
			$cells = [];

			foreach ($row->childNodes as $cell) {
				if ($cell instanceof \Dom\Element && in_array(strtolower($cell->localName), ['td', 'th'])) {
					$cells[] = str_replace('|', '\\|', self::inline($cell, $base));
				}
			}

			if (array_filter($cells, 'strlen')) {
				$rows[] = $cells;
			}
		}

		if (!$rows) {
			return '';
		}

		$width = max(array_map('count', $rows));
		$lines = [];

		foreach ($rows as $i => $cells) {
			$lines[] = '| ' . implode(' | ', array_pad($cells, $width, '')) . ' |';

			if (!$i) {
				$lines[] = '|' . str_repeat(' --- |', $width);
			}
		}

		return implode("\n", $lines);
	}

	/**
	 * @param string $link
	 * @param string $base
	 *
	 * @return string an address that works outside the shop, or nothing
	 */
	private static function address(string $link, string $base): string {
		$link = str_replace([' ', '(', ')'], ['%20', '%28', '%29'], trim($link));

		if ($link === '' || $link[0] == '#') {
			return '';
		}

		if (str_starts_with($link, '//')) {
			return 'https:' . $link;
		}

		if (preg_match('~^([a-z][a-z0-9+.-]*):~i', $link, $match)) {
			return in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel']) ? $link : '';
		}

		if ($link[0] == '/') {
			return preg_match('~^https?://[^/]+~i', $base, $match) ? $match[0] . $link : $link;
		}

		return rtrim($base, '/') . '/' . $link;
	}
}
