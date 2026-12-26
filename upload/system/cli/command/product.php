<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Library\Import\Fields;
use Fcommerce\System\Library\Import\Schedule;
use Fcommerce\System\Library\Import\Show;
use Fcommerce\System\Library\ProductExport;
use Fcommerce\System\Library\ProductImport;
use Fcommerce\System\Library\ProductNames;
/**
 * Class Product
 *
 * php fc product list | get | create | update | delete | batch | stock | import | imports | schedules | fetch | undo | export
 *
 * @package Fcommerce\System\Cli\Command
 */
class Product extends \Fcommerce\System\Cli\Resource {
	private const FIELDS = ['model', 'price', 'quantity', 'status', 'minimum', 'subtract', 'manufacturer_id', 'tax_class_id', 'weight', 'contents', 'contents_unit', 'sort_order', 'image', 'location', 'points', 'shipping', 'date_available'];

	public static function describe(): array {
		$fields = [
			'--json=<file|->'  => 'All fields as JSON, the same as the REST API takes (POST /v1/products).',
			'--name=<name>'    => 'Name, in every language.',
			'--model=<model>'  => 'Model.',
			'--price=<price>'  => 'Price.',
			'--quantity=<n>'   => 'Stock.',
			'--status=<0|1>'   => 'Shown in the shop (1) or not (0).',
			'--<field>=<value>' => 'Other fields: ' . implode(', ', array_diff(self::FIELDS, ['model', 'price', 'quantity', 'status'])) . '.'
		];

		return [
			'summary'  => 'Products: list, show, add, change and delete.',
			'commands' => [
				'list'   => ['List products.', '', self::listOptions() + ['--search=<text>' => 'Name contains.', '--model=<model>' => 'Exact model.', '--sku=<sku>' => 'Exact SKU.', '--code=<code>' => 'Exact code of any kind, also of variants, such as EAN:5201234567890.', '--ids=<ids>' => 'These products, with commas.', '--main=<id>' => 'The variants of this product.', '--include=<parts>' => 'More about each one in --format=json: options, attributes, filters, discounts, related, images, stores, seo_urls, variants.', '--category=<id>' => 'In this category.', '--status=<0|1>' => 'On or off.']],
				'get'    => ['Show a product with all its fields.', '<id>'],
				'create' => ['Add a product. Needs at least a model and a name.', '', $fields],
				'update' => ['Change the fields given, keep the rest.', '<id>', $fields],
				'delete' => ['Delete a product.', '<id>', ['--yes' => 'Do not ask first.']],
				'batch'  => ['Create or change up to 100 products.', '', ['--json=<file|->' => 'The same as the REST API takes (POST /v1/products/batch).']],
				'stock'  => ['Show the stock and price of all products and variants, or change them.', '', ['--page=<n>' => 'Page of the list.', '--limit=<n>' => 'Per page, up to 500. Default: 100.', '--all' => 'All of them.', '--sku=<sku>' => 'Exact SKU.', '--json=<file|->' => 'Change up to 500 at once, the same as the REST API takes (POST /v1/stock).']],
				'import' => ['Add or change products with an Excel or CSV file. The columns are recognised by their names.', '<file>', [
					'--profile=<name>'   => 'Use the columns and rules of this profile, see Catalog > Import. A profile that has the same columns is used by itself.',
					'--dry-run'          => 'Only show what would change.',
					'--sheet=<name>'     => 'Sheet of an Excel file.',
					'--match=<field>'    => 'Find products by id, model or a code such as SKU.',
					'--mode=<mode>'      => 'both (change and add), change or add.',
					'--status=<off|on>'  => 'New products are off or on. Default: off.',
					'--empty=<rule>'     => 'An empty cell: keep changes nothing, clear empties the field.',
					'--missing=<rule>'   => 'Brands, categories and so on that are not there: create or report.',
					'--percent=<n>'      => 'Change prices by this many per cent.',
					'--round=<rule>'     => 'Round prices: to 0.01, 0.05, 0.10 or 1, or up to the next price that ends in .90, .95 or .99.',
					'--tax=<rule>'       => 'Prices of the file are with or without VAT. Default: without.',
					'--rest=<rule>'      => 'Products that are not in the file: nothing, stock (set it to 0) or off.',
					'--brands=<ids>'     => 'With --rest: in these brands, with commas.',
					'--categories=<ids>' => 'With --rest: in these categories, with commas.'
				]],
				'imports' => ['List the last imports.', '', ['--limit=<n>' => 'How many. Default: 20.']],
				'schedules' => ['List the automatic imports, see Catalog > Import.'],
				'fetch'   => ['Fetch the file of an automatic import now and import it. It waits for you when something looks strange.', '<name>'],
				'undo'    => ['Take an import back.', '<id>', ['--yes' => 'Do not ask first.']],
				'export'  => ['Write all products to a file that can be imported again.', '<file>', ['--groups=<groups>' => 'Only some of: text, price, stock, place, picture, detail, size, safety.', '--ids=<ids>' => 'Only these products, with commas.', '--example' => 'Two example products instead of those of the shop.']]
			]
		];
	}

