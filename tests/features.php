<?php
// Features that can be switched off, and the rest of the EU list: order texts, downloads, delivery, company, recalls, cookies
// by kind, newsletters, personal data, reviews and prices of variants. Runs after product_details.php.

/** One page of the shop with its status code */
function visit(string $route, string $jar = '', ?array $post = null, array $headers = []): array {
	$curl = request($route, $post, $jar);
	curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
	$body = (string)curl_exec($curl);

	return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body];
}

/** The words of a page, without its code */
function words(string $html): string {
	return trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)preg_replace('~<(script|style)\b.*?</\1>~is', '', $html)), ENT_QUOTES)));
}

/** A setting with a list in it */
function lists(string $code, string $key, array $value, int $store_id = 0): void {
	sql("DELETE FROM fc_setting WHERE `key` = '" . $key . "' AND store_id = " . $store_id);
	sql("INSERT INTO fc_setting SET store_id = " . $store_id . ", code = '" . $code . "', `key` = '" . $key . "', value = '" . $GLOBALS['db']->real_escape_string(json_encode($value)) . "', serialized = 1");
}

array_map('unlink', glob('/var/www/html/system/storage/cache/*limit*') ?: []);
$log ??= '/var/www/html/system/storage/logs/error.log';
$home = 'common/home&language=en-gb';

echo "\nFeatures\n";
$features = json_decode(shop('feature', 'list', '--format=json'), true) ?: [];
$codes = array_column($features, 'code');
check('php fc feature list has all of them, with a name', [count($codes) > 50, array_filter($features, static fn (array $row): bool => $row['name'] === '' || $row['name'] === $row['code'])], [true, []]);

$list = require '/var/www/html/system/config/feature.php';
$settings = static fn (): string => md5(json_encode(sql("SELECT store_id, `key`, value FROM fc_setting WHERE code <> 'feature' ORDER BY store_id, `key`")));

// What each page needs to run is there
setting('config_cookie_id', '3');
setting('config_gdpr_id', '3');
$off_before = array_column(array_filter($features, static fn (array $row): bool => $row['status'] == 'off'), 'code');
shop('feature', 'on', ...$codes);
$before = $settings();

$category = 'product/category&language=en-gb&limit=100&path=' . value('SELECT MIN(category_id) FROM fc_product_to_category WHERE product_id = ' . PRODUCT);
stock(100);
$visitor = new Buyer([], 1);
$pages = [$home, $category, 'product/product&language=en-gb&product_id=' . PRODUCT, 'product/search&language=en-gb&search=a', 'checkout/cart&language=en-gb', 'checkout/checkout&language=en-gb', 'account/login&language=en-gb', 'account/register&language=en-gb', 'information/information&language=en-gb&information_id=2'];
$admin_pages = ['common/dashboard', 'catalog/product.form&product_id=' . PRODUCT, 'catalog/category', 'sale/order', 'customer/customer', 'setting/setting', 'setting/feature', 'setting/legal', 'tool/shop_health'];

/** Opens all pages and says what is wrong with them */
$walk = static function (string $what) use ($pages, $admin_pages, $visitor, $session): array {
	$wrong = [];
	$answers = together(array_map(static fn (string $route): CurlHandle => request($route, null, $visitor->jar), $pages));

	foreach ($pages as $key => $route) {
		$name = explode('&', $route)[0];

		if (!str_contains($answers[$key], '</html>')) {
			$wrong[] = $what . ': ' . $name . ' is not whole';
		}

		if (preg_match('/<(?:a|button)\b[^<>]*(?:href|formaction)=""[^<>]*>/', $answers[$key], $match)) {
			$wrong[] = $what . ': ' . $name . ' has ' . $match[0];
		}
	}

	foreach ($admin_pages as $route) {
		if (!str_contains(adminRequest($route . $session), '</html>')) {
			$wrong[] = $what . ': admin ' . explode('&', $route)[0] . ' is not whole';
		}
	}

	return $wrong;
};

check('all on: every page works', $walk('on'), []);

$wrong = [];
$log_size = is_file($log) ? filesize($log) : 0;

foreach ($list as $code => $feature) {
	if (!in_array($code, $codes, true)) {
		continue;
	}

	shop('feature', 'off', $code);
	$wrong = [...$wrong, ...$walk($code)];

	foreach ($feature['catalog'] ?? [] as $route) {
		if (str_contains($route, 'module/') || $route == 'common/builder') {
			continue;
		}

		[$status, $body] = visit($route . '&language=en-gb', $visitor->jar);

		// Guests sign in first there: the file or the subscription may be theirs
		if ($status != (in_array($route, ['account/download', 'account/subscription']) ? 302 : 404)) {
			$wrong[] = $code . ': ' . $route . ' answers ' . $status;
		}
	}

	foreach ($feature['admin'] ?? [] as $route) {
		if (!str_contains(adminRequest($route . $session), 'data-feature-off')) {
			$wrong[] = $code . ': admin ' . $route . ' still opens';
		}
	}

	shop('feature', 'on', $code);
}

check('each one off by itself: its pages are gone, the others work and have no empty links', array_slice($wrong, 0, 12), []);
shop('feature', 'off', ...$codes);
check('all off at once', $walk('off'), []);
$answer = $visitor->post('account/wishlist.add', ['product_id' => PRODUCT]);
check('a button of a page from before gets an answer it understands', is_array($answer) && !isset($answer['success']), true);
shop('feature', 'on', ...$codes);
check('all on again: the settings are as they were', $settings() === $before, true);
clearstatcache();
$new = is_file($log) ? array_values(array_unique(array_map(static fn (string $line): string => substr($line, 22), explode("\n", trim((string)file_get_contents($log, false, null, $log_size)))))) : [];
check('nothing new in the error log', array_slice(array_filter($new, static fn (string $line): bool => $line !== '' && !str_contains($line, 'ermission')), 0, 5), []);

shop('feature', 'off', 'unit_price', '--place=list');
change(PRODUCT, ['contents' => 250, 'contents_unit' => 'g']);
shop('cache', 'flush');
check('a price per unit off in lists only', [str_contains(visit($category)[1], 'class="price-unit'), str_contains(page(), 'data-fc-unit-price')], [false, true]);
shop('feature', 'on', 'unit_price', '--place=list');
shop('cache', 'flush');
check('and on again', str_contains(visit($category)[1], 'class="price-unit'), true);
change(PRODUCT, ['contents' => 0]);

