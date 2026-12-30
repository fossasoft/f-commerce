<?php
namespace Fcommerce\Admin\Model\Marketing;

use Fcommerce\System\Library\Seo as Library;

/**
 * Class Seo
 *
 * The titles, descriptions and addresses of every page of the shop, and the redirects
 *
 * Can be loaded using $this->load->model('marketing/seo');
 *
 * @package Fcommerce\Admin\Model\Marketing
 */
class Seo extends \Fcommerce\System\Engine\Model {
	public const ISSUES = ['no_title', 'long_title', 'same_title', 'no_description', 'long_description', 'no_address', 'same_address', 'noindex'];
	public const TITLE_MAX = 65;
	public const DESCRIPTION_MAX = 165;
	/**
	 * What a pattern for titles and descriptions can have. No price: it would stay in the title when it changes in the shop.
	 */
	public const VARIABLES = [
		'product'      => ['name', 'brand', 'model', 'category', 'text', 'shop'],
		'category'     => ['name', 'text', 'shop'],
		'manufacturer' => ['name', 'shop'],
		'information'  => ['name', 'text', 'shop'],
		'article'      => ['name', 'text', 'shop'],
		'topic'        => ['name', 'text', 'shop']
	];
	/**
	 * When a page of sql() has each of the ISSUES. The database has "&amp;" for "&", which is one letter.
	 */
	private const CONDITIONS = [
		'no_title'         => "`x`.`meta_title` = ''",
		'long_title'       => "CHAR_LENGTH(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`x`.`meta_title`, '&quot;', '-'), '&#039;', '-'), '&lt;', '-'), '&gt;', '-'), '&amp;', '-')) > " . self::TITLE_MAX,
		'same_title'       => "`x`.`same` = 1",
		'no_description'   => "`x`.`meta_description` = ''",
		'long_description' => "CHAR_LENGTH(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`x`.`meta_description`, '&quot;', '-'), '&#039;', '-'), '&lt;', '-'), '&gt;', '-'), '&amp;', '-')) > " . self::DESCRIPTION_MAX,
		'no_address'       => "`x`.`keyword` = ''",
		'same_address'     => "`x`.`shared` = 1",
		'noindex'          => "`x`.`noindex` = 1"
	];
	/**
	 * Pages without an id
	 */
	public const ROUTES = ['common/home', 'product/special', 'product/manufacturer', 'cms/blog', 'information/contact', 'information/sitemap'];

