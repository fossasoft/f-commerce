<?php
namespace Fcommerce\Catalog\Model\Design;
/**
 * Class Seo Url
 *
 * Can be called using $this->load->model('design/seo_url');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class SeoUrl extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Seo Url By Keyword
	 *
	 * @param string $keyword
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('design/seo_url');
	 *
	 * $seo_url_info = $this->model_design_seo_url->getSeoUrlByKeyword($keyword);
	 */
	public function getSeoUrlByKeyword(string $keyword): array {
		// The whole address first: that one has an index
		$seo_url_info = $this->getSeoUrlByWords($keyword);

		if ($seo_url_info) {
			return $seo_url_info;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `keyword` LIKE '" . $this->db->escape('%/' . addcslashes($keyword, '%_\\')) . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");

		return $query->row;
	}

	/**
	 * Get Seo Url By Key Value
	 *
	 * @param string $key
	 * @param string $value
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('design/seo_url');
	 *
	 * $seo_url_info = $this->model_design_seo_url->getSeoUrlByKeyValue($key, $value);
	 */
	public function getSeoUrlByKeyValue(string $key, string $value): array {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->row;
	}

	/**
	 * Get Seo Url By Words
	 *
	 * An address that is exactly these words, such as "men/shoes"
	 *
	 * @param string $words
	 *
	 * @return array<string, mixed>
	 */
	public function getSeoUrlByWords(string $words): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `keyword` = '" . $this->db->escape($words) . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");

		return $query->row;
	}

	/**
	 * Get Old Seo Url By Keyword
	 *
	 * An address that a page had before it was changed. The newest one wins.
	 *
	 * @param string $keyword
	 *
	 * @return array<string, mixed>
	 */
	public function getOldSeoUrlByKeyword(string $keyword): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url_old` WHERE (`keyword` = '" . $this->db->escape($keyword) . "' OR `keyword` LIKE '" . $this->db->escape('%/' . addcslashes($keyword, '%_\\')) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' ORDER BY `seo_url_old_id` DESC LIMIT 1");

		return $query->row;
	}

	/**
	 * Get Seo Urls By Keys
	 *
	 * @param array<int, string> $keys
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getSeoUrlsByKeys(array $keys): array {
		if (!$keys) {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` IN ('" . implode("', '", array_map([$this->db, 'escape'], $keys)) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->rows;
	}

	/**
	 * Get Seo Urls By Values
	 *
	 * @param string             $key
	 * @param array<int, string> $values
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getSeoUrlsByValues(string $key, array $values): array {
		if (!$values) {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` IN ('" . implode("', '", array_map(fn (string $value): string => $this->db->escape($value), $values)) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->rows;
	}

	/**
	 * Get Category Path
	 *
	 * @param int $category_id
	 *
	 * @return string all categories from the top down to this one, such as 20_26; empty when there is no such category
	 */
	public function getCategoryPath(int $category_id): string {
		$query = $this->db->query("SELECT `path_id` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . (int)$category_id . "' ORDER BY `level` ASC");

		return implode('_', array_column($query->rows, 'path_id'));
	}

	/**
	 * Has Key
	 *
	 * @param string $key
	 *
	 * @return bool whether any page of this kind has an address of its own
	 */
	public function hasKey(string $key): bool {
		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' LIMIT 1")->num_rows;
	}
}
