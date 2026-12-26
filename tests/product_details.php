<?php
// Prices per unit, product safety, the EU guarantee notice and label, and requests for personal data. Runs after builder.php.

/** A page of the product */
function page(int $product_id = PRODUCT, string $language = 'en-gb', string $jar = ''): string {
	shop('cache', 'flush');

	return (string)curl_exec(request('product/product&language=' . $language . '&product_id=' . $product_id, null, $jar));
}

/** The price per unit that a page shows next to the price */
function unit(string $page): string {
	return preg_match('/<li class="price-unit-main"><span[^>]*>([^<]*)</', $page, $match) ? html_entity_decode($match[1]) : '';
}

/** Changes a product the way the REST API and php fc do */
function change(int $product_id, array $data): string {
	$file = tempnam(sys_get_temp_dir(), 'json');
	file_put_contents($file, json_encode($data));
	$answer = shop('product', 'update', (string)$product_id, '--json=' . $file);
	unlink($file);

	return $answer;
}

echo "\nPrice per unit\n";
stock(1000);
sale(5);
sql('UPDATE fc_product SET status = 1, tax_class_id = 0, minimum = 1 WHERE product_id = ' . PRODUCT);
check('nothing without contents', [unit(page()), str_contains(page(), 'Contents:')], ['', false]);

$cases = [[250, 'g', '20.00€ / kg'], [0.75, 'kg', '6.67€ / kg'], [330, 'ml', '15.15€ / l'], [70, 'cl', '7.14€ / l'], [150, 'cm', '3.33€ / m'], [2.5, 'm2', '2.00€ / m²'], [6, 'piece', '0.83€ / piece'], [40, 'wash', '0.13€ / wash'], [1000, 'piece', '0.005€ / piece'], [1, 'kg', ''], [1, 'piece', '']];
$got = [];

foreach ($cases as [$contents, $unit, $want]) {
	change(PRODUCT, ['contents' => $contents, 'contents_unit' => $unit]);
	$got[] = preg_replace('/(\.\d*?[1-9])0+€/', '$1€', unit(page()));
}

check('kilo, litre, metre, area, piece and wash', $got, array_map(static fn (array $case): string => preg_replace('/(\.\d*?[1-9])0+€/', '$1€', $case[2]), $cases));
check('a unit that does not exist is refused', [str_contains(change(PRODUCT, ['contents' => 5, 'contents_unit' => 'stone']), 'contents_unit'), value('SELECT contents_unit FROM fc_product WHERE product_id = ' . PRODUCT)], [true, 'piece']);

sql("UPDATE fc_product SET contents = 0, contents_unit = '' WHERE product_id = " . PRODUCT);
check('an amount alone is refused, also from the command line', [str_contains(change(PRODUCT, ['contents' => 5]), 'contents_unit'), str_contains(shop('product', 'update', (string)PRODUCT, '--contents=5'), 'contents_unit')], [true, true]);
shop('product', 'update', (string)PRODUCT, '--contents=5', '--contents-unit=kg');
check('fields of the command line can have a dash', value('SELECT CONCAT(contents, contents_unit) FROM fc_product WHERE product_id = ' . PRODUCT), '5.0000kg');
change(PRODUCT, ['contents' => 250, 'contents_unit' => 'g']);
check('once on the page', substr_count(page(), 'data-fc-unit-price'), 1);
sale(5, 4);
setting('config_customer_price', '1');
$guest = new Buyer([], 1);
curl_exec(request('product/compare.add&language=en-gb', ['product_id' => PRODUCT], $guest->jar));
check('who may not see prices sees no sale price in the comparison', [str_contains($compare = (string)curl_exec(request('product/compare&language=en-gb', null, $guest->jar)), 'price-new'), str_contains($compare, value('SELECT model FROM fc_product WHERE product_id = ' . PRODUCT))], [false, true]);
setting('config_customer_price', '0');
check('in a sale it is the price of now', unit(page()), '16.00€ / kg');
check('lists show it too', str_contains((string)curl_exec(request('product/search&language=en-gb&search=' . urlencode(value('SELECT name FROM fc_product_description WHERE product_id = ' . PRODUCT . ' AND language_id = 1')))), '16.00€ / kg'), true);
preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', page(), $match);
check('search engines get it for each kilo', [str_contains($match[1] ?? '', '"referenceQuantity"'), str_contains($match[1] ?? '', '"KGM"')], [true, true]);
sale(5);
sql("INSERT INTO fc_product_discount (product_id, customer_group_id, quantity, priority, price, type, special, date_start, date_end) SELECT " . PRODUCT . ", customer_group_id, 10, 1, 3, 'F', 0, '0000-00-00', '0000-00-00' FROM fc_customer_group");
check('the price for ten has its own', str_contains(page(), '12.00€ / kg'), true);
$ask = static fn (array $post): string => json_decode((string)curl_exec(request('product/product.unit&language=en-gb', $post)), true)['text'] ?? 'no answer';
check('it follows the quantity', [$ask(['product_id' => PRODUCT, 'quantity' => 1]), $ask(['product_id' => PRODUCT, 'quantity' => 10])], ['20.00€ / kg', '12.00€ / kg']);
check('wrong questions get no price', [$ask([]), $ask(['product_id' => 999999]), $ask(['product_id' => PRODUCT, 'quantity' => -5]), $ask(['product_id' => ['a'], 'quantity' => ['b'], 'option' => 'c']), $ask(['product_id' => PRODUCT, 'option' => ['x' => ['y' => ['z']]]])], ['', '', '20.00€ / kg', '', '20.00€ / kg']);

