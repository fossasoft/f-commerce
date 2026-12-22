<?php
namespace Fcommerce\Catalog\Controller\Event;
/**
 * Class Order Guard
 *
 * Runs before every other event on checkout/order.addHistory, so order mails, statistics and the activity log
 * see the status the order will really get. It takes the checkout lock (kept until addHistory has finished) and
 * turns the status into the fraud status when stock, coupons, reward points or store credit no longer cover it.
 *
 * @package Fcommerce\Catalog\Controller\Event
 */
class OrderGuard extends \Fcommerce\System\Engine\Controller {
	/**
	 * Before checkout/order.addHistory
	 *
	 * @param string       $route
	 * @param array<mixed> $args order_id, order_status_id, comment, notify, override
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args): void {
		$this->load->model('checkout/order');

		// Throws when the lock is busy: the order is left as it was
		$this->model_checkout_order->lock();

		try {
			$args[1] = $this->model_checkout_order->decideStatus((int)($args[0] ?? 0), (int)($args[1] ?? 0), !empty($args[4]));
		} catch (\Throwable $e) {
			$this->model_checkout_order->releaseAll();

			throw $e;
		}
	}

	/**
	 * After checkout/order.addHistory: give back the lock taken before it
	 *
	 * @param string       $route
	 * @param array<mixed> $args
	 * @param mixed        $output
	 *
	 * @return void
	 */
	public function after(string &$route, array &$args, mixed &$output): void {
		$this->load->model('checkout/order');

		$this->model_checkout_order->unlock();
	}
}
