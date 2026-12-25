<?php
namespace Fcommerce\Catalog\Model\Tool;
/**
 * Class Online
 *
 * Can be called using $this->load->model('tool/online');
 *
 * @package Fcommerce\Catalog\Model\Tool
 */
class Online extends \Fcommerce\System\Engine\Model {
	/**
	 * Add Online
	 *
	 * @param string $ip
	 * @param int    $customer_id primary key of the customer record
	 * @param string $url
	 * @param string $referer
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('tool/online');
	 *
	 * $this->model_tool_online->addOnline($ip, $customer_id, $url, $referer);
	 */
	public function addOnline(string $ip, int $customer_id, string $url, string $referer): void {
		$agent = html_entity_decode((string)($this->request->server['HTTP_USER_AGENT'] ?? ''), ENT_QUOTES, 'UTF-8');

		// Search engines and other robots are not visitors
		if ($agent === '' || preg_match('/bot\b|bot[\/;]|crawl|spider|slurp|facebookexternal|preview|monitor|curl|wget|python|http-client|headless/i', $agent)) {
			return;
		}

		$items = $this->cart->countProducts();

		// Two pages of the same visitor at the same moment can get in each other's way. The next page counts again.
		try {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "customer_online` WHERE `date_added` < '" . date('Y-m-d H:i:s', strtotime('-' . (int)$this->config->get('config_customer_online_expire') . ' hour')) . "'");
			$this->db->query("REPLACE INTO `" . DB_PREFIX . "customer_online` SET `ip` = '" . $this->db->escape($ip) . "', `customer_id` = '" . (int)$customer_id . "', `url` = '" . $this->db->escape($url) . "', `referer` = '" . $this->db->escape($referer) . "', `session_id` = '" . $this->db->escape($this->session->getId()) . "', `user_agent` = '" . $this->db->escape(mb_substr($agent, 0, 255, 'UTF-8')) . "', `items` = '" . (int)$items . "', `total` = '" . (float)($items ? $this->cart->getTotal() : 0) . "', `date_added` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'");
		} catch (\Exception $e) {
			if (!preg_match('/\b(?:1205|1213)\b/', $e->getMessage())) {
				throw $e;
			}
		}
	}
}