	public function list(): void {
		$this->can('access', 'catalog/product');

		$query = [];

		foreach (['search' => 'search', 'model' => 'model', 'sku' => 'sku', 'code' => 'code', 'ids' => 'ids', 'main' => 'main_id', 'include' => 'include', 'category' => 'category_id', 'manufacturer' => 'manufacturer_id', 'status' => 'status'] as $option => $key) {
			if ($this->option($option) !== null) {
				$query[$key] = (string)$this->option($option);
			}
		}

		[$data, $meta] = $this->listing($this->kernel()->model('rest/product'), $query);

		$language = (string)$this->kernel()->config()->get('config_language');

		$rows = [];

		foreach ($data as $item) {
			$descriptions = (array)$item['descriptions'];
			$description = (array)($descriptions[$language] ?? reset($descriptions) ?: []);

			$rows[] = ['id' => $item['id'], 'name' => $description['name'] ?? '', 'model' => $item['model'], 'price' => $item['price'], 'quantity' => $item['quantity'], 'status' => $item['status'] ? 'on' : 'off'] + $item;
		}

		$this->out()->rows($rows, $this->fields($this->out()->format == 'table' ? ['id', 'name', 'model', 'price', 'quantity', 'status'] : []));
		$this->footer($meta, count($rows));
	}

	public function get(): void {
		$this->can('access', 'catalog/product');

		$this->show($this->kernel()->model('rest/product')->get((int)$this->arg(0, 'id'))['data']);
	}

	public function create(): void {
		$this->can('modify', 'catalog/product');

		$body = $this->input();

		if (!$body) {
			throw new Error('Give --json, or at least --model and --name.');
		}

		$result = $this->kernel()->model('rest/product')->create($body);

		$this->out()->success('Product ' . $result['data']['id'] . ' added.');

		if ($this->out()->format == 'json') {
			$this->show($result['data']);
		}
	}

	public function update(): void {
		$this->can('modify', 'catalog/product');

		$id = (int)$this->arg(0, 'id');

		$body = $this->input();

		if (!$body) {
			throw new Error('Nothing to change. Give --json or fields such as --price=9.99.');
		}

		$this->kernel()->model('rest/product')->update($id, $body);

		$this->out()->success('Product ' . $id . ' saved.');
	}

	public function delete(): void {
		$this->can('modify', 'catalog/product');

		$id = (int)$this->arg(0, 'id');
		$model = $this->kernel()->model('rest/product');

		$model->get($id);

		$this->out()->confirm('Delete product ' . $id . '?', $this->yes());

		$model->delete($id);

		$this->out()->success('Product ' . $id . ' deleted.');
	}

	public function batch(): int {
		$this->can('modify', 'catalog/product');

		return $this->results($this->kernel()->model('rest/product')->batch($this->body()));
	}

	public function stock(): int {
		$model = $this->kernel()->model('rest/product');

		if ($this->option('json') !== null) {
			$this->can('modify', 'catalog/product');

			return $this->results($model->editStock($this->body()));
		}

		$this->can('access', 'catalog/product');

		$query = array_filter(['page' => $this->option('page'), 'limit' => $this->option('limit', $this->flag('all') ? 500 : null), 'sku' => $this->option('sku')], static fn (mixed $value): bool => $value !== null);
		$result = $model->stock($query);

		// All of them, page after page
		$rows = function () use ($model, $query, $result): \Generator {
			for ($page = $result['meta']['page']; ; $result = $model->stock(['page' => ++$page] + $query)) {
				foreach ($result['data'] as $row) {
					yield ['sku' => ((array)$row['codes'])['SKU'] ?? ''] + $row;
				}

				if (!$this->flag('all') || $page >= $result['meta']['pages']) {
					break;
				}
			}
		};

		$this->out()->rows($rows(), $this->fields(match ($this->out()->format) {
			'table' => ['id', 'model', 'sku', 'quantity', 'price'],
			'ids'   => ['id'],
			default => []
		}));

		if (!$this->flag('all')) {
			$this->footer($result['meta'], count($result['data']));
		}

		return 0;
	}

