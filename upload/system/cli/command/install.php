<?php
namespace Fcommerce\System\Cli\Command;
use Fcommerce\System\Cli\Error;
/**
 * Class Install
 *
 * php fc install --url=... --name=... (the options of install/cli_install.php)
 *
 * Installs f-commerce from the command line instead of the browser installer. Passwords are read from the
 * FC_PASSWORD, FC_DB_PASSWORD and FC_SMTP_PASSWORD environment variables, so they do not end up in the shell history.
 *
 * @package Fcommerce\System\Cli\Command
 */
class Install extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Install f-commerce without the browser.',
			'single'   => true,
			'commands' => [
				'run' => ['Install f-commerce. Set the admin and database passwords in FC_PASSWORD and FC_DB_PASSWORD first.', '--url=<address> --name=<shop> --firstname=<name> --lastname=<name> --email=<email> --db_username=<user> --db_database=<name>', [
					'--username=<name>'  => 'Admin username. Default: admin.',
					'--language=<code>'  => 'en-gb (shops start in English; add other languages with language packs).',
					'--country=<XX>'     => 'Two letter country code.',
					'--currency=<XXX>'   => 'Shop currency code, such as EUR.',
					'--demo=<0|1>'       => 'Add the demo products.',
					'--db_hostname=<h>'  => 'Default: localhost.',
					'--db_port=<port>'   => 'Default: 3306.',
					'--db_prefix=<p>'    => 'Default: fc_.',
					'--db_driver=<d>'    => 'Default: mysqli.',
					'--smtp_hostname=<h>' => 'Mail server, to turn on email. Its password goes in FC_SMTP_PASSWORD.',
					'--smtp_security=<s>' => 'tls, ssl or none. Default: tls.',
					'--smtp_port=<port>' => 'Default: 587 for tls, 465 for ssl, 25 for none.',
					'--smtp_username=<u>' => 'Usually the full email address.'
				]]
			]
		];
	}

	public function run(): int {
		$root = $this->app->root();

		if (is_file($root . 'config.php') && filesize($root . 'config.php') > 0) {
			throw new Error('f-commerce is already installed here.');
		}

		if (!is_file($root . 'install/cli_install.php')) {
			throw new Error('The install folder is missing. Upload it from the release zip.');
		}

		$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . 'install/cli_install.php');

		foreach ($this->option as $name => $value) {
			if (in_array($name, ['path', 'admin', 'user', 'lang', 'format', 'fields', 'yes', 'quiet', 'no-color', 'debug', 'help'], true) || $value === true) {
				continue;
			}

			$command .= ' --' . $name . ' ' . escapeshellarg((string)$value);
		}

		passthru($command, $code);

		return (int)$code;
	}
}
