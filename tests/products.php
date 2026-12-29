<?php
// Many products at once: the REST API, php fc, and what the form and other programs see of it. Runs after product_pages.php.

/** One call of the REST API: status, answer and headers */
function api(string $method, string $path, mixed $body = null, string $key = '', array $headers = []): array {
	$got = [];
	$curl = curl_init('http://127.0.0.1/admin/rest.php/v1' . $path);

	curl_setopt_array($curl, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT        => 120,
		CURLOPT_CUSTOMREQUEST  => $method,
		CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . ($key ?: $GLOBALS['api_key']), ...$headers],
		CURLOPT_HEADERFUNCTION => static function (CurlHandle $curl, string $line) use (&$got): int {
			[$name, $value] = explode(':', $line, 2) + [1 => ''];
			$got[strtolower(trim($name))] = trim($value);

			return strlen($line);
		}
	] + ($body === null ? [] : [CURLOPT_POSTFIELDS => is_array($body) && !array_any($body, static fn (mixed $value): bool => $value instanceof CURLFile) ? json_encode($body) : $body]));

	$answer = (string)curl_exec($curl);

	return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), json_decode($answer, true), $got];
}

/** A key of the REST API */
function apiKey(array $scope): string {
	$key = 'fc_' . bin2hex(random_bytes(24));

	sql("INSERT INTO fc_rest_key SET name = 'test', prefix = '" . substr($key, 0, 11) . "', key_hash = '" . hash('sha256', $key) . "', scope = '" . json_encode($scope) . "', ip = '', status = 1, date_added = NOW()");

	return $key;
}

/** Everything the database has about products, without their numbers and dates */
function whole(int ...$product_ids): array {
	$rows = [];

	foreach ($product_ids as $product_id) {
		$row = sql('SELECT * FROM fc_product WHERE product_id = ' . $product_id)[0] ?? [];
		$rows[$product_id] = ['product' => array_diff_key($row, ['product_id' => 1, 'date_added' => 1, 'date_modified' => 1])];

		foreach (['product_description' => 'language_id', 'product_code' => 'code', 'product_to_category' => 'category_id', 'product_to_store' => 'store_id', 'product_image' => 'sort_order, image', 'product_attribute' => 'attribute_id, language_id', 'product_filter' => 'filter_id', 'product_related' => 'related_id', 'product_discount' => 'customer_group_id, quantity, price', 'product_option' => 'option_id', 'product_option_value' => 'option_value_id'] as $table => $order) {
			$rows[$product_id][$table] = array_map(static fn (array $row): array => array_diff_key($row, ['product_id' => 1, $table . '_id' => 1, 'product_option_id' => 1]), sql('SELECT * FROM fc_' . $table . ' WHERE product_id = ' . $product_id . ' ORDER BY ' . $order));
		}

		$rows[$product_id]['seo_url'] = sql("SELECT store_id, language_id, keyword FROM fc_seo_url WHERE `key` = 'product_id' AND value = '" . $product_id . "' ORDER BY store_id, language_id");
	}

	return count($product_ids) == 1 ? reset($rows) : $rows;
}

setting('rest_status', '1');
setting('rest_rate_limit', '0');
shop('cache', 'flush');

$api_key = apiKey(['store' => 'read', 'products' => 'write', 'options' => 'write', 'images' => 'write', 'categories' => 'write', 'manufacturers' => 'write', 'customers' => 'none', 'orders' => 'none']);
require __DIR__ . '/mcp.php';

