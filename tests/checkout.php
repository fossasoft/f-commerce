<?php
/**
 * Tests the checkout of a fresh demo shop over HTTP: many buyers at the same moment, repeated clicks and payment
 * messages, cancelling and restocking. Started by run.sh, inside the container of the shop.
 */
error_reporting(E_ALL);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const URL = 'http://127.0.0.1/index.php?route=';
const PRODUCT = 50;
const BUYERS = 4;
const ACTIVE = '1,2,3,5,12';
const CANCELLED = 7;

$db = new mysqli('127.0.0.1', 'fc', 'test', 'fc');
$rounds = (int)(getenv('ROUNDS') ?: 5);
$failed = 0;

function sql(string $query): array {
	$result = $GLOBALS['db']->query($query);

	return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function value(string $query): string {
	return (string)(array_values(sql($query)[0] ?? [''])[0] ?? '');
}

function check(string $what, mixed $got, mixed $want): void {
	$ok = $got === $want;

	if (!$ok) {
		$GLOBALS['failed']++;
	}

	echo($ok ? '  ok    ' : '  FAIL  ') . $what . ($ok ? '' : ': got ' . json_encode($got) . ', expected ' . json_encode($want)) . "\n";
}

function setting(string $key, string $value): void {
	$code = implode('_', array_slice(explode('_', $key), 0, preg_match('/^(payment|total)_(bank_transfer|free_checkout|piraeus_bank)_/', $key) ? 3 : 2));
	$code = preg_match('/^(config|legal)_/', $key, $match) ? $match[1] : $code;

	sql("DELETE FROM `fc_setting` WHERE `key` = '" . $key . "' AND `store_id` = 0");
	sql("INSERT INTO `fc_setting` SET `store_id` = 0, `code` = '" . $code . "', `key` = '" . $key . "', `value` = '" . $GLOBALS['db']->real_escape_string($value) . "', `serialized` = 0");
}

function shop(string ...$arguments): string {
	exec('cd /var/www/html && php fc ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1', $out);

	return implode("\n", $out);
}

/** One request, as a curl handle */
function request(string $route, ?array $post = null, string $jar = ''): CurlHandle {
	$curl = curl_init(URL . $route);

	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_USERAGENT => 'Mozilla/5.0 checkout test', CURLOPT_FORBID_REUSE => true] + ($jar ? [CURLOPT_COOKIE => $jar] : []) + ($post === null ? [] : [CURLOPT_POSTFIELDS => http_build_query($post)]));

	return $curl;
}

/** All requests at the same moment: the answers, in the same order */
function together(array $requests): array {
	$multi = curl_multi_init();

	foreach ($requests as $curl) {
		curl_multi_add_handle($multi, $curl);
	}

	do {
		curl_multi_exec($multi, $running);
		curl_multi_select($multi, 0.05);
	} while ($running);

	return array_map('curl_multi_getcontent', $requests);
}

class Buyer {
	public string $jar = '';
	public string $email;
	public int $order_id = 0;

	public function __construct(array $option = [], int $quantity = 1, public int $product_id = PRODUCT, string $email = '') {
		$this->email = $email ?: 'buyer-' . bin2hex(random_bytes(5)) . '@example.com';

		// The first page gives the session cookie
		$curl = request('common/home');
		curl_setopt($curl, CURLOPT_HEADER, true);
		preg_match_all('/^set-cookie: ([^=]+=[^;]+)/im', (string)curl_exec($curl), $match);
		$this->jar = implode('; ', $match[1]);

		$this->post('checkout/cart.add', ['product_id' => $product_id, 'quantity' => $quantity, 'option' => $option]);
	}

	public function post(string $route, array $data = []): array {
		$curl = request($route, $data, $this->jar);

		// A new account gets a new session
		curl_setopt($curl, CURLOPT_HEADERFUNCTION, function (CurlHandle $curl, string $line): int {
			if (preg_match('/^set-cookie: (FCSESSID=[^;\s]+)/i', $line, $match) && !str_contains($match[1], '=deleted')) {
				$this->jar = implode('; ', [...array_filter(explode('; ', $this->jar), static fn (string $cookie): bool => !str_starts_with($cookie, 'FCSESSID=')), $match[1]]);
			}

			return strlen($line);
		});

		$body = (string)curl_exec($curl);

		return json_decode($body, true) ?? ['body' => $body];
	}

