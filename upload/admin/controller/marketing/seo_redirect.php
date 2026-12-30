<?php
namespace Fcommerce\Admin\Controller\Marketing;
/**
 * Class Seo Redirect
 *
 * Marketing > SEO > Redirects, and the pages visitors did not find
 *
 * @package Fcommerce\Admin\Controller\Marketing
 */
class SeoRedirect extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('marketing/seo_redirect');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_seo'), 'href' => $this->url->link('marketing/seo', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('marketing/seo_redirect', $token)]
		];

		$this->load->model('setting/store');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());

		$data['list'] = $this->getList();
		$data['missing'] = $this->getMissing();

		$data['save'] = $this->url->link('marketing/seo_redirect.save', $token);
		$data['import'] = $this->url->link('marketing/seo_redirect.import', $token, true);
		$data['list_url'] = $this->url->link('marketing/seo_redirect.list', $token, true);
		$data['missing_url'] = $this->url->link('marketing/seo_redirect.missing', $token, true);
		$data['delete'] = $this->url->link('marketing/seo_redirect.delete', $token);
		$data['clear'] = $this->url->link('marketing/seo_redirect.clear', $token, true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketing/seo_redirect', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('marketing/seo_redirect');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Missing
	 *
	 * @return void
	 */
	public function missing(): void {
		$this->load->language('marketing/seo_redirect');

		$this->response->setOutput($this->getMissing());
	}

	/**
	 * @return string
	 */
	private function getList(): string {
		$this->load->model('marketing/seo');

		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 20;
		$search = (string)($this->request->get['search'] ?? '');

		$filter = ['search' => html_entity_decode($search, ENT_QUOTES, 'UTF-8'), 'start' => ($page - 1) * $limit, 'limit' => $limit];

		$data['redirects'] = [];

		foreach ($this->model_marketing_seo->getRedirects($filter) as $result) {
			$result['source'] = htmlspecialchars($result['source'], ENT_QUOTES, 'UTF-8');
			$result['target'] = htmlspecialchars($result['target'], ENT_QUOTES, 'UTF-8');
			$result['date_last'] = $result['date_last'] ? date($this->language->get('datetime_format'), strtotime($result['date_last'])) : '';

			$data['redirects'][] = $result;
		}

		$total = $this->model_marketing_seo->getTotalRedirects($filter);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('marketing/seo_redirect.list', 'user_token=' . $this->session->data['user_token'] . '&search=' . urlencode($filter['search']) . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));

		return $this->load->view('marketing/seo_redirect_list', $data);
	}

	/**
	 * @return string
	 */
	private function getMissing(): string {
		$this->load->model('marketing/seo');

		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 20;

		$data['pages'] = [];

		foreach ($this->model_marketing_seo->getNotFound(($page - 1) * $limit, $limit) as $result) {
			$data['pages'][] = [
				'path'      => htmlspecialchars($result['path'], ENT_QUOTES, 'UTF-8'),
				'referer'   => htmlspecialchars($result['referer'], ENT_QUOTES, 'UTF-8'),
				'date_last' => date($this->language->get('datetime_format'), strtotime($result['date_last']))
			] + $result;
		}

		$total = $this->model_marketing_seo->getTotalNotFound();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('marketing/seo_redirect.missing', 'user_token=' . $this->session->data['user_token'] . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));

		return $this->load->view('marketing/seo_missing_list', $data);
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('marketing/seo_redirect');
		$this->load->model('marketing/seo');

		$json = [];
		$post = $this->request->post + ['seo_redirect_id' => 0, 'store_id' => 0, 'source' => '', 'target' => '', 'code' => 301, 'status' => 0];

		if (!$this->user->hasPermission('modify', 'marketing/seo_redirect')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		[$source, $target, $error] = $this->clean((string)$post['source'], (string)$post['target'], (int)$post['code']);

		if (!$json && $error) {
			$json['error'][$error] = $this->language->get('error_' . $error);
		}

		if (!$json && $post['status'] && $target !== '' && $this->model_marketing_seo->isCircle($source, $target, (int)$post['store_id'])) {
			$json['error']['target'] = $this->language->get('error_circle');
		}

		if (!$json) {
			$this->model_marketing_seo->setRedirect($source, $target, (int)$post['code'], (int)$post['store_id'], (bool)$post['status'], (int)$post['seo_redirect_id']);

			$json['success'] = $this->language->get('text_success');
		}

		$this->json($json);
	}

	/**
	 * @param string $source
	 * @param string $target
	 * @param int    $code
	 *
	 * @return array{0: string, 1: string, 2: string} source, target and the field that is wrong
	 */
	private function clean(string $source, string $target, int $code): array {
		$source = $this->model_marketing_seo->cleanSource($source);
		$target = trim(html_entity_decode($target, ENT_QUOTES, 'UTF-8'));

		if ($source === '') {
			return ['', '', 'source'];
		}

		if ($code == 410) {
			return [$source, '', ''];
		}

		if (!preg_match('~^https?://[^\s]+$~i', $target)) {
			$target = '/' . ltrim($target, '/');

			if (preg_match('/\s/', $target) || str_starts_with($target, '//')) {
				return [$source, '', 'target'];
			}
		}

		// Going round in circles
		if (!in_array($code, [301, 302]) || $target === $source || $target === HTTP_CATALOG . ltrim($source, '/')) {
			return [$source, '', 'target'];
		}

		return [$source, $target, ''];
	}

	/**
	 * Import
	 *
	 * A CSV file with the old and the new address on each line, and if needed the code
	 *
	 * @return void
	 */
	public function import(): void {
		$this->load->language('marketing/seo_redirect');
		$this->load->model('marketing/seo');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo_redirect')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (empty($this->request->files['file']['tmp_name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
			$json['error'] = $this->language->get('error_file');
		} else {
			$text = (string)file_get_contents($this->request->files['file']['tmp_name']);
			$text = str_starts_with($text, "\u{feff}") ? substr($text, 3) : $text;
			$first = (string)strtok($text, "\r\n");
			$separator = substr_count($first, ';') ? ';' : (substr_count($first, "\t") ? "\t" : ',');

			$file = fopen('php://temp', 'r+');
			fwrite($file, $text);
			rewind($file);

			$done = 0;
			$problems = [];

			for ($line = 1; ($row = fgetcsv($file, null, $separator, '"', '')) !== false; $line++) {
				if ($row === [null]) {
					continue;
				}

				// A first line with column names
				if ($line == 1 && !preg_match('~^(/|https?://)~i', trim((string)$row[0]))) {
					continue;
				}

				$code = (int)($row[2] ?? 301) ?: 301;

				[$source, $target, $error] = $this->clean((string)$row[0], (string)($row[1] ?? ''), $code);

				if (!$error && $target !== '' && $this->model_marketing_seo->isCircle($source, $target, (int)($this->request->get['store_id'] ?? 0))) {
					$error = 'circle';
				}

				if ($error) {
					$problems[] = sprintf($this->language->get('error_line'), $line, $this->language->get('error_' . $error));
				} else {
					$this->model_marketing_seo->setRedirect($source, $target, $code, (int)($this->request->get['store_id'] ?? 0));

					$done++;
				}
			}

			$json['success'] = sprintf($this->language->get('text_imported'), $done);
			$json['problems'] = array_slice($problems, 0, 20);
		}

		$this->json($json);
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('marketing/seo_redirect');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo_redirect')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('marketing/seo');

			foreach ((array)($this->request->post['selected'] ?? []) as $seo_redirect_id) {
				$this->model_marketing_seo->deleteRedirect((int)$seo_redirect_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->json($json);
	}

	/**
	 * Clear
	 *
	 * Empties the list of missing pages, or takes one off it
	 *
	 * @return void
	 */
	public function clear(): void {
		$this->load->language('marketing/seo_redirect');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/seo_redirect')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('marketing/seo');

			$this->model_marketing_seo->deleteNotFound((int)($this->request->post['seo_not_found_id'] ?? 0));

			$json['success'] = $this->language->get('text_success');
		}

		$this->json($json);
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
