<?php
require_once __DIR__ . '/../system/requirements.php';
require_once __DIR__ . '/../system/helper/currency_seed.php';

/**
 * f-commerce setup.
 *
 * Shared by the web installer and cli_install.php, so both follow the same rules:
 * existing tables are never dropped, and an interrupted install can continue.
 */
class Setup {
	private const PENDING = 'install-pending.php';
	private const CODE = 'install-code.php';
	private const MAIL = 'install-mail.php';

	/**
	 * Seed tables that only hold demo content.
	 */
	private const DEMO = [
		'attribute', 'attribute_description', 'attribute_group', 'attribute_group_description', 'banner', 'banner_image', 'category', 'category_description', 'category_path', 'category_to_store', 'coupon', 'custom_field', 'custom_field_customer_group', 'custom_field_description', 'custom_field_value', 'custom_field_value_description', 'manufacturer', 'manufacturer_to_store', 'module', 'option', 'option_description', 'option_value', 'option_value_description', 'product', 'product_attribute', 'product_description', 'product_discount', 'product_image', 'product_option', 'product_option_value', 'product_related', 'product_reward', 'product_to_category', 'product_to_store', 'subscription_plan', 'subscription_plan_description'
	];

	/**
	 * Folder for the two small setup files. Null when nothing is writable.
	 */
	public static function folder(): ?string {
		foreach ([DIR_SYSTEM . 'storage/', DIR_FCOMMERCE . 'install/'] as $folder) {
			if (is_dir($folder) && is_writable($folder)) {
				return $folder;
			}
		}

		return null;
	}

	private static function read(string $name): string {
		foreach ([DIR_SYSTEM . 'storage/', DIR_FCOMMERCE . 'install/'] as $folder) {
			if (is_file($folder . $name)) {
				$lines = file($folder . $name, FILE_IGNORE_NEW_LINES);

				return trim($lines[1] ?? '');
			}
		}

		return '';
	}

	/**
	 * The first line stops PHP, so the content is never shown over the web.
	 */
	private static function store(string $name, string $value): void {
		$folder = self::folder();

		if (!$folder || !self::write($folder . $name, "<?php exit; ?>\n" . $value . "\n")) {
			throw new \RuntimeException('storage');
		}
	}

	private static function remove(string $name): void {
		foreach ([DIR_SYSTEM . 'storage/', DIR_FCOMMERCE . 'install/'] as $folder) {
			if (is_file($folder . $name)) {
				unlink($folder . $name);
			}
		}
	}

	/**
	 * Write to a temporary file first, so a crash never leaves half a file.
	 */
	public static function write(string $file, string $content): bool {
		$temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

		if (@file_put_contents($temp, $content, LOCK_EX) === strlen($content)) {
			@chmod($temp, 0640);

			if (@rename($temp, $file)) {
				return true;
			}
		}

		if (is_file($temp)) {
			@unlink($temp);
		}

		// The folder can be read only while an existing empty file is writable
		return is_file($file) && is_writable($file) && @file_put_contents($file, $content, LOCK_EX) === strlen($content);
	}

	/**
	 * Setup code: proves that the visitor can read files on this server.
	 */
	public static function code(): string {
		$code = self::read(self::CODE);

		if (!$code) {
			$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

			for ($i = 0; $i < 10; $i++) {
				$code .= ($i == 5 ? '-' : '') . $letters[random_int(0, strlen($letters) - 1)];
			}

			self::store(self::CODE, $code);
		}

		return $code;
	}

	public static function codeFile(): string {
		return str_replace(DIR_FCOMMERCE, '', (string)self::folder()) . self::CODE;
	}

	public static function pass(string $code): string {
		return hash_hmac('sha256', 'f-commerce setup', $code);
	}

	/**
	 * Install id while an install is open, empty string otherwise.
	 */
	public static function pending(): string {
		return self::read(self::PENDING);
	}

	public static function begin(): string {
		$id = self::pending() ?: bin2hex(random_bytes(16));

		self::store(self::PENDING, $id);

		return $id;
	}