sql('UPDATE fc_product SET minimum = 10 WHERE product_id = ' . PRODUCT);
check('who has to buy ten sees the price for ten', unit(page()), '12.00€ / kg');
sql('UPDATE fc_product SET minimum = 1 WHERE product_id = ' . PRODUCT);
$buyer = new Buyer([], 9);
check('nine in the cart and one more are ten', json_decode((string)curl_exec(request('product/product.unit&language=en-gb', ['product_id' => PRODUCT, 'quantity' => 1], $buyer->jar)), true)['text'] ?? '', '12.00€ / kg');
$plan = (int)value('SELECT subscription_plan_id FROM fc_subscription_plan WHERE status = 1 LIMIT 1');
sql('INSERT INTO fc_product_subscription (product_id, subscription_plan_id, customer_group_id, trial_price, price) SELECT ' . PRODUCT . ', ' . $plan . ', customer_group_id, 2, 2 FROM fc_customer_group');
check('a subscription has the price of its plan', [$plan > 0, $ask(['product_id' => PRODUCT, 'quantity' => 1, 'subscription_plan_id' => $plan])], [true, '8.00€ / kg']);
sql('DELETE FROM fc_product_subscription WHERE product_id = ' . PRODUCT);
$buyer = new Buyer([], 12);
check('the cart has the price that is paid', str_contains((string)curl_exec(request('checkout/cart&language=en-gb', null, $buyer->jar)), '12.00€ / kg'), true);
sql('DELETE FROM fc_product_discount WHERE product_id = ' . PRODUCT);

setting('config_customer_price', '1');
check('who may not see prices does not see this one', [str_contains(page(), '/ kg'), $ask(['product_id' => PRODUCT])], [false, '']);
setting('config_customer_price', '0');
setting('config_unit_price_large', '0');
check('small where the shop wants it small', str_contains(page(), 'price-unit-large'), false);
setting('config_unit_price_large', '1');

// A theme from before 3.1 with templates of its own
sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'product/product', '{{ header }}<main>{{ content_top }}<h1>{{ heading_title }}</h1><b>{{ price }}</b>{{ content_bottom }}</main>{{ footer }}', 1, NOW())");
sql("INSERT INTO fc_product_safety SET product_id = " . PRODUCT . ", batch = 'OLD-THEME'");
$page = page();
check('an older theme shows it with the price, and the safety details below', [(bool)preg_match('/<b>5\.00€\s*<span class="price-unit[^>]*>20\.00€ \/ kg<\/span><\/b>/', $page), substr_count($page, 'OLD-THEME'), substr_count($page, 'id="product-safety"')], [true, 1, 1]);
sql("DELETE FROM fc_theme WHERE route = 'product/product'");
sql('DELETE FROM fc_product_safety');