// A second store on another address of the same computer
sql("INSERT INTO fc_store SET name = 'Second', url = 'http://localhost/'");
$store_id = (int)$db->insert_id;
sql("INSERT INTO fc_product_to_store SELECT product_id, " . $store_id . " FROM fc_product_to_store WHERE store_id = 0");
sql("INSERT INTO fc_setting (store_id, code, `key`, value, serialized) SELECT " . $store_id . ", code, `key`, value, serialized FROM fc_setting WHERE store_id = 0 AND code = 'config' AND `key` NOT IN ('config_url')");
sql("INSERT INTO fc_setting SET store_id = " . $store_id . ", code = 'config', `key` = 'config_url', value = 'http://localhost/', serialized = 0");
shop('cache', 'flush');
$second = static function (string $route): string {
	$curl = request($route);
	curl_setopt($curl, CURLOPT_URL, str_replace('127.0.0.1', 'localhost', URL) . $route);

	return (string)curl_exec($curl);
};
shop('feature', 'off', 'compare', '--store=' . $store_id);
$product = 'product/product&language=en-gb&product_id=' . PRODUCT;
check('off in one store, on in the other', [str_contains($second($product), 'product/compare'), str_contains(visit($product)[1], 'product/compare')], [false, true]);
shop('feature', 'reset', 'compare', '--store=' . $store_id);
shop('feature', 'off', 'compare');
check('a store without a switch of its own follows the main store', [str_contains($second($product), 'product/compare'), str_contains(visit($product)[1], 'product/compare')], [false, false]);
shop('feature', 'on', 'compare');

shop('feature', 'off', 'unit_price', '--place=list', '--store=' . $store_id);
check('a store can have places of its own without a switch of its own', [value("SELECT value FROM fc_setting WHERE `key` = 'feature_unit_price_hide' AND store_id = " . $store_id), (int)value("SELECT COUNT(*) FROM fc_setting WHERE `key` = 'feature_unit_price' AND store_id = " . $store_id)], ['["list"]', 0]);
shop('feature', 'reset', 'unit_price', '--store=' . $store_id);

sql("DELETE FROM fc_product_to_store WHERE store_id = 0 AND product_id = " . PRODUCT);
shop('cache', 'flush');
$order_call = static fn (int $store_id, string $call, array $post): array => json_decode(adminRequest('sale/order.call&call=' . $call . '&language=en-gb&currency=EUR&store_id=' . $store_id . $session, $post), true) ?? [];
$add = static fn (int $store_id): bool => isset($order_call($store_id, 'cart', ['product' => [['product_id' => PRODUCT, 'quantity' => 1]]])['error']);
check('an order that the admin makes belongs to its store', [$add($store_id), $add(0)], [false, true]);
sql("INSERT INTO fc_product_to_store SET store_id = 0, product_id = " . PRODUCT);
shop('cache', 'flush');

$form = adminRequest('setting/feature' . $session);
check('System > Features has a switch for each', count(array_filter($codes, static fn (string $code): bool => !str_contains($form, 'feature[' . $code . ']') && !str_contains($form, 'name="' . $code) && !str_contains($form, '"' . $code . '"'))), 0);

// An extension has switches of its own
@mkdir('/var/www/html/extension/fcommerce/system/config', 0755, true);
$extension_file = '/var/www/html/extension/fcommerce/system/config/feature.php';
$extension_had = is_file($extension_file) ? file_get_contents($extension_file) : null;
file_put_contents($extension_file, "<?php\nreturn ['test_thing' => ['default' => false, 'catalog' => ['extension/fcommerce/module/html']]];\n");
check('an extension brings its own', [str_contains(shop('feature', 'list', '--format=json'), 'fcommerce_test_thing'), str_contains(shop('feature', 'on', 'fcommerce_test_thing'), 'is on')], [true, true]);

if ($extension_had === null) {
	unlink($extension_file);
} else {
	file_put_contents($extension_file, $extension_had);
}

sql("DELETE FROM fc_setting WHERE `key` = 'feature_fcommerce_test_thing'");
check('a broken code says so', str_contains(shop('feature', 'off', 'nonsense'), 'There is no feature'), true);

echo "\nOrder texts\n";
$inbox = tempnam(sys_get_temp_dir(), 'mail');
exec('php ' . escapeshellarg(__DIR__ . '/smtp.php') . ' 2525 ' . escapeshellarg($inbox) . ' > /dev/null 2>&1 & echo $!', $feature_server);
usleep(300000);
setting('config_mail_engine', 'smtp');
setting('config_mail_smtp_hostname', '127.0.0.1');
setting('config_mail_smtp_username', '');
setting('config_mail_smtp_password', '');
setting('config_mail_smtp_port', '2525');
setting('config_mail_smtp_timeout', '5');
setting('config_checkout_id', '2');
setting('config_return_id', '4');
setting('legal_company_name', 'Test Company');
setting('legal_company_form', 'Ltd');
setting('legal_company_register', 'HRB 12345');
setting('legal_company_vat', 'DE123456789');
sql("UPDATE fc_information_description SET description = '&lt;h2&gt;Terms&lt;/h2&gt;&lt;p&gt;The first wording. &lt;a href=&quot;/index.php?route=information/contact&quot;&gt;Contact&lt;/a&gt;&lt;/p&gt;&lt;script&gt;alert(1)&lt;/script&gt;' WHERE information_id = 2");
shop('cache', 'flush');
stock(100);
sql('UPDATE fc_product SET price = 20 WHERE product_id = ' . PRODUCT);

$buyer = (new Buyer([], 1))->checkout('cod.cod');
curl_exec($buyer->pay('cod'));
$mail = html_entity_decode(implode("\n", mails()));
check('the order email has the terms, the returns page and the withdrawal form', [str_contains($mail, 'The first wording.'), str_contains($mail, 'data-fc-legal') || str_contains($mail, 'Model withdrawal form'), str_contains($mail, 'Test Company')], [true, true, true]);
check('without scripts, and with links that work in an email', [str_contains($mail, 'alert(1)'), str_contains($mail, 'href="http://127.0.0.1/index.php?route=information/contact"')], [false, true]);
check('the company details are in the email', str_contains($mail, 'HRB 12345') && str_contains($mail, 'DE123456789'), true);
sql("UPDATE fc_information_description SET description = '&lt;p&gt;The second wording.&lt;/p&gt;' WHERE information_id = 2");
shop('cache', 'flush');
$order_page = adminRequest('sale/order.info&order_id=' . $buyer->order_id . $session);
check('the order keeps the words of its day', str_contains($order_page, 'The first wording.') && !str_contains($order_page, 'The second wording.'), true);
$other = (new Buyer([], 1))->checkout('cod.cod');
$texts = static fn (int $order_id): array => array_column(sql('SELECT code, legal_text_id FROM fc_order_legal WHERE order_id = ' . $order_id . ' ORDER BY code'), 'legal_text_id', 'code');
check('a later order has the new words, and shares the ones that did not change', [$texts($buyer->order_id)['terms'] != $texts($other->order_id)['terms'], $texts($buyer->order_id)['withdrawal'] == $texts($other->order_id)['withdrawal']], [true, true]);

