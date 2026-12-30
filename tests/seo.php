<?php
// Markdown, "not found", redirects, patterns and picture descriptions. Runs after empty_categories.php and needs $session.

echo "\nSEO\n";
$old = sql("SELECT `key`, `value` FROM fc_setting WHERE store_id = 0 AND `key` IN ('config_seo_url', 'seo_markdown_accept')");
setting('config_seo_url', '1');
$lines = count(is_file($log) ? file($log) : []);

check('a new shop answers assistants that ask for Markdown', array_column($old, 'value', 'key')['seo_markdown_accept'] ?? '', '1');

/** An address of the shop as it is typed: status code, headers and body */
$open = static function (string $path, array $headers = []): array {
	$curl = curl_init('http://127.0.0.1' . $path);
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'Mozilla/5.0 seo test', CURLOPT_HTTPHEADER => $headers]);
	[$head, $body] = explode("\r\n\r\n", (string)curl_exec($curl), 2) + [1 => ''];

	return ['code' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'head' => $head, 'body' => $body];
};
$code = static fn (string $path): int => $open($path)['code'];
$word = static fn (string $key, string $value): string => value("SELECT keyword FROM fc_seo_url WHERE store_id = 0 AND language_id = 1 AND `key` = '" . $key . "' AND value = '" . $value . "'");
$admin = static fn (string $route, ?array $post = null): array => (array)json_decode(adminRequest($route . $session, $post), true);

// What is not there says so
check('a product that does not exist is "not found" where it was asked for', [$code('/index.php?route=product/product&product_id=999999'), $code('/index.php?route=information/information&information_id=999999'), $code('/index.php?route=cms/blog&topic_id=999999')], [404, 404, 404]);
check('one that exists still moves to its address', [$code('/index.php?route=product/product&language=en-gb&product_id=' . PRODUCT), $code('/index.php?route=product/special')], [301, 301]);

$category = '/' . trim((string)parse_url((string)(static function (): string {
	$curl = request('product/category&language=en-gb&path=' . value("SELECT value FROM fc_seo_url WHERE `key` = 'path' AND value NOT LIKE '%\\_%' ORDER BY seo_url_id LIMIT 1"));
	curl_exec($curl);

	return (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL);
})(), PHP_URL_PATH), '/');

check('a list ends after its last page', [$code($category), $code($category . '?page=99'), $code('/index.php?route=product/manufacturer.info&manufacturer_id=' . value('SELECT manufacturer_id FROM fc_manufacturer LIMIT 1') . '&page=99&sort=pd.name') == 200, $code('/index.php?route=cms/blog&page=99') == 200], [200, 404, false, false]);
check('there is one sitemap of the pages of the shop itself', [$code('/sitemap-page-1.xml'), $code('/sitemap-page-2.xml')], [200, 404]);
check('an address with too many parts is not found, even when it starts right', [$code($category . str_repeat('/' . basename($category), 12)), $code('/a/b/c/d/e/f/g/h/i/j/k/l')], [404, 404]);

// A page that is not there, in the language of its address
sql("INSERT INTO fc_language SET name = 'Test', code = 'it-it', locale = 'it-it', extension = '', sort_order = 9, status = 1");
$other = (int)value('SELECT MAX(language_id) FROM fc_language');
sql('INSERT INTO fc_seo_url SET store_id = 0, language_id = ' . $other . ", `key` = 'language', value = 'it-it', keyword = 'it-test', sort_order = -2");
shop('cache', 'flush');
check('"not found" keeps the language of the address', [(bool)preg_match('~<html[^>]*lang="it~', $open('/it-test/nothing-here')['body']) || str_contains($open('/it-test/nothing-here')['body'], 'it-test'), $code('/it-test/nothing-here')], [true, 404]);
sql('DELETE FROM fc_seo_url WHERE language_id = ' . $other);
sql('DELETE FROM fc_language WHERE language_id = ' . $other);
shop('cache', 'flush');

