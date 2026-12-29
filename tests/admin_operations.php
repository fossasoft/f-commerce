<?php
// Runs after the checkout fixtures in checkout.php.

function adminRequest(string $route, ?array $post = null, string $url = ''): string {
	static $cookies = [];
	$curl = curl_init($url ?: 'http://127.0.0.1/admin/index.php?route=' . $route);
	curl_setopt_array($curl, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_USERAGENT => 'Mozilla/5.0 admin operations test',
		CURLOPT_TIMEOUT => 20,
		CURLOPT_ENCODING => 'gzip',
		CURLOPT_COOKIE => implode('; ', $cookies),
		CURLOPT_HEADERFUNCTION => static function (CurlHandle $curl, string $line) use (&$cookies): int {
			if (preg_match('/^Set-Cookie: ([^=]+)=[^;\r\n]*/i', $line, $match)) {
				$cookies[$match[1]] = substr($match[0], strlen('Set-Cookie: '));
			}

			return strlen($line);
		}
	] + ($post === null ? [] : [CURLOPT_POSTFIELDS => array_any($post, static fn (mixed $value): bool => $value instanceof CURLFile) ? $post : http_build_query($post)]));

	return (string)curl_exec($curl);
}

echo "\nShop health and payment exceptions\n";
$login = adminRequest('common/login');
preg_match('/login_token=([a-zA-Z0-9]+)/', $login, $token);
$answer = json_decode(adminRequest('common/login.login&login_token=' . ($token[1] ?? ''), ['username' => 'admin', 'password' => 'Test-pass-12345']), true);
preg_match('/user_token=([a-zA-Z0-9]+)/', $answer['redirect'] ?? '', $token);
check('admin can sign in', isset($token[1]), true);

$session = '&user_token=' . ($token[1] ?? '');
$health = adminRequest('tool/shop_health' . $session);
check('health shows uncertainty before a cron run', str_contains($health, 'No scheduled runner check-in recorded yet.'), true);
check('health shows backup state', str_contains($health, 'No SQL backup files found'), true);
$dashboard = adminRequest('common/dashboard' . $session);
check('dashboard links to shop health', str_contains($dashboard, 'route=tool/shop_health'), true);

// Amounts have the currency of the shop
$currency = sql("SELECT * FROM fc_currency WHERE code = (SELECT value FROM fc_setting WHERE store_id = 0 AND `key` = 'config_currency')")[0];
$money = static fn (float $amount): string => $currency['symbol_left'] . number_format($amount, (int)$currency['decimal_place'], '.', ',') . $currency['symbol_right'];
$sales = (float)sql("SELECT SUM(total) AS total FROM fc_order WHERE order_status_id > 0")[0]['total'];
check('the sales on the dashboard are an amount of money', [$sales > 0, str_contains($dashboard, '<h2 class="float-end">' . $money($sales) . '</h2>')], [true, true]);
sql("UPDATE fc_statistics SET value = 1234567.5 WHERE code = 'order_sale'");
check('so are the sales in the statistics', str_contains(adminRequest('report/statistics' . $session), $money(1234567.5)), true);

// A bad task must leave evidence and still allow the next due task to run.
sql("UPDATE fc_cron SET status = 0");
sql("INSERT INTO fc_cron (code, description, cycle, action, status, date_added, date_modified) VALUES ('bad_test_task', '', 'hour', 'cron/no_such_test_task', 1, NOW(), '2000-01-01 00:00:00'), ('good_test_task', '', 'hour', 'cron/campaign', 1, NOW(), '2000-01-02 00:00:00')");
exec('cd /var/www/html && php cron.php 2>&1', $output, $status);
check('cron reports failure through its exit code', $status, 1);
check('cron records the failed task and still completes a good task', sql("SELECT c.code, h.state FROM fc_cron c JOIN fc_shop_health h ON h.subject_id = c.cron_id AND h.code = 'cron_task' ORDER BY c.code"), [
	['code' => 'bad_test_task', 'state' => 'failed'],
	['code' => 'good_test_task', 'state' => 'ok']
]);
$health = adminRequest('tool/shop_health' . $session);
check('health displays the cron check-in and failed task', str_contains($health, 'Last scheduled runner check-in') && str_contains($health, 'bad_test_task') && str_contains($health, '>Failed<'), true);

$inbox = adminRequest('sale/payment_exception' . $session);
check('payment inbox loads', str_contains($inbox, '<h1>Payment exceptions</h1>'), true);

