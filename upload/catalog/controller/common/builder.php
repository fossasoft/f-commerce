<?php
namespace Fcommerce\Catalog\Controller\Common;

use Fcommerce\System\Library\Builder\Blocks;
use Fcommerce\System\Library\Builder\Document;
use Fcommerce\System\Library\Builder\Html;
use Fcommerce\System\Library\Builder\Icons;

/**
 * Class Builder
 *
 * Shows a page of Design > Page Builder: the shop and the editor's preview both come from here. Each kind of block has a
 * template in view/template/builder/, which a theme can replace. Texts are escaped before they reach a template.
 *
 * Can be called from $this->load->controller('common/builder', $page);
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Builder extends \Fcommerce\System\Engine\Controller {
	/**
	 * Widths a picture is made in, so that a phone does not load the one for a large screen
	 */
	private const WIDTHS = [480, 800, 1200, 1600, 2000];
	/**
	 * @var Blocks
	 */
	private Blocks $blocks;
	/**
	 * @var bool the page is open in the editor
	 */
	private bool $edit = false;
	/**
	 * @var string what the page had before the builder
	 */
	private string $content = '';
	/**
	 * @var array<int, array<string, mixed>> products that blocks of this page name, by product ID
	 */
	private array $products = [];
	/**
	 * @var array<int, string> paths of the categories that blocks of this page link to
	 */
	private array $paths = [];
	/**
	 * @var int pictures shown so far: the first ones are loaded at once, the others when they are scrolled to
	 */
	private int $pictures = 0;
	/**
	 * @var array<string, bool> blocks of this page that have nothing to show now
	 */
	private array $empty = [];
	/**
	 * @var array<string, mixed> everything about the product whose page this is, as product/product.data gives it
	 */
	private array $info = [];
	/**
	 * @var ?array<string, string> what {name} and the like stand for in the texts of this page
	 */
	private ?array $words = null;
	/**
	 * @var array<int, string> types of blocks that every visitor sees at once
	 */
	private array $visible = [];
	/**
	 * @var array<int, string> the same, with those in tabs
	 */
	private array $present = [];
	/**
	 * @var array<string, mixed> the block whose tab is made now
	 */
	private array $within = [];

	/**
	 * Page
	 *
	 * The whole page: header, side columns when the page has them, blocks and footer
	 *
	 * @param array<string, mixed> $page from the model design/builder
	 * @param array<string, mixed> $data page_id (of the page's element), heading_title, breadcrumbs, and content or product
	 *
	 * @return bool false when the page has nothing to show: then the shop shows its own
	 */
	public function page(array $page, array $data): bool {
		$settings = Document::settings($page['document']['settings'] ?? []);

		if ($page['preview']) {
			// No visitor sees this, so nothing is counted, and nothing keeps a copy
			$this->config->set('builder_preview', true);
			$this->document->setRobots('noindex, nofollow');
			$this->response->addHeader('Cache-Control: no-store');
		}

		$product = $data['product'] ?? [];

		$data['builder'] = $this->index($page, (string)($data['content'] ?? ''), $product);

		if ($data['builder'] === '' && !$page['preview']) {
			return false;
		}

		$data['extra'] = '';
		$data['extra_hidden'] = false;

		if ($product) {
			$missing = $this->missing($data['builder'], $product);

			if ($missing !== '' && !$page['preview']) {
				$this->log->write('Page Builder: page ' . (int)$page['page_id'] . ' has no ' . $missing . ' for product ' . (int)$product['product_id'] . '. The shop shows its own product page.');

				return false;
			}

			$data['extra'] = $this->extra($data['builder'], $product);

			// In the editor it comes and goes with the block that shows it
			if ($page['edit'] && $data['extra'] === '') {
				$data['extra'] = $product['safety'];
				$data['extra_hidden'] = true;
			}
		}

		$data['title'] = $settings['title'];
		$data['edit'] = $page['edit'];

		if (!$settings['breadcrumb']) {
			$data['breadcrumbs'] = [];
		}

		// A page needs one main heading, also when nobody made one
		$data['heading'] = !$settings['title'] && !str_contains($data['builder'], '<h1');

		$this->document->addStyle('catalog/view/stylesheet/builder.css');

		if ($page['preview'] || $product || array_intersect(['tabs', 'accordion'], $this->present)) {
			$this->document->addScript('catalog/view/javascript/builder.js', 'footer');
		}

		$data['column_left'] = $settings['columns'] ? $this->load->controller('common/column_left') : '';
		$data['column_right'] = $settings['columns'] ? $this->load->controller('common/column_right') : '';
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$html = $this->load->view('builder/page', $data);

		// A theme from before 3.3 with a page of its own does not know this part. What the law wants is there anyway.
		if ($data['extra'] !== '' && !str_contains($html, $data['extra'])) {
			$data['builder'] .= '<div class="container fcb-extra"' . ($page['edit'] ? ' data-fcb-extra' : '') . ($data['extra_hidden'] ? ' hidden' : '') . '>' . $data['extra'] . '</div>';

			$html = $this->load->view('builder/page', $data);
		}

		$this->response->setOutput($html);

		return true;
	}

	/**
	 * Index
	 *
	 * @param array<string, mixed> $page    from the model design/builder
	 * @param string               $content HTML the page had before the builder
	 * @param array<string, mixed> $product what product/product.data says about the product of this page
	 *
	 * @return string the blocks as HTML
	 */
	public function index(array $page, string $content = '', array $product = []): string {
		if ($product) {
			$this->load->language('product/product');
		}

		$this->load->language('product/thumb');
		$this->load->language('common/builder');
		$this->load->model('design/builder');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$this->blocks = $this->model_design_builder->getBlocks();
		$this->edit = !empty($page['edit']);
		$this->content = $content;
		$this->info = $product;

		$blocks = $page['document']['blocks'] ?? [];

		// The editor sends only the sections that changed, and says what the others have
		$language = (string)$this->config->get('config_language');

		$this->visible = $page['visible'] ?? Document::visible($blocks, $language);
		$this->present = $page['present'] ?? Document::visible($blocks, $language, true);

		$this->prepare($blocks);

		return $this->blocks($blocks);
	}

	/**
	 * Render
	 *
	 * The editor sends sections that changed and gets their HTML back
	 *
	 * @return void
	 */
	public function render(): void {
		$json = [];

		$this->load->model('design/builder');

		$page_id = $this->model_design_builder->getPreview();

		if (!$page_id) {
			$json['error'] = 'login';
		} else {
			$this->config->set('builder_preview', true);

			$document = json_decode(html_entity_decode((string)($this->request->post['document'] ?? ''), ENT_QUOTES, 'UTF-8'), true, 64);

			try {
				$document = Document::clean($document, $this->model_design_builder->getBlocks());

				$information_id = (int)($this->request->get['information_id'] ?? 0);
				$content = '';

				if ($information_id) {
					$content = html_entity_decode($this->model_design_builder->getDraftInformation($information_id)['description'] ?? '', ENT_QUOTES, 'UTF-8');
				}

				$product = [];

				if (!empty($this->request->get['product_id']) && $this->feature->on('product_page')) {
					$this->load->model('catalog/product');

					$product_info = $this->model_catalog_product->getProduct((int)$this->request->get['product_id']);

					if ($product_info) {
						$product = $this->load->controller('product/product.data', $product_info);
					}
				}

				$types = static fn (mixed $list): array => is_string($list) ? explode(',', $list) : [];

				$json['html'] = [];

				foreach ($document['blocks'] as $block) {
					$this->pictures = 0;

					$json['html'][$block['id']] = $this->index(['edit' => true, 'document' => ['blocks' => [$block]], 'visible' => $types($this->request->post['visible'] ?? ''), 'present' => $types($this->request->post['present'] ?? '')], $content, is_array($product) ? $product : []);
				}
			} catch (\LengthException $e) {
				$json['error'] = $e->getMessage();
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	/**
	 * Missing
	 *
	 * What a customer cannot do without. A theme or an extension may have changed a block so that it is gone.
	 *
	 * @param string               $html
	 * @param array<string, mixed> $product
	 *
	 * @return string
	 */
	private function missing(string $html, array $product): string {
		if (!$product['stopped'] && !str_contains($html, 'id="form-product"')) {
			return 'form to buy';
		}

		return $product['price'] && !str_contains($html, 'data-fc-price') ? 'price' : '';
	}

	/**
	 * Extra
	 *
	 * What the law wants on the page of a product and no block of it shows. It comes after the blocks.
	 *
	 * @param string               $html
	 * @param array<string, mixed> $product
	 *
	 * @return string
	 */
	private function extra(string $html, array $product): string {
		$extra = '';

		foreach (['recall' => 'data-fc-recall-notice', 'guarantee' => 'data-fc-garan', 'guarantee_notice' => 'data-fc-guarantee', 'safety' => 'id="product-safety"'] as $key => $mark) {
			if ($product[$key] && !str_contains($html, $mark)) {
				$extra .= $product[$key];
			}
		}

		return $extra;
	}

	/**
	 * Read what the blocks need with a few queries, before they are shown one by one
	 *
	 * @param array<int, array<string, mixed>> $blocks
	 *
	 * @return void
	 */
	private function prepare(array $blocks): void {
		$ids = ['product' => [], 'category' => [], 'manufacturer' => [], 'information' => [], 'article' => []];
		$product_ids = [];

		foreach (Document::walk($blocks) as $block) {
			foreach ($this->links($this->blocks->get($block['type'])['fields'] ?? [], $block['props'] ?? []) as $link) {
				if (isset($ids[$link['kind']])) {
					$ids[$link['kind']][] = $link['id'];
				}
			}

			if ($block['type'] === 'product') {
				$product_ids = array_merge($product_ids, $block['props']['product'] ?? []);
			}

			if ($block['type'] === 'products' && ($block['props']['source'] ?? '') === 'chosen') {
				$product_ids = array_merge($product_ids, $block['props']['products'] ?? []);
			}

			if ($block['type'] === 'categories') {
				$ids['category'] = array_merge($ids['category'], $block['props']['categories'] ?? []);
			}
		}

		$this->products = $product_ids ? $this->model_catalog_product->getProductsByIds($product_ids) : [];

		$paths = $this->model_design_builder->getPaths(array_unique($ids['category']));

		$this->paths = $paths + $this->paths;

		if ($this->registry->has('seo_url')) {
			$seo_url = $this->registry->get('seo_url');

			$seo_url->prefetch('product_id', $ids['product']);
			$seo_url->prefetch('manufacturer_id', $ids['manufacturer']);
			$seo_url->prefetch('article_id', $ids['article']);
			$seo_url->prefetch('path', array_values($paths));
		}
	}

	/**
	 * @param array<string, array<string, mixed>> $fields
	 * @param array<string, mixed>                $props
	 *
	 * @return array<int, array<string, mixed>> every link among these settings
	 */
	private function links(array $fields, array $props): array {
		$links = [];

		foreach ($fields as $name => $field) {
			if ($field['type'] === 'link' && !empty($props[$name]['kind'])) {
				$links[] = $props[$name];
			} elseif ($field['type'] === 'items') {
				foreach ($props[$name] ?? [] as $item) {
					$links = array_merge($links, $this->links($field['fields'], $item));
				}
			}
		}

		return $links;
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 *
	 * @return string
	 */
	private function blocks(array $blocks): string {
		$html = '';

		foreach ($blocks as $block) {
			// One block that fails does not take the page with it
			try {
				$html .= $this->block($block);
			} catch (\Throwable $e) {
				$this->log->write('Page Builder: block ' . ($block['type'] ?? '') . ' (' . ($block['id'] ?? '') . ') was left out: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());

				$html .= $this->edit ? $this->wrap($block, '<div class="fcb-note">' . $this->language->get('text_failed') . '</div>') : '';
			}
		}

		return $html;
	}

	/**
	 * One block
	 *
	 * @param array<string, mixed> $block
	 *
	 * @return string
	 */
	private function block(array $block): string {
		$language = (string)$this->config->get('config_language');

		if (!Document::shown($block, $language)) {
			$this->empty[$block['id']] = true;

			return $this->edit ? $this->wrap($block, '<div class="fcb-note">' . $this->language->get('text_other_language') . '</div>') : '';
		}

		$definition = $this->blocks->get($block['type']);

		if (!$definition) {
			$this->empty[$block['id']] = true;

			return $this->edit ? $this->wrap($block, '<div class="fcb-note">' . $this->language->get('text_missing') . '</div>') : '';
		}

		$props = $block['props'] ?? [];

		// It may have been saved while the extension was not installed, so nobody checked it yet
		if (!empty($definition['extension'])) {
			$props = $this->blocks->props($block['type'], $props);
		} elseif (array_diff_key($definition['fields'], $props)) {
			// Or before the block had this setting
			$props += $this->blocks->props($block['type'], []);
		}

		$own = in_array('product', $definition['kinds'] ?? [], true);

		// Copied from the page of a product to one that has none
		if ($own && !$this->info && $definition['kinds'] === ['product']) {
			$this->empty[$block['id']] = true;

			return $this->edit ? $this->wrap($block, '<div class="fcb-note">' . $this->language->get('text_no_product') . '</div>') : '';
		}

		$data = ['id' => $block['id'], 'language' => $language] + $this->values($definition['fields'], $props);

		if ($own) {
			$data['product'] = $this->info;
		}

		if ($block['type'] === 'tab') {
			$data['within'] = $this->within;
		}

		if (!empty($definition['container'])) {
			if (!empty($definition['child']) && $block['type'] !== 'columns') {
				$data['parts'] = $this->parts($block, $props);
				$data['blocks'] = implode('', array_column($data['parts'], 'html'));
			} else {
				$data['blocks'] = $this->blocks($block['blocks'] ?? []);
			}

			if ($data['blocks'] === '') {
				if ($block['type'] !== 'column' && $block['type'] !== 'section' && !$this->edit) {
					return '';
				}

				// A place to drop the first block
				$data['blocks'] = $this->edit && empty($definition['child']) ? '<div class="fcb-empty"></div>' : '';
			}
		}

		$classes = [];
		$style = '';

		switch ($block['type']) {
			case 'section':
				$data = $this->section($data, $props, $classes, $style);

				// Empty sections with a colour or a picture are decoration, others are nothing
				if ($data['blocks'] === '' && $props['background'] === 'none' && $props['height'] === 'auto' && !$this->edit) {
					return '';
				}

				if (!$this->edit && $this->alone($block['blocks'] ?? [])) {
					return '';
				}

				break;
			case 'columns':
				$style = '--fcb-columns:' . implode(' ', array_map(static fn (string $part): string => 'minmax(0,' . (int)$part . 'fr)', $this->layout($props['layout'], count($block['blocks'] ?? []))));
				$style .= ';--fcb-two:' . (count($block['blocks'] ?? []) > 2 ? 'repeat(2,minmax(0,1fr))' : 'minmax(0,1fr)');
				$classes = ['fcb-gap-' . $props['gap'], 'fcb-valign-' . $props['valign'], 'fcb-stack-' . $props['stack'], $props['reverse'] ? 'fcb-reverse' : ''];

				break;
			case 'column':
				$classes = ['fcb-gap-' . $props['gap'], 'fcb-valign-' . $props['valign'], $props['sticky'] ? 'fcb-sticky' : ''];

				break;
			case 'tab':
				$classes = ['fcb-gap-' . $props['gap']];

				break;
			case 'box':
				$classes = ['fcb-gap-' . $props['gap'], 'fcb-align-' . $props['align'], 'fcb-bg-' . $props['background'], 'fcb-pad-' . $props['padding'], 'fcb-corners-' . $props['corners'], $props['border'] ? 'fcb-border' : '', $props['shadow'] ? 'fcb-shadow' : '', $this->tone($props['background'], $props['text'], $data['color'])];
				$style = $props['background'] === 'color' && $data['color'] ? '--fcb-color:' . $data['color'] : '';

				break;
			case 'module':
				$data['module'] = $this->module($props['code']);

				break;
			case 'content':
				$data['content'] = $this->content;

				break;
			case 'image':
				$data['picture'] = $this->picture($props['image'], $data['alt'], $props['focus'], (int)$props['width'] < 60 ? '(max-width: 767px) 100vw, 50vw' : '(max-width: 1280px) 100vw, 1280px');

				break;
			case 'banner':
				$data['picture'] = $this->picture($props['image'], '', $props['focus'], '100vw');
				$classes = [$data['picture'] ? $this->tone('image', $props['tone'], '') : 'fcb-on-primary'];

				break;
			case 'quote':
				$data['picture'] = $this->picture($props['image'], '', '50 50', '96px', 192);

				break;
			case 'products':
				$data['cards'] = $this->cards($this->find($props));

				break;
			case 'product':
				$data['product'] = $this->product($this->products[$props['product'][0] ?? 0] ?? []);

				if ($data['product']) {
					$data['picture'] = $this->picture((string)$data['product']['image'], $data['product']['name'], '50 50', '(max-width: 767px) 100vw, 40rem', 800) ?: $this->picture('placeholder.png');
					$data['cart'] = $this->url->link('common/cart.info', 'language=' . $language);
					$data['cart_add'] = $this->url->link('checkout/cart.add', 'language=' . $language);
				}

				break;
			case 'categories':
				$data['categories'] = $this->categories($props);

				break;
			case 'brands':
				$data['manufacturers'] = $this->manufacturers($props);

				break;
			default:
				if (str_starts_with($block['type'], 'product_')) {
					$data = $this->part($block['type'], $props, $data);
				}
		}

		$view = 'builder/' . $block['type'];

		if (!empty($definition['extension'])) {
			$extension = $definition['extension'];
			$name = substr($block['type'], strlen($extension) + 1);
			$view = 'extension/' . $extension . '/builder/' . $name;

			// What an extension's block needs besides its settings
			if (!empty($definition['controller'])) {
				$result = $this->load->controller('extension/' . $extension . '/builder/' . $name, $props, $data);

				if ($result instanceof \Exception) {
					throw $result;
				}

				if (is_array($result)) {
					$data = $result + $data;
				} elseif ($result === false || $result === '') {
					$data['empty'] = true;
				}
			}
		}

		$html = empty($data['empty']) ? $this->load->view($view, $data) : '';

		if (trim($html) === '') {
			if (!$this->edit) {
				$this->empty[$block['id']] = true;

				return '';
			}

			// The editor shows what is still missing, a visitor sees nothing
			$html = '<div class="fcb-note' . ($block['type'] === 'image' ? ' fcb-note-picture fcb-ratio-' . $props['ratio'] : '') . '">' . $this->note($block['type'], $props) . '</div>';
		}

		return $this->wrap($block, $html, $classes, $style);
	}

	/**
	 * Alone
	 *
	 * "On sale" above nothing looks broken, so a section whose lists are all empty at the moment is left out with its heading
	 *
	 * @param array<int, array<string, mixed>> $blocks
	 *
	 * @return bool
	 */
	private function alone(array $blocks): bool {
		$missing = false;

		foreach (Document::walk($blocks) as $block) {
			if (in_array($block['type'], ['columns', 'column', 'box', 'tabs', 'accordion', 'tab', 'space', 'line', 'heading', 'buttons'], true)) {
				continue;
			}

			if (!isset($this->empty[$block['id']])) {
				return false;
			}

			$missing = $missing || !in_array($block['type'], ['text', 'list', 'quote', 'image'], true);
		}

		return $missing;
	}

	/**
	 * The element around a block
	 *
	 * @param array<string, mixed>    $block
	 * @param string                  $html
	 * @param array<int, string>      $classes
	 * @param string                  $style
	 *
	 * @return string
	 */
	private function wrap(array $block, string $html, array $classes = [], string $style = ''): string {
		$set = $block['set'] ?? [];

		foreach ($set['hide'] ?? [] as $device) {
			$classes[] = 'fcb-hide-' . $device;
		}

		if (!empty($set['class'])) {
			$classes[] = $set['class'];
		}

		$tag = $block['type'] === 'section' ? 'section' : 'div';

		$output = '<' . $tag . ' class="' . Html::escape(trim('fcb fcb-' . str_replace(['/', '_'], '-', $block['type']) . ' ' . implode(' ', array_filter($classes)))) . '"';

		if (!empty($set['anchor'])) {
			$output .= ' id="' . Html::escape($set['anchor']) . '"';
		}

		if ($style !== '') {
			$output .= ' style="' . Html::escape($style) . '"';
		}

		if ($this->edit) {
			$output .= ' data-fcb="' . Html::escape($block['id']) . '"';
		}

		return $output . '>' . $html . '</' . $tag . ">\n";
	}

	/**
	 * The settings of a block as a template can print them
	 *
	 * @param array<string, array<string, mixed>> $fields
	 * @param array<string, mixed>                $props
	 * @param string                              $path   of the block's setting, for the editor
	 *
	 * @return array<string, mixed>
	 */
	private function values(array $fields, array $props, string $path = ''): array {
		$data = ['edit' => []];

		foreach ($fields as $name => $field) {
			$value = $props[$name] ?? null;

			if (!empty($field['translate'])) {
				$value = Document::pick($value, (string)$this->config->get('config_language'), (string)$this->config->get('config_language_catalog'));

				// In the editor a click on the text changes it
				$data['edit'][$name] = $this->edit ? ' data-fcb-edit="' . $path . $name . '" data-fcb-text="' . ($field['type'] === 'rich' ? (empty($field['inline']) ? 'rich' : 'inline') : $field['type']) . '"' : '';
			}

			$data[$name] = match ($field['type']) {
				'line'  => $this->fill(Html::escape((string)$value)),
				'text'  => $this->fill(nl2br(Html::escape((string)$value), false)),
				'rich'  => $this->fill((string)$value),
				'color' => $value === null || $value === '' ? '' : ($value[0] === '#' ? $value : 'var(--' . $value . ')'),
				'icon'  => Icons::svg((string)$value),
				'link'  => $this->link(is_array($value) ? $value : []),
				'items' => array_map(fn (array $item, int $key): array => $this->values($field['fields'], $item, $path . $name . '.' . $key . '.'), $value ?? [], array_keys($value ?? [])),
				'focus' => str_replace(' ', '% ', (string)($value ?: '50 50')) . '%',
				default => $value
			};
		}

		return $data;
	}

	/**
	 * On the page of a product, {name} in a text is the name of the product
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	private function fill(string $html): string {
		if (!$this->info || !str_contains($html, '{')) {
			return $html;
		}

		$this->words ??= ['stock' => (string)$this->info['stock']] + $this->model_design_builder->getValues($this->info['product_info']);

		return Document::fill($html, $this->words);
	}

	/**
	 * The tabs of a block, or the parts of an extension's one
	 *
	 * @param array<string, mixed> $block
	 * @param array<string, mixed> $props
	 *
	 * @return array<int, array<string, mixed>> those with something in them
	 */
	private function parts(array $block, array $props): array {
		$before = $this->within;
		$parts = [];

		foreach ($block['blocks'] ?? [] as $child) {
			$this->within = ['id' => $block['id'], 'type' => $block['type'], 'first' => !$parts] + $props;

			$html = $this->blocks([$child]);

			if ($html === '') {
				continue;
			}

			$hide = $child['set']['hide'] ?? [];

			$parts[] = [
				'id'     => $child['id'],
				'html'   => $html,
				'hide'   => $hide,
				'class'  => implode(' ', array_map(static fn (string $device): string => 'fcb-hide-' . $device, $hide)),
				'active' => false
			] + $this->values($this->blocks->get($child['type'])['fields'] ?? [], $child['props'] ?? []);
		}

		$this->within = $before;

		// The one that is open is one that everybody sees
		if ($parts) {
			$parts[(int)(array_find_key($parts, static fn (array $part): bool => !$part['hide']) ?? 0)]['active'] = true;
		}

		return $parts;
	}

	/**
	 * A part of a product page
	 *
	 * @param string               $type
	 * @param array<string, mixed> $props
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function part(string $type, array $props, array $data): array {
		$info = $this->info;
		$product_info = $info['product_info'];
		$language = 'language=' . $this->config->get('config_language');

		// An address on this page. The shop has a base address, so "#reviews" alone would lead to the home page.
		$here = strtok((string)$info['safety_link'], '#') . '#';

		switch ($type) {
			case 'product_gallery':
				$data['pictures'] = $this->gallery($props);

				if ($props['zoom']) {
					$this->document->addScript('catalog/view/javascript/jquery/magnific/jquery.magnific-popup.min.js');
					$this->document->addStyle('catalog/view/javascript/jquery/magnific/magnific-popup.css');
				}

				break;
			case 'product_buy':
				$data['parts'] = $props['parts'];

				// A price that only some visitors see somewhere else is not enough
				if (!in_array('price', $data['parts'], true) && !in_array('product_price', $this->visible, true)) {
					array_unshift($data['parts'], 'price');
				}

				$data['price'] = $this->load->view('builder/product_price', ['product' => $info, 'tax' => true, 'points' => true, 'discounts' => true, 'size' => 'large', 'align' => 'auto']);
				$data['options'] = $this->load->view('builder/product_options', ['choices' => $props['choices']] + array_intersect_key($info, array_flip(['options', 'upload', 'config_file_max_size', 'error_upload_size'])));
				$data['cart'] = $this->url->link('common/cart.info', $language);
				$data['cart_add'] = $this->url->link('checkout/cart.add', $language);
				$data['here'] = $here;
				$data['is_edit'] = $this->edit;

				break;
			case 'product_rating':
				$data['stars'] = (int)$info['rating'];
				$data['reviews'] = in_array('product_reviews', $this->present, true) ? $here . 'product-reviews' : '';

				break;
			case 'product_facts':
				$data['facts'] = [];

				foreach ($props['parts'] as $part) {
					$data['facts'] = array_merge($data['facts'], $this->facts($part));
				}

				break;
			case 'product_field':
				$data['value'] = $this->field($props);

				break;
			case 'product_reviews':
				$data['review'] = $info['review_status'] ? $this->load->controller('product/review') : '';

				break;
			case 'product_related':
				$data['cards'] = $this->cards($this->related($props));

				break;
			case 'product_safety':
				// It has to be seen by everybody. When it is not, it comes at the end of the page.
				$data['empty'] = !in_array('product_safety', $this->present, true);

				break;
		}

		return $data;
	}

	/**
	 * The pictures of the product
	 *
	 * @param array<string, mixed> $props
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function gallery(array $props): array {
		$pictures = [];
		$sizes = in_array($props['style'], ['grid'], true) ? '(max-width: 767px) 100vw, 33vw' : '(max-width: 767px) 100vw, 50vw';

		// The main picture has the description of the product
		$alts = array_diff_key(array_column($this->info['images'], 'alt', 'image'), [$this->info['product_info']['image'] => 1]);

		foreach (array_unique(array_filter([$this->info['product_info']['image'], ...array_column($this->info['images'], 'image')])) as $file) {
			$picture = $this->picture((string)$file, $alts[$file] ?? $this->info['image_alt'], '50 50', $sizes, 1600);

			if ($picture) {
				$pictures[] = $picture + ['thumb' => $this->model_tool_image->resize($file, 160, 160)];
			}
		}

		return $pictures ?: array_filter([$this->picture('placeholder.png')]);
	}

	/**
	 * One line of what is known about the product, or more when there are more codes
	 *
	 * @param string $part
	 *
	 * @return array<int, array{code: string, label: string, value: string}> nothing when the product does not have it
	 */
	private function facts(string $part): array {
		$info = $this->info;

		if ($part === 'codes') {
			return array_map(static fn (array $code): array => ['code' => 'code', 'label' => $code['code'], 'value' => (string)$code['value']], $info['product_codes']);
		}

		$value = $this->fact($part);

		$label = match ($part) {
			'brand'  => 'text_manufacturer',
			'weight' => 'text_product_weight',
			'size'   => 'text_product_size',
			default  => 'text_' . $part
		};

		return $value === '' ? [] : [['code' => $part, 'label' => rtrim($this->language->get($label), ': '), 'value' => $value]];
	}

	/**
	 * @param string $part
	 *
	 * @return string HTML
	 */
	private function fact(string $part): string {
		$info = $this->info;
		$product_info = $info['product_info'];
		$point = [$this->language->get('decimal_point'), $this->language->get('thousand_point')];

		switch ($part) {
			case 'brand':
				return $info['manufacturer'] === '' ? '' : '<a href="' . $info['manufacturers'] . '">' . $info['manufacturer'] . '</a>';
			case 'model':
				return (string)$info['model'];
			case 'contents':
				return $info['contents'] ? '<span data-fc-contents>' . $info['contents'] . '</span>' : '';
			case 'weight':
				return (float)$product_info['weight'] > 0 ? $this->weight->format((float)$product_info['weight'], (int)$product_info['weight_class_id'], ...$point) : '';
			case 'size':
				$sides = array_filter([(float)$product_info['length'], (float)$product_info['width'], (float)$product_info['height']], static fn (float $side): bool => $side > 0);

				if (!$sides) {
					return '';
				}

				$last = array_pop($sides);

				return implode('', array_map(static fn (float $side): string => rtrim(rtrim(number_format($side, 2, ...$point), '0'), $point[0]) . ' × ', $sides)) . rtrim(rtrim(number_format($last, 2, ...$point), '0'), $point[0]) . ' ' . trim($this->length->getUnit((int)$product_info['length_class_id']));
			case 'reward':
				return $info['reward'] ? (string)$info['reward'] : '';
			case 'stock':
				return '<span class="stock"' . ($info['stock_color'] ? ' style="--stock: ' . $info['stock_color'] . ';"' : '') . '>' . $info['stock'] . '</span>';
		}

		return '';
	}

	/**
	 * What one block with a detail of the product shows
	 *
	 * @param array<string, mixed> $props
	 *
	 * @return string HTML
	 */
	private function field(array $props): string {
		$info = $this->info;

		switch ($props['field']) {
			case 'logo':
				$manufacturer_info = $info['manufacturer'] === '' ? [] : $this->model_catalog_manufacturer->getManufacturer((int)$info['product_info']['manufacturer_id']);
				$picture = $this->picture((string)($manufacturer_info['image'] ?? ''), $info['manufacturer'], '50 50', '10rem', 480);

				return $picture ? '<a href="' . $info['manufacturers'] . '" class="fcb-logo">' . $picture['html'] . '</a>' : '';
			case 'category':
				$categories = $this->model_catalog_product->getMainCategories((int)$info['product_id']);
				$category = end($categories);

				return $category ? '<a href="' . $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $category['path']) . '">' . $category['name'] . '</a>' : '';
			case 'summary':
				$text = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)preg_replace('~<(script|style)\b.*?</\1>|</(p|li|h[1-6]|div|td)>|<br\b[^>]*>~is', ' ', $info['description']))));

				if (fc_strlen($text) > 220) {
					$text = rtrim((string)preg_replace('/\s+\S*$/u', '', fc_substr($text, 0, 220)), ' .,;:-') . '…';
				}

				return $text;
			case 'attribute':
				foreach ($info['attribute_groups'] as $group) {
					foreach ($group['attribute'] as $attribute) {
						if ((int)$attribute['attribute_id'] === ($props['attribute'][0] ?? 0)) {
							return (string)$attribute['text'];
						}
					}
				}

				return '';
		}

		return $this->fact($props['field']);
	}

	/**
	 * Other products that go with this one
	 *
	 * @param array<string, mixed> $props
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function related(array $props): array {
		$product_id = (int)$this->info['product_id'];

		if ($props['source'] === 'related') {
			$products = array_filter($this->model_catalog_product->getRelated($product_id), static fn (array $product): bool => !$props['stock'] || $product['quantity'] > 0);

			return array_slice(array_values($products), 0, (int)$props['limit']);
		}

		$categories = $this->model_catalog_product->getMainCategories($product_id);

		$of = $props['source'] === 'category' ? ['category' => array_filter([(int)(end($categories)['category_id'] ?? 0)])] : ['manufacturer' => array_filter([(int)$this->info['product_info']['manufacturer_id']])];

		// One more, because this product is among them
		$products = $this->find(['source' => $props['source'], 'sort' => 'default', 'limit' => (int)$props['limit'] + 1, 'stock' => $props['stock']] + $of);

		return array_slice(array_values(array_filter($products, static fn (array $product): bool => (int)$product['product_id'] !== $product_id)), 0, (int)$props['limit']);
	}

	/**
	 * @param array<string, mixed> $link
	 *
	 * @return array{href: string, attributes: string} for a template: <a href="{{ link.href }}"{{ link.attributes }}>
	 */
	private function link(array $link): array {
		$language = 'language=' . $this->config->get('config_language');
		$id = (int)($link['id'] ?? 0);

		$href = match ($link['kind'] ?? '') {
			'product'      => $this->url->link('product/product', $language . '&product_id=' . $id),
			'category'     => $this->url->link('product/category', $language . '&path=' . ($this->paths[$id] ?? $id)),
			'manufacturer' => $this->url->link('product/manufacturer.info', $language . '&manufacturer_id=' . $id),
			'information'  => $this->url->link('information/information', $language . '&information_id=' . $id),
			'article'      => $this->url->link('cms/blog.info', $language . '&article_id=' . $id),
			'home'         => $this->url->link('common/home', $language),
			'contact'      => $this->url->link('information/contact', $language),
			'special'      => $this->url->link('product/special', $language),
			'blog'         => $this->url->link('cms/blog', $language),
			'brands'       => $this->url->link('product/manufacturer', $language),
			'account'      => $this->url->link('account/account', $language),
			'cart'         => $this->url->link('checkout/cart', $language),
			'url'          => Html::escape(Html::url((string)$link['url'])),
			default        => ''
		};

		// The shop has a base address, so "#delivery" alone would lead to the home page
		if ($href !== '' && $href[0] === '#') {
			$href = Html::escape(html_entity_decode((string)($this->request->server['REQUEST_URI'] ?? ''), ENT_QUOTES, 'UTF-8')) . $href;

			if (!empty($this->config->get('builder_preview'))) {
				$href = '#';
			}
		}

		return ['href' => $href, 'attributes' => $href !== '' && !empty($link['blank']) ? ' target="_blank" rel="noopener"' : ''];
	}

	/**
	 * @param string $layout such as 1-2
	 * @param int    $total  how many columns there are
	 *
	 * @return array<int, string>
	 */
	private function layout(string $layout, int $total): array {
		$parts = explode('-', $layout);

		return count($parts) == $total ? $parts : array_fill(0, max(1, $total), '1');
	}

	/**
	 * Which colours texts and buttons have on this background
	 *
	 * @param string $background
	 * @param string $text  light or dark
	 * @param string $color
	 *
	 * @return string a class
	 */
	private function tone(string $background, string $text, string $color): string {
		return match ($background) {
			'primary', 'dark' => 'fcb-on-' . $background,
			'image'           => 'fcb-on-' . ($text === 'dark' ? 'light' : 'image'),
			'color'           => $color === '' ? '' : 'fcb-on-' . ($text === 'dark' ? 'light' : 'image'),
			'gradient'        => $color === '' ? 'fcb-on-primary' : 'fcb-on-' . ($text === 'dark' ? 'light' : 'image'),
			default           => ''
		};
	}

	/**
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $props
	 * @param array<int, string>   $classes
	 * @param string               $style
	 *
	 * @return array<string, mixed>
	 */
	private function section(array $data, array $props, array &$classes, string &$style): array {
		$classes = ['fcb-width-' . $props['width'], 'fcb-top-' . $props['space_top'], 'fcb-bottom-' . $props['space_bottom'], 'fcb-height-' . $props['height'], 'fcb-valign-' . $props['valign'], 'fcb-bg-' . $props['background'], $this->tone($props['background'], $props['text'], $data['color'])];

		if (in_array($props['background'], ['color', 'gradient'], true) && $data['color']) {
			$style = '--fcb-color:' . $data['color'];
		}

		$data['picture'] = $props['background'] === 'image' ? $this->picture($props['image'], '', $props['focus'], '100vw') : [];

		return $data;
	}

	/**
	 * Picture
	 *
	 * @param string $file  below the image folder
	 * @param string $alt   its description, escaped
	 * @param string $focus the part that stays in sight when the picture is cut, in percent
	 * @param string $sizes how wide it is shown, for the browser's choice
	 * @param int    $limit the widest it has to be
	 *
	 * @return array<string, mixed> nothing when there is no such picture
	 */
	private function picture(string $file, string $alt = '', string $focus = '50 50', string $sizes = '100vw', int $limit = 2000): array {
		$file = Blocks::image($file);

		if ($file === '' || !is_file(DIR_IMAGE . $file)) {
			return [];
		}

		$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		$info = $extension === 'svg' ? false : @getimagesize(DIR_IMAGE . $file);
		$sources = [];

		// Drawings have no size, and moving pictures would stop moving
		if ($info && !in_array($extension, ['gif', 'avif'], true)) {
			foreach (array_unique([...array_filter(self::WIDTHS, static fn (int $width): bool => $width < min($info[0], $limit)), min($info[0], $limit, max(self::WIDTHS))]) as $width) {
				$src = $this->model_tool_image->resize($file, $width, max(1, (int)floor($info[1] * $width / $info[0])), 'w');

				if ($src) {
					$sources[$width] = str_replace(',', '%2C', Html::escape($src));
				}
			}

			if (!$sources) {
				return [];
			}
		}

		// Browsers that do not choose get a middle one
		$src = $sources[1200] ?? end($sources) ?: $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $file))) . '?v=' . filemtime(DIR_IMAGE . $file);

		$html = '<img src="' . $src . '"';

		if (count($sources) > 1) {
			$html .= ' srcset="' . implode(', ', array_map(static fn (int $width, string $src): string => $src . ' ' . $width . 'w', array_keys($sources), $sources)) . '" sizes="' . $sizes . '"';
		}

		if ($info) {
			$html .= ' width="' . $info[0] . '" height="' . $info[1] . '"';
		}

		// The first picture is what a visitor sees first
		$html .= ' alt="' . $alt . '"' . (++$this->pictures > 1 ? ' loading="lazy" decoding="async"' : ' fetchpriority="high"');

		if ($focus !== '50 50') {
			$html .= ' style="object-position:' . str_replace(' ', '% ', $focus) . '%"';
		}

		return ['src' => $src, 'large' => end($sources) ?: $src, 'html' => $html . '/>'];
	}

	/**
	 * A module, as Design > Layouts would show it
	 *
	 * @param string $code such as fcommerce.featured.28
	 *
	 * @return string
	 */
	private function module(string $code): string {
		$part = explode('.', $code);
		$output = '';

		if (isset($part[2])) {
			$this->load->model('setting/module');

			$setting_info = $this->model_setting_module->getModule((int)$part[2]);

			if ($setting_info && !empty($setting_info['status'])) {
				$output = $this->load->controller('extension/' . $part[0] . '/module/' . $part[1], $setting_info);
			}
		} elseif (isset($part[1]) && $this->config->get('module_' . $part[1] . '_status')) {
			$output = $this->load->controller('extension/' . $part[0] . '/module/' . $part[1]);
		}

		return is_string($output) ? $output : '';
	}

	/**
	 * The products of a list
	 *
	 * @param array<string, mixed> $props
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function find(array $props): array {
		$limit = (int)$props['limit'];
		$stock = (bool)$props['stock'];

		if ($props['source'] === 'chosen' || $props['source'] === 'bestseller') {
			$products = $this->products;
			$product_ids = $props['products'];

			if ($props['source'] === 'bestseller') {
				// Some of them may be gone or sold out
				$product_ids = array_slice($this->model_design_builder->getBestSellers(), 0, $limit * 2);
				$products = $this->model_catalog_product->getProductsByIds($product_ids);
			}

			$found = [];

			foreach ($product_ids as $product_id) {
				if (isset($products[$product_id]) && (!$stock || $products[$product_id]['quantity'] > 0)) {
					$found[] = $products[$product_id];
				}
			}

			return $props['source'] === 'bestseller' ? array_slice($found, 0, $limit) : $found;
		}

		[$sort, $order] = match ($props['source'] === 'latest' ? 'new' : $props['sort']) {
			'new'        => ['p.date_added', 'DESC'],
			'price_low'  => ['p.price', 'ASC'],
			'price_high' => ['p.price', 'DESC'],
			'name'       => ['pd.name', 'ASC'],
			'rating'     => ['rating', 'DESC'],
			default      => ['p.sort_order', 'ASC']
		};

		$filter_data = ['sort' => $sort, 'order' => $order, 'start' => 0, 'limit' => $limit];

		if ($stock) {
			$filter_data['filter_stock'] = true;
		}

		switch ($props['source']) {
			case 'special':
				return $this->model_catalog_product->getSpecials($filter_data);
			case 'category':
				return empty($props['category'][0]) ? [] : $this->model_catalog_product->getProducts(['filter_category_id' => $props['category'][0], 'filter_sub_category' => true] + $filter_data);
			case 'manufacturer':
				return empty($props['manufacturer'][0]) ? [] : $this->model_catalog_product->getProducts(['filter_manufacturer_id' => $props['manufacturer'][0]] + $filter_data);
			default:
				return $this->model_catalog_product->getProducts($filter_data);
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $products
	 *
	 * @return array<int, string> the same cards that categories have
	 */
	private function cards(array $products): array {
		$cards = [];

		foreach ($products as $product) {
			$cards[] = $this->load->controller('product/thumb', $this->product($product));
		}

		return $cards;
	}

	/**
	 * A product with everything a card needs
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return array<string, mixed>
	 */
	private function product(array $product_info): array {
		if (!$product_info) {
			return [];
		}

		$description = trim(strip_tags(html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8')));

		if (fc_strlen($description) > $this->config->get('config_product_description_length')) {
			$description = fc_substr($description, 0, $this->config->get('config_product_description_length')) . '..';
		}

		$image = $product_info['image'] && is_file(DIR_IMAGE . html_entity_decode($product_info['image'], ENT_QUOTES, 'UTF-8')) ? $product_info['image'] : 'placeholder.png';

		$price = false;
		$special = false;
		$tax = false;

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$price = $this->currency->format($this->tax->calculate($product_info['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

			if ((float)$product_info['special']) {
				$special = $this->currency->format($this->tax->calculate($product_info['special'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
			}

			if ($this->config->get('config_tax')) {
				$tax = $this->currency->format((float)$product_info['special'] ? $product_info['special'] : $product_info['price'], $this->session->data['currency']);
			}
		}

		return [
			'description' => $description,
			'thumb'       => $this->model_tool_image->resize($image, $this->config->get('config_image_product_width'), $this->config->get('config_image_product_height')),
			'price'       => $price,
			'special'     => $special,
			'tax'         => $tax,
			'minimum'     => $product_info['minimum'] > 0 ? $product_info['minimum'] : 1,
			'href'        => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_info['product_id'])
		] + $product_info;
	}

	/**
	 * @param array<string, mixed> $props
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function categories(array $props): array {
		if ($props['source'] === 'chosen') {
			$results = $this->model_design_builder->getCategories($props['categories']);
		} elseif ($props['source'] === 'children' && empty($props['parent'][0])) {
			$results = [];
		} else {
			$this->load->model('catalog/category');

			$results = array_slice($this->model_catalog_category->getCategories($props['source'] === 'children' ? $props['parent'][0] : 0), 0, $props['limit']);
		}

		$missing = array_diff(array_map('intval', array_column($results, 'category_id')), array_keys($this->paths));

		$this->paths += $this->model_design_builder->getPaths($missing);

		$categories = [];

		foreach ($results as $result) {
			$categories[] = [
				'name'    => $result['name'],
				'picture' => $props['style'] === 'text' ? [] : $this->picture((string)$result['image'], '', '50 50', '(max-width: 767px) 50vw, 25vw', 800),
				'href'    => $this->link(['kind' => 'category', 'id' => (int)$result['category_id']])['href']
			];
		}

		return $categories;
	}

	/**
	 * @param array<string, mixed> $props
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function manufacturers(array $props): array {
		if ($props['source'] === 'chosen') {
			$results = $this->model_design_builder->getManufacturers($props['manufacturers']);
		} else {
			$this->load->model('catalog/manufacturer');

			$results = $this->model_catalog_manufacturer->getManufacturers(['sort' => 'sort_order', 'order' => 'ASC', 'start' => 0, 'limit' => $props['limit']]);
		}

		$manufacturers = [];

		foreach ($results as $result) {
			$manufacturers[] = [
				'name'    => $result['name'],
				'picture' => $this->picture((string)$result['image'], $result['name'], '50 50', '10rem', 480),
				'href'    => $this->link(['kind' => 'manufacturer', 'id' => (int)$result['manufacturer_id']])['href']
			];
		}

		return $manufacturers;
	}

	/**
	 * What the editor says about a block that shows nothing
	 *
	 * @param string               $type
	 * @param array<string, mixed> $props
	 *
	 * @return string
	 */
	private function note(string $type, array $props): string {
		$key = match ($type) {
			'image', 'banner'                     => 'text_empty_image',
			'products', 'product'                 => 'text_empty_products',
			'categories', 'brands'                => 'text_empty_list',
			'module'                              => empty($props['code']) ? 'text_empty_module' : 'text_empty_module_output',
			'content'                             => 'text_empty_content',
			'product_safety'                      => $this->info['safety'] && !in_array('product_safety', $this->present, true) ? 'text_empty_safety' : 'text_empty_product',
			'product_related'                     => 'text_empty_related',
			default                               => str_starts_with($type, 'product_') ? 'text_empty_product' : 'text_empty'
		};

		return $this->language->get($key);
	}
}