// Redirects in a circle
$redirect = static fn (string $source, string $target, array $more = []): array => $admin('marketing/seo_redirect.save', ['source' => $source, 'target' => $target, 'code' => 301, 'status' => 1] + $more);
check('redirects one after the other', [isset($redirect('/circle-a', '/circle-b')['success']), isset($redirect('/circle-b', '/circle-c')['success'])], [true, true]);
check('one that goes back to the start is refused, as a path, with a query and as a full address', [isset($redirect('/circle-c', '/circle-a')['error']['target']), isset($redirect('/circle-c', '/circle-a?x=1')['error']['target']), isset($redirect('/circle-c', 'http://127.0.0.1/circle-a')['error']['target'])], [true, true, true]);
check('another site with the same path is fine', isset($redirect('/circle-c', 'https://example.com/circle-a')['success']), true);
check('capital letters make no other address', [isset($redirect('/Circle-D', '/circle-d')['error']['target']), isset($redirect('/circle-c', '/CIRCLE-A')['error']['target'])], [true, true]);
sql("DELETE FROM fc_seo_redirect WHERE source LIKE '/circle-%'");

// Markdown
$curl = request('product/product&language=en-gb&product_id=' . PRODUCT);
curl_exec($curl);
$product = (string)parse_url((string)curl_getinfo($curl, CURLINFO_REDIRECT_URL), PHP_URL_PATH);
$page = $open($product);
check('the product has an address and a Markdown version', [$page['code'], $open($product . '.md')['code']], [200, 200]);

$codes = sql('SELECT code, value FROM fc_product_code WHERE product_id = ' . PRODUCT);
sql('DELETE FROM fc_product_code WHERE product_id = ' . PRODUCT);
sql('INSERT INTO fc_product_code (product_id, code, value) VALUES (' . PRODUCT . ", 'EAN', '4006381333931'), (" . PRODUCT . ", 'EAN', '5901234123457'), (" . PRODUCT . ", 'MPN', 'T-1')");
$text = $open($product . '.md')['body'];
check('codes have their name, and both of them show', [str_contains($text, '- EAN: 4006381333931, 5901234123457'), str_contains($text, '- MPN: T-1'), (bool)preg_match('/^- ?:/m', $text)], [true, true, false]);
sql('DELETE FROM fc_product_code WHERE product_id = ' . PRODUCT);

foreach ($codes as $row) {
	sql('INSERT INTO fc_product_code (product_id, code, value) VALUES (' . PRODUCT . ", '" . $db->real_escape_string($row['code']) . "', '" . $db->real_escape_string($row['value']) . "')");
}

$type = static fn (string $path, string $accept): string => preg_match('~^Content-Type: ([\w/]+)~mi', $open($path, ['Accept: ' . $accept])['head'], $match) ? $match[1] : '';
check('who asks for Markdown first gets it, browsers and everybody else do not', [$type($product, 'text/markdown'), $type($product, 'text/markdown, text/html;q=0.8'), $type('/', 'text/markdown, */*;q=0.1'), $type($product, 'text/html,application/xhtml+xml,*/*;q=0.8'), $type($product, '*/*'), $type($product, 'text/html, text/markdown'), $type($product, 'text/markdown;q=0, */*')], ['text/markdown', 'text/markdown', 'text/markdown', 'text/html', 'text/html', 'text/html', 'text/html']);
$asked = $open($product, ['Accept: text/markdown']);
check('it is the same text, and caches keep the two apart', [$asked['body'] === $open($product . '.md')['body'], (bool)preg_match('/^Vary:.*Accept(?!-)/mi', $asked['head']), (bool)preg_match('/^Vary:.*Accept(?!-)/mi', $page['head']), str_contains($asked['head'], 'no-store')], [true, true, true, true]);
check('a filtered list, a form and the cart stay as they are', [$type($category . '?sort=p.price', 'text/markdown'), $type('/index.php?route=checkout/cart', 'text/markdown')], ['text/html', 'text/html']);
setting('seo_markdown_accept', '0');
check('with the switch off, everybody gets the page', [$type($product, 'text/markdown'), (bool)preg_match('/^Vary:.*Accept(?!-)/mi', $open($product)['head'])], ['text/html', false]);
setting('seo_markdown_accept', '1');
check('the parts of a Markdown page are no address of their own', $code('/index.php?route=seo/markdown._render'), 404);
check('the second page of a list has no Markdown version', str_contains($open($category . '?page=2')['body'], 'text/markdown'), false);

