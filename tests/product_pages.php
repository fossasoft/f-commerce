<?php
// Design > Page Builder > Product pages: one page for many products. Runs after builder.php and product_details.php.

/** Makes a product page, and changes what it is used for */
function template(array $post, int $template_id = 0): array {
	$answer = json_decode(adminRequest('design/page_builder.product' . $GLOBALS['session'], $post + ['template_id' => $template_id, 'store_id' => -1, 'use' => 'none']), true) ?: [];
	preg_match('/target_id=(\d+)/', $answer['redirect'] ?? '', $match);

	return ['id' => (int)($match[1] ?? 0)] + $answer;
}

/** The types of all blocks, those inside others too */
function blocks(array $blocks): array {
	$types = [];

	foreach ($blocks as $block) {
		$types[] = $block['type'];
		$types = [...$types, ...blocks($block['blocks'] ?? [])];
	}

	return $types;
}

$sku = static fn (string $name, array $props = [], array $more = []): array => ['type' => 'product_' . $name, 'props' => $props] + $more;
$buy = [$sku('title'), $sku('buy')];
$others = array_map('intval', array_column(sql("SELECT p.product_id FROM fc_product p WHERE p.status = 1 AND p.master_id = 0 AND p.product_id <> " . PRODUCT . " ORDER BY p.product_id"), 'product_id'));
$other = $others[0];
stock(1000);
sale(5);
sql('UPDATE fc_product SET status = 1, tax_class_id = 0, minimum = 1 WHERE product_id = ' . PRODUCT);
// The tests before this one leave details behind
sql('DELETE FROM fc_product_safety');
shop('cache', 'flush');

echo "\nProduct pages: one page for many products\n";
// Each visit has a number of its own for statistics
$same = static fn (string $html): string => (string)preg_replace('/"event":"view_item","id":"\w+"/', '', $plain($html));
$old = $same(page());
check('without a page there is nothing of it', [str_contains($old, 'fcb-'), str_contains($old, 'builder.js')], [false, false]);
check('a page needs a name, and products when it is for some', [array_keys(template(['name' => ''])['error'] ?? []), array_keys(template(['name' => 'x', 'use' => 'some'])['error'] ?? []), array_keys(template(['name' => 'x', 'use' => 'some', 'product' => [999999]])['error'] ?? []), array_keys(template(['name' => 'x', 'store_id' => 99])['error'] ?? [])], [['product_name'], ['use'], ['use'], ['warning']]);

$designs = [];

foreach (['product_classic', 'product_showcase', 'product_story', 'product_compact'] as $design) {
	$id = template(['name' => 'Design ' . $design, 'use' => 'some', 'product' => [PRODUCT], 'design' => $design])['id'];
	$editor = new Editor('kind=product&target_id=' . $id);
	$answer = $editor->post('publish');
	$html = page();
	$designs[$design] = [isset($answer['success']), substr_count($html, 'id="form-product"'), substr_count($html, '<h1'), str_contains($html, 'data-fc-price'), (bool)preg_match('/data-fcb(?!-tab)|fcb-note|fcb-empty/', $html), str_contains($html, '{name}') || str_contains($html, '{reviews}') || str_contains($html, '{category}')];
	adminRequest('design/page_builder.delete&page_id=' . $editor->data['page']['page_id'] . $session, []);
}

check('all ready designs have a form, a price and one main heading', array_unique($designs, SORT_REGULAR), ['product_classic' => [true, 1, 1, true, false, false]]);
check('deleted, the products have the page of the theme again', [$same(page()) === $old, value('SELECT COUNT(*) FROM fc_builder_template'), value('SELECT COUNT(*) FROM fc_builder_assignment')], [true, '0', '0']);

$all = template(['name' => 'All "of" <them>', 'use' => 'all'])['id'];
$editor = new Editor('kind=product&target_id=' . $all);
check('the editor shows it with a product', [$editor->data['used']['use'] ?? '', $editor->data['used']['name'] ?? '', isset($editor->data['blocks']['product_buy']), !empty($editor->data['product'])], ['all', 'All "of" <them>', true, true]);
check('blocks of a product are not for other pages', (static function (): array {
	$blocks = (new Editor('kind=home&store_id=0', false))->data['blocks'];

	return [isset($blocks['tabs']), !empty($blocks['product_buy']['foreign'] ?? true)];
})(), [true, true]);

