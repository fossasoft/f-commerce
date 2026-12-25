<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Import
 *
 * Deletes the files of product imports that nobody goes on with, and what is known about old ones
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Import extends \Fcommerce\System\Engine\Controller {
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
		(new \Fcommerce\System\Library\ProductImport($this->registry))->clean();
	}
}
