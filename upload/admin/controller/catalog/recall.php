<?php
namespace Fcommerce\Admin\Controller\Catalog;

use Fcommerce\System\Library\Recall as Library;
use Fcommerce\System\Library\SettingForm;

/**
 * Class Recall
 *
 * Catalog > Recalls: call products back, or warn about them, and tell everybody who bought them
 *
 * @package Fcommerce\Admin\Controller\Catalog
 */
class Recall extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('catalog/recall');

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['add'] = $this->url->link('catalog/recall.form', $token);
		$data['delete'] = $this->url->link('catalog/recall.delete', $token);
		$data['list'] = $this->getList();

		$this->page('catalog/recall', $data);
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('catalog/recall');

		$this->response->setOutput($this->getList());
	}

	/**
	 * @return string
	 */
	private function getList(): string {
		$this->load->model('catalog/recall');

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['recalls'] = [];

		foreach ($this->model_catalog_recall->getRecalls() as $recall) {
			$data['recalls'][] = [
				'type_text'  => $this->language->get('text_type_' . $recall['type']),
				'date_added' => date($this->language->get('date_format_short'), strtotime($recall['date_added'])),
				'edit'       => $this->url->link('catalog/recall.form', $token . '&recall_id=' . $recall['recall_id'])
			] + $recall;
		}

		$data['action'] = $this->url->link('catalog/recall.list', $token);

		return $this->load->view('catalog/recall_list', $data);
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('catalog/recall');
		$this->load->model('catalog/recall');
		$this->load->model('tool/image');

		$token = 'user_token=' . $this->session->data['user_token'];
		$recall_id = (int)($this->request->get['recall_id'] ?? 0);

		$values = $this->model_catalog_recall->getRecall($recall_id);

		if (!$values) {
			$recall_id = 0;
		}

		$new = [
			'email'     => $this->config->get('config_email'),
			'telephone' => $this->config->get('config_telephone'),
			'product'   => array_filter([(int)($this->request->get['product_id'] ?? 0)])
		];

		$values = $values ?: $new;

		$data['setting_placeholder'] = $this->model_tool_image->resize('no_image.webp', 300, 300);
		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs($values), $values, '');

		foreach ($data['setting_tabs'] as &$tab) {
			foreach ($tab['fields'] as &$field) {
				if ($field['type'] == 'image') {
					$field['thumb'] = $field['value'] && is_file(DIR_IMAGE . html_entity_decode($field['value'], ENT_QUOTES, 'UTF-8')) ? $this->model_tool_image->resize($field['value'], 300, 300) : $data['setting_placeholder'];
				}
			}
		}
		unset($tab, $field);

		$data['recall_id'] = $recall_id;
		$data['text_form'] = $this->language->get($recall_id ? 'text_edit' : 'text_add');
		$data['buyers'] = $recall_id ? $this->getBuyers($recall_id) : '';
		$data['view'] = $recall_id && $values['status'] ? HTTP_CATALOG . 'index.php?route=information/recall.info&recall_id=' . $recall_id : '';

		$data['save'] = $this->url->link('catalog/recall.save', $token);
		$data['back'] = $this->url->link('catalog/recall', $token);

		$this->page('catalog/recall_form', $data);
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('catalog/recall');

		$json = [];

		if (!$this->user->hasPermission('modify', 'catalog/recall')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs([]), $this->request->post);

		// One language has the whole notice. It is there for customers with a language that has not.
		$fields = ['name', 'hazard', 'action'];
		$whole = array_filter(array_keys((array)$values['name']), static fn (int|string $language_id): bool => !array_filter($fields, static fn (string $field): bool => trim((string)($values[$field][$language_id] ?? '')) === ''));

		if (!$whole) {
			$empty = array_filter($fields, static fn (string $field): bool => !array_filter((array)$values[$field], static fn (mixed $text): bool => trim((string)$text) !== ''));

			foreach ($empty ?: $fields as $field) {
				$json['error'][$field] = $this->language->get('error_' . $field);
			}
		}

		if (!$values['product']) {
			$json['error']['product'] = $this->language->get('error_product');
		}

		if ($values['type'] == 'recall' && !$values['remedies']) {
			$json['error']['remedies'] = $this->language->get('error_remedies');
		}

		if ($values['date_from'] && $values['date_to'] && $values['date_to'] < $values['date_from']) {
			$json['error']['date_to'] = $this->language->get('error_date');
		}

		if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
			$json['error']['email'] = $this->language->get('error_email');
		}

		if ($values['url'] !== '' && !preg_match('~^https?://[^\s"\'<>]+$~i', $values['url'])) {
			$json['error']['url'] = $this->language->get('error_url');
		}

		if ($values['email'] === '' && $values['telephone'] === '' && $values['url'] === '') {
			$json['error']['email'] = $this->language->get('error_contact');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('catalog/recall');

			$before = (int)($this->request->post['recall_id'] ?? 0);
			$status = (int)($this->model_catalog_recall->getRecall($before)['status'] ?? 0);

			$json['recall_id'] = $this->model_catalog_recall->setRecall($before, $values);
			$json['success'] = $this->language->get('text_success');

			// The buyers are on the page of the saved recall, and can be told while it is on
			if ($json['recall_id'] != $before || $status != $values['status']) {
				$json['redirect'] = $this->url->link('catalog/recall.form', 'user_token=' . $this->session->data['user_token'] . '&recall_id=' . $json['recall_id'], true);
			}
		}

		$this->json($json);
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('catalog/recall');

		$json = [];

		if (!$this->user->hasPermission('modify', 'catalog/recall')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('catalog/recall');

			$this->model_catalog_recall->deleteRecalls(array_map('intval', (array)($this->request->post['selected'] ?? [])));

			$json['success'] = $this->language->get('text_success');
		}

		$this->json($json);
	}

	/**
	 * Buyers
	 *
	 * @return void
	 */
	public function buyers(): void {
		$this->load->language('catalog/recall');

		$this->response->setOutput($this->getBuyers((int)($this->request->get['recall_id'] ?? 0)));
	}

	/**
	 * @param int $recall_id
	 *
	 * @return string
	 */
	private function getBuyers(int $recall_id): string {
		$token = 'user_token=' . $this->session->data['user_token'] . '&recall_id=' . $recall_id;

		$library = new Library($this->registry);

		$recall = $library->get($recall_id, (int)$this->config->get('config_language_id'));

		$limit = max(1, (int)$this->config->get('config_pagination_admin'));
		$total = $library->total($recall_id);
		$page = min(max(1, (int)($this->request->get['page'] ?? 1)), max(1, (int)ceil($total / $limit)));

		foreach (['told', 'waiting', 'failed'] as $state) {
			$data[$state] = $library->total($recall_id, $state);
		}

		$data['total'] = $total;
		$data['status'] = (bool)($recall['status'] ?? false);
		$data['modify'] = $this->user->hasPermission('modify', 'catalog/recall');
		$data['customers'] = [];

		$format = $this->language->get('datetime_format');

		foreach ($library->customers($recall_id, '', ($page - 1) * $limit, $limit) as $customer) {
			$data['customers'][] = ['state_text' => $customer['state'] == 'told' ? sprintf($this->language->get('text_state_told'), date($format, strtotime($customer['date_mailed']))) : $this->language->get('text_state_' . $customer['state'])] + $customer;
		}

		$data['send'] = $this->url->link('catalog/recall.send', $token, true);
		$data['action'] = $this->url->link('catalog/recall.buyers', $token, true);
		$data['export'] = $this->url->link('catalog/recall.export', $token);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('catalog/recall.buyers', $token . '&page={page}')
		]);

		return $this->load->view('catalog/recall_buyers', $data);
	}

	/**
	 * Send
	 *
	 * Finds the buyers with the first call, and sends the next emails with each one
	 *
	 * @return void
	 */
	public function send(): void {
		$this->load->language('catalog/recall');

		$json = [];

		$recall_id = (int)($this->request->get['recall_id'] ?? 0);

		$library = new Library($this->registry);

		$recall = $library->get($recall_id, 0);

		if (!$this->user->hasPermission('modify', 'catalog/recall')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$recall || !$recall['status']) {
			$json['error'] = $this->language->get('error_status');
		} elseif (!$this->config->get('config_mail_engine')) {
			$json['error'] = $this->language->get('error_mail');
		}

		if (!$json) {
			if (!empty($this->request->post['start'])) {
				$library->collect($recall_id);
				$library->retry($recall_id);
			}

			$library->send($recall_id);

			$total = $library->total($recall_id);
			$told = $library->total($recall_id, 'told');

			$json['left'] = $library->total($recall_id, 'waiting');
			$json['text'] = $total ? sprintf($this->language->get('text_progress'), $told, $total) : $this->language->get('text_nobody');
		}

		$this->json($json);
	}

	/**
	 * Export
	 *
	 * The list of who was told, as proof for an authority
	 *
	 * @return void
	 */
	public function export(): void {
		$this->load->language('catalog/recall');

		// Names and addresses of customers: only for who writes to them
		if (!$this->user->hasPermission('modify', 'catalog/recall')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$recall_id = (int)($this->request->get['recall_id'] ?? 0);

		$library = new Library($this->registry);

		$file = fopen('php://temp', 'r+');

		// A spreadsheet runs a cell that starts like a formula
		$safe = static fn (string $value): string => preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;

		fputcsv($file, array_map(fn (string $column): string => $this->language->get('column_' . $column), ['customer', 'email', 'orders', 'state']), ',', '"', '');

		for ($start = 0; $rows = $library->customers($recall_id, '', $start, 1000); $start += 1000) {
			foreach ($rows as $row) {
				fputcsv($file, array_map(static fn (string $value): string => $safe(html_entity_decode($value, ENT_QUOTES, 'UTF-8')), [$row['name'], $row['email'], $row['orders'], $row['date_mailed'] ?: $this->language->get('text_state_' . $row['state'])]), ',', '"', '');
			}
		}

		rewind($file);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="recall-' . $recall_id . '.csv"');
		$this->response->setOutput("\xEF\xBB\xBF" . stream_get_contents($file));
	}

	/**
	 * @param array<string, mixed> $values the recall, for the names of its products
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(array $values): array {
		$this->load->model('catalog/product');
		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		$products = [];

		foreach ($values['product'] ?? [] as $product_id) {
			$product_info = $this->model_catalog_product->getProduct((int)$product_id);

			$products[$product_id] = $product_info ? $product_info['name'] : sprintf($this->language->get('text_gone'), $product_id);
		}

		return [
			'product' => [
				'type'      => ['type' => 'select', 'options' => ['recall' => $this->language->get('text_type_recall'), 'warning' => $this->language->get('text_type_warning')]],
				'product'   => ['type' => 'products', 'required' => true, 'options' => $products],
				'batch'     => ['type' => 'text'],
				'date_from' => ['type' => 'date'],
				'date_to'   => ['type' => 'date'],
				'stop_sale' => ['type' => 'switch', 'default' => 1],
				'status'    => ['type' => 'switch', 'default' => 0]
			],
			'notice' => [
				'name'     => ['type' => 'languages', 'required' => true, 'languages' => $languages],
				'image'    => ['type' => 'image'],
				'hazard'   => ['type' => 'languages', 'required' => true, 'rows' => 4, 'languages' => $languages],
				'action'   => ['type' => 'languages', 'required' => true, 'rows' => 4, 'languages' => $languages],
				'remedies' => ['type' => 'checkboxes', 'options' => array_combine(Library::REMEDIES, array_map(fn (string $remedy): string => $this->language->get('text_remedy_' . $remedy), Library::REMEDIES))],
				'remedy'   => ['type' => 'languages', 'rows' => 3, 'languages' => $languages]
			],
			'contact' => [
				'telephone' => ['type' => 'text'],
				'email'     => ['type' => 'text'],
				'url'       => ['type' => 'text', 'placeholder' => 'https://']
			]
		];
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

	/**
	 * @param string               $view
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(string $view, array $data): void {
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('catalog/recall', $token)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($view, $data));
	}
}
