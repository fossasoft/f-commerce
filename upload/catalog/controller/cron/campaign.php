<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Campaign
 *
 * Sale prices of campaigns for products that changed without the admin, such as in an import
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Campaign extends \Fcommerce\System\Engine\Controller {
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
		(new \Fcommerce\System\Library\Campaign($this->registry))->refresh();
	}
}
