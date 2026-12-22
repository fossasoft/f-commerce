<?php
namespace Fcommerce\Catalog\Model\Design;
/**
 * Class Seo Redirect
 *
 * Can be called using $this->load->model('design/seo_redirect');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class SeoRedirect extends \Fcommerce\System\Engine\Model {
	/**
	 * The most missing pages the log keeps
	 */
	private const LOG_LIMIT = 1000;

	/**
	 * Get Redirect
	 *
	 * @param string $path  starts with "/" and has no "/" at the end
	 * @param string $query
	 *
	 * @return array<string, mixed>
	 */
	public function getRedirect(string $path, string $query = ''): array {
		$sources = $path == '/' ? [] : [$path];

		if ($query !== '') {
			array_unshift($sources, $path . '?' . $query);
		}

		if (!$sources) {
			return [];
		}

		$redirects = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_redirect` WHERE `source` IN ('" . implode("', '", array_map([$this->db, 'escape'], $sources)) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `status` = '1' ORDER BY LENGTH(`source`) DESC LIMIT 1");

		return $redirects->row;
	}

	/**
	 * Add Hit
	 *
	 * @param int $seo_redirect_id
	 *
	 * @return void
	 */
	public function addHit(int $seo_redirect_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "seo_redirect` SET `hits` = `hits` + 1, `date_last` = NOW() WHERE `seo_redirect_id` = '" . (int)$seo_redirect_id . "'");
	}

	/**
	 * Add Not Found
	 *
	 * @param string $path
	 * @param string $referer
	 *
	 * @return void
	 */
	public function addNotFound(string $path, string $referer): void {
		$path = mb_substr($path, 0, 700, 'UTF-8');
		$referer = mb_substr($referer, 0, 700, 'UTF-8');

		$query = $this->db->query("SELECT `seo_not_found_id` FROM `" . DB_PREFIX . "seo_not_found` WHERE `path` = '" . $this->db->escape($path) . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");

		if ($query->num_rows) {
			$this->db->query("UPDATE `" . DB_PREFIX . "seo_not_found` SET `hits` = `hits` + 1, " . ($referer ? "`referer` = '" . $this->db->escape($referer) . "', " : "") . "`date_last` = NOW() WHERE `seo_not_found_id` = '" . (int)$query->row['seo_not_found_id'] . "'");

			return;
		}

		// Full: the page that was asked for longest ago makes room
		$total = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "seo_not_found`");

		if ((int)$total->row['total'] >= self::LOG_LIMIT) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_not_found` ORDER BY `date_last` ASC LIMIT " . ((int)$total->row['total'] - self::LOG_LIMIT + 1));
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_not_found` SET `store_id` = '" . (int)$this->config->get('config_store_id') . "', `path` = '" . $this->db->escape($path) . "', `referer` = '" . $this->db->escape($referer) . "', `hits` = '1', `date_last` = NOW()");
	}
}
