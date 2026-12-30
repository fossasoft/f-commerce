<?php
// Imports that start by themselves: a supplier on another port of this server, the scheduled task, the page and the command line.
use Fcommerce\System\Library\Import\Schedule;

echo "\nAutomatic imports\n";

(static function (): void {
	$folder = '/tmp/supplier';
	$mails = '/tmp/import-mails.txt';
	@mkdir($folder);
	@unlink($mails);
	file_put_contents($folder . '/index.php', <<<'PHP'
	<?php
	$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
	file_put_contents('/tmp/supplier/log', $path . ' ' . ($_SERVER['PHP_AUTH_USER'] ?? '') . ':' . ($_SERVER['PHP_AUTH_PW'] ?? '') . "\n", FILE_APPEND);
	if ($path == '/moved') { header('Location: http://localhost:8080/list.csv', true, 302); exit; }
	if ($path == '/inside') { header('Location: http://169.254.169.254/latest', true, 302); exit; }
	if ($path == '/login') { echo "<!DOCTYPE html>\n<html><body>Log in</body></html>"; exit; }
	if ($path == '/half') { header('Content-Length: 5000'); echo 'SKU;Price'; exit; }
	if ($path == '/gone') { http_response_code(404); exit; }
	if ($path == '/secret.csv' && ($_SERVER['PHP_AUTH_PW'] ?? '') !== 'pass & "word"') { http_response_code(401); exit; }
	readfile('/tmp/supplier/list');
	PHP);

	$config = '/var/www/html/config.php';
	$before = file_get_contents($config);
	$adminConfig = '/var/www/html/admin/config.php';
	$adminBefore = file_get_contents($adminConfig);
	$processes = [proc_open(['php', '-S', '0.0.0.0:8080', $folder . '/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes), proc_open(['php', __DIR__ . '/smtp.php', '2526', $mails], [], $pipes)];
	$settings = [];

	foreach (['config_mail_engine' => 'smtp', 'config_mail_smtp_hostname' => '127.0.0.1', 'config_mail_smtp_port' => '2526', 'config_mail_smtp_username' => '', 'config_mail_smtp_password' => ''] as $key => $value) {
		$settings[$key] = value("SELECT `value` FROM fc_setting WHERE `key` = '" . $key . "' AND store_id = 0");
		setting($key, $value);
	}

	usleep(500000);

	/** The list of the supplier: number => [price, stock] */
	$list = static function (array $change = [], int $count = 20, string $head = 'SKU;Model;Name;Price;Stock') use ($folder): void {
		$rows = [];

		for ($i = 1; $i <= $count; $i++) {
			[$price, $stock] = ($change[$i] ?? []) + [10 + $i, 5];
			$rows[] = 'AU-' . $i . ';AU-' . $i . ';Automatic ' . $i . ';' . $price . ';' . $stock;
		}

		file_put_contents($folder . '/list', $head . "\n" . implode("\n", $rows) . "\n");
	};
	$row = static fn (string $name = 'Night'): array => sql("SELECT * FROM fc_import_schedule WHERE name = '" . $name . "'")[0] ?? [];
	/** The scheduled task, when it is due */
	$night = static function (bool $due = true) use ($row): string {
		if ($due) {
			sql("UPDATE fc_import_schedule SET date_next = '2020-01-01'");
		}

		exec('cd /var/www/html && php cron.php --task=import_auto 2>&1', $out);

		$now = $row();
		$message = json_decode($now['message'] ?? '[]', true);

		return implode("\n", $out) . ($now['state'] ?? '') . '/' . ($message['code'] ?? '') . (isset($message['word']) ? ':' . $message['word'] : '') . (empty($message['reasons']) ? '' : ' ' . implode(',', array_column($message['reasons'], 0)));
	};
	$price = static fn (int $i): float => (float)value("SELECT price FROM fc_product WHERE model = 'AU-" . $i . "' LIMIT 1");
	$count = static fn (): int => (int)value('SELECT COUNT(*) FROM fc_product_batch');
	$sent = static function () use ($mails): int {
		return is_file($mails) ? substr_count(file_get_contents($mails), '=====') : 0;
	};
	$save = static function (array $data, int $id = 0): array {
		return json_decode(adminRequest('catalog/import.autoSave' . $GLOBALS['session'] . '&import_schedule_id=' . $id, ['auto' => json_encode($data)]), true) ?? [];
	};

	try {
		check('the shop has the task, and it does nothing without an automatic import', [value("SELECT cycle FROM fc_cron WHERE code = 'import_auto'"), $night()], ['hour', '/']);

		check('an empty list on the command line', [str_contains(shop('product', 'schedules'), 'Error'), shop('product', 'schedules', '--format=json')], [false, '[]']);

		// By hand first, to make the profile
		$list();
		$id = importFile('list.csv', file_get_contents($folder . '/list'));
		importPage('save', $id, ['setting' => json_encode(['rules' => ['match' => 'SKU', 'status' => 'on']])]);
		importPage('keep', $id, ['name' => 'Supplier A']);
		$profile = (int)value("SELECT import_profile_id FROM fc_import_profile WHERE name = 'Supplier A'");
		importPage('delete', 0, ['product_batch_id' => $id]);

		$data = ['name' => 'Night', 'url' => 'http://127.0.0.1:8080/list.csv', 'username' => '', 'import_profile_id' => $profile, 'status' => 1, 'setting' => ['cycle' => 'day', 'hour' => 3, 'days' => [1, 2, 3, 4, 5, 6, 7], 'mail' => 'problem', 'email' => 'stock@example.com', 'limits' => ['rows' => '20', 'errors' => '10', 'price' => '30', 'prices' => '5', 'stock' => '20', 'zero' => 1]]];

		check('what is wrong is said at its field', array_keys($save(['name' => '', 'url' => 'ftp://x/y', 'import_profile_id' => 999, 'setting' => ['email' => 'x']])['errors'] ?? []), ['name', 'url', 'profile', 'email']);
		check('a password in the address is refused', array_keys($save(['url' => 'https://me:secret@example.com/a.csv'] + $data)['errors'] ?? []), ['url']);
		check('it is saved', isset($save($data)['redirect']), true);
		check('two with the same name are refused', array_keys($save($data)['errors'] ?? []), ['name']);

		$id = (int)$row()['import_schedule_id'];

		check('it is not due yet', $night(false), '/');
		check('an address in a closed network is not opened', $night(), '/fetch:private');
		check('an email says so, without the address', [$sent(), str_contains(file_get_contents($mails), 'stock@example.com'), str_contains(file_get_contents($mails), 'closed network'), str_contains(file_get_contents($mails), '127.0.0.1:8080')], [1, true, true, false]);
		$night();
		check('the same problem sends one email', $sent(), 1);

		// From here on this supplier is allowed
		foreach ([$config => $before, $adminConfig => $adminBefore] as $file => $content) {
			file_put_contents($file, $content . "\ndefine('IMPORT_HOSTS', ['127.0.0.1', 'localhost']);\n");
		}

		sleep(3);

		check('the first file waits for somebody', [$night(), value("SELECT COUNT(*) FROM fc_product WHERE model LIKE 'AU-%'"), $sent()], ['wait/wait first', '0', 2]);
		$batch = (int)$row()['product_batch_id'];
		$page = importPage('form', $batch, null);
		check('its page says why', [str_contains($page, 'This is the first file'), str_contains($page, 'Supplier A')], [true, true]);
		check('the list of imports shows it', str_contains(importPage('', 0, null), 'Waits for you'), true);
		check('the same file again: it goes on waiting, without another email', [$night(), (int)$row()['product_batch_id'], $sent()], ['wait/wait first', $batch, 2]);
		sql("UPDATE fc_product_batch SET date_modified = DATE_SUB(NOW(), INTERVAL 5 DAY) WHERE product_batch_id = " . $batch);
		exec('cd /var/www/html && php cron.php --task=import');
		check('the cleaning does not take away what waits', value('SELECT state FROM fc_product_batch WHERE product_batch_id = ' . $batch), 'previewed');

		importPage('run', $batch);
		importWork($batch);
		importPage('', 0, null);
		check('somebody imported it', [$row()['state'], $row()['rows'], $row()['date_good'] !== null, value("SELECT COUNT(*) FROM fc_product WHERE model LIKE 'AU-%'")], ['', '20', true, '20']);

		$many = $count();
		check('the same file is not imported again', [$night(), $count()], ['/same', $many]);

		$list([1 => [12, 9]]);
		check('a small change is imported by itself', [$night(), $price(1), $sent()], ['/done', 12.0, 2]);
		$batch = (int)$row()['product_batch_id'];
		check('rows that are the same are not kept, but counted', [value('SELECT COUNT(*) FROM fc_product_batch_row WHERE product_batch_id = ' . $batch), json_decode($row()['message'], true)['totals'] ?? []], ['1', ['change' => 1, 'same' => 19]]);
		check('it is in the name of who set it up', value('SELECT username FROM fc_product_batch WHERE product_batch_id = ' . $batch), value('SELECT username FROM fc_user WHERE user_id = ' . $row()['user_id']));

		// Each of the limits
		$list([1 => [12, 9]], 10);
		check('a file with fewer rows waits', [$night(), $price(2)], ['wait/wait rows', 12.0]);
		$list(array_fill_keys(range(1, 6), [99, 5]));
		$waiting = (int)$row()['product_batch_id'];
		check('prices that change much wait, and the older one that waited is gone', [$night(), $price(2), value('SELECT COUNT(*) FROM fc_product_batch WHERE product_batch_id = ' . $waiting)], ['wait/wait price', 12.0, '0']);
		$list(array_fill_keys(range(1, 6), [99, 5]) + [7 => [0, 5]]);
		check('a price of 0 waits', $night(), 'wait/wait zero,price');
		$list([1 => [12, 9]] + array_fill_keys(range(2, 8), [1 => 0]));
		check('much stock that is gone waits', $night(), 'wait/wait stock');
		$list(array_fill_keys(range(1, 6), ['wrong', 5]));
		check('many errors wait', $night(), 'wait/wait errors');
		$list([], 20, 'SKU;Model;Name;Other;Stock');
		check('a column that is gone waits', $night(), 'wait/wait columns');
		$emails = $sent();

		// What a supplier can do wrong
		$url = static function (string $path) use ($save, $data, $id, $night): string {
			$save(['url' => 'http://127.0.0.1:8080/' . $path] + $data, $id);

			return $night();
		};

		check('a page to log in is not a file', $url('login'), '/fetch:page');
		check('half a file is not used', $url('half'), '/fetch:answer');
		check('a file that is gone', $url('gone'), '/fetch:answer:404');
		check('a server that sends the shop into its own network', $url('inside'), '/fetch:private');
		check('a wrong password', $url('secret.csv'), '/fetch:login');
		check('each of them sends an email', $sent(), $emails + 5);

		$list([1 => [11.5, 9]]);
		@unlink($folder . '/log');
		$save(['url' => 'http://127.0.0.1:8080/secret.csv', 'username' => 'me', 'password' => 'pass & "word"'] + $data, $id);
		check('the password is saved encrypted', [$row()['password'] !== '', str_contains($row()['password'], 'word')], [true, false]);
		check('another address is looked at again', $night(), 'wait/wait first');
		check('the page never shows it', str_contains(adminRequest('catalog/import.auto' . $GLOBALS['session'] . '&import_schedule_id=' . $id), $row()['password']), false);
		$save(['url' => 'http://127.0.0.1:8080/secret.csv', 'username' => 'me'] + $data, $id);
		check('left empty, the password stays', $row()['password'] !== '', true);
		$save(['url' => 'http://127.0.0.1:8080/moved', 'username' => 'me'] + $data, $id);
		@unlink($folder . '/log');
		$night();
		check('another server does not get the password', file($folder . '/log', FILE_IGNORE_NEW_LINES), ['/moved me:pass & "word"', '/list.csv :']);
		$save(['url' => 'http://localhost:8080/list.csv', 'username' => 'me'] + $data, $id);
		check('nor when the address is changed', $row()['password'], '');
		$save($data, $id);

		// Fetched by hand
		$list([1 => [12, 9]]);
		$answer = json_decode(adminRequest('catalog/import.autoFetch' . $GLOBALS['session'], ['import_schedule_id' => $id]), true);
		check('fetched to look at it', [isset($answer['redirect']), $row()['state']], [true, 'look']);
		$batch = (int)$row()['product_batch_id'];
		importWork($batch);
		check('the task does not take it away', [$night(), (int)$row()['product_batch_id']], ['look/', $batch]);
		check('its profile is used', json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $batch), true)['profile'], 'Supplier A');
		importPage('save', $batch, ['setting' => json_encode(['preview' => 1])]);
		importWork($batch);
		importPage('run', $batch);
		importWork($batch);
		importPage('', 0, null);
		check('importing it by hand counts as the first look', [$row()['state'], $row()['date_good'] !== null], ['', true]);

		// Another import that is not finished
		sql("INSERT INTO fc_product_batch SET type = 'import', name = 'other.csv', state = 'run', setting = '{}', position = '{}', date_added = NOW(), date_modified = NOW()");
		$other = (int)value('SELECT MAX(product_batch_id) FROM fc_product_batch');
		$list([1 => [13, 9]]);
		check('it waits while somebody imports', [$night(), $price(1)], ['work/done', 12.0]);
		check('and the task is called again soon', value("SELECT date_modified < DATE_SUB(NOW(), INTERVAL 2 HOUR) FROM fc_cron WHERE code = 'import_auto'"), '1');
		sql('DELETE FROM fc_product_batch WHERE product_batch_id = ' . $other);
		check('then it goes on', [$night(false), $price(1)], ['/done', 13.0]);

		// Taken back
		$batch = (int)$row()['product_batch_id'];
		importPage('undo', $batch);
		importWork($batch);
		check('it can be taken back', $price(1), 12.0);
		importPage('', 0, null);
		check('then it is off, so that the same does not come again', [$row()['status'], json_decode($row()['message'], true)['code']], ['0', 'undone']);
		check('off is off', [$night(), $price(1)], ['/undone', 12.0]);

		// On the command line
		$save($data, $id);
		$text = shop('product', 'fetch', 'Night');
		check('php fc product fetch', [str_contains($text, 'Imported.'), $price(1)], [true, 13.0]);
		check('php fc product schedules', (bool)preg_match('/Night\s.*on/', shop('product', 'schedules')), true);

		// Prices that only look right
		$sale = importFile('sale.csv', "Supplier list\n\nSKU;Name;Price;Sale price;On in the shop\nAU-1;Automatic 1;13;;1\nAU-2;Automatic 2;12;;1\n");
		importPage('save', $sale, ['setting' => json_encode(['rules' => ['match' => 'SKU', 'status' => 'on']])]);
		importPage('keep', $sale, ['name' => 'Supplier B']);
		check('an import by hand says nothing about automatic ones', str_contains(importPage('form', $sale, null), 'automatic import'), false);
		importPage('delete', 0, ['product_batch_id' => $sale]);
		$save(['name' => 'Sales', 'import_profile_id' => (int)value("SELECT import_profile_id FROM fc_import_profile WHERE name = 'Supplier B'"), 'setting' => ['mail' => 'always'] + $data['setting']] + $data);
		sql("UPDATE fc_import_schedule SET status = 0 WHERE name = 'Night'");
		$sales = static function (string $list, bool $run = true) use ($folder, $night, $row): string {
			file_put_contents($folder . '/list', $list);
			$run && $night();
			$now = $row('Sales');

			return $now['state'] . '/' . implode(',', array_column(json_decode($now['message'], true)['reasons'] ?? [], 0));
		};
		$head = "Supplier list\n\nSKU;Name;Price;Sale price;On in the shop\n";
		check('headings above the names are not counted', [$sales($head . "AU-1;Automatic 1;13;;1\nAU-2;Automatic 2;12;;1\n"), $row('Sales')['rows'], $row('Sales')['date_good'] !== null], ['/', '2', true]);
		check('a discount as high as the price', $sales($head . "AU-1;Automatic 1;13;-13;1\nAU-2;Automatic 2;12;;1\n"), 'wait/zero');
		check('its email says that somebody has to look', str_contains(file_get_contents($mails), 'Subject: =?UTF-8?B?' . base64_encode('Test: look at the automatic import "Sales"')), true);
		check('a new product for nothing', $sales($head . "AU-1;Automatic 1;13;;1\nAU-NEW;New;0;;1\n"), 'wait/zero');
		sql("UPDATE fc_product SET price = 100 WHERE model = 'AU-1'");
		sql("INSERT INTO fc_product_discount (product_id, customer_group_id, quantity, priority, price, type, special, date_start, date_end) SELECT product_id, 1, 10, 1, 50, 'F', 0, '0000-00-00', '0000-00-00' FROM fc_product WHERE model = 'AU-1'");
		check('a price for a quantity stays, the usual one becomes 0', $sales($head . "AU-1;Automatic 1;0;;1\nAU-2;Automatic 2;12;;1\n"), 'wait/zero');
		sql("DELETE FROM fc_product_discount WHERE product_id = (SELECT product_id FROM fc_product WHERE model = 'AU-1')");
		sql("UPDATE fc_product SET price = 13 WHERE model = 'AU-1'");
		check('a file that lost the names of its columns', $sales("AU-1;Automatic 1;13;;1\nAU-2;Automatic 2;12;;1\n"), 'wait/columns');

		// Deleting a file that one only looked at does not make it known
		$file = $head . "AU-1;Automatic 1;13.5;;1\nAU-2;Automatic 2;12;;1\n";
		$sales($file, false);
		adminRequest('catalog/import.autoFetch' . $GLOBALS['session'], ['import_schedule_id' => $row('Sales')['import_schedule_id']]);
		importPage('delete', 0, ['product_batch_id' => (int)$row('Sales')['product_batch_id']]);
		importPage('', 0, null);
		check('the file that was looked at and deleted still comes', [$sales($file), $price(1)], ['/', 13.5]);

		// The last import is taken back while the next one waits
		$batch = (int)$row('Sales')['product_batch_id'];
		$sales($head . "AU-1;Automatic 1;0;;1\nAU-2;Automatic 2;12;;1\n");
		importPage('undo', $batch);
		importWork($batch);
		check('then the automatic import is off too', [$row('Sales')['state'], $row('Sales')['status'], $price(1)], ['wait', '0', 13.0]);
		$again = ['name' => 'Sales', 'import_profile_id' => (int)$row('Sales')['import_profile_id'], 'setting' => ['mail' => 'always'] + $data['setting']] + $data;
		importPage('delete', 0, ['product_batch_id' => (int)$row('Sales')['product_batch_id']]);
		$save($again, (int)$row('Sales')['import_schedule_id']);

		// Stopped in the middle
		sql("INSERT INTO fc_product_batch SET type = 'import', name = 'half.csv', import_schedule_id = " . $row('Sales')['import_schedule_id'] . ", state = 'stopped', setting = '{}', position = '{\"phase\":\"products\"}', date_added = NOW(), date_modified = NOW()");
		$half = (int)value('SELECT MAX(product_batch_id) FROM fc_product_batch');
		sql("UPDATE fc_import_schedule SET state = 'work', product_batch_id = " . $half . " WHERE name = 'Sales'");
		$sales($head . "AU-1;Automatic 1;14;;1\n");
		check('one that stopped in the middle is left to somebody', [$row('Sales')['status'], $row('Sales')['state'], (int)$row('Sales')['product_batch_id'], json_decode($row('Sales')['message'], true)['code'], $price(1)], ['0', '', $half, 'stopped', 13.0]);
		sql('DELETE FROM fc_product_batch WHERE product_batch_id = ' . $half);

		// Something else changed the products after the preview
		$save($again, (int)$row('Sales')['import_schedule_id']);
		sql("INSERT INTO fc_product_batch SET type = 'import', name = 'other.csv', state = 'run', setting = '{}', position = '{}', date_added = NOW(), date_modified = NOW()");
		$other = (int)value('SELECT MAX(product_batch_id) FROM fc_product_batch');
		$sales($head . "AU-1;Automatic 1;14;;1\nAU-2;Automatic 2;12;;1\n");
		sql("UPDATE fc_product SET price = 0.01 WHERE model = 'AU-1'");
		$begun = json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $row('Sales')['product_batch_id']), true)['begun'];
		// The shop has its own time zone: NOW() of this test is another time
		sql("UPDATE fc_product_batch SET state = 'done', date_modified = '" . $begun . "' WHERE product_batch_id = " . $other);
		$batch = (int)$row('Sales')['product_batch_id'];
		sleep(1);
		$night(false);
		check('an old preview is made again before anything is saved', [json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $batch), true)['begun'] > $begun, $price(1), json_decode(value('SELECT `before` FROM fc_product_batch_row WHERE result = \'change\' AND product_batch_id = ' . $batch), true)['price'] ?? 0], [true, 14.0, '0.0100']);
		sql('DELETE FROM fc_product_batch WHERE product_batch_id = ' . $other);
		sql("DELETE FROM fc_import_schedule WHERE name = 'Sales'");
		sql("UPDATE fc_product SET price = 13 WHERE model = 'AU-1'");
		sql("UPDATE fc_import_schedule SET status = 1 WHERE name = 'Night'");

		// A new variant is on when its main product is on
		$variants = "SKU;Model;Name;Price;Main product of the variant;What the variant is;Options\nAU-1;AU-1;Automatic 1;13;;;Size*: S; M\n";
		$made = import($variants, ['match' => 'SKU', 'missing' => 'create', 'status' => 'on'])['id'];
		importPage('keep', $made, ['name' => 'Supplier B']);
		sql("UPDATE fc_import_schedule SET status = 0 WHERE name = 'Night'");
		$save(['name' => 'Sales', 'import_profile_id' => (int)value("SELECT import_profile_id FROM fc_import_profile WHERE name = 'Supplier B'")] + $data);
		check('a profile with variants', $sales($variants), '/');
		check('a new variant for nothing waits', $sales($variants . "AU-1-S;AU-1-S;;0;AU-1;Size: S;\n"), 'wait/zero');

		// The mail server is down, and it is switched off meanwhile
		setting('config_mail_smtp_port', '2599');
		$variants = str_replace(';Price', ';Cost', $variants);
		$sales($variants);
		sql("UPDATE fc_import_schedule SET status = 0 WHERE name = 'Sales'");
		$unsent = json_decode($row('Sales')['message'], true)['unsent'] ?? 0;
		setting('config_mail_smtp_port', '2526');
		$emails = $sent();
		$night(false);
		$night(false);
		check('an email that did not go out is sent later, once', [$unsent, $sent() - $emails, json_decode($row('Sales')['message'], true)['unsent'] ?? 0], [1, 1, 0]);
		sql("DELETE FROM fc_import_schedule WHERE name = 'Sales'");
		sql("UPDATE fc_import_schedule SET status = 1 WHERE name = 'Night'");

		// The way most people begin: the file by hand first, then the same one by itself
		$list([1 => [13, 9]]);
		$save(['name' => 'Same', 'status' => 1] + $data);
		$night();
		check('the first file does not wait when all of it is in the shop', [$row('Same')['state'], $row('Same')['date_good'] !== null, (int)$row('Same')['product_batch_id']], ['', true, 0]);
		sql("DELETE FROM fc_import_schedule WHERE name = 'Same'");

		check('a profile that is needed cannot be deleted', isset(json_decode(adminRequest('catalog/import.forget' . $GLOBALS['session'], ['import_profile_id' => $profile]), true)['error']), true);

		// Who set it up may not do this any more
		$group = sql('SELECT g.* FROM fc_user_group g INNER JOIN fc_user u USING (user_group_id) WHERE u.user_id = ' . $row()['user_id'])[0];
		$permission = json_decode($group['permission'], true);
		$permission['modify'] = array_values(array_diff($permission['modify'], ['catalog/product']));
		sql("UPDATE fc_user_group SET permission = '" . $GLOBALS['db']->real_escape_string(json_encode($permission)) . "' WHERE user_group_id = " . $group['user_group_id']);
		$list([1 => [14, 9]]);
		$got = $night();
		sql("UPDATE fc_user_group SET permission = '" . $GLOBALS['db']->real_escape_string($group['permission']) . "' WHERE user_group_id = " . $group['user_group_id']);
		check('without the rights of its user it switches itself off', [$got, $row()['status'], $price(1)], ['/owner', '0', 13.0]);

		// Switched off in System > Features
		$save($data, $id);
		shop('feature', 'off', 'product_import_auto');
		check('switched off in the features', [$night(), $price(1), str_contains(importPage('', 0, null), 'import-automatic')], ['/', 13.0, false]);
		shop('feature', 'on', 'product_import_auto');
		check('and on again', [$night(), $price(1)], ['/done', 14.0]);

		$ip = value('SELECT ip FROM fc_user WHERE user_id = ' . $row()['user_id']);
		$night();
		check('the task is not a visit of its user', value('SELECT ip FROM fc_user WHERE user_id = ' . $row()['user_id']), $ip);

		check('it can be deleted, and what it imported stays', [json_decode(adminRequest('catalog/import.autoDelete' . $GLOBALS['session'], ['import_schedule_id' => $id]), true)['success'] ?? '', $row(), $price(1)], ['Deleted.', [], 14.0]);
	} finally {
		foreach ($processes as $process) {
			proc_terminate($process);
		}

		file_put_contents($config, $before);
		file_put_contents($adminConfig, $adminBefore);

		foreach ($settings as $key => $value) {
			setting($key, $value);
		}

		sql('DELETE FROM fc_import_schedule');
		sql("DELETE FROM fc_import_profile WHERE name IN ('Supplier A', 'Supplier B')");
	}

	// When it runs again
	require_once DIR_SYSTEM . 'library/import/schedule.php';
	require_once DIR_SYSTEM . 'library/import/cells.php';
	date_default_timezone_set('Europe/Athens');
	$day = Schedule::setting(['cycle' => 'day', 'hour' => 3, 'days' => [1, 5]]);
	$hours = Schedule::setting(['cycle' => 'hours', 'every' => 6]);
	check('the next of the chosen days', [Schedule::next($day, '2026-12-28 02:59'), Schedule::next($day, '2026-12-28 03:00'), Schedule::next($day, '2027-01-02 10:00')], ['2026-12-28 03:00:00', '2027-01-01 03:00:00', '2027-01-04 03:00:00']);
	check('every six hours', [Schedule::next($hours, '2026-12-28 05:59'), Schedule::next($hours, '2026-12-28 18:00')], ['2026-12-28 06:00:00', '2026-12-29 00:00:00']);
	check('the hour that summer time leaves out', Schedule::next(Schedule::setting(['hour' => 3]), '2027-03-28 01:00'), '2027-03-28 04:00:00');
	check('and the hour that comes twice', Schedule::next(Schedule::setting(['hour' => 3]), '2027-10-31 01:00'), '2027-10-31 03:00:00');
	check('strange settings become the usual ones', Schedule::setting(['cycle' => 'x', 'every' => 5, 'hour' => 99, 'days' => ['a'], 'mail' => [], 'limits' => ['rows' => '', 'price' => '-4', 'zero' => 0]]), array_replace(Schedule::SETTING, ['hour' => 23, 'limits' => ['rows' => 0.0, 'errors' => 10.0, 'price' => 0.0, 'prices' => 5.0, 'stock' => 20.0, 'zero' => 0.0]]));
})();