	/**
	 * Get Pages
	 *
	 * @param array<string, mixed> $data type, language_id, store_id, search, issue, start and limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getPages(array $data): array {
		$sql = $this->sql($data);

		if (!$sql) {
			return [];
		}

		$sql .= " ORDER BY `x`.`name` ASC, `x`.`id` ASC";

		if (isset($data['start']) || isset($data['limit'])) {
			$sql .= " LIMIT " . max(0, (int)($data['start'] ?? 0)) . "," . max(1, (int)($data['limit'] ?? 20));
		}

		$pages = [];

		$columns = '';

		foreach (self::CONDITIONS as $issue => $condition) {
			$columns .= ", (" . $condition . ") AS `issue_" . $issue . "`";
		}

		foreach (array_chunk($this->db->query("SELECT `x`.*" . $columns . " " . $sql)->rows, 500) as $results) {
			$texts = $this->getTexts((string)($data['type'] ?? 'product'), array_column($results, 'id'), (int)($data['language_id'] ?? $this->config->get('config_language_id')));

			foreach ($results as $result) {
				$pages[] = $result + $texts[$result['id']] + ['issues' => array_values(array_filter(self::ISSUES, static fn (string $issue): bool => (bool)$result['issue_' . $issue]))];
			}
		}

		return $pages;
	}

	/**
	 * Get Texts
	 *
	 * The heading, picture description, sharing texts and text for assistants of some pages
	 *
	 * @param string                 $type
	 * @param array<int, int|string> $ids
	 * @param int                    $language_id
	 *
	 * @return array<int|string, array<string, string>> by page, empty where nothing was written
	 */
	public function getTexts(string $type, array $ids, int $language_id): array {
		$data = array_fill_keys($ids, array_fill_keys(array_keys(Library::TEXTS), ''));

		if (!$ids) {
			return [];
		}

		$values = implode(',', array_map(fn ($id): string => "'" . $this->db->escape((string)$id) . "'", $ids));

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_page_description` WHERE `key` = '" . $this->db->escape(Library::PAGES[$type]['key'] ?? 'route') . "' AND `value` IN (" . $values . ") AND `language_id` = '" . (int)$language_id . "'")->rows as $row) {
			if (isset($data[$row['value']])) {
				foreach ($data[$row['value']] as $name => $text) {
					$data[$row['value']][$name] = (string)$row[$name];
				}
			}
		}

		return $data;
	}

	/**
	 * Get Total Pages
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function getTotalPages(array $data): int {
		$sql = $this->sql($data);

		return $sql ? (int)$this->db->query("SELECT COUNT(*) AS `total` " . $sql)->row['total'] : 0;
	}

	/**
	 * Get Issues
	 *
	 * How many pages of one kind have each problem
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, int>
	 */
	public function getIssues(array $data): array {
		$sql = $this->sql(['issue' => ''] + $data);

		if (!$sql) {
			return array_fill_keys(self::ISSUES, 0);
		}

		$columns = [];

		foreach (self::CONDITIONS as $issue => $condition) {
			$columns[] = "SUM(" . $condition . ") AS `" . $issue . "`";
		}

		return array_map('intval', $this->db->query("SELECT " . implode(', ', $columns) . " " . $sql)->row);
	}

	/**
	 * Edit Page
	 *
	 * @param string               $type
	 * @param string               $id
	 * @param int                  $language_id
	 * @param array<string, mixed> $data        any of meta_title, meta_description, keyword, noindex, heading, image_alt, share_title, share_description and ai_text
	 * @param int                  $store_id
	 *
	 * @return bool false when there is no such page
	 */
	public function editPage(string $type, string $id, int $language_id, array $data, int $store_id = 0): bool {
		if ($type == 'route') {
			if (!in_array($id, self::ROUTES)) {
				return false;
			}

			$key = 'route';
			$value = $id;

			// The home page is the shop's address, and has its texts in the store's settings until they are changed here
			if ($id == 'common/home') {
				unset($data['keyword']);

				foreach ($this->getHome($language_id, $store_id) as $name => $text) {
					if (isset($data[$name]) && (string)$data[$name] === $text) {
						$data[$name] = '';
					}
				}
			}
		} else {
			if (!isset(Library::PAGES[$type])) {
				return false;
			}

			$column = Library::PAGES[$type]['id'];

			if (!$this->db->query("SELECT `" . $column . "` FROM `" . DB_PREFIX . $type . "` WHERE `" . $column . "` = '" . (int)$id . "'")->num_rows) {
				return false;
			}

			$key = Library::PAGES[$type]['key'];
			$value = $type == 'category' ? $this->getPath((int)$id) : (string)(int)$id;
		}

		// A category goes by its own number here: its path changes when it moves
		$this->setTexts($key, $type == 'category' ? (string)(int)$id : $value, $language_id, array_intersect_key($data, Library::TEXTS));

		$texts = array_intersect_key($data, ['meta_title' => 1, 'meta_description' => 1]);

		if ($texts) {
			$set = [];

			foreach ($texts as $name => $text) {
				$set[] = "`" . $name . "` = '" . $this->db->escape(mb_substr((string)$text, 0, $name == 'meta_title' ? 255 : 500, 'UTF-8')) . "'";
			}

			if (in_array($type, ['manufacturer', 'route'])) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_page_description` SET `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($value) . "', `language_id` = '" . (int)$language_id . "', " . implode(', ', $set) . " ON DUPLICATE KEY UPDATE " . implode(', ', $set));
			} else {
				$this->db->query("UPDATE `" . DB_PREFIX . $type . "_description` SET " . implode(', ', $set) . " WHERE `" . Library::PAGES[$type]['id'] . "` = '" . (int)$id . "' AND `language_id` = '" . (int)$language_id . "'");
			}
		}

		if (isset($data['noindex'])) {
			$this->db->query("UPDATE `" . DB_PREFIX . "seo_page` SET `noindex` = '" . (int)(bool)$data['noindex'] . "' WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "'");

			if ($data['noindex'] && !$this->db->query("SELECT `seo_page_id` FROM `" . DB_PREFIX . "seo_page` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' LIMIT 1")->num_rows) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_page` SET `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($value) . "', `noindex` = '1', `image` = ''");
			}
		}

		if (isset($data['keyword'])) {
			$this->setKeyword($key, $value, (string)$data['keyword'], $store_id, $language_id);
		}

		foreach (['product', 'category', 'information', 'article', 'topic', 'manufacturer'] as $name) {
			$this->cache->delete($name);
		}

		return true;
	}

	/**
	 * @param string                $key
	 * @param string                $value
	 * @param int                   $language_id
	 * @param array<string, string> $texts
	 *
	 * @return void
	 */
	private function setTexts(string $key, string $value, int $language_id, array $texts): void {
		$set = [];

		foreach ($texts as $name => $text) {
			if ($name == 'ai_text') {
				// The limit is for what somebody wrote, not for the &quot; of the database. A text that changes here is no longer the
				// one that was compared with the page, and stays in its place or after it.
				$own = html_entity_decode(trim((string)$text), ENT_QUOTES, 'UTF-8');
				$own = $this->db->escape(mb_strlen($own, 'UTF-8') > Library::TEXTS[$name] ? htmlspecialchars(mb_substr($own, 0, Library::TEXTS[$name], 'UTF-8'), ENT_QUOTES, 'UTF-8') : trim((string)$text));

				$set[] = "`ai_source` = IF(BINARY `ai_text` = BINARY '" . $own . "', `ai_source`, ''), `ai_mode` = IF('" . $own . "' = '', 'replace', `ai_mode`), `ai_text` = '" . $own . "'";

				continue;
			}

			$set[] = "`" . $name . "` = '" . $this->db->escape(mb_substr(trim((string)$text), 0, Library::TEXTS[$name], 'UTF-8')) . "'";
		}

		if (!$set) {
			return;
		}

		$where = "`key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' AND `language_id` = '" . (int)$language_id . "'";

		// Most pages have none of these: no empty rows for them
		if (!array_filter($texts, static fn ($text): bool => trim((string)$text) !== '') && !$this->db->query("SELECT `key` FROM `" . DB_PREFIX . "seo_page_description` WHERE " . $where)->num_rows) {
			return;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_page_description` SET `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($value) . "', `language_id` = '" . (int)$language_id . "', " . implode(', ', $set) . " ON DUPLICATE KEY UPDATE " . implode(', ', $set));
	}