// The editor
$at = ['type' => 'product', 'id' => (string)PRODUCT, 'language_id' => 1, 'store_id' => 0];
$query = '&' . http_build_query($at);
$whole = static fn (array $page): string => $page['before'] . ($page['body'] !== '' ? $page['body'] . "\n\n" : '') . $page['after'];
$start = $admin('marketing/seo_page.markdown' . $query);
check('the editor starts with the automatic text', [$start['mode'] ?? '', $start['text'] ?? '', $start['changed'] ?? null, ($start['page']['automatic'] ?? '') !== ''], ['generated', '', false, true]);
check('its preview is the page to the letter', $whole($start['page']) === $open($product . '.md')['body'], true);
$sessions = (int)value('SELECT COUNT(*) FROM fc_session');
$admin('marketing/seo_page.markdown' . $query);
$curl = curl_init('http://127.0.0.1/admin/index.php?route=marketing/seo_page.markdown' . $session . $query);
curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'Mozilla/5.0 admin operations test', CURLOPT_COOKIE => implode('; ', array_diff_key((new ReflectionFunction('adminRequest'))->getStaticVariables()['cookies'], ['currency' => 1]))]);
check('a preview leaves no session behind and no cookie of the shop', [(int)value('SELECT COUNT(*) FROM fc_session') - $sessions, (bool)preg_match('/^Set-Cookie: currency/mi', (string)curl_exec($curl))], [0, false]);

$own = "## Mine & \"yours\"\n\n- one <b>\n- two";
$draft = $admin('marketing/seo_page.preview', $at + ['mode' => 'replace', 'text' => $own]);
check('a draft shows in the preview and nowhere else', [str_contains($draft['page']['body'], '## Mine & "yours"'), str_contains($open($product . '.md')['body'], '## Mine')], [true, false]);
check('saved, it is on the page as the preview had it', [isset($admin('marketing/seo_page.saveMarkdown', $at + ['mode' => 'replace', 'text' => $own])['success']), $open($product . '.md')['body'] === $whole($draft['page'])], [true, true]);
check('price and stock are still there', str_contains($open($product . '.md')['body'], '- Price: '), true);
$again = $admin('marketing/seo_page.markdown' . $query);
check('the editor opens with it, letter by letter', [$again['mode'], $again['text'], $again['changed']], ['replace', $own, false]);

$admin('marketing/seo_page.saveMarkdown', $at + ['mode' => 'append', 'text' => $own]);
$body = $open($product . '.md')['body'];
$at_page = strpos($body, substr($start['page']['automatic'], 0, 40));
check('or it comes after the text of the page', $at_page !== false && $at_page < strpos($body, '## Mine'), true);

$description = value('SELECT description FROM fc_product_description WHERE language_id = 1 AND product_id = ' . PRODUCT);
sql("UPDATE fc_product_description SET description = CONCAT(description, '&lt;p&gt;Something new.&lt;/p&gt;') WHERE language_id = 1 AND product_id = " . PRODUCT);
shop('cache', 'flush');
check('when the page changes, the editor says so', $admin('marketing/seo_page.markdown' . $query)['changed'] ?? null, true);
sql("UPDATE fc_product_description SET description = '" . $db->real_escape_string($description) . "' WHERE language_id = 1 AND product_id = " . PRODUCT);
shop('cache', 'flush');

check('nothing, too much, and an unknown page are refused', [isset($admin('marketing/seo_page.saveMarkdown', $at + ['mode' => 'replace', 'text' => ' '])['error']), isset($admin('marketing/seo_page.saveMarkdown', $at + ['mode' => 'replace', 'text' => str_repeat('a', 50001)])['error']), isset($admin('marketing/seo_page.saveMarkdown', ['id' => '999999', 'mode' => 'replace', 'text' => 'x'] + $at)['error']), isset($admin('marketing/seo_page.saveMarkdown', $at + ['mode' => 'inherit', 'text' => 'x'])['error'])], [true, true, true, true]);