if (is_file('/var/www/html/extension/mypos/system/library/mypos_client.php')) {
	$paid = sql("SELECT p.order_id, p.reference, p.trnref FROM fc_mypos_payment p JOIN fc_shop_health h ON h.subject_id = p.order_id AND h.code = 'order_hold' WHERE p.status = 'paid' ORDER BY p.date_modified DESC LIMIT 1")[0] ?? [];
	check('a paid order held by checkout appears in the inbox', !empty($paid) && str_contains($inbox, $paid['trnref']) && str_contains($inbox, 'Open payment tab'), true);

	if ($paid) {
		$order = adminRequest('sale/order.info&order_id=' . (int)$paid['order_id'] . '&payment_tab=mypos' . $session);
		check('open payment tab selects the existing myPOS order actions', str_contains($order, 'id="tab-mypos" class="tab-pane active"'), true);

		adminRequest('sale/payment_exception.review&provider=mypos&reference=' . rawurlencode($paid['reference']) . $session);
		check('GET cannot mark a payment reviewed', value("SELECT COUNT(*) FROM fc_payment_exception_review"), '0');

		$review = ['provider' => 'mypos', 'reference' => $paid['reference']];
		adminRequest('sale/payment_exception.review' . $session, $review);
		adminRequest('sale/payment_exception.review' . $session, $review);
		check('marking the same payment reviewed twice records one review', value("SELECT COUNT(*) FROM fc_payment_exception_review"), '1');
		check('reviewing keeps the payment status', value("SELECT status FROM fc_mypos_payment WHERE reference = '" . $db->real_escape_string($paid['reference']) . "'"), 'paid');
		check('the payment moves from the open list to Reviewed', !str_contains(adminRequest('sale/payment_exception' . $session), $paid['trnref']) && str_contains(adminRequest('sale/payment_exception&reviewed=1' . $session), $paid['trnref']), true);
	}
} else {
	check('the inbox works without optional provider tables', str_contains($inbox, 'No supported payment records found'), true);
}

// An extension can join the inbox with no core provider entry.
require '/var/www/html/config.php';
require DIR_SYSTEM . 'engine/registry.php';
require DIR_SYSTEM . 'library/db.php';
require DIR_SYSTEM . 'library/db/mysqli.php';
require DIR_SYSTEM . 'helper/general.php';
require DIR_SYSTEM . 'library/payment_monitor.php';

$registry = new Fcommerce\System\Engine\Registry();
$registry->set('db', new Fcommerce\System\Library\DB('mysqli', '127.0.0.1', 'fc', 'test', 'fc', 3306));
$monitor = new Fcommerce\System\Library\PaymentMonitor($registry, 'test_gateway', 'Test Gateway');
$existing_order = (int)value('SELECT MIN(order_id) FROM fc_order');
$monitor->paid('test-reference', $existing_order, '10.50', 'EUR', 'test-transaction', 'provider_review');
$monitor->paid('test-reference', $existing_order, '11.50', 'EUR', 'duplicate', 'provider_review');
check('payment monitoring preserves the original capture on replay', value("SELECT amount FROM fc_payment_observation WHERE reference = 'test-reference'"), '10.5000');
check('a new provider appears in the inbox and shop health without core configuration', str_contains(adminRequest('sale/payment_exception' . $session), 'test-transaction') && str_contains(adminRequest('tool/shop_health' . $session), 'Test Gateway'), true);
$monitor->refunded('test-reference', '3.50');
check('a partial refund keeps the payment visible', str_contains(adminRequest('sale/payment_exception' . $session), 'test-transaction'), true);
$monitor->refunded('test-reference', '10.50');
$monitor->paid('test-reference', $existing_order, '10.50', 'EUR', 'test-transaction', 'provider_review');
check('a full refund clears the open entry and replay does not reopen it', !str_contains(adminRequest('sale/payment_exception' . $session), 'test-transaction'), true);

// Observe a real order-mail attempt with a transport that cannot deliver.
setting('config_mail_engine', 'smtp');
setting('config_mail_smtp_hostname', '');
stock(2);
$mail_buyer = buyers('cod.cod', 1)[0];
curl_exec($mail_buyer->pay('cod'));

for ($attempt = 0; $attempt < 20 && !value("SELECT state FROM fc_shop_health WHERE code = 'order_mail' AND subject_id = 0"); $attempt++) {
	usleep(50000);
}

check('a failed customer order email is recorded', value("SELECT state FROM fc_shop_health WHERE code = 'order_mail' AND subject_id = 0"), 'failed');