	public function import(): int {
		$this->can('access', 'catalog/import');
		$this->can('modify', 'catalog/import');
		$this->can('modify', 'catalog/product');
		$this->feature();

		$path = $this->app->path($this->arg(0, 'file'));

		if (!is_file($path) || !is_readable($path)) {
			throw new Error('Cannot read ' . $path . '.');
		}

		$registry = $this->kernel()->registry;
		$user = $registry->get('user');
		$import = $this->importer();
		$profile = (string)$this->option('profile', '');

		if ($profile !== '' && !$import->profile($profile)) {
			throw new Error('There is no profile ' . $profile . '. There are: ' . (implode(', ', array_column($import->profiles(), 'name')) ?: 'none') . '.');
		}

		$id = $import->start(basename($path), (int)$user->getId(), (string)$user->getUserName());

		$import->file($id, $path, $profile, (string)$this->option('sheet', ''));

		$this->go($import, $id);

		$rules = ['create' => ProductNames::allowed($user)];

		foreach (['match', 'mode', 'status', 'empty', 'missing', 'percent', 'round', 'tax', 'rest', 'brands', 'categories'] as $name) {
			$value = $this->option($name);

			if ($value === null) {
				continue;
			}

			if (isset(ProductImport::CHOICES[$name]) && !in_array((string)$value, ProductImport::CHOICES[$name], true)) {
				throw new Error('--' . $name . ' must be one of: ' . implode(', ', array_filter(ProductImport::CHOICES[$name])) . '.');
			}

			$rules[$name] = in_array($name, ['brands', 'categories'], true) ? explode(',', (string)$value) : ($name == 'match' && !in_array($value, ['id', 'model'], true) ? strtoupper((string)$value) : (string)$value);
		}

		$import->set($id, ['rules' => $rules]);

		$batch = $import->get($id);

		if ($problems = $import->problems($batch['setting'])) {
			$import->delete($id);

			throw new Error(implode(' ', array_map(fn (array $problem): string => sprintf((string)$registry->get('language')->get('error_' . $problem[0] . ($problem[0] == 'no_match' && $problem[1] === '' ? '_any' : '')), $problem[1]), $problems)));
		}

		$left = array_diff_key(array_filter($batch['setting']['names'], static fn (string $name): bool => $name !== ''), $batch['setting']['columns']);

		$this->out()->info(count($batch['setting']['columns']) . ' columns are known. Products are found by ' . $batch['setting']['rules']['match'] . '.' . ($left ? ' Not used: ' . implode(', ', $left) . '.' : ''));

		if ($this->flag('dry-run')) {
			if (!$import->preview($id)) {
				throw new Error('Could not start the preview of import ' . $id . '.');
			}
		} elseif (!$import->run($id)) {
			throw new Error('Another import is not finished: ' . ($import->running($id)['name'] ?? '') . '.');
		}

		return $this->result($import, $this->go($import, $id));
	}

	public function imports(): void {
		$this->can('access', 'catalog/import');

		$import = $this->importer();

		$this->out()->rows(array_map(static function (array $batch) use ($import): array {
			$totals = $import->totals($batch['product_batch_id']);

			return ['id' => $batch['product_batch_id'], 'file' => $batch['name'], 'state' => $batch['state'], 'new' => $totals['new'], 'changed' => $totals['change'], 'errors' => $totals['error'], 'by' => $batch['username'], 'date' => $batch['date_added']];
		}, $import->list(0, max(1, (int)$this->option('limit', 20)))));
	}

	public function schedules(): void {
		$this->can('access', 'catalog/import');
		$this->feature('product_import_auto');

		$schedule = new Schedule($this->kernel()->registry);

		$this->out()->rows(array_map(static function (array $row) use ($schedule): array {
			$words = $schedule->words($row['message']);

			return ['id' => $row['import_schedule_id'], 'name' => $row['name'], 'status' => $row['status'] ? 'on' : 'off', 'state' => $row['state'], 'next' => $row['status'] ? $row['date_next'] : '', 'last' => (string)$row['date_run'], 'import' => $row['product_batch_id'] ?: '', 'message' => implode(' ', [$words['text'], ...$words['reasons']])];
		}, $schedule->list()), $this->fields());
	}