$editor->save([$section($text('For {name} by {brand}'), $sku('title'))]);
check('without a form to buy it cannot be published', [isset($editor->post('publish')['error']), $same(page()) === $old], [true, true]);
$editor->save([$section($text('x'), $sku('buy', [], ['set' => ['hide' => ['phone']]]))]);
check('and every visitor sees that form', array_filter(array_column($editor->draft()['blocks'][0]['blocks'], 'set')), []);
$editor->data['url']['preview'] .= '&product_id=' . PRODUCT;
$editor->save([$section(['type' => 'tabs', 'blocks' => [['type' => 'tab', 'props' => ['title' => ['en-gb' => 'Buy']], 'blocks' => $buy]]])]);
check('nor in a tab', isset($editor->post('publish')['error']), true);
$editor->save([$section($text('For {name} & {stock} {nothing}'), ...$buy)]);
check('a draft is for staff only', [str_contains(page(), 'fcb-'), str_contains($editor->preview(), 'fcb-buy')], [false, true]);
$answer = $editor->post('publish');
$names = array_column(sql('SELECT product_id, name FROM fc_product_description WHERE language_id = 1'), 'name', 'product_id');
$html = [page(), page($other)];
check('one page shows every product with its own name', [isset($answer['success']), str_contains($html[0], 'For ' . $names[PRODUCT] . ' &amp; '), str_contains($html[1], 'For ' . $names[$other] . ' &amp; '), str_contains($html[0], '{stock}'), str_contains($html[0], '{nothing}')], [true, true, true, false, true]);
check('without a trace of the editor', (bool)preg_match('/data-fcb(?!-tab)|fcb-note|fcb-empty|page_builder/', $html[0]), false);
check('search engines and shares get what they got before', (static function () use ($html, $old): array {
	$head = static fn (string $page): array => [preg_match('~<title>(.*?)</title>~s', $page, $match) ? $match[1] : '', preg_match('~<link[^>]*rel="canonical"[^>]*>~', $page, $match) ? $match[0] : '', preg_match_all('~application/ld\+json~', $page), str_contains($page, '"@type":"Product"')];

	return [$head($html[0]) === $head($old), $head($html[0])[3]];
})(), [true, true]);

$buyer = new Buyer([], 2);
check('it can be bought', str_contains((string)curl_exec(request('checkout/cart&language=en-gb', null, $buyer->jar)), $names[PRODUCT]), true);
$post = static fn (array $data): array => json_decode((string)curl_exec(request('checkout/cart.add&language=en-gb', $data)), true) ?: [];

if ($option) {
	$needs = ['product_id' => $option['product_id'], 'quantity' => 1];
	check('a mistake in the form keeps the visitor on a page that shows it', [isset($post($needs)['redirect']), isset($post($needs + ['stay' => 1])['redirect']), isset($post($needs + ['stay' => 1])['error'])], [true, false, true]);
}

echo "\nWhich page a product gets\n";
/** What a page of this name says in the shop */
$make = static function (string $word, array $use, bool $publish = true) use ($section, $text, $buy): array {
	$id = template(['name' => $word, 'design' => 'product_classic'] + $use)['id'];
	$editor = new Editor('kind=product&target_id=' . $id);
	$editor->save([$section($text('Page ' . $word . '.'), ...$buy)]);

	if ($publish) {
		$editor->post('publish');
	}

	return [$id, $editor];
};
$says = static fn (int $product_id, string $args = ''): string => preg_match('/Page (\w+)\./', page($product_id, 'en-gb' . $args), $match) ? $match[1] : '';
$parent = (int)value("SELECT MAX(category_id) FROM fc_category") + 1;
$child = $parent + 1;

foreach ([[$parent, 0, [$parent]], [$child, $parent, [$parent, $child]]] as [$id, $above, $path]) {
	sql('INSERT INTO fc_category SET category_id = ' . $id . ', parent_id = ' . $above . ", image = '', sort_order = 0, status = 1");
	sql('INSERT INTO fc_category_description SELECT ' . $id . ", language_id, 'Category " . $id . "', '', 'c', '', '' FROM fc_language");
	sql('INSERT INTO fc_category_to_store SET category_id = ' . $id . ', store_id = 0');

	foreach ($path as $level => $path_id) {
		sql('INSERT INTO fc_category_path SET category_id = ' . $id . ', path_id = ' . $path_id . ', level = ' . $level);
	}
}

