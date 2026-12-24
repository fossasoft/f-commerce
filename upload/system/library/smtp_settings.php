<?php
namespace Fcommerce\System\Library;
/**
 * Class SmtpSettings
 *
 * The mail server details of a shop: tidies them, checks them and sends a test message. The installer, its command
 * line version and System > Settings use it, so they follow the same rules.
 */
class SmtpSettings {
	/**
	 * Security of the connection => the usual port
	 */
	public const PORTS = ['tls' => 587, 'ssl' => 465, 'none' => 25];

	/**
	 * Clean
	 *
	 * People paste addresses such as ssl://smtp.example.com:465, so the parts go where they belong
	 *
	 * @param array<string, string> $data hostname, security, port, username, password
	 *
	 * @return array{hostname: string, security: string, port: string, username: string, password: string}
	 */
	public static function clean(array $data): array {
		$hostname = strtolower(trim((string)($data['hostname'] ?? '')));
		$security = (string)($data['security'] ?? '');
		$port = trim((string)($data['port'] ?? ''));

		if (preg_match('#^(tls|ssl|smtps?|tcp)://(.*)$#', $hostname, $match)) {
			$hostname = $match[2];
			$security = ['tls' => 'tls', 'ssl' => 'ssl', 'smtps' => 'ssl'][$match[1]] ?? $security;
		}

		$hostname = rtrim($hostname, '/');

		if (preg_match('/^([^:\[\]]+):(\d+)$/', $hostname, $match)) {
			$hostname = $match[1];
			$port = $match[2];
		}

		if (!isset(self::PORTS[$security])) {
			$security = 'tls';
		}

		return [
			'hostname' => $hostname,
			'security' => $security,
			'port'     => $port !== '' ? $port : (string)self::PORTS[$security],
			'username' => trim((string)($data['username'] ?? '')),
			'password' => (string)($data['password'] ?? '')
		];
	}

	/**
	 * Stored
	 *
	 * The details as the settings have them. A server without tls:// or ssl:// was saved without security.
	 *
	 * @param object $config
	 *
	 * @return array{hostname: string, security: string, port: string, username: string, password: string}
	 */
	public static function stored(object $config): array {
		$value = static fn (string $key): string => html_entity_decode((string)$config->get('config_mail_smtp_' . $key), ENT_QUOTES, 'UTF-8');

		return self::clean([
			'hostname' => $value('hostname'),
			'security' => $value('hostname') !== '' ? 'none' : 'tls',
			'port'     => $value('port'),
			'username' => $value('username'),
			'password' => $value('password')
		]);
	}

	/**
	 * Check
	 *
	 * @param array<string, string> $data from clean()
	 *
	 * @return string '' or what is wrong: hostname, port or password
	 */
	public static function check(array $data): string {
		if (strlen($data['hostname']) > 253 || !preg_match('/^([a-z0-9]([a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:.]+\])$/D', $data['hostname'])) {
			return 'hostname';
		}

		if (!ctype_digit($data['port']) || (int)$data['port'] < 1 || (int)$data['port'] > 65535) {
			return 'port';
		}

		if ($data['username'] !== '' && $data['password'] === '') {
			return 'password';
		}

		return '';
	}

	/**
	 * Address
	 *
	 * @param array<string, string> $data from clean()
	 *
	 * @return string such as tls://smtp.example.com, how the settings keep it
	 */
	public static function address(array $data): string {
		return ($data['security'] == 'none' || $data['hostname'] === '' ? '' : $data['security'] . '://') . $data['hostname'];
	}

	/**
	 * Settings
	 *
	 * @param array<string, string> $data from clean()
	 *
	 * @return array<string, string> the keys and values of the setting table, escaped like the settings form does
	 */
	public static function settings(array $data): array {
		return array_map(static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8'), [
			'config_mail_engine'        => 'smtp',
			'config_mail_smtp_hostname' => self::address($data),
			'config_mail_smtp_username' => $data['username'],
			'config_mail_smtp_password' => $data['password'],
			'config_mail_smtp_port'     => $data['port']
		]);
	}

	/**
	 * Test
	 *
	 * Sends a real message, the only way to know that the server takes the shop's address as the sender
	 *
	 * @param array<string, string> $data    from clean()
	 * @param string                $email   the shop's address: the sender and the receiver
	 * @param string                $sender
	 * @param string                $subject
	 * @param string                $text
	 * @param int                   $timeout seconds, the same as the shop's other emails
	 *
	 * @return string '' or what went wrong: connect, security, login, sender, recipient or message
	 */
	public static function test(array $data, string $email, string $sender, string $subject, string $text, int $timeout = 5): string {
		try {
			$mail = new Mail('smtp', [
				'smtp_hostname' => self::address($data),
				'smtp_username' => $data['username'],
				'smtp_password' => $data['password'],
				'smtp_port'     => (int)$data['port'],
				'smtp_timeout'  => $timeout,
				'max_attempts'  => 1
			]);

			$mail->setTo($email);
			$mail->setFrom($email);
			$mail->setSender($sender);
			$mail->setSubject($subject);
			$mail->setText($text);
			$mail->send();

			return '';
		} catch (\Throwable $e) {
			error_log('f-commerce mail test: ' . $e->getMessage());

			return match ($e->getCode()) {
				Mail\Smtp::ERROR_SECURITY  => 'security',
				Mail\Smtp::ERROR_LOGIN     => 'login',
				Mail\Smtp::ERROR_SENDER    => 'sender',
				Mail\Smtp::ERROR_RECIPIENT => 'recipient',
				Mail\Smtp::ERROR_MESSAGE   => 'message',
				default                    => 'connect'
			};
		}
	}
}