	/** As far as the last button */
	public function checkout(string $method, array $details = [], bool $must = true): self {
		$answers = [$this->post('checkout/register.save', $details + ['firstname' => 'Test', 'lastname' => 'Buyer', 'email' => $this->email, 'telephone' => '2100000000', 'shipping_address_1' => 'Main 1', 'shipping_city' => 'Athens', 'shipping_postcode' => '10431', 'shipping_country_id' => 84, 'shipping_zone_id' => value('SELECT MIN(zone_id) FROM fc_zone WHERE country_id = 84')])];
		$answers[] = $quote = $this->post('checkout/shipping_method.quote');
		$first = array_values($quote['shipping_methods'] ?? [])[0] ?? ['quote' => [['code' => '']]];
		$answers[] = $this->post('checkout/shipping_method.save', ['shipping_method' => reset($first['quote'])['code']]);
		$answers[] = $this->post('checkout/payment_method.getMethods');
		$answers[] = $this->post('checkout/payment_method.save', ['payment_method' => $method]);
		$this->post('checkout/payment_method.agree', ['agree' => 1]);
		$this->post('checkout/confirm.confirm');

		$this->order_id = (int)value("SELECT MAX(order_id) FROM fc_order WHERE email = '" . $this->email . "'");

		if (!$this->order_id && $must) {
			echo '  FAIL  no order: ' . substr(json_encode($answers), 0, 1500) . "\n";
			exit(1);
		}

		return $this;
	}

	public function pay(string $method): CurlHandle {
		return request('extension/fcommerce/payment/' . $method . '.confirm', null, $this->jar);
	}

	public function status(): int {
		return (int)value('SELECT order_status_id FROM fc_order WHERE order_id = ' . $this->order_id);
	}
}

function stock(?int $set = null, int $product_id = PRODUCT): int {
	if ($set !== null) {
		sql('UPDATE fc_product SET quantity = ' . $set . ', subtract = 1, minimum = 1 WHERE product_id = ' . $product_id);
	}

	return (int)value('SELECT quantity FROM fc_product WHERE product_id = ' . $product_id);
}

/** @param array<int, Buyer> $buyers */
function active(array $buyers): int {
	return (int)value('SELECT COUNT(*) FROM fc_order WHERE order_id IN (' . implode(',', array_column($buyers, 'order_id')) . ') AND order_status_id IN (' . ACTIVE . ')');
}

function histories(Buyer $buyer): int {
	return (int)value('SELECT COUNT(*) FROM fc_order_history WHERE order_id = ' . $buyer->order_id);
}

function buyers(string $method, int $count = BUYERS, array $option = []): array {
	return array_map(static fn (): Buyer => (new Buyer($option))->checkout($method), range(1, $count));
}

// The shop: one plain product, every offline payment method
sql('DELETE FROM fc_product_option WHERE product_id = ' . PRODUCT);
sql('DELETE FROM fc_product_discount WHERE product_id = ' . PRODUCT);
sql("UPDATE fc_product SET status = 1, price = 100, tax_class_id = 0, stock_status_id = 5, master_id = 0, variant = '', override = '' WHERE product_id = " . PRODUCT);
setting('config_mail_engine', '');
setting('config_stock_checkout', '0');

foreach (['cod', 'bank_transfer', 'cheque', 'free_checkout'] as $method) {
	if (!value("SELECT COUNT(*) FROM fc_extension WHERE type = 'payment' AND code = '" . $method . "'")) {
		shop('extension', 'install', 'payment', $method);
	}

	setting('payment_' . $method . '_status', '1');
	setting('payment_' . $method . '_order_status_id', '1');
	setting('payment_' . $method . '_geo_zone_id', '0');
}

if (!value("SELECT COUNT(*) FROM fc_extension WHERE type = 'shipping' AND code = 'free'")) {
	shop('extension', 'install', 'shipping', 'free');
}

setting('shipping_free_geo_zone_id', '0');

$methods = ['cod' => 100, 'bank_transfer' => 100, 'cheque' => 100, 'free_checkout' => 0];