	/**
	 * Close the installer. With $mail the email screen, and nothing else, stays open for a day.
	 */
	public static function finish(bool $mail = false): void {
		if ($mail) {
			self::store(self::MAIL, (string)time());
			self::remove(self::PENDING);
		} else {
			self::remove(self::PENDING);
			self::remove(self::MAIL);
			self::remove(self::CODE);
		}
	}

	/**
	 * The shop is ready and only its email is left to set up
	 */
	public static function mailing(): bool {
		return self::configured() && !self::pending() && (int)self::read(self::MAIL) > time() - 86400;
	}

	/**
	 * Name and email address of the new shop
	 *
	 * @return array{name: string, email: string}
	 */
	public static function sender(object $db, string $prefix): array {
		$rows = array_column($db->query("SELECT `key`, `value` FROM `" . $prefix . "setting` WHERE `store_id` = '0' AND `code` = 'config' AND `key` IN('config_name', 'config_email')")->rows, 'value', 'key');

		return [
			'name'  => html_entity_decode($rows['config_name'] ?? 'f-commerce', ENT_QUOTES, 'UTF-8'),
			'email' => html_entity_decode($rows['config_email'] ?? '', ENT_QUOTES, 'UTF-8')
		];
	}

	/**
	 * Save the mail server
	 *
	 * @param array<string, string> $mail from SmtpSettings::clean()
	 */
	public static function mail(object $db, string $prefix, array $mail): void {
		foreach (\Fcommerce\System\Library\SmtpSettings::settings($mail) as $key => $value) {
			$db->query("UPDATE `" . $prefix . "setting` SET `value` = '" . $db->escape($value) . "' WHERE `store_id` = '0' AND `code` = 'config' AND `key` = '" . $key . "'");
		}
	}

	/**
	 * A shop exists as soon as the main config file has content.
	 */
	public static function configured(): bool {
		return is_file(DIR_FCOMMERCE . 'config.php') && filesize(DIR_FCOMMERCE . 'config.php') > 0;
	}

	/**
	 * Both config files are in place. Only checked during an install, the admin folder can be renamed later.
	 */
	public static function written(): bool {
		return self::configured() && is_file(DIR_FCOMMERCE . 'admin/config.php') && filesize(DIR_FCOMMERCE . 'admin/config.php') > 0;
	}

	/**
	 * @return array<string, bool> requirement => passed
	 */
	public static function requirements(): array {
		return [
			'php'      => version_compare(PHP_VERSION, FC_MIN_PHP_VERSION, '>='),
			'database' => extension_loaded('mysqli') || extension_loaded('pdo_mysql'),
			'gd'       => extension_loaded('gd'),
			'curl'     => extension_loaded('curl'),
			'openssl'  => extension_loaded('openssl'),
			'zlib'     => extension_loaded('zlib'),
			'zip'      => extension_loaded('zip'),
			'mbstring' => extension_loaded('mbstring') || extension_loaded('iconv'),
			'uploads'  => (bool)ini_get('file_uploads'),
			'session'  => !ini_get('session.auto_start')
		];
	}

	/**
	 * @return array<string, bool> folder => writable
	 */
	public static function folders(): array {
		$folders = [];

		foreach (['system/storage/', 'system/storage/cache/', 'system/storage/logs/', 'system/storage/session/', 'system/storage/download/', 'system/storage/upload/', 'image/', 'image/cache/', 'image/catalog/'] as $folder) {
			$folders[$folder] = is_dir(DIR_FCOMMERCE . $folder) && is_writable(DIR_FCOMMERCE . $folder);
		}

		return $folders;
	}

