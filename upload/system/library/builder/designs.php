<?php
namespace Fcommerce\System\Library\Builder;
/**
 * Class Designs
 *
 * Ready designs of the Page Builder: sections, and whole pages made of them. Their words are in the language file
 * admin/language/<code>/design/page_builder_texts.php, so a shop gets each design in all of its languages. The sample
 * words say what to write there: a design must not promise anything in the name of a shop.
 *
 * @package Fcommerce\System\Library\Builder
 */
class Designs {
	/**
	 * Pages: which sections they have, one after the other. A word after the colon chooses other texts for the same section.
	 */
	public const PAGES = [
		'shop'     => ['hero', 'benefits', 'categories', 'latest', 'special', 'brands'],
		'picture'  => ['cover', 'bestseller', 'side_left', 'categories_round', 'quotes', 'call'],
		'campaign' => ['offer', 'special_grid', 'benefits', 'faq', 'call'],
		'launch'   => ['side_right:launch', 'product', 'benefits_cards:launch', 'quotes', 'faq', 'call'],
		'about'    => ['side_right:about', 'story', 'benefits_cards:about', 'side_left', 'call'],
		'visit'    => ['visit', 'steps', 'call'],
		'help'     => ['title:help', 'faq:order', 'faq:delivery', 'faq:returns', 'call'],
		'guide'    => ['title:guide', 'steps', 'side_left', 'faq', 'latest']
	];
	/**
	 * Sections that can be added one at a time, in the order the editor lists them
	 */
	public const SECTIONS = ['hero', 'cover', 'offer', 'side_right', 'side_left', 'benefits', 'benefits_cards', 'latest', 'special', 'bestseller', 'product', 'categories', 'categories_round', 'brands', 'quotes', 'steps', 'faq', 'story', 'visit', 'call'];
	/**
	 * @var array<string, array<string, string>>
	 */
	private array $texts;

	/**
	 * Constructor
	 *
	 * @param array<string, array<string, string>> $texts by language code and name
	 */
	public function __construct(array $texts) {
		$this->texts = $texts;
	}

	/**
	 * Text
	 *
	 * @param string $name
	 *
	 * @return array<string, string> the text in each language
	 */
	public function text(string $name): array {
		$text = [];

		foreach ($this->texts as $code => $texts) {
			if (isset($texts[$name]) && $texts[$name] !== '') {
				$text[$code] = $texts[$name];
			}
		}

		return $text;
	}

