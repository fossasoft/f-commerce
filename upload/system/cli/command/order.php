<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Cli\Output;
/**
 * Class Order
 *
 * php fc order list | get | history | status | statuses
 *
 * @package Fcommerce\System\Cli\Command
 */
class Order extends \Fcommerce\System\Cli\Resource {
	public static function describe(): array {
		return [
			'summary'  => 'Orders: list, show and change their status.',
			'commands' => [
				'list'     => ['List orders.', '', self::listOptions() + ['--status=<id>' => 'With this status.', '--customer=<id>' => 'Of this customer.', '--email=<email>' => 'Of this email address.', '--from=<date>' => 'Placed on or after.', '--to=<date>' => 'Placed on or before.']],
				'get'      => ['Show an order.', '<id>'],
				'history'  => ['Show the status changes of an order.', '<id>'],
				'status'   => ['Give an order a new status, as the order page in the admin does: stock, coupons and points follow.', '<id> <status>', ['--comment=<text>' => 'A note in the history.', '--notify' => 'Email the customer.', '--override' => 'Skip the fraud checks.']],
				'statuses' => ['List the order statuses.']
			]
		];
	}

	public function list(): void {
		$this->can('access', 'sale/order');

		$query = [];

		foreach (['status' => 'status_id', 'customer' => 'customer_id', 'email' => 'email', 'from' => 'date_from', 'to' => 'date_to'] as $option => $key) {
			if ($this->option($option) !== null) {
				$query[$key] = (string)$this->option($option);
			}
		}

		[$data, $meta] = $this->listing($this->kernel()->model('rest/order'), $query);

		$rows = [];

		foreach ($data as $item) {
			$rows[] = ['id' => $item['id'], 'date' => $item['date_added'], 'customer' => trim($item['customer']['firstname'] . ' ' . $item['customer']['lastname']), 'email' => $item['customer']['email'], 'status' => $item['status'], 'total' => $item['total'] . ' ' . $item['currency']] + $item;
		}

		$this->out()->rows($rows, $this->fields($this->out()->format == 'table' ? ['id', 'date', 'customer', 'status', 'total'] : []));
		$this->footer($meta, count($rows));
	}

	public function get(): void {
		$this->can('access', 'sale/order');

		$this->show($this->kernel()->model('rest/order')->get((int)$this->arg(0, 'id'))['data']);
	}

	public function history(): void {
		$this->can('access', 'sale/order');

		$this->out()->rows($this->kernel()->model('rest/order')->history((int)$this->arg(0, 'id'))['data'], $this->fields());
	}

	public function status(): void {
		$this->can('modify', 'sale/order');

		$id = (int)$this->arg(0, 'id');
		$status = $this->arg(1, 'status');

		$status_id = $this->statusId($status);

		$result = $this->kernel()->model('rest/order')->addHistory($id, [
			'status_id' => $status_id,
			'comment'   => (string)$this->option('comment', ''),
			'notify'    => $this->flag('notify'),
			'override'  => $this->flag('override')
		]);

		$now = $result['data']['status'] ?? '';

		if ((int)($result['data']['status_id'] ?? 0) !== $status_id) {
			$this->out()->warning('Order ' . $id . ' got the status ' . $now . ' instead (stock, coupon, points or credit no longer cover it, or a fraud check).');

			return;
		}

		$this->out()->success('Order ' . $id . ' is now ' . $now . '.');
	}

	public function statuses(): void {
		$rows = [];

		foreach ($this->kernel()->db()->query("SELECT `order_status_id`, `name` FROM `" . DB_PREFIX . "order_status` WHERE `language_id` = '" . (int)$this->kernel()->config()->get('config_language_id') . "' ORDER BY `order_status_id`")->rows as $row) {
			$rows[] = ['id' => $row['order_status_id'], 'name' => Output::plain($row['name'])];
		}

		$this->out()->rows($rows, $this->fields(['id', 'name']));
	}

	/**
	 * An order status by id or name
	 */
	private function statusId(string $status): int {
		foreach ($this->kernel()->db()->query("SELECT `order_status_id`, `name` FROM `" . DB_PREFIX . "order_status`")->rows as $row) {
			if ((string)$row['order_status_id'] === $status || strcasecmp(Output::plain($row['name']), $status) === 0) {
				return (int)$row['order_status_id'];
			}
		}

		throw new Error('There is no order status ' . $status . '. See: php fc order statuses');
	}
}