if ($option) {
	$sized = (int)$option['product_id'];
	$small = (int)$option['product_option_value_id'];
	sql('UPDATE fc_product SET price = 10, quantity = 50, status = 1, tax_class_id = 0 WHERE product_id = ' . $sized);
	sql('DELETE FROM fc_product_discount WHERE product_id = ' . $sized);
	sql("UPDATE fc_product_option_value SET quantity = 50, price = 2, price_prefix = '+', contents = 500, contents_unit = 'g' WHERE product_option_value_id = " . $small);
	change($sized, ['contents' => 2, 'contents_unit' => 'kg']);
	check('a size has contents of its own', [$ask(['product_id' => $sized]), $ask(['product_id' => $sized, 'option' => [$option['product_option_id'] => [$small]]])], ['5.00€ / kg', '24.00€ / kg']);

	$form = ['product_id' => 0, 'master_id' => $sized, 'model' => 'SIZED', 'quantity' => 5, 'variant' => [$option['product_option_id'] => [$small]], 'override' => ['variant' => [$option['product_option_id'] => 1]], 'product_seo_url' => [0 => [1 => 'sized-test']], 'product_description' => []];

	foreach (sql('SELECT * FROM fc_product_description WHERE product_id = ' . $sized) as $row) {
		$form['product_description'][$row['language_id']] = array_diff_key($row, ['product_id' => 0, 'language_id' => 0]);
	}

	$variant = (int)(json_decode(adminRequest('catalog/product.save' . $session, $form), true)['product_id'] ?? 0);
	$contents = static fn (int $product_id): string => (float)value('SELECT contents FROM fc_product WHERE product_id = ' . $product_id) . ' ' . value('SELECT contents_unit FROM fc_product WHERE product_id = ' . $product_id);
	check('a variant with a fixed size has its contents', $contents($variant), '500 g');
	sql('UPDATE fc_product SET price = 10, status = 1, quantity = 5 WHERE product_id = ' . $variant);
	check('and what the size costs more is in the price of its kilo', [unit(page($variant)), $ask(['product_id' => $variant])], ['24.00€ / kg', '24.00€ / kg']);
	change($variant, ['contents' => 800, 'contents_unit' => 'g']);
	check('contents of its own go before those of the size', $ask(['product_id' => $variant]), '15.00€ / kg');
	check('a variant has no safety details of its own', str_contains(change($variant, ['safety' => ['batch' => 'V']]), 'main product'), true);
	adminRequest('catalog/product.save' . $session, ['product_id' => $variant, 'override' => []] + $form);
	check('a size that it is not fixed to does not count', $contents($variant), '2 kg');
	adminRequest('catalog/product.save' . $session, ['product_id' => $variant] + $form);
	sql('UPDATE fc_product_option_value SET contents = 0, contents_unit = \'\' WHERE product_option_value_id = ' . $small);
	change($sized, ['contents' => 3]);
	check('without them it follows the main product', $contents($variant), '3 kg');
	change($variant, ['contents' => 800, 'contents_unit' => 'g']);
	change($sized, ['contents' => 4]);
	check('and keeps what was written for it', [$contents($variant), $contents($sized)], ['800 g', '4 kg']);

	// What the REST API, php fc and the switch in the list change
	$have = static fn (string $field, int $product_id): string => value('SELECT ' . $field . ' FROM fc_product WHERE product_id = ' . $product_id);
	$name = static fn (int $product_id): string => value('SELECT name FROM fc_product_description WHERE language_id = 1 AND product_id = ' . $product_id);
	$in = static fn (int $product_id): array => array_column(sql('SELECT category_id FROM fc_product_to_category WHERE product_id = ' . $product_id . ' ORDER BY category_id'), 'category_id');
	$switch = static fn (int $product_id, int $status): string => adminRequest('catalog/product.status' . $session, ['product_id' => $product_id, 'status' => $status]);
	[$first, $second] = array_column(sql('SELECT category_id FROM fc_category ORDER BY category_id LIMIT 2'), 'category_id');
	$was = [$name($sized), $in($sized), $have('manufacturer_id', $sized), $have('model', $sized), $have('image', $sized)];
	change($sized, ['price' => 11, 'weight' => 2.5, 'image' => 'catalog/new.jpg', 'images' => ['catalog/a.jpg', 'catalog/b.jpg'], 'categories' => [(int)$second], 'descriptions' => ['en-gb' => ['name' => 'Sized & new']]]);
	check('a variant gets what changes on its main product', [(float)$have('price', $variant), (float)$have('weight', $variant), $have('image', $variant), array_column(sql('SELECT image FROM fc_product_image WHERE product_id = ' . $variant . ' ORDER BY sort_order'), 'image'), $in($variant), $name($variant)], [11.0, 2.5, 'catalog/new.jpg', ['catalog/a.jpg', 'catalog/b.jpg'], [$second], 'Sized &amp; new']);
	check('and its price history knows', (float)value('SELECT price FROM fc_product_price_history WHERE product_id = ' . $variant . ' ORDER BY product_price_history_id DESC LIMIT 1'), 11.0);
	change($sized, ['quantity' => 40, 'model' => 'MAIN', 'codes' => ['SKU' => 'MAIN-1']]);
	check('not its stock, model and codes', [$have('quantity', $variant), $have('model', $variant) === 'MAIN', value("SELECT COUNT(*) FROM fc_product_code WHERE value = 'MAIN-1'")], ['5', false, '1']);
	change($variant, ['price' => 13, 'categories' => [(int)$first, (int)$second], 'descriptions' => ['en-gb' => ['name' => 'Small']]]);
	$own = json_decode($have('override', $variant), true);
	check('what a variant is given is its own', [$own['price'] ?? 0, $own['product_category'] ?? 0, $own['product_description'][1] ?? [], isset($own['weight']), isset($own['variant'])], [1, 1, ['name' => 1], false, true]);
	change($sized, ['price' => 12, 'weight' => 3, 'categories' => [(int)$first], 'descriptions' => ['en-gb' => ['name' => 'Sized again', 'tag' => 'both']]]);
	check('and stays when the main product changes', [(float)$have('price', $variant), $in($variant), $name($variant), (float)$have('weight', $variant), value('SELECT tag FROM fc_product_description WHERE language_id = 1 AND product_id = ' . $variant)], [13.0, [$first, $second], 'Small', 3.0, 'both']);
	sql('UPDATE fc_product SET weight = 9 WHERE product_id = ' . $variant);
	change($sized, ['weight' => 3]);
	check('the same value again changes no variant', (float)$have('weight', $variant), 9.0);
	$switch($sized, 0);
	check('off in the list, its variants are off too', [$have('status', $sized), $have('status', $variant)], ['0', '0']);
	$switch($sized, 1);
	check('and on again', [$have('status', $sized), $have('status', $variant)], ['1', '1']);
	sql('UPDATE fc_product SET status = 0 WHERE product_id = ' . $variant);
	$switch($sized, 0);
	$switch($sized, 1);
	check('one that was off by itself stays off', $have('status', $variant), '0');
	$switch($variant, 1);
	change($sized, ['status' => false]);
	check('one that was switched on by itself stays on', $have('status', $variant), '1');
	change($sized, ['status' => true, 'manufacturer_id' => 0]);

	foreach (['manufacturer_id', 'manufacturer'] as $key) {
		adminRequest('catalog/product.save' . $session, ['product_id' => $variant, 'manufacturer_id' => 77, 'override' => $form['override'] + [$key => 1]] + $form);
		check('a variant can have a brand of its own (' . $key . ')', $have('manufacturer_id', $variant), '77');
	}

	change($sized, ['descriptions' => ['en-gb' => ['name' => html_entity_decode($was[0]), 'tag' => '']], 'categories' => array_map('intval', $was[1]), 'manufacturer_id' => (int)$was[2], 'model' => $was[3], 'image' => $was[4], 'images' => [], 'codes' => ['SKU' => ''], 'price' => 10]);

	$several = static fn (array $post): array => json_decode(adminRequest('catalog/product.contents' . $session, $post), true) ?? [];
	sql('UPDATE fc_product SET weight = 1.5, weight_class_id = 1 WHERE product_id = ' . PRODUCT);
	$answer = $several(['selected' => [PRODUCT, 999999, 'x'], 'weight' => 1, 'preview' => 1]);
	check('several at once: the preview changes nothing', [$answer['changed'] ?? null, $answer['products'][0]['after'] ?? null, $contents(PRODUCT)], [1, '1.5 kg', '250 g']);
	$several(['selected' => [PRODUCT], 'weight' => 1]);
	check('then it is saved', $contents(PRODUCT), '1.5 kg');
	check('a comma is a decimal point', [$several(['selected' => [PRODUCT], 'contents' => '0,75', 'contents_unit' => 'l', 'preview' => 1])['products'][0]['after'] ?? null, isset($several(['selected' => [PRODUCT], 'contents' => '1a', 'contents_unit' => 'l'])['error'])], ['0.75 l', true]);
	sql("UPDATE fc_product SET date_modified = '2020-01-01' WHERE product_id = " . PRODUCT);
	$several(['selected' => [PRODUCT], 'contents' => '2', 'contents_unit' => 'l']);
	check('who asks for what changed gets it', str_starts_with(value('SELECT date_modified FROM fc_product WHERE product_id = ' . PRODUCT), '2020'), false);
	check('an amount without a unit is refused', isset($several(['selected' => [PRODUCT], 'contents' => 5])['error']), true);
	adminRequest('catalog/product.delete' . $session, ['selected' => [$variant]]);
}