	/**
	 * Section
	 *
	 * @param string $name
	 *
	 * @return array<string, mixed> a block of the type section
	 */
	public function section(string $name): array {
		[$name, $words] = explode(':', $name . ':', 3);

		// Two looks of the same thing share their words
		$words = rtrim($words, ':') ?: (['side_right' => 'side', 'side_left' => 'side', 'benefits_cards' => 'benefits', 'special_grid' => 'special', 'categories_round' => 'categories'][$name] ?? $name);

		$text = fn (string $part, string $of = ''): array => $this->text('design_' . ($of ?: $words) . '_' . $part);
		$block = static fn (string $type, array $props = [], array $blocks = []): array => ['type' => $type, 'props' => $props, 'blocks' => $blocks];
		$button = fn (array $label, string $kind = '', string $style = 'primary'): array => ['text' => $label, 'style' => $style, 'link' => ['kind' => $kind]];
		$heading = static fn (array $label, array $props = []): array => $block('heading', ['text' => $label] + $props + ['align' => 'center']);

		switch ($name) {
			case 'hero':
				return $block('section', ['space_top' => 'small', 'space_bottom' => 'none'], [
					$block('banner', ['heading' => $text('title'), 'text' => $text('text'), 'button' => $text('button'), 'height' => 'large', 'level' => 'h1', 'align' => 'left', 'corners' => 'large'])
				]);
			case 'cover':
				return $block('section', ['width' => 'normal', 'height' => 'half', 'background' => 'gradient', 'space_top' => 'xlarge', 'space_bottom' => 'xlarge'], [
					$heading($text('title', 'hero'), ['level' => 'h1', 'size' => 'huge']),
					$block('text', ['text' => $text('text', 'hero'), 'size' => 'large', 'align' => 'center']),
					$block('buttons', ['align' => 'center', 'size' => 'large', 'items' => [$button($text('button', 'hero')), $button($text('button', 'call'), 'contact', 'outline')]])
				]);
			case 'offer':
				return $block('section', ['background' => 'primary', 'space_top' => 'large', 'space_bottom' => 'large'], [
					$block('columns', ['layout' => '2-1', 'gap' => 'large', 'valign' => 'center'], [
						$block('column', ['gap' => 'medium'], [
							$heading($text('title'), ['level' => 'h1', 'size' => 'huge', 'align' => 'left']),
							$block('text', ['text' => $text('text'), 'size' => 'large']),
							$block('buttons', ['size' => 'large', 'items' => [$button($text('button'), 'special')]])
						]),
						$block('column', [], [
							$block('box', ['background' => 'card', 'padding' => 'large', 'corners' => 'large', 'gap' => 'small', 'align' => 'center'], [
								$heading($text('box'), ['level' => 'h3', 'size' => 'xlarge']),
								$block('text', ['text' => $text('note'), 'align' => 'center'])
							])
						])
					])
				]);
			case 'side_right':
			case 'side_left':
				$right = $name === 'side_right';

				$column = $block('column', ['gap' => 'medium', 'valign' => 'center'], array_values(array_filter([
					$block('heading', ['text' => $text('title'), 'level' => $right && $words !== 'side' ? 'h1' : 'h2', 'size' => $right ? 'xlarge' : 'large']),
					$block('text', ['text' => $text('text'), 'size' => $right ? 'large' : 'normal']),
					$right ? null : $block('list', ['items' => array_map(fn (int $i): array => ['text' => $text('item_' . $i)], [1, 2, 3])]),
					$block('buttons', ['items' => [$button($text('button', 'side'), '', $right ? 'primary' : 'outline')]])
				])));

				$picture = $block('column', [], [$block('image', ['ratio' => '4-3', 'corners' => 'large'])]);

				return $block('section', ['background' => $right ? 'muted' : 'none', 'space_top' => 'large', 'space_bottom' => 'large'], [
					$block('columns', ['layout' => '1-1', 'gap' => 'large', 'valign' => 'center'], $right ? [$column, $picture] : [$picture, $column])
				]);
			case 'benefits':
			case 'benefits_cards':
				$cards = $name === 'benefits_cards';
				$icons = ['launch' => ['sparkles', 'award', 'leaf'], 'about' => ['heart', 'award', 'users']][$words] ?? ['truck', 'undo-2', 'lock', 'headphones'];

				$blocks = [$block('features', ['columns' => count($icons), 'style' => $cards ? 'card' : 'plain', 'place' => 'top', 'align' => $cards ? 'left' : 'center', 'items' => array_map(fn (string $icon, int $i): array => ['icon' => $icon, 'title' => $text('title_' . ($i + 1)), 'text' => $text('text_' . ($i + 1))], $icons, array_keys($icons))])];

				if ($cards) {
					array_unshift($blocks, $heading($text('reasons')));
				}

				return $block('section', ['space_top' => 'medium', 'space_bottom' => 'medium'], $blocks);
			case 'latest':
			case 'bestseller':
				return $block('section', [], [
					$heading($text('title'), ['align' => 'left']),
					$block('products', ['source' => $name, 'limit' => 8, 'columns' => 4])
				]);
			case 'special':
			case 'special_grid':
				return $block('section', ['background' => $name === 'special' ? 'muted' : 'none'], [
					$heading($text('title'), ['align' => 'left']),
					$block('products', ['source' => 'special', 'limit' => 12, 'columns' => 4, 'view' => $name === 'special' ? 'slide' : 'grid'])
				]);
			case 'product':
				return $block('section', ['space_top' => 'large', 'space_bottom' => 'large'], [
					$block('product', ['label' => $text('label')])
				]);
			case 'categories':
			case 'categories_round':
				return $block('section', [], [
					$heading($text('title'), ['align' => $name === 'categories' ? 'left' : 'center']),
					$block('categories', $name === 'categories' ? ['style' => 'cover', 'columns' => 4, 'limit' => 8] : ['style' => 'round', 'columns' => 6, 'limit' => 6])
				]);
			case 'brands':
				return $block('section', [], [
					$heading($text('title'), ['size' => 'medium']),
					$block('brands')
				]);
			case 'quotes':
				return $block('section', ['background' => 'muted', 'space_top' => 'large', 'space_bottom' => 'large'], [
					$heading($text('title')),
					$block('columns', ['layout' => '1-1-1', 'valign' => 'stretch'], array_map(fn (int $i): array => $block('column', [], [
						$block('quote', ['text' => $this->text('text_new_quote'), 'name' => $this->text('text_new_name')])
					]), [1, 2, 3]))
				]);
			case 'steps':
				return $block('section', ['space_top' => 'large', 'space_bottom' => 'large'], [
					$heading($text('title')),
					$block('columns', ['layout' => '1-1-1', 'gap' => 'large'], array_map(fn (int $i): array => $block('column', [], [
						$block('box', ['background' => 'none', 'border' => false, 'padding' => 'none', 'gap' => 'small', 'align' => 'center'], [
							$heading(['*' => (string)$i], ['level' => 'h3', 'size' => 'xlarge', 'color' => 'muted-foreground', 'align' => 'auto']),
							$heading($text('title_' . $i), ['level' => 'h3', 'size' => 'medium', 'align' => 'auto']),
							$block('text', ['text' => $text('text_' . $i)])
						])
					]), [1, 2, 3]))
				]);
			case 'faq':
				return $block('section', ['width' => 'narrow'], [
					$block('heading', ['text' => $text('title'), 'align' => $words === 'faq' ? 'center' : 'left']),
					$block('faq', ['open' => $words === 'faq', 'items' => array_map(fn (int $i): array => ['question' => $text('question_' . $i), 'answer' => $this->text('text_new_answer')], [1, 2, 3])])
				]);
			case 'story':
				return $block('section', ['width' => 'narrow', 'space_top' => 'large', 'space_bottom' => 'large'], [
					$block('heading', ['text' => $text('title')]),
					$block('text', ['text' => $text('text'), 'size' => 'large', 'width' => 'full']),
					$block('quote', ['text' => $text('quote'), 'name' => [], 'style' => 'large', 'align' => 'left'])
				]);
			case 'visit':
				return $block('section', ['space_top' => 'large', 'space_bottom' => 'large'], [
					$heading($text('title'), ['level' => 'h1', 'size' => 'xlarge']),
					$block('columns', ['layout' => '1-1', 'gap' => 'large', 'valign' => 'stretch'], [
						$block('column', [], [$block('image', ['ratio' => '4-3', 'corners' => 'large'])]),
						$block('column', ['valign' => 'center'], [
							$block('features', ['columns' => 1, 'place' => 'side', 'items' => array_map(fn (string $icon, int $i): array => ['icon' => $icon, 'title' => $text('title_' . ($i + 1)), 'text' => $text('text_' . ($i + 1))], ['map-pin', 'clock', 'phone'], [0, 1, 2])]),
							$block('buttons', ['items' => [$button($text('button', 'call'), 'contact')]])
						])
					])
				]);
			case 'title':
				return $block('section', ['background' => 'muted', 'space_top' => 'large', 'space_bottom' => 'large', 'width' => 'narrow'], [
					$heading($text('title'), ['level' => 'h1', 'size' => 'xlarge']),
					$block('text', ['text' => $text('text'), 'size' => 'large', 'align' => 'center'])
				]);
			case 'call':
				return $block('section', ['space_top' => 'medium', 'space_bottom' => 'large'], [
					$block('box', ['background' => 'primary', 'padding' => 'large', 'corners' => 'large', 'border' => false, 'align' => 'center', 'gap' => 'medium'], [
						$heading($text('title'), ['size' => 'large', 'align' => 'auto']),
						$block('text', ['text' => $text('text'), 'align' => 'auto', 'width' => 'narrow']),
						$block('buttons', ['align' => 'center', 'size' => 'large', 'items' => [$button($text('button'), 'contact')]])
					])
				]);
		}

		return [];
	}

	/**
	 * Page
	 *
	 * @param string $name
	 *
	 * @return array<int, array<string, mixed>> its sections
	 */
	public function page(string $name): array {
		return array_values(array_filter(array_map(fn (string $section): array => $this->section($section), self::PAGES[$name] ?? [])));
	}
}
