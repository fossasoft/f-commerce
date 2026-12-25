<?php
namespace Fcommerce\System\Library\Builder;
/**
 * Class Document
 *
 * A page of the Page Builder: settings and a tree of blocks, stored as JSON. There is no PHP, Twig or script in it.
 *
 * {"schema": 1, "settings": {...}, "blocks": [{"id": "b3f9k2", "type": "section", "v": 1, "props": {...}, "set": {...}, "blocks": [...]}]}
 *
 * @package Fcommerce\System\Library\Builder
 */
class Document {
	public const SCHEMA = 1;
	/**
	 * The most a page can have
	 */
	public const MAX_DEPTH = 8;
	public const MAX_BLOCKS = 250;
	public const MAX_BYTES = 1048576;
	/**
	 * Where a block can be hidden
	 */
	public const DEVICES = ['phone', 'tablet', 'desktop'];

	/**
	 * Blank
	 *
	 * @param array<string, mixed>             $settings
	 * @param array<int, array<string, mixed>> $blocks
	 *
	 * @return array<string, mixed>
	 */
	public static function blank(array $settings = [], array $blocks = []): array {
		return ['schema' => self::SCHEMA, 'settings' => self::settings($settings), 'blocks' => $blocks];
	}

	/**
	 * Settings of the page itself
	 *
	 * @param mixed $settings
	 *
	 * @return array{title: bool, breadcrumb: bool, columns: bool}
	 */
	public static function settings(mixed $settings): array {
		$settings = is_array($settings) ? $settings : [];

		return [
			'title'      => (bool)($settings['title'] ?? false),
			'breadcrumb' => (bool)($settings['breadcrumb'] ?? false),
			'columns'    => (bool)($settings['columns'] ?? false)
		];
	}

	/**
	 * Decode
	 *
	 * @param string $json
	 *
	 * @return array<string, mixed>|null nothing when this is not a page
	 */
	public static function decode(string $json): ?array {
		if ($json === '' || strlen($json) > self::MAX_BYTES) {
			return null;
		}

		$document = json_decode($json, true, 64);

		if (!is_array($document) || !is_array($document['blocks'] ?? null) || (int)($document['schema'] ?? 0) < 1 || (int)$document['schema'] > self::SCHEMA) {
			return null;
		}

		return $document;
	}

	/**
	 * Encode
	 *
	 * @param array<string, mixed> $document
	 *
	 * @return string
	 */
	public static function encode(array $document): string {
		return (string)json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 * Clean
	 *
	 * Only blocks and settings that exist, in places where they fit. A block of an extension that is not installed now
	 * stays in the page and is not shown: it is there again when the extension is.
	 *
	 * @param mixed  $document
	 * @param Blocks $blocks
	 *
	 * @throws \LengthException when the page has more than a page can have
	 *
	 * @return array<string, mixed>
	 */
	public static function clean(mixed $document, Blocks $blocks): array {
		$document = is_array($document) ? $document : [];
		$ids = [];
		$list = [];

		foreach (is_array($document['blocks'] ?? null) ? $document['blocks'] : [] as $block) {
			// Everything on a page is in a section. A column or a tab alone is only what is in it.
			if (is_array($block) && ($block['type'] ?? '') !== 'section') {
				$part = is_string($block['type'] ?? null) && !empty($blocks->get($block['type'])['part']);

				$block = ['type' => 'section', 'blocks' => $part ? ($block['blocks'] ?? []) : [$block]];
			}

			$clean = self::block($block, '', $blocks, $ids, 1);

			if ($clean) {
				$list[] = $clean;
			}
		}

		$clean = self::blank(self::settings($document['settings'] ?? []), $list);

		if (strlen(self::encode($clean)) > self::MAX_BYTES) {
			throw new \LengthException('size');
		}

		return $clean;
	}

	/**
	 * @param mixed                 $block
	 * @param string                $parent
	 * @param Blocks                $blocks
	 * @param array<string, string> $ids    the type of each block so far
	 * @param int                   $depth
	 *
	 * @return array<string, mixed>
	 */
	private static function block(mixed $block, string $parent, Blocks $blocks, array &$ids, int $depth): array {
		if (!is_array($block) || !is_string($block['type'] ?? null) || !preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)?$~', $block['type']) || strlen($block['type']) > 100) {
			return [];
		}

		$type = $block['type'];
		$known = $blocks->get($type);

		// Old text blocks may sit where the new version does not allow them: they go, their parent stays
		if (($known && !$blocks->fits($parent, $type)) || (!$known && ($parent === '' || !empty($blocks->get($parent)['child'])))) {
			return [];
		}

		// The page can have one of them. Before 3.3 a copied section could bring a second text of the page along: that stays.
		if (!empty($known['once']) && $type !== 'content' && in_array($type, $ids, true)) {
			return [];
		}

		if ($depth > self::MAX_DEPTH) {
			throw new \LengthException('depth');
		}

		if (count($ids) >= self::MAX_BLOCKS) {
			throw new \LengthException('blocks');
		}

		$id = is_string($block['id'] ?? null) && preg_match('/^[a-z][a-z0-9]{3,19}$/', $block['id']) && !isset($ids[$block['id']]) ? $block['id'] : self::id($ids);

		$ids[$id] = $type;

		$clean = [
			'id'    => $id,
			'type'  => $type,
			'v'     => $known ? (int)($known['version'] ?? 1) : max(1, (int)($block['v'] ?? 1)),
			'props' => $known ? $blocks->props($type, $block['props'] ?? []) : (is_array($block['props'] ?? null) ? $block['props'] : []),
			'set'   => self::set($block['set'] ?? [], !empty($known['keep']))
		];

		if (!empty($known['container']) || (!$known && !empty($block['blocks']))) {
			$clean['blocks'] = [];

			foreach (is_array($block['blocks'] ?? null) ? $block['blocks'] : [] as $child) {
				$child = self::block($child, $type, $blocks, $ids, $depth + 1);

				if ($child) {
					$clean['blocks'][] = $child;
				}
			}
		}

		return $clean;
	}

