<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Legal
 *
 * Deletes answers about cookies that are old, and texts that no order and no answer has any more
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Legal extends \Fcommerce\System\Engine\Controller {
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
		$library = new \Fcommerce\System\Library\Legal($this->registry);

		$this->load->model('account/cookie');

		$this->load->model('setting/store');

		foreach ([0, ...array_map('intval', array_column($this->model_setting_store->getStores(), 'store_id'))] as $store_id) {
			$this->model_account_cookie->deleteOld((int)$library->setting('legal_cookie_months', $store_id) ?: 24, $store_id);
		}

		$library->clean();
	}
}
