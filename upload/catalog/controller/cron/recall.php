<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Recall
 *
 * Emails about recalls that are still to be sent: somebody closed the page, or the mail server did not answer
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Recall extends \Fcommerce\System\Engine\Controller {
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
		(new \Fcommerce\System\Library\Recall($this->registry))->send(0, 200);
	}
}
