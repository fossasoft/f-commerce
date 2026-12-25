<?php
// Selling in the EU: the lowest price of 30 days, withdrawals and the cookie choice. Runs after admin_operations.php.

/** What the product page shows: the price now, and the crossed-out price */
function prices(): array {
	shop('cache', 'flush');
	$page = (string)curl_exec(request('product/product&language=en-gb&product_id=' . PRODUCT));
	preg_match('/class="[^"]*price-new[^"]*"[^>]*>\s*[^\d<]*([\d.,]+)/', $page, $new);
	preg_match('/class="[^"]*price-old[^"]*"[^>]*>\s*[^\d<]*([\d.,]+)/', $page, $old);

	return [(float)($new[1] ?? 0), isset($old[1]) ? (float)$old[1] : null];
}

/** The past of the product: price, how many days ago it began and ended, and 1 when it was a sale */
function past(array ...$rows): void {
	sql('DELETE FROM fc_product_price_history WHERE product_id = ' . PRODUCT);

	foreach ($rows as $row) {
		[$price, $from, $to, $special] = $row + [3 => 0];

		sql('INSERT INTO fc_product_price_history (product_id, customer_group_id, price, special, date_start, date_end) SELECT ' . PRODUCT . ', customer_group_id, ' . $price . ', ' . $special . ', DATE_SUB(NOW(), INTERVAL ' . (int)($from * 86400) . ' SECOND), ' . ($to === null ? 'NULL' : 'DATE_SUB(NOW(), INTERVAL ' . (int)($to * 86400) . ' SECOND)') . ' FROM fc_customer_group');
	}
}

/** The price of now, with or without a sale */
function sale(float $price, ?float $sale = null): void {
	sql('UPDATE fc_product SET price = ' . $price . ' WHERE product_id = ' . PRODUCT);
	sql('DELETE FROM fc_product_discount WHERE product_id = ' . PRODUCT);

	if ($sale !== null) {
		sql("INSERT INTO fc_product_discount (product_id, customer_group_id, quantity, priority, price, type, special, date_start, date_end) SELECT " . PRODUCT . ", customer_group_id, 1, 1, " . $sale . ", 'F', 1, '0000-00-00', '0000-00-00' FROM fc_customer_group");
	}

	exec('cd /var/www/html && php cron.php --task=campaign 2>&1');
}

// Whether the product is on the page of products on sale
function listed(): bool {
	return (bool)preg_match('/product_id=' . PRODUCT . '\b/', (string)curl_exec(request('product/special&language=en-gb&limit=100')));
}

echo "\nLowest price of 30 days\n";
setting('config_price_lowest', '1');
stock(10);
sql('UPDATE fc_product SET status = 1, tax_class_id = 0 WHERE product_id = ' . PRODUCT);
sql('DELETE FROM fc_campaign');

past();
sale(100);
check('the shop writes down the price', (int)value('SELECT COUNT(*) FROM fc_product_price_history WHERE product_id = ' . PRODUCT . ' AND price = 100 AND date_end IS NULL'), (int)value('SELECT COUNT(*) FROM fc_customer_group'));
sale(100);
check('and not again when it is the same', (int)value('SELECT COUNT(*) FROM fc_product_price_history WHERE product_id = ' . PRODUCT), (int)value('SELECT COUNT(*) FROM fc_customer_group'));

past([100, 60, null]);
sale(100, 80);
check('a sale from 100 to 80', prices(), [80.0, 100.0]);
check('it is among the products on sale', listed(), true);

past([100, 60, 5], [130, 5, null]);
sale(130, 90);
check('the price went up 5 days before the sale: the old price is the lower one', prices(), [90.0, 100.0]);
sale(130, 110);
check('a sale that is dearer than before shows no old price', prices(), [110.0, null]);

past([80, 90, 40], [100, 40, null]);
sale(100, 85);
check('a lower price more than 30 days ago does not count', prices(), [85.0, 100.0]);

