<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
use Fcommerce\System\Cli\Output;
/**
 * Class User
 *
 * php fc user list | get | create | update | delete | reset-password | unlock | groups
 *
 * Changes go through the admin's own user form, so the same rules apply: password strength, unique names and
 * emails, and nobody can give rights they do not have themselves.
 *
 * @package Fcommerce\System\Cli\Command
 */
class User extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		$fields = [
			'--firstname=<name>' => 'First name.',
			'--lastname=<name>'  => 'Last name.',
			'--group=<group>'    => 'User group, by id or name. Default for new users: Administrator.',
			'--status=<0|1>'     => 'Turned on (1) or off (0). Default for new users: 1.'
		];

		return [
			'summary'  => 'Admin users: list, add, change, delete, reset passwords and unlock.',
			'commands' => [
				'list'           => ['List the admin users.'],
				'get'            => ['Show one admin user.', '<user>'],
				'create'         => ['Add an admin user. Without --password a strong password is made and shown once.', '<username> <email>', $fields + ['--password=<password>' => 'The password, or - to read it from standard input.']],
				'update'         => ['Change an admin user.', '<user>', $fields + ['--email=<email>' => 'New email address.', '--username=<name>' => 'New username.']],
				'delete'         => ['Delete an admin user.', '<user>', ['--yes' => 'Do not ask first.']],
				'reset-password' => ['Give an admin user a new password. Without --password a strong password is made and shown once.', '<user>', ['--password=<password>' => 'The password, or - to read it from standard input.']],
				'unlock'         => ['Clear failed logins and two-factor tries, so a locked out user can log in again.', '<user>'],
				'groups'         => ['List the user groups.']
			]
		];
	}

	public function list(): void {
		$rows = [];

		foreach ($this->kernel()->db()->query("SELECT `u`.`user_id`, `u`.`username`, `u`.`email`, `u`.`firstname`, `u`.`lastname`, `g`.`name` AS `group`, `u`.`status`, `u`.`date_added` FROM `" . DB_PREFIX . "user` `u` LEFT JOIN `" . DB_PREFIX . "user_group` `g` ON (`u`.`user_group_id` = `g`.`user_group_id`) ORDER BY `u`.`user_id`")->rows as $row) {
			$rows[] = $this->row($row);
		}

		$this->out()->rows($rows, $this->fields(['user_id', 'username', 'email', 'group', 'status']));
	}

	public function get(): void {
		$user = $this->find($this->arg(0, 'user'));

		$group = $this->kernel()->model('user/user_group')->getUserGroup((int)$user['user_group_id']);

		$this->out()->item($this->row([
			'user_id'    => $user['user_id'],
			'username'   => $user['username'],
			'email'      => $user['email'],
			'firstname'  => $user['firstname'],
			'lastname'   => $user['lastname'],
			'group'      => $group['name'] ?? '',
			'status'     => $user['status'],
			'date_added' => $user['date_added']
		]), $this->fields());
	}

	public function create(): void {
		$username = $this->arg(0, 'username');
		$email = $this->arg(1, 'email');

		[$password, $made] = $this->password();

		$json = $this->kernel()->controller('user/user.save', [], [
			'user_id'       => 0,
			'username'      => $username,
			'email'         => $email,
			'firstname'     => (string)$this->option('firstname', $username),
			'lastname'      => (string)$this->option('lastname', '-'),
			'user_group_id' => $this->group((string)$this->option('group', 'Administrator')),
			'image'         => '',
			'password'      => $password,
			'confirm'       => $password,
			'status'        => (int)$this->option('status', 1)
		]);

		$this->out()->success('Admin user ' . $username . ' added with id ' . (int)($json['user_id'] ?? 0) . '.');

		if ($made) {
			$this->out()->line('Password: ' . $password);
		}
	}

	public function update(): void {
		$user = $this->find($this->arg(0, 'user'));

		$plain = static fn ($text): string => html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');

		$this->kernel()->controller('user/user.save', [], [
			'user_id'       => (int)$user['user_id'],
			'username'      => (string)$this->option('username', $plain($user['username'])),
			'email'         => (string)$this->option('email', $plain($user['email'])),
			'firstname'     => (string)$this->option('firstname', $plain($user['firstname'])),
			'lastname'      => (string)$this->option('lastname', $plain($user['lastname'])),
			'user_group_id' => $this->option('group') !== null ? $this->group((string)$this->option('group')) : (int)$user['user_group_id'],
			'image'         => $plain($user['image']),
			'password'      => '',
			'confirm'       => '',
			'status'        => (int)$this->option('status', $user['status'])
		]);

		$this->out()->success('Admin user ' . $plain($user['username']) . ' saved.');
	}

	public function delete(): void {
		$user = $this->find($this->arg(0, 'user'));

		$this->out()->confirm('Delete the admin user ' . Output::plain($user['username']) . '?', $this->yes());

		$this->kernel()->controller('user/user.delete', [], ['selected' => [(int)$user['user_id']]]);

		$this->out()->success('Admin user ' . Output::plain($user['username']) . ' deleted.');
	}

	public function resetPassword(): void {
		$user = $this->find($this->arg(0, 'user'));

		[$password, $made] = $this->password();

		$plain = static fn ($text): string => html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');

		$this->kernel()->controller('user/user.save', [], [
			'user_id'       => (int)$user['user_id'],
			'username'      => $plain($user['username']),
			'email'         => $plain($user['email']),
			'firstname'     => $plain($user['firstname']),
			'lastname'      => $plain($user['lastname']),
			'user_group_id' => (int)$user['user_group_id'],
			'image'         => $plain($user['image']),
			'password'      => $password,
			'confirm'       => $password,
			'status'        => (int)$user['status']
		]);

		$this->out()->success('New password saved for ' . $plain($user['username']) . '.');

		if ($made) {
			$this->out()->line('Password: ' . $password);
		}
	}

	public function unlock(): void {
		$user = $this->find($this->arg(0, 'user'));
		$db = $this->kernel()->db();

		$db->query("DELETE FROM `" . DB_PREFIX . "user_login_attempt` WHERE `username` = '" . $db->escape(fc_substr(fc_strtolower(html_entity_decode((string)$user['username'], ENT_QUOTES, 'UTF-8')), 0, 64)) . "' OR `username` = '" . $db->escape(fc_substr(fc_strtolower((string)$user['username']), 0, 64)) . "'");

		$attempts = $db->countAffected();

		$this->kernel()->model('user/user')->editAuthorizeTotalByUserId((int)$user['user_id'], 0);

		$this->out()->success(Output::plain($user['username']) . ' can log in again (' . $attempts . ' failed logins cleared, two-factor tries reset).');
	}

	public function groups(): void {
		$rows = [];

		foreach ($this->kernel()->model('user/user_group')->getUserGroups() as $group) {
			$permission = json_decode((string)($group['permission'] ?? ''), true);

			$rows[] = [
				'user_group_id' => $group['user_group_id'],
				'name'          => Output::plain($group['name']),
				'access'        => count((array)($permission['access'] ?? [])),
				'modify'        => count((array)($permission['modify'] ?? [])),
				'users'         => $this->kernel()->model('user/user')->getTotalUsersByGroupId((int)$group['user_group_id'])
			];
		}

		$this->out()->rows($rows, $this->fields(['user_group_id', 'name', 'access', 'modify', 'users']));
	}

	/**
	 * A user by id, username or email
	 *
	 * @return array<string, mixed>
	 */
	private function find(string $who): array {
		$model = $this->kernel()->model('user/user');

		$user = ctype_digit($who) ? $model->getUser((int)$who) : [];

		if (!$user) {
			$user = $model->getUserByUsername($who) ?: $model->getUserByEmail($who);
		}

		if (!$user) {
			throw new Error('There is no admin user ' . $who . '.');
		}

		return $user;
	}

	/**
	 * A user group id, by id or name
	 */
	private function group(string $group): int {
		foreach ($this->kernel()->model('user/user_group')->getUserGroups() as $item) {
			if ((string)$item['user_group_id'] === $group || strcasecmp(Output::plain($item['name']), $group) === 0) {
				return (int)$item['user_group_id'];
			}
		}

		throw new Error('There is no user group ' . $group . '. See: php fc user groups');
	}

	/**
	 * The password from --password, standard input, or a new strong one
	 *
	 * @return array{0: string, 1: bool} the password, and whether it was made here
	 */
	private function password(): array {
		$password = $this->option('password');

		if ($password === '-') {
			return [rtrim((string)fgets(STDIN), "\r\n"), false];
		}

		if (is_string($password) && $password !== '') {
			return [$password, false];
		}

		// Upper and lower case, a number and a symbol, so every password rule the shop may have is met
		$sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#%+=?'];
		$all = implode('', $sets);
		$chars = [];

		foreach ($sets as $set) {
			$chars[] = $set[random_int(0, strlen($set) - 1)];
		}

		while (count($chars) < 20) {
			$chars[] = $all[random_int(0, strlen($all) - 1)];
		}

		for ($i = count($chars) - 1; $i > 0; $i--) {
			$j = random_int(0, $i);
			[$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
		}

		return [implode('', $chars), true];
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $row): array {
		foreach ($row as $key => $value) {
			if (is_string($value)) {
				$row[$key] = Output::plain($value);
			}
		}

		$row['status'] = $row['status'] ? 'on' : 'off';

		return $row;
	}
}