$had = sql('SELECT * FROM fc_product_to_category WHERE product_id = ' . PRODUCT);
sql('DELETE FROM fc_product_to_category WHERE product_id = ' . PRODUCT);
sql('INSERT INTO fc_product_to_category SET product_id = ' . PRODUCT . ', category_id = ' . $child);

[$above_id, $above] = $make('above', ['use' => 'some', 'category' => [$parent]]);
check('a category is for what is below it too', [$says(PRODUCT), $says($other)], ['above', '']);
[$near_id, $near] = $make('near', ['use' => 'some', 'category' => [$child]]);
check('the nearest category wins', $says(PRODUCT), 'near');
[$own_id, $own] = $make('own', ['use' => 'some', 'product' => [PRODUCT]]);
check('a page for the product comes first', $says(PRODUCT), 'own');
[$later_id, $later] = $make('later', ['use' => 'some', 'product' => [PRODUCT, $other]]);
check('of two for the same product, the one that came later', [$says(PRODUCT), $says($other)], ['later', 'later']);
check('the list and the editor say so', [str_contains(adminRequest('design/page_builder' . $session), 'later'), (new Editor('kind=product&target_id=' . $own_id, false))->data['used']['rivals'] ?? []], [true, ['later']]);
$own->post('publish');
check('publishing changes again does not put it before', $says(PRODUCT), 'later');
template(['name' => 'later', 'use' => 'none'], $later_id);
check('not used any more, the next one is back', [$says(PRODUCT), $says($other)], ['own', '']);
$own->post('unpublish');
check('taken away, it is the category', $says(PRODUCT), 'near');
$near->post('unpublish');
check('and then the one above', $says(PRODUCT), 'above');
$above->post('unpublish');
check('and then the one for all', [$says(PRODUCT), str_contains(page(), 'fcb-')], ['', true]);

sql('UPDATE fc_builder_template SET store_id = 7 WHERE template_id = ' . $all);
check('a page of another store is not shown here', str_contains(page(), 'fcb-'), false);
[$store_page, $store_editor] = $make('store', ['use' => 'all', 'store_id' => 0]);
sql('UPDATE fc_builder_template SET store_id = -1, date_live = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE template_id = ' . $all);
check('the one for this store comes before the one for all stores', $says(PRODUCT), 'store');
$store_editor->post('unpublish');


// Categories that are off, or of another store, do not count. Of two at the same distance, the page that came later.
foreach ([$parent + 2, $parent + 3] as $id) {
	sql('INSERT INTO fc_category SET category_id = ' . $id . ", parent_id = 0, image = '', sort_order = 9, status = 1");
	sql('INSERT INTO fc_category_description SELECT ' . $id . ", language_id, 'Category " . $id . "', '', 'c', '', '' FROM fc_language");
	sql('INSERT INTO fc_category_to_store SET category_id = ' . $id . ', store_id = 0');
	sql('INSERT INTO fc_category_path SET category_id = ' . $id . ', path_id = ' . $id . ', level = 0');
	sql('INSERT INTO fc_product_to_category SET product_id = ' . PRODUCT . ', category_id = ' . $id);
}

[, $second] = $make('second', ['use' => 'some', 'category' => [$parent + 2]]);
[, $third] = $make('third', ['use' => 'some', 'category' => [$parent + 3]]);
check('it gets the page of any category it is in', $says(PRODUCT) !== '', true);
sql('UPDATE fc_category SET status = 0 WHERE category_id = ' . ($parent + 3));
shop('cache', 'flush');
check('not of one that is off', $says(PRODUCT), 'second');
sql('UPDATE fc_category_to_store SET store_id = 7 WHERE category_id = ' . ($parent + 2));
shop('cache', 'flush');
check('nor of one that is in another store', $says(PRODUCT), '');
sql('DELETE FROM fc_product_to_category WHERE product_id = ' . PRODUCT . ' AND category_id = ' . $child);
sql('UPDATE fc_category SET status = 1 WHERE category_id = ' . ($parent + 3));
sql('UPDATE fc_category_to_store SET store_id = 0 WHERE category_id = ' . ($parent + 2));
sql('UPDATE fc_category SET sort_order = 9 WHERE category_id >= ' . $parent);
$second->post('unpublish');
$third->post('unpublish');
sql('INSERT INTO fc_product_to_category SET product_id = ' . PRODUCT . ', category_id = ' . $child);
shop('cache', 'flush');

