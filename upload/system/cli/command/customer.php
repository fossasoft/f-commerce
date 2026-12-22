<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class Customer
 *
 * php fc customer list | get | create | update | delete
 *
 * @package Fcommerce\System\Cli\Command
 */
class Customer extends \Fcommerce\System\Cli\Resource {
	private const FIELDS = ['firstname', 'lastname', 'email', 'telephone', 'password', 'newsletter', 'status', 'safe', 'commenter', 'store_id', 'customer_group_id', 'language'];

	public static function describe(): array {
		$fields = [
			'--json=<file|->'     => 'All fields as JSON, the same as the REST API takes (POST /v1/customers).',
			'--<field>=<value>'   => 'Fields: ' . implode(', ', self::FIELDS) . '.'
		];

		return [
			'summary'  => 'Customers: list, show, add, change and delete.',
			'commands' => [
				'list'   => ['List customers.', '', self::listOptions() + ['--search=<text>' => 'Name or email contains.', '--email=<email>' => 'Exact email.', '--group=<id>' => 'In this customer group.', '--status=<0|1>' => 'On or off.']],
				'get'    => ['Show a customer.', '<id|email>'],
				'create' => ['Add a customer. Needs firstname, lastname and email. Without a password they set one with "forgotten password".', '', $fields],
				'update' => ['Change the fields given, keep the rest.', '<id|email>', $fields],
				'delete' => ['Delete a customer.', '<id|email>', ['--yes' => 'Do not ask first.']]
			]
		];
	}

	public function list(): void {
		$this->can('access', 'customer/customer');

		$query = [];

		foreach (['search' => 'search', 'email' => 'email', 'group' => 'customer_group_id', 'status' => 'status'] as $option => $key) {
			if ($this->option($option) !== null) {
				$query[$key] = (string)$this->option($option);
			}
		}

		[$data, $meta] = $this->listing($this->kernel()->model('rest/customer'), $query);

		$rows = [];

		foreach ($data as $item) {
			$rows[] = ['id' => $item['id'], 'name' => trim($item['firstname'] . ' ' . $item['lastname']), 'email' => $item['email'], 'status' => $item['status'] ? 'on' : 'off', 'date' => $item['date_added'] ?? ''] + $item;
		}

		$this->out()->rows($rows, $this->fields($this->out()->format == 'table' ? ['id', 'name', 'email', 'status', 'date'] : []));
		$this->footer($meta, count($rows));
	}

	public function get(): void {
		$this->can('access', 'customer/customer');

		$this->show($this->kernel()->model('rest/customer')->get($this->id($this->arg(0, 'id|email')))['data']);
	}

	public function create(): void {
		$this->can('modify', 'customer/customer');

		$result = $this->kernel()->model('rest/customer')->create($this->body(self::FIELDS));

		$this->out()->success('Customer ' . $result['data']['id'] . ' added.');
	}

	public function update(): void {
		$this->can('modify', 'customer/customer');

		$id = $this->id($this->arg(0, 'id|email'));

		$body = $this->body(self::FIELDS);

		if (!$body) {
			throw new Error('Nothing to change. Give --json or fields such as --status=0.');
		}

		$this->kernel()->model('rest/customer')->update($id, $body);

		$this->out()->success('Customer ' . $id . ' saved.');
	}

	public function delete(): void {
		$this->can('modify', 'customer/customer');

		$id = $this->id($this->arg(0, 'id|email'));

		$this->out()->confirm('Delete customer ' . $id . ' and their addresses, history and rewards?', $this->yes());

		$this->kernel()->model('rest/customer')->delete($id);

		$this->out()->success('Customer ' . $id . ' deleted.');
	}

	/**
	 * A customer id from an id or an email address
	 */
	private function id(string $who): int {
		if (ctype_digit($who)) {
			return (int)$who;
		}

		$customer = $this->kernel()->model('customer/customer')->getCustomerByEmail($who);

		if (!$customer) {
			throw new Error('There is no customer ' . $who . '.');
		}

		return (int)$customer['customer_id'];
	}
}