// Another store
sql("INSERT INTO fc_store SET name = 'Second', url = 'http://localhost/'");
$store = (int)value('SELECT MAX(store_id) FROM fc_store');
sql('INSERT INTO fc_product_to_store SET product_id = ' . PRODUCT . ', store_id = ' . $store);
shop('cache', 'flush');
$second = static fn (): string => $open('/index.php?route=seo/markdown&of=product/product&product_id=' . PRODUCT, ['Host: localhost'])['body'];
$there = ['store_id' => $store] + $at;
check('another store has the text of the main one', [$admin('marketing/seo_page.markdown&' . http_build_query($there))['mode'] ?? '', str_contains($second(), '## Mine')], ['inherit', true]);
$admin('marketing/seo_page.saveMarkdown', $there + ['mode' => 'replace', 'text' => 'Only for the second store']);
check('or its own', [str_contains($second(), 'Only for the second store'), str_contains($second(), '## Mine'), str_contains($open($product . '.md')['body'], 'Only for the second store')], [true, false, false]);
$admin('marketing/seo_page.saveMarkdown', $there + ['mode' => 'generated', 'text' => '']);
check('or the automatic one, whatever the main store has', [str_contains($second(), '## Mine'), $admin('marketing/seo_page.markdown&' . http_build_query($there))['mode'] ?? ''], [false, 'generated']);
sql('DELETE FROM fc_store WHERE store_id = ' . $store);
sql('DELETE FROM fc_seo_markdown WHERE store_id = ' . $store);
sql('DELETE FROM fc_product_to_store WHERE store_id = ' . $store);
shop('cache', 'flush');

$admin('marketing/seo_page.saveMarkdown', $at + ['mode' => 'generated', 'text' => $own]);
check('back to automatic', $open($product . '.md')['body'] === $whole($start['page']), true);

sql("INSERT INTO fc_topic SET sort_order = 0, status = 1");
$topic = (int)$db->insert_id;
sql('INSERT INTO fc_topic_description SET topic_id = ' . $topic . ", language_id = 1, image = '', name = 'Seo topic', description = 'About it', meta_title = 'Seo topic', meta_description = '', meta_keyword = ''");
sql('INSERT INTO fc_topic_to_store SET topic_id = ' . $topic . ', store_id = 0');
sql('INSERT INTO fc_article SET topic_id = ' . $topic . ", author = 'Ann', rating = 0, status = 1, date_added = NOW(), date_modified = NOW()");
$article = (int)$db->insert_id;
sql('INSERT INTO fc_article_description SET article_id = ' . $article . ", language_id = 1, image = '', name = 'Seo article', description = '&lt;p&gt;Read &lt;b&gt;this&lt;/b&gt;&lt;/p&gt;', tag = '', meta_title = 'Seo article', meta_description = '', meta_keyword = ''");
sql('INSERT INTO fc_article_to_store SET article_id = ' . $article . ', store_id = 0');
shop('cache', 'flush');

foreach ([['category', value('SELECT category_id FROM fc_category WHERE status = 1 LIMIT 1')], ['information', value('SELECT information_id FROM fc_information WHERE status = 1 LIMIT 1')], ['manufacturer', value('SELECT manufacturer_id FROM fc_manufacturer LIMIT 1')], ['article', (string)$article], ['topic', (string)$topic], ['route', 'common/home'], ['route', 'information/contact'], ['route', 'cms/blog']] as [$kind, $id]) {
	$got = $admin('marketing/seo_page.markdown&' . http_build_query(['type' => $kind, 'id' => $id] + $at));
	$live = $open((string)preg_replace('~^https?://[^/]+~', '', (string)($got['view'] ?? '/none')));
	check('the preview of ' . $kind . ' ' . $id . ' is its page', [$live['code'], !empty($got['page']) && $whole($got['page']) === $live['body']], [200, true]);
}