past([100, 60, 12], [80, 12, 10, 1], [100, 10, null]);
sale(100, 80);
check('the same sale 10 days ago: no old price', prices(), [80.0, null]);
check('and it is not among the products on sale', listed(), false);

past([100, 90, 60], [80, 60, null]);
sale(100, 80);
check('the normal price is now called a sale: no old price', prices(), [80.0, null]);

past([100, 60, 0.0005], [1, 0.0005, 0.0003], [100, 0.0003, null]);
sale(100, 80);
check('a slip of some seconds does not count', prices(), [80.0, 100.0]);

past([100, 60, 20], [80, 20, null, 1]);
sale(100, 80);
check('a sale that goes on keeps its old price', prices(), [80.0, 100.0]);

past([100, 60, null]);
sale(85, 80);
check('the normal price goes down on the day the sale begins: the old price is what it really cost', prices(), [80.0, 100.0]);

past();
sale(100, 80);
check('a product without a past shows its sale as before', prices(), [80.0, 100.0]);

past([100, 60, 5], [130, 5, null]);
setting('config_price_lowest', '0');
sale(130, 90);
check('turned off: the normal price is crossed out', prices(), [90.0, 130.0]);
setting('config_price_lowest', '1');

past([100, 60, null]);
sale(100, 80);
sql("INSERT INTO fc_product_discount (product_id, customer_group_id, quantity, priority, price, type, special, date_start, date_end) SELECT " . PRODUCT . ", customer_group_id, 1, 0, 75, 'F', 0, '0000-00-00', '0000-00-00' FROM fc_customer_group");
$buyer = new Buyer([], 1);
check('a group price does not replace the sale price in the cart: customers pay what they saw', [prices()[0], str_contains((string)curl_exec(request('checkout/cart&language=en-gb', null, $buyer->jar)), '80.00')], [80.0, true]);

past([100, 60, 5], [130, 5, null]);
sale(130, 90);
$form = adminRequest('catalog/product.form&product_id=' . PRODUCT . $session);
check('the product form shows the past prices and what customers see', str_contains($form, 'Price history') && str_contains($form, 'customers see'), true);
sale(100);

echo "\nWithdrawals\n";
$inbox = tempnam(sys_get_temp_dir(), 'mail');
exec('php ' . escapeshellarg(__DIR__ . '/smtp.php') . ' 2525 ' . escapeshellarg($inbox) . ' > /dev/null 2>&1 & echo $!', $server);
usleep(300000);

/** The messages that arrived. Some go out after the answer, so this waits for as many as it should be. */
function mails(int $count = 1): array {
	for ($try = 0; $try < 50; $try++) {
		$mails = array_values(array_filter(explode("\n=====\n", (string)file_get_contents($GLOBALS['inbox'])), 'trim'));

		if (count($mails) >= $count) {
			break;
		}

		usleep(100000);
	}

	return $mails;
}

/** The address of the button that sends the statement, from the page of the second step */
function button(string $page): string {
	return preg_match('/action="[^"]*(account\/withdrawal\.save[^"]*)"/', $page, $match) ? html_entity_decode($match[1]) : 'account/withdrawal.save';
}

/** All the way through the two pages. The answers of the first step and of the last. */
function withdraw(Buyer $buyer, array $post, bool $confirm = true): array {
	$page = (string)curl_exec(request('account/withdrawal&language=en-gb', null, $buyer->jar));
	preg_match('/withdrawal\.check[^"]*withdrawal_token=(\w+)/', $page, $token);
	$answer = $buyer->post('account/withdrawal.check&withdrawal_token=' . ($token[1] ?? ''), $post);

	if (!isset($answer['redirect']) || !$confirm) {
		return $answer;
	}

	$page = (string)curl_exec(request(explode('route=', $answer['redirect'])[1], null, $buyer->jar));

	return $buyer->post(button($page)) + ['page' => $page];
}

function withdrawal(): array {
	return sql('SELECT * FROM fc_withdrawal ORDER BY withdrawal_id DESC LIMIT 1')[0] ?? [];
}