echo "\nREST API: options, attributes and filters\n";
$name = static fn (string $name): array => ['descriptions' => ['en-gb' => ['name' => $name]]];
[$status, $size, $headers] = api('POST', '/options', ['type' => 'select', 'values' => [$name('Small') + ['sort_order' => 1], $name('Large "XL" & more') + ['sort_order' => 2], $name('Huge') + ['sort_order' => 3]]] + $name('Test size'));
$size = $size['data'] ?? [];
$values = array_column($size['values'] ?? [], 'id');
check('an option with its values', [$status, count($values), $size['values'][1]['descriptions']['en-gb']['name'] ?? '', str_ends_with($headers['location'] ?? '', '/v1/options/' . $size['id'])], [201, 3, 'Large "XL" & more', true]);
check('its texts are kept the way the form keeps them', value('SELECT name FROM fc_option_value_description WHERE language_id = 1 AND option_value_id = ' . $values[1]), 'Large &quot;XL&quot; &amp; more');
check('a type that does not exist is refused', array_slice(api('POST', '/options', ['type' => 'wheel'] + $name('X')), 0, 1), [422]);
[$status, $answer] = api('PATCH', '/options/' . $size['id'], ['values' => [['id' => $values[0]], ['id' => $values[1]] + $name('Large'), ['id' => $values[2]], $name('Giant')]]);
check('values keep their numbers, and one more comes', [$status, array_slice(array_column($answer['data']['values'], 'id'), 0, 3) === $values, count($answer['data']['values'])], [200, true, 4]);
$group = api('POST', '/attribute-groups', $name('Test sizes'))[1]['data']['id'] ?? 0;
$attribute = api('POST', '/attributes', ['group_id' => $group] + $name('Width'))[1]['data']['id'] ?? 0;
$other = api('POST', '/attributes', ['group_id' => $group] + $name('Height'))[1]['data']['id'] ?? 0;
check('an attribute needs its group', [$group > 0, $attribute > 0, $other > 0, api('POST', '/attributes', ['group_id' => 999999] + $name('Depth'))[0], api('POST', '/attributes', ['group_id' => $group])[0]], [true, true, true, 422, 422]);
$filters = api('POST', '/filter-groups', $name('Test colours'))[1]['data']['id'] ?? 0;
$red = api('POST', '/filters', ['group_id' => $filters] + $name('Red'))[1]['data']['id'] ?? 0;
check('filters and their groups', [$red > 0, array_column(api('GET', '/filters?group_id=' . $filters)[1]['data'], 'id'), api('PATCH', '/filters/' . $red, $name('Dark red'))[1]['data']['descriptions']['en-gb']['name'] ?? '', api('DELETE', '/filter-groups/' . $filters)[0]], [true, [$red], 'Dark red', 409]);
check('the same value twice is refused, and nothing is lost', [api('PATCH', '/options/' . $size['id'], ['values' => [['id' => $values[0]], ['id' => $values[0]], ['id' => $values[1]], ['id' => $values[2]]]])[0], count(api('GET', '/options/' . $size['id'])[1]['data']['values'])], [422, 4]);
$old = apiKey(['products' => 'write']);
check('a key for products alone cannot change them, nor add pictures', [api('PATCH', '/options/' . $size['id'], $name('X'), $old)[0], api('GET', '/attributes', null, $old)[0], api('POST', '/images', ['url' => 'https://example.com/a.png'], $old)[0]], [403, 403, 403]);
check('the command line has them too', [str_contains(shop('option', 'get', (string)$size['id'], '--format=json'), 'Giant'), str_contains(shop('attribute', 'list', '--group=' . $group), 'Height'), str_contains(shop('filter-group', 'update', (string)$filters, '--name=Colours'), 'saved')], [true, true, true]);

echo "\nREST API: products with everything\n";
$category = (int)value('SELECT category_id FROM fc_category WHERE parent_id = 0 LIMIT 1');
$product = [
	'model' => 'MANY-1', 'price' => 20, 'quantity' => 7, 'codes' => ['SKU' => 'MANY-1'], 'categories' => [$category], 'image' => 'catalog/a.jpg', 'images' => ['catalog/b.jpg', 'catalog/c.jpg'],
	'descriptions' => ['en-gb' => ['name' => 'Many & one', 'description' => '<p>Good "text"</p>']],
	'options' => [['option' => 'Test size', 'required' => true, 'values' => [['value' => 'small', 'quantity' => 5], ['value' => 'Large', 'quantity' => 6, 'price' => 2.5], ['option_value_id' => $values[2], 'quantity' => 7, 'price' => -1]]]],
	'attributes' => [['attribute' => 'Test sizes > Width', 'text' => '20 cm'], ['attribute_id' => $other, 'text' => ['en-gb' => '30 cm']]],
	'filters' => [$red], 'related' => [PRODUCT],
	'discounts' => [['price' => 15, 'date_start' => '2020-01-01', 'date_end' => null], ['price' => 10, 'type' => 'percent', 'quantity' => 10]]
];
[$status, $answer] = api('POST', '/products', $product);
$main = $answer['data'] ?? [];
check('a product with options, attributes, filters, discounts and related products', [$status, array_column($main['options'][0]['values'] ?? [], 'price'), array_column($main['attributes'] ?? [], 'text'), $main['filters'] ?? [], $main['related'] ?? [], array_column($main['discounts'] ?? [], 'type'), array_column($main['discounts'] ?? [], 'sale')], [201, [0.0, 2.5, -1.0], [['en-gb' => '20 cm'], ['en-gb' => '30 cm']], [$red], [PRODUCT], ['fixed', 'percent'], [true, false]]);
check('names that are not there are said with their place', [api('POST', '/products', ['model' => 'X', 'options' => [['option' => 'No such', 'values' => []]]] + $product)[1]['error']['fields'] ?? [], array_keys(api('PATCH', '/products/' . $main['id'], ['options' => [['option' => 'Test size', 'values' => [['value' => 'Tiny']]]]])[1]['error']['fields'] ?? [])], [['options.0.option' => 'unknown name, use one of the shop or its id'], ['options.0.values.0.value']]);
$before = whole($main['id']);
$again = array_intersect_key($main, array_flip(['model', 'price', 'quantity', 'codes', 'categories', 'image', 'images', 'descriptions', 'options', 'attributes', 'filters', 'related', 'discounts', 'stores', 'seo_urls', 'safety', 'status', 'date_available', 'weight']));
[$status, $answer] = api('PATCH', '/products/' . $main['id'], $again);
check('what was read and is sent back changes nothing', [$status, whole($main['id']) === $before, $answer['data']['date_modified'] === $main['date_modified']], [200, true, true]);
[$small, $large, $huge] = array_column($main['options'][0]['values'], 'id');
api('PATCH', '/products/' . $main['id'], ['options' => [['id' => $main['options'][0]['id'], 'values' => [['id' => $large, 'price' => 3], ['id' => $small], ['id' => $huge]]]]]);
check('one value changes, and the others keep what was not said', sql('SELECT product_option_value_id AS id, quantity, CONCAT(price_prefix, ROUND(price, 1)) AS price FROM fc_product_option_value WHERE product_id = ' . $main['id'] . ' ORDER BY product_option_value_id'), [['id' => (string)$small, 'quantity' => '5', 'price' => '+0.0'], ['id' => (string)$large, 'quantity' => '6', 'price' => '+3.0'], ['id' => (string)$huge, 'quantity' => '7', 'price' => '-1.0']]);