file_put_contents($inbox, '');
shop('feature', 'off', 'order_terms', '--place=email');
$quiet = (new Buyer([], 1))->checkout('cod.cod');
curl_exec($quiet->pay('cod'));
check('off in the email: kept with the order all the same', [str_contains(html_entity_decode(implode("\n", mails())), 'The second wording.'), isset($texts($quiet->order_id)['terms'])], [false, true]);
shop('feature', 'on', 'order_terms', '--place=email');
shop('feature', 'off', 'order_terms');
$none = (new Buyer([], 1))->checkout('cod.cod');
check('off everywhere: nothing is kept', $texts($none->order_id), []);
shop('feature', 'on', 'order_terms');

echo "\nDownloads\n";
sql("INSERT INTO fc_download SET filename = 'x', mask = 'manual.pdf', date_added = NOW()");
$download_id = (int)$db->insert_id;
sql("INSERT INTO fc_download_description SET download_id = " . $download_id . ", language_id = 1, name = 'Manual'");
sql("INSERT INTO fc_product_to_download SET product_id = " . PRODUCT . ", download_id = " . $download_id);
shop('cache', 'flush');
// A download needs an account
$account = ['account' => 1, 'password' => 'Test-pass-1', 'confirm' => 'Test-pass-1', 'agree' => 1];
$buyer = (new Buyer([], 1))->checkout('cod.cod', $account, false);
$last = static fn (Buyer $buyer): string => (string)curl_exec(request('checkout/confirm.confirm&language=en-gb', null, $buyer->jar));
$page = $last($buyer);
check('a download needs a yes: before it there is a question, no button and no order', [str_contains($page, 'input-download-consent'), str_contains($page, 'button-confirm'), $buyer->order_id], [true, false, 0]);
$buyer->post('checkout/confirm.consent', ['consent' => 1]);
$page = $last($buyer);
$buyer->order_id = (int)value("SELECT MAX(order_id) FROM fc_order WHERE email = '" . $buyer->email . "'");
curl_exec($buyer->pay('cod'));
check('after it the order goes through, with the yes in it', [str_contains($page, 'button-confirm'), $buyer->status(), isset($texts($buyer->order_id)['download'])], [true, 1, true]);
$back = (new Buyer([], 1))->checkout('cod.cod', $account, false);
$back->post('checkout/confirm.consent', ['consent' => 1]);
$back->order_id = (int)value("SELECT MAX(order_id) FROM fc_order WHERE email = '" . $back->email . "'");
$back->post('checkout/confirm.consent', ['consent' => 0]);
curl_exec($back->pay('cod'));
check('a yes that was taken back stops the order that was ready', [$back->order_id > 0, $back->status()], [true, 0]);
shop('feature', 'off', 'download_consent');
$member = $buyer = (new Buyer([], 1))->checkout('cod.cod', $account);
check('switched off: no question', [str_contains($last($buyer), 'input-download-consent'), isset($texts($buyer->order_id)['download'])], [false, false]);
shop('feature', 'on', 'download_consent');
// The page of the account that the menu leads to, or its status code without a link in the menu
$reach = static function (string $page, string $jar) use ($home): array {
	preg_match('~customer_token=(\w+)~', $menu = visit($home, $jar)[1], $token);

	return [str_contains($menu, 'route=' . $page . '&'), visit($page . '&language=en-gb&customer_token=' . ($token[1] ?? ''), $jar)[0]];
};
sql('UPDATE fc_order SET order_status_id = 1 WHERE order_id = ' . $buyer->order_id);
shop('feature', 'off', 'download');
check('downloads off: the page is gone from the account', $reach('account/download', $buyer->jar), [false, 404]);
sql('UPDATE fc_order SET order_status_id = 5 WHERE order_id = ' . $buyer->order_id);
check('... but not for a customer who paid for a file', $reach('account/download', $buyer->jar), [true, 200]);
check('... who can sign in first', visit('account/download&language=en-gb', '')[0], 302);
shop('feature', 'on', 'download');
sql('DELETE FROM fc_product_to_download WHERE product_id = ' . PRODUCT);
sql('DELETE FROM fc_download WHERE download_id = ' . $download_id);
shop('cache', 'flush');

echo "\nDelivery and company\n";
$visitor = new Buyer([], 1);
$cart = words(visit('checkout/cart&language=en-gb', $visitor->jar)[1]);
check('the cart says where the shop delivers and how to pay', [str_contains($cart, 'countries'), str_contains($cart, 'Cash On Delivery') || str_contains($cart, 'Cash on delivery')], [true, true]);
lists('legal', 'legal_delivery_text', [1 => 'Only to Greece & Cyprus. No islands.']);
check('or what the shop writes itself', str_contains(visit('checkout/checkout&language=en-gb', $visitor->jar)[1], 'Only to Greece & Cyprus. No islands.'), true);
lists('legal', 'legal_delivery_text', []);
shop('feature', 'off', 'delivery_info', '--place=cart');
check('off in the cart only', [str_contains(visit('checkout/cart&language=en-gb', $visitor->jar)[1], 'data-fc-delivery'), str_contains(visit('checkout/checkout&language=en-gb', $visitor->jar)[1], 'data-fc-delivery')], [false, true]);
shop('feature', 'on', 'delivery_info', '--place=cart');

check('who the shop is, in the footer and on the contact page', [str_contains(words(visit($home)[1]), 'Test Company, Ltd'), substr_count(visit($home)[1], 'data-fc-company'), str_contains(visit('information/contact&language=en-gb')[1], 'data-fc-company-details')], [true, 1, true]);
sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'common/footer', '</main>{{ cookie }}</body></html>', 1, NOW())");
shop('cache', 'flush');
check('a theme with an old footer shows it too', substr_count(visit($home)[1], 'data-fc-company'), 1);
sql("DELETE FROM fc_theme WHERE route = 'common/footer'");
shop('cache', 'flush');
$order_id = (int)value('SELECT MAX(order_id) FROM fc_order WHERE order_status_id > 0');
$invoice = static fn (): string => words(adminRequest('sale/order.invoice&order_id=' . $order_id . $session));
check('and on the printed invoice', str_contains($printed = $invoice(), 'Test Company, Ltd') && str_contains($printed, 'HRB 12345') && str_contains($printed, 'DE123456789'), true);
shop('feature', 'off', 'company', '--place=invoice');
check('unless it is off there', [str_contains($invoice(), 'HRB 12345'), str_contains(words(visit($home)[1]), 'HRB 12345')], [false, true]);
shop('feature', 'on', 'company', '--place=invoice');
setting('legal_company_name', '');
check('without a name there is nothing', str_contains(visit($home)[1], 'data-fc-company'), false);