	/**
	 * Try the database details. Returns a language key when something is wrong.
	 *
	 * @param array<string, string> $data
	 */
	public static function test(array $data): string {
		$code = 0;

		try {
			if ($data['db_driver'] == 'mysqli') {
				mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

				$link = mysqli_init();
				$link->options(MYSQLI_OPT_CONNECT_TIMEOUT, 8);

				if (!$data['db_ssl_ca'] && !$data['db_ssl_key'] && !$data['db_ssl_cert']) {
					$link->real_connect($data['db_hostname'], $data['db_username'], $data['db_password'], $data['db_database'], (int)$data['db_port']);
					$link->close();
				}
			} elseif (!$data['db_ssl_ca'] && !$data['db_ssl_key'] && !$data['db_ssl_cert']) {
				new \PDO('mysql:host=' . $data['db_hostname'] . ';port=' . (int)$data['db_port'] . ';dbname=' . $data['db_database'], $data['db_username'], $data['db_password'], [\PDO::ATTR_TIMEOUT => 8]);
			}

			try {
				$db = self::connect($data);
			} catch (\Exception $e) {
				error_log('f-commerce setup: ' . $e->getMessage());

				// Without a certificate the connection was already tried above
				return match ((int)$e->getCode()) {
					1045, 1698, 1251 => 'error_db_login',
					1044, 1049       => 'error_db_name',
					default          => $data['db_ssl_ca'] ? 'error_db_ssl' : 'error_db_other'
				};
			}

			$name = $data['db_prefix'] . 'fc_test_' . bin2hex(random_bytes(3));
			$db->query("CREATE TABLE `" . $name . "` (`id` int(11) NOT NULL) ENGINE=InnoDB");
			$db->query("DROP TABLE `" . $name . "`");

			return '';
		} catch (\mysqli_sql_exception $e) {
			$code = $e->getCode();
		} catch (\PDOException $e) {
			$code = (int)($e->errorInfo[1] ?? $e->getCode());
		} catch (\Throwable $e) {
			error_log('f-commerce setup: ' . $e->getMessage());

			return 'error_db_rights';
		}

		error_log('f-commerce setup: database error ' . $code);

		return match ((int)$code) {
			1045, 1698, 1251 => 'error_db_login',
			1044, 1049       => 'error_db_name',
			2002, 2003, 2005 => 'error_db_host',
			default          => 'error_db_other'
		};
	}

	/**
	 * @param array<string, string> $data
	 */
	public static function connect(array $data): \Fcommerce\System\Library\DB {
		return new \Fcommerce\System\Library\DB($data['db_driver'], $data['db_hostname'], $data['db_username'], $data['db_password'], $data['db_database'], $data['db_port'], $data['db_ssl_key'] ?? '', $data['db_ssl_cert'] ?? '', $data['db_ssl_ca'] ?? '');
	}

	/**
	 * f-commerce or f-commerce tables that already use this prefix.
	 *
	 * @return array<int, string>
	 */
	public static function tables(object $db, string $prefix): array {
		$known = [];

		foreach (fc_db_schema() as $table) {
			$known[strtolower($prefix . $table['name'])] = true;
		}

		$found = [];

		foreach ($db->query("SELECT `TABLE_NAME` AS `name` FROM `information_schema`.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE()")->rows as $row) {
			if (isset($known[strtolower($row['name'])])) {
				$found[] = $row['name'];
			}
		}

		return $found;
	}

	/**
	 * Does an unfinished install with this id own the tables?
	 */
	public static function owns(object $db, string $prefix, string $id): bool {
		if (!$id || !$db->query("SELECT 1 FROM `information_schema`.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = '" . $db->escape($prefix . 'fc_install') . "'")->num_rows) {
			return false;
		}

		return (bool)$db->query("SELECT 1 FROM `" . $prefix . "fc_install` WHERE `id` = '" . $db->escape($id) . "'")->num_rows;
	}