$option = $main['options'][0]['id'];
$fields = static fn (array $body): array => api('PATCH', '/products/' . $main['id'], $body)[1]['error']['fields'] ?? [];
check('a number of a value never gets another meaning, and is there once', [array_keys($fields(['options' => [['id' => $option, 'values' => [['id' => $small, 'option_value_id' => $values[1]]]]]])), array_keys($fields(['options' => [['id' => $option, 'values' => [['id' => $small], ['id' => $small]]]]])), array_keys($fields(['options' => [['id' => $option, 'values' => [['value' => 'Small'], ['value' => 'Small']]]]])), array_keys($fields(['options' => [['id' => $option + 1000]]]))], [['options.0.values.0.id'], ['options'], ['options.0.values.1.value'], ['options.0.id']]);
sql('UPDATE fc_product_option_value SET quantity = 4 WHERE product_option_value_id = ' . $small);
api('PATCH', '/products/' . $main['id'], ['options' => [['id' => $option, 'required' => false]]]);
check('an option without its values keeps them, with the stock of now', [value('SELECT required FROM fc_product_option WHERE product_option_id = ' . $option), sql('SELECT quantity FROM fc_product_option_value WHERE product_option_id = ' . $option . ' ORDER BY product_option_value_id')], ['0', [['quantity' => '4'], ['quantity' => '6'], ['quantity' => '7']]]);
check('what the shop cannot work with is refused', [$fields(['price' => -1]), array_keys($fields(['manufacturer_id' => 999999, 'date_available' => '2026-02-31', 'categories' => [999999]])), $fields(['categories' => ['7x']]), $fields(['discounts' => [['price' => 5, 'date_end' => ['x']]]]), array_keys($fields(['seo_urls' => [['language' => ['x'], 'keyword' => 'a']]])), api('PATCH', '/products/' . $main['id'], ['descriptions' => ['en-gb' => ['name' => ['a']]]])[0], api('GET', '/products?modified_since[]=1')[0], api('GET', '/products?search[]=1')[1]['error']['fields'] ?? []], [['price' => 'has a number that is not valid, such as one below 0'], ['date_available', 'manufacturer_id', 'categories'], ['categories' => 'must be a whole number from 0'], ['discounts' => 'must be a date like 2026-12-31'], ['seo_urls.0.language'], 422, 422, ['search' => 'takes one value, not a list']]);
sql('UPDATE fc_product SET manufacturer_id = 999999 WHERE product_id = ' . $main['id']);
check('but what it has already does not stop another change', [api('PATCH', '/products/' . $main['id'], ['manufacturer_id' => 999999, 'date_available' => null, 'location' => str_repeat('x', 200)])[0], strlen(value('SELECT location FROM fc_product WHERE product_id = ' . $main['id']))], [200, 128]);
sql("UPDATE fc_product SET manufacturer_id = 0, location = '' WHERE product_id = " . $main['id']);
$safety = api('PATCH', '/products/' . $main['id'], ['safety' => ['guarantee_years' => 120, 'batch' => ' B1 ']])[1]['data'] ?? [];
sql("UPDATE fc_product SET date_modified = '2020-01-01 00:00:00' WHERE product_id IN (" . $main['id'] . ', ' . PRODUCT . ')');
api('PATCH', '/products/' . $main['id'], ['safety' => ['guarantee_years' => 120, 'batch' => 'B1 ']]);
check('safety details are what was saved, and the same again is no change', [$safety['safety']['guarantee_years'] ?? 0, $safety['safety']['batch'] ?? '', value('SELECT YEAR(date_modified) FROM fc_product WHERE product_id = ' . $main['id'])], [99, 'B1', '2020']);
api('PATCH', '/products/' . $main['id'], ['related' => []]);
check('the other of two related products changed too', [value('SELECT YEAR(date_modified) > 2020 FROM fc_product WHERE product_id = ' . PRODUCT), value('SELECT COUNT(*) FROM fc_product_related WHERE related_id = ' . $main['id'])], ['1', '0']);