foreach (['article' => $article, 'topic' => $topic] as $kind => $id) {
	foreach (['', '_description', '_to_store'] as $table) {
		sql('DELETE FROM fc_' . $kind . $table . ' WHERE ' . $kind . '_id = ' . $id);
	}
}

// Empty titles from a pattern
$pattern = static fn (string $text, array $values): string => \Fcommerce\System\Library\Seo::pattern($text, $values);
require_once '/var/www/html/system/library/seo.php';
$values = ['name' => 'Fossa Mug', 'brand' => 'Fossa', 'model' => '', 'shop' => 'Shop', 'text' => 'A mug for coffee, tea and everything else'];
check('patterns: a value that is missing takes its separator along', [$pattern('{name} | {brand}', $values), $pattern('{name} | {model} | {shop}', $values), $pattern('{name} ({model})', $values), $pattern('{model} - {name}', $values), $pattern('{model} | {shop}', $values), $pattern('{name}: {text|16}', $values), $pattern('T-shirt {name}', $values)], ['Fossa Mug | Fossa', 'Fossa Mug | Shop', 'Fossa Mug', 'Fossa Mug', '', 'Fossa Mug: A mug for…', 'T-shirt Fossa Mug']);

$before = sql('SELECT product_id, language_id, meta_title, meta_description FROM fc_product_description');
$names = sql('SELECT product_id, name FROM fc_product_description WHERE language_id = 1 ORDER BY product_id LIMIT 3');
sql('UPDATE fc_product_description SET meta_title = \'\' WHERE language_id = 1 AND product_id IN (' . $names[0]['product_id'] . ', ' . $names[1]['product_id'] . ')');
sql("UPDATE fc_product_description SET meta_title = 'Written by hand', meta_description = '' WHERE language_id = 1 AND product_id = " . $names[2]['product_id']);
$ask = ['type' => 'product', 'language_id' => 1, 'store_id' => 0, 'title' => '{name} & co', 'description' => ''];
$shown = $admin('marketing/seo_page.fill', $ask);
check('the preview of a pattern writes nothing', [$shown['titles'] ?? 0, value("SELECT COUNT(*) FROM fc_product_description WHERE language_id = 1 AND meta_title = ''")], [2, '2']);
$filled = $admin('marketing/seo_page.fill', $ask + ['save' => 1]);
check('it fills what is empty and nothing else', [$filled['titles'] ?? 0, value('SELECT meta_title FROM fc_product_description WHERE language_id = 1 AND product_id = ' . $names[0]['product_id']), value('SELECT meta_title FROM fc_product_description WHERE language_id = 1 AND product_id = ' . $names[2]['product_id'])], [2, $names[0]['name'] . ' &amp; co', 'Written by hand']);
check('a word that does not exist is refused', isset($admin('marketing/seo_page.fill', ['title' => '{price}'] + $ask)['error']), true);
check('and so is one that is not written right', [isset($admin('marketing/seo_page.fill', ['title' => '{name} {brand|abc}'] + $ask)['error']), isset($admin('marketing/seo_page.fill', ['title' => '{name'] + $ask)['error']), isset($admin('marketing/seo_page.fill', ['title' => '{name|40}'] + $ask)['error'])], [true, true, false]);

// The first pages lack another thing than the one that is asked for
sql("UPDATE fc_product_description SET meta_title = 'Has one', meta_description = '' WHERE language_id = 1");
$last = value('SELECT MAX(product_id) FROM fc_product_description WHERE language_id = 1');
sql("UPDATE fc_product_description SET meta_title = '' WHERE language_id = 1 AND product_id = " . $last);
check('the preview finds the page that lacks a title behind those that do not', $admin('marketing/seo_page.fill', $ask)['titles'] ?? 0, 1);

// One letter in the shop, five in the database
sql("UPDATE fc_product_description SET meta_title = CONCAT(REPEAT('a', 62), ' &amp;') WHERE language_id = 1 AND product_id = " . $last);
$long = adminRequest('marketing/seo_page.overview' . $session);
check('"&" counts as one letter, and equal titles are found', [(bool)preg_match('~data-overview="long_title" data-type="product" data-language="1"~', $long), (bool)preg_match('~data-overview="same_title" data-type="product" data-language="1"[^>]*>' . ((int)value('SELECT COUNT(*) FROM fc_product_description d JOIN fc_product p ON p.product_id = d.product_id WHERE language_id = 1') - 1) . '<~', $long)], [false, true]);