foreach ($methods as $method => $price) {
	echo "\n" . $method . "\n";

	sql('UPDATE fc_product SET price = ' . $price . ' WHERE product_id = ' . PRODUCT);

	// Free delivery, so an order can cost nothing
	setting('shipping_flat_status', $price ? '1' : '0');
	setting('shipping_free_status', $price ? '0' : '1');
	setting('shipping_free_total', '0');

	$sold = $left = $told = [];

	for ($round = 0; $round < $rounds; $round++) {
		stock(1);
		$buyers = buyers($method . '.' . $method);
		$answers = together(array_map(static fn (Buyer $buyer): CurlHandle => $buyer->pay($method), $buyers));

		$sold[] = active($buyers);
		$left[] = stock();
		$told[] = count(array_filter($answers, static fn (string $answer): bool => str_contains($answer, 'success')));
	}

	check(BUYERS . ' buyers want the last one, ' . $rounds . ' times: one gets it', $sold, array_fill(0, $rounds, 1));
	check('the stock ends at 0', $left, array_fill(0, $rounds, 0));
	check('only one buyer is told that the order was placed', $told, array_fill(0, $rounds, 1));

	stock(10);
	$buyer = (new Buyer([], 2))->checkout($method . '.' . $method);
	together(array_map(static fn (): CurlHandle => $buyer->pay($method), range(1, 5)));
	check('5 clicks on the button: stock taken once', stock(), 8);
	check('5 clicks on the button: one line in the history', histories($buyer), 1);

	shop('order', 'status', (string)$buyer->order_id, (string)CANCELLED);
	check('cancelled: back in stock', stock(), 10);
	shop('order', 'status', (string)$buyer->order_id, (string)CANCELLED);
	check('cancelled twice: back in stock once', stock(), 10);
	shop('order', 'status', (string)$buyer->order_id, '2');
	check('taken up again: out of stock again', stock(), 8);

	$processes = [];

	foreach (range(1, 4) as $_) {
		$processes[] = proc_open(['php', 'fc', 'order', 'status', (string)$buyer->order_id, (string)CANCELLED], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, '/var/www/html');
	}

	array_map('proc_close', $processes);
	check('cancelled 4 times at once: back in stock once', stock(), 10);
}

sql('UPDATE fc_product SET price = 100 WHERE product_id = ' . PRODUCT);
setting('shipping_flat_status', '1');
setting('shipping_free_status', '0');

echo "\nOptions\n";

$option = sql("SELECT po.product_option_id, po.product_id, pov.product_option_value_id FROM fc_product_option po JOIN fc_product_option_value pov USING (product_option_id) JOIN fc_option o ON (o.option_id = po.option_id) JOIN fc_product p ON (p.product_id = po.product_id AND p.status = 1) WHERE o.type IN ('select', 'radio') AND (SELECT COUNT(*) FROM fc_product_option x WHERE x.product_id = po.product_id) = 1 LIMIT 1")[0] ?? [];

if ($option) {
	$product_id = (int)$option['product_id'];

	sql('UPDATE fc_product_option SET required = 1 WHERE product_option_id = ' . $option['product_option_id']);
	sql("UPDATE fc_product_option_value SET quantity = 1, subtract = 1, price = 5, price_prefix = '+' WHERE product_option_value_id = " . $option['product_option_value_id']);
	stock(50, $product_id);

	$buyers = array_map(static fn (): Buyer => (new Buyer([$option['product_option_id'] => $option['product_option_value_id']], 1, $product_id))->checkout('cod.cod'), range(1, BUYERS));
	together(array_map(static fn (Buyer $buyer): CurlHandle => $buyer->pay('cod'), $buyers));
	check('the last one of a size: one buyer gets it', active($buyers), 1);
	check('the size ends at 0', value('SELECT quantity FROM fc_product_option_value WHERE product_option_value_id = ' . $option['product_option_value_id']), '0');

	$buyer = new Buyer();
	$answer = $buyer->post('checkout/cart.add', ['product_id' => $product_id, 'option' => [$option['product_option_id'] => 99999999]]);
	check('a size that does not exist is refused', isset($answer['error']), true);
	$answer = $buyer->post('checkout/cart.add', ['product_id' => $product_id, 'option' => [$option['product_option_id'] => [1, 2]]]);
	check('a list where one value belongs is refused', isset($answer['error']), true);

	// Two lines with another text take from the same stock of the size. A text that looks like its number does not.
	sql('INSERT INTO fc_product_option SET product_id = ' . $product_id . ", option_id = (SELECT MIN(option_id) FROM fc_option WHERE type = 'text'), value = '', required = 0");
	$text = (int)value('SELECT MAX(product_option_id) FROM fc_product_option');
	$line = static fn (string $words): array => ['product_id' => $product_id, 'quantity' => 2, 'option' => [$option['product_option_id'] => $option['product_option_value_id'], $text => $words]];
	$warned = static fn (Buyer $buyer): bool => str_contains($buyer->post('checkout/cart.list')['body'] ?? '', '***');
	sql('UPDATE fc_product_option_value SET quantity = 3 WHERE product_option_value_id = ' . $option['product_option_value_id']);
	$buyer = new Buyer($line($option['product_option_value_id'])['option'], 2, $product_id);
	check('two of a size with three in stock are fine', $warned($buyer), false);
	$buyer->post('checkout/cart.add', $line('second'));
	check('two more of it in another line are not', $warned($buyer), true);
	sql('DELETE FROM fc_product_option WHERE product_option_id = ' . $text);

	// The same box ticked many times must not count many times
	sql("UPDATE fc_option SET type = 'checkbox' WHERE option_id = (SELECT option_id FROM fc_product_option WHERE product_option_id = " . $option['product_option_id'] . ')');
	sql("UPDATE fc_product_option_value SET quantity = 50, price = 5, price_prefix = '-' WHERE product_option_value_id = " . $option['product_option_value_id']);
	sql('UPDATE fc_product SET price = 100, tax_class_id = 0 WHERE product_id = ' . $product_id);
	sql('DELETE FROM fc_product_discount WHERE product_id = ' . $product_id);
	$buyer = (new Buyer([$option['product_option_id'] => array_fill(0, 10, $option['product_option_value_id'])], 1, $product_id))->checkout('cod.cod');
	check('one box sent 10 times: 5 off, not 50', (float)value('SELECT price FROM fc_order_product WHERE order_id = ' . $buyer->order_id), 95.0);
} else {
	check('the demo has a product with one option', false, true);
}

