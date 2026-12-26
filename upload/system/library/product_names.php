<?php
namespace Fcommerce\System\Library;
/**
 * Class ProductNames
 *
 * Finds what a product refers to by its name in any language of the shop, and adds it when it is missing: brands, categories, options,
 * attributes, filters and so on. Capital letters and accents make no difference, unless there are two that differ only in them.
 *
 * $names = new \Fcommerce\System\Library\ProductNames($this->registry);
 * $names->find('brand', 'Acme');             // 12, 0 when there is none, -1 when several have this name
 * $names->find('category', 'Shoes > Boots'); // the category Boots inside Shoes
 * $names->add('category', 'Shoes > Boots');  // adds what is missing of it
 */
class ProductNames {
	/**
	 * Kind => how to find it. {names} are the names, {parent} is what it is inside of.
	 */
	private const SQL = [
		'brand'           => "SELECT `manufacturer_id` AS `id`, `name` FROM `{p}manufacturer` WHERE `name` IN ({names})",
		'category_part'   => "SELECT `c`.`category_id` AS `id`, `cd`.`name` FROM `{p}category_description` `cd` INNER JOIN `{p}category` `c` ON (`c`.`category_id` = `cd`.`category_id`) WHERE `cd`.`name` IN ({names}) AND `c`.`parent_id` = '{parent}'",
		'category_any'    => "SELECT `category_id` AS `id`, `name` FROM `{p}category_description` WHERE `name` IN ({names})",
		'option'          => "SELECT `option_id` AS `id`, `name` FROM `{p}option_description` WHERE `name` IN ({names})",
		'option_value'    => "SELECT `option_value_id` AS `id`, `name` FROM `{p}option_value_description` WHERE `name` IN ({names}) AND `option_id` = '{parent}'",
		'attribute_group' => "SELECT `attribute_group_id` AS `id`, `name` FROM `{p}attribute_group_description` WHERE `name` IN ({names})",
		'attribute_part'  => "SELECT `a`.`attribute_id` AS `id`, `ad`.`name` FROM `{p}attribute_description` `ad` INNER JOIN `{p}attribute` `a` ON (`a`.`attribute_id` = `ad`.`attribute_id`) WHERE `ad`.`name` IN ({names}) AND `a`.`attribute_group_id` = '{parent}'",
		'attribute_any'   => "SELECT `attribute_id` AS `id`, `name` FROM `{p}attribute_description` WHERE `name` IN ({names})",
		'filter_group'    => "SELECT `filter_group_id` AS `id`, `name` FROM `{p}filter_group_description` WHERE `name` IN ({names})",
		'filter_part'     => "SELECT `f`.`filter_id` AS `id`, `fd`.`name` FROM `{p}filter_description` `fd` INNER JOIN `{p}filter` `f` ON (`f`.`filter_id` = `fd`.`filter_id`) WHERE `fd`.`name` IN ({names}) AND `f`.`filter_group_id` = '{parent}'",
		'filter_any'      => "SELECT `filter_id` AS `id`, `name` FROM `{p}filter_description` WHERE `name` IN ({names})",
		'tax_class'       => "SELECT `tax_class_id` AS `id`, `title` AS `name` FROM `{p}tax_class` WHERE `title` IN ({names})",
		'stock_status'    => "SELECT `stock_status_id` AS `id`, `name` FROM `{p}stock_status` WHERE `name` IN ({names})",
		'weight_class'    => "SELECT `weight_class_id` AS `id`, IF(`unit` IN ({names}), `unit`, `title`) AS `name` FROM `{p}weight_class_description` WHERE `title` IN ({names}) OR `unit` IN ({names})",
		'length_class'    => "SELECT `length_class_id` AS `id`, IF(`unit` IN ({names}), `unit`, `title`) AS `name` FROM `{p}length_class_description` WHERE `title` IN ({names}) OR `unit` IN ({names})",
		'customer_group'  => "SELECT `customer_group_id` AS `id`, `name` FROM `{p}customer_group_description` WHERE `name` IN ({names})",
		'store'           => "SELECT `store_id` AS `id`, `name` FROM `{p}store` WHERE `name` IN ({names})",
		'contact'         => "SELECT `safety_contact_id` AS `id`, `name` FROM `{p}safety_contact` WHERE `name` IN ({names})",
		'download'        => "SELECT `download_id` AS `id`, `name` FROM `{p}download_description` WHERE `name` IN ({names})"
	];
	/**
	 * What can be added here, with the pages of the admin whose rights it needs. An attribute may bring its group with it.
	 */
	public const ADD = ['brand' => ['catalog/manufacturer'], 'category' => ['catalog/category'], 'option' => ['catalog/option'], 'option_value' => ['catalog/option'], 'attribute' => ['catalog/attribute', 'catalog/attribute_group'], 'filter' => ['catalog/filter', 'catalog/filter_group']];
	/**
	 * Kinds that are inside something else: "Shoes > Boots"
	 */
	private const INSIDE = ['attribute' => 'attribute_group', 'filter' => 'filter_group'];
	private \Fcommerce\System\Engine\Registry $registry;
	private object $db;
	/**
	 * @var array<string, int>
	 */
	private array $found = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
	}

	/**
	 * @param string                    $kind   brand, category, option, option_value, attribute, filter, tax_class, stock_status,
	 *                                          weight_class, length_class, customer_group, store, contact or download
	 * @param array<int, string>|string $name   plain text, or its parts when they may have the sign > themselves
	 * @param int                       $parent the option of a value
	 *
	 * @return int 0 when there is none, -1 when there are several
	 */
	public function find(string $kind, array|string $name, int $parent = 0): int {
		$parts = self::parts($name);
		$name = is_array($name) ? implode(' > ', $name) : $name;

		if (!$parts) {
			return 0;
		}

		if ($kind == 'category') {
			$id = 0;

			foreach ($parts as $part) {
				$id = $this->one('category_part', $part, $id);

				if ($id <= 0) {
					break;
				}
			}

			// "Boots" alone, when only one category has this name
			return !$id && count($parts) == 1 ? $this->one('category_any', $parts[0]) : $id;
		}

		if (isset(self::INSIDE[$kind])) {
			if (count($parts) == 1) {
				return $this->one($kind . '_any', $parts[0]);
			}

			$group_id = $this->one(self::INSIDE[$kind], $parts[0]);

			return $group_id > 0 ? $this->one($kind . '_part', implode(' > ', array_slice($parts, 1)), $group_id) : $group_id;
		}

		// These may have the sign in their name
		return $this->one($kind, trim($name), $parent);
	}

	/**
	 * Add what is missing
	 *
	 * @param string                    $kind   one of ADD
	 * @param array<int, string>|string $name
	 * @param int                       $parent the option of a value
	 *
	 * @return int
	 */
	public function add(string $kind, array|string $name, int $parent = 0): int {
		// Who changes this option at the same moment writes all of its values
		if ($kind == 'option_value') {
			$this->db->query("SELECT `option_id` FROM `" . DB_PREFIX . "option` WHERE `option_id` = '" . $parent . "' FOR UPDATE");
		}

		$id = $this->find($kind, $name, $parent);

		if ($id) {
			return $id;
		}

		$load = $this->registry->get('load');
		$parts = self::parts($name);
		$name = is_array($name) ? implode(' > ', $name) : $name;

		if ($kind == 'brand') {
			$id = $this->create('manufacturer', ['name' => self::cut($name, 64), 'stores' => $this->stores()]);
		} elseif ($kind == 'category') {
			foreach ($parts as $part) {
				$parent_id = $id;
				$id = $this->one('category_part', $part, $parent_id);

				if ($id < 0) {
					return $id;
				}

				$id = $id ?: $this->create('category', ['descriptions' => $this->everywhere(self::cut($part, 255)), 'parent_id' => $parent_id, 'stores' => $this->stores()]);
			}
		} elseif ($kind == 'option') {
			$load->model('catalog/option');

			$id = $this->registry->get('model_catalog_option')->addOption(['type' => 'select', 'validation' => '', 'sort_order' => 0, 'option_description' => $this->names(self::cut($name, 128))]);
		} elseif ($kind == 'option_value') {
			$load->model('catalog/option');

			$id = $this->registry->get('model_catalog_option')->addValue($parent, ['option_value_id' => 0, 'image' => '', 'sort_order' => (int)($this->db->query("SELECT MAX(`sort_order`) AS `last` FROM `" . DB_PREFIX . "option_value` WHERE `option_id` = '" . $parent . "'")->row['last'] ?? 0) + 1, 'option_value_description' => $this->names(self::cut($name, 128))]);
		} elseif (isset(self::INSIDE[$kind])) {
			$group = self::INSIDE[$kind];
			$group_id = count($parts) > 1 ? $this->one($group, $parts[0]) : 0;

			if ($group_id < 0) {
				return $group_id;
			}

			// Without the name of a group it goes into the first one
			if (count($parts) == 1) {
				$group_id = (int)($this->db->query("SELECT `" . $group . "_id` AS `id` FROM `" . DB_PREFIX . $group . "` ORDER BY `sort_order`, `" . $group . "_id` LIMIT 1")->row['id'] ?? 0);
			}

			$group_id = $group_id ?: $this->create($group, ['name' => self::cut($parts[0], 64)]);

			$id = $this->create($kind, ['name' => self::cut(implode(' > ', array_slice($parts, count($parts) > 1 ? 1 : 0)), 64), 'group_id' => $group_id]);
		}

		$this->found = [];

		return $id;
	}

	/**
	 * The kinds that somebody may add
	 *
	 * @param object $user of the admin
	 *
	 * @return array<int, string>
	 */
	public static function allowed(object $user): array {
		return array_keys(array_filter(self::ADD, static fn (array $routes): bool => array_all($routes, static fn (string $route): bool => $user->hasPermission('modify', $route))));
	}

	/**
	 * "Shoes > Boots" is two names
	 *
	 * @param array<int, string>|string $name
	 *
	 * @return array<int, string>
	 */
	public static function parts(array|string $name): array {
		return array_values(array_filter(array_map(static fn (string $part): string => trim((string)preg_replace('/\s+/u', ' ', $part)), is_array($name) ? $name : explode('>', $name)), static fn (string $part): bool => $part !== ''));
	}

	/**
	 * Something was added in another way: look again
	 *
	 * @return void
	 */
	public function forget(): void {
		$this->found = [];
	}

	private function one(string $kind, string $name, int $parent = 0): int {
		$key = $kind . '|' . $parent . '|' . $name;

		return $this->found[$key] ??= $this->search($kind, $name, $parent);
	}

	private function search(string $kind, string $name, int $parent): int {
		if ($name === '' || !isset(self::SQL[$kind])) {
			return 0;
		}

		// The form keeps ' as &#039; and the REST API does not
		$names = implode(', ', array_map(fn (string $text): string => "'" . $this->db->escape($text) . "'", array_unique([htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), htmlspecialchars($name, ENT_COMPAT, 'UTF-8')])));

		$rows = $this->db->query(strtr(self::SQL[$kind], ['{p}' => DB_PREFIX, '{names}' => $names, '{parent}' => (string)$parent]))->rows;

		$same = array_filter($rows, static fn (array $row): bool => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8') === $name);

		$ids = array_values(array_unique(array_map('intval', array_column($same ?: $rows, 'id'))));

		return count($ids) > 1 ? -1 : $ids[0] ?? 0;
	}

	/**
	 * @param string               $model of the REST API: it fills in what is not said, such as the page address
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	private function create(string $model, array $data): int {
		$this->registry->get('load')->model('rest/' . $model);

		return (int)$this->registry->get('model_rest_' . $model)->create($data)['data']['id'];
	}

	/**
	 * @return array<int, int>
	 */
	private function stores(): array {
		return [0, ...array_map('intval', array_column($this->db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows, 'store_id'))];
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private function everywhere(string $name): array {
		return array_fill_keys(array_column($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "language`")->rows, 'code'), ['name' => $name]);
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function names(string $name): array {
		return array_fill_keys(array_map('intval', array_column($this->db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language`")->rows, 'language_id')), ['name' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8')]);
	}

	private static function cut(string $text, int $length): string {
		return trim(mb_substr(trim($text), 0, $length, 'UTF-8'));
	}
}