echo "\nRecalls\n";
$late = (new Buyer([], 1))->checkout('cod.cod');
$bought = (new Buyer([], 1))->checkout('cod.cod');
curl_exec($bought->pay('cod'));
$variant = (int)value('SELECT MAX(product_id) FROM fc_product WHERE master_id = 0 AND product_id <> ' . PRODUCT);
$recall = ['type' => 'recall', 'product' => [PRODUCT], 'batch' => 'L-17', 'stop_sale' => 1, 'status' => 1, 'name' => [1 => 'Test <b>mug</b>'], 'hazard' => [1 => 'It can break when it is hot.'], 'action' => [1 => 'Stop using it now.'], 'remedies' => ['refund', 'replace'], 'remedy' => [1 => ''], 'email' => 'recall@example.com', 'telephone' => '', 'url' => '', 'image' => ''];
$answer = json_decode(adminRequest('catalog/recall.save' . $session, ['hazard' => [1 => '']] + $recall), true);
check('a recall without its danger is refused', array_keys($answer['error'] ?? []), ['hazard', 'warning']);
$answer = json_decode(adminRequest('catalog/recall.save' . $session, ['name' => [1 => 'Mug'], 'hazard' => [2 => 'It breaks.'], 'action' => [2 => 'Stop.']] + $recall), true);
check('and one that no language has whole', isset($answer['error']) || (int)value('SELECT COUNT(*) FROM fc_language') < 2, true);
$answer = json_decode(adminRequest('catalog/recall.save' . $session, $recall), true);
$recall_id = (int)($answer['recall_id'] ?? 0);
check('a whole one is saved', $recall_id > 0, true);
$notice = visit('information/recall.info&language=en-gb&recall_id=' . $recall_id);
check('its page has the words of the EU form', [$notice[0], str_contains(words($notice[1]), 'Product Safety Recall'), str_contains($notice[1], '<b>mug</b>'), str_contains(words($notice[1]), 'It can break when it is hot.')], [200, true, false, true]);
shop('cache', 'flush');
$shown = page();
check('the product says so and cannot be bought', [str_contains($shown, 'data-fc-recall-notice'), isset($visitor->post('checkout/cart.add', ['product_id' => PRODUCT, 'quantity' => 1])['error'])], [true, true]);
check('it goes out of carts that had it', str_contains(visit('checkout/cart&language=en-gb', $visitor->jar)[1], 'product_id=' . PRODUCT . '"'), false);
check('the footer has a link to all recalls', str_contains(visit($home)[1], 'data-fc-recall'), true);
curl_exec($late->pay('cod'));
check('who was at the last button already cannot order it any more', $late->status(), 0);
$line = ['product' => [['product_id' => PRODUCT, 'quantity' => 1]]];
check('the admin cannot put it into a new order, but keeps it in an old one', [isset($order_call(0, 'cart', $line)['error']), isset($order_call(0, 'cart', $line + ['order_id' => $bought->order_id])['error'])], [true, false]);
sql('UPDATE fc_product SET master_id = ' . PRODUCT . ' WHERE product_id = ' . $variant);
adminRequest('catalog/product.copy' . $session, ['selected' => [$variant]]);
$copy = (int)value('SELECT MAX(product_id) FROM fc_product');
check('a new variant of it is called back too', [$copy > $variant, value('SELECT recall_id FROM fc_product WHERE product_id = ' . $copy)], [true, (string)$recall_id]);
sql('UPDATE fc_product SET master_id = 0 WHERE product_id = ' . $variant);
adminRequest('catalog/product.delete' . $session, ['selected' => [$copy]]);
check('and what is no variant of it any more is for sale again', value('SELECT recall_id FROM fc_product WHERE product_id = ' . $variant), '0');
file_put_contents($inbox, '');
sql("UPDATE fc_order SET email = 'first@example.com' WHERE order_id = " . $buyer->order_id);
sql("DELETE FROM fc_order WHERE email LIKE 'buyer-%' AND order_id NOT IN (SELECT order_id FROM (SELECT order_id FROM fc_order ORDER BY order_id DESC LIMIT 3) x)");

// One of a variant that is gone from the shop, and one that never was an order
$failed_status = (int)value('SELECT MAX(order_status_id) FROM fc_order_status') + 50;

foreach (['gone' => [1, 999999], 'refused' => [$failed_status, PRODUCT]] as $name => [$status, $product_id]) {
	sql("INSERT INTO fc_order SET firstname = 'A', lastname = 'B', email = '" . $name . "@example.com', order_status_id = " . $status . ", language_id = 1, language_code = 'en-gb', currency_code = 'EUR', currency_value = 1, date_added = NOW(), date_modified = NOW()");
	$made = (int)$db->insert_id;
	sql("INSERT INTO fc_order_history (order_id, order_status_id, notify, comment, date_added) VALUES (" . $made . ", " . $status . ", 0, '', NOW())");
	sql("INSERT INTO fc_order_product (order_id, product_id, master_id, name, model, quantity, price, total, tax, reward) VALUES (" . $made . ", " . $product_id . ", " . ($product_id == PRODUCT ? 0 : PRODUCT) . ", 'x', 'x', 1, 1, 1, 0, 0)");
}

$buyers_of_it = 1 + (int)value("SELECT COUNT(DISTINCT o.email) FROM fc_order o JOIN fc_order_product op USING (order_id) WHERE op.product_id = " . PRODUCT . " AND o.order_status_id > 0 AND o.order_status_id <> " . $failed_status . " AND o.order_status_id <> " . (int)value("SELECT value FROM fc_setting WHERE `key` = 'config_void_status_id' AND store_id = 0"));

do {
	$answer = json_decode(adminRequest('catalog/recall.send&recall_id=' . $recall_id . $session, ['start' => isset($answer['left']) ? 0 : 1]), true);
} while (($answer['left'] ?? 0) > 0);