echo "\nProduct safety\n";
sql("INSERT INTO fc_safety_contact (name, address, country_id, email, url, date_modified) VALUES ('Far Toys &amp; Co', 'Road 1\nFar City', (SELECT country_id FROM fc_country WHERE iso_code_2 = 'CN'), 'far@example.com', '', NOW()), ('Near Import', 'Stadiou 1, Athens', 84, '', 'https://near.example.com', NOW())");
[$far, $near] = array_map('intval', array_column(sql('SELECT safety_contact_id FROM fc_safety_contact ORDER BY safety_contact_id DESC LIMIT 2'), 'safety_contact_id'));
[$far, $near] = [min($far, $near), max($far, $near)];
$brand = (int)value('SELECT manufacturer_id FROM fc_product WHERE product_id = ' . PRODUCT);
$missing = static fn (): bool => str_contains(adminRequest('catalog/product.list&filter_missing=safety&limit=100' . $session), 'value="' . PRODUCT . '"');

check('a product without a maker is in the list of what is missing', $missing(), true);
sql('UPDATE fc_manufacturer SET maker_id = ' . $far . ', responsible_id = 0 WHERE manufacturer_id = ' . $brand);
check('a maker outside the EU alone is not enough', $missing(), true);
sql("INSERT INTO fc_safety_contact (name, address, country_id, email, url, date_modified) VALUES ('Far Office', 'Road 2', (SELECT country_id FROM fc_country WHERE iso_code_2 = 'CN'), '', '', NOW())");
sql('UPDATE fc_manufacturer SET responsible_id = (SELECT MAX(safety_contact_id) FROM fc_safety_contact) WHERE manufacturer_id = ' . $brand);
check('and neither is somebody else outside the EU', $missing(), true);
sql('UPDATE fc_manufacturer SET responsible_id = ' . $near . ' WHERE manufacturer_id = ' . $brand);
check('with a responsible person in it, it is', $missing(), false);
$page = page();
check('the product page shows both', [str_contains($page, 'Far Toys &amp; Co'), str_contains($page, 'Near Import'), str_contains($page, 'https://near.example.com')], [true, true, true]);
check('and has the link to them next to the button', str_contains($page, '#product-safety"'), true);