echo "\nCoupons, points and credit\n";

stock(100);
sql("DELETE FROM fc_coupon WHERE code = 'ONCE'");
sql("INSERT INTO fc_coupon SET name = 'Once', code = 'ONCE', type = 'F', discount = 10, logged = 0, shipping = 0, total = 0, date_start = '2020-01-01', date_end = '2099-01-01', uses_total = 1, uses_customer = 0, status = 1, date_added = NOW()");

$buyers = array_map(static function (): Buyer {
	$buyer = new Buyer();
	$buyer->post('extension/fcommerce/checkout/coupon.save', ['coupon' => 'ONCE']);

	return $buyer->checkout('cod.cod');
}, range(1, BUYERS));

$answers = together(array_map(static fn (Buyer $buyer): CurlHandle => $buyer->pay('cod'), $buyers));
check('a coupon for one use, ' . BUYERS . ' orders at once: used once', value("SELECT COUNT(*) FROM fc_coupon_history JOIN fc_coupon USING (coupon_id) WHERE code = 'ONCE'"), '1');
check('one order is placed', active($buyers), 1);
check('only that buyer is told so', count(array_filter($answers, static fn (string $answer): bool => str_contains($answer, 'success'))), 1);

$first = array_values(array_filter($buyers, static fn (Buyer $buyer): bool => active([$buyer]) == 1))[0];
shop('order', 'status', (string)$first->order_id, (string)CANCELLED);
check('order cancelled: the coupon can be used again', value("SELECT COUNT(*) FROM fc_coupon_history JOIN fc_coupon USING (coupon_id) WHERE code = 'ONCE'"), '0');

sql("UPDATE fc_coupon SET uses_total = 0, uses_customer = 1 WHERE code = 'ONCE'");
$email = 'again@example.com';

foreach ([1, 2] as $try) {
	$buyer = new Buyer([], 1, PRODUCT, $email);
	$buyer->post('extension/fcommerce/checkout/coupon.save', ['coupon' => 'ONCE']);
	$buyer->checkout('cod.cod');
	curl_exec($buyer->pay('cod'));
	check($try == 1 ? 'once per customer, first order: with the coupon' : 'second order of the same guest: without it', value('SELECT COUNT(*) FROM fc_order_total WHERE order_id = ' . $buyer->order_id . " AND code = 'coupon'"), $try == 1 ? '1' : '0');
}

// Two orders of one customer, both with all their credit and points
$customer = static function (int $affiliate = 0): int {
	sql("INSERT INTO fc_customer SET customer_group_id = 1, store_id = 0, language_id = 1, firstname = 'C', lastname = 'C', email = 'c-" . bin2hex(random_bytes(4)) . "@example.com', telephone = '1', password = '" . password_hash('Test-pass-1', PASSWORD_DEFAULT) . "', custom_field = '[]', newsletter = 0, ip = '', status = 1, safe = 0, date_added = NOW()");

	return (int)$GLOBALS['db']->insert_id;
};

$customer_id = $customer();
sql("INSERT INTO fc_customer_transaction SET customer_id = " . $customer_id . ", order_id = 0, description = 'gift', amount = 50, date_added = NOW()");
$buyers = buyers('cod.cod');

