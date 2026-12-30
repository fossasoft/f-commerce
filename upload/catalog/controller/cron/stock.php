<?php
namespace Fcommerce\Catalog\Controller\Cron;

/** Hourly stock reminders. Expired personal data is removed even when email is off. */
class Stock extends \Fcommerce\System\Engine\Controller {
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		$stock = new \Fcommerce\System\Library\StockAlert($this->registry);
		$stock->waiting();

		if ($this->feature->on('low_stock')) {
			$stock->digest();
		}
	}
}