$answer = $own->post('publish', ['date' => date('Y-m-d\TH:i', time() + 86400)]);
check('a page can have a date', [isset($answer['scheduled']), $says(PRODUCT)], [true, '']);
sql("UPDATE fc_builder_page SET date_publish = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE target_id = " . $own_id . " AND kind = 'product'");
check('from then on visitors see it', [$says(PRODUCT), value("SELECT status FROM fc_builder_page WHERE target_id = " . $own_id . " AND kind = 'product'")], ['own', '1']);
check('the list and the editor know that too', (static function () use ($make, $own_id): array {
	[$id, $editor] = $make('early', ['use' => 'some', 'product' => [PRODUCT]]);
	sql("UPDATE fc_builder_template SET date_live = '2020-01-01 00:00:00' WHERE template_id = " . $id);
	$list = adminRequest('design/page_builder' . $GLOBALS['session']);
	$result = [str_contains($list, 'own comes first'), (new Editor('kind=product&target_id=' . $id, false))->data['used']['rivals'] ?? []];
	sql('UPDATE fc_builder_template SET store_id = 0 WHERE template_id = ' . $own_id);
	$result[] = str_contains(adminRequest('design/page_builder' . $GLOBALS['session']), 'own comes first in the store');
	sql('UPDATE fc_builder_template SET store_id = -1 WHERE template_id = ' . $own_id);
	$editor->post('unpublish');

	return $result;
})(), [true, ['own'], true]);
$answer = json_decode(adminRequest('design/page_builder.copy&page_id=' . $own->data['page']['page_id'] . $session, []), true) ?: [];
preg_match('/target_id=(\d+)/', $answer['redirect'] ?? '', $match);
$copy = new Editor('kind=product&target_id=' . (int)($match[1] ?? 0));
check('a copy is a draft for no product', [$copy->data['used']['use'] ?? '', str_contains(json_encode($copy->data['document']), 'Page own.'), $says(PRODUCT)], ['none', true, 'own']);

sql('UPDATE fc_product SET master_id = ' . PRODUCT . ' WHERE product_id = ' . $other);
check('a variant has the page of its main product', $says($other), 'own');
sql('UPDATE fc_product SET master_id = 0 WHERE product_id = ' . $other);

echo "\nWhat cannot go wrong\n";
$own_page = (int)$own->data['page']['page_id'];
$revision = (int)value('SELECT published_id FROM fc_builder_page WHERE page_id = ' . $own_page);
$document = value('SELECT document FROM fc_builder_revision WHERE revision_id = ' . $revision);
sql("UPDATE fc_builder_revision SET document = '{\"schema\":1,\"settings\":{},\"blocks\":[{\"id\":\"aaaaaaaa\",\"type\":\"section\",\"props\":{},\"blocks\":[{\"id\":\"bbbbbbbb\",\"type\":\"heading\",\"props\":{\"text\":{\"en-gb\":\"Page own.\"}}}]}]}' WHERE revision_id = " . $revision);
check('a page on which nobody could buy is not shown', [$says(PRODUCT), str_contains(page(), 'id="button-cart"'), str_contains((string)file_get_contents($log), 'has no form to buy')], ['', true, true]);
sql("UPDATE fc_builder_revision SET document = 'broken' WHERE revision_id = " . $revision);
check('nor one that cannot be read', [$says(PRODUCT), str_contains(page(), 'id="button-cart"')], ['', true]);
sql("UPDATE fc_builder_revision SET document = '" . $db->real_escape_string($document) . "' WHERE revision_id = " . $revision);

sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'builder/product_buy', '<p>No form</p>', 1, NOW())");
check('nor when a theme broke the form', [$says(PRODUCT), str_contains(page(), 'id="button-cart"')], ['', true]);
sql("DELETE FROM fc_theme WHERE route = 'builder/product_buy'");
check('all is well again', $says(PRODUCT), 'own');