echo "\nREST API: variants\n";
[$status, $answer] = api('POST', '/products/' . $main['id'] . '/variants', ['model' => 'MANY-1-S', 'values' => ['Test size' => 'Small'], 'quantity' => 3, 'codes' => ['SKU' => 'MANY-1-S']]);
$first = $answer['data'] ?? [];
check('a variant has the rest from its main product', [$status, $first['main_id'] ?? 0, $first['price'] ?? 0, $first['quantity'] ?? 0, $first['categories'] ?? [], $first['images'] ?? [], $first['descriptions']['en-gb']['name'] ?? '', $first['values'][0]['value'] ?? '', $first['own'] ?? []], [201, $main['id'], 20.0, 3, [$category], ['catalog/b.jpg', 'catalog/c.jpg'], 'Many & one', 'Small', ['model', 'codes']]);
$second = api('POST', '/products/' . $main['id'] . '/variants', ['model' => 'MANY-1-L', 'values' => [['option_id' => $size['id'], 'option_value_id' => $values[1]]], 'price' => 25, 'quantity' => 4])[1]['data'] ?? [];
check('not two of the same values, and not one without', [api('POST', '/products/' . $main['id'] . '/variants', ['model' => 'S2', 'values' => ['Test size' => 'Small']])[1]['error']['fields'] ?? [], array_keys(api('POST', '/products/' . $main['id'] . '/variants', ['model' => 'S2'])[1]['error']['fields'] ?? [])], [['values' => 'the variant MANY-1-S has the same values already'], ['values']]);
check('a value that a variant is made of cannot go', str_contains(api('PATCH', '/products/' . $main['id'], ['options' => [['id' => $main['options'][0]['id'], 'values' => [['id' => $large], ['id' => $huge]]]]])[1]['error']['fields']['options'] ?? '', 'MANY-1-S'), true);
api('PATCH', '/products/' . $main['id'], ['price' => 21, 'attributes' => [['attribute_id' => $attribute, 'text' => '21 cm']], 'filters' => []]);
$list = api('GET', '/products/' . $main['id'] . '/variants?include=attributes,filters')[1]['data'] ?? [];
check('variants follow their main product', [array_column($list, 'price'), array_map(static fn (array $row): array => array_column($row['attributes'], 'attribute'), $list), array_column($list, 'filters')], [[21.0, 25.0], [['Test sizes > Width'], ['Test sizes > Width']], [[], []]]);
check('the list has variants when they are asked for', [array_column(api('GET', '/products?model=MANY-1&include=variants')[1]['data'][0]['variants'] ?? [], 'model'), array_column(api('GET', '/products?code=SKU:MANY-1-S')[1]['data'] ?? [], 'id'), array_column(api('GET', '/products?ids=' . $first['id'] . ',' . $second['id'])[1]['data'] ?? [], 'main_id'), api('GET', '/products?include=wings')[0]], [['MANY-1-S', 'MANY-1-L'], [$first['id']], [$main['id'], $main['id']], 422]);
$back = api('PATCH', '/products/' . $second['id'], ['follow' => ['price']])[1]['data'] ?? [];
check('a variant can follow again', [$back['price'] ?? 0, $back['own'] ?? []], [21.0, ['model']]);
check('its own are its own', array_map(static fn (string $field): int => api('PATCH', '/products/' . $second['id'], ['follow' => [$field]])[0], ['model', 'codes', 'quantity']), [422, 422, 422]);
check('one size, not two', [array_keys(api('PATCH', '/products/' . $second['id'], ['values' => ['Test size' => ['Small', 'Large']]])[1]['error']['fields'] ?? []), api('PATCH', '/products/' . $second['id'], ['values' => $second['values']])[0]], [['values.Test size'], 200]);
api('PATCH', '/products/' . $main['id'], ['contents' => 500, 'contents_unit' => 'g', 'options' => [['id' => $option, 'values' => [['id' => $small], ['id' => $large, 'contents' => 750, 'contents_unit' => 'g'], ['id' => $huge, 'contents' => 1, 'contents_unit' => 'kg']]]]]);
$contents = static fn (int $product_id): string => value("SELECT CONCAT(ROUND(contents), contents_unit) FROM fc_product WHERE product_id = " . $product_id);
$had = [$contents($first['id']), $contents($second['id'])];
api('PATCH', '/products/' . $second['id'], ['values' => ['Test size' => 'Huge']]);
check('another size, another weight', [$had, $contents($second['id']), json_decode(value('SELECT override FROM fc_product WHERE product_id = ' . $second['id']), true)['variant'] ?? []], [['500g', '750g'], '1kg', [$option => 1]]);
$variants = static fn (string $key = ''): CurlHandle => (static function () use ($main, $key): CurlHandle {
	$curl = curl_init('http://127.0.0.1/admin/rest.php/v1/products/' . $main['id'] . '/variants');
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $GLOBALS['api_key'], ...($key ? ['Idempotency-Key: ' . $key] : [])], CURLOPT_POSTFIELDS => json_encode(['model' => 'MANY-1-T', 'values' => ['Test size' => 'Large']])]);

	return $curl;
})();
together([$variants(), $variants(), $variants(), $variants()]);
check('four times the same variant at the same moment is one', value("SELECT COUNT(*) FROM fc_product WHERE model = 'MANY-1-T'"), '1');
api('DELETE', '/products/' . value("SELECT product_id FROM fc_product WHERE model = 'MANY-1-T'"));
together(array_map($variants, ['t-1', 't-2', 't-3', 't-4']));
check('also when each request has a name of its own', value("SELECT COUNT(*) FROM fc_product WHERE model = 'MANY-1-T'"), '1');
$extra = api('POST', '/options', ['type' => 'checkbox', 'values' => [$name('Lid'), $name('Bag'), $name('Box')]] + $name('Test extras'))[1]['data']['id'] ?? 0;
$box = api('POST', '/products', ['model' => 'MANY-5', 'descriptions' => ['en-gb' => ['name' => 'Many five']], 'options' => [['option' => 'Test extras', 'values' => [['value' => 'Lid'], ['value' => 'Bag'], ['value' => 'Box']]]]])[1]['data'] ?? [];
$set = api('POST', '/products/' . $box['id'] . '/variants', ['model' => 'MANY-5-A', 'values' => ['Test extras' => ['Lid', 'Box']]])[1]['data'] ?? [];
$answer = api('PATCH', '/products/' . $set['id'], ['values' => $set['values'] ?? []])[1]['data'] ?? [];
check('several of a checkbox stay several', [array_column($set['values'] ?? [], 'value'), array_column($answer['values'] ?? [], 'value')], [['Lid', 'Box'], ['Lid', 'Box']]);
check('old filters show no variants', array_column(api('GET', '/products?sku=MANY-1-S')[1]['data'] ?? ['x'], 'id'), []);