// Each visitor of this test has the same address
array_map('unlink', glob('/var/www/html/system/storage/cache/*limit*') ?: []);
setting('config_withdrawal_status', '1');
setting('config_mail_engine', 'smtp');
setting('config_mail_smtp_hostname', '127.0.0.1');
setting('config_mail_smtp_username', '');
setting('config_mail_smtp_password', '');
setting('config_mail_smtp_port', '2525');
setting('config_mail_smtp_timeout', '5');
setting('shipping_flat_status', '1');

$buyer = (new Buyer([], 2))->checkout('cod.cod');
$confirm = (string)curl_exec(request('checkout/confirm.confirm&language=en-gb', null, $buyer->jar));
check('the order button says that the customer has to pay', str_contains($confirm, '>Order with obligation to pay</button>'), true);
curl_exec($buyer->pay('cod'));
$mail = implode("\n", mails());
check('the order email has the withdrawal link', str_contains(html_entity_decode($mail), 'route=account/withdrawal&language=en-gb&order_id=' . $buyer->order_id) && str_contains($mail, 'Withdraw from contract here'), true);
check('every page has the withdrawal link', str_contains((string)curl_exec(request('common/home&language=en-gb')), '>Withdraw from contract here</a>'), true);

sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'common/footer', '</main>{{ cookie }}</body></html>', 1, NOW())");
shop('cache', 'flush');
check('a theme whose footer lacks the link gets it anyway', substr_count((string)curl_exec(request('common/home&language=en-gb')), 'data-fc-withdrawal'), 1);
sql("UPDATE fc_theme SET code = '</main></body></html>' WHERE route = 'common/footer'");
shop('cache', 'flush');
check('also when it has no cookie notice', substr_count((string)curl_exec(request('common/home&language=en-gb')), 'data-fc-withdrawal'), 1);
sql("DELETE FROM fc_theme WHERE route = 'common/footer'");
shop('cache', 'flush');

$post = ['name' => 'Test Buyer', 'order_number' => '#' . $buyer->order_id, 'email' => $buyer->email, 'scope' => 'all', 'detail' => ''];
check('a statement without the token of the page is not taken', array_keys($buyer->post('account/withdrawal.check', $post)), ['redirect']);
check('without a name, number and email', array_keys(withdraw($buyer, [])['error'] ?? []), ['name', 'order_number', 'email']);
check('a link in the name is refused', array_keys(withdraw($buyer, ['name' => 'Win at www.example.com'] + $post)['error'] ?? []), ['name']);
check('a link in the products is refused', array_keys(withdraw($buyer, ['scope' => 'some', 'detail' => 'see https://example.com/x'] + $post)['error'] ?? []), ['detail']);
check('lists instead of text are refused', array_keys(withdraw($buyer, ['name' => ['a'], 'order_number' => ['1'], 'email' => ['b']] + $post)['error'] ?? []), ['name', 'order_number', 'email']);
withdraw($buyer, $post, false);
check('nothing is sent before the second step', withdrawal(), []);

file_put_contents($inbox, '');
$answer = withdraw($buyer, $post);
$known = $answer['page'] ?? '';
$row = withdrawal();
check('the second step shows the statement and the button', str_contains($answer['page'] ?? '', '>Confirm withdrawal</button>') && str_contains($answer['page'] ?? '', $buyer->email), true);
check('a guest withdraws from the whole order', [(int)($row['order_id'] ?? 0), $row['products'] ?? null, $row['status'] ?? null, !empty($row['date_mailed'])], [$buyer->order_id, '', 'new', true]);
$mail = mails(2);
check('the customer gets the confirmation and the shop a message', count($mail), 2);
check('the confirmation has the statement, the date and the time', str_contains($mail[0] ?? '', $buyer->email) && str_contains($mail[0] ?? '', 'Confirmation of your withdrawal') && str_contains($mail[0] ?? '', date('d/m/Y H:i', strtotime($row['date_added'] ?? 'now'))), true);
check('the bell in the admin rings', (int)value("SELECT COUNT(*) FROM fc_notification WHERE title LIKE 'Withdrawal from order " . $buyer->order_id . "%'"), 1);
$again = $buyer->post(button($answer['page']));
check('pressed twice, the statement goes only once', [$again['redirect'] ?? '', (int)value('SELECT COUNT(*) FROM fc_withdrawal'), count(mails(2))], [$answer['redirect'], 1, 2]);
$success = explode('route=', $answer['redirect'])[1];
check('the page after it shows the number', str_contains((string)curl_exec(request($success, null, $buyer->jar)), 'Its number is ' . ($row['withdrawal_id'] ?? '?')), true);