sql("INSERT INTO fc_product_safety SET product_id = " . PRODUCT . ", batch = 'BATCH-1'");
$html = page();
check('safety details are shown when no block has them', [$says(PRODUCT), substr_count($html, 'BATCH-1'), substr_count($html, 'id="product-safety"')], ['own', 1, 1]);
$own->save([$section($text('Page own.'), ...$buy, ...[$sku('safety')])]);
$own->post('publish');
check('and once when one has', [substr_count($html = page(), 'BATCH-1'), substr_count($html, 'id="product-safety"')], [1, 1]);
$own->save([$section($text('Page own.'), ...$buy)]);
$own->post('publish');
// A theme from before 3.3 with its own copy of the page around the blocks
$before = (string)preg_replace('/^.*\{% if extra %\}.*\n/m', '', (string)file_get_contents('/var/www/html/catalog/view/template/builder/page.twig'));
sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'builder/page', '" . $db->real_escape_string(htmlspecialchars($before, ENT_COMPAT, 'UTF-8')) . "', 1, NOW())");
$html = page();
check('with an older theme they are shown as well', [str_contains($before, 'extra'), $says(PRODUCT), substr_count($html, 'BATCH-1'), substr_count($html, 'id="product-safety"')], [false, 'own', 1, 1]);
sql("DELETE FROM fc_theme WHERE route = 'builder/page'");
sql('DELETE FROM fc_product_safety');

setting('config_guarantee_notice', '1');
change(PRODUCT, ['safety' => ['guarantee_years' => 5, 'guarantee_brand' => 'Acme', 'guarantee_model' => 'X-1']]);
$html = page();
check('the notice and the label of the guarantee are there once', [$says(PRODUCT), substr_count($html, 'notice-en.webp') > 0, substr_count($html, 'data-fc-garan>') + substr_count($html, 'data-fc-garan ')], ['own', true, 1]);
sql('DELETE FROM fc_product_safety');
$answer = json_decode(adminRequest('catalog/recall.save' . $session, ['type' => 'recall', 'product' => [PRODUCT], 'batch' => 'L-1', 'stop_sale' => 1, 'status' => 1, 'name' => [1 => 'Mug'], 'hazard' => [1 => 'It breaks.'], 'action' => [1 => 'Stop using it.'], 'remedies' => ['refund', 'replace'], 'remedy' => [1 => ''], 'email' => 'recall@example.com', 'telephone' => '', 'url' => '', 'image' => '']), true);
$html = page();
check('a recalled product says so on it, and has no form', [$says(PRODUCT), substr_count($html, 'data-fc-recall-notice'), str_contains($html, 'id="form-product"'), str_contains($html, 'id="button-cart"')], ['own', 1, false, false]);
adminRequest('catalog/recall.delete' . $session, ['selected' => [(int)($answer['recall_id'] ?? 0)]]);
check('after it, it is for sale again', [$says(PRODUCT), str_contains(page(), 'id="button-cart"')], ['own', true]);

setting('config_customer_price', '1');
check('who may not see prices sees none', [$says(PRODUCT), (bool)preg_match('/\d\.\d\d€/', (string)preg_replace('~<header.*?</header>~s', '', page()))], ['own', false]);
setting('config_customer_price', '0');
sql('UPDATE fc_product SET status = 0 WHERE product_id = ' . PRODUCT);
shop('cache', 'flush');
check('a product that is off has no page', $code('product/product&product_id=' . PRODUCT), 404);
sql('UPDATE fc_product SET status = 1 WHERE product_id = ' . PRODUCT);

echo "\nEvery block, with bad settings too\n";
$types = array_filter($own->data['blocks'], static fn (array $block, string $type): bool => empty($block['foreign']) && !in_array($type, ['section', 'columns', 'column', 'tabs', 'accordion', 'tab', 'product_buy', 'product_title', 'product_price', 'module', 'html'], true), ARRAY_FILTER_USE_BOTH);
$list = [];
$bad = [];

