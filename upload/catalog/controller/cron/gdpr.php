<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Gdpr
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Gdpr extends \Fcommerce\System\Engine\Controller {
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
		// GDPR
		$this->load->model('account/gdpr');

		// Customer
		$this->load->model('account/customer');

		$results = $this->model_account_gdpr->getExpires();

		foreach ($results as $result) {
			$this->model_account_gdpr->editStatus($result['gdpr_id'], 3);

			$this->db->query("DELETE FROM `" . DB_PREFIX . "stock_wait` WHERE email = '" . $this->db->escape($result['email']) . "'");

			$customer_info = $this->model_account_customer->getCustomerByEmail($result['email']);

			if ($customer_info) {
				$this->model_account_customer->deleteCustomer($customer_info['customer_id']);
			}
		}
	}
}
