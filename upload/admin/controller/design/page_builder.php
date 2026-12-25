<?php
namespace Fcommerce\Admin\Controller\Design;

use Fcommerce\System\Library\Builder\Blocks;
use Fcommerce\System\Library\Builder\Designs;
use Fcommerce\System\Library\Builder\Document;
use Fcommerce\System\Library\Builder\Html;
use Fcommerce\System\Library\Builder\Icons;
use Fcommerce\System\Library\Builder\Preview;

/**
 * Class Page Builder
 *
 * Design > Page Builder: the home page, information pages, campaign pages and pages for products, made of blocks. This
 * page only changes drafts. What visitors see is changed by design/page_publish, which is a right of its own.
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class PageBuilder extends \Fcommerce\System\Engine\Controller {
	/**
	 * How many categories, and how many products, one page can be for
	 */
	private const TARGETS = 500;

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/page_builder');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('design/page_builder', $token)]
		];

		$this->load->model('design/page_builder');
		$this->load->model('catalog/information');

		$pages = $this->model_design_page_builder->getPages();
		$stores = $this->stores();

		$data['homes'] = [];

		foreach ($stores as $store) {
			$data['homes'][] = $this->row($pages['home-0-' . $store['store_id']] ?? [], [
				'name'    => $this->language->get('text_page_home') . (count($stores) > 1 ? ' - ' . $store['name'] : ''),
				'edit'    => $this->url->link('design/page_builder.edit', $token . '&kind=home&store_id=' . $store['store_id']),
				'view'    => $store['url'],
				'visible' => true
			]);
		}

		$data['landings'] = [];
		$data['informations'] = [];

		foreach ($this->model_catalog_information->getInformations(['sort' => 'id.title', 'order' => 'ASC']) as $information) {
			$page = $pages['information-' . $information['information_id'] . '-0'] ?? [];

			$row = $this->row($page, [
				'name'           => $information['title'],
				'information_id' => (int)$information['information_id'],
				'edit'           => $this->url->link('design/page_builder.edit', $token . '&kind=information&target_id=' . $information['information_id']),
				'details'        => $this->url->link('catalog/information.form', $token . '&information_id=' . $information['information_id']),
				'view'           => HTTP_CATALOG . 'index.php?route=information/information&amp;information_id=' . $information['information_id'],
				'visible'        => (bool)$information['status']
			]);

			$data[!empty($page['landing']) ? 'landings' : 'informations'][] = $row;
		}

		$designs = fn (array $codes): array => array_map(fn (string $code): array => ['code' => $code, 'name' => $this->language->get('design_' . $code), 'image' => $this->thumb('page-' . $code)], array_keys($codes));

		$data['stores'] = $stores;
		$data['designs'] = $designs(Designs::PAGES);

		// Pages for many products at once
		$data['product_page'] = $this->feature->on('product_page');
		$data['products'] = [];
		$data['product_designs'] = [];
		$data['open'] = [];

		if ($data['product_page']) {
			$data['product_designs'] = $designs(Designs::PRODUCTS);

			foreach ($this->model_design_page_builder->getTemplates('product') as $template) {
				$data['products'][] = $this->templateRow($template, $pages['product-' . $template['template_id'] . '-0'] ?? [], $stores);
			}

			$data['open'] = $this->asked();
		}

		$data['add'] = $this->url->link('design/page_builder.add', $token);
		$data['save_product'] = $this->url->link('design/page_builder.product', $token);
		$data['copy'] = $this->url->link('design/page_builder.copy', $token, true);
		$data['lookup'] = $this->url->link('design/page_builder.lookup', $token, true);
		$data['delete'] = $this->url->link('design/page_builder.delete', $token, true);

		$data['modify'] = $this->user->hasPermission('modify', 'design/page_builder');
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/page_builder', $data));
	}

	/**
	 * What the list says about one page
	 *
	 * @param array<string, mixed> $page
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $page, array $data): array {
		$status = 'none';

		if ($page) {
			$status = $page['status'] ? ($page['same'] ? 'published' : 'changed') : 'draft';

			if ($page['scheduled_id']) {
				$status = 'scheduled';
			}
		}

		return $data + [
			'page_id'       => (int)($page['page_id'] ?? 0),
			'status'        => $status,
			'text_status'   => $status === 'scheduled' ? sprintf($this->language->get('text_status_scheduled'), date($this->language->get('datetime_format'), (int)strtotime($page['date_publish']))) : $this->language->get('text_status_' . $status),
			'editor'        => $page['editor'] ?? '',
			'date_modified' => $page ? date($this->language->get('datetime_format'), (int)strtotime($page['date_modified'])) : ''
		];
	}

	/**
	 * What the list says about a page for products
	 *
	 * @param array<string, mixed>             $template
	 * @param array<string, mixed>             $page
	 * @param array<int, array<string, mixed>> $stores
	 *
	 * @return array<string, mixed>
	 */
	private function templateRow(array $template, array $page, array $stores): array {
		$store_id = (int)$template['store_id'];
		$names = array_column($stores, 'name', 'store_id');
		[$sample_store_id, $sample] = $this->sample($template, $stores);

		$used = $this->used($template);

		$row = $this->row($page, [
			'name'        => $template['name'],
			'template_id' => (int)$template['template_id'],
			'edit'        => $this->url->link('design/page_builder.edit', 'user_token=' . $this->session->data['user_token'] . '&kind=product&target_id=' . $template['template_id']),
			'view'        => $sample ? array_column($stores, 'url', 'store_id')[$sample_store_id] . 'index.php?route=product/product&amp;product_id=' . $sample['product_id'] : '',
			'visible'     => true,
			'store'       => count($stores) > 1 ? ($store_id < 0 ? $this->language->get('text_all_stores') : $names[$store_id] ?? '') : '',
			'usage'       => implode('<br/>', array_map(static fn (string $line): string => htmlspecialchars($line, ENT_QUOTES, 'UTF-8'), $used['usage'])),
			'used'        => json_encode($used, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
			'first'       => ''
		]);

		// Another one is for the same products, and the shop takes that one
		if ($page && ($page['status'] || $page['due'])) {
			$since = $page['status'] ? $template['date_live'] : $page['date_publish'];

			foreach ($this->model_design_page_builder->getRivals($template) as $rival) {
				if ((int)$rival['store_id'] === $store_id && [$rival['since'], (int)$rival['template_id']] > [$since, (int)$template['template_id']]) {
					$row['first'] = sprintf($this->language->get((int)$rival['targets'] < count(array_merge(...array_values($template['targets']))) ? 'text_first_some' : 'text_first'), $rival['name']);

					break;
				}

				if ((int)$rival['store_id'] > $store_id && isset($names[(int)$rival['store_id']])) {
					$row['first'] = sprintf($this->language->get('text_first_store'), $rival['name'], $names[(int)$rival['store_id']]);
				}
			}
		}

		return $row;
	}

	/**
	 * Sample
	 *
	 * @param array<string, mixed>             $template
	 * @param array<int, array<string, mixed>> $stores
	 * @param int                              $product_id rather this one
	 * @param bool                             $options    rather one with something to choose
	 *
	 * @return array{0: int, 1: array<string, mixed>} the store a page for products is looked at in, and the product; for all stores, one that has such a product
	 */
	private function sample(array $template, array $stores, int $product_id = 0, bool $options = false): array {
		$store_ids = array_map('intval', array_column($stores, 'store_id'));

		if (in_array((int)$template['store_id'], $store_ids, true)) {
			$store_ids = [(int)$template['store_id']];
		} else {
			$store_ids = array_values(array_filter($store_ids, fn (int $store_id): bool => $this->feature->in('product_page', $store_id))) ?: [0];
		}

		$found = [$store_ids[0], []];

		foreach ($store_ids as $store_id) {
			$sample = $this->model_design_page_builder->getSample($template, $store_id, $product_id, $options);

			if ($sample && $sample['match']) {
				return [$store_id, $sample];
			}

			if ($sample && !$found[1]) {
				$found = [$store_id, $sample];
			}
		}

		return $found;
	}

	/**
	 * Usage
	 *
	 * @param array<string, array<int, int>> $targets
	 *
	 * @return array<int, string> what a page for products is used for, in a few words
	 */
	private function usage(array $targets): array {
		if ($targets['all']) {
			return [$this->language->get('text_use_all')];
		}

		$names = [];

		foreach (['category', 'product'] as $scope) {
			$found = $targets[$scope] ? array_column($this->found($scope, '', array_slice($targets[$scope], 0, 3), null, false), 'name') : [];

			if ($found) {
				$more = count($targets[$scope]) - count($found);

				$names[] = sprintf($this->language->get('text_use_' . $scope), implode(', ', $found) . ($more > 0 ? ' ' . sprintf($this->language->get('text_use_more'), $more) : ''));
			}
		}

		return $names ?: [$this->language->get('text_use_none')];
	}

	/**
	 * The same for the window where it is changed
	 *
	 * @param array<string, mixed> $template
	 *
	 * @return array<string, mixed>
	 */
	private function used(array $template): array {
		$rivals = empty($template['template_id']) ? [] : array_filter($this->model_design_page_builder->getRivals($template), static fn (array $rival): bool => (int)$rival['store_id'] <= (int)$template['store_id']);

		return [
			'template_id' => (int)($template['template_id'] ?? 0),
			'name'        => html_entity_decode($template['name'] ?? '', ENT_QUOTES, 'UTF-8'),
			'store_id'    => (int)$template['store_id'],
			'use'         => $template['targets']['all'] ? 'all' : ($template['targets']['category'] || $template['targets']['product'] ? 'some' : 'none'),
			'category'    => $template['targets']['category'],
			'product'     => $template['targets']['product'],
			'state'       => $this->model_design_page_builder->getState($template),
			'usage'       => $this->usage($template['targets']),
			'rivals'      => array_values(array_unique(array_map(static fn (array $rival): string => html_entity_decode($rival['name'], ENT_QUOTES, 'UTF-8'), $rivals)))
		];
	}

	/**
	 * Products
	 *
	 * Called by design/page_publish. An address of the admin gives no template, and nothing is shown.
	 *
	 * @param int $template_id
	 *
	 * @return ?array<string, mixed> what a page is used for now
	 */
	public function products(int $template_id = 0): ?array {
		$this->load->model('design/page_builder');

		$template_info = $template_id ? $this->model_design_page_builder->getTemplate('product', $template_id) : [];

		return $template_info ? $this->used($template_info) : null;
	}

	/**
	 * The form of a product or a category leads here to make a page for just that one
	 *
	 * @return array<string, mixed> what the window for a new page starts with
	 */
	private function asked(): array {
		$targets = ['all' => [], 'category' => array_filter([(int)($this->request->get['category_id'] ?? 0)]), 'product' => array_filter([(int)($this->request->get['product_id'] ?? 0)])];

		if (!$targets['category'] && !$targets['product']) {
			return [];
		}

		$used = $this->used(['store_id' => -1, 'targets' => array_map('array_values', $targets)]);
		$scope = $used['product'] ? 'product' : 'category';
		$used['name'] = mb_substr($this->found($scope, '', $used[$scope], null, false)[0]['name'] ?? '', 0, 64, 'UTF-8');

		return ['used' => json_encode($used, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
	}

	/**
	 * @return bool whether this user may change what visitors see. The editor needs both rights for it.
	 */
	private function publisher(): bool {
		return $this->user->hasPermission('access', 'design/page_publish') && $this->user->hasPermission('modify', 'design/page_publish');
	}

	/**
	 * @return array<int, array{store_id: int, name: string, url: string}>
	 */
	private function stores(): array {
		$this->load->model('setting/store');

		$stores = [['store_id' => 0, 'name' => $this->config->get('config_name'), 'url' => HTTP_CATALOG]];

		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[] = ['store_id' => (int)$store['store_id'], 'name' => $store['name'], 'url' => $store['url']];
		}

		return $stores;
	}

	/**
	 * @param string $name
	 *
	 * @return string the picture of a ready design
	 */
	private function thumb(string $name): string {
		return is_file(DIR_APPLICATION . 'view/image/builder/' . $name . '.webp') ? fc_asset('view/image/builder/' . $name . '.webp', DIR_APPLICATION) : '';
	}

	/**
	 * Edit
	 *
	 * The editor. A page that was never opened here starts as it is in the shop now.
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function edit(): ?\Fcommerce\System\Engine\Action {
		$this->load->language('design/page_builder');

		$this->load->model('design/page_builder');
		$this->load->model('catalog/information');

		$modify = $this->user->hasPermission('modify', 'design/page_builder');
		$token = 'user_token=' . $this->session->data['user_token'];

		$kind = in_array($this->request->get['kind'] ?? '', ['information', 'product'], true) ? $this->request->get['kind'] : 'home';
		$target_id = $kind !== 'home' ? (int)($this->request->get['target_id'] ?? 0) : 0;
		$store_id = $kind === 'home' ? (int)($this->request->get['store_id'] ?? 0) : 0;

		$information_info = [];
		$information_stores = [];

		if ($kind === 'information') {
			$information_info = $this->model_catalog_information->getInformation($target_id);

			if (!$information_info) {
				return new \Fcommerce\System\Engine\Action('error/not_found');
			}

			$information_stores = array_map('intval', $this->model_catalog_information->getStores($target_id));
		}

		$stores = array_column($this->stores(), null, 'store_id');

		if (!isset($stores[$store_id])) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		// The store it is looked at in
		$preview_store_id = $kind === 'information' && $information_stores && !in_array(0, $information_stores, true) ? $information_stores[0] : $store_id;

		$template_info = [];
		$product_info = [];

		if ($kind === 'product') {
			$template_info = $this->feature->on('product_page') ? $this->model_design_page_builder->getTemplate('product', $target_id) : [];

			if (!$template_info) {
				return new \Fcommerce\System\Engine\Action('error/not_found');
			}

			[$preview_store_id, $product_info] = $this->sample($template_info, $stores, (int)($this->request->get['product_id'] ?? 0), true);
		}

		$page_info = $this->model_design_page_builder->getPageByTarget($kind, $target_id, $store_id);
		$new = false;

		if (!$page_info) {
			if (!$modify) {
				return new \Fcommerce\System\Engine\Action('error/permission');
			}

			$page_info = $this->model_design_page_builder->getPage($this->model_design_page_builder->addPage($kind, $target_id, $store_id, $this->first($kind, $target_id, $preview_store_id)));
			$new = (int)$page_info['version'] === 1;
		}

		$page_id = (int)$page_info['page_id'];

		$this->load->model('localisation/language');
		$this->load->model('setting/setting');

		$languages = [];
		$language_default = $this->model_setting_setting->getValue('config_language_catalog', $preview_store_id) ?: $this->config->get('config_language_catalog');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if ($language['status']) {
				$languages[] = ['code' => $language['code'], 'name' => $language['name'], 'image' => $language['image']];
			}
		}

		// The shop's own language comes first
		usort($languages, static fn (array $a, array $b): int => ($b['code'] === $language_default) <=> ($a['code'] === $language_default));

		$blocks = $this->model_design_page_builder->getBlocks();
		$texts = $this->texts($languages);

		$name = match ($kind) {
			'home'    => $this->language->get('text_page_home') . (count($stores) > 1 ? ' - ' . html_entity_decode($stores[$store_id]['name'], ENT_QUOTES, 'UTF-8') : ''),
			'product' => html_entity_decode($template_info['name'], ENT_QUOTES, 'UTF-8'),
			default   => html_entity_decode($this->model_catalog_information->getDescriptions($target_id)[$this->config->get('config_language_id')]['title'] ?? '', ENT_QUOTES, 'UTF-8')
		};

		$document = Document::decode((string)$page_info['draft']);

		$this->document->setTitle($name);

		$link = fn (string $route, string $args = ''): string => $this->url->link($route, $token . '&page_id=' . $page_id . $args, true);

		$route = ['home' => 'common/home', 'product' => 'product/product'][$kind] ?? 'information/information';
		$args = ($kind === 'information' ? ['information_id' => $target_id] : []) + ['store_id' => $preview_store_id, 'builder' => Preview::ticket($page_id, (string)$this->session->data['user_token'])];

		// A page for products shows the parts of one, and its own ready designs
		$pages = $kind === 'product' ? Designs::PRODUCTS : Designs::PAGES;
		$sections = $kind === 'product' ? array_merge(Designs::PRODUCT_SECTIONS, Designs::SECTIONS) : Designs::SECTIONS;

		$editor = [
			'page'      => [
				'page_id'   => $page_id,
				'kind'      => $kind,
				'landing'   => (bool)$page_info['landing'],
				'version'   => (int)$page_info['version'],
				'status'    => (bool)$page_info['status'],
				'same'      => false,
				'scheduled' => $page_info['scheduled_id'] && !$page_info['due'] ? $page_info['date_publish'] : '',
				'new'       => $new,
				'broken'    => $document === null
			],
			'document'  => $document ?? Document::blank(),
			'blocks'    => $this->definitions($blocks, $texts, $kind),
			'groups'    => array_combine(Blocks::GROUPS, array_map(fn (string $group): string => $this->language->get('text_group_' . $group), Blocks::GROUPS)),
			'limits'    => ['depth' => Document::MAX_DEPTH, 'blocks' => Document::MAX_BLOCKS, 'bytes' => Document::MAX_BYTES],
			'languages' => $languages,
			'colors'    => Blocks::COLORS,
			'icons'     => ['shop' => Icons::SHOP, 'own' => Icons::OWN],
			'modules'   => $this->modules(),
			'designs'   => [
				'sections' => array_map(fn (string $code): array => ['code' => $code, 'name' => $this->language->get('section_' . $code), 'image' => $this->thumb('section-' . $code)], $sections),
				'pages'    => array_map(fn (string $code): array => ['code' => $code, 'name' => $this->language->get('design_' . $code), 'image' => $this->thumb('page-' . $code)], array_keys($pages))
			],
			'product'   => $product_info ?: null,
			'product_store' => $preview_store_id,
			'stores'    => array_map(static fn (array $store): array => ['store_id' => $store['store_id'], 'name' => html_entity_decode($store['name'], ENT_QUOTES, 'UTF-8')], array_values($stores)),
			'used'      => $template_info ? $this->used($template_info) : null,
			'places'    => $kind === 'product' ? array_map(fn (string $code): array => ['code' => $code, 'name' => $this->language->get('place_' . $code)], ['name', 'brand', 'model', 'category', 'price', 'reviews', 'stock']) : [],
			'user'      => ['name' => $this->user->getUserName(), 'modify' => $modify, 'publish' => $this->publisher()],
			'url'       => [
				'preview'   => HTTP_CATALOG . 'index.php?' . http_build_query(['route' => $route] + $args),
				'render'    => HTTP_CATALOG . 'index.php?' . http_build_query(['route' => 'common/builder.render'] + $args),
				'login'     => $this->url->link('common/login', '', true),
				'save'      => $link('design/page_builder.save'),
				'lock'      => $link('design/page_builder.lock'),
				'unlock'    => $link('design/page_builder.unlock'),
				'versions'  => $link('design/page_builder.versions'),
				'version'   => $link('design/page_builder.version'),
				'design'    => $link('design/page_builder.design'),
				'lookup'    => $link('design/page_builder.lookup'),
				'content'   => $link('design/page_builder.content'),
				'use'       => $this->url->link('design/page_builder.product', $token, true),
				'start'     => $link('design/page_builder.start'),
				'publish'   => $link('design/page_publish.publish'),
				'unpublish' => $link('design/page_publish.unpublish'),
				'cancel'    => $link('design/page_publish.cancel'),
				'files'     => $this->url->link('common/filemanager', $token, true),
				'image'     => HTTP_CATALOG . 'image/',
				'back'      => $this->url->link('design/page_builder', $token, true),
				'details'   => $kind === 'information' && $this->user->hasPermission('access', 'catalog/information') ? $this->url->link('catalog/information.form', $token . '&information_id=' . $target_id, true) : '',
				'view'      => html_entity_decode($stores[$preview_store_id]['url'], ENT_QUOTES, 'UTF-8') . match ($kind) {
					'home'    => '',
					'product' => 'index.php?route=product/product',
					default   => 'index.php?route=information/information&information_id=' . $target_id
				}
			],
			'text'      => $this->language->all('js')
		];

		if ($page_info['status'] && $page_info['published_id']) {
			$editor['page']['same'] = ($this->model_design_page_builder->getRevision($page_id, (int)$page_info['published_id'])['document'] ?? '') === $page_info['draft'];
		}

		$data['editor'] = json_encode($editor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

		$data['title'] = 'F-Commerce | ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');
		$data['base'] = HTTP_SERVER;

		foreach (['shadcn' => 'view/stylesheet/shadcn.css', 'icons' => 'view/stylesheet/fonts/fontawesome/css/all.min.css', 'stylesheet' => 'view/stylesheet/stylesheet.css', 'builder_css' => 'view/stylesheet/page_builder.css', 'jquery' => 'view/javascript/jquery/jquery-3.7.1.min.js', 'common' => 'view/javascript/common.js', 'bootstrap' => 'view/javascript/bootstrap/js/bootstrap.bundle.min.js', 'builder_js' => 'view/javascript/page_builder.js'] as $key => $file) {
			$data[$key] = fc_asset($file, DIR_APPLICATION);
		}

		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput($this->load->view('design/page_builder_editor', $data));

		return null;
	}

	/**
	 * The first draft of a page
	 *
	 * @param string $kind
	 * @param int    $target_id
	 * @param int    $store_id
	 *
	 * @return array<string, mixed>
	 */
	private function first(string $kind, int $target_id, int $store_id): array {
		$this->load->model('localisation/language');

		return $this->model_design_page_builder->getStart($kind, $target_id, $store_id, $kind === 'product' ? (new Designs($this->texts($this->model_localisation_language->getLanguages())))->page('product_classic') : []);
	}

	/**
	 * What the editor has to know about each block, with its words in the language of the admin
	 *
	 * @param Blocks                               $blocks
	 * @param array<string, array<string, string>> $texts
	 * @param string                               $kind
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function definitions(Blocks $blocks, array $texts, string $kind): array {
		$definitions = [];

		$common = $this->language->all();

		foreach ($blocks->all() as $type => $block) {
			$name = $type;
			$words = $common;

			if (!empty($block['extension'])) {
				$name = substr($type, strlen($block['extension']) + 1);

				// Its own words come before the general ones
				$this->language->set('heading_title', '');
				$this->load->language('extension/' . $block['extension'] . '/builder/' . $name);

				$words = $this->language->all();

				$this->language->replace($common);
			}

			$label = static function (string ...$keys) use ($words): string {
				foreach ($keys as $key) {
					if (isset($words[$key])) {
						return (string)$words[$key];
					}
				}

				return '';
			};

			$definitions[$type] = [
				'type'      => $type,
				'name'      => !empty($block['extension']) ? ($label('heading_title') ?: $name) : $label('block_' . $name),
				'help'      => !empty($block['extension']) ? $label('text_help') : $label('help_' . $name),
				'group'     => in_array($block['group'] ?? '', Blocks::GROUPS, true) ? $block['group'] : 'extension',
				'icon'      => Icons::svg((string)$block['icon']) ?: Icons::svg('puzzle'),
				'container' => !empty($block['container']),
				'child'     => (string)($block['child'] ?? ''),
				'part'      => !empty($block['part']),
				'foreign'   => !empty($block['kinds']) && !in_array($kind, $block['kinds'], true),
				'hidden'    => !empty($block['hidden']) || !empty($block['part']) || (!empty($block['kinds']) && !in_array($kind, $block['kinds'], true)),
				'once'      => !empty($block['once']),
				'keep'      => !empty($block['keep']),
				'fields'    => $this->labels($block['fields'], $name, $label, $texts)
			];
		}

		return $definitions;
	}

	/**
	 * @param array<string, array<string, mixed>>  $fields
	 * @param string                               $block
	 * @param callable                             $label
	 * @param array<string, array<string, string>> $texts
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function labels(array $fields, string $block, callable $label, array $texts): array {
		foreach ($fields as $name => &$field) {
			$field['label'] = $label('entry_' . $block . '_' . $name, 'entry_' . $name) ?: ucfirst($name);
			$field['help'] = $label('help_' . $block . '_' . $name);

			if (isset($field['options'])) {
				$field['options'] = array_map(static fn (string|int $value): array => [(string)$value, $label('option_' . $block . '_' . $name . '_' . $value, 'option_' . $name . '_' . $value, 'option_' . $value) ?: (string)$value], $field['options']);
			}

			// The words of a new block, in each language
			if (!empty($field['translate']) && isset($field['default']) && is_string($field['default'])) {
				if (str_starts_with($field['default'], '@')) {
					$words = [];

					foreach ($texts as $code => $list) {
						if (isset($list[substr($field['default'], 1)])) {
							$words[$code] = $list[substr($field['default'], 1)];
						}
					}

					$field['default'] = $words;
				} else {
					$field['default'] = ['*' => $field['default']];
				}
			}

			if (isset($field['fields'])) {
				$field['fields'] = $this->labels($field['fields'], $block, $label, $texts);
			}
		}

		return $fields;
	}

	/**
	 * The words of new blocks and ready designs in every language of the shop, in English where a language has none
	 *
	 * @param array<int, array<string, mixed>> $languages
	 *
	 * @return array<string, array<string, string>> by language code
	 */
	private function texts(array $languages): array {
		$this->load->model('localisation/language');

		$extensions = array_column($this->model_localisation_language->getLanguages(), 'extension', 'code');

		$read = static function (string $file): array {
			$_ = [];

			if (is_file($file)) {
				require($file);
			}

			return $_;
		};

		$english = $read(DIR_LANGUAGE . 'en-gb/design/page_builder_texts.php');
		$texts = [];

		foreach ($languages as $language) {
			$code = $language['code'];

			if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code)) {
				continue;
			}

			$extension = preg_match('/^[a-z0-9_]+$/', (string)($extensions[$code] ?? '')) ? $extensions[$code] : '';

			$texts[$code] = ($extension ? $read(DIR_EXTENSION . $extension . '/admin/language/' . $code . '/design/page_builder_texts.php') : []) + $read(DIR_LANGUAGE . $code . '/design/page_builder_texts.php') + $english;
		}

		return $texts;
	}

	/**
	 * Modules that a page can have, as Design > Layouts lists them
	 *
	 * @return array<int, array{code: string, name: string, edit: string}>
	 */
	private function modules(): array {
		$this->load->model('setting/extension');
		$this->load->model('setting/module');

		$list = [];
		$words = $this->language->all();

		foreach ($this->model_setting_extension->getExtensionsByType('module') as $extension) {
			$code = $extension['extension'] . '.' . $extension['code'];

			$this->load->language('extension/' . $extension['extension'] . '/module/' . $extension['code'], $extension['code']);

			$name = trim(strip_tags(html_entity_decode($this->language->get($extension['code'] . '_heading_title'), ENT_QUOTES, 'UTF-8')));
			$modules = $this->model_setting_module->getModulesByCode($code);

			foreach ($modules as $module) {
				$list[] = [
					'code' => $code . '.' . $module['module_id'],
					'name' => $name . ' > ' . trim(strip_tags(html_entity_decode($module['name'], ENT_QUOTES, 'UTF-8'))),
					'edit' => $this->url->link('extension/' . $extension['extension'] . '/module/' . $extension['code'], 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $module['module_id'], true)
				];
			}

			if (!$modules && $this->config->has('module_' . $extension['code'] . '_status')) {
				$list[] = [
					'code' => $code,
					'name' => $name,
					'edit' => $this->url->link('extension/' . $extension['extension'] . '/module/' . $extension['code'], 'user_token=' . $this->session->data['user_token'], true)
				];
			}
		}

		$this->language->replace($words);

		usort($list, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

		return $list;
	}

	/**
	 * The page this request is about
	 *
	 * @param array<string, mixed> $json gets an error when there is none, or when this user may not change it
	 * @param bool                 $modify
	 *
	 * @return array<string, mixed>
	 */
	private function find(array &$json, bool $modify = true): array {
		$this->load->language('design/page_builder');
		$this->load->model('design/page_builder');

		if ($modify && !$this->user->hasPermission('modify', 'design/page_builder')) {
			$json['error'] = $this->language->get('error_permission');

			return [];
		}

		$page_info = $this->model_design_page_builder->getPage((int)($this->request->get['page_id'] ?? 0));

		if (!$page_info) {
			$json['error'] = $this->language->get('error_page');
		}

		return $page_info;
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return void
	 */
	private function answer(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	/**
	 * Save
	 *
	 * The draft. The editor does this by itself while somebody works.
	 *
	 * @return void
	 */
	public function save(): void {
		$json = [];

		$page_info = $this->find($json);

		if ($page_info) {
			$document = json_decode(html_entity_decode((string)($this->request->post['document'] ?? ''), ENT_QUOTES, 'UTF-8'), true, 64);

			if (!is_array($document) || !is_array($document['blocks'] ?? null)) {
				$json['error'] = $this->language->get('error_document');
			} else {
				try {
					$document = Document::encode(Document::clean($document, $this->model_design_page_builder->getBlocks()));

					$version = $this->model_design_page_builder->saveDraft((int)$page_info['page_id'], $document, (int)($this->request->post['version'] ?? 0), (string)($this->request->post['token'] ?? ''), $this->user->getUserName());

					if ($version) {
						$json['version'] = $version;
					} else {
						$json['lost'] = $this->model_design_page_builder->getPage((int)$page_info['page_id'])['lock_name'] ?: $this->language->get('text_somebody');
					}
				} catch (\LengthException $e) {
					$json['error'] = $this->language->get('error_' . $e->getMessage());
				}
			}
		}

		$this->answer($json);
	}

	/**
	 * Lock
	 *
	 * Says every half minute that somebody works on this page
	 *
	 * @return void
	 */
	public function lock(): void {
		$json = [];

		$page_info = $this->find($json);
		$token = (string)($this->request->post['token'] ?? '');

		if ($page_info && preg_match('/^[a-z0-9]{16,32}$/', $token)) {
			$name = $this->model_design_page_builder->lock((int)$page_info['page_id'], $token, $this->user->getUserName(), !empty($this->request->post['force']));

			if ($name !== '') {
				$json['name'] = $name;
			} else {
				$json['version'] = (int)$page_info['version'];
			}
		}

		$this->answer($json);
	}

	/**
	 * Unlock
	 *
	 * @return void
	 */
	public function unlock(): void {
		$json = [];

		$page_info = $this->find($json);

		if ($page_info) {
			$this->model_design_page_builder->unlock((int)$page_info['page_id'], (string)($this->request->post['token'] ?? ''));
		}

		$this->answer($json);
	}

	/**
	 * Versions
	 *
	 * @return void
	 */
	public function versions(): void {
		$json = [];

		$page_info = $this->find($json, false);

		if ($page_info) {
			$json['versions'] = [];

			foreach ($this->model_design_page_builder->getRevisions((int)$page_info['page_id']) as $revision) {
				$json['versions'][] = [
					'revision_id' => (int)$revision['revision_id'],
					'type'        => $this->language->get('text_version_' . $revision['type']),
					'live'        => $page_info['status'] && $revision['revision_id'] == $page_info['published_id'],
					'name'        => $revision['username'],
					'date'        => date($this->language->get('datetime_format'), (int)strtotime($revision['date_added']))
				];
			}
		}

		$this->answer($json);
	}

	/**
	 * Version
	 *
	 * One older version. The editor puts it in the place of the draft, where it can be undone.
	 *
	 * @return void
	 */
	public function version(): void {
		$json = [];

		$page_info = $this->find($json, false);

		if ($page_info) {
			$revision_info = $this->model_design_page_builder->getRevision((int)$page_info['page_id'], (int)($this->request->get['revision_id'] ?? 0));
			$document = Document::decode((string)($revision_info['document'] ?? ''));

			if ($document) {
				$json['document'] = $document;
			} else {
				$json['error'] = $this->language->get('error_version');
			}
		}

		$this->answer($json);
	}

	/**
	 * Start
	 *
	 * The page as the shop would show it without the Page Builder
	 *
	 * @return void
	 */
	public function start(): void {
		$json = [];

		$page_info = $this->find($json, false);

		if ($page_info) {
			$store_id = $page_info['kind'] === 'product' ? max(0, (int)($this->model_design_page_builder->getTemplate('product', (int)$page_info['target_id'])['store_id'] ?? 0)) : (int)$page_info['store_id'];

			$json['document'] = $this->first($page_info['kind'], (int)$page_info['target_id'], $store_id);
		}

		$this->answer($json);
	}

	/**
	 * Design
	 *
	 * The sections of a ready design, or one ready section
	 *
	 * @return void
	 */
	public function design(): void {
		$json = [];

		$page_info = $this->find($json, false);
		$code = (string)($this->request->get['code'] ?? '');

		if ($page_info) {
			$this->load->model('localisation/language');

			$designs = new Designs($this->texts($this->model_localisation_language->getLanguages()));

			$sections = [];

			if (($this->request->get['of'] ?? '') === 'page') {
				$sections = $designs->page($code);
			} elseif (in_array($code, $page_info['kind'] === 'product' ? array_merge(Designs::PRODUCT_SECTIONS, Designs::SECTIONS) : Designs::SECTIONS, true)) {
				$sections = [$designs->section($code)];
			}

			$json['blocks'] = Document::clean(['blocks' => $sections], $this->model_design_page_builder->getBlocks())['blocks'];
		}

		$this->answer($json);
	}

	/**
	 * Content
	 *
	 * The text an information page has without the builder, as the text block can have it
	 *
	 * @return void
	 */
	public function content(): void {
		$json = [];

		$page_info = $this->find($json, false);

		if ($page_info && $page_info['kind'] === 'information') {
			$this->load->model('catalog/information');
			$this->load->model('localisation/language');

			$codes = array_column($this->model_localisation_language->getLanguages(), 'code', 'language_id');

			$json['text'] = [];
			$json['less'] = false;

			foreach ($this->model_catalog_information->getDescriptions((int)$page_info['target_id']) as $language_id => $description) {
				if (isset($codes[$language_id])) {
					$html = html_entity_decode($description['description'], ENT_QUOTES, 'UTF-8');

					$json['text'][$codes[$language_id]] = Html::clean($html);
					$json['less'] = $json['less'] || preg_match('~<(img|table|iframe|video)\b~i', $html);
				}
			}
		}

		$this->answer($json);
	}

	/**
	 * Lookup
	 *
	 * Products, categories, brands and pages by name, or the names of ones that were chosen before
	 *
	 * @return void
	 */
	public function lookup(): void {
		$json = [];

		$type = (string)($this->request->get['type'] ?? '');
		$name = trim((string)($this->request->get['name'] ?? ''));
		$ids = array_slice(array_values(array_filter(array_map('intval', explode(',', (string)($this->request->get['ids'] ?? ''))))), 0, 100);

		// The list of all pages asks without one
		if (!isset($this->request->get['page_id']) || $this->find($json, false)) {
			// Only what visitors of a store can open, for the product a page is shown with
			$json['items'] = $this->found($type, $name, $ids, isset($this->request->get['shown']) ? (int)$this->request->get['shown'] : null);
		}

		$this->answer($json);
	}

	/**
	 * Found
	 *
	 * @param string          $type
	 * @param string          $name
	 * @param array<int, int> $ids
	 * @param ?int            $shown  a store: only products that its visitors can see
	 * @param bool            $images
	 *
	 * @return array<int, array{id: int, name: string, more: string, image: string}>
	 */
	private function found(string $type, string $name, array $ids = [], ?int $shown = null, bool $images = true): array {
		$items = [];

		$tables = [
			'product'      => ['product_id', "SELECT `t`.`product_id` AS `id`, `d`.`name`, `t`.`image`, `t`.`model` AS `more` FROM `" . DB_PREFIX . "product` `t` INNER JOIN `" . DB_PREFIX . "product_description` `d` ON (`d`.`product_id` = `t`.`product_id` AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')", ["`d`.`name`", "`t`.`model`"]],
			'category'     => ['category_id', "SELECT `t`.`category_id` AS `id`, `d`.`name`, `t`.`image`, (SELECT GROUP_CONCAT(`pd`.`name` ORDER BY `p`.`level` SEPARATOR ' &gt; ') FROM `" . DB_PREFIX . "category_path` `p` INNER JOIN `" . DB_PREFIX . "category_description` `pd` ON (`pd`.`category_id` = `p`.`path_id` AND `pd`.`language_id` = `d`.`language_id`) WHERE `p`.`category_id` = `t`.`category_id` AND `p`.`path_id` != `t`.`category_id`) AS `more` FROM `" . DB_PREFIX . "category` `t` INNER JOIN `" . DB_PREFIX . "category_description` `d` ON (`d`.`category_id` = `t`.`category_id` AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')", ["`d`.`name`"]],
			'manufacturer' => ['manufacturer_id', "SELECT `t`.`manufacturer_id` AS `id`, `t`.`name`, `t`.`image`, '' AS `more` FROM `" . DB_PREFIX . "manufacturer` `t`", ["`t`.`name`"]],
			'attribute'    => ['attribute_id', "SELECT `t`.`attribute_id` AS `id`, `d`.`name`, '' AS `image`, `g`.`name` AS `more` FROM `" . DB_PREFIX . "attribute` `t` INNER JOIN `" . DB_PREFIX . "attribute_description` `d` ON (`d`.`attribute_id` = `t`.`attribute_id` AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "attribute_group_description` `g` ON (`g`.`attribute_group_id` = `t`.`attribute_group_id` AND `g`.`language_id` = `d`.`language_id`)", ["`d`.`name`", "`g`.`name`"]],
			'information'  => ['information_id', "SELECT `t`.`information_id` AS `id`, `d`.`title` AS `name`, '' AS `image`, '' AS `more` FROM `" . DB_PREFIX . "information` `t` INNER JOIN `" . DB_PREFIX . "information_description` `d` ON (`d`.`information_id` = `t`.`information_id` AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')", ["`d`.`title`"]],
			'article'      => ['article_id', "SELECT `t`.`article_id` AS `id`, `d`.`name`, `d`.`image`, '' AS `more` FROM `" . DB_PREFIX . "article` `t` INNER JOIN `" . DB_PREFIX . "article_description` `d` ON (`d`.`article_id` = `t`.`article_id` AND `d`.`language_id` = '" . (int)$this->config->get('config_language_id') . "')", ["`d`.`name`"]]
		];

		if (isset($tables[$type])) {
			[$key, $sql, $columns] = $tables[$type];

			$where = [];

			if ($ids) {
				$where[] = "`t`.`" . $key . "` IN (" . implode(',', array_map('intval', $ids)) . ")";
			} elseif ($name !== '') {
				$like = "'%" . $this->db->escape(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $name)) . "%'";

				$where[] = "(" . implode(" OR ", array_map(static fn (string $column): string => $column . " LIKE " . $like, $columns)) . ")";
			}

			if ($shown !== null && $type === 'product') {
				$where[] = "`t`.`status` = '1' AND `t`.`date_available` <= NOW() AND `t`.`product_id` IN (SELECT `product_id` FROM `" . DB_PREFIX . "product_to_store` WHERE `store_id` = '" . $shown . "')";
			}

			$sql .= ($where ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY `name` LIMIT " . ($ids ? 500 : 20);

			$this->load->model('tool/image');

			foreach ($this->db->query($sql)->rows as $row) {
				$image = html_entity_decode((string)$row['image'], ENT_QUOTES, 'UTF-8');

				$items[] = [
					'id'    => (int)$row['id'],
					'name'  => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
					'more'  => html_entity_decode((string)$row['more'], ENT_QUOTES, 'UTF-8'),
					'image' => $images && $image !== '' && is_file(DIR_IMAGE . $image) ? $this->model_tool_image->resize($image, 80, 80) : ''
				];
			}
		}

		return $items;
	}

	/**
	 * Add
	 *
	 * A new campaign page: an information page that is switched off until it is published, and that no menu lists
	 *
	 * @return void
	 */
	public function add(): void {
		$this->load->language('design/page_builder');

		$json = [];

		if (!$this->user->hasPermission('modify', 'design/page_builder')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$name = trim((string)($this->request->post['name'] ?? ''));
		$keyword = trim((string)($this->request->post['keyword'] ?? ''), " \t\n/");
		$design = (string)($this->request->post['design'] ?? '');
		$store_id = (int)($this->request->post['store_id'] ?? 0);

		if (!fc_validate_length($name, 1, 64)) {
			$json['error']['name'] = $this->language->get('error_name');
		}

		if (!in_array($store_id, array_column($this->stores(), 'store_id'), true)) {
			$json['error']['warning'] = $this->language->get('error_page');
		}

		$this->load->model('design/seo_url');

		if ($keyword !== '') {
			if (!fc_validate_length($keyword, 1, 64) || !fc_validate_path($keyword)) {
				$json['error']['keyword'] = $this->language->get('error_keyword');
			} elseif ($this->model_design_seo_url->getSeoUrlByKeyword($keyword, $store_id)) {
				$json['error']['keyword'] = $this->language->get('error_keyword_exists');
			}
		} elseif (empty($json['error'])) {
			// Made from the name. The next free one when a page has it already.
			$base = mb_substr(\Fcommerce\System\Library\Seo::slug($name) ?: 'page', 0, 58, 'UTF-8');
			$keyword = $base;

			for ($i = 2; $this->model_design_seo_url->getSeoUrlByKeyword($keyword, $store_id) && $i < 1000; $i++) {
				$keyword = $base . '-' . $i;
			}
		}

		if (!$json) {
			$this->load->model('catalog/information');
			$this->load->model('design/page_builder');
			$this->load->model('localisation/language');

			$languages = $this->model_localisation_language->getLanguages();

			$data = [
				'sort_order'              => 0,
				'status'                  => 0,
				'listed'                  => 0,
				'information_store'       => [$store_id],
				'information_description' => [],
				'information_seo_url'     => [$store_id => []]
			];

			foreach ($languages as $language) {
				$data['information_description'][$language['language_id']] = ['title' => $name, 'description' => '', 'meta_title' => $name, 'meta_description' => '', 'meta_keyword' => ''];
				$data['information_seo_url'][$store_id][$language['language_id']] = $keyword;
			}

			$information_id = $this->model_catalog_information->addInformation($data);

			$document = Document::clean(['blocks' => (new Designs($this->texts($languages)))->page($design)], $this->model_design_page_builder->getBlocks());

			$this->model_design_page_builder->addPage('information', $information_id, 0, $document, true);

			$json['redirect'] = $this->url->link('design/page_builder.edit', 'user_token=' . $this->session->data['user_token'] . '&kind=information&target_id=' . $information_id, true);
		}

		$this->answer($json);
	}

	/**
	 * Product
	 *
	 * A new page for products, or the name, the store and the products of one that is there
	 *
	 * @return void
	 */
	public function product(): void {
		$this->load->language('design/page_builder');
		$this->load->model('design/page_builder');

		$json = [];

		if (!$this->user->hasPermission('modify', 'design/page_builder')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$template_id = (int)($this->request->post['template_id'] ?? 0);
		$template_info = $template_id ? $this->model_design_page_builder->getTemplate('product', $template_id) : [];

		if (!$this->feature->on('product_page') || ($template_id && !$template_info)) {
			$json['error']['warning'] = $this->language->get('error_page');
		}

		$name = trim((string)($this->request->post['name'] ?? ''));
		$store_id = (int)($this->request->post['store_id'] ?? -1);
		$use = (string)($this->request->post['use'] ?? '');

		if (!fc_validate_length($name, 1, 64)) {
			$json['error']['product_name'] = $this->language->get('error_name');
		}

		if ($store_id !== -1 && !in_array($store_id, array_column($this->stores(), 'store_id'), true)) {
			$json['error']['warning'] = $this->language->get('error_page');
		}

		$targets = ['all' => $use === 'all' ? [0] : [], 'category' => [], 'product' => []];

		if ($use === 'some') {
			foreach (['category', 'product'] as $scope) {
				// "1,2,3": PHP takes only so many fields of a form
				$ids = $this->request->post[$scope] ?? '';
				$ids = array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => is_scalar($id) ? (int)$id : 0, is_array($ids) ? $ids : explode(',', (string)$ids)))));

				if (count($ids) > self::TARGETS) {
					$json['error']['use'] = sprintf($this->language->get('error_use_many'), self::TARGETS, self::TARGETS);
				} else {
					// Only ones that are there
					$targets[$scope] = $ids ? array_column($this->found($scope, '', $ids, null, false), 'id') : [];

					sort($targets[$scope]);
				}
			}

			if (!$json && !$targets['category'] && !$targets['product']) {
				$json['error']['use'] = $this->language->get('error_use');
			}
		}

		[$sample_store_id, $sample] = $this->sample(['store_id' => $store_id, 'targets' => $targets], $this->stores());

		if (!$json && !$template_id && !$sample) {
			// There is nothing to show the page with
			$json['error']['warning'] = $this->language->get('error_product_none');
		}

		$data = ['name' => $name, 'store_id' => $store_id, 'targets' => $targets];

		// Which products visitors see it for is a thing of who may publish
		if (!$json && $template_id && !$this->model_design_page_builder->editTemplate($template_id, $data, $this->publisher())) {
			$json['error']['warning'] = $this->language->get('error_publish');
		}

		if (!$json) {
			if ($template_id) {
				$template_info = $this->model_design_page_builder->getTemplate('product', $template_id);

				$json['success'] = $this->language->get('text_product_saved');
				$json['used'] = $this->used($template_info);

				if (!empty($this->request->post['list'])) {
					$json['redirect'] = $this->url->link('design/page_builder', 'user_token=' . $this->session->data['user_token'], true);
				}
			} else {
				$this->load->model('localisation/language');

				$design = (string)($this->request->post['design'] ?? '');

				if (isset(Designs::PRODUCTS[$design])) {
					$document = Document::clean(['settings' => ['breadcrumb' => true], 'blocks' => (new Designs($this->texts($this->model_localisation_language->getLanguages())))->page($design)], $this->model_design_page_builder->getBlocks());
				} else {
					$document = $this->first('product', 0, $sample_store_id);
				}

				$template_id = $this->model_design_page_builder->addTemplate('product', $data, $document);

				$json['redirect'] = $this->url->link('design/page_builder.edit', 'user_token=' . $this->session->data['user_token'] . '&kind=product&target_id=' . $template_id, true);
			}
		}

		$this->answer($json);
	}

	/**
	 * Copy
	 *
	 * The same page for products once more, not used for any yet
	 *
	 * @return void
	 */
	public function copy(): void {
		$json = [];

		$page_info = $this->find($json);
		$template_info = $page_info && $page_info['kind'] === 'product' ? $this->model_design_page_builder->getTemplate('product', (int)$page_info['target_id']) : [];

		if (!$json && !$template_info) {
			$json['error'] = $this->language->get('error_page');
		}

		if (!$json) {
			$name = mb_substr(html_entity_decode($template_info['name'], ENT_QUOTES, 'UTF-8'), 0, 50, 'UTF-8');

			$template_id = $this->model_design_page_builder->addTemplate('product', ['name' => htmlspecialchars(sprintf($this->language->get('text_copy_of'), $name), ENT_COMPAT, 'UTF-8'), 'store_id' => $template_info['store_id'], 'targets' => []], Document::decode((string)$page_info['draft']) ?? Document::blank());

			$json['redirect'] = $this->url->link('design/page_builder.edit', 'user_token=' . $this->session->data['user_token'] . '&kind=product&target_id=' . $template_id, true);
		}

		$this->answer($json);
	}

	/**
	 * Delete
	 *
	 * A campaign page or a page for products with everything it has. Other pages are deleted where they were made.
	 *
	 * @return void
	 */
	public function delete(): void {
		$json = [];

		$page_info = $this->find($json);
		$product = $page_info && $page_info['kind'] === 'product';

		if ($page_info && !$page_info['landing'] && !$product) {
			$json['error'] = $this->language->get('error_page');
		}

		// Somebody chose it as the terms of the checkout or the like
		if ($page_info && !$product && $this->model_design_page_builder->isUsed((int)$page_info['target_id'])) {
			$json['error'] = $this->language->get('error_used');
		}

		// A page that visitors see, or will see from a date on, can only be taken away by who may publish
		if (!$json && ($page_info['status'] || $page_info['scheduled_id']) && !$this->publisher()) {
			$json['error'] = $this->language->get('error_publish');
		}

		if (!$json) {
			if ($product) {
				$this->model_design_page_builder->deleteTemplate('product', (int)$page_info['target_id']);
			} else {
				$this->load->model('catalog/information');

				$this->model_catalog_information->deleteInformation((int)$page_info['target_id']);
				$this->model_design_page_builder->deletePage((int)$page_info['page_id']);
			}

			$json['success'] = $this->language->get('text_deleted');
		}

		$this->answer($json);
	}
}
