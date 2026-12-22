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
	 * @return bool
	 */
	public function index(): bool {
		if (!defined('FC_CRON')) {
			return true;
		}

		// One run at a time, so two calls cannot handle the same subscription twice
		$lock = DB_PREFIX . 'cron';

		if (!(int)($this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 0) AS `ok`")->row['ok'] ?? 0)) {
			return true;
		}

		$health = new \Fcommerce\System\Library\ShopHealth($this->registry);

		try {
			$this->load->model('setting/cron');

			// Every task, subscriptions included, runs only when it is turned on and due
			// cron.php --task=<code>: only that task, now
			$only = defined('FC_CRON_TASK') ? (string)FC_CRON_TASK : '';

			if ($only === '') {
				$health->record('cron', 0, 'ok');
			}

			$failed = false;

			foreach ($this->model_setting_cron->getCrons() as $result) {
				if ($only !== '' ? $result['code'] === $only : $result['status'] && (strtotime('+1 ' . $result['cycle'], strtotime($result['date_modified'])) < (time() + 10))) {
					$this->model_setting_cron->editCron($result['cron_id']);

					$id = (int)$result['cron_id'];
					$health->record('cron_task', $id, 'running');

					try {
						$output = $this->load->controller($result['action'], $id, $result['code'], $result['cycle'], $result['date_added'], $result['date_modified']);

						if ($output instanceof \Throwable) {
							throw $output;
						}

						$health->record('cron_task', $id, 'ok');
					} catch (\Throwable $e) {
						$health->record('cron_task', $id, 'failed');
						$this->log->write('Scheduled task ' . $result['code'] . ': ' . $e->getMessage());
						$failed = true;
					}
				}
			}

			if ($failed) {
				$this->response->addHeader('HTTP/1.1 500 Internal Server Error');
			}

			return !$failed;
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')");
		}
	}
}
