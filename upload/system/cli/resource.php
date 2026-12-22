<?php
namespace Fcommerce\System\Cli;
/**
 * Class Resource
 *
 * Commands for shop data (products, orders, customers). They use the models of the REST API, so the command line
 * and the API accept and return the same fields: see docs/rest-api.md.
 *
 * @package Fcommerce\System\Cli
 */
abstract class Resource extends Command {
	/**
	 * Every page of a list when --all is given, else the page asked for
	 *
	 * @param object               $model a REST model
	 * @param array<string, mixed> $query
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>}
	 */
	protected function listing(object $model, array $query): array {
		$query['limit'] = (int)$this->option('limit', $this->flag('all') ? 100 : 20);
		$query['page'] = (int)$this->option('page', 1);

		$data = [];

		do {
			$result = $model->list($query);

			$data = array_merge($data, $result['data']);

			$query['page']++;
		} while ($this->flag('all') && $query['page'] <= (int)$result['meta']['pages']);

		return [$data, $result['meta']];
	}

	/**
	 * Footer of a list in a table: which page this is
	 *
	 * @param array<string, mixed> $meta
	 */
	protected function footer(array $meta, int $shown): void {
		if ($this->out()->format != 'table') {
			return;
		}

		if (!$this->flag('all') && $meta['pages'] > 1) {
			$this->out()->info('Page ' . $meta['page'] . ' of ' . $meta['pages'] . ' (' . $meta['total'] . ' in all). Next: --page=' . ($meta['page'] + 1) . ', or --all.');
		} elseif ($shown) {
			$this->out()->info($meta['total'] . ' in all.');
		}
	}

	/**
	 * Options the list commands share
	 *
	 * @return array<string, string>
	 */
	protected static function listOptions(): array {
		return [
			'--page=<n>'  => 'Page of the list.',
			'--limit=<n>' => 'Per page, up to 100. Default: 20.',
			'--all'       => 'Every page.'
		];
	}

	/**
	 * The record as JSON, or as a table of its fields
	 *
	 * @param array<string, mixed> $item
	 */
	protected function show(array $item): void {
		$this->out()->item($item, $this->fields());
	}
}
