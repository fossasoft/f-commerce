<?php
/**
 * f-commerce command line installer.
 *
 * php install/cli_install.php --url https://shop.example/ --name "My shop" --firstname Anna --lastname Smith \
 *     --email anna@example.com --db_username shop --db_database shop
 *
 * Passwords are read from the environment, so they do not show up in the process list:
 *   FC_PASSWORD     admin password, at least 10 characters
 *   FC_DB_PASSWORD  database password
 *   FC_SMTP_PASSWORD  mail server password, with --smtp_hostname
 *
 * Options: --username admin --country GR --currency EUR --demo 1 (English only: add other languages with language packs afterwards)
 *          --db_driver mysqli --db_hostname localhost --db_port 3306 --db_prefix fc_
 *          --db_ssl_key, --db_ssl_cert, --db_ssl_ca
 *          --smtp_hostname smtp.example.com --smtp_security tls --smtp_port 587 --smtp_username anna@example.com
 *          (security is tls, ssl or none; a test message goes to --email. Without them, add the mail server later in
 *          System > Settings > Mail)
 */
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

define('DIR_FCOMMERCE', str_replace('\\', '/', realpath(__DIR__ . '/..')) . '/');
define('DIR_SYSTEM', DIR_FCOMMERCE . 'system/');

require_once(DIR_SYSTEM . 'library/db.php');
require_once(DIR_SYSTEM . 'library/db/mysqli.php');
require_once(DIR_SYSTEM . 'library/db/pdo.php');
require_once(DIR_SYSTEM . 'library/mail.php');
require_once(DIR_SYSTEM . 'library/mail/smtp.php');
require_once(DIR_SYSTEM . 'library/smtp_settings.php');
require_once(DIR_SYSTEM . 'helper/db_schema.php');
require_once(__DIR__ . '/setup.php');

function fail(string $message): never {
	fwrite(STDERR, 'Error: ' . $message . PHP_EOL);
	exit(1);
}

if (!Setup::requirements()['php']) {
	fail('f-commerce requires PHP ' . FC_MIN_PHP_VERSION . ' or newer.');
}

$option = [
	'url'         => '',
	'name'        => '',
	'firstname'   => '',
	'lastname'    => '',
	'email'       => '',
	'username'    => 'admin',
	'country'     => 'GR',
	'currency'    => 'EUR',
	'language'    => 'en-gb',
	'demo'        => '0',
	'db_driver'   => 'mysqli',
	'db_hostname' => 'localhost',
	'db_username' => '',
	'db_database' => '',
	'db_port'     => '3306',
	'db_prefix'   => 'fc_',
	'db_ssl_key'  => '',
	'db_ssl_cert' => '',
	'db_ssl_ca'   => '',
	'smtp_hostname' => '',
	'smtp_security' => 'tls',
	'smtp_port'     => '',
	'smtp_username' => ''
];

$given = getopt('', array_map(fn (string $key): string => $key . ':', array_keys($option)));

foreach ($given ?: [] as $key => $value) {
	$option[$key] = is_array($value) ? (string)end($value) : (string)$value;
}

$option['db_password'] = (string)getenv('FC_DB_PASSWORD');
$password = (string)getenv('FC_PASSWORD');

if (Setup::configured() && !Setup::pending()) {
	fail('this shop is already installed.');
}

foreach (['url', 'name', 'firstname', 'lastname', 'email', 'db_username', 'db_database'] as $key) {
	if (trim($option[$key]) === '') {
		fail('--' . $key . ' is required.');
	}
}

if (!isset(Setup::languages()[$option['language']])) {
	fail('shops are installed in English. Add other languages with language packs afterwards: Extensions > Installer, then Extensions > Extensions > Languages.');
}

if (!filter_var($option['url'], FILTER_VALIDATE_URL)) {
	fail('--url must be a full address, such as https://shop.example/');
}