foreach ($types as $type => $block) {
	$list[] = ['type' => $type, 'props' => []];
	$wrong = [];

	foreach ($block['fields'] as $name => $field) {
		$wrong[$name] = !empty($field['translate']) ? ['en-gb' => 'x{name}' . $evil . '<svg/onload=alert(1)>'] : ($field['type'] === 'order' ? ['price', $evil, ['a'], 'price', 5] : $evil);
	}

	$bad[] = ['type' => $type, 'props' => $wrong, 'set' => ['anchor' => $evil, 'class' => $evil]];
}

$tabs = static fn (string $type, array $props, array $blocks): array => ['type' => $type, 'props' => $props, 'blocks' => [['type' => 'tab', 'props' => ['title' => ['en-gb' => 'One <b>{name}</b>' . ($props ? $GLOBALS['evil'] : '')]], 'blocks' => $blocks], ['type' => 'tab', 'props' => ['title' => ['en-gb' => 'Nothing here']], 'blocks' => []]]];
$own->save([$section($text('Page own.'), $sku('price'), ...$buy), $section(...$list), $section($tabs('tabs', [], [$text('In a tab')]), $tabs('accordion', [], [$text('In a fold')]))]);
$own->post('publish');
$html = page();
check('all blocks show', [$says(PRODUCT), count($types) > 20, str_contains($html, 'In a tab'), str_contains($html, 'In a fold'), str_contains($html, 'Nothing here'), str_contains($html, 'One &lt;b&gt;' . $names[PRODUCT] . '&lt;/b&gt;')], ['own', true, true, true, false, true]);
// The form for a review has a script of its own
$runs = static fn (string $html): array => [array_values(array_diff($unsafe($html), ['script'])), (bool)preg_match('~<script[^>]*>[^<]*alert\(1\)~', $html)];
check('nothing runs that should not', $runs($html), [[], false]);
$own->save([$section($sku('price', ['size' => $evil, 'tax' => 'x']), $sku('title', ['level' => $evil, 'size' => $evil]), $sku('buy', ['parts' => [$evil, 'button', 'button', ['x']], 'choices' => $evil, 'button' => ['en-gb' => $evil], 'style' => $evil])), $section(...$bad), $section($tabs('tabs', ['style' => $evil, 'align' => $evil], $bad), $tabs('accordion', ['open' => $evil], $bad))]);
$answer = $own->post('publish');
$html = page();
check('nor with bad settings', [isset($answer['success']), str_contains($html, 'fcb-buy'), $runs($html)], [true, true, [[], false]]);

$name = value('SELECT name FROM fc_product_description WHERE product_id = ' . PRODUCT . ' AND language_id = 1');
sql("UPDATE fc_product_description SET name = 'A {price} &lt;script&gt;alert(1)&lt;/script&gt; &quot;x&quot;' WHERE product_id = " . PRODUCT);
$own->save([$section($text('Page own. {name} | {name}'), ...$buy)]);
$own->post('publish');
$html = page();
check('a name of a product stays text', [$says(PRODUCT), $unsafe($html), substr_count($html, 'A {price} &lt;script&gt;') >= 2, str_contains($html, '<script>alert(1)')], ['own', [], true, false]);
sql("UPDATE fc_product_description SET name = '" . $db->real_escape_string($name) . "' WHERE product_id = " . PRODUCT);

$twice = $own->save([$section($text('Page own.'), ...$buy, ...$buy)]);
check('a form to buy is there once', [isset($twice['version']), count(array_keys(blocks($own->draft()['blocks']), 'product_buy', true))], [true, 1]);
$home_editor = new Editor();
$home_editor->save([$section(['type' => 'content']), $section(['type' => 'content'])]);
check('but the text of a page may be there twice, as before', array_count_values(blocks($home_editor->draft()['blocks']))['content'] ?? 0, 2);
$home_editor->save([$section($text('Home'), ...$buy)]);
check('and never on another page', str_contains($home_editor->preview(), 'id="form-product"'), false);
$home_editor->save([$section($text('Home'))]);

