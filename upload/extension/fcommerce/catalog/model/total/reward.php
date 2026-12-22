<?php
namespace Fcommerce\Catalog\Model\Extension\Fcommerce\Total;
/**
 * Class Reward
 *
 * Can be called from $this->load->model('extension/fcommerce/total/reward');
 *
 * @package Fcommerce\Catalog\Model\Extension\Fcommerce\Total
 */
class Reward extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Total
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param array<int, float>                $taxes
	 * @param float                            $total
	 *
	 * @return void
	 */
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (isset($this->session->data['reward'])) {
			$this->load->language('extension/fcommerce/total/reward', 'reward');

			$points_total = 0;

			foreach ($this->cart->getProducts() as $product) {
				if ($product['points']) {
					$points_total += $product['points'];
				}
			}

			// Never more points than the products in the cart cost: the cart may have changed since they were chosen
			$reward = min((int)$this->session->data['reward'], $points_total);

			if ($reward > 0 && $reward <= $this->customer->getRewardPoints()) {
				$discount_total = 0;

				foreach ($this->cart->getProducts() as $product) {
					$discount = 0;

					if ($product['points'] && $points_total) {
						$discount = $product['total'] * ($reward / $points_total);

						if ($product['tax_class_id']) {
							$tax_rates = $this->tax->getRates($product['total'] - ($product['total'] - $discount), $product['tax_class_id']);

							foreach ($tax_rates as $tax_rate) {
								if ($tax_rate['type'] == 'P') {
									$tax_rate_id = (int)$tax_rate['tax_rate_id'];

									if (!isset($taxes[$tax_rate_id])) {
										$taxes[$tax_rate_id] = 0.0;
									}

									$taxes[$tax_rate_id] -= (float)$tax_rate['amount'];
								}
							}
						}
					}

					$discount_total += $discount;
				}

				$totals[] = [
					'extension'  => 'fcommerce',
					'code'       => 'reward',
					'title'      => sprintf($this->language->get('reward_text_reward'), -$reward),
					'value'      => -$discount_total,
					'sort_order' => (int)$this->config->get('total_reward_sort_order')
				];

				$total -= $discount_total;
			}
		}
	}

	/**
	 * Confirm
	 *
	 * @param array<string, mixed> $order_info
	 * @param array<string, mixed> $order_total
	 *
	 * @return int
	 */
	public function confirm(array $order_info, array $order_total): int {
		$fraud_status_id = $this->check($order_info, $order_total);

		if ($fraud_status_id) {
			return $fraud_status_id;
		}

		$this->load->language('extension/fcommerce/total/reward');

		$this->load->model('account/reward');

		$this->model_account_reward->addReward($order_info['customer_id'], $order_info['order_id'], sprintf($this->language->get('text_order_id'), (int)$order_info['order_id']), -$this->points($order_total));

		return 0;
	}

	/**
	 * The points used: the last number in brackets in the title, such as "Reward Points (-10)". The sign is ignored.
	 *
	 * @param array<string, mixed> $order_total
	 *
	 * @return int
	 */
	private function points(array $order_total): int {
		return preg_match_all('/\((-?\d+)\)/', (string)$order_total['title'], $match) ? abs((int)end($match[1])) : 0;
	}

	/**
	 * Check, without changing anything, that the customer still has the points
	 *
	 * @param array<string, mixed> $order_info
	 * @param array<string, mixed> $order_total
	 *
	 * @return int the fraud status, or 0
	 */
	public function check(array $order_info, array $order_total): int {
		// The points are the last number in brackets in the title, such as "Reward Points (-10)". The sign is ignored.
		$points = 0;

		if (preg_match_all('/\((-?\d+)\)/', (string)$order_total['title'], $match)) {
			$points = abs((int)end($match[1]));
		}

		if (!$order_info['customer_id'] || $points < 1) {
			return (int)$this->config->get('config_fraud_status_id');
		}

		// Called inside the checkout lock (model checkout/order addHistory), so the balance cannot change in between
		$this->load->model('account/reward');

		if ($this->model_account_reward->getRewardTotal($order_info['customer_id']) < $points) {
			return (int)$this->config->get('config_fraud_status_id');
		}

		return 0;
	}

	/**
	 * Unconfirm
	 *
	 * @param array<string, mixed> $order_info
	 *
	 * @return void
	 */
	public function unconfirm(array $order_info): void {
		$this->load->model('account/reward');

		$this->model_account_reward->deleteRewardsByOrderId($order_info['order_id']);
	}
}