echo "\nREST API: many at once\n";
$batch = ['match' => 'SKU', 'products' => [
	['codes' => ['SKU' => 'MANY-1'], 'price' => 22],
	['codes' => ['SKU' => 'MANY-2'], 'model' => 'MANY-2', 'price' => 5, 'descriptions' => ['en-gb' => ['name' => 'Many two']]],
	['codes' => ['SKU' => 'MANY-1-S'], 'price' => 'free'],
	['codes' => ['SKU' => 'MANY-1-S'], 'quantity' => 3],
	['price' => 3]
]];
[$status, $answer] = api('POST', '/products/batch', $batch);
check('each one has its answer, and a wrong one stops no other', [$status, array_column($answer['data'], 'result'), $answer['meta'], $answer['data'][2]['error']['fields'] ?? []], [200, ['changed', 'created', 'error', 'same', 'error'], ['created' => 1, 'changed' => 1, 'same' => 1, 'errors' => 2], ['price' => 'must be a number']]);
$two = (int)$answer['data'][1]['id'];
check('it is saved, also for the variants', [(float)value('SELECT price FROM fc_product WHERE product_id = ' . $first['id']), value('SELECT price FROM fc_product_price_history WHERE customer_group_id = 2 AND product_id = ' . $first['id'] . ' ORDER BY product_price_history_id DESC LIMIT 1'), value("SELECT keyword FROM fc_seo_url WHERE `key` = 'product_id' AND value = '" . $two . "' AND language_id = 1")], [22.0, '22.0000', 'many-two']);
$short = api('POST', '/products/batch', ['match' => 'SKU', 'products' => [['sku' => "MANY-6 O'K", 'model' => 'MANY-6', 'descriptions' => ['en-gb' => ['name' => 'Many six']]]]]);
sql("UPDATE fc_product_code SET value = 'MANY-6 O&#039;K' WHERE product_id = " . (int)$short[1]['data'][0]['id']);
check('the short form of a code is saved, and found again also when the form saved it', [$short[1]['data'][0]['result'], api('POST', '/products/batch', ['match' => 'SKU', 'create' => false, 'products' => [['sku' => "MANY-6 O'K", 'price' => 9]]])[1]['data'][0]['result'], count(api('GET', '/products?sku=' . rawurlencode("MANY-6 O'K"))[1]['data'] ?? []), count(api('GET', '/stock?sku=' . rawurlencode("MANY-6 O'K"))[1]['data'] ?? [])], ['created', 'changed', 1, 1]);
check('an id is a number', array_column(array_column(api('POST', '/products/batch', ['products' => [['id' => $two . 'x', 'price' => 1], ['id' => [$two], 'price' => 1]]])[1]['data'], 'error'), 'code'), ['invalid', 'invalid']);
check('not more than 100', api('POST', '/products/batch', ['products' => array_fill(0, 101, ['id' => 1])])[0], 422);
$stock = apiKey(['stock' => 'write']);
[$status, $answer] = api('POST', '/stock', ['items' => [['sku' => 'MANY-1-S', 'quantity' => 30], ['sku' => 'MANY-2', 'add' => 4, 'price' => 6], ['sku' => 'MANY-2', 'add' => -1], ['sku' => 'NONE', 'quantity' => 1], ['sku' => 'MANY-1', 'status' => 0]]], $stock);
check('a key for the stock alone', [$status, array_column($answer['data'], 'result'), value('SELECT quantity FROM fc_product WHERE product_id = ' . $first['id']), sql('SELECT quantity, price FROM fc_product WHERE product_id = ' . $two)], [200, ['changed', 'changed', 'changed', 'error', 'error'], '30', [['quantity' => '3', 'price' => '6.0000']]]);
check('and it can do nothing else', [api('GET', '/products', null, $stock)[0], api('PATCH', '/products/' . $two, ['price' => 1], $stock)[0], api('POST', '/products/batch', $batch, $stock)[0], api('GET', '/stock?sku=MANY-2', null, $stock)[1]['data'][0]['quantity'] ?? null, api('GET', '/stock?limit=500')[0]], [403, 403, 403, 3, 200]);
check('two at the same moment both count', (static function () use ($two): string {
	$send = static function () use ($two): CurlHandle {
		$curl = curl_init('http://127.0.0.1/admin/rest.php/v1/stock');
		curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $GLOBALS['api_key']], CURLOPT_POSTFIELDS => json_encode(['items' => [['id' => $two, 'add' => 1]]])]);

		return $curl;
	};

	together(array_map($send, range(1, 8)));

	return value('SELECT quantity FROM fc_product WHERE product_id = ' . $two);
})(), '11');