change(PRODUCT, ['safety' => ['maker_id' => $near, 'warnings' => ['age_3', 'small_parts'], 'descriptions' => ['en-gb' => ['warning' => 'Hot <b>tea</b>', 'repair' => 'Parts for 5 years']]]]);
$page = page();
check('a maker of its own goes before the one of the brand, and in the EU it needs nobody else', [str_contains($page, 'Near Import'), str_contains($page, 'Far Toys')], [true, false]);
check('the warnings are there', [str_contains($page, 'Not suitable for children under 36 months.'), str_contains($page, 'Hot &lt;b&gt;tea&lt;/b&gt;'), str_contains($page, 'Parts for 5 years')], [true, true, true]);
check('a wrong warning, contact or language is refused', array_map(static fn (array $safety): bool => str_contains(change(PRODUCT, ['safety' => $safety]), 'safety.'), [['warnings' => ['boo']], ['maker_id' => 999999], ['descriptions' => ['xx' => ['warning' => 'a']]]]), [true, true, true]);
check('a change of the price leaves them alone', [change(PRODUCT, ['price' => 5]) !== '', value('SELECT warnings FROM fc_product_safety WHERE product_id = ' . PRODUCT)], [true, 'age_3,small_parts']);
check('a contact that is used cannot be deleted', [isset(json_decode(adminRequest('catalog/safety_contact.delete' . $session, ['selected' => [$near]]), true)['error']), value('SELECT COUNT(*) FROM fc_safety_contact WHERE safety_contact_id = ' . $near)], [true, '1']);