echo "\nTwo people at work, and many products\n";
$own->save([$section($text('Page own.'), ...$buy)]);
$own->post('publish');
$first = new Editor('kind=product&target_id=' . $own_id);
$first->save([$section($text('Page mine.'), ...$buy)]);
template(['name' => 'own', 'use' => 'some', 'product' => PRODUCT . ',' . $other], $own_id);
$answer = $first->post('publish', ['state' => $first->data['used']['state']]);
check('publishing stops when somebody else changed for which products it is', [isset($answer['error']), $answer['used']['product'] ?? [], $says(PRODUCT)], [true, [min(PRODUCT, $other), max(PRODUCT, $other)], 'own']);
check('having seen that, it goes on', [isset($first->post('publish', ['state' => $answer['used']['state'] ?? 'x'])['success']), $says(PRODUCT), $says($other)], [true, 'mine', 'mine']);
check('there is a limit for how many', [array_keys(template(['name' => 'x', 'use' => 'some', 'product' => implode(',', range(1, 501))])['error'] ?? []), template(['name' => 'Many', 'use' => 'some', 'product' => implode(',', range(1, 500))])['id'] > 0], [['use'], true]);
template(['name' => 'own', 'use' => 'some', 'product' => (string)PRODUCT], $own_id);

if ($option) {
	// An earlier test made it a list of boxes to tick
	sql("UPDATE fc_option SET type = 'select' WHERE option_id = (SELECT option_id FROM fc_product_option WHERE product_option_id = " . $option['product_option_id'] . ')');
	sql('UPDATE fc_product_option_value SET quantity = 10 WHERE product_option_id = ' . $option['product_option_id']);
	$chosen = static function (int $required) use ($option, $make): array {
		sql('UPDATE fc_product_option SET required = ' . $required . ' WHERE product_option_id = ' . $option['product_option_id']);
		preg_match_all('~<input type="radio" name="option\[' . $option['product_option_id'] . '\]" value="(\d*)"[^>]*?(checked)?/>~', page((int)$option['product_id']), $match, PREG_SET_ORDER);

		return [count(array_filter($match, static fn (array $input): bool => $input[1] === '')), count($match) > 1 || $required, count(array_filter($match, static fn (array $input): bool => isset($input[2])))];
	};

	[, $buttons] = $make('buttons', ['use' => 'some', 'product' => [$option['product_id']]]);
	$buttons->save([$section($text('Page buttons.'), $sku('title'), $sku('buy', ['choices' => 'buttons']))]);
	$buttons->post('publish');
	check('a choice that is not needed can be taken back', [$chosen(0), $chosen(1)], [[1, true, 1], [0, true, 0]]);
	$buttons->post('unpublish');
}

$words = value('SELECT description FROM fc_product_description WHERE product_id = ' . PRODUCT . ' AND language_id = 1');
sql("UPDATE fc_product_description SET description = '" . htmlspecialchars('<p><iframe src="https://www.youtube-nocookie.com/embed/x"></iframe></p>') . "' WHERE product_id = " . PRODUCT);
$first->save([$section($text('Page own.'), ...$buy), $section($sku('description'))]);
$first->post('publish');
check('a description that is only a video is shown', str_contains(page(), 'youtube-nocookie.com/embed/x'), true);
sql("UPDATE fc_product_description SET description = '" . $db->real_escape_string($words) . "' WHERE product_id = " . PRODUCT);
$own = $first;

echo "\nFeatures, rights and what is deleted\n";
$own->save([$section($text('Page own.'), $sku('gallery'), $sku('rating', ['always' => true]), ...$buy, ...[$sku('badges'), $sku('facts')]), $section($tabs('tabs', [], [$sku('description')]), $sku('attributes'), $sku('reviews'), $sku('related'), $sku('safety'))]);
$own->post('publish');
shop('feature', 'off', 'product_page');
check('switched off, all products have the page of the theme', [str_contains(page(), 'fcb-'), str_contains(adminRequest('design/page_builder' . $session), 'modal-product'), isset(template(['name' => 'x'])['error'])], [false, false, true]);
check('and the editor of such a page is closed', isset((new Editor('kind=product&target_id=' . $own_id, false))->data['page']), false);
shop('feature', 'on', 'product_page');
check('switched on, the page is back', $says(PRODUCT), 'own');
shop('feature', 'off', 'page_builder');
check('it goes with the Page Builder', str_contains(page(), 'fcb-'), false);
shop('feature', 'on', 'page_builder');

$wrong = [];
$lines = is_file($log) ? count(file($log)) : 0;

