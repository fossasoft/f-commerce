<?php
// Runs after the checkout fixtures in checkout.php.

function adminRequest(string $route, ?array $post = null): string {
	static $cookies = [];
	$curl = curl_init('http://127.0.0.1/admin/index.php?route=' . $route);
	curl_setopt_array($curl, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_USERAGENT => 'Mozilla/5.0 admin operations test',
		CURLOPT_TIMEOUT => 20,
		CURLOPT_COOKIE => implode('; ', $cookies),
		CURLOPT_HEADERFUNCTION => static function (CurlHandle $curl, string $line) use (&$cookies): int {
			if (preg_match('/^Set-Cookie: ([^=]+)=[^;\r\n]*/i', $line, $match)) {
				$cookies[$match[1]] = substr($match[0], strlen('Set-Cookie: '));
			}

			return strlen($line);
		}
	] + ($post === null ? [] : [CURLOPT_POSTFIELDS => http_build_query($post)]));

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