echo "\nREST API: the same request again\n";
$once = ['Idempotency-Key: order-of-today'];
$new = ['model' => 'MANY-3', 'descriptions' => ['en-gb' => ['name' => 'Many three']]];
$one = api('POST', '/products', $new, '', $once);
$two_times = api('POST', '/products', $new, '', $once);
check('is not done twice', [$one[0], $two_times[0], $one[1]['data']['id'] === ($two_times[1]['data']['id'] ?? 0), $two_times[2]['idempotent-replayed'] ?? '', $two_times[2]['location'] ?? 'x', value("SELECT COUNT(*) FROM fc_product WHERE model = 'MANY-3'")], [201, 201, true, 'true', $one[2]['location'], '1']);
check('another request may not have its name', api('POST', '/products', ['model' => 'MANY-4'] + $new, '', $once)[1]['error']['code'] ?? '', 'idempotency_key_used');
check('another key has names of its own', api('POST', '/stock', ['items' => [['sku' => 'MANY-2', 'quantity' => 3]]], $stock, $once)[0], 200);
$bad = [api('POST', '/products', ['model' => ''], '', ['Idempotency-Key: b'])[0], api('POST', '/products', ['model' => 'MANY-4'] + $new, '', ['Idempotency-Key: b'])[0]];
check('one that did not work may be tried again', $bad, [422, 201]);
sql("INSERT INTO fc_rest_request SET key_hash = SHA2(CONCAT((SELECT rest_key_id FROM fc_rest_key WHERE prefix = '" . substr($api_key, 0, 11) . "'), '\\n', 'c'), 256), request_hash = 'x', response = '', date_added = (SELECT date_added FROM (SELECT MAX(date_added) AS date_added FROM fc_rest_request) AS r)");
check('objects of the answer stay objects', (static function () use ($once): array {
	$ask = static function () : string {
		$curl = curl_init('http://127.0.0.1/admin/rest.php/v1/products');
		curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $GLOBALS['api_key'], 'Idempotency-Key: objects'], CURLOPT_POSTFIELDS => json_encode(['model' => 'MANY-7', 'descriptions' => ['en-gb' => ['name' => 'Many seven']]])]);

		return (string)curl_exec($curl);
	};
	$answer = $ask();

	return [str_contains($answer, '"codes": {}'), $ask() === $answer];
})(), [true, true]);
// An extension that breaks after the stock was saved
@mkdir('/var/www/html/extension/listen/admin/controller/event', 0755, true);
file_put_contents('/var/www/html/extension/listen/admin/controller/event/listen.php', '<?php namespace Fcommerce\Admin\Controller\Extension\Listen\Event; class Listen extends \Fcommerce\System\Engine\Controller { public function change(string &$route, array &$args): void { throw new \Exception("broken extension"); } }');
sql("INSERT INTO fc_extension_install SET extension_id = 0, extension_download_id = 0, name = 'listen', description = '', code = 'listen', version = '1', author = '', link = '', status = 1, date_added = NOW()");
sql("INSERT INTO fc_event (code, description, `trigger`, action, status, sort_order) VALUES ('listen', '', 'admin/product/change', 'extension/listen/event/listen.change', 1, 0)");
shop('cache', 'flush');
$add = static fn (): array => api('POST', '/stock', ['items' => [['id' => $two, 'add' => 5]]], '', ['Idempotency-Key: broken']);
$had = (int)value('SELECT quantity FROM fc_product WHERE product_id = ' . $two);
check('it is saved, so the answer says so, and again is not twice', [$add()[0], $add()[0], (int)value('SELECT quantity FROM fc_product WHERE product_id = ' . $two) - $had, str_contains((string)file_get_contents('/var/www/html/system/storage/logs/error.log'), 'broken extension')], [200, 200, 5, true]);
sql("DELETE FROM fc_event WHERE code = 'listen'");
sql("DELETE FROM fc_extension_install WHERE code = 'listen'");
exec('rm -rf /var/www/html/extension/listen; sed -i "/broken extension/d" /var/www/html/system/storage/logs/error.log');
shop('cache', 'flush');
check('the document of the API says what comes', (static function (): array {
	$spec = json_decode((string)file_get_contents('http://127.0.0.1/admin/rest.php/v1/openapi.json'), true);

	return [$spec['paths']['/stock']['post']['responses']['200']['content']['application/json']['schema'], $spec['paths']['/products/{id}']['get']['responses']['200']['content']['application/json']['schema']['properties']['data'], $spec['paths']['/attributes']['get']['description']];
})(), [['$ref' => '#/components/schemas/StockResult'], ['$ref' => '#/components/schemas/Product'], 'Needs the key scope **options: read**.']);
check('without the same content it does not even say that it runs', api('POST', '/products', $new, '', ['Idempotency-Key: c'])[1]['error']['code'] ?? '', 'idempotency_key_used');
check('a body that is too large is said so', [api('POST', '/products', '{"model":"' . str_repeat('x', 2200000) . '"}')[0], api('POST', '/products', '{"model":"' . str_repeat('x', 2200000) . '"}')[1]['error']['code'] ?? ''], [413, 'too_large']);