foreach ($buyers as $buyer) {
	sql('UPDATE fc_order SET customer_id = ' . $customer_id . ' WHERE order_id = ' . $buyer->order_id);
	sql("INSERT INTO fc_order_total SET order_id = " . $buyer->order_id . ", extension = 'fcommerce', code = 'credit', title = 'Store Credit', value = -50, sort_order = 7");
}

together(array_map(static fn (Buyer $buyer): CurlHandle => $buyer->pay('cod'), $buyers));
check('50 of credit, ' . BUYERS . ' orders at once: spent once', (float)value('SELECT SUM(amount) FROM fc_customer_transaction WHERE customer_id = ' . $customer_id), 0.0);
check('one order is placed with it', active($buyers), 1);

// Points were chosen for a full cart, then the cart got smaller in another way
$customer_id = $customer();
sql("INSERT INTO fc_customer_reward SET customer_id = " . $customer_id . ", order_id = 0, description = 'gift', points = 100, date_added = NOW()");
$buyers = buyers('cod.cod');

foreach ($buyers as $buyer) {
	sql('UPDATE fc_order SET customer_id = ' . $customer_id . ' WHERE order_id = ' . $buyer->order_id);
	sql("INSERT INTO fc_order_total SET order_id = " . $buyer->order_id . ", extension = 'fcommerce', code = 'reward', title = 'Reward Points (-100)', value = -50, sort_order = 7");
}

together(array_map(static fn (Buyer $buyer): CurlHandle => $buyer->pay('cod'), $buyers));
check('100 points, ' . BUYERS . ' orders at once: spent once', value('SELECT SUM(points) FROM fc_customer_reward WHERE customer_id = ' . $customer_id), '0');

// Points for two items, then the customer takes one out of the cart on another device
sql('UPDATE fc_product SET points = 100 WHERE product_id = ' . PRODUCT);
$customer_id = $customer();
sql('INSERT INTO fc_customer_reward SET customer_id = ' . $customer_id . ", order_id = 0, description = 'gift', points = 500, date_added = NOW()");
$buyer = new Buyer([], 2);
preg_match('/login_token=([a-zA-Z0-9]+)/', $buyer->post('account/login')['body'] ?? '', $match);
$curl = request('account/login.login&login_token=' . ($match[1] ?? ''), ['email' => value('SELECT email FROM fc_customer WHERE customer_id = ' . $customer_id), 'password' => 'Test-pass-1'], $buyer->jar);
curl_setopt($curl, CURLOPT_HEADER, true);
preg_match_all('/^set-cookie: ([^=]+=[^;]+)/im', (string)curl_exec($curl), $match);
$buyer->jar = $match[1] ? end($match[1]) : $buyer->jar;
$buyer->post('extension/fcommerce/checkout/reward.save', ['reward' => 200]);
$cart = html_entity_decode($buyer->post('checkout/cart')['body'] ?? '');
check('200 points for two items', str_contains($cart, '(-200)') || str_contains($cart, '(200)'), true);
sql('UPDATE fc_cart SET quantity = 1 WHERE customer_id = ' . $customer_id);
$cart = html_entity_decode($buyer->post('checkout/cart')['body'] ?? '');
check('one item left: 100 points are used', str_contains($cart, '(-100)') || str_contains($cart, '(100)'), true);
sql('UPDATE fc_product SET points = 0 WHERE product_id = ' . PRODUCT);

echo "\nAffiliate commission\n";

setting('config_affiliate_auto', '1');
$affiliate_id = $customer();
$customer_id = $customer();
sql("INSERT INTO fc_customer_transaction SET customer_id = " . $customer_id . ", order_id = 0, description = 'gift', amount = 20, date_added = NOW()");
$buyer = (new Buyer())->checkout('cod.cod');
sql('UPDATE fc_order SET customer_id = ' . $customer_id . ', affiliate_id = ' . $affiliate_id . ', commission = 7 WHERE order_id = ' . $buyer->order_id);
sql("INSERT INTO fc_order_total SET order_id = " . $buyer->order_id . ", extension = 'fcommerce', code = 'credit', title = 'Store Credit', value = -20, sort_order = 7");
curl_exec($buyer->pay('cod'));
shop('order', 'status', (string)$buyer->order_id, '5');
$sum = static fn (int $id): float => (float)value('SELECT COALESCE(SUM(amount), 0) FROM fc_customer_transaction WHERE customer_id = ' . $id);
check('order complete: the affiliate gets 7, also when the customer paid with credit', $sum($affiliate_id), 7.0);
shop('order', 'status', (string)$buyer->order_id, (string)CANCELLED);
check('order cancelled: the affiliate loses it', $sum($affiliate_id), 0.0);
check('order cancelled: the customer gets the credit back', $sum($customer_id), 20.0);