	public function fetch(): int {
		$this->can('modify', 'catalog/import');
		$this->can('modify', 'catalog/product');
		$this->feature('product_import_auto');

		$schedule = new Schedule($this->kernel()->registry);
		$row = $schedule->get($this->arg(0, 'name'));

		if (!$row) {
			throw new Error('There is no automatic import ' . $this->arg(0, 'name') . '. See: php fc product schedules');
		}

		$finished = $schedule->go($row['import_schedule_id'], microtime(true) + 3600, true);
		$row = $schedule->get($row['import_schedule_id']);

		if (!$finished) {
			throw new Error('Another import is not finished. This one goes on with the scheduled tasks.');
		}

		$words = $schedule->words($row['message']);
		$text = implode(' ', [$words['text'], ...$words['reasons']]);

		if ($row['state'] == 'wait') {
			$this->out()->warning($text . ' Look at it in Catalog > Import.');

			return 1;
		}

		if ($schedule->isProblem($row)) {
			throw new Error($text);
		}

		$this->out()->success($text);

		return 0;
	}

	public function undo(): int {
		$this->can('modify', 'catalog/import');
		$this->can('modify', 'catalog/product');

		$import = $this->importer();
		$id = (int)$this->arg(0, 'id');
		$batch = $import->get($id);

		if (!$batch) {
			throw new Error('There is no import ' . $id . '. See: php fc product imports');
		}

		if ($batch['state'] != 'undo') {
			$this->out()->confirm('Take back the import of ' . $batch['name'] . '? Products get their old values again, and new products are deleted.', $this->yes());

			if (!$import->undo($id)) {
				throw new Error('This import cannot be taken back.');
			}
		}

		return $this->result($import, $this->go($import, $id));
	}

	public function export(): void {
		$this->can('access', 'catalog/product');
		$this->can('access', 'catalog/import');
		$this->feature();

		$path = $this->app->path($this->arg(0, 'file'));
		$kind = strtolower(pathinfo($path, PATHINFO_EXTENSION));

		if (!in_array($kind, ['xlsx', 'csv'], true)) {
			throw new Error('The file has to end with .xlsx or .csv.');
		}

		$export = new ProductExport($this->kernel()->registry);
		$groups = array_values(array_intersect(Fields::GROUPS, array_map('trim', explode(',', (string)$this->option('groups', '')))));

		if ($this->flag('example')) {
			$this->importer();

			$file = $export->example($this->kernel()->model('catalog/import')->getExample(), $kind);
			$ids = [];
		} else {
			$ids = $this->option('ids') !== null ? $export->order(array_map('intval', explode(',', (string)$this->option('ids')))) : $export->ids();
			$file = $export->write($ids, $kind, $groups);
		}

		if (!@copy($file, $path)) {
			unlink($file);

			throw new Error('Cannot write ' . $path . '.');
		}

		unlink($file);

		if ($export->long) {
			$this->out()->warning($export->long . ' texts are too long for Excel, so their cells are empty. A .csv file has them.');
		}

		$this->out()->success(($this->flag('example') ? 'Example' : count($ids) . ' products') . ' written to ' . $path . '.');
	}

	private function importer(): ProductImport {
		$this->kernel()->registry->get('load')->language('catalog/import');

		return new ProductImport($this->kernel()->registry);
	}

	/**
	 * Stop when the feature is switched off
	 */
	private function feature(string $code = 'product_import'): void {
		if (!$this->kernel()->registry->get('feature')->on($code)) {
			throw new Error(($code == 'product_import' ? 'Importing products' : 'Automatic import') . ' is switched off in System > Features.');
		}
	}

	/**
	 * Go on until it is finished
	 *
	 * @return array<string, mixed>
	 */
	private function go(ProductImport $import, int $id): array {
		$language = $this->kernel()->registry->get('language');

		while (($step = $import->step($id))['busy']) {
			$this->out()->progress($language->get('state_' . $step['state']) . ' ' . round($step['part'] * 100) . '%');
		}

		$this->out()->progress('');

		$batch = $import->get($id);

		if ($batch['state'] == 'error') {
			[$code, $row] = explode(':', $batch['message'], 2) + [1 => ''];

			$import->delete($id);

			throw new Error(sprintf((string)$language->get('error_' . $code), $code == 'rows' ? \Fcommerce\System\Library\Import\Reader::ROWS : $row));
		}

		return $batch;
	}