foreach ($before as $row) {
	sql("UPDATE fc_product_description SET meta_title = '" . $db->real_escape_string($row['meta_title']) . "', meta_description = '" . $db->real_escape_string($row['meta_description']) . "' WHERE product_id = " . $row['product_id'] . ' AND language_id = ' . $row['language_id']);
}

// The overview, and addresses used twice
sql("INSERT INTO fc_seo_url SET store_id = 0, language_id = 1, `key` = 'manufacturer_id', value = '999999', keyword = '" . $word('product_id', (string)PRODUCT) . "', sort_order = 0");
$overview = adminRequest('marketing/seo_page.overview' . $session);
check('the overview counts addresses used twice', (bool)preg_match('~data-overview="same_address" data-type="product" data-language="1"[^>]*>1<~', $overview), true);
check('and the list shows them', substr_count(adminRequest('marketing/seo_page.list' . $session . '&type=product&issue=same_address'), 'data-seo-edit='), 1);
sql("DELETE FROM fc_seo_url WHERE `key` = 'manufacturer_id' AND value = '999999'");

// What the pictures show
$images = sql('SELECT image, sort_order FROM fc_product_image WHERE product_id = ' . PRODUCT);
$picture = value('SELECT image FROM fc_product WHERE product_id != ' . PRODUCT . " AND image != '' LIMIT 1");
sql('INSERT INTO fc_product_image SET product_id = ' . PRODUCT . ", image = '" . $picture . "', sort_order = 9");
sql('INSERT INTO fc_product_image_alt SET product_id = ' . PRODUCT . ", language_id = 1, image = '" . $picture . "', alt = 'Seen from behind'");
sql("INSERT INTO fc_seo_page_description SET `key` = 'product_id', value = '" . PRODUCT . "', language_id = 1, image_alt = 'The whole thing', ai_text = '' ON DUPLICATE KEY UPDATE image_alt = 'The whole thing'");
shop('cache', 'flush');
$body = $open($product)['body'];
$path = value('SELECT category_id FROM fc_product_to_category WHERE product_id = ' . PRODUCT . ' LIMIT 1');
$curl = request('product/category&language=en-gb&path=' . $path);
curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
check('each picture says what it shows, also in lists', [str_contains($body, 'alt="Seen from behind"'), str_contains($body, 'alt="The whole thing"'), str_contains((string)curl_exec($curl), 'alt="The whole thing"')], [true, true, true]);
$form = adminRequest('catalog/product.form' . $session . '&product_id=' . PRODUCT);
check('the form of the product has it', str_contains($form, 'value="Seen from behind"'), true);
sql('INSERT INTO fc_product_image_alt SET product_id = ' . PRODUCT . ", language_id = 1, image = '" . strtoupper($picture) . "', alt = 'Another picture'");
check('a file name with capitals is another picture', value('SELECT COUNT(*) FROM fc_product_image i JOIN fc_product_image_alt a ON a.product_id = i.product_id AND a.image = i.image WHERE i.sort_order = 9 AND i.product_id = ' . PRODUCT), '1');
sql('DELETE FROM fc_product_image_alt');
sql("UPDATE fc_seo_page_description SET image_alt = '' WHERE `key` = 'product_id' AND value = '" . PRODUCT . "'");
sql('DELETE FROM fc_product_image WHERE product_id = ' . PRODUCT . ' AND sort_order = 9');

foreach ($old as $row) {
	setting($row['key'], $row['value']);
}

shop('cache', 'flush');
check('none of this wrote an error in the log', array_slice(array_values(array_unique(array_filter(is_file($log) ? array_slice(file($log, FILE_IGNORE_NEW_LINES), $lines) : [], static fn (string $line): bool => (bool)preg_match('/PHP |Error:|Exception/', $line)))), 0, 5), []);