	/**
	 * Fill Page
	 *
	 * Writes a title and description only where there is none at this moment: what somebody wrote in the meantime stays
	 *
	 * @param string                $type        one of VARIABLES
	 * @param int                   $id
	 * @param int                   $language_id
	 * @param array<string, string> $data        meta_title and meta_description, as the database has them
	 *
	 * @return array<int, string> the names of what was written
	 */
	public function fillPage(string $type, int $id, int $language_id, array $data): array {
		$done = [];

		foreach (['meta_title' => 255, 'meta_description' => 500] as $name => $length) {
			$text = (string)($data[$name] ?? '');

			if ($text === '' || !isset(self::VARIABLES[$type])) {
				continue;
			}

			// Never half a "&amp;" at the end
			$value = "'" . $this->db->escape((string)preg_replace('/&[a-z0-9#]*$/i', '', mb_substr($text, 0, $length, 'UTF-8'))) . "'";

			if ($type == 'manufacturer') {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_page_description` SET `key` = 'manufacturer_id', `value` = '" . (int)$id . "', `language_id` = '" . (int)$language_id . "', `" . $name . "` = " . $value . " ON DUPLICATE KEY UPDATE `" . $name . "` = IF(`" . $name . "` = '', " . $value . ", `" . $name . "`)");
			} else {
				$this->db->query("UPDATE `" . DB_PREFIX . $type . "_description` SET `" . $name . "` = " . $value . " WHERE `" . Library::PAGES[$type]['id'] . "` = '" . (int)$id . "' AND `language_id` = '" . (int)$language_id . "' AND `" . $name . "` = ''");
			}

			if ($this->db->countAffected() > 0) {
				$done[] = $name;
			}
		}

		return $done;
	}

	/**
	 * Get Empty Pages
	 *
	 * Pages without a title or a description, with what a pattern can write in them
	 *
	 * @param string $type
	 * @param int    $language_id
	 * @param int    $store_id
	 * @param int    $after       only pages with a higher id
	 * @param int    $limit
	 * @param bool   $titles       ask for those without a title
	 * @param bool   $descriptions and for those without a description
	 *
	 * @return array<int, array{id: int, no_title: bool, no_description: bool, values: array<string, string>}>
	 */
	public function getEmptyPages(string $type, int $language_id, int $store_id = 0, int $after = 0, int $limit = 200, bool $titles = true, bool $descriptions = true): array {
		if (!isset(self::VARIABLES[$type])) {
			return [];
		}

		$column = Library::PAGES[$type]['id'];

		if ($type == 'manufacturer') {
			$name = "`t`.`name`";
			$join = "LEFT JOIN `" . DB_PREFIX . "seo_page_description` `d` ON (`d`.`key` = 'manufacturer_id' AND `d`.`value` = CONVERT(`t`.`manufacturer_id`, CHAR) COLLATE utf8mb4_unicode_ci";
		} else {
			$name = "`d`.`" . Library::PAGES[$type]['name'] . "`";
			$join = "INNER JOIN `" . DB_PREFIX . $type . "_description` `d` ON (`d`.`" . $column . "` = `t`.`" . $column . "`";
		}

		$empty = implode(" OR ", array_filter([$titles ? "IFNULL(`d`.`meta_title`, '') = ''" : '', $descriptions ? "IFNULL(`d`.`meta_description`, '') = ''" : '']));

		if (!$empty) {
			return [];
		}

		$results = $this->db->query("SELECT `t`.`" . $column . "` AS `id`, " . $name . " AS `name`, `d`.`meta_title`, `d`.`meta_description` FROM `" . DB_PREFIX . $type . "` `t` " . $join . " AND `d`.`language_id` = '" . (int)$language_id . "') WHERE (" . $empty . ") AND `t`.`" . $column . "` > '" . (int)$after . "' ORDER BY `t`.`" . $column . "` ASC LIMIT " . max(1, $limit))->rows;

		if (!$results) {
			return [];
		}

		$ids = implode(',', array_map('intval', array_column($results, 'id')));
		$texts = $type == 'manufacturer' ? [] : array_column($this->db->query("SELECT `" . Library::PAGES[$type]['id'] . "` AS `id`, `description` FROM `" . DB_PREFIX . $type . "_description` WHERE `" . Library::PAGES[$type]['id'] . "` IN (" . $ids . ") AND `language_id` = '" . (int)$language_id . "'")->rows, 'description', 'id');
		$products = $categories = [];

		if ($type == 'product') {
			$products = array_column($this->db->query("SELECT `p`.`product_id`, `p`.`model`, `m`.`name` AS `brand` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `p`.`product_id` IN (" . $ids . ")")->rows, null, 'product_id');

			// The deepest category of each: the last row stays
			$categories = array_column($this->db->query("SELECT `p2c`.`product_id`, `cd`.`name`, MAX(`cp`.`level`) AS `depth` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `p2c`.`category_id` AND `cd`.`language_id` = '" . (int)$language_id . "') WHERE `p2c`.`product_id` IN (" . $ids . ") GROUP BY `p2c`.`product_id`, `p2c`.`category_id`, `cd`.`name` ORDER BY `depth` ASC, `p2c`.`category_id` DESC")->rows, 'name', 'product_id');
		}

		$shop = $store_id ? (string)($this->db->query("SELECT `name` FROM `" . DB_PREFIX . "store` WHERE `store_id` = '" . (int)$store_id . "'")->row['name'] ?? '') : (string)$this->config->get('config_name');

		$pages = [];

		foreach ($results as $result) {
			$id = (int)$result['id'];

			$pages[] = [
				'id'             => $id,
				'no_title'       => (string)$result['meta_title'] === '',
				'no_description' => (string)$result['meta_description'] === '',
				'values'         => array_intersect_key(array_map(static fn ($value): string => Library::plain((string)$value), [
					'name'     => $result['name'],
					'brand'    => $products[$id]['brand'] ?? '',
					'model'    => $products[$id]['model'] ?? '',
					'category' => $categories[$id] ?? '',
					'text'     => $texts[$id] ?? '',
					'shop'     => $shop
				]), array_flip(self::VARIABLES[$type]))
			];
		}

		return $pages;
	}

	/**
	 * Get Markdown
	 *
	 * Where the text of a page's Markdown version comes from
	 *
	 * @param string $type
	 * @param string $id
	 * @param int    $language_id
	 * @param int    $store_id
	 *
	 * @return array{mode: string, text: string, source: string} mode is one of Library::MODES, or inherit when a store has the text of the main one
	 */
	public function getMarkdown(string $type, string $id, int $language_id, int $store_id = 0): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . ($store_id ? 'seo_markdown' : 'seo_page_description') . "` WHERE " . ($store_id ? "`store_id` = '" . (int)$store_id . "' AND " : "") . "`key` = '" . $this->db->escape(Library::PAGES[$type]['key'] ?? 'route') . "' AND `value` = '" . $this->db->escape($id) . "' AND `language_id` = '" . (int)$language_id . "'")->row;

		if (!$row && $store_id) {
			return ['mode' => 'inherit', 'text' => '', 'source' => ''];
		}

		$text = (string)($row['ai_text'] ?? '');

		return ['mode' => $text === '' ? 'generated' : (string)$row['ai_mode'], 'text' => $text, 'source' => (string)($row['ai_source'] ?? '')];
	}

	/**
	 * Set Markdown
	 *
	 * @param string $type
	 * @param string $id
	 * @param int    $language_id
	 * @param int    $store_id
	 * @param string $mode        one of Library::MODES, or inherit
	 * @param string $text        what the shop wrote
	 * @param string $source      the page's own text it was written for, as a hash
	 *
	 * @return void
	 */
	public function setMarkdown(string $type, string $id, int $language_id, int $store_id, string $mode, string $text, string $source): void {
		$key = Library::PAGES[$type]['key'] ?? 'route';

		if (!in_array($mode, ['replace', 'append'])) {
			$text = '';
		}

		if (trim($text) === '') {
			$source = '';
		}

		if (!$store_id) {
			$this->setTexts($key, $id, $language_id, ['ai_text' => $text]);

			$this->db->query("UPDATE `" . DB_PREFIX . "seo_page_description` SET `ai_mode` = '" . ($mode == 'append' ? 'append' : 'replace') . "', `ai_source` = '" . $this->db->escape($source) . "' WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($id) . "' AND `language_id` = '" . (int)$language_id . "'");

			return;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_markdown` WHERE `store_id` = '" . (int)$store_id . "' AND `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($id) . "' AND `language_id` = '" . (int)$language_id . "'");

		if ($mode != 'inherit') {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_markdown` SET `store_id` = '" . (int)$store_id . "', `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($id) . "', `language_id` = '" . (int)$language_id . "', `ai_text` = '" . $this->db->escape(trim($text)) . "', `ai_mode` = '" . ($mode == 'append' ? 'append' : 'replace') . "', `ai_source` = '" . $this->db->escape($source) . "'");
		}
	}

	/**
	 * Is Page
	 *
	 * @param string $type
	 * @param string $id
	 *
	 * @return bool there is such a page
	 */
	public function isPage(string $type, string $id): bool {
		if ($type == 'route') {
			return in_array($id, self::ROUTES);
		}

		if (!isset(Library::PAGES[$type]) || (string)(int)$id !== $id) {
			return false;
		}

		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . $type . "` WHERE `" . Library::PAGES[$type]['id'] . "` = '" . (int)$id . "'")->num_rows;
	}

	/**
	 * The home page's title and description in the store's settings
	 *
	 * @param int $language_id
	 * @param int $store_id
	 *
	 * @return array{meta_title: string, meta_description: string}
	 */
	private function getHome(int $language_id, int $store_id): array {
		$this->load->model('setting/setting');

		$description = $this->model_setting_setting->getSetting('config', $store_id)['config_description'][$language_id] ?? [];

		return ['meta_title' => (string)($description['meta_title'] ?? ''), 'meta_description' => (string)($description['meta_description'] ?? '')];
	}

	/**
	 * Set Keyword
	 *
	 * Changes a page's address. The old one keeps working.
	 *
	 * @param string $key
	 * @param string $value
	 * @param string $keyword
	 * @param int    $store_id
	 * @param int    $language_id
	 *
	 * @return void
	 */
	public function setKeyword(string $key, string $value, string $keyword, int $store_id, int $language_id): void {
		$this->load->model('design/seo_url');

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' AND `store_id` = '" . (int)$store_id . "' AND `language_id` = '" . (int)$language_id . "'");

		if ($query->num_rows) {
			if ($query->row['keyword'] === $keyword) {
				return;
			}

			// Categories below it have its words in front of their own
			if ($key == 'path' && $keyword !== '' && $query->row['keyword'] !== '') {
				$children = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'path' AND `value` LIKE '" . $this->db->escape(addcslashes($value, '_') . '\\_%') . "' AND `store_id` = '" . (int)$store_id . "' AND `language_id` = '" . (int)$language_id . "'")->rows;

				foreach ($children as $child) {
					if (str_starts_with($child['keyword'], $query->row['keyword'] . '/')) {
						$this->model_design_seo_url->editSeoUrl((int)$child['seo_url_id'], 'path', $child['value'], $keyword . substr($child['keyword'], strlen($query->row['keyword'])), $store_id, $language_id, (int)$child['sort_order']);
					}
				}
			}

			if ($keyword === '') {
				$this->model_design_seo_url->deleteSeoUrl((int)$query->row['seo_url_id']);
			} else {
				$this->model_design_seo_url->editSeoUrl((int)$query->row['seo_url_id'], $key, $value, $keyword, $store_id, $language_id, (int)$query->row['sort_order']);
			}
		} elseif ($keyword !== '') {
			$this->model_design_seo_url->addSeoUrl($key, $value, $keyword, $store_id, $language_id, $key == 'route' ? -1 : 0);
		}
	}

	/**
	 * Get Free Keyword
	 *
	 * @param string $keyword     the address to use, if no other page has it
	 * @param string $key
	 * @param string $value
	 * @param int    $store_id
	 * @param int    $language_id
	 *
	 * @return string the same, or with -2, -3 and so on at the end
	 */
	public function getFreeKeyword(string $keyword, string $key, string $value, int $store_id, int $language_id): string {
		$base = $keyword;

		for ($i = 2; $this->isUsed($keyword, $key, $value, $store_id); $i++) {
			$keyword = $base . '-' . $i;
		}

		return $keyword;
	}

	/**
	 * Is Used
	 *
	 * @param string $keyword
	 * @param string $key
	 * @param string $value
	 * @param int    $store_id
	 *
	 * @return bool another page has this address, in any language
	 */
	public function isUsed(string $keyword, string $key, string $value, int $store_id): bool {
		return (bool)$this->db->query("SELECT `seo_url_id` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id` = '" . (int)$store_id . "' AND (`keyword` = '" . $this->db->escape($keyword) . "' OR `keyword` LIKE '%/" . $this->db->escape(addcslashes($keyword, '%_\\')) . "') AND NOT (`key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "') LIMIT 1")->num_rows;
	}

	/**
	 * Add Keywords
	 *
	 * Writes the addresses that are missing, from the names
	 *
	 * @param string $type
	 * @param int    $id    one page, or 0 for all of them
	 *
	 * @return int how many were written
	 */
	public function addKeywords(string $type, int $id = 0): int {
		if (!isset(Library::PAGES[$type])) {
			return 0;
		}

		$this->load->model('design/seo_url');

		['key' => $key, 'id' => $column, 'name' => $name] = Library::PAGES[$type];

		$value = $type == 'category' ? "(SELECT GROUP_CONCAT(`cp`.`path_id` ORDER BY `cp`.`level` SEPARATOR '_') FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = `t`.`category_id`)" : "`t`.`" . $column . "`";

		if ($type == 'manufacturer') {
			$from = "`t`.`name` AS `name`, `l`.`language_id` FROM `" . DB_PREFIX . "manufacturer` `t` INNER JOIN `" . DB_PREFIX . "language` `l`";
		} else {
			$from = "`d`.`" . $name . "` AS `name`, `d`.`language_id` FROM `" . DB_PREFIX . $type . "` `t` INNER JOIN `" . DB_PREFIX . $type . "_description` `d` ON (`d`.`" . $column . "` = `t`.`" . $column . "`)";
		}

		$sql = "SELECT `x`.* FROM (SELECT CONVERT(" . $value . ", CHAR) COLLATE utf8mb4_unicode_ci AS `value`, `s`.`store_id`, " . $from . " INNER JOIN `" . DB_PREFIX . $type . "_to_store` `s` ON (`s`.`" . $column . "` = `t`.`" . $column . "`)" . ($id ? " WHERE `t`.`" . $column . "` = '" . (int)$id . "'" : "") . ") `x` LEFT JOIN `" . DB_PREFIX . "seo_url` `su` ON (`su`.`key` = '" . $key . "' AND `su`.`value` = `x`.`value` AND `su`.`store_id` = `x`.`store_id` AND `su`.`language_id` = `x`.`language_id` AND `su`.`keyword` != '') WHERE `su`.`seo_url_id` IS NULL";

		$done = 0;

		// Categories from the top down, because each one starts with the words of the one above it
		foreach ($this->db->query($sql . " ORDER BY LENGTH(`x`.`value`) - LENGTH(REPLACE(`x`.`value`, '_', '')), `x`.`value`")->rows as $result) {
			$keyword = Library::slug((string)$result['name']);

			if ($keyword === '') {
				continue;
			}

			if ($type == 'category' && str_contains($result['value'], '_')) {
				$parent = $this->db->query("SELECT `keyword` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'path' AND `value` = '" . $this->db->escape(substr($result['value'], 0, (int)strrpos($result['value'], '_'))) . "' AND `store_id` = '" . (int)$result['store_id'] . "' AND `language_id` = '" . (int)$result['language_id'] . "' AND `keyword` != ''");

				if ($parent->num_rows) {
					$keyword = $parent->row['keyword'] . '/' . $keyword;
				}
			}

			$keyword = $this->getFreeKeyword($keyword, $key, $result['value'], (int)$result['store_id'], (int)$result['language_id']);

			// An empty row may be there from the page's form
			$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $key . "' AND `value` = '" . $this->db->escape($result['value']) . "' AND `store_id` = '" . (int)$result['store_id'] . "' AND `language_id` = '" . (int)$result['language_id'] . "' AND `keyword` = ''");

			$this->model_design_seo_url->addSeoUrl($key, $result['value'], $keyword, (int)$result['store_id'], (int)$result['language_id']);

			$done++;
		}

		return $done;
	}

	/**
	 * Get Path
	 *
	 * @param int $category_id
	 *
	 * @return string the categories above it and itself, such as 60_61
	 */
	public function getPath(int $category_id): string {
		$query = $this->db->query("SELECT GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . (int)$category_id . "'");

		return (string)($query->row['path'] ?? '') ?: (string)$category_id;
	}

	/**
	 * Get Link
	 *
	 * The address of a page in the shop, the same as the shop writes it
	 *
	 * @param string $type
	 * @param string $id
	 * @param int    $language_id
	 * @param int    $store_id
	 *
	 * @return string
	 */
	public function getLink(string $type, string $id, int $language_id, int $store_id = 0): string {
		$routes = ['product' => 'product/product', 'category' => 'product/category', 'manufacturer' => 'product/manufacturer.info', 'information' => 'information/information', 'article' => 'cms/blog.info', 'topic' => 'cms/blog'];

		$base = HTTP_CATALOG;

		if ($store_id) {
			$base = (string)($this->db->query("SELECT `url` FROM `" . DB_PREFIX . "store` WHERE `store_id` = '" . (int)$store_id . "'")->row['url'] ?? $base);
		}

		$code = (string)($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "language` WHERE `language_id` = '" . (int)$language_id . "'")->row['code'] ?? '');

		$query = ['route' => $routes[$type] ?? $id, 'language' => $code];

		if ($id === 'common/home') {
			unset($query['route']);
		}

		if ($type != 'route') {
			$query[Library::PAGES[$type]['key']] = $type == 'category' ? $this->getPath((int)$id) : (string)(int)$id;
		}

		if (!$this->config->get('config_seo_url')) {
			return $base . 'index.php?' . str_replace('%2F', '/', http_build_query($query));
		}

		if ($code == $this->config->get('config_language_catalog') && $this->config->get('seo_language_hide')) {
			unset($query['language']);
		}

		$words = [];

		foreach ($query as $key => $value) {
			$row = $this->db->query("SELECT `keyword`, `sort_order` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' AND `store_id` = '" . (int)$store_id . "' AND `language_id` = '" . (int)$language_id . "' LIMIT 1")->row;

			if ($row && $row['keyword'] !== '') {
				$words[] = $row;

				unset($query[$key]);
			}
		}

		usort($words, static fn (array $a, array $b): int => (int)$a['sort_order'] <=> (int)$b['sort_order']);

		return rtrim($base, '/') . '/' . implode('/', array_column($words, 'keyword')) . ($query ? '?' . str_replace('%2F', '/', http_build_query($query)) : '');
	}

	/**
	 * Tell IndexNow that pages are new or changed. It runs after the admin's page has been sent.
	 *
	 * @param array<int, string> $links
	 *
	 * @return void
	 */
	public function submit(array $links): void {
		$key = (string)$this->config->get('seo_indexnow_key');
		$host = (string)parse_url(HTTP_CATALOG, PHP_URL_HOST);

		if (!$links || !$key || !$this->config->get('seo_indexnow') || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
			return;
		}

		$log = $this->log;

		fc_defer(static function () use ($links, $key, $host, $log): void {
			$curl = curl_init('https://api.indexnow.org/indexnow');

			curl_setopt_array($curl, [
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => json_encode(['host' => $host, 'key' => $key, 'keyLocation' => HTTP_CATALOG . 'indexnow-' . $key . '.txt', 'urlList' => array_slice(array_values(array_unique($links)), 0, 1000)], JSON_UNESCAPED_SLASHES),
				CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 5,
				CURLOPT_TIMEOUT        => 10
			]);

			curl_exec($curl);

			$status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

			if ($status != 200 && $status != 202) {
				$log->write('IndexNow answered ' . $status . ' for ' . count($links) . ' pages');
			}
		});
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return string from FROM on
	 */
	private function sql(array $data): string {
		$type = (string)($data['type'] ?? 'product');
		$language_id = (int)($data['language_id'] ?? $this->config->get('config_language_id'));
		$store_id = (int)($data['store_id'] ?? 0);

		if ($type == 'route') {
			$rows = [];

			foreach (self::ROUTES as $route) {
				$home = $route == 'common/home' ? $this->getHome($language_id, $store_id) : ['meta_title' => '', 'meta_description' => ''];

				$rows[] = "SELECT '" . $route . "' COLLATE utf8mb4_unicode_ci AS `id`, '" . $route . "' COLLATE utf8mb4_unicode_ci AS `value`, '" . $route . "' COLLATE utf8mb4_unicode_ci AS `name`, '" . $this->db->escape($home['meta_title']) . "' COLLATE utf8mb4_unicode_ci AS `title`, '" . $this->db->escape($home['meta_description']) . "' COLLATE utf8mb4_unicode_ci AS `description`";
			}

			$key = 'route';
			$inner = "SELECT `r`.`id`, `r`.`value`, `r`.`name`, IFNULL(NULLIF(`d`.`meta_title`, ''), `r`.`title`) AS `meta_title`, IFNULL(NULLIF(`d`.`meta_description`, ''), `r`.`description`) AS `meta_description`, 0 AS `same` FROM (" . implode(' UNION ', $rows) . ") `r` LEFT JOIN `" . DB_PREFIX . "seo_page_description` `d` ON (`d`.`key` = 'route' AND `d`.`value` = `r`.`value` AND `d`.`language_id` = '" . $language_id . "')";
		} elseif ($type == 'manufacturer') {
			$key = 'manufacturer_id';
			$inner = "SELECT `t`.`manufacturer_id` AS `id`, CONVERT(`t`.`manufacturer_id`, CHAR) COLLATE utf8mb4_unicode_ci AS `value`, `t`.`name`, IFNULL(`d`.`meta_title`, '') AS `meta_title`, IFNULL(`d`.`meta_description`, '') AS `meta_description`, 0 AS `same` FROM `" . DB_PREFIX . "manufacturer` `t` LEFT JOIN `" . DB_PREFIX . "seo_page_description` `d` ON (`d`.`key` = 'manufacturer_id' AND `d`.`value` = CONVERT(`t`.`manufacturer_id`, CHAR) COLLATE utf8mb4_unicode_ci AND `d`.`language_id` = '" . $language_id . "')";
		} elseif (isset(Library::PAGES[$type])) {
			['key' => $key, 'id' => $column, 'name' => $name] = Library::PAGES[$type];

			$value = $type == 'category' ? "(SELECT GROUP_CONCAT(`cp`.`path_id` ORDER BY `cp`.`level` SEPARATOR '_') FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = `t`.`category_id`)" : "`t`.`" . $column . "`";

			$inner = "SELECT `t`.`" . $column . "` AS `id`, CONVERT(" . $value . ", CHAR) COLLATE utf8mb4_unicode_ci AS `value`, `d`.`" . $name . "` AS `name`, `d`.`meta_title`, `d`.`meta_description`, (`o`.`meta_title` IS NOT NULL) AS `same` FROM `" . DB_PREFIX . $type . "` `t` INNER JOIN `" . DB_PREFIX . $type . "_description` `d` ON (`d`.`" . $column . "` = `t`.`" . $column . "` AND `d`.`language_id` = '" . $language_id . "') LEFT JOIN (SELECT `meta_title` FROM `" . DB_PREFIX . $type . "_description` WHERE `language_id` = '" . $language_id . "' AND `meta_title` != '' GROUP BY `meta_title` HAVING COUNT(*) > 1) `o` ON (`o`.`meta_title` = `d`.`meta_title`)";
		} else {
			return '';
		}

		$sql = "FROM (SELECT `k`.*, (`k`.`keyword` != '' AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "seo_url` `so` WHERE `so`.`keyword` = `k`.`keyword` AND `so`.`store_id` = '" . $store_id . "' AND NOT (`so`.`key` = '" . $key . "' AND `so`.`value` = `k`.`value`))) AS `shared` FROM (SELECT `i`.*, IF(`i`.`value` = 'common/home', '/', IFNULL((SELECT `su`.`keyword` FROM `" . DB_PREFIX . "seo_url` `su` WHERE `su`.`key` = '" . $key . "' AND `su`.`value` = `i`.`value` AND `su`.`store_id` = '" . $store_id . "' AND `su`.`language_id` = '" . $language_id . "' LIMIT 1), '')) AS `keyword`, EXISTS (SELECT 1 FROM `" . DB_PREFIX . "seo_page` `sp` WHERE `sp`.`key` = '" . $key . "' AND `sp`.`value` = `i`.`value` AND `sp`.`noindex` = '1') AS `noindex` FROM (" . $inner . ") `i`) `k`) `x`";

		$where = [];

		if ((string)($data['search'] ?? '') !== '') {
			$search = $this->db->escape('%' . addcslashes((string)$data['search'], '%_\\') . '%');

			$where[] = "(`x`.`name` LIKE '" . $search . "' OR `x`.`meta_title` LIKE '" . $search . "' OR `x`.`keyword` LIKE '" . $search . "')";
		}

		if (!empty($data['id'])) {
			$where[] = "`x`.`id` = '" . $this->db->escape((string)$data['id']) . "'";
		}

		if (isset(self::CONDITIONS[$data['issue'] ?? ''])) {
			$where[] = self::CONDITIONS[$data['issue']];
		}

		return $sql . ($where ? " WHERE " . implode(" AND ", $where) : "");
	}

	/**
	 * Get Redirects
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getRedirects(array $data = []): array {
		$sql = "SELECT * FROM `" . DB_PREFIX . "seo_redirect`" . $this->search($data) . " ORDER BY `seo_redirect_id` DESC";

		if (isset($data['limit'])) {
			$sql .= " LIMIT " . max(0, (int)($data['start'] ?? 0)) . "," . max(1, (int)$data['limit']);
		}

		return $this->db->query($sql)->rows;
	}

	/**
	 * Get Total Redirects
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function getTotalRedirects(array $data = []): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "seo_redirect`" . $this->search($data))->row['total'];
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function search(array $data): string {
		if ((string)($data['search'] ?? '') === '') {
			return '';
		}

		$search = $this->db->escape('%' . addcslashes((string)$data['search'], '%_\\') . '%');

		return " WHERE `source` LIKE '" . $search . "' OR `target` LIKE '" . $search . "'";
	}

	/**
	 * Set Redirect
	 *
	 * One source has one target: a second redirect from the same address replaces the first
	 *
	 * @param string $source
	 * @param string $target
	 * @param int    $code             301, 302 or 410
	 * @param int    $store_id
	 * @param bool   $status
	 * @param int    $seo_redirect_id  the one to change
	 *
	 * @return void
	 */
	public function setRedirect(string $source, string $target, int $code = 301, int $store_id = 0, bool $status = true, int $seo_redirect_id = 0): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_redirect` WHERE `source` = '" . $this->db->escape($source) . "' AND `store_id` = '" . (int)$store_id . "' AND `seo_redirect_id` != '" . (int)$seo_redirect_id . "'");

		$set = "`store_id` = '" . (int)$store_id . "', `source` = '" . $this->db->escape($source) . "', `target` = '" . $this->db->escape($target) . "', `code` = '" . (int)$code . "', `status` = '" . (int)$status . "'";

		if ($seo_redirect_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "seo_redirect` SET " . $set . " WHERE `seo_redirect_id` = '" . (int)$seo_redirect_id . "'");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_redirect` SET " . $set . ", `hits` = '0', `date_added` = NOW()");
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_not_found` WHERE `path` = '" . $this->db->escape($source) . "' AND `store_id` = '" . (int)$store_id . "'");
	}

	/**
	 * Delete Redirect
	 *
	 * @param int $seo_redirect_id
	 *
	 * @return void
	 */
	public function deleteRedirect(int $seo_redirect_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_redirect` WHERE `seo_redirect_id` = '" . (int)$seo_redirect_id . "'");
	}

	/**
	 * Clean Source
	 *
	 * @param string $source a path or a full address
	 *
	 * @return string "/old-page", or an empty text when it is the home page or not an address
	 */
	public function cleanSource(string $source): string {
		$source = trim(html_entity_decode($source, ENT_QUOTES, 'UTF-8'));
		$source = (string)preg_replace('~^https?://[^/]+~i', '', $source);
		$source = explode('#', $source)[0];

		[$path, $query] = explode('?', $source, 2) + [1 => ''];

		$path = '/' . trim(rawurldecode($path), '/');

		if ($path == '/' && $query === '') {
			return '';
		}

		return mb_substr($path . ($query !== '' ? '?' . $query : ''), 0, 700, 'UTF-8');
	}

	/**
	 * Is Circle
	 *
	 * Follows the redirects from the new address on, the way a browser does
	 *
	 * @param string $source as cleanSource() gives it
	 * @param string $target
	 * @param int    $store_id
	 *
	 * @return bool it would come back to where it started
	 */
	public function isCircle(string $source, string $target, int $store_id = 0): bool {
		$shop = $store_id ? (string)($this->db->query("SELECT `url` FROM `" . DB_PREFIX . "store` WHERE `store_id` = '" . (int)$store_id . "'")->row['url'] ?? '') : HTTP_CATALOG;
		$base = rtrim((string)parse_url($shop, PHP_URL_PATH), '/') . '/';

		$path = static fn (string $address): string => explode('?', $address, 2)[0];

		// As the shop looks for a redirect: "/Old" and "/old" are the same address
		$same = fn (string $one, string $two): bool => (bool)$this->db->query("SELECT ('" . $this->db->escape($one) . "' COLLATE utf8mb4_unicode_ci = '" . $this->db->escape($two) . "' COLLATE utf8mb4_unicode_ci) AS `same`")->row['same'];

		for ($i = 0; $i < 20; $i++) {
			if (preg_match('~^https?://~i', $target)) {
				$place = (string)parse_url($target, PHP_URL_PATH) ?: '/';

				// Another site, where nothing is known about what happens next
				if (strcasecmp((string)parse_url($target, PHP_URL_HOST), (string)parse_url($shop, PHP_URL_HOST)) || !str_starts_with($place, $base)) {
					return false;
				}

				$target = '/' . substr($place, strlen($base)) . (parse_url($target, PHP_URL_QUERY) ? '?' . parse_url($target, PHP_URL_QUERY) : '');
			}

			$target = $this->cleanSource($target);

			if ($target === '') {
				return false;
			}

			// "/old" also catches "/old?page=2"
			if ($same($target, $source) || (!str_contains($source, '?') && $same($path($target), $source))) {
				return true;
			}

			$next = $this->db->query("SELECT `target`, `code` FROM `" . DB_PREFIX . "seo_redirect` WHERE `source` IN ('" . $this->db->escape($target) . "', '" . $this->db->escape($path($target)) . "') AND `source` != '" . $this->db->escape($source) . "' AND `store_id` = '" . (int)$store_id . "' AND `status` = '1' ORDER BY LENGTH(`source`) DESC LIMIT 1")->row;

			if (!$next || (int)$next['code'] == 410) {
				return false;
			}

			$target = (string)$next['target'];
		}

		return true;
	}

	/**
	 * Get Not Found
	 *
	 * @param int $start
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getNotFound(int $start = 0, int $limit = 20): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_not_found` ORDER BY `hits` DESC, `date_last` DESC LIMIT " . max(0, $start) . "," . max(1, $limit))->rows;
	}

	/**
	 * Get Total Not Found
	 *
	 * @return int
	 */
	public function getTotalNotFound(): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "seo_not_found`")->row['total'];
	}

	/**
	 * Delete Not Found
	 *
	 * @param int $seo_not_found_id 0 for all
	 *
	 * @return void
	 */
	public function deleteNotFound(int $seo_not_found_id = 0): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_not_found`" . ($seo_not_found_id ? " WHERE `seo_not_found_id` = '" . (int)$seo_not_found_id . "'" : ""));
	}
}