foreach (json_decode(shop('feature', 'list', '--format=json'), true) ?: [] as ['code' => $feature, 'status' => $status]) {
	if ($status === 'off' || in_array($feature, ['page_builder', 'product_page'], true)) {
		continue;
	}

	shop('feature', 'off', $feature);
	$html = page();

	if (!str_contains($html, '</html>') || !str_contains($html, 'Page own.') || !str_contains($html, 'id="button-cart"')) {
		$wrong[] = $feature;
	}

	shop('feature', 'on', $feature);
}

check('with any other feature off the page works', [$wrong, array_slice(file($log) ?: [], $lines)], [[], []]);
shop('feature', 'off', 'review');
$html = page();
check('blocks of a feature that is off are left out', [str_contains($html, 'fcb-rating'), str_contains($html, 'id="product-reviews"')], [false, false]);
shop('feature', 'on', 'review');

$permission = value('SELECT permission FROM fc_user_group WHERE user_group_id = 1');
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string(json_encode(['access' => json_decode($permission, true)['access'], 'modify' => array_values(array_diff(json_decode($permission, true)['modify'], ['design/page_publish']))])) . "' WHERE user_group_id = 1");
check('who may not publish cannot change what visitors see', [
	isset(template(['name' => 'own', 'use' => 'all'], $own_id)['error']),
	isset(json_decode(adminRequest('design/page_builder.delete&page_id=' . $own_page . $session, []), true)['error']),
	isset($own->post('unpublish')['error']),
	$says(PRODUCT)
], [true, true, true, 'own']);
$waits = template(['name' => 'Waits', 'use' => 'none'])['id'];
sql("UPDATE fc_builder_page SET scheduled_id = published_id + 1, date_publish = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE kind = 'product' AND target_id = " . $waits);
check('nor what they will see', isset(template(['name' => 'Waits', 'use' => 'all'], $waits)['error']), true);
sql("UPDATE fc_builder_page SET scheduled_id = 0, date_publish = NULL WHERE kind = 'product' AND target_id = " . $waits);
check('but can prepare another page, and give this one another name', [template(['name' => 'Prepared', 'use' => 'all'])['id'] > 0, isset(template(['name' => 'New name', 'use' => 'some', 'product' => [PRODUCT]], $own_id)['success']), $says(PRODUCT)], [true, true, 'own']);
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string($permission) . "' WHERE user_group_id = 1");

check('the forms of the product and of the category lead to it', [str_contains(adminRequest('catalog/product.form&product_id=' . PRODUCT . $session), 'design/page_builder.edit'), str_contains(adminRequest('catalog/category.form&category_id=' . $child . $session), 'design/page_builder')], [true, true]);
$used = static fn (string $scope, int $id): string => value("SELECT COUNT(*) FROM fc_builder_assignment WHERE scope = '" . $scope . "' AND target_id = " . $id);
$before = [$used('category', $child), $used('category', $parent)];
adminRequest('catalog/category.delete' . $session, ['selected' => [$child]]);
check('a deleted category is not in the list of a page any more', [$before, $used('category', $child), $used('category', $parent)], [['1', '1'], '0', '1']);

foreach (sql("SELECT page_id FROM fc_builder_page WHERE kind = 'product'") as $row) {
	adminRequest('design/page_builder.delete&page_id=' . $row['page_id'] . $session, []);
}

check('deleted, nothing is left', [value('SELECT COUNT(*) FROM fc_builder_template'), value('SELECT COUNT(*) FROM fc_builder_assignment'), value("SELECT COUNT(*) FROM fc_builder_page WHERE kind = 'product'")], ['0', '0', '0']);

foreach (['category', 'category_description', 'category_to_store', 'category_path'] as $table) {
	sql('DELETE FROM fc_' . $table . ' WHERE category_id BETWEEN ' . $parent . ' AND ' . ($parent + 3));
}

sql('DELETE FROM fc_product_to_category WHERE product_id = ' . PRODUCT);

foreach ($had as $row) {
	sql('INSERT INTO fc_product_to_category SET product_id = ' . PRODUCT . ', category_id = ' . (int)$row['category_id']);
}

check('and the product has its old page', $same(page()) === $old, true);

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)|Page Builder: block/', $line));
check('no PHP warnings and no failed blocks in the log', array_slice(array_values(array_unique($errors)), 0, 5), []);