// Payment extensions: the messages of the bank, made here with the same keys
if (is_file('/var/www/html/extension/mypos/system/library/mypos_client.php')) {
	require '/var/www/html/extension/mypos/system/library/mypos_client.php';

	echo "\nmyPOS\n";
	shop('extension', 'install', 'payment', 'mypos');

	foreach (['status' => '1', 'mode' => 'live', 'order_status_id' => '2', 'failed_status_id' => '10', 'currency' => 'EUR', 'geo_zone_id' => '0'] as $key => $value) {
		setting('payment_mypos_' . $key, $value);
	}

	// One key for both sides, so the test can sign as the bank
	$key = openssl_pkey_new(['private_key_bits' => 2048]);
	openssl_pkey_export($key, $private);
	$pack = base64_encode(json_encode(['sid' => '1', 'cn' => '1', 'pk' => $private, 'pc' => openssl_pkey_get_details($key)['key'], 'idx' => 1]));
	setting('payment_mypos_pack', $pack);
	$client = new Fcommerce\System\Library\Extension\Mypos\MyposClient($pack);
	$amount = static fn (Buyer $buyer): string => number_format((float)value('SELECT ROUND(total * currency_value, 2) FROM fc_order WHERE order_id = ' . $buyer->order_id), 2, '.', '');

	$open = static function (Buyer $buyer) use ($amount): string {
		$reference = $buyer->order_id . '-' . bin2hex(random_bytes(4));
		sql("INSERT INTO fc_mypos_payment SET order_id = " . $buyer->order_id . ", reference = '" . $reference . "', mode = 'test', amount = '" . $amount($buyer) . "', currency = 'EUR', status = 'new', date_added = NOW(), date_modified = NOW()");

		return $reference;
	};

	$message = static fn (Buyer $buyer, string $reference, string $method = 'IPCPurchaseNotify', array $more = []): CurlHandle => request('extension/mypos/payment/mypos.notify', $client->sign($method, $more + ['Amount' => $amount($buyer), 'Currency' => 'EUR', 'OrderID' => $reference, 'IPC_Trnref' => 'T' . $reference]));

	stock(10);
	$buyer = (new Buyer([], 2))->checkout('mypos.mypos');
	$reference = $open($buyer);
	$forged = $client->sign('IPCPurchaseNotify', ['Amount' => $amount($buyer), 'Currency' => 'EUR', 'OrderID' => $reference, 'IPC_Trnref' => 'X']);
	$forged['Amount'] = '0.01';
	check('a changed message is refused', curl_exec(request('extension/mypos/payment/mypos.notify', $forged)), 'Invalid signature');
	check('a good signature for less money is refused', curl_exec($message($buyer, $reference, more: ['Amount' => '0.01'])), 'Wrong amount');
	check('nothing was paid', $buyer->status(), 0);
	$answers = together(array_map(static fn (): CurlHandle => $message($buyer, $reference), range(1, 5)));
	check('the message of the bank 5 times at once: 5 times OK', $answers, array_fill(0, 5, 'OK'));
	check('paid once: stock taken once', stock(), 8);
	check('paid once: one line in the history', histories($buyer), 1);
	shop('order', 'status', (string)$buyer->order_id, (string)CANCELLED);
	curl_exec($message($buyer, $reference));
	check('the message again after the shop cancelled: stays cancelled', [$buyer->status(), stock()], [CANCELLED, 10]);

	$buyer = (new Buyer([], 2))->checkout('mypos.mypos');
	$reference = $open($buyer);
	curl_exec($message($buyer, $reference));
	together(array_map(static fn (): CurlHandle => $message($buyer, $reference, 'IPCPurchaseRollback'), range(1, 4)));
	check('the bank takes the payment back 4 times: back in stock once', [$buyer->status(), stock()], [10, 10]);

	$sold = $left = $noted = [];

	for ($round = 0; $round < $rounds; $round++) {
		stock(1);
		$buyers = buyers('mypos.mypos', 2);
		$references = array_map($open, $buyers);
		together([$message($buyers[0], $references[0]), $message($buyers[1], $references[1])]);
		$sold[] = active($buyers);
		$left[] = stock();
		$noted[] = (int)value('SELECT COUNT(DISTINCT order_id) FROM fc_order_history WHERE order_id IN (' . implode(',', array_column($buyers, 'order_id')) . ') AND notify = 0 AND comment != \'\'');
	}

	check('2 buyers paid for the last one at once: one order goes on', $sold, array_fill(0, $rounds, 1));
	check('the stock ends at 0', $left, array_fill(0, $rounds, 0));
	check('the other one is held, with a note for the shop', $noted, array_fill(0, $rounds, 1));
	stock(1);
	$buyers = buyers('mypos.mypos', 1);
	stock(0);
	$answer = (string)curl_exec(request('extension/mypos/payment/mypos.confirm', null, $buyers[0]->jar));
	check('sold out before the payment page: the buyer does not get to pay', str_contains($answer, 'checkout/cart') || str_contains($answer, '/cart'), true);
}