	/**
	 * The two config files.
	 *
	 * @param array<string, string> $data
	 *
	 * @return array<string, string> file => content
	 */
	public static function config(array $data, string $url): array {
		$files = [];

		foreach (['config.php' => 'catalog', 'admin/config.php' => 'admin'] as $file => $area) {
			$line = fn (string $key, string $value): string => "define('" . $key . "', " . var_export($value, true) . ");\n";

			$out = "<?php\n// APPLICATION\n" . $line('APPLICATION', ucfirst($area));
			$out .= "\n// HTTP\n" . $line('HTTP_SERVER', $url . ($area == 'admin' ? 'admin/' : ''));

			if ($area == 'admin') {
				$out .= $line('HTTP_CATALOG', $url);
			}

			$out .= "\n// DIR\n" . $line('DIR_FCOMMERCE', DIR_FCOMMERCE);
			$out .= "define('DIR_APPLICATION', DIR_FCOMMERCE . '" . $area . "/');\n";
			$out .= "define('DIR_EXTENSION', DIR_FCOMMERCE . 'extension/');\n";
			$out .= "define('DIR_IMAGE', DIR_FCOMMERCE . 'image/');\n";
			$out .= "define('DIR_SYSTEM', DIR_FCOMMERCE . 'system/');\n";

			if ($area == 'admin') {
				$out .= "define('DIR_CATALOG', DIR_FCOMMERCE . 'catalog/');\n";
			}

			$out .= "define('DIR_STORAGE', DIR_SYSTEM . 'storage/');\n";
			$out .= "define('DIR_LANGUAGE', DIR_APPLICATION . 'language/');\n";
			$out .= "define('DIR_TEMPLATE', DIR_APPLICATION . 'view/template/');\n";
			$out .= "define('DIR_CONFIG', DIR_SYSTEM . 'config/');\n";

			foreach (['cache', 'download', 'logs', 'session', 'upload'] as $folder) {
				$out .= "define('DIR_" . strtoupper($folder) . "', DIR_STORAGE . '" . $folder . "/');\n";
			}

			$out .= "\n// DB\n";

			foreach (['driver', 'hostname', 'username', 'password', 'database', 'port', 'prefix', 'ssl_key', 'ssl_cert', 'ssl_ca'] as $key) {
				$out .= $line('DB_' . strtoupper($key), (string)($data['db_' . $key] ?? ''));
			}

			$files[$file] = $out;
		}

		return $files;
	}

	/**
	 * Read DB_ constants from config.php without running it.
	 *
	 * @return array<string, string>
	 */
	public static function readConfig(): array {
		$data = [];

		foreach (['driver', 'hostname', 'username', 'password', 'database', 'port', 'prefix', 'ssl_key', 'ssl_cert', 'ssl_ca'] as $key) {
			$data['db_' . $key] = '';
		}

		$content = (string)file_get_contents(DIR_FCOMMERCE . 'config.php');

		if (preg_match_all('/^\s*define\(\s*[\'"](DB_[A-Z_]+)[\'"]\s*,\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")\s*\)/ms', $content, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $match) {
				$data[strtolower($match[1])] = str_replace(['\\\\', "\\'"], ['\\', "'"], $match[2] !== '' ? $match[2] : ($match[3] ?? ''));
			}
		}

		if (!$data['db_port']) {
			$data['db_port'] = '3306';
		}

		return $data;
	}

	/**
	 * Countries from the seed file, for the form that runs before the database exists.
	 *
	 * @return array<int, string>
	 */
	public static function countries(string $language): array {
		$countries = [];
		$active = false;

		$handle = fopen(self::seed($language), 'r');

		while (($line = fgets($handle)) !== false) {
			if (str_starts_with($line, 'INSERT INTO ')) {
				if ($active) {
					break;
				}

				$active = str_starts_with($line, 'INSERT INTO `fc_country_description`');
			} elseif ($active && preg_match('/\((\d+), 1, \'(.*)\'\)[,;]/', $line, $match)) {
				$countries[(int)$match[1]] = str_replace(["\\'", "''"], "'", $match[2]);
			}
		}

		fclose($handle);
		asort($countries, SORT_LOCALE_STRING);

		return $countries;
	}

	/**
	 * Languages the shop can start in. Shops start in English: other languages come as language packs, added after
	 * the install (docs/languages.md).
	 *
	 * @return array<string, string> code => name
	 */
	public static function languages(): array {
		return ['en-gb' => 'English'];
	}

	/**
	 * Currencies a shop can start with.
	 *
	 * @return array<string, string> code => title
	 */
	public static function currencies(): array {
		$currencies = [];

		foreach (fc_currency_seed() as $currency) {
			$currencies[$currency['code']] = $currency['title'];
		}

		asort($currencies, SORT_LOCALE_STRING);

		return $currencies;
	}