// Two tabs
$one = withdraw($buyer, ['name' => 'First Tab'] + $post, false);
$two = withdraw($buyer, ['name' => 'Second Tab'] + $post, false);
$page = (string)curl_exec(request(explode('route=', $one['redirect'])[1], null, $buyer->jar));
check('a second tab leaves the first one alone', [str_contains($page, 'First Tab'), str_contains((string)curl_exec(request(explode('route=', $two['redirect'])[1], null, $buyer->jar)), 'Second Tab')], [true, true]);

// The same button from two windows at the same moment
$count = (int)value('SELECT COUNT(*) FROM fc_withdrawal');
file_put_contents($inbox, '');
together([request(button($page), [], $buyer->jar), request(button($page), [], $buyer->jar)]);
usleep(500000);
check('pressed twice at the same moment: one statement, two emails', [(int)value('SELECT COUNT(*) FROM fc_withdrawal') - $count, count(mails(2))], [1, 2]);
sql('DELETE FROM fc_withdrawal ORDER BY withdrawal_id DESC LIMIT 1');

setting('config_maintenance', '1');
check('it works while the shop is closed for maintenance', [str_contains((string)curl_exec(request('account/withdrawal&language=en-gb')), 'form-withdrawal'), str_contains((string)curl_exec(request('account/account&language=en-gb')), 'maintenance')], [true, true]);
setting('config_maintenance', '0');

$answer = withdraw($buyer, ['email' => 'someone-else@example.com'] + $post);
$row = withdrawal();
check('another email: kept, without the order', [(int)($row['order_id'] ?? 1), $row['order_number'] ?? '', isset($answer['redirect'])], [0, '#' . $buyer->order_id, true]);
$plain = static fn (string $page, string $email): string => preg_replace(['/draft=\w+/', '/withdrawal_token=\w+/', '/' . preg_quote($email, '/') . '/'], '', $page);
check('the second step does not tell a stranger if the order exists', $plain($answer['page'], 'someone-else@example.com') === $plain($known, $buyer->email), true);

// The mail server does not answer
setting('config_mail_smtp_port', '2526');
$answer = withdraw($buyer, ['scope' => 'some', 'detail' => 'One of the two boxes', 'email' => 'later@example.com'] + $post);
$row = withdrawal();
check('the mail server is down: the statement is kept', [$row['products'] ?? '', $row['date_mailed'] ?? null], ['[{"text":"One of the two boxes"}]', null]);
check('and the page says so', str_contains((string)curl_exec(request(explode('route=', $answer['redirect'])[1], null, $buyer->jar)), 'We will try again'), true);
setting('config_mail_smtp_port', '2525');
file_put_contents($inbox, '');
exec('cd /var/www/html && php cron.php --task=withdrawal 2>&1');
check('the hourly task leaves a statement of this moment alone', withdrawal()['date_mailed'], null);
sql('UPDATE fc_withdrawal SET date_added = DATE_SUB(date_added, INTERVAL 10 MINUTE) WHERE date_mailed IS NULL');
exec('cd /var/www/html && php cron.php --task=withdrawal 2>&1');
exec('cd /var/www/html && php cron.php --task=withdrawal 2>&1');
check('the hourly task sends the confirmation, once', [count(mails()), withdrawal()['date_mailed'] !== null, str_contains(mails()[0] ?? '', 'One of the two boxes')], [1, true, true]);