check('every buyer gets one email', [count(mails($buyers_of_it)), (int)value('SELECT COUNT(*) FROM fc_recall_customer WHERE date_mailed IS NOT NULL')], [$buyers_of_it, $buyers_of_it]);
check('also who bought a variant that is gone, and nobody whose order was refused', [(int)value("SELECT COUNT(*) FROM fc_recall_customer WHERE email = 'gone@example.com'"), (int)value("SELECT COUNT(*) FROM fc_recall_customer WHERE email = 'refused@example.com'")], [1, 0]);
adminRequest('catalog/recall.send&recall_id=' . $recall_id . $session, ['start' => 1]);
check('pressed again, nobody gets a second one', count(mails($buyers_of_it)), $buyers_of_it);
check('the list can be saved as proof', substr_count(adminRequest('catalog/recall.export&recall_id=' . $recall_id . $session), '@example.com') >= $buyers_of_it, true);
shop('feature', 'off', 'recall', '--place=footer');
check('off in the footer only', [str_contains(visit($home)[1], 'data-fc-recall"') || str_contains(visit($home)[1], 'data-fc-recall>'), str_contains(page(), 'data-fc-recall-notice')], [false, true]);
shop('feature', 'on', 'recall', '--place=footer');
sql("UPDATE fc_recall_customer SET date_mailed = NULL WHERE email = 'gone@example.com'");
adminRequest('catalog/recall.save' . $session, ['recall_id' => $recall_id, 'product' => [$variant]] + $recall);
check('another product instead: who was not told yet is off the list, the others stay as proof', [(int)value("SELECT COUNT(*) FROM fc_recall_customer WHERE date_mailed IS NULL"), (int)value('SELECT COUNT(*) FROM fc_recall_customer')], [0, $buyers_of_it - 1]);
sql("DELETE FROM fc_order WHERE email IN ('gone@example.com', 'refused@example.com')");
adminRequest('catalog/recall.delete' . $session, ['selected' => [$recall_id]]);
check('deleted: the product is for sale again', [value('SELECT recall_id FROM fc_product WHERE product_id = ' . PRODUCT), str_contains(page(), 'data-fc-recall-notice')], ['0', false]);

echo "\nCookies by kind\n";
array_map('unlink', glob('/var/www/html/system/storage/cache/*limit*') ?: []);
setting('custom_code_status', '1');
setting('custom_code_head', htmlspecialchars('<script>window.head_code=1</script>'));
setting('custom_code_head_consent', '2');
setting('custom_code_body', htmlspecialchars('<script>window.body_code=1</script>'));
setting('custom_code_body_consent', '3');
$state = static function (string $jar) use ($home): array {
	$page = visit($home, $jar)[1];
	$aside = preg_replace('~<template\b.*?</template>~s', '', $page);

	return [str_contains($page, 'head_code'), str_contains($aside, 'head_code'), str_contains($page, 'body_code'), str_contains($aside, 'body_code')];
};
check('before an answer the code waits', $state(''), [true, false, true, false]);
check('after a yes to statistics only that runs', $state('policy=0; policy_choice=statistics'), [true, true, false, false]);
check('after a yes to advertising only that', $state('policy=0; policy_choice=marketing'), [false, false, true, true]);
check('after a no nothing', $state('policy=0'), [false, false, false, false]);
check('after a yes to all both', $state('policy=1'), [true, true, true, true]);
check('the notice lets people choose', str_contains(visit($home)[1], 'data-fc-kind="statistics"'), true);
sql('DELETE FROM fc_cookie_consent');
[$set, $answer] = cookies('common/cookie.confirm&language=en-gb&statistics=1&marketing=0', '');
check('a choice is kept and written down', [$set['policy'] ?? null, $set['policy_choice'] ?? null, $answer['kinds'] ?? null, sql('SELECT statistics, marketing, LENGTH(reference) AS size FROM fc_cookie_consent')], ['0', 'statistics', ['statistics' => true, 'marketing' => false], [['statistics' => '1', 'marketing' => '0', 'size' => '16']]]);
$jar = 'policy=0; policy_choice=statistics; policy_id=' . ($set['policy_id'] ?? '');
check('the visitor finds the number of it', str_contains(visit('common/cookie.settings&language=en-gb', $jar)[1], (string)($set['policy_id'] ?? '-')), true);
[$set, $answer] = cookies('common/cookie.confirm&language=en-gb&statistics=0&marketing=1', $jar . '; _ga=1; _fbp=2');
check('changed: the page loads again and only what is refused goes', [$set['policy_choice'] ?? null, $answer['reload'] ?? null, $set['_ga'] ?? null, isset($set['_fbp'])], ['marketing', true, 'deleted', false]);
[$set] = cookies('common/cookie.confirm&language=en-gb&agree=0', $jar);
check('a no takes the number away, and is written down without one', [$set['policy_id'] ?? null, value('SELECT reference FROM fc_cookie_consent ORDER BY cookie_consent_id DESC LIMIT 1')], ['deleted', '']);
check('Customers > Cookie answers shows them', substr_count(adminRequest('customer/cookie' . $session), 'customer/cookie.text'), 3);
check('with the words that the visitor chose from', str_contains(value('SELECT lt.text FROM fc_cookie_consent c JOIN fc_legal_text lt USING (legal_text_id) LIMIT 1'), 'Statistics'), true);
sql('UPDATE fc_cookie_consent SET date_added = DATE_SUB(NOW(), INTERVAL 30 MONTH) ORDER BY cookie_consent_id LIMIT 1');
sql("INSERT INTO fc_cookie_consent (reference, store_id, language_id, statistics, marketing, legal_text_id, date_added) SELECT 'cccccccccccccccc', " . $store_id . ", 1, 1, 0, legal_text_id, DATE_SUB(NOW(), INTERVAL 30 MONTH) FROM fc_cookie_consent LIMIT 1");
sql("INSERT INTO fc_setting SET store_id = " . $store_id . ", code = 'legal', `key` = 'legal_cookie_months', value = '36', serialized = 0");
sql("UPDATE fc_cron SET status = 1, date_modified = '2000-01-01' WHERE code = 'legal'");
exec('cd /var/www/html && php cron.php --task=legal 2>&1');
check('old answers are deleted, each store by its own time', [(int)value('SELECT COUNT(*) FROM fc_cookie_consent WHERE store_id = 0'), (int)value('SELECT COUNT(*) FROM fc_cookie_consent WHERE store_id = ' . $store_id)], [2, 1]);
shop('feature', 'off', 'cookie_choice');
check('switched off: only yes and no', [str_contains(visit($home)[1], 'data-fc-kind'), str_contains(visit($home)[1], 'id="cookie"')], [false, true]);
[$set] = cookies('common/cookie.confirm&language=en-gb&statistics=1&marketing=1', '');
check('and a choice that is sent anyway counts as a no', $set['policy'] ?? null, '0');
shop('feature', 'on', 'cookie_choice');
shop('feature', 'off', 'cookie_record');
sql('DELETE FROM fc_cookie_consent');
cookies('common/cookie.confirm&language=en-gb&agree=1', '');
check('without the record nothing is written down', (int)value('SELECT COUNT(*) FROM fc_cookie_consent'), 0);
shop('feature', 'on', 'cookie_record');
setting('custom_code_status', '0');