	public static function seed(string $language = 'en-gb'): string {
		return DIR_FCOMMERCE . 'install/fcommerce-en-gb.sql';
	}

	/**
	 * Create the shop.
	 *
	 * @param array<string, string> $data db_* details
	 * @param array<string, mixed>  $shop name, firstname, lastname, username, email, password, country_id, currency, language, demo
	 *
	 * @throws \RuntimeException message "tables" when another shop uses the prefix, "busy" when an install is running
	 */
	public static function install(array $data, array $shop, string $id): void {
		@set_time_limit(300);
		ignore_user_abort(true);

		$db = self::connect($data);
		$prefix = $data['db_prefix'];
		$lock = 'fc_install_' . substr(md5($data['db_database'] . $prefix), 0, 16);

		if (!$db->query("SELECT GET_LOCK('" . $db->escape($lock) . "', 0) AS `ok`")->row['ok']) {
			throw new \RuntimeException('busy');
		}

		try {
			$tables = self::tables($db, $prefix);

			if (self::owns($db, $prefix, $id)) {
				// Our own unfinished install, safe to start over
				foreach ($tables as $table) {
					$db->query("DROP TABLE `" . $table . "`");
				}
			} elseif ($tables) {
				throw new \RuntimeException('tables');
			} else {
				$db->query("CREATE TABLE IF NOT EXISTS `" . $prefix . "fc_install` (`id` varchar(32) NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB CHARSET=utf8mb4");
				$db->query("DELETE FROM `" . $prefix . "fc_install`");
				$db->query("INSERT INTO `" . $prefix . "fc_install` SET `id` = '" . $db->escape($id) . "'");
			}

			self::structure($db, $prefix);
			self::content($db, $prefix, self::seed($shop['language']), (bool)$shop['demo']);
			self::settings($db, $prefix, $shop);

			$db->query("DROP TABLE `" . $prefix . "fc_install`");
		} finally {
			$db->query("SELECT RELEASE_LOCK('" . $db->escape($lock) . "')");
		}
	}

	private static function structure(object $db, string $prefix): void {
		foreach (fc_db_schema() as $table) {
			$parts = [];

			foreach ($table['field'] as $field) {
				$parts[] = "`" . $field['name'] . "` " . $field['type'] . (!empty($field['not_null']) ? " NOT NULL" : "") . (isset($field['default']) ? " DEFAULT '" . $db->escape($field['default']) . "'" : "") . (!empty($field['auto_increment']) ? " AUTO_INCREMENT" : "");
			}

			if (isset($table['primary'])) {
				$parts[] = "PRIMARY KEY (`" . implode("`, `", $table['primary']) . "`)";
			}

			foreach ($table['index'] ?? [] as $index) {
				$parts[] = (!empty($index['unique']) ? "UNIQUE " : "") . "KEY `" . $index['name'] . "` (`" . implode("`, `", $index['key']) . "`)";
			}

			$db->query("CREATE TABLE `" . $prefix . $table['name'] . "` (" . implode(", ", $parts) . ") ENGINE=" . $table['engine'] . " CHARSET=" . $table['charset'] . " ROW_FORMAT=DYNAMIC COLLATE=" . $table['collate']);
		}
	}

	private static function content(object $db, string $prefix, string $file, bool $demo): void {
		$sql = '';
		$skip = false;

		foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
			if (preg_match('/^INSERT INTO `fc_([a-z0-9_]+)`(.*)$/', $line, $match)) {
				$sql = "INSERT INTO `" . $prefix . $match[1] . "`" . $match[2];
				$skip = !$demo && in_array($match[1], self::DEMO);
			} elseif ($sql !== '') {
				$sql .= "\n" . $line;
			}

			if ($sql !== '' && str_ends_with($line, ');')) {
				if (!$skip) {
					$db->query(rtrim($sql, ';'));
				}

				$sql = '';
			}
		}

