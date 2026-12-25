<?php
namespace Fcommerce\System\Library\Builder;
/**
 * Class Blocks
 *
 * What blocks the Page Builder has and which settings each of them has. The editor draws its forms from this list, and
 * a page is cleaned with it when it is saved, so a setting that is not here cannot be stored.
 *
 * An extension adds blocks of its own with files in extension/<code>/builder/, see docs/extensions.md.
 *
 * A block:
 *   container  other blocks can be in it
 *   child      only blocks of this type can be in it, such as the columns of "columns"
 *   part       it can only be where a block names it as its child
 *   kinds      only for these pages: home, information or product
 *   once       a page can have one of them
 *   keep       a page needs it: it cannot be deleted or hidden
 *
 * A field:
 *   type       line, text (more lines), rich (bold, links, lists), select, toggle, number, color, image, focus, link,
 *              icon, ids (products, categories, brands), module, order (parts that can be sorted and left out) or items
 *              (a list of things with fields of their own)
 *   tab        content (default) or look
 *   translate  a text for each language of the shop
 *   default    the value of a new block. "@name" is a text of the language file admin/language/<code>/design/page_builder.php
 *   if         shown only when another field has one of these values: ['source' => ['category']]
 *   always     the parts of an order that cannot be left out
 *
 * @package Fcommerce\System\Library\Builder
 */
class Blocks {
	/**
	 * How the groups follow each other in the editor
	 */
	public const GROUPS = ['product', 'layout', 'content', 'shop', 'extension'];
	/**
	 * Colours of the theme that a block can use. Everything else is a colour of its own, such as #ff0000.
	 */
	public const COLORS = ['primary', 'foreground', 'muted-foreground', 'background', 'muted', 'accent', 'card', 'border', 'success', 'destructive'];
	/**
	 * Pictures of the file manager
	 */
	private const IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif'];
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $blocks;

	/**
	 * Constructor
	 *
	 * @param array<int, string> $extensions codes of the installed extensions
	 */
	public function __construct(array $extensions = []) {
		$this->blocks = self::core();

		foreach (array_unique($extensions) as $extension) {
			if (!preg_match('/^[a-z0-9_]+$/', (string)$extension)) {
				continue;
			}

			foreach (glob(DIR_EXTENSION . $extension . '/builder/*.php') ?: [] as $file) {
				$name = basename($file, '.php');

				if (!preg_match('/^[a-z0-9_]+$/', $name)) {
					continue;
				}

				try {
					$block = (static fn (string $file): mixed => require($file))($file);
				} catch (\Throwable $e) {
					error_log('f-commerce: block ' . $extension . '/' . $name . ' was left out: ' . $e->getMessage());

					continue;
				}

				if (is_array($block)) {
					$this->blocks[$extension . '/' . $name] = ['group' => 'extension', 'extension' => $extension] + $block + ['icon' => 'puzzle', 'version' => 1, 'fields' => []];
				}
			}
		}
	}

	/**
	 * All
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		return $this->blocks;
	}

	/**
	 * Get
	 *
	 * @param string $type
	 *
	 * @return array<string, mixed> nothing when no such block is installed
	 */
	public function get(string $type): array {
		return $this->blocks[$type] ?? [];
	}

	/**
	 * May this block have that one in it?
	 *
	 * @param string $parent an empty string for the page itself
	 * @param string $type
	 *
	 * @return bool
	 */
	public function fits(string $parent, string $type): bool {
		if ($parent === '') {
			return $type === 'section';
		}

		if (!empty($this->blocks[$parent]['child'])) {
			return $type === $this->blocks[$parent]['child'];
		}

		if ($type === 'section' || !empty($this->blocks[$type]['part'])) {
			return false;
		}

		// Nobody knows what a block of a missing extension takes, so what is in it stays there
		return !isset($this->blocks[$parent]) || !empty($this->blocks[$parent]['container']);
	}

	/**
	 * Clean the settings of a block
	 *
	 * @param string $type
	 * @param mixed  $props
	 *
	 * @return array<string, mixed> every setting the block has, with a value it can have
	 */
	public function props(string $type, mixed $props): array {
		return self::fields($this->blocks[$type]['fields'] ?? [], is_array($props) ? $props : []);
	}