sql("DELETE FROM fc_marketing WHERE code = 'visit-1'");
sql("INSERT INTO fc_marketing SET name = 'Visit', description = '', code = 'visit-1', clicks = 0, date_added = NOW()");
$marketing_id = (int)$db->insert_id;
$reports = static fn (): int => (int)value('SELECT COUNT(*) FROM fc_marketing_report WHERE marketing_id = ' . $marketing_id);
$guest = new Buyer([], 1);
visit($home . '&tracking=visit-1', $guest->jar);
$waiting = $reports();
visit($home, $guest->jar . '; policy=1');
check('a campaign link writes down no address before a yes, and one after it', [$waiting, $reports()], [0, 1]);

echo "\nNewsletters\n";
sql("DELETE FROM fc_customer WHERE email LIKE 'news-%'");

foreach (['news-a', 'news-b'] as $name) {
	sql("INSERT INTO fc_customer SET customer_group_id = 1, store_id = 0, language_id = 1, firstname = 'N', lastname = 'N', email = '" . $name . "@example.com', telephone = '1', password = '', custom_field = '[]', newsletter = 1, ip = '', status = 1, safe = 0, date_added = NOW()");
}

sql("UPDATE fc_customer SET newsletter = 0 WHERE email NOT LIKE 'news-%'");
file_put_contents($inbox, '');
$send = static fn (array $data = []): array => json_decode(adminRequest('marketing/contact.send' . $session, $data + ['store_id' => 0, 'to' => 'newsletter', 'subject' => 'News', 'message' => '<p>Sale</p>']), true) ?? [];
$send();
$mail = mails(2);
preg_match('~List-Unsubscribe: <http://127\.0\.0\.1/index\.php\?route=([^>]+news-a[^>]+)>~', implode("\n", $mail), $link);
check('a newsletter has a link to stop it, in the text and for the mail program', [count($mail), isset($link[1]), str_contains(html_entity_decode(implode("\n", $mail)), 'Stop them here')], [2, true, true]);
$newsletter = static fn (): string => value("SELECT newsletter FROM fc_customer WHERE email = 'news-a@example.com'");
$asks = visit($link[1] ?? '');
check('the link only asks', [str_contains(words($asks[1]), 'news-a@example.com'), $newsletter()], [true, '1']);
check('a changed address is refused', str_contains(words(visit(str_replace('news-a', 'news-b', $link[1] ?? ''), '', [])[1]), 'This link does not work'), true);
visit($link[1] ?? '', '', ['List-Unsubscribe' => 'One-Click']);
check('one click stops it', [$newsletter(), (int)value('SELECT COUNT(*) FROM fc_email_stop')], ['0', 1]);
file_put_contents($inbox, '');
$send(['to' => 'customer_all']);
check('who stopped gets no advertising, whatever the list', str_contains(implode("\n", mails(1)), 'news-a@example.com'), false);
file_put_contents($inbox, '');
shop('feature', 'off', 'unsubscribe');
$send(['to' => 'customer_all']);
check('also when the link is switched off since', str_contains(implode("\n", mails(1)), 'news-a@example.com'), false);
shop('feature', 'on', 'unsubscribe');
file_put_contents($inbox, '');
$send(['to' => 'customer', 'customer' => [value("SELECT customer_id FROM fc_customer WHERE email = 'news-a@example.com'")], 'service' => 1]);
check('but gets a message that is not advertising', [str_contains(implode("\n", mails(1)), 'news-a@example.com'), str_contains(implode("\n", mails(1)), 'List-Unsubscribe')], [true, false]);
shop('customer', 'update', value("SELECT customer_id FROM fc_customer WHERE email = 'news-a@example.com'"), '--newsletter=1');
check('asked for again, it comes again', [$newsletter(), (int)value('SELECT COUNT(*) FROM fc_email_stop')], ['1', 0]);

echo "\nPersonal data\n";
file_put_contents($inbox, '');
sql("UPDATE fc_order SET email = 'news-a@example.com', order_status_id = 1 WHERE order_id = " . $buyer->order_id);
sql("INSERT INTO fc_gdpr (store_id, language_id, code, email, action, status, date_added) VALUES (0, 1, 'eeee', 'news-a@example.com', 'export', 1, NOW())");
$gdpr = (int)$db->insert_id;
$file = json_decode(adminRequest('customer/gdpr.download&gdpr_id=' . $gdpr . $session), true);
check('the file has the account, the orders and their products', [$file['data']['account'][0]['firstname'] ?? null, isset($file['data']['orders'][0]['products'][0]['name']), isset($file['data']['account'][0]['password'])], ['N', true, false]);
sql("INSERT INTO fc_gdpr (store_id, language_id, code, email, action, status, date_added) VALUES (0, 1, 'ffff', '" . $bought->email . "', 'export', 1, NOW())");
$guest_file = json_decode(adminRequest('customer/gdpr.download&gdpr_id=' . $db->insert_id . $session), true);
check('somebody without an account gets the orders, and nothing of other visitors', [isset($guest_file['data']['orders'][0]), array_intersect(array_keys($guest_file['data'] ?? []), ['cart', 'searches', 'activity', 'logins', 'reviews', 'account'])], [true, []]);
sql("UPDATE fc_order SET email = 'xnews-a@example.com', payment_country_id = 84, payment_address_1 = 'Of somebody else' WHERE order_id = " . $late->order_id);
sql("UPDATE fc_order SET order_status_id = 1 WHERE order_id = " . $late->order_id);
setting('config_mail_engine', '');
$answer = json_decode(adminRequest('customer/gdpr.approve&gdpr_id=' . $gdpr . $session), true);
check('without an email the request stays open', [isset($answer['error']), value('SELECT status FROM fc_gdpr WHERE gdpr_id = ' . $gdpr)], [true, '1']);
setting('config_mail_engine', 'smtp');
adminRequest('customer/gdpr.approve&gdpr_id=' . $gdpr . $session);
check('the address of another customer is not in it', str_contains(html_entity_decode(implode("\n", mails())), 'Of somebody else'), false);
sql("DELETE FROM fc_order WHERE order_id = " . $late->order_id);
check('it goes with the email, and is not left on the disk', [str_contains(implode("\n", mails()), 'personal-data.json'), glob('/var/www/html/system/storage/cache/export-*')], [true, []]);

