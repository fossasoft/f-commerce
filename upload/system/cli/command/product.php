<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class Product
 *
 * php fc product list | get | create | update | delete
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
				'list'   => ['List products.', '', self::listOptions() + ['--search=<text>' => 'Name contains.', '--model=<model>' => 'Exact model.', '--sku=<sku>' => 'Exact SKU.', '--category=<id>' => 'In this category.', '--status=<0|1>' => 'On or off.']],
				'get'    => ['Show a product with all its fields.', '<id>'],
				'create' => ['Add a product. Needs at least a model and a name.', '', $fields],
				'update' => ['Change the fields given, keep the rest.', '<id>', $fields],
				'delete' => ['Delete a product.', '<id>', ['--yes' => 'Do not ask first.']]
			]
		];
	}

	public function list(): void {
		$this->can('access', 'catalog/product');

		$query = [];

		foreach (['search' => 'search', 'model' => 'model', 'sku' => 'sku', 'category' => 'category_id', 'manufacturer' => 'manufacturer_id', 'status' => 'status'] as $option => $key) {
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