// Documents
$folder = '/var/www/html/system/storage/download/product/';
$send = static function (string $body, string $name) use ($session): array {
	$file = tempnam(sys_get_temp_dir(), 'pdf');
	file_put_contents($file, $body);
	$answer = json_decode(adminRequest('catalog/product.document' . $session, ['file' => new CURLFile($file, 'application/pdf', $name)]), true) ?? [];
	unlink($file);

	return $answer;
};
check('only PDF files', isset($send('<?php echo 1;', 'a.pdf')['error']), true);
$document = $send("%PDF-1.4\nTest", '../../Manual "one".PDF');
check('the name of the file is made safe', (bool)preg_match('/^[a-zA-Z0-9_-]+\.pdf\.[a-f0-9]{32}$/', $document['filename'] ?? ''), true);
$library = (static function () use ($registry): object {
	require_once DIR_SYSTEM . 'library/product_safety.php';
	require_once DIR_SYSTEM . 'library/product_change.php';

	return new \Fcommerce\System\Library\ProductSafety($registry);
})();
file_put_contents('/var/www/html/system/storage/download/secret.txt', 'secret');
$library->save(PRODUCT, ['document' => [['name' => 'Manual', 'filename' => $document['filename'] ?? ''], ['name' => 'Bad', 'filename' => '../../../config.php'], ['name' => 'Bad', 'filename' => '../secret.txt']]] + $library->get(PRODUCT));
$id = (int)value('SELECT product_document_id FROM fc_product_document WHERE product_id = ' . PRODUCT);
check('other files of the server cannot be attached', value('SELECT COUNT(*) FROM fc_product_document'), '1');
$library->save(PRODUCT, ['batch' => 'B-7']);
check('what is not sent stays, and a document keeps its link', [(int)value('SELECT product_document_id FROM fc_product_document WHERE product_id = ' . PRODUCT), value('SELECT CONCAT(batch, warnings) FROM fc_product_safety WHERE product_id = ' . PRODUCT)], [$id, 'B-7age_3,small_parts']);
$library->save(PRODUCT, ['document' => array_map(static fn (array $row): array => array_diff_key($row, ['product_document_id' => 0]), $library->get(PRODUCT)['document'])]);
check('also after the form is saved', (int)value('SELECT product_document_id FROM fc_product_document WHERE product_id = ' . PRODUCT), $id);
check('a visitor can open it', (string)curl_exec(request('product/safety.document&product_document_id=' . $id)), "%PDF-1.4\nTest");
sql('UPDATE fc_product SET status = 0 WHERE product_id = ' . PRODUCT);
check('but not of a product that is off', str_contains((string)curl_exec(request('product/safety.document&product_document_id=' . $id)), '%PDF'), false);
sql('UPDATE fc_product SET status = 1 WHERE product_id = ' . PRODUCT);
$copied = (int)value('SELECT MAX(product_id) FROM fc_product');
adminRequest('catalog/product.copy' . $session, ['selected' => [PRODUCT]]);
$copy = (int)value('SELECT MAX(product_id) FROM fc_product');
check('a copy has the same details', [$copy > $copied, value('SELECT warnings FROM fc_product_safety WHERE product_id = ' . $copy), value('SELECT COUNT(*) FROM fc_product_document WHERE product_id = ' . $copy)], [true, 'age_3,small_parts', '1']);
$library->save(PRODUCT, ['document' => []] + $library->get(PRODUCT));
check('the file stays while the copy needs it', is_file($folder . ($document['filename'] ?? '-')), true);
sql('INSERT INTO fc_product (master_id, model, location, variant, override, quantity, stock_status_id, image, manufacturer_id, price, points, tax_class_id, date_available, weight, weight_class_id, length, width, height, length_class_id, status, date_added, date_modified) SELECT ' . $copy . ", 'CHILD', location, '[]', '[]', quantity, stock_status_id, image, manufacturer_id, price, points, tax_class_id, date_available, weight, weight_class_id, length, width, height, length_class_id, 1, NOW(), NOW() FROM fc_product WHERE product_id = " . PRODUCT);
$child = (int)value("SELECT product_id FROM fc_product WHERE model = 'CHILD'");
adminRequest('catalog/product.delete' . $session, ['selected' => [$copy]]);
clearstatcache();
check('a variant takes them over from a main product that is deleted', [value('SELECT master_id FROM fc_product WHERE product_id = ' . $child), value('SELECT warnings FROM fc_product_safety WHERE product_id = ' . $child), value('SELECT COUNT(*) FROM fc_product_document WHERE product_id = ' . $child), is_file($folder . ($document['filename'] ?? '-'))], ['0', 'age_3,small_parts', '1', true]);
adminRequest('catalog/product.delete' . $session, ['selected' => [$child]]);
clearstatcache();
check('and the file goes with the last one', [is_file($folder . ($document['filename'] ?? '-')), value('SELECT COUNT(*) FROM fc_product_safety WHERE product_id IN (' . $copy . ', ' . $child . ')')], [false, '0']);