echo "\nREST API: pictures\n";
$png = '/tmp/picture.png';
$image = imagecreatetruecolor(20, 10);
imagepng($image, $png);
[$status, $answer] = api('POST', '/images', ['file' => new CURLFile($png, 'image/png', 'My box Ω.png'), 'folder' => 'products/boxes']);
$path = $answer['data']['path'] ?? '';
check('a file', [$status, (bool)preg_match('~^catalog/products/boxes/my-box-o-[0-9a-f]{10}\.png$~', $path), $answer['data']['width'] ?? 0, is_file('/var/www/html/image/' . $path)], [201, true, 20, true]);
check('the same as text is the same file', api('POST', '/images', ['data' => base64_encode((string)file_get_contents($png)), 'name' => 'my box ο', 'folder' => 'catalog/products/boxes'])[1]['data']['path'] ?? '', $path);
file_put_contents('/tmp/evil.png', '<?php echo 1;');
check('no program, no folder outside', [api('POST', '/images', ['file' => new CURLFile('/tmp/evil.png', 'image/png', 'a.php')])[0], str_starts_with(api('POST', '/images', ['data' => base64_encode((string)file_get_contents($png)), 'folder' => '../../system'])[1]['data']['path'] ?? '', 'catalog/system/'), api('POST', '/images', ['url' => 'http://127.0.0.1/image/' . $path])[1]['error']['fields'] ?? [], api('POST', '/images', ['url' => 'file:///etc/passwd'])[0], api('POST', '/images', [])[0]], [422, true, ['url' => 'is an address inside a private network'], 422, 422]);

echo "\nThe form, the API and php fc save the same\n";
$make = static function (string $model): int {
	return (int)(api('POST', '/products', ['model' => $model, 'price' => 1, 'quantity' => 1, 'descriptions' => ['en-gb' => ['name' => 'Same', 'description' => 'Old']], 'seo_urls' => [['store_id' => 0, 'language' => 'en-gb', 'keyword' => strtolower($model)]]])[1]['data']['id'] ?? 0);
};
$same = array_map($make, ['SAME-A', 'SAME-B', 'SAME-C', 'SAME-D']);
$change = ['price' => 9.99, 'quantity' => 12, 'weight' => 1.25, 'location' => 'Shelf "4" & up', 'categories' => [$category], 'image' => 'catalog/a.jpg', 'images' => ['catalog/b.jpg', 'catalog/a.jpg'], 'descriptions' => ['en-gb' => ['name' => 'Same <b>"name"</b> & more', 'description' => '<p>It\'s new</p>', 'meta_title' => 'Title']], 'codes' => ['SKU' => 'S&S'], 'status' => true];
api('PATCH', '/products/' . $same[0], $change);
change($same[1], $change);
api('POST', '/products/batch', ['products' => [['id' => $same[2]] + $change]]);
$row = sql('SELECT * FROM fc_product WHERE product_id = ' . $same[3])[0];
$sku = value("SELECT identifier_id FROM fc_identifier WHERE code = 'SKU'");
adminRequest('catalog/product.save' . $session, ['product_id' => $same[3], 'price' => '9.99', 'quantity' => 12, 'weight' => '1.25', 'location' => 'Shelf "4" & up', 'status' => 1, 'product_category' => [$category], 'product_store' => [0], 'product_image' => [['image' => 'catalog/b.jpg', 'sort_order' => 0], ['image' => 'catalog/a.jpg', 'sort_order' => 1]], 'product_description' => [1 => ['name' => 'Same <b>"name"</b> & more', 'description' => '<p>It\'s new</p>', 'tag' => '', 'meta_title' => 'Title', 'meta_description' => '', 'meta_keyword' => '']], 'product_code' => [['identifier_id' => $sku, 'code' => 'SKU', 'value' => 'S&S']], 'product_seo_url' => [0 => [1 => 'same-d']], 'image' => 'catalog/a.jpg'] + array_diff_key($row, ['variant' => 1, 'override' => 1]));
$plain = static function (int $product_id): array {
	$whole = whole($product_id);
	unset($whole['product']['model'], $whole['seo_url']);

	// The form writes ' as &#039;, the API leaves it
	array_walk_recursive($whole, static function (mixed &$value): void {
		$value = html_entity_decode((string)$value, ENT_QUOTES);
	});

	return $whole;
};
check('php fc like the API', $plain($same[1]), $plain($same[0]));
check('many at once like one', $plain($same[2]), $plain($same[0]));
check('the form like the API', $plain($same[3]), $plain($same[0]));

