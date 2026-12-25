<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Store
 *
 * /v1/store: the shop and the lists other resources refer to by id.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Store extends Resource {
	/**
	 * @return array<string, mixed>
	 */
	public function get(): array {
		$language_id = (int)$this->config->get('config_language_id');

		$list = function (string $table, string $id, string $name = 'name', bool $translated = true) use ($language_id): array {
			$rows = $this->db->query("SELECT `" . $id . "` AS `id`, `" . $name . "` AS `name` FROM `" . DB_PREFIX . $table . "`" . ($translated ? " WHERE `language_id` = '" . $language_id . "'" : "") . " ORDER BY `" . $id . "`")->rows;

			return array_map(fn ($row) => ['id' => (int)$row['id'], 'name' => $this->plain($row['name'])], $rows);
		};

		$stores = [['id' => 0, 'name' => $this->plain($this->config->get('config_name')), 'url' => HTTP_CATALOG]];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "store` ORDER BY `store_id`")->rows as $row) {
			$stores[] = ['id' => (int)$row['store_id'], 'name' => $this->plain($row['name']), 'url' => $row['url']];
		}

		$languages = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "language` ORDER BY `sort_order`")->rows as $row) {
			$languages[] = ['code' => $row['code'], 'name' => $row['name'], 'status' => (bool)$row['status']];
		}

		$currencies = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "currency` ORDER BY `code`")->rows as $row) {
			$currencies[] = ['code' => $row['code'], 'title' => $this->plain($row['title']), 'value' => (float)$row['value'], 'status' => (bool)$row['status']];
		}

		return ['data' => [
			'name'             => $this->plain($this->config->get('config_name')),
			'url'              => HTTP_CATALOG,
			'email'            => $this->config->get('config_email'),
			'version'          => VERSION,
			'currency'         => $this->config->get('config_currency'),
			'language'         => $this->defaultCode(),
			'stores'           => $stores,
			'languages'        => $languages,
			'currencies'       => $currencies,
			'order_statuses'   => $list('order_status', 'order_status_id'),
			'stock_statuses'   => $list('stock_status', 'stock_status_id'),
			'customer_groups'  => $list('customer_group_description', 'customer_group_id'),
			'tax_classes'      => $list('tax_class', 'tax_class_id', 'title', false),
			'weight_classes'   => $list('weight_class_description', 'weight_class_id', 'title'),
			'length_classes'   => $list('length_class_description', 'length_class_id', 'title'),
			'features'         => array_map(static fn (array $feature): bool => $feature['on'] && !$feature['missing'], $this->feature->all()),
			'product_codes'    => array_column($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "identifier` WHERE `status` = '1'")->rows, 'code')
		]];
	}
}
