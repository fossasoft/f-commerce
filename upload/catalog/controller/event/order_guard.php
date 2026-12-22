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
	 * @var array<int, bool> orders that did not get the status that was asked for
	 */
	private static array $held = [];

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
			$order_status_id = $this->model_checkout_order->decideStatus((int)($args[0] ?? 0), (int)($args[1] ?? 0), !empty($args[4]));

			if ($order_status_id != (int)($args[1] ?? 0)) {
				self::$held[(int)($args[0] ?? 0)] = true;
			}

			$args[1] = $order_status_id;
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

		$order_id = (int)($args[0] ?? 0);

		if ($output && isset(self::$held[$order_id])) {
			unset(self::$held[$order_id]);

			// Why, for the shop only: the buyer may have paid already
			$this->load->language('checkout/order', 'held', 'en-gb');
			$this->load->language('checkout/order', 'held', (string)$this->config->get('config_language_admin'));

			$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = '" . $order_id . "', `order_status_id` = '" . (int)$args[1] . "', `notify` = '0', `comment` = '" . $this->db->escape($this->language->get('held_text_held')) . "', `date_added` = NOW()");
		}
	}
}
