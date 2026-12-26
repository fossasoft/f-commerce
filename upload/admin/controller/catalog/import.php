<?php
namespace Fcommerce\Admin\Controller\Catalog;

use Fcommerce\System\Library\Import\Charset;
use Fcommerce\System\Library\Import\Fields;
use Fcommerce\System\Library\Import\Reader;
use Fcommerce\System\Library\Import\Schedule;
use Fcommerce\System\Library\Import\Show;
use Fcommerce\System\Library\Import\Writer;
use Fcommerce\System\Library\ProductExport;
use Fcommerce\System\Library\ProductImport;
use Fcommerce\System\Library\ProductNames;
use Fcommerce\System\Library\Spreadsheet;

/**
 * Class Import
 *
 * Catalog > Import: products from an Excel or CSV file, in steps: columns, rules, preview, result
 *
 * @package Fcommerce\Admin\Controller\Catalog
 */
class Import extends \Fcommerce\System\Engine\Controller {
	/**
	 * Rows on a page of the preview
	 */
	private const LIMIT = 25;

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('catalog/import');

		$import = new ProductImport($this->registry);

		$data['modify'] = $this->can();
		$data['kinds'] = '.' . implode(',.', $import->kinds());
		$data['text_start_help'] = sprintf($this->language->get('text_start_help'), ProductImport::DAYS);
		$data['text_kinds'] = sprintf($this->language->get('text_kinds'), Reader::BYTES / 1048576, number_format(Reader::ROWS, 0, '', $this->language->get('thousand_point')));

		foreach (['delete', 'forget', 'example', 'export', 'auto', 'autoDelete'] as $name) {
			$data[$name] = $this->link($name);
		}

		$data['script'] = $this->encode([
			'start'  => $this->link('start', '', true),
			'fetch'  => $this->link('autoFetch', '', true),
			'upload' => $this->link('upload', '', true),
			'piece'  => $this->piece(),
			'most'   => Reader::BYTES,
			'texts'  => $this->texts(['uploading' => 'text_uploading', 'send' => 'error_send', 'large' => 'error_large', 'empty' => 'error_empty', 'fetching' => 'auto_fetching'])
		]);

		$data['running'] = $this->running($import->running());
		$data['profiles'] = $import->profiles();
		$data += $this->automatic();

		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = max(1, (int)$this->config->get('config_pagination_admin'));
		$total = $import->count();

		$data['imports'] = [];

