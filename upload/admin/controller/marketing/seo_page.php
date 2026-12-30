<?php
namespace Fcommerce\Admin\Controller\Marketing;

use Fcommerce\System\Library\Markdown;
use Fcommerce\System\Library\Seo as Library;

/**
 * Class Seo Page
 *
 * Marketing > SEO > Pages: every title, description and address in one list
 *
 * @package Fcommerce\Admin\Controller\Marketing
 */
class SeoPage extends \Fcommerce\System\Engine\Controller {
	private const TYPES = ['product', 'category', 'manufacturer', 'information', 'article', 'topic', 'route'];
	private const COLUMNS = ['type', 'id', 'language', 'name', 'meta_title', 'meta_description', 'address', 'noindex', 'heading', 'image_alt', 'share_title', 'share_description', 'ai_text'];

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('marketing/seo_page');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_seo'), 'href' => $this->url->link('marketing/seo', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('marketing/seo_page', $token)]
		];

		$this->load->model('localisation/language');
		$this->load->model('setting/store');

		$data['languages'] = $this->model_localisation_language->getLanguages();
		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());

		$data += $this->filter();

		$data['types'] = [];

		foreach (self::TYPES as $type) {
			$data['types'][$type] = $this->language->get('text_type_' . $type);
		}

		$data['list'] = $this->getList();

		$data['list_url'] = $this->url->link('marketing/seo_page.list', $token, true);
		$data['save'] = $this->url->link('marketing/seo_page.save', $token);
		$data['markdown'] = $this->url->link('marketing/seo_page.markdown', $token, true);
		$data['markdown_preview'] = $this->url->link('marketing/seo_page.preview', $token, true);
		$data['markdown_save'] = $this->url->link('marketing/seo_page.saveMarkdown', $token, true);
		$data['markdown_on'] = (bool)$this->config->get('seo_markdown');
		$data['markdown_max'] = Library::TEXTS['ai_text'];
		$data['modes'] = [];

		foreach (Library::MODES as $mode) {
			$data['modes'][$mode] = $this->language->get('text_mode_' . $mode);
		}

		$data['fill'] = $this->url->link('marketing/seo_page.fill', $token, true);
		$data['overview'] = $this->url->link('marketing/seo_page.overview', $token, true);
		$data['variables'] = \Fcommerce\Admin\Model\Marketing\Seo::VARIABLES;
		$data['variable_names'] = [];

		foreach ($data['variables']['product'] as $variable) {
			$data['variable_names'][$variable] = $this->language->get('text_variable_' . $variable);
		}

		$data['generate'] = $this->url->link('marketing/seo_page.generate', $token, true);
		$data['export'] = $this->url->link('marketing/seo_page.export', $token, true);
		$data['import'] = $this->url->link('marketing/seo_page.import', $token, true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketing/seo_page', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('marketing/seo_page');

		$this->response->setOutput($this->getList());
	}

	/**
	 * @return array<string, mixed>
	 */
	private function filter(): array {
		$type = (string)($this->request->get['type'] ?? 'product');

		return [
			'type'        => in_array($type, self::TYPES) ? $type : 'product',
			'language_id' => (int)($this->request->get['language_id'] ?? 0) ?: (int)$this->config->get('config_language_id'),
			'store_id'    => (int)($this->request->get['store_id'] ?? 0),
			'search'      => (string)($this->request->get['search'] ?? ''),
			'issue'       => (string)($this->request->get['issue'] ?? '')
		];
	}

	/**
	 * @return string
	 */
	private function getList(): string {
		$filter = $this->filter();
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 20;

		$this->load->model('marketing/seo');

		$data = $filter;
		$data['pages'] = [];

		foreach ($this->model_marketing_seo->getPages($filter + ['start' => ($page - 1) * $limit, 'limit' => $limit]) as $result) {
			$result['name'] = $filter['type'] == 'route' ? $this->language->get('text_route_' . str_replace('/', '_', $result['name'])) : $result['name'];
			$result['title_length'] = mb_strlen(html_entity_decode((string)$result['meta_title'], ENT_QUOTES, 'UTF-8'), 'UTF-8');
			$result['description_length'] = mb_strlen(html_entity_decode((string)$result['meta_description'], ENT_QUOTES, 'UTF-8'), 'UTF-8');
			// Decoded, because the page's script puts them in the form
			$result['texts'] = array_map(static fn (string $text): string => html_entity_decode($text, ENT_QUOTES, 'UTF-8'), array_intersect_key($result, Library::TEXTS));
			$result['view'] = $this->model_marketing_seo->getLink($filter['type'], (string)$result['id'], $filter['language_id'], $filter['store_id']);
			$result['problems'] = array_map(fn (string $issue): string => (string)$this->language->get('text_issue_' . $issue), $result['issues']);

			$data['pages'][] = $result;
		}

		$data['issues'] = [];

		foreach ($this->model_marketing_seo->getIssues(['issue' => ''] + $filter) as $issue => $total) {
			if ($total) {
				$data['issues'][$issue] = ['name' => $this->language->get('text_issue_' . $issue), 'total' => $total];
			}
		}

		$total = $this->model_marketing_seo->getTotalPages($filter);
		$url = '&type=' . $filter['type'] . '&language_id=' . $filter['language_id'] . '&store_id=' . $filter['store_id'] . '&search=' . urlencode(html_entity_decode($filter['search'], ENT_QUOTES, 'UTF-8')) . '&issue=' . urlencode($filter['issue']);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('marketing/seo_page.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));
		$data['title_max'] = \Fcommerce\Admin\Model\Marketing\Seo::TITLE_MAX;
		$data['description_max'] = \Fcommerce\Admin\Model\Marketing\Seo::DESCRIPTION_MAX;

		return $this->load->view('marketing/seo_page_list', $data);
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');

		$json = [];
		$post = $this->request->post + ['type' => '', 'id' => '', 'language_id' => 0, 'store_id' => 0, 'meta_title' => '', 'meta_description' => '', 'keyword' => '', 'noindex' => 0] + array_fill_keys(array_keys(Library::TEXTS), '');

		if (!$this->user->hasPermission('modify', 'marketing/seo_page')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$error = $this->check((string)$post['type'], (string)$post['id'], (string)$post['keyword'], (int)$post['store_id']);

			if ($error) {
				$json['error']['keyword'] = $error;
			}
		}

		if (!$json) {
			if ($this->model_marketing_seo->editPage((string)$post['type'], (string)$post['id'], (int)$post['language_id'], ['meta_title' => $post['meta_title'], 'meta_description' => $post['meta_description'], 'keyword' => $post['keyword'], 'noindex' => (int)$post['noindex']] + array_intersect_key($post, Library::TEXTS), (int)$post['store_id'])) {
				$json['success'] = $this->language->get('text_success');

				$this->model_marketing_seo->submit([$this->model_marketing_seo->getLink((string)$post['type'], (string)$post['id'], (int)$post['language_id'], (int)$post['store_id'])]);
			} else {
				$json['error']['warning'] = $this->language->get('error_page');
			}
		}

		$this->json($json);
	}

	/**
	 * @param string $type
	 * @param string $id
	 * @param string $keyword
	 * @param int    $store_id
	 *
	 * @return string what is wrong with the address, or an empty text
	 */
	private function check(string $type, string $id, string $keyword, int $store_id): string {
		if ($keyword === '' || ($type == 'route' && $id == 'common/home')) {
			return '';
		}

		foreach (explode('/', $keyword) as $part) {
			if (!fc_validate_length($part, 1, 100) || !fc_validate_path($part)) {
				return (string)$this->language->get('error_keyword');
			}
		}

		$key = $type == 'route' ? 'route' : (Library::PAGES[$type]['key'] ?? '');
		$value = $type == 'category' ? $this->model_marketing_seo->getPath((int)$id) : $id;

		return $this->model_marketing_seo->isUsed($keyword, $key, $value, $store_id) ? (string)$this->language->get('error_used') : '';
	}

	/**
	 * Markdown
	 *
	 * What the editor of a page's .md version starts with
	 *
	 * @return void
	 */
	public function markdown(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');

		$page = $this->page($this->request->get);

		if (!$page) {
			$this->json(['error' => $this->language->get('error_page')]);

			return;
		}

		$saved = $this->model_marketing_seo->getMarkdown($page['type'], $page['id'], $page['language_id'], $page['store_id']);
		$parts = $this->render($page);

		$this->json([
			'mode'    => $saved['mode'],
			'text'    => html_entity_decode($saved['text'], ENT_QUOTES, 'UTF-8'),
			// The page's own text is another one than when this was written
			'changed' => $saved['source'] !== '' && $parts && $saved['source'] !== $parts['source'],
			'page'    => $parts,
			'view'    => Markdown::link(html_entity_decode($this->model_marketing_seo->getLink($page['type'], $page['id'], $page['language_id'], $page['store_id']), ENT_QUOTES, 'UTF-8'), $page['url'])
		]);
	}

	/**
	 * Preview
	 *
	 * The .md version with a text that is not saved
	 *
	 * @return void
	 */
	public function preview(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');

		$post = $this->request->post + ['mode' => '', 'text' => ''];
		$page = $this->page($post);

		if (!$page) {
			$this->json(['error' => $this->language->get('error_page')]);

			return;
		}

		// A store without its own text shows the one of the main store
		$draft = $post['mode'] == 'inherit' ? $this->model_marketing_seo->getMarkdown($page['type'], $page['id'], $page['language_id']) : ['mode' => (string)$post['mode'], 'text' => (string)$post['text']];

		$this->json(['page' => $this->render($page, ['ai_text' => in_array($draft['mode'], ['replace', 'append']) ? $draft['text'] : '', 'ai_mode' => $draft['mode']])]);
	}

	/**
	 * Save Markdown
	 *
	 * @return void
	 */
	public function saveMarkdown(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');

		$json = [];
		$post = $this->request->post + ['mode' => '', 'text' => ''];
		$page = $this->page($post);

		if (!$this->user->hasPermission('modify', 'marketing/seo_page')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$page) {
			$json['error'] = $this->language->get('error_page');
		} elseif (!in_array($post['mode'], $page['store_id'] ? array_merge(['inherit'], Library::MODES) : Library::MODES)) {
			$json['error'] = $this->language->get('error_mode');
		} elseif (in_array($post['mode'], ['replace', 'append']) && trim((string)$post['text']) === '') {
			$json['error'] = $this->language->get('error_text');
		} elseif (mb_strlen(html_entity_decode((string)$post['text'], ENT_QUOTES, 'UTF-8'), 'UTF-8') > Library::TEXTS['ai_text']) {
			$json['error'] = $this->language->get('error_text_long');
		}

		if (!$json) {
			$this->model_marketing_seo->setMarkdown($page['type'], $page['id'], $page['language_id'], $page['store_id'], (string)$post['mode'], (string)$post['text'], (string)($this->render($page)['source'] ?? ''));

			$json['success'] = $this->language->get('text_markdown_saved');
		}

		$this->json($json);
	}

	/**
	 * @param array<string, mixed> $data type, id, language_id and store_id
	 *
	 * @return array{}|array{type: string, id: string, language_id: int, store_id: int, language: string, url: string} empty when there is no such page
	 */
	private function page(array $data): array {
		$this->load->model('localisation/language');
		$this->load->model('setting/store');

		$type = (string)($data['type'] ?? '');
		$id = (string)($data['id'] ?? '');
		$store_id = (int)($data['store_id'] ?? 0);

		$languages = array_column($this->model_localisation_language->getLanguages(), 'code', 'language_id');
		$language_id = (int)($data['language_id'] ?? 0);
		$store_info = $store_id ? $this->model_setting_store->getStore($store_id) : ['url' => HTTP_CATALOG];

		if (!isset($languages[$language_id]) || !$store_info || !$this->model_marketing_seo->isPage($type, $id)) {
			return [];
		}

		return ['type' => $type, 'id' => $id, 'language_id' => $language_id, 'store_id' => $store_id, 'language' => (string)$languages[$language_id], 'url' => (string)$store_info['url']];
	}

	/**
	 * The .md version of a page, written by the shop itself
	 *
	 * @param array<string, mixed>       $page  from page()
	 * @param array<string, string>|null $draft
	 *
	 * @return array<string, string> its parts, or empty when the shop does not show the page
	 */
	private function render(array $page, ?array $draft = null): array {
		$routes = ['product' => 'product/product', 'category' => 'product/category', 'manufacturer' => 'product/manufacturer.info', 'information' => 'information/information', 'article' => 'cms/blog.info', 'topic' => 'cms/blog'];

		$timezone = date_default_timezone_get();

		$store = $this->model_setting_store->createStoreInstance($page['store_id'], $page['language']);

		try {
			// Links as the shop writes them. Not a visit, so no redirect takes part
			$store->request->server['REQUEST_METHOD'] = 'POST';
			$store->load->controller('startup/seo_url');

			if ($page['type'] != 'route') {
				$store->request->get[Library::PAGES[$page['type']]['key']] = $page['type'] == 'category' ? $this->model_marketing_seo->getPath((int)$page['id']) : $page['id'];
			}

			$parts = $store->load->controller('seo/markdown._render', $routes[$page['type']] ?? $page['id'], $draft);
		} finally {
			// Clean up, so we are not creating infinite sessions
			$store->session->destroy();

			date_default_timezone_set($timezone);
		}

		if (!is_array($parts) || !$parts) {
			return [];
		}

		// Moving the shop to another address is no change of the text
		$parts['source'] = md5(str_replace((string)$store->config->get('config_url'), '/', $parts['automatic']));

		return $parts;
	}

	/**
	 * Fill
	 *
	 * Writes the titles and descriptions that are empty from a pattern, or only shows what it would write
	 *
	 * @return void
	 */
	public function fill(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$json = [];
		$post = $this->request->post + ['type' => '', 'language_id' => 0, 'store_id' => 0, 'title' => '', 'description' => '', 'save' => 0, 'after' => 0];

		$type = (string)$post['type'];
		$save = (bool)$post['save'];

		if ($save && !$this->user->hasPermission('modify', 'marketing/seo_page')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!isset(\Fcommerce\Admin\Model\Marketing\Seo::VARIABLES[$type]) || !in_array((int)$post['language_id'], array_map('intval', array_column($this->model_localisation_language->getLanguages(), 'language_id')))) {
			$json['error'] = $this->language->get('error_kind');
		} else {
			foreach (['title', 'description'] as $field) {
				$post[$field] = html_entity_decode((string)$post[$field], ENT_QUOTES, 'UTF-8');

				// Anything in braces that is not one of the words, or not "|" and how many letters, would stay in the title as it is
				$rest = (string)preg_replace('/\{(' . implode('|', \Fcommerce\Admin\Model\Marketing\Seo::VARIABLES[$type]) . ')(\|\d{1,3})?\}/', '', $post[$field]);

				if (preg_match('/\{[^{}]*\}?|\}/', $rest, $match)) {
					$json['error'] = sprintf($this->language->get('error_variable'), $match[0]);
				}
			}
		}

		if (!$json) {
			$json = ['rows' => [], 'titles' => 0, 'descriptions' => 0, 'next' => 0];

			$after = (int)$post['after'];

			// The preview goes on until it has some examples: the first pages may have nothing to put in the pattern
			do {
				$pages = $this->model_marketing_seo->getEmptyPages($type, (int)$post['language_id'], (int)$post['store_id'], $after, 200, trim($post['title']) !== '', trim($post['description']) !== '');

				foreach ($pages as $page) {
					$row = array_filter([
						'meta_title'       => $page['no_title'] ? mb_substr(Library::pattern($post['title'], $page['values']), 0, 200, 'UTF-8') : '',
						'meta_description' => $page['no_description'] ? Library::plain(htmlspecialchars(Library::pattern($post['description'], $page['values']), ENT_QUOTES, 'UTF-8'), \Fcommerce\Admin\Model\Marketing\Seo::DESCRIPTION_MAX) : ''
					], 'strlen');

					if (!$row) {
						continue;
					}

					if ($save) {
						$done = $this->model_marketing_seo->fillPage($type, (int)$page['id'], (int)$post['language_id'], array_map(static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), $row));
					} else {
						$done = array_keys($row);

						$json['rows'][] = ['name' => $page['values']['name'], 'long' => mb_strlen($row['meta_title'] ?? '', 'UTF-8') > \Fcommerce\Admin\Model\Marketing\Seo::TITLE_MAX] + $row;
					}

					$json['titles'] += (int)in_array('meta_title', $done);
					$json['descriptions'] += (int)in_array('meta_description', $done);

					if (count($json['rows']) == 8) {
						break;
					}
				}

				$after = count($pages) == 200 ? (int)end($pages)['id'] : 0;
			} while (!$save && $after && count($json['rows']) < 8);

			if ($save) {
				$json['next'] = $after;

				$this->cache->delete($type);
			}

			if (!$save) {
				$issues = $this->model_marketing_seo->getIssues(['type' => $type, 'language_id' => (int)$post['language_id'], 'store_id' => (int)$post['store_id']]);

				$json['total'] = sprintf($this->language->get('text_fill_total'), $issues['no_title'], $issues['no_description']);
			}
		}

		$this->json($json);
	}

	/**
	 * Overview
	 *
	 * How many pages of each kind and language have each problem
	 *
	 * @return void
	 */
	public function overview(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$data['issues'] = [];

		foreach (\Fcommerce\Admin\Model\Marketing\Seo::ISSUES as $issue) {
			$data['issues'][$issue] = $this->language->get('text_issue_' . $issue);
		}

		$data['languages'] = array_values($this->model_localisation_language->getLanguages());
		$data['types'] = [];

		foreach (self::TYPES as $type) {
			$rows = [];

			foreach ($data['languages'] as $language) {
				$filter = ['type' => $type, 'language_id' => (int)$language['language_id'], 'store_id' => $store_id];

				$rows[] = ['language_id' => $language['language_id'], 'name' => $language['name'], 'total' => $this->model_marketing_seo->getTotalPages($filter), 'issues' => $this->model_marketing_seo->getIssues($filter)];
			}

			$data['types'][$type] = ['name' => $this->language->get('text_type_' . $type), 'rows' => $rows];
		}

		$this->response->setOutput($this->load->view('marketing/seo_overview', $data));
	}

	/**
	 * Generate
	 *
	 * @return void
	 */
	public function generate(): void {
		$this->load->language('marketing/seo_page');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo_page')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('marketing/seo');

			$total = 0;

			foreach (array_keys(Library::PAGES) as $type) {
				$total += $this->model_marketing_seo->addKeywords($type);
			}

			$json['success'] = sprintf($this->language->get('text_generated'), $total);
		}

		$this->json($json);
	}

	/**
	 * Export
	 *
	 * @return void
	 */
	public function export(): void {
		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$filter = $this->filter();

		$file = fopen('php://temp', 'r+');

		// Excel reads the text as UTF-8 only with this mark
		fwrite($file, "\u{feff}");
		fputcsv($file, self::COLUMNS, ',', '"', '');

		foreach (!empty($this->request->get['all']) ? self::TYPES : [$filter['type']] as $type) {
			foreach ($this->model_localisation_language->getLanguages() as $language) {
				foreach ($this->model_marketing_seo->getPages(['type' => $type, 'language_id' => (int)$language['language_id'], 'store_id' => $filter['store_id']]) as $result) {
					$row = [$type, $result['id'], $language['code'], $result['name'], $result['meta_title'], $result['meta_description'], $result['keyword'], (int)$result['noindex'], ...array_values(array_intersect_key($result, Library::TEXTS))];

					fputcsv($file, array_map(static function ($value): string {
						$value = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');

						// Never a formula
						return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
					}, $row), ',', '"', '');
				}
			}
		}

		rewind($file);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="seo-' . date('Y-m-d') . '.csv"');
		$this->response->setOutput((string)stream_get_contents($file));
	}

	/**
	 * Import
	 *
	 * @return void
	 */
	public function import(): void {
		$this->load->language('marketing/seo_page');
		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo_page')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (empty($this->request->files['file']['tmp_name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
			$json['error'] = $this->language->get('error_file');
		} else {
			$text = (string)file_get_contents($this->request->files['file']['tmp_name']);
			$text = str_starts_with($text, "\u{feff}") ? substr($text, 3) : $text;
			$first = strtok($text, "\r\n");
			$separator = substr_count((string)$first, ';') > substr_count((string)$first, ',') ? ';' : ',';

			$file = fopen('php://temp', 'r+');
			fwrite($file, $text);
			rewind($file);

			$columns = array_map(static fn ($name): string => strtolower(trim((string)$name)), (array)fgetcsv($file, null, $separator, '"', ''));

			if (!mb_check_encoding($text, 'UTF-8') || array_diff(['type', 'id', 'language'], $columns)) {
				$json['error'] = $this->language->get('error_columns');
			} else {
				$languages = array_column($this->model_localisation_language->getLanguages(), 'language_id', 'code');
				$store_id = (int)($this->request->get['store_id'] ?? 0);

				$done = 0;
				$problems = [];

				for ($line = 2; ($row = fgetcsv($file, null, $separator, '"', '')) !== false; $line++) {
					if ($row === [null]) {
						continue;
					}

					$row = array_combine($columns, array_pad(array_slice($row, 0, count($columns)), count($columns), ''));
					$row = array_map(static fn ($value): string => htmlspecialchars((string)preg_replace("/^'(?=[=+\-@\t\r])/", '', trim((string)$value)), ENT_QUOTES, 'UTF-8'), $row);

					if (!isset($languages[$row['language']])) {
						$problems[] = sprintf($this->language->get('error_line_language'), $line, $row['language']);

						continue;
					}

					$values = array_intersect_key($row, ['meta_title' => 1, 'meta_description' => 1, 'noindex' => 1] + Library::TEXTS);

					if (isset($row['address']) && $row['address'] !== '') {
						$error = $this->check($row['type'], $row['id'], $row['address'], $store_id);

						if ($error) {
							$problems[] = sprintf($this->language->get('error_line'), $line, $error);
						} else {
							$values['keyword'] = $row['address'];
						}
					}

					if ($this->model_marketing_seo->editPage($row['type'], $row['id'], (int)$languages[$row['language']], $values, $store_id)) {
						$done++;
					} else {
						$problems[] = sprintf($this->language->get('error_line'), $line, $this->language->get('error_page'));
					}
				}

				$json['success'] = sprintf($this->language->get('text_imported'), $done);
				$json['problems'] = array_slice($problems, 0, 20);
			}
		}

		$this->json($json);
	}

	/**
	 * Fields
	 *
	 * The heading, picture description, sharing texts and text for assistants, inside the form of a product, a category and
	 * so on. event/seo saves them with the page.
	 *
	 * @param string $type
	 * @param int    $id
	 *
	 * @return string
	 */
	public function fields(string $type = '', int $id = 0): string {
		if (!isset(Library::PAGES[$type])) {
			return '';
		}

		$this->load->language('marketing/seo_page', 'seo');
		$this->load->model('marketing/seo');
		$this->load->model('localisation/language');

		$data = $this->language->all('seo');
		$data['languages'] = $this->model_localisation_language->getLanguages();
		$data['texts'] = [];

		foreach ($data['languages'] as $language) {
			$data['texts'][$language['language_id']] = $id ? $this->model_marketing_seo->getTexts($type, [$id], (int)$language['language_id'])[$id] : [];
		}

		return $this->load->view('marketing/seo_fields', $data);
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return void
	 */
	private function json(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