echo "\nThe form keeps what variants are made of\n";
$form = api('POST', '/products', ['model' => 'SAME-E', 'price' => 1, 'descriptions' => ['en-gb' => ['name' => 'Same']], 'seo_urls' => [['keyword' => 'same-e']], 'options' => [['option' => 'Test size', 'values' => [['value' => 'Small', 'quantity' => 1], ['value' => 'Large', 'quantity' => 2]]]]])[1]['data'] ?? [];
api('POST', '/products/' . $form['id'] . '/variants', ['model' => 'SAME-E-S', 'values' => ['Test size' => 'Small']]);
$rows = array_column($form['options'][0]['values'], 'id');
$save = static function (array $values) use ($form, $session, $size): array {
	$row = sql('SELECT * FROM fc_product WHERE product_id = ' . $form['id'])[0];
	$values = array_map(static fn (array $value): array => $value + ['quantity' => 3, 'subtract' => 1, 'price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+'], $values);
	$answer = adminRequest('catalog/product.save' . $session, ['product_id' => $form['id'], 'image' => '', 'product_store' => [0], 'product_description' => [1 => ['name' => 'Same', 'description' => '', 'tag' => '', 'meta_title' => 'Same', 'meta_description' => '', 'meta_keyword' => '']], 'product_seo_url' => [0 => [1 => 'same-e']], 'product_option' => [['product_option_id' => $form['options'][0]['id'], 'option_id' => $size['id'], 'name' => 'Test size', 'type' => 'select', 'required' => 0, 'product_option_value' => $values]]] + array_diff_key($row, ['variant' => 1, 'override' => 1]));

	return is_array($answer) ? $answer : (array)json_decode((string)$answer, true);
};
check('a value cannot go while a variant needs it', str_contains($save([['product_option_value_id' => $rows[1], 'option_value_id' => $values[1]]])['error']['warning'] ?? '', 'SAME-E-S'), true);
$save([['product_option_value_id' => $rows[1], 'option_value_id' => $values[1]], ['product_option_value_id' => '', 'option_value_id' => $values[0]]]);
check('one that was taken away and chosen again is the same one', sql('SELECT product_option_value_id AS id, option_value_id AS value, quantity FROM fc_product_option_value WHERE product_id = ' . $form['id'] . ' ORDER BY product_option_value_id'), [['id' => (string)$rows[0], 'value' => (string)$values[0], 'quantity' => '3'], ['id' => (string)$rows[1], 'value' => (string)$values[1], 'quantity' => '3']]);

echo "\nThe command line\n";
file_put_contents('/tmp/lines.json', json_encode(['match' => 'id', 'items' => [['id' => $same[0], 'quantity' => 12], ['id' => 999999, 'quantity' => 1]]]));
$lines = json_decode((string)shell_exec('cd /var/www/html && php fc product stock --json=/tmp/lines.json --format=json 2>/dev/null'), true) ?: [];
check('each line says what is wrong with it', [$lines[1]['error']['code'] ?? '', isset($lines[0]['error'])], ['not_found', false]);
check('all of the stock, page after page', count(json_decode(shop('product', 'stock', '--all', '--limit=7', '--format=json'), true) ?: []), (int)value('SELECT COUNT(*) FROM fc_product'));

echo "\nExtensions hear of it\n";
@mkdir('/var/www/html/extension/listen/admin/controller/event', 0755, true);
file_put_contents('/var/www/html/extension/listen/admin/controller/event/listen.php', '<?php namespace Fcommerce\Admin\Controller\Extension\Listen\Event; class Listen extends \Fcommerce\System\Engine\Controller { public function change(string &$route, array &$args): void { file_put_contents("/tmp/heard.txt", json_encode($args[0]) . "\n", FILE_APPEND); } public function edit(string &$route, array &$args, mixed &$output): void { file_put_contents("/tmp/heard.txt", "edit " . $args[0] . " " . $args[1]["price"] . " " . count($args[1]["product_description"]) . "\n", FILE_APPEND); } }');
sql("INSERT INTO fc_extension_install SET extension_id = 0, extension_download_id = 0, name = 'listen', description = '', code = 'listen', version = '1', author = '', link = '', status = 1, date_added = NOW()");
sql("INSERT INTO fc_event (code, description, `trigger`, action, status, sort_order) VALUES ('listen', '', 'admin/product/change', 'extension/listen/event/listen.change', 1, 0), ('listen', '', 'admin/model/catalog/product.editProduct/after', 'extension/listen/event/listen.edit', 1, 0)");
shop('cache', 'flush');
$heard = static function (callable $task): array {
	@unlink('/tmp/heard.txt');
	$task();

	return is_file('/tmp/heard.txt') ? file('/tmp/heard.txt', FILE_IGNORE_NEW_LINES) : [];
};
check('one that waits for the form, and one that waits for changes', $heard(static fn () => api('POST', '/stock', ['match' => 'id', 'items' => [['id' => $same[0], 'price' => 4], ['id' => $same[1], 'quantity' => 13]]])), ['edit ' . $same[0] . ' 4.0000 1', 'edit ' . $same[1] . ' 9.9900 1', json_encode([$same[0] => ['action' => 'change', 'fields' => ['price']], $same[1] => ['action' => 'change', 'fields' => ['quantity']]])]);
check('nothing when nothing changed', $heard(static fn () => api('PATCH', '/products/' . $same[0], ['price' => 4])), []);
check('a deleted one', $heard(static fn () => api('DELETE', '/products/' . $same[3])), [json_encode([$same[3] => ['action' => 'delete', 'fields' => []]])]);
sql("DELETE FROM fc_event WHERE code = 'listen'");
sql("DELETE FROM fc_extension_install WHERE code = 'listen'");
exec('rm -rf /var/www/html/extension/listen');

// The tests after this one count what they see on the pages
foreach (sql("SELECT product_id FROM fc_product WHERE model LIKE 'MANY-%' OR model LIKE 'SAME-%' ORDER BY master_id DESC") as $row) {
	api('DELETE', '/products/' . $row['product_id']);
}

check('nothing is left of what was deleted', [value("SELECT COUNT(*) FROM fc_product WHERE model LIKE 'MANY-%' OR model LIKE 'SAME-%'"), value('SELECT COUNT(*) FROM fc_product_option WHERE product_id NOT IN (SELECT product_id FROM fc_product)')], ['0', '0']);