	/**
	 * What every block has: where it is shown, a name for links to it and classes for custom CSS
	 *
	 * @param mixed $set
	 * @param bool  $keep it is always there, so it cannot be hidden
	 *
	 * @return array<string, mixed>
	 */
	private static function set(mixed $set, bool $keep = false): array {
		$set = is_array($set) ? $set : [];
		$clean = [];

		if ($keep) {
			unset($set['hide'], $set['languages']);
		}

		$hide = array_values(array_intersect(self::DEVICES, is_array($set['hide'] ?? null) ? $set['hide'] : []));

		if ($hide) {
			$clean['hide'] = $hide;
		}

		$languages = array_values(array_unique(array_filter(is_array($set['languages'] ?? null) ? $set['languages'] : [], static fn (mixed $code): bool => is_string($code) && preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code) === 1)));

		if ($languages) {
			$clean['languages'] = array_slice($languages, 0, 100);
		}

		$anchor = is_string($set['anchor'] ?? null) ? mb_substr(trim((string)preg_replace('/[^\p{L}\p{N}_-]+/u', '-', mb_strtolower($set['anchor'], 'UTF-8')), '-'), 0, 60, 'UTF-8') : '';

		if ($anchor !== '') {
			$clean['anchor'] = $anchor;
		}

		$class = is_string($set['class'] ?? null) ? substr(trim((string)preg_replace('/\s+/', ' ', (string)preg_replace('/[^A-Za-z0-9_ -]+/', '', $set['class']))), 0, 200) : '';

		if ($class !== '') {
			$clean['class'] = $class;
		}

