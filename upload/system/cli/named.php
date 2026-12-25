<?php
namespace Fcommerce\System\Cli;
/**
 * Class Named
 *
 * Commands for the small lists that products refer to: options, attributes, filters and their groups
 *
 * @package Fcommerce\System\Cli
 */
abstract class Named extends Resource {
	/**
	 * The REST model, the admin page whose rights it needs, what one and what many are called, and fields besides the name
	 */
	protected const MODEL = '';
	protected const ROUTE = '';
	protected const ONE = '';
	protected const MANY = '';
	protected const FIELDS = ['sort_order'];

	public static function describe(): array {
		$fields = [
			'--json=<file|->'  => 'All fields as JSON, the same as the REST API takes.',
			'--name=<name>'    => 'Name, in every language.',
			'--<field>=<value>' => 'Other fields: ' . implode(', ', static::FIELDS) . '.'
		];

		return [
			'summary'  => ucfirst(static::MANY) . ': list, show, add, change and delete.',
			'commands' => [
				'list'   => ['List ' . static::MANY . '.', '', self::listOptions() + ['--search=<text>' => 'Name contains.'] + (in_array('group_id', static::FIELDS, true) ? ['--group=<id>' => 'In this group.'] : [])],
				'get'    => ['Show one.', '<id>'],
				'create' => ['Add one. Needs a name' . (in_array('group_id', static::FIELDS, true) ? ' and a group_id' : '') . '.', '', $fields],
				'update' => ['Change the fields given, keep the rest.', '<id>', $fields],
				'delete' => ['Delete one that no product needs.', '<id>', ['--yes' => 'Do not ask first.']]
			]
		];
	}

	public function list(): void {
		$this->can('access', static::ROUTE);

		[$data, $meta] = $this->listing($this->kernel()->model(static::MODEL), array_filter(['search' => $this->option('search'), 'group_id' => $this->option('group')], static fn (mixed $value): bool => $value !== null));

		$language = (string)$this->kernel()->config()->get('config_language');
		$name = static function (mixed $descriptions) use ($language): string {
			$descriptions = (array)$descriptions;

			return (string)(((array)($descriptions[$language] ?? reset($descriptions) ?: []))['name'] ?? '');
		};

		$rows = array_map(static fn (array $item): array => ['id' => $item['id'], 'name' => $name($item['descriptions'])] + $item, $data);

		foreach ($rows as $i => $row) {
			if (isset($row['values']) && $this->out()->format == 'table') {
				$rows[$i]['values'] = implode(', ', array_map(static fn (array $value): string => $name($value['descriptions']), $row['values']));
			}
		}

		$fields = array_values(array_intersect(['id', 'name', 'type', 'group_id', 'sort_order', 'values'], array_keys($rows[0] ?? [])));

		$this->out()->rows($rows, $this->fields($this->out()->format == 'table' ? $fields : []));
		$this->footer($meta, count($rows));
	}

	public function get(): void {
		$this->can('access', static::ROUTE);

		$this->show($this->kernel()->model(static::MODEL)->get((int)$this->arg(0, 'id'))['data']);
	}

	public function create(): void {
		$this->can('modify', static::ROUTE);

		$result = $this->kernel()->model(static::MODEL)->create($this->input());

		$this->out()->success(ucfirst(static::ONE) . ' ' . $result['data']['id'] . ' added.');

		if ($this->out()->format == 'json') {
			$this->show($result['data']);
		}
	}

	public function update(): void {
		$this->can('modify', static::ROUTE);

		$id = (int)$this->arg(0, 'id');
		$body = $this->input();

		if (!$body) {
			throw new Error('Nothing to change. Give --json or fields such as --name=Colour.');
		}

		$this->kernel()->model(static::MODEL)->update($id, $body);

		$this->out()->success(ucfirst(static::ONE) . ' ' . $id . ' saved.');
	}

	public function delete(): void {
		$this->can('modify', static::ROUTE);

		$id = (int)$this->arg(0, 'id');
		$model = $this->kernel()->model(static::MODEL);

		$model->get($id);

		$this->out()->confirm('Delete ' . static::ONE . ' ' . $id . '?', $this->yes());

		$model->delete($id);

		$this->out()->success(ucfirst(static::ONE) . ' ' . $id . ' deleted.');
	}

	/**
	 * @return array<string, mixed>
	 */
	private function input(): array {
		$body = $this->body(static::FIELDS);

		if ($this->option('name') !== null) {
			foreach ($this->kernel()->db()->query("SELECT `code` FROM `" . DB_PREFIX . "language`")->rows as $language) {
				$body['descriptions'][$language['code']]['name'] = (string)$this->option('name');
			}
		}

		return $body;
	}
}
