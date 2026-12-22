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
	public const ISSUES = ['no_title', 'long_title', 'same_title', 'no_description', 'long_description', 'no_address', 'noindex'];
	public const TITLE_MAX = 65;
	public const DESCRIPTION_MAX = 165;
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

		foreach (array_chunk($this->db->query("SELECT `x`.* " . $sql)->rows, 500) as $results) {
			$texts = $this->getTexts((string)($data['type'] ?? 'product'), array_column($results, 'id'), (int)($data['language_id'] ?? $this->config->get('config_language_id')));

			foreach ($results as $result) {
				$pages[] = $result + $texts[$result['id']] + ['issues' => $this->issues($result)];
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
		$issues = [];

		foreach (self::ISSUES as $issue) {
			$issues[$issue] = $this->getTotalPages(['issue' => $issue] + $data);
		}

		return $issues;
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
			$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_page` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "'");

			if ($data['noindex']) {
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
	 * @param array<string, mixed> $result
	 *
	 * @return array<int, string>
	 */
	private function issues(array $result): array {
		$title = mb_strlen(html_entity_decode((string)$result['meta_title'], ENT_QUOTES, 'UTF-8'), 'UTF-8');
		$description = mb_strlen(html_entity_decode((string)$result['meta_description'], ENT_QUOTES, 'UTF-8'), 'UTF-8');

		return array_keys(array_filter([
			'no_title'         => !$title,
			'long_title'       => $title > self::TITLE_MAX,
			'same_title'       => (bool)$result['same'],
			'no_description'   => !$description,
			'long_description' => $description > self::DESCRIPTION_MAX,
			'no_address'       => (string)$result['keyword'] === '',
			'noindex'          => (bool)$result['noindex']
		]));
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

			$inner = "SELECT `t`.`" . $column . "` AS `id`, CONVERT(" . $value . ", CHAR) COLLATE utf8mb4_unicode_ci AS `value`, `d`.`" . $name . "` AS `name`, `d`.`meta_title`, `d`.`meta_description`, (`d`.`meta_title` != '' AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . $type . "_description` `o` WHERE `o`.`meta_title` = `d`.`meta_title` AND `o`.`language_id` = `d`.`language_id` AND `o`.`" . $column . "` != `d`.`" . $column . "`)) AS `same` FROM `" . DB_PREFIX . $type . "` `t` INNER JOIN `" . DB_PREFIX . $type . "_description` `d` ON (`d`.`" . $column . "` = `t`.`" . $column . "` AND `d`.`language_id` = '" . $language_id . "')";
		} else {
			return '';
		}

		$sql = "FROM (SELECT `i`.*, IF(`i`.`value` = 'common/home', '/', IFNULL((SELECT `su`.`keyword` FROM `" . DB_PREFIX . "seo_url` `su` WHERE `su`.`key` = '" . $key . "' AND `su`.`value` = `i`.`value` AND `su`.`store_id` = '" . $store_id . "' AND `su`.`language_id` = '" . $language_id . "' LIMIT 1), '')) AS `keyword`, EXISTS (SELECT 1 FROM `" . DB_PREFIX . "seo_page` `sp` WHERE `sp`.`key` = '" . $key . "' AND `sp`.`value` = `i`.`value` AND `sp`.`noindex` = '1') AS `noindex` FROM (" . $inner . ") `i`) `x`";

		$where = [];

		if ((string)($data['search'] ?? '') !== '') {
			$search = $this->db->escape('%' . addcslashes((string)$data['search'], '%_\\') . '%');

			$where[] = "(`x`.`name` LIKE '" . $search . "' OR `x`.`meta_title` LIKE '" . $search . "' OR `x`.`keyword` LIKE '" . $search . "')";
		}

		if (!empty($data['id'])) {
			$where[] = "`x`.`id` = '" . $this->db->escape((string)$data['id']) . "'";
		}

		$issues = [
			'no_title'         => "`x`.`meta_title` = ''",
			'long_title'       => "CHAR_LENGTH(`x`.`meta_title`) > " . self::TITLE_MAX,
			'same_title'       => "`x`.`same` = 1",
			'no_description'   => "`x`.`meta_description` = ''",
			'long_description' => "CHAR_LENGTH(`x`.`meta_description`) > " . self::DESCRIPTION_MAX,
			'no_address'       => "`x`.`keyword` = ''",
			'noindex'          => "`x`.`noindex` = 1"
		];

		if (isset($issues[$data['issue'] ?? ''])) {
			$where[] = $issues[$data['issue']];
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