if (is_file('/var/www/html/extension/piraeus_bank/system/library/piraeus_client.php')) {
	echo "\nPiraeus Bank\n";
	shop('extension', 'install', 'payment', 'piraeus_bank');

	foreach (['status' => '1', 'mode' => 'test', 'order_status_id' => '2', 'geo_zone_id' => '0', 'test_acquirer_id' => '14', 'test_merchant_id' => '1', 'test_pos_id' => '99', 'test_username' => 'u', 'test_password' => 'p'] as $key => $value) {
		setting('payment_piraeus_bank_' . $key, $value);
	}

	$open = static function (Buyer $buyer): string {
		$reference = $buyer->order_id . '-' . bin2hex(random_bytes(6));
		sql("INSERT INTO fc_piraeus_bank_payment SET order_id = " . $buyer->order_id . ", reference = '" . $reference . "', ticket = 'ticket', acquirer_id = '14', pos_id = '99', mode = 'test', amount = (SELECT ROUND(total * currency_value, 2) FROM fc_order WHERE order_id = " . $buyer->order_id . "), status = 'new', date_added = NOW(), date_modified = NOW()");

		return $reference;
	};

	$message = static function (string $reference, string $ticket = 'ticket'): CurlHandle {
		$post = ['MerchantReference' => $reference, 'ApprovalCode' => 'A1', 'Parameters' => '', 'ResponseCode' => '00', 'SupportReferenceID' => '5', 'AuthStatus' => '02', 'PackageNo' => '7', 'StatusFlag' => 'Success'];
		$post['HashKey'] = strtoupper(hash_hmac('sha256', $ticket . ';99;14;' . implode(';', $post), $ticket));

		return request('extension/piraeus_bank/payment/piraeus_bank.callback', $post + ['ResultCode' => '0', 'TransactionId' => '9', 'PaymentMethod' => 'Card', 'CardType' => '1']);
	};

	stock(10);
	$buyer = (new Buyer([], 2))->checkout('piraeus_bank.piraeus_bank');
	$reference = $open($buyer);
	curl_exec($message($reference, 'wrong'));
	check('a message with a wrong key pays nothing', $buyer->status(), 0);
	together(array_map(static fn (): CurlHandle => $message($reference), range(1, 5)));
	check('the answer of the bank 5 times at once: paid once', [$buyer->status(), stock(), histories($buyer)], [2, 8, 1]);
	shop('order', 'status', (string)$buyer->order_id, (string)CANCELLED);
	curl_exec($message($reference));
	check('the answer again after the shop cancelled: stays cancelled', [$buyer->status(), stock()], [CANCELLED, 10]);

	$sold = $left = [];

	for ($round = 0; $round < $rounds; $round++) {
		stock(1);
		$buyers = buyers('piraeus_bank.piraeus_bank', 2);
		together(array_map(static fn (Buyer $buyer): CurlHandle => $message($open($buyer)), $buyers));
		$sold[] = active($buyers);
		$left[] = stock();
	}

	check('2 buyers paid for the last one at once: one order goes on', $sold, array_fill(0, $rounds, 1));
	check('the stock ends at 0', $left, array_fill(0, $rounds, 0));
	stock(1);
	$buyers = buyers('piraeus_bank.piraeus_bank', 1);
	stock(0);
	$answer = (string)curl_exec(request('extension/piraeus_bank/payment/piraeus_bank.confirm', null, $buyers[0]->jar));
	check('sold out before the page of the bank: the buyer does not get to pay', str_contains($answer, 'checkout/cart') || str_contains($answer, '/cart'), true);
}

echo "\nPictures and texts of the methods\n";