		return $clean;
	}

	/**
	 * Id
	 *
	 * @param array<string, mixed> $ids the ones that are taken
	 *
	 * @return string
	 */
	public static function id(array $ids = []): string {
		do {
			$id = 'b' . bin2hex(random_bytes(4));
		} while (isset($ids[$id]));

		return $id;
	}

	/**
	 * Pick
	 *
	 * @param mixed  $texts    a text for each language
	 * @param string $language
	 * @param string $default  the shop's own language
	 *
	 * @return string the text in this language; when there is none, in the shop's own; when there is none either, the first
	 */
	public static function pick(mixed $texts, string $language, string $default = ''): string {
		if (!is_array($texts)) {
			return is_scalar($texts) ? (string)$texts : '';
		}

		foreach ([$language, '*', $default] as $code) {
			if (isset($texts[$code]) && $texts[$code] !== '') {
				return (string)$texts[$code];
			}
		}

		return (string)(reset($texts) ?: '');
	}

	/**
	 * Shown
	 *
	 * @param array<string, mixed> $block
	 * @param string               $language
	 *
	 * @return bool is this block for visitors in this language?
	 */
	public static function shown(array $block, string $language): bool {
		return empty($block['set']['languages']) || in_array($language, $block['set']['languages'], true);
	}

	/**
	 * Walk
	 *
	 * @param array<int, array<string, mixed>> $list
	 *
	 * @return \Generator<int, array<string, mixed>> every block, the outer ones first
	 */
	public static function walk(array $list): \Generator {
		foreach ($list as $block) {
			yield $block;

			if (!empty($block['blocks'])) {
				foreach (self::walk($block['blocks']) as $child) {
					yield $child;
				}
			}
		}
	}

	/**
	 * Visible
	 *
	 * @param array<int, array<string, mixed>> $list
	 * @param string                           $language count what is only for this language too; empty for no such blocks
	 * @param bool                             $tabs     count what is in a tab or behind a title too
	 *
	 * @return array<int, string> types of blocks that every visitor sees on every screen
	 */
	public static function visible(array $list, string $language = '', bool $tabs = false): array {
		$types = [];

		foreach ($list as $block) {
			if (!empty($block['set']['hide']) || (!empty($block['set']['languages']) && ($language === '' || !self::shown($block, $language)))) {
				continue;
			}

			$types[] = $block['type'];

			if (!empty($block['blocks']) && ($tabs || !in_array($block['type'], ['tabs', 'accordion'], true))) {
				$types = array_merge($types, self::visible($block['blocks'], $language, $tabs));
			}
		}

		return array_values(array_unique($types));
	}

	/**
	 * Lacks
	 *
	 * @param array<string, mixed> $document
	 * @param Blocks               $blocks
	 * @param string               $kind
	 *
	 * @return array<int, string> types of blocks that a page of this kind needs and that not every visitor would see on it
	 */
	public static function lacks(array $document, Blocks $blocks, string $kind): array {
		$need = array_keys(array_filter($blocks->all(), static fn (array $block): bool => !empty($block['keep']) && in_array($kind, $block['kinds'] ?? [$kind], true)));

		return array_values(array_diff($need, self::visible($document['blocks'] ?? [])));
	}

	/**
	 * Fill
	 *
	 * @param string                $text
	 * @param array<string, string> $values by name, as HTML
	 *
	 * @return string the text with "{name}" and the like replaced
	 */
	public static function fill(string $text, array $values): string {
		return $values && str_contains($text, '{') ? strtr($text, array_combine(array_map(static fn (string $name): string => '{' . $name . '}', array_keys($values)), $values)) : $text;
	}

	/**
	 * Text
	 *
	 * The words of a page as simple HTML: for search engines, the Markdown version of the page and assistants
	 *
	 * @param array<string, mixed> $document
	 * @param Blocks               $blocks
	 * @param string               $language
	 * @param string               $default
	 * @param string               $content what the page had before the builder, or the description of the product, for the block that shows it
	 *
	 * @return string
	 */
	public static function text(array $document, Blocks $blocks, string $language, string $default = '', string $content = ''): string {
		return self::texts($document['blocks'] ?? [], $blocks, $language, $default, $content);
	}

	/**
	 * @param array<int, array<string, mixed>> $list
	 * @param Blocks                           $blocks
	 * @param string                           $language
	 * @param string                           $default
	 * @param string                           $content
	 *
	 * @return string
	 */
	private static function texts(array $list, Blocks $blocks, string $language, string $default, string $content): string {
		$html = '';

		foreach ($list as $block) {
			// What visitors do not see: blocks for other languages and of a missing extension
			if (!self::shown($block, $language) || !$blocks->get($block['type'])) {
				continue;
			}

			if ($block['type'] === 'content' || $block['type'] === 'product_description') {
				$html .= $content . "\n";
			}

			$html .= self::words($blocks->get($block['type'])['fields'] ?? [], $block['props'] ?? [], $language, $default, $block['type'] === 'heading' ? (string)($block['props']['level'] ?? 'h2') : '');

			if (!empty($block['blocks'])) {
				$html .= self::texts($block['blocks'], $blocks, $language, $default, $content);
			}
		}

		return $html;
	}

	/**
	 * @param array<string, array<string, mixed>> $fields
	 * @param array<string, mixed>                $props
	 * @param string                              $language
	 * @param string                              $default
	 * @param string                              $level
	 *
	 * @return string
	 */
	private static function words(array $fields, array $props, string $language, string $default, string $level = ''): string {
		$html = '';

		foreach ($fields as $name => $field) {
			if (($field['type'] ?? '') === 'items') {
				foreach ($props[$name] ?? [] as $item) {
					$html .= self::words($field['fields'] ?? [], $item, $language, $default);
				}

				continue;
			}

			if (empty($field['translate'])) {
				continue;
			}

			$text = self::pick($props[$name] ?? [], $language, $default);

			if ($text === '') {
				continue;
			}

			if ($field['type'] === 'rich') {
				$html .= (empty($field['inline']) ? $text : '<p>' . $text . '</p>') . "\n";
			} else {
				$tag = $level ?: (in_array($name, ['heading', 'title', 'question'], true) ? 'h3' : 'p');

				$html .= '<' . $tag . '>' . nl2br(Html::escape($text), false) . '</' . $tag . ">\n";
			}
		}

		return $html;
	}
}