shop('db', 'export', '/tmp/f-commerce-test-backup.sql', '--tables=order_status', '--keep');
$health = adminRequest('tool/shop_health' . $session);
check('an SQL export records completion and the local backup is visible', str_contains($health, 'Last SQL export generated:') && str_contains($health, 'Newest SQL file:'), true);

// Exercise the idempotent permission migration for an existing order manager.
sql("INSERT INTO fc_user_group SET name = 'Test order manager', permission = '{\"access\":[\"sale/order\",\"tool/backup\"],\"modify\":[\"sale/order\"]}'");
$group = (int)value("SELECT MAX(user_group_id) FROM fc_user_group");
$upgrade = require DIR_SYSTEM . 'upgrade/2.16.0.php';
$upgrade($registry);
$upgrade($registry);
check('the upgrade grants the matching permissions once', json_decode(value('SELECT permission FROM fc_user_group WHERE user_group_id = ' . $group), true), [
	'access' => ['sale/order', 'tool/backup', 'sale/payment_exception', 'tool/shop_health'],
	'modify' => ['sale/order', 'sale/payment_exception']
]);

echo "\nEmail settings\n";
require DIR_SYSTEM . 'library/smtp_settings.php';
require DIR_SYSTEM . 'library/mail/mail.php';
$smtp = Fcommerce\System\Library\SmtpSettings::clean(['hostname' => ' SSL://Smtp.Example.com:465/ ', 'security' => 'tls', 'username' => ' a@example.com ', 'password' => ' p ']);
check('a pasted mail server address is taken apart', $smtp, ['hostname' => 'smtp.example.com', 'security' => 'ssl', 'port' => '465', 'username' => 'a@example.com', 'password' => ' p ']);
check('a mail server name with other characters is refused', Fcommerce\System\Library\SmtpSettings::check(['hostname' => "smtp.example.com\r\nX", 'port' => '25', 'username' => '', 'password' => '']), 'hostname');
check('only the sender switches of sendmail pass', [Fcommerce\System\Library\Mail\Mail::parameter('-f shop@example.com'), Fcommerce\System\Library\Mail\Mail::parameter('-f shop@example.com -X/tmp/file')], ['-f shop@example.com', '']);

setting('config_mail_engine', '');
check('the dashboard says that email is off', str_contains(adminRequest('common/dashboard' . $session), '#tab-mail'), true);
setting('config_mail_engine', 'smtp');
setting('config_mail_smtp_hostname', 'tls://127.0.0.1');
setting('config_mail_smtp_port', '9');
setting('config_mail_smtp_username', 'shop@example.com');
setting('config_mail_smtp_password', 'secret-mail-password');
check('the dashboard is quiet when email is on', str_contains(adminRequest('common/dashboard' . $session), '#tab-mail'), false);
$page = adminRequest('setting/setting' . $session);
check('the settings page has the mail server but never its password', str_contains($page, 'value="127.0.0.1"') && !str_contains($page, 'secret-mail-password'), true);
$mail = ['config_name' => 'Test', 'config_email' => 'shop@example.com', 'config_mail_engine' => 'smtp', 'config_mail_smtp_hostname' => '127.0.0.1', 'smtp_security' => 'tls', 'config_mail_smtp_port' => '9', 'config_mail_smtp_username' => 'shop@example.com', 'config_mail_smtp_password' => ''];
$answer = static fn (array $change = []): string => (string)(json_decode(adminRequest('setting/setting.mail' . $session, $change + $mail), true)['error'] ?? '');
check('the saved password is used for the saved server', $answer() !== '' && !str_contains($answer(), 'Enter the password'), true);
check('another server, security or user needs the password again', [str_contains($answer(['config_mail_smtp_hostname' => 'localhost']), 'Enter the password'), str_contains($answer(['smtp_security' => 'none']), 'Enter the password'), str_contains($answer(['config_mail_smtp_username' => 'x@example.com']), 'Enter the password')], [true, true, true]);
setting('config_mail_engine', '');