// In the admin
$first = (int)value('SELECT MIN(withdrawal_id) FROM fc_withdrawal');
$list = adminRequest('sale/withdrawal' . $session);
check('Sales > Withdrawals lists the new ones', substr_count($list, 'route=sale/withdrawal.info'), 3);
$info = adminRequest('sale/withdrawal.info&withdrawal_id=' . $first . $session);
check('one of them shows the order', str_contains($info, 'order_id=' . $buyer->order_id) && str_contains($info, $buyer->email), true);
check('the page of the order shows it too', str_contains(adminRequest('sale/order.info&order_id=' . $buyer->order_id . $session), 'withdrew from the whole order'), true);
file_put_contents($inbox, '');
$answer = json_decode(adminRequest('sale/withdrawal.save&withdrawal_id=' . $first . $session, ['status' => 'accepted', 'order_id' => $buyer->order_id, 'comment' => 'Send it to <b>Main 1</b>', 'notify' => 1]), true);
check('the answer of the shop is saved and sent', [isset($answer['success']), value('SELECT status FROM fc_withdrawal WHERE withdrawal_id = ' . $first), str_contains(mails()[0] ?? '', 'Send it to &lt;b&gt;Main 1&lt;/b&gt;')], [true, 'accepted', true]);
$answer = json_decode(adminRequest('sale/withdrawal.save&withdrawal_id=' . $first . $session, ['status' => 'x', 'order_id' => 999999]), true);
check('a wrong status and a wrong order are refused', array_keys($answer['error'] ?? []), ['status', 'order_id']);

sql("UPDATE fc_withdrawal SET products = '[{\"text\":\"cut' WHERE withdrawal_id = " . $first);
check('products that cannot be read do not turn into the whole order', str_contains(adminRequest('sale/order.info&order_id=' . $buyer->order_id . $session), 'withdrew from the whole order'), false);

file_put_contents($inbox, '');

for ($try = 0; $try < 30; $try++) {
	$answer = withdraw($buyer, ['email' => 'many@example.com'] + $post);
}

check('no more than 30 in an hour from one address', isset($answer['error']), true);
check('one email address gets 10 confirmations in a day, the other statements are kept', [(int)value("SELECT COUNT(*) FROM fc_withdrawal WHERE email = 'many@example.com' AND date_mailed IS NOT NULL"), (int)value("SELECT COUNT(*) FROM fc_withdrawal WHERE email = 'many@example.com' AND date_mailed IS NULL") > 5], [10, true]);
setting('config_withdrawal_status', '0');
check('turned off: no page and no link', [str_contains((string)curl_exec(request('account/withdrawal&language=en-gb')), 'form-withdrawal'), str_contains((string)curl_exec(request('common/home&language=en-gb')), 'route=account/withdrawal')], [false, false]);
setting('config_withdrawal_status', '1');
setting('config_mail_engine', '');
// The last ones go out after the answer
sleep(1);
exec('kill ' . (int)($server[0] ?? 0));

echo "\nCookie choice\n";

/** The cookies that an answer sets, and its body */
function cookies(string $route, string $jar, bool $own = true): array {
	$curl = request($route, null, $jar);
	curl_setopt_array($curl, [CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $own ? ['X-Requested-With: XMLHttpRequest'] : []]);
	[$head, $body] = explode("\r\n\r\n", (string)curl_exec($curl), 2) + ['', ''];
	preg_match_all('/^set-cookie: ([^=]+)=([^;\r]*)/im', $head, $match);

	return [array_combine($match[1], $match[2]), json_decode($body, true) ?? $body];
}