		foreach ($import->list(($page - 1) * $limit, $limit) as $batch) {
			$totals = $batch['state'] == 'previewed' || $import->hasSaved($batch) ? $import->totals($batch['product_batch_id']) : [];

			$data['imports'][] = [
				'id'       => $batch['product_batch_id'],
				'name'     => $batch['name'],
				'state'    => $this->language->get('state_' . $batch['state']),
				'tone'     => ['done' => 'success', 'error' => 'danger', 'stopped' => 'warning', 'run' => 'info', 'undo' => 'info'][$batch['state']] ?? 'secondary',
				'date'     => date($this->language->get('datetime_format'), strtotime($batch['date_added'])),
				'username' => $batch['username'] !== '' ? sprintf($this->language->get('text_by'), htmlspecialchars(html_entity_decode($batch['username'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8')) : '',
				'totals'   => array_filter(array_map(fn (string $name, int $count): ?string => $count && in_array($name, ['new', 'change', 'missing', 'error', 'undone'], true) ? $this->language->get('text_total_' . $name) . ': ' . $count : null, array_keys($totals), $totals)),
				'href'     => $this->link('form', '&product_batch_id=' . $batch['product_batch_id']),
				'busy'     => in_array($batch['state'], ['run', 'undo'], true)
			];
		}

		$data['pagination'] = $this->load->controller('common/pagination', ['total' => $total, 'page' => $page, 'limit' => $limit, 'url' => $this->link('', '&page={page}')]);

		$this->document->addScript('view/javascript/import.js');

		$this->page('catalog/import', $data);
	}

	/**
	 * One import, at the step it is at
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('catalog/import');

		$import = new ProductImport($this->registry);
		$batch = $import->get((int)($this->request->get['product_batch_id'] ?? 0));

		if (!$batch) {
			$this->response->redirect($this->link('', '', true));

			return;
		}

		$id = $batch['product_batch_id'];
		$setting = $batch['setting'];
		$ready = isset($setting['rules']);

		// Back to the columns from the preview
		$step = match (true) {
			in_array($batch['state'], ['run', 'stopped', 'done', 'undo', 'undone'], true)                                      => 'result',
			in_array($batch['state'], ['preview', 'previewed'], true) && !isset($this->request->get['edit'])                   => 'preview',
			default                                                                                                             => 'columns'
		};

		$data = [
			'product_batch_id' => $id,
			'name'             => $batch['name'],
			'state'            => $batch['state'],
			'step'             => $step,
			'modify'           => $this->can(),
			'steps'            => array_map(fn (string $name): array => ['code' => $name, 'name' => $this->language->get('step_' . $name)], ['columns', 'rules', 'preview', 'result']),
			'busy'             => in_array($batch['state'], ProductImport::BUSY, true) && !($step == 'columns' && $batch['state'] == 'preview'),
			'part'             => round(100 * (float)($batch['position']['part'] ?? 0)),
			'phase'            => $this->phase($import->progress($batch)),
			'message'          => $this->message($batch['message']),
			'edit'             => $this->link('form', '&product_batch_id=' . $id . '&edit=1'),
			'list'             => $this->link(''),
			'running'          => $this->running($import->running($id))
		] + $this->fetched($batch);

		$script = ['urls' => [], 'busy' => $data['busy'], 'texts' => $this->texts(['none' => 'text_column_none', 'always' => 'text_when_always', 'new' => 'text_when_new', 'empty' => 'text_sample_empty', 'field' => 'entry_field', 'language' => 'entry_language', 'attribute' => 'entry_attribute', 'attribute_help' => 'help_attribute', 'when' => 'column_when', 'value' => 'entry_value', 'remove' => 'button_remove', 'run' => 'text_confirm_run', 'undo' => 'text_confirm_undo', 'send' => 'error_connection'])];

		foreach (['form', 'step', 'save', 'run', 'stop', 'undo', 'keep', 'use'] as $name) {
			$script['urls'][$name] = $this->link($name, '&product_batch_id=' . $id, true);
		}

		if ($step == 'columns' && isset($setting['reading']) && ($ready || $batch['state'] == 'error')) {
			$data['choices'] = $this->choices($import, $batch);
			$script += array_intersect_key($data['choices'], ['groups' => 1, 'columns' => 1, 'fixed' => 1, 'match' => 1, 'languages' => 1, 'language' => 1]);
		}

		$data['script'] = $this->encode($script);

		if ($ready && $step == 'columns') {
			$data += $this->rules($import, $setting['rules']);

			$data['profile'] = $setting['profile'] !== '' ? sprintf($this->language->get('text_profile_used'), $setting['profile']) : '';
			$data['profiles'] = $import->profiles();

			$missing = array_diff(array_keys(ProductNames::ADD), $this->kinds());

			$data['no_rights'] = $missing ? sprintf($this->language->get('text_no_rights'), implode(', ', array_map(fn (string $kind): string => $this->language->get('kind_' . $kind), $missing))) : '';
		}

		if (in_array($batch['state'], ['previewed', 'stopped', 'done', 'undone'], true) && $step != 'columns') {
			$data += $this->result($import, $batch);
		}

		$this->document->addScript('view/javascript/import.js');

		$this->page('catalog/import_form', $data);
	}

	/**
	 * Rows of a preview or a result
	 *
	 * @return void
	 */
	public function rows(): void {
		$this->load->language('catalog/import');

		$import = new ProductImport($this->registry);
		$batch = $import->get((int)($this->request->get['product_batch_id'] ?? 0));

		$this->response->setOutput($batch ? $this->list($import, $batch, (string)($this->request->get['result'] ?? ''), (int)($this->request->get['page'] ?? 1)) : '');
	}

	/**
	 * A new import, before its file comes
	 *
	 * @return void
	 */
	public function start(): void {
		$json = $this->begin();

		if (!$json) {
			$import = new ProductImport($this->registry);
			$name = html_entity_decode((string)($this->request->post['name'] ?? ''), ENT_QUOTES, 'UTF-8');

			if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), array_map('strtolower', $import->kinds()), true)) {
				$ending = strtolower(pathinfo($name, PATHINFO_EXTENSION));

				$json['error'] = $this->language->get(in_array($ending, ['xls', 'ods'], true) ? ($ending == 'xls' ? 'error_old' : 'error_ods') : 'error_kind');
			} else {
				$json['product_batch_id'] = $import->start($name, (int)$this->user->getId(), $this->user->getUserName());
			}
		}

		$this->json($json);
	}

	/**
	 * A piece of the file
	 *
	 * @return void
	 */
	public function upload(): void {
		$json = $this->begin();
		$file = $this->request->files['file'] ?? [];

		if (!$json && (empty($file['tmp_name']) || !is_string($file['tmp_name']) || $file['error'] != UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))) {
			$json['error'] = $this->language->get('error_send');
		}

		if (!$json) {
			$import = new ProductImport($this->registry);
			$id = (int)($this->request->post['product_batch_id'] ?? 0);

			$json['size'] = $import->upload($id, (string)file_get_contents($file['tmp_name']), max(0, (int)($this->request->post['offset'] ?? 0)));

			if ($json['size'] >= 0 && $json['size'] == (int)($this->request->post['total'] ?? -1)) {
				$import->uploaded($id);

				$json['redirect'] = $this->link('form', '&product_batch_id=' . $id, true);
			} elseif ($json['size'] < 0) {
				$batch = $import->get($id);

				$json['error'] = $batch ? $this->message($batch['message']) ?: $this->language->get('error_send') : $this->language->get('error_gone');
			}
		}