echo "\nCompression\n";
@mkdir('/var/www/html/system/storage/update/backup', 0755, true);
file_put_contents('/var/www/html/system/storage/update/backup/f-commerce-test.zip', str_repeat('backup ', 20000));
check('a download is as long as it says when pages are compressed', adminRequest('tool/update.downloadBackup&name=f-commerce-test.zip' . $session) === str_repeat('backup ', 20000), true);
unlink('/var/www/html/system/storage/update/backup/f-commerce-test.zip');
$encoding = static function (string $accept): string {
	$curl = request('common/home');
	curl_setopt_array($curl, [CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Accept-Encoding: ' . $accept]]);

	return preg_match('/^Content-Encoding: (\S+)/im', (string)curl_exec($curl), $match) ? $match[1] : '';
};
check('pages are compressed only for browsers that want it', [$encoding('gzip, deflate, br'), $encoding('br, gzip;q=0'), $encoding('identity')], ['gzip', '', '']);

echo "\nSessions\n";
require DIR_SYSTEM . 'library/session/db.php';
$registry->set('config', new class {
	public int $expire = 86400;

	public function get(string $key): int {
		return $key == 'session_expire' ? $this->expire : 1;
	}
});
$visit = static function (int $expire) use ($registry): int {
	$registry->get('config')->expire = $expire;
	$handler = new Fcommerce\System\Library\Session\DB($registry);
	$data = $handler->read('shorter-session-test');
	$handler->write('shorter-session-test', $data ?: ['a' => 1]);

	return strtotime(value("SELECT expire FROM fc_session WHERE session_id = 'shorter-session-test'") . ' UTC') - time();
};
check('a session lasts as long as the setting says', $visit(86400) >= 86399, true);
check('a shorter setting also shortens sessions that are open', $visit(600) <= 660, true);
sql("DELETE FROM fc_session WHERE session_id = 'shorter-session-test'");

echo "\nStock in lists and changed models\n";
$category = (int)value('SELECT category_id FROM fc_product_to_category WHERE product_id = ' . PRODUCT . ' LIMIT 1');
curl_exec(request('product/category&path=' . $category));
$cached = static fn (): int => count(array_filter(glob('/var/www/html/system/storage/cache/*product.*') ?: [], 'is_file'));
check('product lists are cached', $cached() > 0, true);
$paid_order = (int)value('SELECT MAX(order_id) FROM fc_order WHERE order_status_id > 0');
shop('order', 'status', (string)$paid_order, (string)value('SELECT order_status_id FROM fc_order WHERE order_id = ' . $paid_order), '--comment=test');
check('an order clears the lists, which have the stock in them', $cached(), 0);

// A copy of the product model that an extension changed before an update does not have the newest methods
$copy = str_replace('namespace Fcommerce\Catalog\Model\Catalog;', 'namespace Fcommerce\Catalog\Model\Extension\Fcmod\Catalog;', (string)file_get_contents('/var/www/html/catalog/model/catalog/product.php'));
$copy = str_replace(['function getProductsByIds', 'function getFilterTotals', 'function getAttributesByIds'], ['function oldProducts', 'function oldTotals', 'function oldAttributes'], $copy);
$price = '$product_data = $this->withPrices([$query->row])[0];';
$copy = str_replace($price, $price . ' $product_data[\'name\'] = \'Changed \' . $product_data[\'name\'];', $copy, $changes);
check('the copy is changed', $changes, 1);
@mkdir('/var/www/html/extension/fcmod/catalog/model/catalog', 0755, true);
file_put_contents('/var/www/html/extension/fcmod/catalog/model/catalog/product.php', $copy);
$home = (string)curl_exec(request('common/home'));
check('the shop still works with it, and shows its changes', str_contains($home, 'Changed ') && str_contains($home, '</html>'), true);
unlink('/var/www/html/extension/fcmod/catalog/model/catalog/product.php');

echo "\nCustomer files\n";
sql("INSERT INTO fc_product_option SET product_id = " . PRODUCT . ", option_id = (SELECT MIN(option_id) FROM fc_option WHERE type = 'file'), value = '', required = 0");
setting('config_file_max_size', '1');
$page = curl_init(URL . 'product/product&product_id=' . PRODUCT);
curl_setopt_array($page, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 upload test']);
$html = (string)curl_exec($page);
check('pages do not show the PHP version', stripos($html, 'X-Powered-By'), false);
preg_match('/Set-Cookie: (FCSESSID=\w+)/i', $html, $cookie);
preg_match('/upload_token=(\w+)/', $html, $upload_token);
$send = static function (int $size) use ($cookie, $upload_token): array {
	$file = tempnam('/tmp', 'up');
	file_put_contents($file, str_repeat('a', $size));
	$curl = curl_init(URL . 'tool/upload&upload_token=' . ($upload_token[1] ?? ''));
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 upload test', CURLOPT_COOKIE => $cookie[1] ?? '', CURLOPT_POSTFIELDS => ['file' => new CURLFile($file, 'text/plain', 'note.txt')]]);
	$answer = json_decode((string)curl_exec($curl), true) ?: [];
	unlink($file);

	return $answer;
};
check('a file within the limit is taken', isset($send(1000)['code']), true);
check('a larger file is refused by the server too', str_contains($send(1024 * 1024 + 1)['error'] ?? '', '1mb'), true);

for ($n = 1; $n < 60; $n++) {
	$send(10);
}

check('one address can send 60 files an hour', str_contains($send(10)['error'] ?? '', 'Too many requests'), true);

echo "\nColour-coded lists\n";
adminRequest('tool/record_list.save' . $session, ['name' => 'Priority & Follow-up', 'colour' => '#764ba2']);
$list = (int)value("SELECT list_id FROM fc_record_list WHERE name = 'Priority & Follow-up'");
check('staff can create a named list with a chosen colour', $list > 0, true);
$manager = adminRequest('tool/record_list' . $session);
check('manager renders a safely escaped label and a link to each filtered view', str_contains($manager, 'Priority &amp; Follow-up') && substr_count($manager, 'filter_list_id=' . $list) === 2, true);

$customer = (int)value('SELECT MIN(customer_id) FROM fc_customer WHERE status = 1');
$orders = array_column(sql('SELECT order_id FROM fc_order WHERE order_status_id > 0 ORDER BY order_id LIMIT 4'), 'order_id');
[$first, $second, $direct, $unlisted] = array_map('intval', $orders);
sql('UPDATE fc_order SET customer_id = ' . $customer . ' WHERE order_id IN (' . $first . ',' . $second . ')');
sql('UPDATE fc_order SET customer_id = 0 WHERE order_id IN (' . $direct . ',' . $unlisted . ')');

adminRequest('tool/record_list.assign' . $session, ['scope' => 'customer', 'record_id' => $customer, 'list_id' => $list]);
adminRequest('tool/record_list.assign' . $session, ['scope' => 'order', 'record_id' => $direct, 'list_id' => $list]);
adminRequest('tool/record_list.assign' . $session, ['scope' => 'order', 'record_id' => $direct, 'list_id' => $list]);
check('one list can contain a customer and a guest order, with duplicate requests ignored', value('SELECT COUNT(*) FROM fc_record_list_member WHERE list_id = ' . $list), '2');
$customer_page = adminRequest('customer/customer.form&customer_id=' . $customer . $session);
$order_page = adminRequest('sale/order.info&order_id=' . $first . $session);
check('customer and inherited order badges render from their normal pages', str_contains($customer_page, 'Priority &amp; Follow-up') && str_contains($order_page, 'Priority &amp; Follow-up'), true);

$filtered = adminRequest('sale/order.list&filter_list_id=' . $list . $session);
foreach ([$first, $second, $direct] as $matched) {
	check('orders filter includes order ' . $matched, str_contains($filtered, 'name="selected[]" value="' . $matched . '"'), true);
}
check('orders filter excludes an unrelated order', str_contains($filtered, 'name="selected[]" value="' . $unlisted . '"'), false);
check('customers can be filtered by list', str_contains(adminRequest('customer/customer.list&filter_list_id=' . $list . $session), 'name="selected[]" value="' . $customer . '"'), true);
adminRequest('tool/record_list.assign' . $session, ['scope' => 'order', 'record_id' => $direct, 'list_id' => $list, 'operation' => 'remove']);
check('removing an order preserves the customer membership', value('SELECT record_type FROM fc_record_list_member WHERE list_id = ' . $list), 'customer');
adminRequest('tool/record_list.save' . $session, ['list_id' => $list, 'name' => 'Review again', 'colour' => '#1e40af']);
$order_page = html_entity_decode(adminRequest('sale/order.info&order_id=' . $first . $session), ENT_QUOTES, 'UTF-8');
check('editing a list recolours its existing membership', str_contains($order_page, 'Review again') && str_contains($order_page, 'background-color:#1e40af'), true);
adminRequest('tool/record_list.save' . $session, ['list_id' => $list, 'operation' => 'delete']);
check('deleting a list removes its memberships', value('SELECT COUNT(*) FROM fc_record_list_member WHERE list_id = ' . $list), '0');

$list_upgrade = require DIR_SYSTEM . 'upgrade/2.17.0.php';
$list_upgrade($registry);
$list_upgrade($registry);
$permissions = json_decode(value('SELECT permission FROM fc_user_group WHERE user_group_id = ' . $group), true);
check('upgraded order staff receive list permissions once', array_count_values($permissions['access'])['tool/record_list'] ?? 0, 1);

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)/', $line));
check('no PHP warnings in the log after the admin tests', array_slice(array_values(array_unique($errors)), 0, 5), []);