if (!filter_var($option['email'], FILTER_VALIDATE_EMAIL)) {
	fail('--email is not valid.');
}

if (strlen($password) < 10 || strlen($password) > 72) {
	fail('set FC_PASSWORD to a password with 10 to 72 characters.');
}

if (!preg_match('/^[a-z][a-z0-9_]{0,19}$/', $option['db_prefix'])) {
	fail('--db_prefix can use small letters, numbers and _.');
}

$mail = [];

if (trim($option['smtp_hostname']) !== '') {
	if (!isset(\Fcommerce\System\Library\SmtpSettings::PORTS[$option['smtp_security']])) {
		fail('--smtp_security must be tls, ssl or none.');
	}

	$mail = \Fcommerce\System\Library\SmtpSettings::clean([
		'hostname' => $option['smtp_hostname'],
		'security' => $option['smtp_security'],
		'port'     => $option['smtp_port'],
		'username' => $option['smtp_username'],
		'password' => (string)getenv('FC_SMTP_PASSWORD')
	]);

	if ($error = \Fcommerce\System\Library\SmtpSettings::check($mail)) {
		fail($error == 'password' ? 'set FC_SMTP_PASSWORD to the password of the mail account.' : '--smtp_' . $error . ' is not valid.');
	}
}

$failed = array_keys(array_filter(Setup::requirements() + Setup::folders(), fn (bool $ok): bool => !$ok));

if ($failed) {
	fail('this server is missing: ' . implode(', ', $failed));
}

if ($error = Setup::test($option)) {
	$_ = [];
	require(__DIR__ . '/language/en-gb/install/setup.php');
	fail($_[$error]);
}

$handle = fopen(Setup::seed($option['language']), 'r');
$country_id = 0;

while (($line = fgets($handle)) !== false) {
	if (preg_match('/^(?:VALUES)?\s*\((\d+), \'' . preg_quote(strtoupper($option['country']), '/') . '\', \'[A-Z]{3}\'/', $line, $match)) {
		$country_id = (int)$match[1];
		break;
	}
}

fclose($handle);

if (!$country_id || !isset(Setup::currencies()[$option['currency']])) {
	fail('use a two letter --country, and a currency code from the shop list, such as EUR.');
}

$shop = array_map(fn (string $value): string => htmlspecialchars(trim($value), ENT_COMPAT, 'UTF-8'), $option);
$shop['password'] = $password;
$shop['country_id'] = $country_id;

try {
	Setup::install($option, $shop, Setup::begin());

	foreach (Setup::config($option, rtrim($option['url'], '/') . '/') as $file => $content) {
		if (!Setup::write(DIR_FCOMMERCE . $file, $content)) {
			fail('could not write ' . $file . '. Make the folder writable and run this again.');
		}
	}

	Setup::finish();
} catch (Throwable $e) {
	fail($e->getMessage() == 'tables' ? 'this database already has a shop with the prefix ' . $option['db_prefix'] . '. Nothing was changed.' : $e->getMessage());
}

// The shop is ready by now, so a mail server that does not answer is a warning
if ($mail) {
	try {
		$error = \Fcommerce\System\Library\SmtpSettings::test($mail, $option['email'], $option['name'], $option['name'] . ' can send email', 'This is a test message from your new shop.');

		if (!$error) {
			Setup::mail(Setup::connect($option), $option['db_prefix'], $mail);
		}
	} catch (Throwable $e) {
		$error = 'connect';
	}

	echo $error ? 'Email: off, the test failed (' . $error . '). Add the mail server in System > Settings > Mail.' . PHP_EOL : 'Email: a test message went to ' . $option['email'] . PHP_EOL;
}

echo 'Shop:  ' . rtrim($option['url'], '/') . '/' . PHP_EOL;
echo 'Admin: ' . rtrim($option['url'], '/') . '/admin/' . PHP_EOL;
echo 'Delete the install folder now.' . PHP_EOL;