	/**
	 * @param array<string, array<string, mixed>> $fields
	 * @param array<mixed>                        $values
	 *
	 * @return array<string, mixed>
	 */
	private static function fields(array $fields, array $values): array {
		$clean = [];

		foreach ($fields as $name => $field) {
			$value = $values[$name] ?? null;

			if (!empty($field['translate'])) {
				$clean[$name] = [];

				// One text without languages is for all of them
				foreach (is_array($value) ? $value : ($value === null ? [] : ['*' => $value]) as $code => $text) {
					if (preg_match('/^(\*|[a-z]{2,3}(-[a-z0-9]{2,8})?)$/', (string)$code) && count($clean[$name]) < 100) {
						$text = self::value($field, $text);

						if ($text !== '') {
							$clean[$name][$code] = $text;
						}
					}
				}

				continue;
			}

			$clean[$name] = self::value($field, $value);
		}

		return $clean;
	}

	/**
	 * One value
	 *
	 * @param array<string, mixed> $field
	 * @param mixed                $value
	 *
	 * @return mixed
	 */
	private static function value(array $field, mixed $value): mixed {
		$default = $field['default'] ?? null;
		$text = is_scalar($value) ? mb_scrub((string)$value, 'UTF-8') : '';

		switch ($field['type'] ?? '') {
			case 'line':
				return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $text)), 0, 1000, 'UTF-8');

			case 'text':
				return mb_substr(trim((string)preg_replace('/[\x00-\x09\x0b-\x1f\x7f]+/u', '', str_replace(["\r\n", "\r"], "\n", $text))), 0, 5000, 'UTF-8');

			case 'rich':
				return Html::clean(mb_strcut($text, 0, 200000, 'UTF-8'), !empty($field['inline']));

			case 'select':
				$options = array_map('strval', $field['options'] ?? []);

				return is_scalar($value) && in_array((string)$value, $options, true) ? (string)$value : (string)($default ?? $options[0] ?? '');

			case 'toggle':
				return $value === null ? (bool)$default : (bool)$value;

			case 'number':
				return is_numeric($value) ? max($field['min'] ?? 0, min($field['max'] ?? 1000, (int)$value)) : (int)($default ?? $field['min'] ?? 0);

			case 'color':
				if ($value === null) {
					return (string)$default;
				}

				$text = strtolower(trim($text));

				return in_array($text, self::COLORS, true) || preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $text) ? $text : '';

			case 'image':
				return self::image($text);

			case 'focus':
				return preg_match('/^(\d{1,3}) (\d{1,3})$/', $text, $match) ? min(100, (int)$match[1]) . ' ' . min(100, (int)$match[2]) : '50 50';

			case 'icon':
				return isset(Icons::SHOP[$text]) ? $text : ($value === null ? (string)$default : '');

			case 'ids':
				$ids = array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => is_scalar($id) ? (int)$id : 0, is_array($value) ? $value : []), static fn (int $id): bool => $id > 0)));

				return array_slice($ids, 0, $field['max'] ?? 50);

			case 'order':
				$options = array_map('strval', $field['options'] ?? []);
				$order = array_values(array_unique(array_intersect(is_array($value) ? array_filter($value, 'is_string') : ($default ?? $options), $options)));

				return array_merge($order, array_values(array_diff($field['always'] ?? [], $order)));

			case 'module':
				return preg_match('/^[a-z0-9_]+\.[a-z0-9_]+(\.\d+)?$/', $text) ? $text : '';

			case 'link':
				return self::link($value);

			case 'items':
				$items = [];

				foreach (is_array($value) ? $value : [] as $item) {
					if (is_array($item) && count($items) < ($field['max'] ?? 50)) {
						$items[] = self::fields($field['fields'] ?? [], $item);
					}
				}

				return $items;
		}

		return null;
	}

	/**
	 * Image
	 *
	 * @param string $path
	 *
	 * @return string the path below the image folder, or nothing when it cannot be a picture there
	 */
	public static function image(string $path): string {
		$path = trim(str_replace('\\', '/', html_entity_decode($path, ENT_QUOTES, 'UTF-8')));

		if ($path === '' || strlen($path) > 255 || $path[0] === '/' || preg_match('~(^|/)\.\.?(/|$)|//|[\x00-\x1f"<>]|^[a-z]+:~i', $path)) {
			return '';
		}

		return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::IMAGES, true) ? $path : '';
	}

	/**
	 * Link
	 *
	 * @param mixed $value
	 *
	 * @return array{kind: string, id: int, url: string, blank: bool} kind is empty when there is no link
	 */
	public static function link(mixed $value): array {
		$link = ['kind' => '', 'id' => 0, 'url' => '', 'blank' => false];

		if (!is_array($value) || !is_scalar($value['kind'] ?? null)) {
			return $link;
		}

		$kind = (string)$value['kind'];

		if ($kind === 'url') {
			$link['url'] = is_scalar($value['url'] ?? null) ? Html::url((string)$value['url']) : '';
			$link['kind'] = $link['url'] === '' ? '' : 'url';
		} elseif (in_array($kind, ['product', 'category', 'manufacturer', 'information', 'article'], true)) {
			$link['id'] = max(0, (int)($value['id'] ?? 0));
			$link['kind'] = $link['id'] ? $kind : '';
		} elseif (in_array($kind, ['home', 'contact', 'special', 'blog', 'brands', 'account', 'cart'], true)) {
			$link['kind'] = $kind;
		}

		$link['blank'] = $link['kind'] !== '' && !empty($value['blank']);

		return $link;
	}

	/**
	 * The blocks that come with f-commerce
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function core(): array {
		$align = ['type' => 'select', 'options' => ['auto', 'left', 'center', 'right'], 'default' => 'auto', 'tab' => 'look', 'show' => 'align'];
		$space = ['type' => 'select', 'options' => ['none', 'small', 'medium', 'large', 'xlarge'], 'default' => 'medium', 'tab' => 'look'];
		$ratio = ['type' => 'select', 'options' => ['auto', '1-1', '4-3', '3-2', '16-9', '21-9', '3-4'], 'default' => 'auto', 'tab' => 'look'];
		$level = ['type' => 'select', 'options' => ['h1', 'h2', 'h3', 'h4'], 'default' => 'h2', 'tab' => 'look'];

		return [
			'section' => [
				'group'     => 'layout',
				'icon'      => 'panel-top',
				'container' => true,
				'fields'    => [
					'width'        => ['type' => 'select', 'options' => ['normal', 'narrow', 'wide'], 'default' => 'normal'],
					'gap'          => ['options' => ['none', 'small', 'medium', 'large'], 'default' => 'medium', 'tab' => 'content'] + $space,
					'height'       => ['type' => 'select', 'options' => ['auto', 'half', 'full'], 'default' => 'auto'],
					'valign'       => ['type' => 'select', 'options' => ['top', 'center', 'bottom'], 'default' => 'center', 'if' => ['height' => ['half', 'full']]],
					'background'   => ['type' => 'select', 'options' => ['none', 'muted', 'accent', 'primary', 'dark', 'gradient', 'color', 'image'], 'default' => 'none', 'tab' => 'look'],
					'color'        => ['type' => 'color', 'default' => '', 'tab' => 'look', 'if' => ['background' => ['color', 'gradient']]],
					'image'        => ['type' => 'image', 'tab' => 'look', 'if' => ['background' => ['image']]],
					'focus'        => ['type' => 'focus', 'of' => 'image', 'tab' => 'look', 'if' => ['background' => ['image']]],
					'overlay'      => ['type' => 'number', 'min' => 0, 'max' => 90, 'step' => 5, 'unit' => '%', 'default' => 40, 'tab' => 'look', 'if' => ['background' => ['image']]],
					'text'         => ['type' => 'select', 'options' => ['light', 'dark'], 'default' => 'light', 'tab' => 'look', 'if' => ['background' => ['color', 'image', 'gradient']]],
					'space_top'    => $space,
					'space_bottom' => $space
				]
			],
			'columns' => [
				'group'     => 'layout',
				'icon'      => 'columns-2',
				'container' => true,
				'child'     => 'column',
				'fields'    => [
					'layout'  => ['type' => 'select', 'options' => ['1-1', '1-2', '2-1', '1-3', '3-1', '1-1-1', '1-2-1', '1-1-1-1', '1-1-1-1-1', '1-1-1-1-1-1'], 'default' => '1-1', 'show' => 'columns'],
					'gap'     => ['options' => ['none', 'small', 'medium', 'large', 'xlarge'], 'default' => 'medium', 'tab' => 'content'] + $space,
					'valign'  => ['type' => 'select', 'options' => ['top', 'center', 'bottom', 'stretch'], 'default' => 'top'],
					'stack'   => ['type' => 'select', 'options' => ['phone', 'tablet', 'never'], 'default' => 'phone'],
					'reverse' => ['type' => 'toggle', 'default' => false, 'if' => ['stack' => ['phone', 'tablet']]]
				]
			],
			'column' => [
				'group'     => 'layout',
				'icon'      => 'rectangle-vertical',
				'container' => true,
				'part'      => true,
				'fields'    => [
					'gap'    => ['options' => ['none', 'small', 'medium', 'large'], 'default' => 'medium', 'tab' => 'content'] + $space,
					'valign' => ['type' => 'select', 'options' => ['top', 'center', 'bottom'], 'default' => 'top'],
					'sticky' => ['type' => 'toggle', 'default' => false]
				]
			],
			'box' => [
				'group'     => 'layout',
				'icon'      => 'square',
				'container' => true,
				'fields'    => [
					'gap'        => ['options' => ['none', 'small', 'medium', 'large'], 'default' => 'small', 'tab' => 'content'] + $space,
					'align'      => $align,
					'background' => ['type' => 'select', 'options' => ['none', 'card', 'muted', 'accent', 'primary', 'dark', 'color'], 'default' => 'card', 'tab' => 'look'],
					'color'      => ['type' => 'color', 'default' => '', 'tab' => 'look', 'if' => ['background' => ['color']]],
					'text'       => ['type' => 'select', 'options' => ['light', 'dark'], 'default' => 'dark', 'tab' => 'look', 'if' => ['background' => ['color']]],
					'padding'    => ['options' => ['none', 'small', 'medium', 'large'], 'default' => 'medium'] + $space,
					'border'     => ['type' => 'toggle', 'default' => true, 'tab' => 'look'],
					'shadow'     => ['type' => 'toggle', 'default' => false, 'tab' => 'look'],
					'corners'    => ['type' => 'select', 'options' => ['none', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look']
				]
			],
			'tabs' => [
				'group'     => 'layout',
				'icon'      => 'app-window',
				'container' => true,
				'child'     => 'tab',
				'fields'    => [
					'style' => ['type' => 'select', 'options' => ['line', 'buttons'], 'default' => 'line', 'tab' => 'look'],
					'align' => ['options' => ['left', 'center', 'stretch'], 'default' => 'left', 'tab' => 'look', 'type' => 'select']
				]
			],
			'accordion' => [
				'group'     => 'layout',
				'icon'      => 'list-collapse',
				'container' => true,
				'child'     => 'tab',
				'fields'    => [
					'open'   => ['type' => 'toggle', 'default' => true],
					'single' => ['type' => 'toggle', 'default' => false],
					'style'  => ['type' => 'select', 'options' => ['lines', 'cards'], 'default' => 'lines', 'tab' => 'look']
				]
			],
			'tab' => [
				'group'     => 'layout',
				'icon'      => 'square',
				'container' => true,
				'part'      => true,
				'fields'    => [
					'title' => ['type' => 'line', 'translate' => true, 'default' => '@text_new_title'],
					'gap'   => ['options' => ['none', 'small', 'medium', 'large'], 'default' => 'medium', 'tab' => 'content'] + $space
				]
			],
			'space' => [
				'group'  => 'layout',
				'icon'   => 'move-vertical',
				'fields' => [
					'height' => ['type' => 'number', 'min' => 4, 'max' => 300, 'step' => 4, 'unit' => 'px', 'default' => 40]
				]
			],
			'line' => [
				'group'  => 'layout',
				'icon'   => 'minus',
				'fields' => [
					'style' => ['type' => 'select', 'options' => ['solid', 'dashed', 'dotted'], 'default' => 'solid', 'tab' => 'look'],
					'width' => ['type' => 'select', 'options' => ['full', 'half', 'short'], 'default' => 'full', 'tab' => 'look'],
					'align' => ['options' => ['left', 'center', 'right'], 'default' => 'center'] + $align,
					'color' => ['type' => 'color', 'default' => '', 'tab' => 'look']
				]
			],
			'heading' => [
				'group'  => 'content',
				'icon'   => 'heading',
				'fields' => [
					'text'  => ['type' => 'text', 'translate' => true, 'default' => '@text_new_heading', 'rows' => 2],
					'level' => ['tab' => 'content'] + $level,
					'size'  => ['type' => 'select', 'options' => ['auto', 'small', 'medium', 'large', 'xlarge', 'huge'], 'default' => 'auto', 'tab' => 'look'],
					'align' => $align,
					'color' => ['type' => 'color', 'default' => '', 'tab' => 'look']
				]
			],
			'text' => [
				'group'  => 'content',
				'icon'   => 'text',
				'fields' => [
					'text'  => ['type' => 'rich', 'translate' => true, 'default' => '@text_new_text'],
					'size'  => ['type' => 'select', 'options' => ['small', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look'],
					'width' => ['type' => 'select', 'options' => ['full', 'readable', 'narrow'], 'default' => 'readable', 'tab' => 'look'],
					'align' => $align,
					'color' => ['type' => 'color', 'default' => '', 'tab' => 'look']
				]
			],
			'list' => [
				'group'  => 'content',
				'icon'   => 'list',
				'fields' => [
					'items'   => ['type' => 'items', 'max' => 50, 'title' => 'text', 'fields' => ['text' => ['type' => 'rich', 'inline' => true, 'translate' => true, 'default' => '@text_new_item']], 'new' => 3],
					'style'   => ['type' => 'select', 'options' => ['check', 'bullet', 'number', 'arrow', 'none'], 'default' => 'check', 'tab' => 'look'],
					'columns' => ['type' => 'number', 'min' => 1, 'max' => 3, 'default' => 1, 'tab' => 'look'],
					'size'    => ['type' => 'select', 'options' => ['small', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look']
				]
			],
			'quote' => [
				'group'  => 'content',
				'icon'   => 'quote',
				'fields' => [
					'text'  => ['type' => 'text', 'translate' => true, 'default' => '@text_new_quote', 'rows' => 4],
					'name'  => ['type' => 'line', 'translate' => true, 'default' => '@text_new_name'],
					'about' => ['type' => 'line', 'translate' => true],
					'image' => ['type' => 'image'],
					'stars' => ['type' => 'number', 'min' => 0, 'max' => 5, 'default' => 0],
					'style' => ['type' => 'select', 'options' => ['card', 'plain', 'large'], 'default' => 'card', 'tab' => 'look'],
					'align' => ['options' => ['auto', 'left', 'center']] + $align
				]
			],
			'image' => [
				'group'  => 'content',
				'icon'   => 'image',
				'fields' => [
					'image'   => ['type' => 'image', 'need' => true],
					'alt'     => ['type' => 'line', 'translate' => true],
					'caption' => ['type' => 'line', 'translate' => true],
					'link'    => ['type' => 'link'],
					'ratio'   => $ratio,
					'focus'   => ['type' => 'focus', 'of' => 'image', 'tab' => 'look', 'if' => ['ratio' => ['1-1', '4-3', '3-2', '16-9', '21-9', '3-4']]],
					'width'   => ['type' => 'number', 'min' => 10, 'max' => 100, 'step' => 5, 'unit' => '%', 'default' => 100, 'tab' => 'look'],
					'align'   => ['options' => ['left', 'center', 'right'], 'default' => 'center'] + $align,
					'corners' => ['type' => 'select', 'options' => ['none', 'normal', 'large', 'round'], 'default' => 'normal', 'tab' => 'look'],
					'shadow'  => ['type' => 'toggle', 'default' => false, 'tab' => 'look']
				]
			],
			'banner' => [
				'group'  => 'content',
				'icon'   => 'images',
				'fields' => [
					'image'    => ['type' => 'image'],
					'heading'  => ['type' => 'text', 'translate' => true, 'default' => '@text_new_heading', 'rows' => 2],
					'text'     => ['type' => 'text', 'translate' => true, 'rows' => 3],
					'button'   => ['type' => 'line', 'translate' => true, 'default' => '@text_new_button'],
					'link'     => ['type' => 'link', 'need' => true],
					'level'    => ['tab' => 'content'] + $level,
					'height'   => ['type' => 'select', 'options' => ['small', 'medium', 'large', 'full'], 'default' => 'medium', 'tab' => 'look'],
					'focus'    => ['type' => 'focus', 'of' => 'image', 'tab' => 'look'],
					'overlay'  => ['type' => 'number', 'min' => 0, 'max' => 90, 'step' => 5, 'unit' => '%', 'default' => 40, 'tab' => 'look'],
					'tone'     => ['type' => 'select', 'options' => ['light', 'dark'], 'default' => 'light', 'tab' => 'look'],
					'align'    => ['options' => ['left', 'center', 'right'], 'default' => 'left'] + $align,
					'valign'   => ['type' => 'select', 'options' => ['top', 'center', 'bottom'], 'default' => 'center', 'tab' => 'look'],
					'corners'  => ['type' => 'select', 'options' => ['none', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look']
				]
			],
			'buttons' => [
				'group'  => 'content',
				'icon'   => 'mouse-pointer-click',
				'fields' => [
					'items'   => ['type' => 'items', 'max' => 8, 'title' => 'text', 'new' => 1, 'fields' => [
						'text'  => ['type' => 'line', 'translate' => true, 'default' => '@text_new_button'],
						'link'  => ['type' => 'link', 'need' => true],
						'style' => ['type' => 'select', 'options' => ['primary', 'outline', 'soft', 'link'], 'default' => 'primary'],
						'icon'  => ['type' => 'icon', 'default' => '']
					]],
					'size'    => ['type' => 'select', 'options' => ['small', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look'],
					'align'   => $align,
					'stretch' => ['type' => 'toggle', 'default' => false, 'tab' => 'look']
				]
			],
			'features' => [
				'group'  => 'content',
				'icon'   => 'layout-grid',
				'fields' => [
					'items'   => ['type' => 'items', 'max' => 24, 'title' => 'title', 'new' => 3, 'fields' => [
						'icon'  => ['type' => 'icon', 'default' => 'truck'],
						'title' => ['type' => 'line', 'translate' => true, 'default' => '@text_new_title'],
						'text'  => ['type' => 'text', 'translate' => true, 'default' => '@text_new_line', 'rows' => 2],
						'link'  => ['type' => 'link']
					]],
					'columns' => ['type' => 'number', 'min' => 1, 'max' => 6, 'default' => 3, 'tab' => 'look'],
					'place'   => ['type' => 'select', 'options' => ['top', 'side'], 'default' => 'top', 'tab' => 'look'],
					'align'   => ['options' => ['left', 'center'], 'default' => 'center', 'if' => ['place' => ['top']]] + $align,
					'style'   => ['type' => 'select', 'options' => ['plain', 'card'], 'default' => 'plain', 'tab' => 'look'],
					'color'   => ['type' => 'color', 'default' => 'primary', 'tab' => 'look']
				]
			],
			'faq' => [
				'group'  => 'content',
				'icon'   => 'messages-square',
				'fields' => [
					'items' => ['type' => 'items', 'max' => 60, 'title' => 'question', 'new' => 3, 'fields' => [
						'question' => ['type' => 'line', 'translate' => true, 'default' => '@text_new_question'],
						'answer'   => ['type' => 'rich', 'translate' => true, 'default' => '@text_new_answer']
					]],
					'open'  => ['type' => 'toggle', 'default' => false],
					'style' => ['type' => 'select', 'options' => ['lines', 'cards'], 'default' => 'lines', 'tab' => 'look']
				]
			],
			'products' => [
				'group'  => 'shop',
				'icon'   => 'shopping-bag',
				'fields' => [
					'source'       => ['type' => 'select', 'options' => ['latest', 'special', 'bestseller', 'chosen', 'category', 'manufacturer'], 'default' => 'latest'],
					'products'     => ['type' => 'ids', 'of' => 'product', 'max' => 48, 'if' => ['source' => ['chosen']], 'need' => true],
					'category'     => ['type' => 'ids', 'of' => 'category', 'max' => 1, 'if' => ['source' => ['category']], 'need' => true],
					'manufacturer' => ['type' => 'ids', 'of' => 'manufacturer', 'max' => 1, 'if' => ['source' => ['manufacturer']], 'need' => true],
					'sort'         => ['type' => 'select', 'options' => ['default', 'new', 'price_low', 'price_high', 'name', 'rating'], 'default' => 'default', 'if' => ['source' => ['category', 'manufacturer', 'special']]],
					'limit'        => ['type' => 'number', 'min' => 1, 'max' => 48, 'default' => 8, 'if' => ['source' => ['latest', 'special', 'bestseller', 'category', 'manufacturer']]],
					'stock'        => ['type' => 'toggle', 'default' => false],
					'view'         => ['type' => 'select', 'options' => ['grid', 'slide'], 'default' => 'grid', 'tab' => 'look'],
					'columns'      => ['type' => 'number', 'min' => 2, 'max' => 6, 'default' => 4, 'tab' => 'look'],
					'phone'        => ['type' => 'number', 'min' => 1, 'max' => 2, 'default' => 2, 'tab' => 'look']
				]
			],
			'product' => [
				'group'  => 'shop',
				'icon'   => 'package',
				'fields' => [
					'product' => ['type' => 'ids', 'of' => 'product', 'max' => 1, 'need' => true],
					'label'   => ['type' => 'line', 'translate' => true],
					'text'    => ['type' => 'toggle', 'default' => true],
					'side'    => ['type' => 'select', 'options' => ['left', 'right'], 'default' => 'left', 'tab' => 'look'],
					'style'   => ['type' => 'select', 'options' => ['card', 'plain'], 'default' => 'card', 'tab' => 'look']
				]
			],
			'categories' => [
				'group'  => 'shop',
				'icon'   => 'folder-tree',
				'fields' => [
					'source'     => ['type' => 'select', 'options' => ['main', 'chosen', 'children'], 'default' => 'main'],
					'categories' => ['type' => 'ids', 'of' => 'category', 'max' => 24, 'if' => ['source' => ['chosen']], 'need' => true],
					'parent'     => ['type' => 'ids', 'of' => 'category', 'max' => 1, 'if' => ['source' => ['children']], 'need' => true],
					'limit'      => ['type' => 'number', 'min' => 1, 'max' => 24, 'default' => 8, 'if' => ['source' => ['main', 'children']]],
					'style'      => ['type' => 'select', 'options' => ['card', 'cover', 'round', 'text'], 'default' => 'card', 'tab' => 'look'],
					'columns'    => ['type' => 'number', 'min' => 2, 'max' => 6, 'default' => 4, 'tab' => 'look'],
					'ratio'      => ['options' => ['1-1', '4-3', '3-2', '16-9', '3-4'], 'default' => '4-3', 'if' => ['style' => ['card', 'cover']]] + $ratio
				]
			],
			'brands' => [
				'group'  => 'shop',
				'icon'   => 'badge',
				'fields' => [
					'source'        => ['type' => 'select', 'options' => ['all', 'chosen'], 'default' => 'all'],
					'manufacturers' => ['type' => 'ids', 'of' => 'manufacturer', 'max' => 48, 'if' => ['source' => ['chosen']], 'need' => true],
					'limit'         => ['type' => 'number', 'min' => 1, 'max' => 48, 'default' => 12, 'if' => ['source' => ['all']]],
					'columns'       => ['type' => 'number', 'min' => 2, 'max' => 8, 'default' => 6, 'tab' => 'look'],
					'names'         => ['type' => 'toggle', 'default' => false, 'tab' => 'look']
				]
			],
			'module' => [
				'group'  => 'shop',
				'icon'   => 'puzzle',
				'fields' => [
					'code' => ['type' => 'module', 'need' => true]
				]
			],
			'content' => [
				'group'  => 'shop',
				'icon'   => 'file-text',
				'kinds'  => ['information'],
				'once'   => true,
				'fields' => []
			]
		] + self::product($align, $ratio);
	}

	/**
	 * The parts of a product page
	 *
	 * @param array<string, mixed> $align
	 * @param array<string, mixed> $ratio
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function product(array $align, array $ratio): array {
		$block = ['group' => 'product', 'kinds' => ['product']];
		$size = ['type' => 'select', 'options' => ['small', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look'];

		return [
			'product_gallery' => $block + [
				'icon'   => 'images',
				'fields' => [
					'style'   => ['type' => 'select', 'options' => ['below', 'side', 'swipe', 'grid', 'stack'], 'default' => 'below'],
					'zoom'    => ['type' => 'toggle', 'default' => true],
					'ratio'   => ['options' => ['auto', '1-1', '4-3', '3-2', '3-4'], 'default' => '1-1'] + $ratio,
					'fit'     => ['type' => 'select', 'options' => ['whole', 'fill'], 'default' => 'whole', 'tab' => 'look', 'if' => ['ratio' => ['1-1', '4-3', '3-2', '3-4']]],
					'frame'   => ['type' => 'toggle', 'default' => true, 'tab' => 'look'],
					'corners' => ['type' => 'select', 'options' => ['none', 'normal', 'large'], 'default' => 'normal', 'tab' => 'look']
				]
			],
			'product_title' => $block + [
				'icon'   => 'heading',
				'once'   => true,
				'fields' => [
					'size'  => ['type' => 'select', 'options' => ['auto', 'medium', 'large', 'xlarge', 'huge'], 'default' => 'auto', 'tab' => 'look'],
					'align' => $align,
					'color' => ['type' => 'color', 'default' => '', 'tab' => 'look']
				]
			],
			'product_price' => $block + [
				'icon'   => 'banknote',
				'once'   => true,
				'fields' => [
					'tax'       => ['type' => 'toggle', 'default' => true],
					'points'    => ['type' => 'toggle', 'default' => true],
					'discounts' => ['type' => 'toggle', 'default' => true],
					'size'      => ['options' => ['normal', 'large', 'xlarge'], 'default' => 'large'] + $size,
					'align'     => $align
				]
			],
			'product_buy' => $block + [
				'icon'   => 'shopping-cart',
				'once'   => true,
				'keep'   => true,
				'fields' => [
					'parts'   => ['type' => 'order', 'options' => ['price', 'stock', 'options', 'subscription', 'button', 'wishlist', 'assurance'], 'always' => ['options', 'subscription', 'button', 'assurance'], 'default' => ['options', 'subscription', 'button', 'wishlist', 'assurance']],
					'button'  => ['type' => 'line', 'translate' => true],
					'choices' => ['type' => 'select', 'options' => ['list', 'buttons'], 'default' => 'list', 'tab' => 'look'],
					'style'   => ['type' => 'select', 'options' => ['plain', 'card'], 'default' => 'plain', 'tab' => 'look'],
					'stretch' => ['type' => 'toggle', 'default' => true, 'tab' => 'look'],
					'bar'     => ['type' => 'toggle', 'default' => false, 'tab' => 'look']
				]
			],
			'product_rating' => $block + [
				'icon'   => 'star',
				'fields' => [
					'write' => ['type' => 'toggle', 'default' => true],
					'always' => ['type' => 'toggle', 'default' => true],
					'align' => $align
				]
			],
			'product_badges' => $block + [
				'icon'   => 'tag',
				'fields' => [
					'align' => $align
				]
			],
			'product_facts' => $block + [
				'icon'   => 'list',
				'fields' => [
					'parts' => ['type' => 'order', 'options' => ['brand', 'model', 'codes', 'contents', 'weight', 'size', 'reward', 'stock'], 'default' => ['brand', 'model', 'codes', 'contents', 'reward', 'stock']],
					'style' => ['type' => 'select', 'options' => ['plain', 'table', 'row'], 'default' => 'plain', 'tab' => 'look']
				]
			],
			'product_field' => $block + [
				'icon'   => 'info',
				'fields' => [
					'field'     => ['type' => 'select', 'options' => ['brand', 'logo', 'category', 'model', 'summary', 'contents', 'weight', 'size', 'stock', 'attribute'], 'default' => 'brand'],
					'attribute' => ['type' => 'ids', 'of' => 'attribute', 'max' => 1, 'need' => true, 'if' => ['field' => ['attribute']]],
					'label'     => ['type' => 'line', 'translate' => true],
					'text_size' => $size,
					'align'     => $align,
					'color'     => ['type' => 'color', 'default' => '', 'tab' => 'look']
				]
			],
			'product_description' => $block + [
				'icon'   => 'file-text',
				'once'   => true,
				'fields' => [
					'tags'      => ['type' => 'toggle', 'default' => true],
					'fold'      => ['type' => 'toggle', 'default' => false],
					'text_size' => $size,
					'width'     => ['type' => 'select', 'options' => ['full', 'readable'], 'default' => 'full', 'tab' => 'look']
				]
			],
			'product_attributes' => $block + [
				'icon'   => 'clipboard-list',
				'once'   => true,
				'fields' => [
					'names'   => ['type' => 'toggle', 'default' => true],
					'style'   => ['type' => 'select', 'options' => ['table', 'plain', 'card'], 'default' => 'table', 'tab' => 'look'],
					'columns' => ['type' => 'number', 'min' => 1, 'max' => 3, 'default' => 1, 'tab' => 'look']
				]
			],
			'product_reviews' => $block + [
				'icon'   => 'message-circle',
				'once'   => true,
				'fields' => []
			],
			'product_related' => $block + [
				'icon'   => 'shopping-bag',
				'fields' => [
					'source'  => ['type' => 'select', 'options' => ['related', 'category', 'manufacturer'], 'default' => 'related'],
					'limit'   => ['type' => 'number', 'min' => 1, 'max' => 24, 'default' => 8],
					'stock'   => ['type' => 'toggle', 'default' => false],
					'view'    => ['type' => 'select', 'options' => ['grid', 'slide'], 'default' => 'grid', 'tab' => 'look'],
					'columns' => ['type' => 'number', 'min' => 2, 'max' => 6, 'default' => 4, 'tab' => 'look'],
					'phone'   => ['type' => 'number', 'min' => 1, 'max' => 2, 'default' => 2, 'tab' => 'look']
				]
			],
			'product_safety' => $block + [
				'icon'   => 'shield-check',
				'once'   => true,
				'fields' => []
			]
		];
	}
}