	/**
	 * What an import did
	 *
	 * @param array<string, mixed> $batch
	 *
	 * @return int 1 when some rows have an error
	 */
	private function result(ProductImport $import, array $batch): int {
		$id = $batch['product_batch_id'];
		$language = $this->kernel()->registry->get('language');
		$totals = $import->totals($id);
		$show = new Show($this->kernel()->registry, $import->fields(), $batch['position']['missing'] ?? []);

		if ($this->out()->format != 'table') {
			$this->out()->rows($this->lines($import, $id, $show), $this->fields());
		} elseif ($batch['state'] == 'previewed') {
			// A table needs every row to measure the columns. Print one page at a time before deleting the preview.
			$page = [];

			foreach ($this->lines($import, $id, $show) as $line) {
				$page[] = $line;

				if (count($page) == 200) {
					$this->out()->rows($page, $this->fields());
					$page = [];
				}
			}

			if ($page) {
				$this->out()->rows($page, $this->fields());
			}
		} else {
			foreach ($import->rows($id, 'error', 0, 50) as $row) {
				$this->out()->warning(sprintf((string)$language->get('text_row'), $row['row']) . ': ' . implode(' ', $show->messages($row['message'])['errors']));
			}
		}

		$words = array_filter(['new' => $totals['new'], 'changed' => $totals['change'], 'the same' => $totals['same'], 'changed with others' => $totals['follow'], 'not in the file' => $totals['missing'], 'left out' => $totals['skip'], 'errors' => $totals['error'], 'taken back' => $totals['undone'], 'kept' => $totals['kept'], 'switched off' => $totals['off']]);

		if ($batch['state'] == 'stopped' || $batch['message'] !== '') {
			throw new Error('The import stopped. The error log says why. Go on in Catalog > Import, or take it back: php fc product undo ' . $id);
		}

		$this->out()->success(rtrim($language->get('state_' . $batch['state']) . ' (' . $id . '): ' . implode(', ', array_map(static fn (string $name, int $total): string => $total . ' ' . $name, array_keys($words), $words)), ': ') . '.');

		if ($batch['state'] == 'previewed') {
			$import->delete($id);
		}

		return $totals['error'] ? 1 : 0;
	}

	/**
	 * The rows of an import, some at a time: there can be tens of thousands
	 *
	 * @return \Generator<int, array<string, mixed>>
	 */
	private function lines(ProductImport $import, int $id, Show $show): \Generator {
		$json = $this->out()->format == 'json';

		for ($start = 0; $rows = $import->rows($id, '', $start, 200); $start += 200) {
			foreach ($rows as $row) {
				$messages = $show->messages($row['message']);
				$changes = $show->changes($row);

				yield [
					'row'        => $row['row'] ?: '',
					'result'     => $row['result'],
					'product_id' => $row['product_id'] ?: '',
					'model'      => $row['model'],
					'changes'    => $json ? $changes : implode('; ', array_map(static fn (array $line): string => $line['label'] . ': ' . ($line['before'] === '' ? '' : $line['before'] . ' > ') . $line['after'], $changes)),
					'errors'     => $json ? $messages['errors'] : implode(' ', $messages['errors'])
				];
			}
		}
	}

	/**
	 * What happened to each line
	 *
	 * @param array<string, mixed> $result
	 *
	 * @return int 1 when some have an error
	 */
	private function results(array $result): int {
		if ($this->out()->format != 'table') {
			$this->out()->rows($this->out()->format == 'csv' ? array_map(static fn (array $row): array => $row + ['error' => null], $result['data']) : $result['data'], $this->fields());
		}

		foreach ($result['data'] as $row) {
			if ($row['result'] == 'error') {
				$this->out()->warning('Line ' . ($row['index'] + 1) . ': ' . $row['error']['message'] . implode('', array_map(static fn (string $field, string $text): string => ' ' . $field . ': ' . $text, array_keys($row['error']['fields'] ?? []), $row['error']['fields'] ?? [])));
			}
		}

		$this->out()->success(implode(', ', array_map(static fn (string $name, int $total): string => $total . ' ' . $name, array_keys($result['meta']), $result['meta'])) . '.');

		return $result['meta']['errors'] ? 1 : 0;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function input(): array {
		$body = $this->body(self::FIELDS);

		if ($this->option('name') !== null) {
			foreach ($this->kernel()->db()->query("SELECT `code` FROM `" . DB_PREFIX . "language`")->rows as $language) {
				$body['descriptions'][$language['code']]['name'] = (string)$this->option('name');
			}
		}

		return $body;
	}
}