echo "\nReviews\n";
$customer = (int)value("SELECT customer_id FROM fc_customer WHERE email = 'news-a@example.com'");
sql('UPDATE fc_order SET customer_id = ' . $customer . ', order_status_id = 1 WHERE order_id = ' . $buyer->order_id);
sql('DELETE FROM fc_review WHERE product_id = ' . PRODUCT);
sql("INSERT INTO fc_review (product_id, customer_id, author, text, rating, status, date_added, date_modified) VALUES (" . PRODUCT . ", " . $customer . ", 'Buyer', 'Good', 5, 1, NOW(), NOW()), (" . PRODUCT . ", 0, 'Guest', 'Bad', 1, 1, NOW(), NOW())");
$shown = page();
check('the page says how reviews are checked, and which are from buyers', [substr_count($shown, 'data-fc-review-check'), substr_count($shown, 'class="review-bought"')], [1, 1]);
sql('UPDATE fc_order SET order_status_id = ' . $failed_status . ' WHERE order_id = ' . $buyer->order_id);
check('an order that failed is no purchase', substr_count(page(), 'class="review-bought"'), 0);
sql('UPDATE fc_order SET order_status_id = 1 WHERE order_id = ' . $buyer->order_id);
lists('legal', 'legal_review_text', [1 => 'We call everybody.']);
check('in the words of the shop, when it has some', str_contains(page(), 'We call everybody.'), true);
lists('legal', 'legal_review_text', []);
shop('feature', 'off', 'review_check', '--place=badge');
check('the mark can be off by itself', [substr_count(page(), 'data-fc-review-check'), substr_count(page(), 'class="review-bought"')], [1, 0]);
shop('feature', 'on', 'review_check', '--place=badge');

echo "\nPrices of variants\n";
// checkout.php makes the option a list of checkboxes
sql("UPDATE fc_option SET type = 'select' WHERE type = 'checkbox'");
$row = sql("SELECT pov.product_id, pov.product_option_id, pov.product_option_value_id FROM fc_product_option_value pov JOIN fc_product_option po USING (product_option_id) JOIN fc_option o ON (o.option_id = po.option_id) WHERE pov.product_id <> " . PRODUCT . " AND pov.product_id <> " . ($option['product_id'] ?? 0) . " AND o.type IN ('select', 'radio') LIMIT 1")[0];
sql("UPDATE fc_product_option_value SET price = 5, price_prefix = '+', quantity = 50 WHERE product_option_value_id = " . $row['product_option_value_id']);
$fixed = json_encode([$row['product_option_id'] => $row['product_option_value_id']]);
$switch = json_encode(['variant' => [$row['product_option_id'] => 1]]);
sql("UPDATE fc_product SET master_id = " . $row['product_id'] . ", variant = '" . $fixed . "', override = '" . $switch . "' WHERE product_id = " . PRODUCT);
sql('DELETE FROM fc_product_discount WHERE product_id = ' . PRODUCT);
$charged = static function (): float {
	$buyer = (new Buyer([], 1))->checkout('cod.cod');

	return (float)value('SELECT price FROM fc_order_product WHERE order_id = ' . $buyer->order_id);
};
$group = (int)value('SELECT customer_group_id FROM fc_customer_group LIMIT 1');

foreach (['no sale' => [], 'a price instead' => ['F', 80], 'a percentage' => ['P', 20], 'an amount off' => ['S', 30]] as $what => $sale) {
	past();
	sql('UPDATE fc_product SET price = 100 WHERE product_id = ' . PRODUCT);
	sql('DELETE FROM fc_product_discount WHERE product_id = ' . PRODUCT);

	if ($sale) {
		sql("INSERT INTO fc_product_discount (product_id, customer_group_id, quantity, priority, price, type, special, date_start, date_end) SELECT " . PRODUCT . ", customer_group_id, 1, 1, " . $sale[1] . ", '" . $sale[0] . "', 1, '0000-00-00', '0000-00-00' FROM fc_customer_group");
	}

	$shown = prices();
	check('a variant for 5 more, with ' . $what . ': shown as it is charged', $shown[0], $charged());
	check('... and the price to cross out has it too', $shown[1], $sale ? 105.0 : null);

	$found = static fn (float $from, float $to): bool => (bool)preg_match('/name="product_id" value="' . PRODUCT . '"/', visit($category . '&price=' . $from . '-' . $to)[1]);
	check('... and a list finds it by that price', [$found(floor($shown[0]) - 1, floor($shown[0]) + 1), $found(1, floor($shown[0]) - 2)], [true, false]);
}

sql("UPDATE fc_product SET master_id = 0, variant = '', override = '', price = 100 WHERE product_id = " . PRODUCT);
sql('DELETE FROM fc_product_discount WHERE product_id = ' . PRODUCT);
past();

echo "\nSubscriptions\n";
$plan = (int)value('SELECT subscription_plan_id FROM fc_subscription_plan WHERE status = 1 LIMIT 1');
sql('DELETE FROM fc_product_subscription WHERE product_id = ' . PRODUCT);
sql('INSERT INTO fc_product_subscription (product_id, subscription_plan_id, customer_group_id, trial_price, price) SELECT ' . PRODUCT . ', ' . $plan . ', customer_group_id, 2, 2 FROM fc_customer_group');
shop('cache', 'flush');
$subscriber = new Buyer([], 1);
$subscribed = $subscriber->post('checkout/cart.add', ['product_id' => PRODUCT, 'quantity' => 1, 'subscription_plan_id' => $plan]);
shop('feature', 'off', 'subscription');
$answer = $subscriber->post('checkout/cart.add', ['product_id' => PRODUCT, 'quantity' => 1]);
check('switched off: a product with a plan is not sold for its own price', [isset($subscribed['success']), isset($answer['error']), str_contains(page(), 'id="button-cart"'), str_contains(visit('checkout/cart&language=en-gb', $subscriber->jar)[1], 'product_id=' . PRODUCT . '"')], [true, true, false, false]);
$customer = (int)value("SELECT customer_id FROM fc_customer WHERE email = '" . $member->email . "'");
check('... and the page of subscriptions is gone', [$reach('account/subscription', $member->jar)[1], str_contains(adminRequest('sale/subscription' . $session), 'setting/feature')], [404, true]);
sql("INSERT INTO fc_subscription SET customer_id = " . $customer . ", order_id = " . $member->order_id . ", store_id = 0, subscription_status_id = 2, price = 2, frequency = 'month', cycle = 1, currency = 'EUR', payment_method = '[]', shipping_method = '[]', date_next = NOW(), date_added = NOW(), date_modified = NOW()");
$running = (int)$db->insert_id;
check('... but one that runs can be stopped, by the customer and in the admin', [$reach('account/subscription', $member->jar)[1], str_contains(adminRequest('sale/subscription' . $session), 'subscription_id=' . $running)], [200, true]);
sql('DELETE FROM fc_subscription WHERE subscription_id = ' . $running);
shop('feature', 'on', 'subscription');
sql('DELETE FROM fc_product_subscription WHERE product_id = ' . PRODUCT);
shop('cache', 'flush');