setting('storefront_method_shipping_flat_image', 'catalog/f-commerce.png');
setting('storefront_method_payment_cod_image', 'catalog/f-commerce.png');
setting('storefront_method_payment_cod_text', '{"1":"Pay at the door"}');
sql("UPDATE `fc_setting` SET `serialized` = 1 WHERE `key` = 'storefront_method_payment_cod_text'");
setting('payment_cod_fee', '2');
stock(10);
$buyer = (new Buyer([], 1))->checkout('cod.cod');
$delivery = $buyer->post('checkout/shipping_method.quote')['shipping_methods']['flat']['quote']['flat'] ?? [];
$paying = $buyer->post('checkout/payment_method.getMethods')['payment_methods']['cod']['option']['cod'] ?? [];
check('the delivery has its picture', [str_contains($delivery['image'] ?? '', 'f-commerce-112x112'), $delivery['help'] ?? null], [true, '']);
check('the payment has its picture, text and cost', [str_contains($paying['image'] ?? '', 'f-commerce-112x112'), $paying['help'] ?? null, (float)($paying['cost'] ?? 0)], [true, 'Pay at the door', 2.0]);
check('the order keeps the method without them', array_keys((array)json_decode(value('SELECT payment_method FROM fc_order WHERE order_id = ' . (int)$buyer->order_id), true)), ['code', 'name']);
setting('config_guarantee_notice', '1');
$long = (string)curl_exec(request('checkout/confirm.confirm', null, $buyer->jar));
setting('storefront_checkout_guarantee', 'small');
$short = (string)curl_exec(request('checkout/confirm.confirm', null, $buyer->jar));
check('the notice about the guarantee is whole, or a line when the shop wants that', [str_contains($long, 'class="guarantee-notice"'), str_contains($short, 'class="guarantee-link"'), str_contains($short, 'class="guarantee-notice"')], [true, true, false]);
setting('storefront_checkout_guarantee', 'full');
// The PHP of this container cannot read WebP
file_put_contents('/var/www/html/image/catalog/test.webp', base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA'));
setting('storefront_method_payment_cod_image', 'catalog/test.webp');
$paying = $buyer->post('checkout/payment_method.getMethods')['payment_methods']['cod']['option']['cod'] ?? [];
check('a WebP picture does not break the page', str_contains($paying['image'] ?? '', 'catalog/test'), true);
setting('payment_cod_fee', '0');

echo "\nWrong input\n";

$buyer = new Buyer();
$answer = $buyer->post('extension/fcommerce/checkout/coupon.save', ['coupon' => ['ONCE']]);
check('a list instead of a coupon is refused', isset($answer['error']), true);
$answer = $buyer->post('extension/fcommerce/checkout/shipping.quote', ['country_id' => ['1'], 'zone_id' => ['1'], 'postcode' => ['1']]);
check('lists in the shipping estimate are refused', isset($answer['error']), true);
$answer = $buyer->post('extension/fcommerce/checkout/shipping.quote', ['country_id' => 84, 'zone_id' => value('SELECT MIN(zone_id) FROM fc_zone WHERE country_id = 84'), 'postcode' => '10431']);
check('a good shipping estimate works', !empty($answer['shipping_methods']), true);

foreach (['extension/fcommerce/checkout/shipping.save' => 'shipping_method', 'checkout/shipping_method.save' => 'shipping_method', 'checkout/payment_method.save' => 'payment_method'] as $route => $key) {
	$answer = $buyer->post($route, [$key => ['a.b']]);
	check('a list is refused by ' . $route, isset($answer['error']) || isset($answer['redirect']), true);
}

for ($try = 0; $try < 31; $try++) {
	$answer = $buyer->post('extension/fcommerce/checkout/coupon.save', ['coupon' => 'GUESS' . $try]);
}

check('31 coupon guesses: the last ones are refused', str_contains(json_encode($answer), 'Too many'), true);

$log = '/var/www/html/system/storage/logs/error.log';
$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP |Error:|Exception/', $line));

echo "\n";
check('no PHP errors in the log', array_slice(array_values(array_unique($errors)), 0, 5), []);

require __DIR__ . '/admin_operations.php';
require __DIR__ . '/eu_sales.php';
require __DIR__ . '/builder.php';
require __DIR__ . '/product_details.php';
require __DIR__ . '/product_pages.php';
require __DIR__ . '/products.php';
require __DIR__ . '/product_import.php';
require __DIR__ . '/product_import_fixes.php';
require __DIR__ . '/product_import_auto.php';
require __DIR__ . '/features.php';
require __DIR__ . '/emails.php';
require __DIR__ . '/orders_stock.php';
require __DIR__ . '/compatibility.php';
require __DIR__ . '/languages.php';
require __DIR__ . '/addresses.php';
require __DIR__ . '/empty_categories.php';
require __DIR__ . '/seo.php';

echo "\n" . ($failed ? $failed . ' checks failed.' : 'All checks passed.') . "\n";
exit($failed ? 1 : 0);
