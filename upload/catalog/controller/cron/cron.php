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

		// cron.php --task=<code>: only that task, now
		$only = defined('FC_CRON_TASK') ? (string)FC_CRON_TASK : '';

		// One full run at a time. A single task only waits for itself, so a long one can have its own crontab line
		if ($only === '' && !$this->lock('cron')) {
			return true;
		}

		$health = new \Fcommerce\System\Library\ShopHealth($this->registry);

		try {
			$this->load->model('setting/cron');

			// Every task, subscriptions included, runs only when it is turned on and due
			if ($only === '') {
				$health->record('cron', 0, 'ok');
			}

			$failed = false;

			foreach ($this->model_setting_cron->getCrons() as $result) {
				if ($only !== '' ? $result['code'] === $only : $result['status'] && (strtotime('+1 ' . $result['cycle'], strtotime($result['date_modified'])) < (time() + 10))) {
					$id = (int)$result['cron_id'];

					// The same task never runs twice at once, so two calls cannot handle the same subscription twice
					if (!$this->lock('cron.' . $id)) {
						continue;
					}

					$this->model_setting_cron->editCron($id);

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
					} finally {
						$this->unlock('cron.' . $id);
					}
				}
			}

			if ($failed) {
				$this->response->addHeader('HTTP/1.1 500 Internal Server Error');
			}

			return !$failed;
		} finally {
			if ($only === '') {
				$this->unlock('cron');
			}
		}
	}

	/**
	 * Lock
	 *
	 * @param string $name
	 *
	 * @return bool false when another run holds it
	 */
	private function lock(string $name): bool {
		return (bool)(int)($this->db->query("SELECT GET_LOCK('" . $this->db->escape(DB_PREFIX . $name) . "', 0) AS `ok`")->row['ok'] ?? 0);
	}

	/**
	 * Unlock
	 *
	 * @param string $name
	 *
	 * @return void
	 */
	private function unlock(string $name): void {
		$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape(DB_PREFIX . $name) . "')");
	}
}