echo "\nGuarantee notice and label\n";
$page = page();
check('the notice is on the product page', str_contains($page, 'guarantee/notice-en.webp'), true);
check('no label without a guarantee', str_contains($page, 'data-fc-garan'), false);
change(PRODUCT, ['safety' => ['guarantee_years' => 2]]);
check('and none for two years', str_contains(page(), 'data-fc-garan'), false);
change(PRODUCT, ['safety' => ['guarantee_years' => 5, 'guarantee_brand' => 'Acme & Sons', 'guarantee_model' => 'X-1']]);
$page = page();
check('five years: the label with brand and model', [str_contains($page, 'data-fc-garan'), str_contains($page, 'Acme &amp; Sons'), str_contains($page, 'lasts for 5 years')], [true, true, true]);
$buyer = (new Buyer([], 1))->checkout('cod.cod');
$confirm = (string)curl_exec(request('checkout/confirm.confirm&language=en-gb', null, $buyer->jar));
check('both are above the order button', [strpos($confirm, 'data-fc-garan') !== false && strpos($confirm, 'data-fc-garan') < strpos($confirm, 'checkout-payment'), strpos($confirm, 'notice-en.webp') !== false && strpos($confirm, 'notice-en.webp') < strpos($confirm, 'checkout-payment')], [true, true]);
// The last step of a theme from before 3.1
sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'checkout/confirm', '<div id=\"checkout-payment\">{% if payment %}{{ payment }}{% else %}<button disabled>NO WAY TO PAY</button>{% endif %}</div>', 1, NOW())");
shop('cache', 'flush');
$old = (string)curl_exec(request('checkout/confirm.confirm&language=en-gb', null, $buyer->jar));
$early = new Buyer([], 1);
$unpaid = (string)curl_exec(request('checkout/confirm.confirm&language=en-gb', null, $early->jar));
check('an older theme has them too, and keeps its closed button without a way to pay', [str_contains($old, 'notice-en.webp'), str_contains($old, 'NO WAY'), str_contains($unpaid, 'NO WAY')], [true, false, true]);
sql("DELETE FROM fc_theme WHERE route = 'checkout/confirm'");
shop('cache', 'flush');
setting('config_guarantee_notice', '0');
check('turned off: no notice', str_contains(page(), 'notice-en.webp'), false);
setting('config_guarantee_notice', '1');

echo "\nRequests for personal data\n";
$inbox = tempnam(sys_get_temp_dir(), 'mail');
exec('php ' . escapeshellarg(__DIR__ . '/smtp.php') . ' 2527 ' . escapeshellarg($inbox) . ' > /dev/null 2>&1 & echo $!', $gdpr_server);
usleep(300000);

foreach (['engine' => 'smtp', 'smtp_hostname' => '127.0.0.1', 'smtp_username' => '', 'smtp_password' => '', 'smtp_port' => '2527', 'smtp_timeout' => '5'] as $key => $value) {
	setting('config_mail_' . $key, $value);
}