		if (!$demo) {
			$db->query("DELETE FROM `" . $prefix . "seo_url` WHERE `key` IN('product_id', 'path', 'category_id', 'manufacturer_id')");
			$db->query("DELETE FROM `" . $prefix . "layout_module` WHERE `code` LIKE 'fcommerce.banner.%' OR `code` LIKE 'fcommerce.featured.%'");
		}
	}

	/**
	 * @param array<string, mixed> $shop
	 */
	private static function settings(object $db, string $prefix, array $shop): void {
		$db->query("INSERT INTO `" . $prefix . "user` SET `user_id` = '1', `user_group_id` = '1', `username` = '" . $db->escape($shop['username']) . "', `password` = '" . $db->escape(password_hash($shop['password'], PASSWORD_DEFAULT)) . "', `firstname` = '" . $db->escape($shop['firstname']) . "', `lastname` = '" . $db->escape($shop['lastname']) . "', `email` = '" . $db->escape($shop['email']) . "', `status` = '1', `date_added` = NOW()");
		$db->query("INSERT INTO `" . $prefix . "api` SET `username` = 'Default', `key` = '" . $db->escape(bin2hex(random_bytes(128))) . "', `status` = '1', `date_added` = NOW(), `date_modified` = NOW()");

		$api_id = $db->getLastId();
		$country_id = (int)$shop['country_id'];
		$country = $db->query("SELECT * FROM `" . $prefix . "country` WHERE `country_id` = '" . $country_id . "'")->row;
		$country_name = $db->query("SELECT `name` FROM `" . $prefix . "country_description` WHERE `country_id` = '" . $country_id . "' ORDER BY `language_id` LIMIT 1")->row;
		$zone = $db->query("SELECT `zone_id` FROM `" . $prefix . "zone` WHERE `country_id` = '" . $country_id . "' ORDER BY `zone_id` LIMIT 1")->row;
		$timezones = $country ? \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $country['iso_code_2']) : [];

		// The chosen currency becomes the base, so its rate must be 1
		$currency = $db->query("SELECT `value` FROM `" . $prefix . "currency` WHERE `code` = '" . $db->escape($shop['currency']) . "'")->row;

		if ($currency) {
			$db->query("UPDATE `" . $prefix . "currency` SET `value` = `value` / " . (float)$currency['value']);
			$db->query("UPDATE `" . $prefix . "currency` SET `status` = (`code` = '" . $db->escape($shop['currency']) . "')");
		}

		// fcommerce-xx-yy.sql gives the shop and admin language xx-yy
		$language = substr(basename(self::seed($shop['language']), '.sql'), 10);

		$settings = [
			'config_name'             => $shop['name'],
			'config_owner'            => trim($shop['firstname'] . ' ' . $shop['lastname']),
			'config_email'            => $shop['email'],
			'config_telephone'        => '',
			// The settings screen refuses to save without an address, so start with the country
			'config_address'          => $country_name['name'] ?? $shop['name'],
			'config_logo'             => '',
			'config_icon'             => 'catalog/f-commerce.png',
			'config_description'      => json_encode([1 => ['meta_title' => $shop['name'], 'meta_description' => '', 'meta_keyword' => '']]),
			'config_country_id'       => (string)$country_id,
			'config_zone_id'          => (string)($zone['zone_id'] ?? 0),
			'config_timezone'         => $timezones[0] ?? 'UTC',
			'config_currency'         => $shop['currency'],
			'config_language_catalog' => $language,
			'config_language_admin'   => $language,
			'config_encryption'       => bin2hex(random_bytes(256)),
			'config_cron_key'         => bin2hex(random_bytes(24)),
			'config_api_id'           => (string)$api_id,
			'config_invoice_prefix'   => 'INV-' . date('Y') . '-00',
			'config_error_display'    => '0',
			'config_password_length'  => '8'
		];

		foreach ($settings as $key => $value) {
			$db->query("UPDATE `" . $prefix . "setting` SET `value` = '" . $db->escape($value) . "' WHERE `store_id` = '0' AND `code` = 'config' AND `key` = '" . $key . "'");
		}
	}
}