echo "\nEU law page\n";
$answer = json_decode(adminRequest('setting/legal.save&store_id=0' . $session, ['legal_company_name' => 'A & B', 'legal_cookie_months' => 12, 'legal_review_text' => [1 => ' Hello '], 'legal_accessibility_id' => 0]), true);
check('its settings are saved', [isset($answer['success']), value("SELECT value FROM fc_setting WHERE `key` = 'legal_company_name' AND store_id = 0"), value("SELECT value FROM fc_setting WHERE `key` = 'legal_review_text' AND store_id = 0")], [true, 'A &amp; B', '{"1":"Hello"}']);
$answer = json_decode(adminRequest('setting/legal.save&store_id=0' . $session, ['legal_cookie_months' => 0]), true);
check('zero months are refused', array_keys($answer['error'] ?? []), ['legal_cookie_months', 'warning']);
$answer = json_decode(adminRequest('setting/legal.statement&store_id=0' . $session, []), true);
$page_id = (int)value('SELECT MAX(information_id) FROM fc_information');
check('it writes the page about accessibility, which stays off until it is read', [isset($answer['redirect']), value('SELECT status FROM fc_information WHERE information_id = ' . $page_id), str_contains(value('SELECT description FROM fc_information_description WHERE information_id = ' . $page_id . ' AND language_id = 1'), 'EN 301 549')], [true, '0', true]);
sql('UPDATE fc_information SET status = 1 WHERE information_id = ' . $page_id);
setting('legal_accessibility_id', (string)$page_id);
shop('cache', 'flush');
check('then every page has a link to it', str_contains(visit($home)[1], 'data-fc-accessibility'), true);
setting('legal_accessibility_id', '0');
setting('legal_company_name', '');
shop('feature', 'off', 'recall');
$health = words(adminRequest('tool/shop_health' . $session));
check('Shop health says what waits for a detail and what is off', [(bool)preg_match('/until you fill in its details: [^.]*Company details/', $health), (bool)preg_match('/Switched off: [^.]*Product recalls/', $health)], [true, true]);
shop('feature', 'on', 'recall');

echo "\nFor everybody\n";
$page = visit($home)[1];
check('a way past the menu, and messages that are read out', [str_contains($page, 'class="skip-link"'), (bool)preg_match('/id="alert" aria-live="polite"/', $page)], [true, true]);
$nameless = [];

// Fields without a name, and buttons and links with only an icon
foreach (['account/login', 'account/register', 'account/returns.add', 'account/withdrawal', 'information/contact', 'product/search&search=a', 'checkout/cart', 'checkout/checkout', 'product/product&product_id=' . PRODUCT] as $route) {
	$html = (string)preg_replace('~<script\b.*?</script>~s', '', visit($route . '&language=en-gb', $visitor->jar)[1]);
	preg_match_all('/<label\b[^>]*\bfor="([^"]+)"/', $html, $labels);
	preg_match_all('/<(?:input|select|textarea)\b[^>]*>/', $html, $fields);

	foreach ($fields[0] as $field) {
		if (preg_match('/type="(?:hidden|submit|button)"|aria-label/', $field) || (preg_match('/\bid="([^"]+)"/', $field, $id) && in_array($id[1], $labels[1], true)) || preg_match('~<label\b[^>]*>(?:(?!</label>).)*' . preg_quote($field, '~') . '~s', $html)) {
			continue;
		}

		$nameless[] = $route . ': ' . $field;
	}

	preg_match_all('~<(button|a)\b([^>]*)>\s*(?:<(?:i|span)\b[^>]*></(?:i|span)>\s*)+</\1>~', $html, $buttons, PREG_SET_ORDER);

	foreach ($buttons as $button) {
		if (!preg_match('/\b(?:aria-label|title)="[^"]+"/', $button[2])) {
			$nameless[] = $route . ': ' . $button[0];
		}
	}
}

check('every field and button has a name', $nameless, []);

echo "\nThe upgrade\n";
require_once DIR_SYSTEM . 'library/legal.php';
$features_upgrade = require DIR_SYSTEM . 'upgrade/3.2.0.php';
$rights = static fn (): int => array_sum(array_map(static fn (string $route): int => substr_count(value('SELECT permission FROM fc_user_group WHERE user_group_id = 1'), $route), ['setting\\/feature', 'setting\\/legal', 'catalog\\/recall', 'customer\\/cookie']));
$features_upgrade($registry);
check('on a new shop it changes nothing', [$rights(), (int)value("SELECT COUNT(*) FROM fc_cron WHERE code IN ('recall', 'legal')")], [8, 2]);
$permission = json_decode(value('SELECT permission FROM fc_user_group WHERE user_group_id = 1'), true);

foreach (['access', 'modify'] as $type) {
	$permission[$type] = array_values(array_diff($permission[$type], ['setting/feature', 'setting/legal', 'catalog/recall', 'customer/cookie']));
}

sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string(json_encode($permission)) . "' WHERE user_group_id = 1");
$features_upgrade($registry);
check('a right that was taken away does not come back', $rights(), 0);
sql("DELETE FROM fc_setting WHERE code = 'legal'");
sql("DELETE FROM fc_cron WHERE code IN ('recall', 'legal')");
$features_upgrade($registry);
$features_upgrade($registry);
check('an older shop gets the rights, the tasks and the settings once', [$rights(), (int)value("SELECT COUNT(*) FROM fc_cron WHERE code IN ('recall', 'legal')"), (int)value("SELECT COUNT(*) FROM fc_setting WHERE code = 'legal'")], [8, 2, 13]);

// As it was
sql('DELETE FROM fc_store WHERE store_id = ' . $store_id);
sql('DELETE FROM fc_setting WHERE store_id = ' . $store_id);
sql('DELETE FROM fc_product_to_store WHERE store_id = ' . $store_id);
setting('config_cookie_id', '0');
setting('config_gdpr_id', '0');
setting('config_mail_engine', '');

if ($off_before) {
	shop('feature', 'off', ...$off_before);
}

sleep(1);
exec('kill ' . (int)($feature_server[0] ?? 0));

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)/', $line));
check('no PHP warnings in the log', array_slice(array_values(array_unique($errors)), 0, 5), []);