sql('DELETE FROM fc_gdpr');
sql("INSERT INTO fc_gdpr (store_id, language_id, code, email, action, status, date_added) VALUES (0, 1, 'aaaa', 'gone@example.com', 'remove', 1, DATE_SUB(NOW(), INTERVAL 29 DAY)), (0, 1, 'bbbb', 'copy@example.com', 'export', 1, NOW())");
$gdpr = (int)value("SELECT gdpr_id FROM fc_gdpr WHERE code = 'aaaa'");
adminRequest('customer/gdpr.approve&gdpr_id=' . $gdpr . $session);
check('after the approval the customer gets an email', [str_contains(mails()[0] ?? '', 'gone@example.com'), value('SELECT status FROM fc_gdpr WHERE gdpr_id = ' . $gdpr)], [true, '2']);
$list = static fn (int $status): array => [str_contains(adminRequest('customer/gdpr.list&filter_status=' . $status . $session), 'gone@example.com'), str_contains(adminRequest('customer/gdpr.list&filter_status=' . $status . $session), 'copy@example.com')];
check('the list can show only what is being done', [$list(1), $list(2)], [[false, true], [true, false]]);
sql("INSERT INTO fc_customer (customer_group_id, store_id, language_id, firstname, lastname, email, telephone, password, custom_field, newsletter, ip, status, safe, token, code, date_added) VALUES (1, 0, 1, 'Go', 'Ne', 'gone@example.com', '', '', '', 0, '', 1, 0, '', '', NOW())");
setting('config_gdpr_limit', '28');
exec('cd /var/www/html && php cron.php --task=gdpr 2>&1');
check('29 days after the request the data is gone', [value("SELECT COUNT(*) FROM fc_customer WHERE email = 'gone@example.com'"), value('SELECT status FROM fc_gdpr WHERE gdpr_id = ' . $gdpr)], ['0', '3']);
sql("INSERT INTO fc_gdpr (store_id, language_id, code, email, action, status, date_added) VALUES (0, 1, 'cccc', 'twice@example.com', 'remove', 0, DATE_SUB(NOW(), INTERVAL 2 DAY)), (0, 1, 'dddd', 'twice@example.com', 'remove', 0, NOW())");
curl_exec(request('information/gdpr.success&language=en-gb&code=cccc'));
curl_exec(request('information/gdpr.success&language=en-gb&code=dddd'));
check('who confirms two emails has one request', value("SELECT COUNT(*) FROM fc_gdpr WHERE email = 'twice@example.com' AND status = 1"), '1');
setting('config_mail_engine', '');
sleep(1);
exec('kill ' . (int)($gdpr_server[0] ?? 0));

echo "\nReviews of buyers only\n";
setting('config_review_status', '1');
setting('config_review_guest', '1');
setting('config_review_purchased', '0');
check('a guest can write one when anybody may', str_contains(page(), 'name="author"'), true);
setting('config_review_purchased', '1');
check('but not when only buyers may', str_contains(page(), 'name="author"'), false);
setting('config_review_purchased', '0');

echo "\nThe upgrade\n";
$details_upgrade = require DIR_SYSTEM . 'upgrade/3.1.0.php';
$state = static fn (): array => [(int)value("SELECT COUNT(*) FROM fc_setting WHERE `key` IN ('config_guarantee_notice', 'config_unit_price_large')"), substr_count(value('SELECT permission FROM fc_user_group WHERE user_group_id = 1'), 'safety_contact')];
$details_upgrade($registry);
check('on a new shop it changes nothing', $state(), [2, 2]);
$permission = value('SELECT permission FROM fc_user_group WHERE user_group_id = 1');
$without = json_decode($permission, true);

foreach (['access', 'modify'] as $type) {
	$without[$type] = array_values(array_diff($without[$type], ['catalog/safety_contact']));
}

sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string(json_encode($without)) . "' WHERE user_group_id = 1");
$details_upgrade($registry);
check('a right that was taken away does not come back', $state(), [2, 0]);
sql("DELETE FROM fc_setting WHERE `key` IN ('config_guarantee_notice', 'config_unit_price_large')");
$details_upgrade($registry);
$details_upgrade($registry);
check('an older shop gets the settings and the rights once', $state(), [2, 2]);

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)/', $line));
check('no PHP warnings in the log', array_slice(array_values(array_unique($errors)), 0, 5), []);