		$this->json($json);
	}

	/**
	 * Go on for some seconds
	 *
	 * @return void
	 */
	public function step(): void {
		$json = $this->begin();

		if (!$json) {
			set_time_limit(120);

			$import = new ProductImport($this->registry);
			$id = (int)($this->request->get['product_batch_id'] ?? 0);
			$schedule = new Schedule($this->registry);
			$row = $this->works($import, $id) ? $schedule->get($import->get($id)['import_schedule_id']) : [];

			// The scheduled task switches it off, and says why
			if ($row && !$schedule->mayGoOn($row)) {
				$this->json(['error' => $this->language->get('error_now')]);

				return;
			}

			$progress = $import->step($id);

			$json = ['busy' => $progress['busy'], 'part' => round(100 * $progress['part']), 'text' => $this->phase($progress)];
		}

		$this->json($json);
	}

	/**
	 * Columns and rules, then the preview
	 *
	 * @return void
	 */
	public function save(): void {
		$json = $this->begin();

		if (!$json) {
			$import = new ProductImport($this->registry);
			$id = (int)($this->request->get['product_batch_id'] ?? 0);
			$setting = $this->input('setting');

			if (isset($setting['rules']) && is_array($setting['rules'])) {
				$setting['rules']['create'] = $this->kinds();
			}

			if ($this->works($import, $id)) {
				$json['error'] = $this->language->get('error_fetch_busy');
			} elseif (!$import->set($id, $setting)) {
				$json['error'] = $this->language->get('error_now');
			} elseif (!empty($setting['preview'])) {
				$problems = $import->problems($import->get($id)['setting']);

				if ($problems) {
					$json['error'] = implode(' ', array_map(fn (array $problem): string => sprintf($this->language->get('error_' . $problem[0] . ($problem[0] == 'no_match' && $problem[1] === '' ? '_any' : '')), htmlspecialchars($problem[1], ENT_QUOTES, 'UTF-8')), $problems));
				} else {
					$import->preview($id);
				}
			}

			if (!isset($json['error'])) {
				$json['redirect'] = $this->link('form', '&product_batch_id=' . $id, true);
			}
		}

		$this->json($json);
	}

	/**
	 * Save the products
	 *
	 * @return void
	 */
	public function run(): void {
		$this->launch('run');
	}

	/**
	 * Take it back
	 *
	 * @return void
	 */
	public function undo(): void {
		$this->launch('undo');
	}

	/**
	 * Stop for now
	 *
	 * @return void
	 */
	public function stop(): void {
		$json = $this->begin();

		if (!$json) {
			$id = (int)($this->request->get['product_batch_id'] ?? 0);

			// Only when its last products are saved too: the page after this shows how many there are
			if ((new ProductImport($this->registry))->stop($id)) {
				$json['redirect'] = $this->link('form', '&product_batch_id=' . $id, true);
			} else {
				$json['error'] = $this->language->get('error_stop');
			}
		}

		$this->json($json);
	}

	/**
	 * Delete imports from the list
	 *
	 * @return void
	 */
	public function delete(): void {
		$json = $this->begin();

		if (!$json) {
			$json = (new ProductImport($this->registry))->delete((int)($this->request->post['product_batch_id'] ?? 0)) ? ['success' => $this->language->get('text_deleted')] : ['error' => $this->language->get('error_now')];
		}

		$this->json($json);
	}

	/**
	 * Keep the columns and rules as a profile
	 *
	 * @return void
	 */
	public function keep(): void {
		$json = $this->begin();

		if (!$json) {
			$import = new ProductImport($this->registry);
			$id = (int)($this->request->get['product_batch_id'] ?? 0);
			$setting = $this->input('setting');
			$name = trim(html_entity_decode((string)($this->request->post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));

			if ($name === '') {
				$json['error'] = $this->language->get('error_name');
			} elseif ($this->works($import, $id)) {
				$json['error'] = $this->language->get('error_fetch_busy');
			} elseif (($setting && !$import->set($id, ['rules' => ['create' => $this->kinds()] + (array)($setting['rules'] ?? [])] + $setting)) || !$import->keep($id, $name)) {
				$json['error'] = $this->language->get('error_now');
			} else {
				$json['success'] = $this->language->get('text_saved');
			}
		}

		$this->json($json);
	}

	/**
	 * Use a profile
	 *
	 * @return void
	 */
	public function use(): void {
		$json = $this->begin();

		if (!$json) {
			$id = (int)($this->request->get['product_batch_id'] ?? 0);

			$import = new ProductImport($this->registry);

			$json = !$this->works($import, $id) && $import->useProfile($id, (int)($this->request->post['import_profile_id'] ?? 0)) ? ['redirect' => $this->link('form', '&product_batch_id=' . $id . '&edit=1', true)] : ['error' => $this->language->get('error_now')];
		}

		$this->json($json);
	}

	/**
	 * Delete a profile
	 *
	 * @return void
	 */
	public function forget(): void {
		$json = $this->begin();

		if (!$json) {
			$id = (int)($this->request->post['import_profile_id'] ?? 0);
			$name = (new Schedule($this->registry))->uses($id);

			if ($name !== '') {
				$json['error'] = sprintf($this->language->get('error_profile_used'), htmlspecialchars($name, ENT_QUOTES, 'UTF-8'));
			} else {
				(new ProductImport($this->registry))->deleteProfile($id);

				$json['success'] = $this->language->get('text_deleted');
			}
		}

		$this->json($json);
	}

	/**
	 * An automatic import: which file, when, and when somebody has to look
	 *
	 * @return void
	 */
	public function auto(): void {
		$this->load->language('catalog/import');

		$id = (int)($this->request->get['import_schedule_id'] ?? 0);
		$row = $id ? (new Schedule($this->registry))->get($id) : ['import_schedule_id' => 0, 'name' => '', 'url' => '', 'username' => '', 'password' => '', 'import_profile_id' => 0, 'status' => 1, 'setting' => Schedule::SETTING];

		// The address may have a secret in it, so it is not for those who can only look
		if (!$row || !$this->can()) {
			$this->response->redirect($this->link('', '', true));

			return;
		}

		$option = static fn (int|string $value, string $name): array => ['value' => $value, 'name' => $name];

		$data = [
			'row'            => array_diff_key($row, ['password' => 1]),
			'saved'          => $row['password'] !== '',
			'profiles'       => (new ProductImport($this->registry))->profiles(),
			'limits'         => array_map(static fn (float $limit): string => $limit ? Schedule::number($limit) : '', $row['setting']['limits']),
			'hours'          => array_map(fn (int $every): array => $option($every, $every == 1 ? $this->language->get('auto_every_one') : sprintf($this->language->get('auto_every'), $every)), Schedule::EVERY),
			'days'           => array_combine(Schedule::SETTING['days'], array_map(fn (int $day): string => $this->language->get('auto_day_' . $day), Schedule::SETTING['days'])),
			'mails'          => array_map(fn (string $mail): array => $option($mail, $this->language->get('auto_mail_' . $mail)), Schedule::MAILS),
			'email'          => html_entity_decode((string)$this->config->get('config_email'), ENT_QUOTES, 'UTF-8'),
			'help_auto_hour' => sprintf($this->language->get('help_auto_hour'), date('H:i')),
			'list'           => $this->link(''),
			'script'         => $this->encode(['urls' => ['save' => $this->link('autoSave', '&import_schedule_id=' . $id, true)], 'texts' => $this->texts(['send' => 'error_connection'])])
		];

		$this->document->addScript('view/javascript/import.js');

		$this->page('catalog/import_auto', $data);
	}

	/**
	 * @return void
	 */
	public function autoSave(): void {
		$json = $this->begin();

		if (!$json) {
			$schedule = new Schedule($this->registry);
			$id = (int)($this->request->get['import_schedule_id'] ?? 0);
			$post = $this->input('auto');
			$data = ['setting' => (array)($post['setting'] ?? [])];

			foreach (['name', 'url', 'username', 'password', 'import_profile_id', 'status'] as $name) {
				if (is_scalar($post[$name] ?? null)) {
					$data[$name] = $post[$name];
				}
			}

			$data += ['name' => '', 'url' => '', 'import_profile_id' => 0];

			if ($id && !$schedule->get($id)) {
				$json['error'] = $this->language->get('error_gone');
			} elseif ($problems = $schedule->problems($id, $data)) {
				$json['errors'] = array_map(fn (string $code): string => $this->language->get('error_' . $code), $problems);
			} else {
				try {
					$schedule->save($id, $data, (int)$this->user->getId());

					$json['redirect'] = $this->link('', '', true);
				} catch (\RuntimeException $e) {
					$json['error'] = $schedule->error($e->getMessage());
				}
			}
		}

		$this->json($json);
	}

	/**
	 * @return void
	 */
	public function autoDelete(): void {
		$json = $this->begin();

		if (!$json) {
			$schedule = new Schedule($this->registry);

			$json = $schedule->delete((int)($this->request->post['import_schedule_id'] ?? 0)) ? ['success' => $this->language->get('text_deleted')] : ['error' => $schedule->error('busy')];
		}

		$this->json($json);
	}

	/**
	 * Fetch the file now, to look at it and import it by hand
	 *
	 * @return void
	 */
	public function autoFetch(): void {
		$json = $this->begin();

		if (!$json) {
			set_time_limit(300);

			$schedule = new Schedule($this->registry);

			try {
				$json['redirect'] = $this->link('form', '&product_batch_id=' . $schedule->look((int)($this->request->post['import_schedule_id'] ?? 0), (int)$this->user->getId()), true);
			} catch (\RuntimeException $e) {
				$json['error'] = htmlspecialchars($schedule->error($e->getMessage()), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->json($json);
	}

	/**
	 * Rows with an error as an Excel file: to put them right and import them
	 *
	 * @return void
	 */
	public function errors(): void {
		$this->load->language('catalog/import');

		$import = new ProductImport($this->registry);
		$batch = $import->get((int)($this->request->get['product_batch_id'] ?? 0));

		if (!$batch || !isset($batch['setting']['rules'])) {
			$this->response->redirect($this->link('', '', true));

			return;
		}

		set_time_limit(0);

		$show = new Show($this->registry, $import->fields());
		$sheet = new Spreadsheet($this->language->get('text_total_error'));
		$names = $batch['setting']['names'];
		$places = array_keys($batch['setting']['columns']);
		$width = max(array_merge([count($names)], array_map(static fn (int $place): int => $place + 1, $places)));

		// The columns stay where they were
		$sheet->row([...array_map(static fn (int $place): string => ProductImport::title($batch['setting'], $place), range(0, $width - 1)), $this->language->get('column_row'), $this->language->get('column_error')], true);

		for ($start = 0; $rows = $import->rows($batch['product_batch_id'], 'error', $start, 500); $start += 500) {
			foreach ($rows as $row) {
				$cells = array_map(static fn (int $place): mixed => $row['before'][$place] ?? '', range(0, $width - 1));

				$sheet->row([...$cells, $row['row'], implode(' ', $show->messages($row['message'])['errors'])]);
			}
		}

		$this->send($sheet->save(), 'errors-' . $batch['product_batch_id'] . '.xlsx');
	}

	/**
	 * An example file with all columns
	 *
	 * @return void
	 */
	public function example(): void {
		$this->load->language('catalog/import');
		$this->load->model('catalog/import');

		$this->send((new ProductExport($this->registry))->example($this->model_catalog_import->getExample()), 'import-example.xlsx');
	}

	/**
	 * All products, or those of the product list, as a file that can be imported again
	 *
	 * @return void
	 */
	public function export(): void {
		if (!$this->user->hasPermission('access', 'catalog/product')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		set_time_limit(0);

		$filter = [];

		foreach (['name', 'model', 'category_id', 'manufacturer_id', 'price_from', 'price_to', 'quantity_from', 'quantity_to', 'status', 'missing'] as $key) {
			$value = $this->request->get['filter_' . $key] ?? '';

			if (is_string($value) && $value !== '') {
				$filter['filter_' . $key] = $value;
			}
		}

		$export = new ProductExport($this->registry);

		if ($filter) {
			$this->load->model('catalog/product');

			$ids = [];

			for ($start = 0; $products = $this->model_catalog_product->getProducts($filter + ['sort' => 'p.product_id', 'start' => $start, 'limit' => 1000]); $start += 1000) {
				$ids = [...$ids, ...array_column($products, 'product_id')];
			}

			$ids = $export->order($ids);
		} else {
			$ids = $export->ids();
		}

		$kind = ($this->request->get['kind'] ?? '') === 'csv' ? 'csv' : 'xlsx';
		$groups = is_string($this->request->get['groups'] ?? null) ? array_values(array_intersect(Fields::GROUPS, explode(',', $this->request->get['groups']))) : [];

		$this->send($export->write($ids, $kind, $groups), 'products-import-' . date('Y-m-d') . '.' . $kind);
	}

	/*
	 * Parts of the page
	 */

	/**
	 * The automatic imports
	 *
	 * @return array<string, mixed>
	 */
	private function automatic(): array {
		$data = ['automatic' => $this->feature->on('product_import_auto'), 'schedules' => [], 'auto_late' => ''];

		if (!$data['automatic']) {
			return $data;
		}

		$schedule = new Schedule($this->registry);
		$date = fn (?string $date): string => date($this->language->get('date_format_short') . ' H:i', strtotime((string)$date));
		$on = false;

		foreach ($schedule->list() as $row) {
			$words = $schedule->words($row['message']);
			$problem = $schedule->isProblem($row);
			$state = $row['state'] ?: ($row['status'] ? ($problem ? 'problem' : 'on') : 'off');
			$on = $on || $row['status'];

			$data['schedules'][] = [
				'id'      => $row['import_schedule_id'],
				'name'    => $row['name'],
				'host'    => (string)parse_url($row['url'], PHP_URL_HOST),
				'state'   => $this->language->get('auto_state_' . $state),
				'tone'    => ['on' => 'success', 'work' => 'info', 'wait' => 'warning', 'problem' => 'danger'][$state] ?? 'secondary',
				'waits'   => $row['state'] == 'wait',
				'next'    => $row['status'] && $row['state'] != 'work' ? sprintf($this->language->get('auto_next'), $date($row['date_next'])) : '',
				'last'    => $row['date_run'] ? sprintf($this->language->get('auto_last'), $date($row['date_run'])) : '',
				'said'    => $words['text'],
				'reasons' => $words['reasons'],
				'open'    => $row['product_batch_id'] ? $this->link('form', '&product_batch_id=' . $row['product_batch_id']) : '',
				'fetch'   => $row['state'] != 'work',
				'href'    => $this->link('auto', '&import_schedule_id=' . $row['import_schedule_id'])
			];
		}

		// Nothing happens by itself when nobody calls the scheduled tasks
		if ($on) {
			$last = strtotime((string)($this->db->query("SELECT `date_modified` FROM `" . DB_PREFIX . "shop_health` WHERE `code` = 'cron' AND `subject_id` = '0'")->row['date_modified'] ?? '2000-01-01'));
			$task = $this->db->query("SELECT `status`, `date_modified` FROM `" . DB_PREFIX . "cron` WHERE `code` = 'import_auto' LIMIT 1")->row;

			if (empty($task['status'])) {
				$data['auto_late'] = $this->language->get('auto_task_off');
			} elseif (max($last, strtotime($task['date_modified'])) < time() - 7200) {
				$data['auto_late'] = $this->language->get('auto_task_late');
			}
		}

		return $data;
	}

	/**
	 * Is the shop itself at this import? Then nobody changes its columns and rules.
	 */
	private function works(ProductImport $import, int $id): bool {
		$schedule_id = $import->get($id)['import_schedule_id'] ?? 0;
		$row = $schedule_id ? (new Schedule($this->registry))->get($schedule_id) : [];

		return $row && $row['state'] == 'work' && $row['product_batch_id'] == $id;
	}

	/**
	 * What an import has to do with an automatic one
	 *
	 * @param array<string, mixed> $batch
	 *
	 * @return array<string, mixed>
	 */
	private function fetched(array $batch): array {
		$schedule = new Schedule($this->registry);
		$row = $batch['import_schedule_id'] ? $schedule->get($batch['import_schedule_id']) : [];

		if (!$row || $row['product_batch_id'] != $batch['product_batch_id'] || !in_array($row['state'], ['wait', 'look'], true)) {
			// Empty and not left out: the page would show the texts with these names
			return ['auto_note' => '', 'auto_reasons' => [], 'auto_then' => ''];
		}

		$profile = (new ProductImport($this->registry))->profile($row['import_profile_id'])['name'] ?? '';

		return [
			'auto_note'    => sprintf($this->language->get('auto_note'), $row['name']),
			'auto_reasons' => $schedule->words($row['message'])['reasons'],
			'auto_then'    => sprintf($this->language->get('auto_then'), htmlspecialchars($profile, ENT_QUOTES, 'UTF-8'))
		];
	}

	/**
	 * What the script needs to show the columns
	 *
	 * @param array<string, mixed> $batch
	 *
	 * @return array<string, mixed>
	 */
	private function choices(ProductImport $import, array $batch): array {
		$setting = $batch['setting'];
		$reading = $setting['reading'];

		$data = [
			'reading'    => $reading,
			'charsets'   => Charset::all(),
			'delimiters' => array_combine(ProductImport::DELIMITERS, array_values($this->texts(['text_semicolon', 'text_comma', 'text_tab', 'text_bar'])))
		];

		if (!isset($setting['rules'])) {
			return $data;
		}

		$fields = $import->fields();
		$show = new Show($this->registry, $fields);
		$rows = $import->sample($batch['product_batch_id']);
		$groups = [];

		foreach ($fields->all() as $field => $entry) {
			foreach ($entry['arg'] == 'code' ? $fields->codes() : [''] as $arg) {
				$groups[$entry['group']][] = ['field' => $field, 'arg' => $arg, 'name' => $show->field($field, $arg), 'more' => $entry['arg'] != '' && $arg === '', 'language' => (bool)$entry['language']];
			}
		}

		$width = max(0, ...array_map(static fn (array $row): int => count($row[1]), $rows), ...array_map(static fn (int $place): int => $place + 1, array_keys($setting['columns'])));
		$columns = [];

		for ($place = 0; $place < $width; $place++) {
			$sample = [];

			foreach ($rows as [$number, $cells]) {
				$text = mb_substr((string)preg_replace('/\s+/u', ' ', trim(is_scalar($cells[$place] ?? null) ? (string)$cells[$place] : '')), 0, 60, 'UTF-8');

				if ($number > $setting['header'] && $text !== '' && count($sample) < 3 && !in_array($text, $sample, true)) {
					$sample[] = $text;
				}
			}

			$columns[] = ['place' => $place, 'letters' => ProductImport::letters($place), 'name' => $setting['names'][$place] ?? '', 'sample' => $sample] + ['column' => $setting['columns'][$place] ?? null];
		}

		$languages = [];

		foreach ($this->db->query("SELECT `code`, `name` FROM `" . DB_PREFIX . "language` ORDER BY `sort_order`, `name`")->rows as $language) {
			$languages[$language['code']] = $language['name'];
		}

		return $data + [
			'groups'    => array_values(array_filter(array_map(fn (string $group): array => ['code' => $group, 'name' => $this->language->get('group_' . $group), 'fields' => $groups[$group] ?? []], Fields::GROUPS), static fn (array $group): bool => (bool)$group['fields'])),
			'columns'   => $columns,
			'header'    => $setting['header'],
			'heads'     => array_map(static fn (array $row): array => ['row' => $row[0], 'text' => mb_substr(implode(' | ', array_filter(array_map(static fn (mixed $cell): string => trim(is_scalar($cell) ? (string)$cell : ''), $row[1]), static fn (string $text): bool => $text !== '')), 0, 60, 'UTF-8')], array_slice($rows, 0, 20)),
			'rows'      => $setting['rows'] - count(array_filter($rows, static fn (array $row): bool => $row[0] <= $setting['header'])),
			'fixed'     => $setting['fixed'],
			'match'     => $setting['rules']['match'],
			'languages' => $languages,
			'language'  => $fields->language(),
			'attributes' => array_map(static fn (array $row): string => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'), $this->db->query("SELECT CONCAT(`agd`.`name`, ' > ', `ad`.`name`) AS `name` FROM `" . DB_PREFIX . "attribute` `a` INNER JOIN `" . DB_PREFIX . "attribute_description` `ad` ON (`ad`.`attribute_id` = `a`.`attribute_id` AND `ad`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') INNER JOIN `" . DB_PREFIX . "attribute_group_description` `agd` ON (`agd`.`attribute_group_id` = `a`.`attribute_group_id` AND `agd`.`language_id` = `ad`.`language_id`) ORDER BY `agd`.`name`, `ad`.`name` LIMIT 1000")->rows)
		];
	}

	/**
	 * The rules as fields of a form
	 *
	 * @param array<string, mixed> $rules
	 *
	 * @return array<string, mixed>
	 */
	private function rules(ProductImport $import, array $rules): array {
		$text = fn (string $key): string => $this->language->get($key);
		$option = static fn (string $value, string $name): array => ['value' => $value, 'name' => $name];
		$texts = fn (string $name): array => array_map(static fn (string $value): array => $option($value, $text('text_' . $name . '_' . $value)), ProductImport::CHOICES[$name]);
		$signs = static fn (string $name): array => array_map(static fn (string $value): array => $option($value, $value), ProductImport::CHOICES[$name]);

		$round = array_map(static fn (string $value): array => $option($value, match (true) {
			$value === ''                 => $text('text_round_none'),
			str_starts_with($value, '.') => sprintf($text('text_round_end'), $value),
			default                       => sprintf($text('text_round_step'), $value)
		}), ProductImport::CHOICES['round']);

		$fields = [
			'mode'    => $texts('mode'),
			'status'  => $texts('status'),
			'tax'     => $texts('tax'),
			'percent' => [],
			'round'   => $round,
			'missing' => $texts('missing'),
			'empty'   => $texts('empty'),
			'decimal' => [$option('.', $text('text_decimal_point')), $option(',', $text('text_decimal_comma'))],
			'dates'   => $texts('dates'),
			'list'    => $signs('list'),
			'path'    => $signs('path'),
			'html'    => $texts('html'),
			'rest'    => $texts('rest')
		];

		$groups = ['' => ['mode', 'status'], 'text_rules_price' => ['tax', 'percent', 'round'], 'text_rules_missing' => ['missing', 'empty'], 'text_rules_write' => ['decimal', 'dates', 'list', 'path', 'html'], 'text_rules_rest' => ['rest']];
		$data = ['rule_groups' => []];

		foreach ($groups as $title => $names) {
			$data['rule_groups'][] = [
				'title'  => $title === '' ? $text('step_rules') : $text($title),
				'help'   => $title == 'text_rules_rest' ? $text('help_rest') : '',
				'rest'   => $title == 'text_rules_rest',
				'fields' => array_map(static fn (string $name): array => ['name' => $name, 'label' => $text('entry_' . $name), 'help' => $text('help_' . $name) === 'help_' . $name || $name == 'rest' ? '' : $text('help_' . $name), 'value' => is_float($rules[$name]) || is_int($rules[$name]) ? rtrim(rtrim(number_format((float)$rules[$name], 4, '.', ''), '0'), '.') : (string)$rules[$name], 'options' => $fields[$name]], $names)
			];
		}

		$writer = new Writer($this->registry, $import->fields());

		foreach (['brands' => ['brand', 'manufacturer'], 'categories' => ['category', 'category']] as $name => [$kind, $table]) {
			$data[$name] = [];

			foreach ($this->db->query("SELECT `" . $table . "_id` AS `id` FROM `" . DB_PREFIX . $table . "`")->rows as $row) {
				$title = implode(' > ', $writer->name($kind, (int)$row['id']));

				if ($title !== '') {
					$data[$name][] = ['id' => (int)$row['id'], 'name' => $title, 'checked' => in_array((int)$row['id'], $rules[$name], true)];
				}
			}

			usort($data[$name], static fn (array $a, array $b): int => $b['checked'] <=> $a['checked'] ?: strcasecmp($a['name'], $b['name']));
		}

		return $data;
	}

	/**
	 * What a preview found, or what an import did
	 *
	 * @param array<string, mixed> $batch
	 *
	 * @return array<string, mixed>
	 */
	private function result(ProductImport $import, array $batch): array {
		$id = $batch['product_batch_id'];
		$live = $batch['state'] != 'previewed';
		$position = $batch['position'];

		// It was stopped before it changed anything
		if ($live && !$import->hasSaved($batch)) {
			return ['totals' => [], 'warnings' => [], 'can_go_on' => $import->canGoOn($batch), 'can_begin' => true, 'text_state' => $this->language->get('text_result_nothing')];
		}

		$totals = $import->totals($id);
		$back = $batch['state'] == 'stopped' && $import->isUndo($batch);

		$data['text_state'] = $this->language->get($back ? 'text_result_undo' : ['previewed' => 'text_preview_ready', 'done' => 'text_result_done', 'stopped' => 'text_result_stopped'][$batch['state']] ?? 'text_result_undone');

		$data['totals'] = [];

		foreach ($batch['state'] == 'undone' ? ['undone', 'kept', 'off', 'error'] : ['error', 'new', 'change', 'follow', 'missing', 'skip', 'same'] as $name) {
			if ($totals[$name]) {
				$help = $this->language->get('help_total_' . $name);

				$data['totals'][] = ['code' => $name, 'name' => $this->language->get('text_total_' . $name), 'total' => $totals[$name], 'help' => $help === 'help_total_' . $name ? '' : $help];
			}
		}

		$work = $totals['new'] + $totals['change'] + $totals['missing'];

		$data['nothing'] = !$work;
		$data['warnings'] = [];

		if (!$live) {
			$lost = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "' AND `result` = 'error' AND `product_id` = '0'")->row['total'];

			if ($totals['error'] && $totals['error'] == array_sum(array_intersect_key($totals, ['new' => 1, 'change' => 1, 'same' => 1, 'error' => 1]))) {
				$data['warnings'][] = $this->language->get('text_warn_all');
			}

			if ($lost && $batch['setting']['rules']['rest'] != 'nothing') {
				$data['warnings'][] = sprintf($this->language->get('text_warn_rest'), $lost);
			}
		}

		$data['pictures'] = $live || empty($position['pictures']) ? '' : sprintf($this->language->get('text_pictures_will'), $position['pictures']);

		// Brands and so on that it adds
		$created = [];

		foreach ($live ? $position['added'] ?? [] : $position['missing'] ?? [] as $entry) {
			$created[$entry[0]][] = is_array($entry[1]) ? implode(' > ', $entry[1]) : $entry[1];
		}

		$data['created'] = [];

		foreach ($created as $kind => $names) {
			$names = array_unique($names);

			$data['created'][] = ['name' => $this->language->get('kind_' . $kind), 'total' => count($names), 'names' => implode(', ', array_slice($names, 0, 50)) . (count($names) > 50 ? ' …' : '')];
		}

		$data['can_undo'] = $this->can() && $import->canUndo($batch) && !$back && ($work || $totals['follow']);
		$data['can_go_on'] = $import->canGoOn($batch);
		$data['undo_until'] = sprintf($this->language->get('text_undo_until'), date($this->language->get('date_format_short'), strtotime(($batch['date_finished'] ?: $batch['date_modified']) . ' +' . ProductImport::DAYS . ' days')));
		$data['errors'] = $totals['error'] ? $this->link('errors', '&product_batch_id=' . $id) : '';
		$data['rows_url'] = $this->link('rows', '&product_batch_id=' . $id);
		$data['products_url'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token']);
		$data['result'] = $data['totals'][0]['code'] ?? '';
		$data['rows'] = $this->list($import, $batch, $data['result'], 1);

		return $data;
	}

	/**
	 * A page of rows
	 *
	 * @param array<string, mixed> $batch
	 */
	private function list(ProductImport $import, array $batch, string $result, int $page): string {
		$id = $batch['product_batch_id'];
		$page = max(1, $page);
		$show = new Show($this->registry, $import->fields(), $batch['position']['missing'] ?? []);

		$data['rows'] = [];

		foreach ($import->rows($id, $result, ($page - 1) * self::LIMIT, self::LIMIT) as $row) {
			$changes = $row['result'] == 'error' ? [] : $show->changes($row);

			$data['rows'][] = [
				'row'     => $row['row'] ? sprintf($this->language->get('text_row'), $row['row']) : '',
				'name'    => $row['name'],
				'model'   => $row['model'] !== '' ? $row['model'] : $row['value'],
				'new'     => $row['result'] == 'new',
				'edit'    => $row['product_id'] && $row['undo'] === '' ? $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $row['product_id']) : '',
				'changes' => array_slice($changes, 0, 6),
				'more'    => array_slice($changes, 6),
				'text_more' => sprintf($this->language->get('text_value_more'), count($changes) - 6)
			] + $show->messages($row['message']);
		}

		$total = $import->totals($id)[$result] ?? 0;

		$data['pagination'] = $this->load->controller('common/pagination', ['total' => $total, 'page' => $page, 'limit' => self::LIMIT, 'url' => $this->link('rows', '&product_batch_id=' . $id . '&result=' . rawurlencode($result) . '&page={page}')]);

		return $this->load->view('catalog/import_rows', $data);
	}

	/*
	 * Small things
	 */

	private function launch(string $what): void {
		$json = $this->begin();

		if (!$json) {
			$import = new ProductImport($this->registry);
			$id = (int)($this->request->get['product_batch_id'] ?? 0);
			$other = $import->running($id);

			if ($other) {
				$json['error'] = sprintf($this->language->get('error_running'), '<a href="' . $this->link('form', '&product_batch_id=' . $other['product_batch_id']) . '">' . htmlspecialchars($other['name'], ENT_QUOTES, 'UTF-8') . '</a>');
			} elseif ($what == 'run' ? $import->run($id, $this->kinds()) : $import->undo($id)) {
				$json['redirect'] = $this->link('form', '&product_batch_id=' . $id, true);
			} else {
				$json['error'] = $this->language->get('error_now');
			}
		}

		$this->json($json);
	}

	/**
	 * @return array<string, mixed> an error when this user may not do it
	 */
	private function begin(): array {
		$this->load->language('catalog/import');

		return $this->request->server['REQUEST_METHOD'] == 'POST' && $this->can() ? [] : ['error' => $this->language->get('error_permission')];
	}

	/**
	 * An import changes products: who may not do that by hand may not do it with a file
	 */
	private function can(): bool {
		return $this->user->hasPermission('modify', 'catalog/import') && $this->user->hasPermission('modify', 'catalog/product');
	}

	/**
	 * What this user may add, when the file has it and the shop does not
	 *
	 * @return array<int, string>
	 */
	private function kinds(): array {
		return ProductNames::allowed($this->user);
	}

	/**
	 * A block of JSON. Hundreds of fields by themselves would be cut off by PHP (max_input_vars).
	 *
	 * @return array<string, mixed>
	 */
	private function input(string $name): array {
		$value = $this->request->post[$name] ?? '';

		return is_string($value) ? (array)json_decode(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), true, 16) : [];
	}

	/**
	 * How large a piece can be: a server takes less when it says so
	 */
	private function piece(): int {
		$size = 1048576;

		foreach (['upload_max_filesize', 'post_max_size'] as $name) {
			$most = ini_parse_quantity((string)ini_get($name));

			if ($most > 0) {
				$size = min($size, $most - 16384);
			}
		}

		return max(65536, $size);
	}

	/**
	 * Why a file cannot be read
	 */
	private function message(string $message): string {
		if ($message === '') {
			return '';
		}

		[$code, $row] = explode(':', $message, 2) + [1 => ''];

		if ($code == 'old' && $row === 'import') {
			$code = 'old_import';
		}

		return sprintf($this->language->get('error_' . $code), $code == 'rows' ? number_format(Reader::ROWS, 0, '', $this->language->get('thousand_point')) : (int)$row);
	}

	/**
	 * @param array<string, mixed> $progress
	 */
	private function phase(array $progress): string {
		if (!$progress['busy']) {
			return $progress['state'] === '' ? '' : $this->language->get('state_' . $progress['state']);
		}

		$phase = in_array($progress['state'], ['preview', 'run'], true) && $progress['phase'] !== '' ? $this->language->get('phase_' . $progress['phase']) : '';

		return $this->language->get('state_' . $progress['state']) . ($phase !== '' && $phase !== 'phase_' . $progress['phase'] ? ': ' . $phase : '');
	}

	/**
	 * @param array<string, mixed> $batch
	 */
	private function running(array $batch): string {
		return !$batch ? '' : sprintf($this->language->get('text_not_finished'), htmlspecialchars($batch['name'], ENT_QUOTES, 'UTF-8')) . ' <a href="' . $this->link('form', '&product_batch_id=' . $batch['product_batch_id']) . '" class="alert-link">' . $this->language->get('text_open') . '</a>';
	}

	private function link(string $method, string $more = '', bool $script = false): string {
		return $this->url->link('catalog/import' . ($method === '' ? '' : '.' . $method), 'user_token=' . $this->session->data['user_token'] . $more, $script);
	}

	/**
	 * @param array<int|string, string> $keys
	 *
	 * @return array<int|string, string>
	 */
	private function texts(array $keys): array {
		return array_map(fn (string $key): string => (string)$this->language->get($key), $keys);
	}

	/**
	 * For a script block in the page
	 *
	 * @param array<string, mixed> $data
	 */
	private function encode(array $data): string {
		return (string)json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 * Send a temporary file and delete it
	 */
	private function send(string $file, string $name): void {
		if (ob_get_level()) {
			ob_end_clean();
		}

		header('Content-Type: ' . (str_ends_with($name, '.csv') ? 'text/csv; charset=utf-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
		header('Content-Disposition: attachment; filename="' . $name . '"');
		header('Content-Length: ' . filesize($file));
		header('Cache-Control: private, no-store');
		header('X-Content-Type-Options: nosniff');

		readfile($file);
		unlink($file);

		exit();
	}

	/**
	 * @param array<string, mixed> $json
	 */
	private function json(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function page(string $view, array $data): void {
		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])],
			['text' => $this->language->get('heading_title'), 'href' => $this->link('')]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($view, $data));
	}
}
