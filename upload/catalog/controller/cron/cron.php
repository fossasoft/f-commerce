<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Cron
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Cron extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		if (!defined('FC_CRON')) {
			return;
		}

		// One run at a time, so two calls cannot handle the same subscription twice
		$lock = DB_PREFIX . 'cron';

		if (!(int)($this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 0) AS `ok`")->row['ok'] ?? 0)) {
			return;
		}

		try {
			$this->load->model('setting/cron');

			// Every task, subscriptions included, runs only when it is turned on and due
			// cron.php --task=<code>: only that task, now
			$only = defined('FC_CRON_TASK') ? (string)FC_CRON_TASK : '';

			foreach ($this->model_setting_cron->getCrons() as $result) {
				if ($only !== '' ? $result['code'] === $only : $result['status'] && (strtotime('+1 ' . $result['cycle'], strtotime($result['date_modified'])) < (time() + 10))) {
					$this->model_setting_cron->editCron($result['cron_id']);

					$this->load->controller($result['action'], $result['cron_id'], $result['code'], $result['cycle'], $result['date_added'], $result['date_modified']);
				}
			}
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')");
		}
	}
}
