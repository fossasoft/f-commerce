<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Withdrawal
 *
 * Confirmations of withdrawals that could not be sent, for example because the mail server did not answer
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Withdrawal extends \Fcommerce\System\Engine\Controller {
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
		$this->load->model('account/withdrawal');

		$failed = 0;

		foreach ($this->model_account_withdrawal->getUnsent() as $withdrawal_id) {
			$withdrawal_info = $this->model_account_withdrawal->getWithdrawal($withdrawal_id);

			// This address had enough emails today
			if (!$withdrawal_info || !$this->model_account_withdrawal->isMailAllowed($withdrawal_info['email'])) {
				continue;
			}

			// One wrong address must not hold up the others, but a mail server that is down should not be asked fifty times
			if ($this->load->controller('mail/withdrawal', $withdrawal_id) !== true && ++$failed == 3) {
				break;
			}
		}
	}
}
