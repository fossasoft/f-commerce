<?php
namespace Fcommerce\Catalog\Controller\Cron;

use Fcommerce\System\Library\Import\Schedule;

/**
 * Class ImportAuto
 *
 * Fetches the files of suppliers and imports them, see Catalog > Import
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class ImportAuto extends \Fcommerce\System\Engine\Controller {
	/**
	 * How long it works at a time: other tasks wait for it
	 */
	private const SECONDS = 600;

	/**
	 * Index
	 *
	 * @param int    $cron_id
	 * @param string $code
	 * @param string $cycle
	 * @param string $date_added
	 * @param string $date_modified
	 *
	 * @return void
	 */
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		if (!Schedule::waits($this->db)) {
			return;
		}

		$admin = \Fcommerce\System\Library\BackOffice::open($this->registry);

		if (!$admin->get('feature')->on('product_import_auto')) {
			return;
		}

		$seconds = self::SECONDS;

		// Called over the web: what a server allows
		if (PHP_SAPI != 'cli') {
			ignore_user_abort(true);

			$seconds = @set_time_limit($seconds + 120) ? 240 : max(5, (int)((int)ini_get('max_execution_time') * 0.5));
		}

		if (!(new Schedule($admin))->work(microtime(true) + $seconds)) {
			// Go on as soon as somebody calls the tasks again, not in an hour
			$this->db->query("UPDATE `" . DB_PREFIX . "cron` SET `date_modified` = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE `cron_id` = '" . $cron_id . "'");
		}
	}
}