setting('config_cookie_id', '3');
check('a new visitor sees the notice', str_contains((string)curl_exec(request('common/home&language=en-gb')), 'id="cookie"'), true);
[$set, $answer] = cookies('common/cookie.confirm&agree=1', '');
check('a yes is kept', [$set['policy'] ?? null, $answer['agree'] ?? null, $answer['reload'] ?? null], ['1', true, false]);
$page = (string)curl_exec(request('common/home&language=en-gb', null, 'policy=1'));
check('then the notice is away and the settings link is there', [str_contains($page, 'id="cookie"'), str_contains($page, 'data-fc-cookie')], [false, true]);
check('the settings show the answer until now', str_contains((string)curl_exec(request('common/cookie.settings&language=en-gb', null, 'policy=1')), 'Your choice until now: all cookies.'), true);
check('a link from elsewhere does not change it', cookies('common/cookie.confirm&agree=0', 'policy=1', false)[1], []);
[$set, $answer] = cookies('common/cookie.confirm&agree=0', 'policy=1; _ga=GA1.1.1; _fbp=fb.1; cart=5');
check('from yes to no: the page loads again and tracking cookies go', [$set['policy'] ?? null, $answer['reload'] ?? null, $set['_ga'] ?? null, $set['_fbp'] ?? null, isset($set['cart'])], ['0', true, 'deleted', 'deleted', false]);

setting('config_affiliate_status', '1');
$code = value("SELECT code FROM fc_marketing LIMIT 1");

if ($code === '') {
	$code = 'eutest';
	sql("INSERT INTO fc_marketing (name, description, code, clicks, date_added) VALUES ('EU', '', 'eutest', 0, NOW())");
}

check('a tracking link sets no cookie before a yes', isset(cookies('common/home&tracking=' . $code, '')[0]['tracking']), false);
check('and one after it', cookies('common/home&tracking=' . $code, 'policy=1')[0]['tracking'] ?? null, $code);

// Before an answer the visit remembers the code. After a no it does not, and a new link does not bring it back.
$visitor = new Buyer([], 1);
$remembers = static fn (): bool => str_contains(value("SELECT GROUP_CONCAT(data) FROM fc_session WHERE LOCATE(session_id, '" . $visitor->jar . "')"), '"tracking":"' . $code . '"');
curl_exec(request('common/home&tracking=' . $code, null, $visitor->jar));
$steps = [$remembers()];
cookies('common/cookie.confirm&agree=0', $visitor->jar);
$steps[] = $remembers();
curl_exec(request('common/home&tracking=' . $code, null, $visitor->jar . '; policy=0'));
$steps[] = $remembers();
check('after a no the shop forgets the code of the link', $steps, [true, false, false]);
setting('config_affiliate_status', '0');
setting('config_cookie_id', '0');

echo "\nThe upgrade\n";
require_once DIR_SYSTEM . 'library/price_history.php';
$eu_upgrade = require DIR_SYSTEM . 'upgrade/2.19.0.php';
$state = static fn (): array => [
	sql("SELECT `key`, `value` FROM fc_setting WHERE `key` IN ('config_withdrawal_status', 'config_withdrawal_days', 'config_price_lowest') ORDER BY `key`"),
	(int)value("SELECT COUNT(*) FROM fc_cron WHERE code = 'withdrawal'"),
	(int)value("SELECT COUNT(*) FROM fc_seo_url WHERE `value` = 'account/withdrawal'"),
	(int)value("SELECT COUNT(*) FROM fc_product_price_history"),
	substr_count(value('SELECT GROUP_CONCAT(permission) FROM fc_user_group'), 'withdrawal')
];
$eu_upgrade($registry);
$before = $state();
$eu_upgrade($registry);
check('a second time changes nothing', $state(), $before);
sql("DELETE FROM fc_cron WHERE code = 'withdrawal'");
sql("DELETE FROM fc_seo_url WHERE `value` = 'account/withdrawal'");
sql("DELETE FROM fc_setting WHERE `key` IN ('config_withdrawal_status', 'config_withdrawal_days', 'config_price_lowest')");
$eu_upgrade($registry);
check('and an older shop gets everything', [count($state()[0]), $state()[1], $state()[2] > 0], [3, 1, true]);

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)/', $line));
check('no PHP warnings in the log after the EU tests', array_slice(array_values(array_unique($errors)), 0, 5), []);
