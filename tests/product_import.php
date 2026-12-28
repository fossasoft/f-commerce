<?php
// Catalog > Import and "Export for import", over HTTP the way the page does it, and with php fc. Runs after products.php.

/** One call of the page */
function importPage(string $method, int $id = 0, ?array $post = [], string $more = ''): mixed {
	$answer = adminRequest('catalog/import' . ($method === '' ? '' : '.' . $method) . $GLOBALS['session'] . ($id ? '&product_batch_id=' . $id : '') . $more, $post);

	return $post === null ? $answer : (json_decode($answer, true) ?? ['body' => substr($answer, 0, 300)]);
}

/** Go on until it is ready */
function importWork(int $id): string {
	for ($step = 0; $step < 500; $step++) {
		$answer = importPage('step', $id);

		if (empty($answer['busy'])) {
			break;
		}
	}

	return value('SELECT state FROM fc_product_batch WHERE product_batch_id = ' . $id);
}

/** Send a file and read it */
function importFile(string $name, string $content, int $piece = 1000000): int {
	$id = (int)(importPage('start', 0, ['name' => $name])['product_batch_id'] ?? 0);

	foreach (str_split($content, $piece) as $number => $part) {
		file_put_contents('/tmp/piece', $part);

		$answer = importPage('upload', 0, ['product_batch_id' => $id, 'offset' => $number * $piece, 'total' => strlen($content), 'file' => new CURLFile('/tmp/piece')]);
	}

	importWork($id);

	return $id;
}

/** Columns and rules, preview and run: the results, and what is wrong */
function import(int|string $file, array $rules = [], bool $run = true, array $setting = [], string $name = 'list.csv'): array {
	$id = is_int($file) ? $file : importFile($name, $file);
	$answer = importPage('save', $id, ['setting' => json_encode(['rules' => $rules, 'preview' => 1] + $setting)]);

	if (isset($answer['error'])) {
		return ['id' => $id, 'error' => $answer['error']];
	}

	$state = importWork($id);
	$preview = importRows($id);

	if ($run) {
		$answer = importPage('run', $id);
		$state = isset($answer['error']) ? $answer['error'] : importWork($id);
	}

	return ['id' => $id, 'state' => $state, 'preview' => $preview, 'rows' => importRows($id)];
}

/** Row of the file => result, or the codes of what is wrong */
function importRows(int $id, string $column = 'result'): array {
	$rows = [];

	foreach (sql('SELECT * FROM fc_product_batch_row WHERE product_batch_id = ' . $id . ' ORDER BY `row`, product_batch_row_id') as $row) {
		$rows[] = $row['result'] == 'error' && $column == 'result' ? implode(',', array_column(json_decode($row['message'], true)['errors'] ?? [], 1)) : $row[$column];
	}

	return $rows;
}

function csv(array ...$rows): string {
	return implode("\r\n", array_map(static fn (array $row): string => implode(';', array_map(static fn (string|int|float $cell): string => preg_match('/[;"\n]/', (string)$cell) ? '"' . str_replace('"', '""', $cell) . '"' : (string)$cell, $row)), $rows)) . "\r\n";
}

/** An .xlsx the way Excel writes it: texts in a list of their own, dates as numbers, results of formulas */
function xlsx(string $rows, array $strings = [], array $more = []): string {
	$file = tempnam('/tmp', 'xlsx');
	$zip = new ZipArchive();
	$zip->open($file, ZipArchive::OVERWRITE);
	$main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	foreach ($more + [
		'[Content_Types].xml'        => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>',
		'xl/workbook.xml'            => '<?xml version="1.0"?><workbook xmlns="' . $main . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Notes" sheetId="1" r:id="rId1"/><sheet name="Prices &amp; more" sheetId="2" r:id="rId2"/></sheets></workbook>',
		'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
		'xl/styles.xml'              => '<styleSheet xmlns="' . $main . '"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd\/mm\/yyyy"/></numFmts><cellXfs count="3"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/></cellXfs></styleSheet>',
		'xl/sharedStrings.xml'       => '<sst xmlns="' . $main . '">' . implode('', array_map(static fn (string $text): string => str_starts_with($text, '<') ? '<si>' . $text . '</si>' : '<si><t xml:space="preserve">' . $text . '</t></si>', $strings)) . '</sst>',
		'xl/worksheets/sheet1.xml'   => '<worksheet xmlns="' . $main . '"><sheetData/></worksheet>',
		'xl/worksheets/sheet2.xml'   => '<worksheet xmlns="' . $main . '"><sheetData>' . $rows . '</sheetData></worksheet>'
	] as $name => $content) {
		$zip->addFromString($name, $content);
	}

	$zip->close();
	$content = (string)file_get_contents($file);
	unlink($file);

	return $content;
}

$named = static fn (string $sku): int => (int)value("SELECT pc.product_id FROM fc_product_code pc INNER JOIN fc_product p ON (p.product_id = pc.product_id) WHERE pc.code = 'SKU' AND pc.value = '" . $sku . "' ORDER BY p.master_id LIMIT 1");
$column = static fn (string $sku, string $column): string => value('SELECT `' . $column . '` FROM fc_product WHERE product_id = ' . (int)$named($sku));
$largest = (int)value('SELECT MAX(product_id) FROM fc_product');
sql("DELETE FROM fc_tax_rule WHERE tax_class_id = 990");
sql("DELETE FROM fc_tax_class WHERE tax_class_id = 990");
sql("INSERT INTO fc_tax_class SET tax_class_id = 990, title = 'Import 24%', description = ''");
sql("INSERT INTO fc_geo_zone SET geo_zone_id = 990, name = 'Import', description = ''");
sql("INSERT INTO fc_zone_to_geo_zone SET country_id = (SELECT value FROM fc_setting WHERE `key` = 'config_country_id' AND store_id = 0), zone_id = 0, geo_zone_id = 990");
sql("INSERT INTO fc_tax_rate SET tax_rate_id = 990, geo_zone_id = 990, name = 'Import 24%', rate = 24, type = 'P'");
sql('INSERT INTO fc_tax_rate_to_customer_group SELECT 990, customer_group_id FROM fc_customer_group');
sql("INSERT INTO fc_tax_rule SET tax_class_id = 990, tax_rate_id = 990, based = 'store', priority = 1");
shop('cache', 'flush');

echo "\nImport: a file with everything\n";
$list = csv(
	['Price list 2026'],
	[''],
	['SKU', 'Main', 'Variant', 'Name', 'Description', 'Price', 'Stock', 'Brand', 'Categories', 'Width', 'Sale price', 'Colour', 'Seo url', 'Remarks'],
	['IM-1', '', '', 'Oak table', '<p onclick="x()">Solid <b>oak</b></p><script>alert(1)</script>', '1.249,50', 12, 'Import & Sons', 'Import home > Tables', '80 cm', '999,00', '', '', 'x'],
	['IM-2', '', '', 'Chair; "red"', 'One line' . "\n" . 'and another', '49,90', 5, 'Import & Sons', 'Import home > Chairs; Import home', '', '', '', 'red-chair', ''],
	['IM-3', '', 'Import size: S; Import size: M', 'Shirt', '', '20', '', 'Import & Sons', 'Import home', '', '', '', '', ''],
	['IM-3-S', 'IM-3', 'Import size: S', '', '', '', 3, '', '', '', '', '', '', ''],
	['IM-3-M', 'IM-3', 'Import size: M', '', '', '22,00', 4, '', '', '', '', '', '', '']
);
$columns = ['0' => ['field' => 'code', 'arg' => 'SKU'], '1' => ['field' => 'main'], '2' => ['field' => 'variant'], '3' => ['field' => 'name', 'language' => 'en-gb'], '4' => ['field' => 'description'], '5' => ['field' => 'price'], '6' => ['field' => 'quantity'], '7' => ['field' => 'brand'], '8' => ['field' => 'categories'], '9' => ['field' => 'attribute', 'arg' => 'Import sizes > Width'], '10' => ['field' => 'sale_price'], '12' => ['field' => 'seo_url']];
$id = importFile('Prices ' . "\u{20ac}" . '.csv', $list, 200);
$setting = json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $id), true);
check('it finds the row with the names, the sign between the cells and how numbers are written', [$setting['header'], $setting['reading']['delimiter'], $setting['rules']['decimal'], $setting['rules']['match'], array_column($setting['columns'], 'field')], [3, ';', ',', 'SKU', ['code', 'main', 'variant', 'name', 'description', 'price', 'quantity', 'brand', 'categories', 'width', 'sale_price', 'seo_url']]);
$page = importPage('form', $id, null);
check('the page shows the columns with what is in them', [str_contains($page, '"name":"SKU"'), str_contains($page, 'IM-1'), str_contains($page, '1.249,50'), str_contains($page, '<script>alert')], [true, true, true, false]);
$folder = value('SELECT folder FROM fc_product_batch WHERE product_batch_id = ' . $id);
check('the file cannot be read from the web, and its folder cannot be guessed', [strlen($folder) > 32, is_file('/var/www/html/system/storage/import/' . $folder . '/source'), str_contains((string)@file_get_contents('http://127.0.0.1/system/storage/import/' . $folder . '/source'), 'IM-1')], [true, true, false]);
$got = import($id, ['status' => 'on'], false, ['columns' => $columns, 'fixed' => [['field' => 'tax_class', 'value' => 'Import 24%'], ['field' => 'brand', 'value' => 'Somebody']]]);
check('the preview says that all are new, and saves nothing', [$got['state'] ?? $got, $got['preview'] ?? [], $named('IM-1'), value("SELECT COUNT(*) FROM fc_manufacturer WHERE name LIKE 'Import%'")], ['previewed', ['new', 'new', 'new', 'new', 'new'], 0, '0']);
$page = importPage('form', $id, null);
check('it says what will be added', [str_contains($page, 'Import &amp; Sons'), str_contains($page, 'Import home &gt; Tables'), str_contains($page, 'Import sizes &gt; Width'), str_contains($page, 'onclick="x()"')], [true, true, true, false]);
importPage('run', $id);
check('it is imported, and the file is deleted', [importWork($id), importRows($id), is_dir('/var/www/html/system/storage/import/' . $folder)], ['done', ['new', 'new', 'new', 'new', 'new'], false]);
[$table, $chair, $shirt, $small, $medium] = array_map($named, ['IM-1', 'IM-2', 'IM-3', 'IM-3-S', 'IM-3-M']);
check('prices, stock, brand, tax class and status', sql("SELECT ROUND(p.price, 2) AS price, p.quantity, m.name, p.tax_class_id, p.status FROM fc_product p INNER JOIN fc_manufacturer m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.product_id IN (" . $table . ',' . $chair . ') ORDER BY p.product_id'), [['price' => '1249.50', 'quantity' => '12', 'name' => 'Import &amp; Sons', 'tax_class_id' => '990', 'status' => '1'], ['price' => '49.90', 'quantity' => '5', 'name' => 'Import &amp; Sons', 'tax_class_id' => '990', 'status' => '1']]);
check('programs in a description are taken out', html_entity_decode(value('SELECT description FROM fc_product_description WHERE product_id = ' . $table)), '<p>Solid <b>oak</b></p>');
check('a sale price, an attribute, a tree of categories and an address', [value('SELECT ROUND(price, 2) FROM fc_product_discount WHERE quantity = 1 AND product_id = ' . $table), value('SELECT text FROM fc_product_attribute WHERE product_id = ' . $table), value('SELECT COUNT(*) FROM fc_product_to_category WHERE product_id = ' . $chair), value("SELECT keyword FROM fc_seo_url WHERE `key` = 'product_id' AND value = '" . $chair . "'"), value("SELECT keyword FROM fc_seo_url WHERE `key` = 'product_id' AND value = '" . $table . "'")], ['999.00', '80 cm', '2', 'red-chair', 'oak-table']);
check('variants have their stock, and the rest from their main product', sql('SELECT master_id, quantity, ROUND(price, 2) AS price, tax_class_id FROM fc_product WHERE product_id IN (' . $small . ',' . $medium . ') ORDER BY product_id'), [['master_id' => (string)$shirt, 'quantity' => '3', 'price' => '20.00', 'tax_class_id' => '990'], ['master_id' => (string)$shirt, 'quantity' => '4', 'price' => '22.00', 'tax_class_id' => '990']]);
$page = new Buyer([], 1, $table);
check('somebody can buy one', str_contains($page->post('checkout/cart.list')['body'] ?? '', 'Oak table'), true);

echo "\nImport: changes, and the same file again\n";
$setting = ['columns' => $columns, 'fixed' => [['field' => 'tax_class', 'value' => 'Import 24%'], ['field' => 'brand', 'value' => 'Somebody']]];
$got = import($list, ['status' => 'on'], true, $setting);
check('the same file changes nothing', [$got['state'] ?? $got, $got['rows'] ?? []], ['done', ['same', 'same', 'same', 'same', 'same']]);
$five = [$table, $chair, $shirt, $small, $medium];
$before = whole(...$five);
$history = (int)value('SELECT COUNT(*) FROM fc_product_price_history');
$got = import(csv(['SKU', 'Price', 'Stock'], ['IM-1', '1.300,00', 11], ['IM-2', '49,90', 5], ['IM-3', '21', ''], ['IM-9', '5', 1], ['IM-1', '7', 1], ['', '7', 1], ['IM-3-S', 'cheap', 1]), ['mode' => 'change', 'decimal' => ',']);
check('each row says what happens', [$got['preview'] ?? $got, ($got['preview'] ?? 1) === ($got['rows'] ?? 2)], [['change', 'same', 'change', 'follow', 'skip', 'twice', 'no_value', 'number'], true]);
check('variants without a price of their own follow', [$column('IM-3', 'price'), $column('IM-3-S', 'price'), $column('IM-3-M', 'price')], ['21.0000', '21.0000', '22.0000']);
check('prices are kept for "lowest price of the last 30 days"', (int)value('SELECT COUNT(*) FROM fc_product_price_history') > $history, true);
$changed = $got['id'];
$page = importPage('rows', $changed, null, '&result=change');
check('old and new are shown', [str_contains($page, '<del>1249.50</del>') || str_contains($page, '<del>1249.5</del>'), str_contains($page, '<ins>1300</ins>'), substr_count($page, 'fc-import-row"')], [true, true, 2]);
file_put_contents('/tmp/errors.xlsx', importPage('errors', $changed, null));
$zip = new ZipArchive();
$zip->open('/tmp/errors.xlsx');
$sheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
$zip->close();
check('rows with errors as a file, with what is wrong', [str_contains($sheet, 'IM-3-S'), str_contains($sheet, 'cheap'), str_contains($sheet, 'is not a number'), str_contains($sheet, 'IM-2')], [true, true, true, false]);
$got = import((string)file_get_contents('/tmp/errors.xlsx'), ['mode' => 'change'], false, [], 'errors.xlsx');
check('that file can be imported', count($got['preview'] ?? []), 3);

echo "\nImport: taking it back\n";
sql('UPDATE fc_product SET quantity = quantity - 2 WHERE product_id = ' . $table);
change($shirt, ['price' => 30]);
importPage('undo', $changed);
check('old values come back, sold ones stay sold, and later changes stay', [importWork($changed), $column('IM-1', 'price'), $column('IM-1', 'quantity'), $column('IM-3', 'price'), importRows($changed, 'undo')[0]], ['undone', '1249.5000', '10', '30.0000', 'undone']);
check('it cannot be taken back twice', isset(importPage('undo', $changed)['error']), true);
sql('UPDATE fc_product SET quantity = 12 WHERE product_id = ' . $table);
change($shirt, ['price' => 20]);
$plain = static function (array $data): array {
	array_walk_recursive($data, static function (mixed &$value): void {
		$value = html_entity_decode((string)$value, ENT_QUOTES);
	});

	return $data;
};
check('everything is as it was', $plain(whole(...$five)), $plain($before));
$got = import(csv(['SKU', 'Name', 'Price', 'Description', 'Categories', 'Width', 'Sale price', 'Stock'], ['IM-1', 'Other', '1', 'Other', 'Import other', '1 cm', '', '1'], ['IM-7', 'New', '1', '', '', '', '', '1'], ['IM-8', 'New too', '1', '', '', '', '', '9']), ['empty' => 'clear', 'status' => 'on'], true, ['columns' => ['0' => $columns['0'], '1' => $columns['3'], '2' => $columns['5'], '3' => $columns['4'], '4' => $columns['8'], '5' => $columns['9'], '6' => $columns['10'], '7' => $columns['6']]]);
check('an empty cell can empty the field', [$got['rows'] ?? $got, value('SELECT COUNT(*) FROM fc_product_discount WHERE product_id = ' . $table)], [['change', 'new', 'new'], '0']);
$buyer = (new Buyer([], 1, $named('IM-8')))->checkout('cod.cod');
curl_exec($buyer->pay('cod'));
importPage('undo', $got['id']);
check('new products go, but one that was ordered is switched off', [importWork($got['id']), importRows($got['id'], 'undo'), $named('IM-7'), $column('IM-8', 'status')], ['undone', ['undone', 'undone', 'off'], 0, '0']);
check('all parts are as they were', $plain(whole(...$five)), $plain($before));

echo "\nExport for import\n";
$all = array_map('intval', array_column(sql('SELECT product_id FROM fc_product ORDER BY product_id'), 'product_id'));
sql("UPDATE fc_product_description SET name = '=1+1 Table' WHERE product_id = " . $table);
sql("UPDATE fc_product SET model = '-5' WHERE product_id = " . $chair);
$before = whole(...$all);
$csv = importPage('export', 0, null, '&kind=csv');
check('cells that look like a formula are only text', [str_contains($csv, "'=1+1 Table"), str_contains($csv, "'-5") || preg_match('/(^|[;,])-5[;,]/m', $csv) === 0], [true, true]);

foreach (['csv' => $csv, 'xlsx' => importPage('export', 0, null, '&kind=xlsx')] as $kind => $content) {
	$got = import($content, [], true, [], 'products.' . $kind);
	check($kind . ' of the whole shop, imported again, changes nothing', [$got['state'] ?? $got, array_count_values($got['rows'] ?? [])], ['done', ['same' => count($all)]]);
}

check('really nothing', whole(...$all) === $before, true);
$some = importPage('export', 0, null, '&kind=csv&filter_name=' . rawurlencode('Oak') . '&filter_status=1');
$few = importPage('export', 0, null, '&kind=csv&filter_manufacturer_id=' . value("SELECT manufacturer_id FROM fc_manufacturer WHERE name = 'Import &amp; Sons'"));
check('only the products of the list', [substr_count($some, 'IM-'), str_contains($few, 'IM-1'), str_contains($few, 'IM-3-M'), str_contains($few, 'IM-8')], [0, true, true, false]);
$got = import(importPage('example', 0, null), ['status' => 'off'], true, [], 'example.xlsx');
check('the example file can be imported', [$got['state'] ?? $got, $got['rows'] ?? []], ['done', ['new', 'new', 'new', 'new']]);
check('its main product has the stock of its variants', (int)value("SELECT quantity FROM fc_product WHERE model = 'SHIRT'"), (int)value("SELECT SUM(quantity) FROM fc_product WHERE model IN ('SHIRT-S', 'SHIRT-M')"));
importPage('undo', $got['id']);
importWork($got['id']);
sql("UPDATE fc_product_description SET name = 'Oak table' WHERE product_id = " . $table);
sql("UPDATE fc_product SET model = 'IM-2' WHERE product_id = " . $chair);

echo "\nImport: files of other programs\n";
$greek = csv(['Κωδικός', 'Περιγραφή', 'Τιμή'], ['ΓΡ-1', 'Καρέκλα κήπου', '12,50'], ['ΓΡ-2', 'Τραπέζι ξύλινο', '1.120,00']);
$plan = ['columns' => ['0' => $columns['0'], '1' => $columns['3'], '2' => $columns['5']]];

foreach (['windows-1253' => (string)iconv('UTF-8', 'WINDOWS-1253', $greek), 'utf-8' => "\xef\xbb\xbf" . $greek, 'utf-16le' => "\xff\xfe" . mb_convert_encoding(str_replace(';', "\t", $greek), 'UTF-16LE', 'UTF-8')] as $charset => $content) {
	$id = importFile('greek.csv', $content);
	$reading = json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $id), true)['reading'] ?? [];

	// A shop with no Greek language does not know that a file is Greek: it can be chosen
	if (($reading['charset'] ?? '') != $charset) {
		importPage('save', $id, ['setting' => json_encode(['reading' => ['charset' => $charset, 'delimiter' => ';']])]);
		importWork($id);
	}

	$got = import($id, ['match' => 'SKU', 'decimal' => ','], true, $plan);
	check('Greek in ' . $charset, [value('SELECT name FROM fc_product_description WHERE product_id = ' . $named('ΓΡ-1')), $column('ΓΡ-2', 'price'), $got['rows'] ?? $got], ['Καρέκλα κήπου', '1120.0000', $charset == 'windows-1253' ? ['new', 'new'] : ['same', 'same']]);
}

$content = xlsx('<row r="2"><c r="A2" t="s"><v>0</v></c><c r="B2" t="s"><v>1</v></c><c r="C2" t="s"><v>2</v></c><c r="D2" t="s"><v>3</v></c><c r="E2" t="s"><v>4</v></c><c r="F2" t="s"><v>5</v></c></row><row r="4"><c r="A4" t="s"><v>6</v></c><c r="B4" t="s"><v>7</v></c><c r="C4"><v>0.30000000000000004</v></c><c r="D4" s="1"><v>46388</v></c><c r="E4" t="str"><f>"a"&amp;"b"</f><v>ab</v></c><c r="F4" t="b"><v>1</v></c></row><row><c t="inlineStr"><is><t>IM-1</t></is></c><c/><c><v>1.2495E3</v></c><c t="e"><v>#N/A</v></c></row>', ['SKU', 'Name', 'Price', 'Date available', 'Location', 'Status', '<r><t>00</t></r><r><rPr><b/></rPr><t>77</t></r><rPh sb="0" eb="1"><t>no</t></rPh>', 'Lamp &amp; _x000D_shade']);
$got = import($content, ['status' => 'on'], true, ['reading' => ['sheet' => 1]], 'excel.xlsx');
$id = $got['id'];

if (!isset($got['rows'])) {
	importWork($id);
	$got = import($id, ['status' => 'on']);
}

check('Excel: a second sheet, texts with several looks, dates, formulas and long numbers', [$got['rows'] ?? $got, sql('SELECT ROUND(price, 4) AS price, date_available, location, status FROM fc_product WHERE product_id = ' . $named('0077'))], [['new', 'fault'], [['price' => '0.3000', 'date_available' => '2027-01-01', 'location' => 'ab', 'status' => '1']]]);
$state = static function (int $id): array {
	return array_values(sql('SELECT state, message FROM fc_product_batch WHERE product_batch_id = ' . $id)[0] ?? []);
};
$bomb = tempnam('/tmp', 'zip');
$zip = new ZipArchive();
$zip->open($bomb, ZipArchive::OVERWRITE);
file_put_contents('/tmp/zeros', '<worksheet><sheetData>');
$handle = fopen('/tmp/zeros', 'a');

for ($i = 0; $i < 600; $i++) {
	fwrite($handle, str_repeat(' ', 1048576));
}

fclose($handle);
$zip->addFile('/tmp/zeros', 'xl/worksheets/sheet1.xml');
$zip->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="A" r:id="rId1"/></sheets></workbook>');
$zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships><Relationship Id="rId1" Type="x/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
$zip->close();
unlink('/tmp/zeros');
check('a small file that is huge inside is refused', $state(importFile('bomb.xlsx', (string)file_get_contents($bomb))), ['error', 'large']);
$evil = '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]>';
$id = importFile('evil.xlsx', xlsx('<row><c t="s"><v>0</v></c></row>', [], ['xl/sharedStrings.xml' => $evil . '<sst><si><t>SKU &e;</t></si></sst>']));
check('entities of XML are not followed', [$state($id)[0], str_contains(importPage('form', $id, null), 'root:')], ['error', false]);

foreach (['old.xlsx' => ["\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1" . str_repeat("\0", 600), 'old'], 'broken.xlsx' => ["PK\x03\x04" . random_bytes(500), 'broken'], 'picture.csv' => ["\x89PNG\r\n\x1a\n" . str_repeat("\0\1\2", 300), 'kind'], 'blank.csv' => ["\r\n\r\n", 'empty'], 'quote.csv' => ["SKU;Name\r\nA;\"" . str_repeat('x', 1100000), 'cell:2'], 'long.csv' => ["SKU;Price\r\n" . str_repeat("A;1\r\n", 50050), 'rows']] as $name => [$content, $error]) {
	$id = importFile($name, $content);
	check($name . ' says what is wrong', [$state($id), preg_match('/id="import-error"[^>]*>[^<]{15}/', importPage('form', $id, null))], [['error', $error], 1]);
}

check('other kinds are refused before they are sent', [importPage('start', 0, ['name' => 'a.php'])['error'] ?? '', importPage('start', 0, ['name' => 'a.xls'])['error'] ?? '', importPage('start', 0, ['name' => '../../a.csv'])['product_batch_id'] > 0], ['This is not an Excel or CSV file.', 'This is an old Excel file (.xls), or it has a password. Open it in Excel and save it as .xlsx without a password.', true]);
check('a name with folders is only a name', value('SELECT name FROM fc_product_batch ORDER BY product_batch_id DESC LIMIT 1'), 'a.csv');

echo "\nImport: rules\n";
$got = import(csv(['SKU', 'Price', 'Sale price'], ['IM-1', '124', '62'], ['IM-3', '12.4', '']), ['tax' => 'with', 'percent' => '10', 'round' => '.90', 'decimal' => '.']);
check('prices with VAT, more per cent, and rounded: what the customer sees ends in .90', [$got['rows'] ?? $got, round((float)$column('IM-1', 'price') * 1.24, 2), round((float)value('SELECT price FROM fc_product_discount WHERE quantity = 1 AND product_id = ' . $table) * 1.24, 2), round((float)$column('IM-3', 'price') * 1.24, 2)], [['change', 'change', 'follow'], 136.9, 68.9, 13.9]);
importPage('undo', $got['id']);
importWork($got['id']);
$brand = value("SELECT manufacturer_id FROM fc_manufacturer WHERE name = 'Import &amp; Sons'");
check('products that are not in the file need a brand or a category', isset(import(csv(['SKU', 'Stock'], ['IM-1', '4']), ['rest' => 'stock'], false)['error']), true);
$got = import(csv(['SKU', 'Stock'], ['IM-1', '4'], ['IM-3-S', '']), ['rest' => 'stock', 'brands' => [$brand]]);
check('then only those of the brand get no stock', [$got['rows'] ?? $got, $column('IM-1', 'quantity'), $column('IM-2', 'quantity'), $column('IM-3-S', 'quantity'), $column('IM-3-M', 'quantity'), (int)value('SELECT quantity FROM fc_product WHERE product_id = ' . PRODUCT) > 0], [['missing', 'missing', 'change', 'same'], '4', '0', '3', '0', true]);
importPage('undo', $got['id']);
importWork($got['id']);
check('and get it back', [$column('IM-1', 'quantity'), $column('IM-2', 'quantity'), $column('IM-3-M', 'quantity')], ['12', '5', '4']);
$got = import(csv(['SKU', 'Name', 'Stock'], ['IQ-1', 'From another supplier', '4']), ['rest' => 'stock', 'brands' => [$brand]]);
check('a file with only new products says nothing about the others', [$got['preview'] ?? $got, $got['rows'] ?? [], $column('IM-1', 'quantity'), $column('IM-2', 'quantity')], [['skip', 'new'], ['skip', 'new'], '12', '5']);
importPage('undo', $got['id']);
importWork($got['id']);
$got = import(csv(['SKU', 'Name', 'Brand'], ['IM-20', 'X', 'No such brand'], ['IM-1', 'Y', 'IMPORT & sons']), ['missing' => 'report'], false);
check('a brand that is not there can be reported instead', $got['preview'] ?? $got, ['missing', 'change']);
$got = import(csv(['SKU', 'Related', 'Main picture'], ['IM-1', 'IM-2; IM-3', 'http://127.0.0.1/image/x.png'], ['IM-2', 'NONE-1', '']), ['match' => 'SKU'], true, ['columns' => ['0' => $columns['0'], '1' => ['field' => 'related'], '2' => ['field' => 'image']]]);
check('related products, and no pictures from inside the network', [value('SELECT GROUP_CONCAT(related_id ORDER BY related_id) FROM fc_product_related WHERE product_id = ' . $table), importRows($got['id'], 'message')[0] !== '[]', str_contains(importPage('rows', $got['id'], null, '&result=change'), '127.0.0.1')], [$chair . ',' . $shirt, true, true]);
$caps = static fn (string $sizes): string => csv(['SKU', 'Model', 'Name', 'Options', 'Main product of the variant', 'What the variant is'], ['IO-1', 'IO-1', 'Cap', 'Import cap*: ' . $sizes, '', ''], ['IO-1-L', 'IO-1-L', '', '', 'IO-1', 'Import cap: L']);
$sizes = static fn (): string => value("SELECT GROUP_CONCAT(ovd.name ORDER BY ovd.name) FROM fc_product_option_value pov INNER JOIN fc_option_value_description ovd ON (ovd.option_value_id = pov.option_value_id AND ovd.language_id = 1) WHERE pov.product_id = " . (int)$named('IO-1'));
$got = [import($caps('S; M'), ['status' => 'on'])['rows'] ?? [], $sizes(), import($caps('S; M'))['rows'] ?? [], import($caps('S'))['rows'] ?? [], $sizes()];
check('a list of options does not take away what a variant is made of', $got, [['new', 'new'], 'L,M,S', ['same', 'same'], ['change', 'same'], 'L,S']);

echo "\nImport: options, variants and related products in detail\n";
$tick = api('POST', '/options', ['type' => 'checkbox', 'values' => [['descriptions' => ['en-gb' => ['name' => 'Bow']]], ['descriptions' => ['en-gb' => ['name' => 'Card']]]], 'descriptions' => ['en-gb' => ['name' => 'Import extras']]])[1]['data']['id'] ?? 0;
$box = static fn (string $extras, string $price): string => csv(['SKU', 'Model', 'Name', 'Options', 'Main product of the variant', 'What the variant is', 'Price'], ['IX-1', 'IX-1', 'Gift box', 'Import extras: Bow; Card', '', '', '9'], ['IX-1-A', 'IX-1-A', '', '', 'IX-1', $extras, $price]);
$got = [import($box('Import extras: Bow; Import extras: Card', '11'), ['status' => 'on'])['rows'] ?? [], count(json_decode($column('IX-1-A', 'variant'), true)[value('SELECT product_option_id FROM fc_product_option WHERE product_id = ' . $named('IX-1'))] ?? []), import($box('Import extras: Card; Import extras: Bow', '11'))['rows'] ?? []];
check('a variant with several checkboxes', $got, [['new', 'new'], 2, ['same', 'same']]);
$got = importPage('export', 0, null, '&kind=csv');
check('and in the export', str_contains($got, 'Import extras: Bow; Import extras: Card'), true);
check('but not two sizes', import(csv(['SKU', 'Main product of the variant', 'What the variant is'], ['IO-1-X', 'IO-1', 'Import cap: S; Import cap: L']), [], false)['preview'] ?? [], ['variant']);
$got = import(csv(['SKU', 'Model', 'Main product of the variant', 'What the variant is'], ['IO-1-Q', str_repeat('Q', 65), 'IO-1', 'Import cap: XXL'], ['IO-1-R', 'IO-1-R', 'IO-1', 'Import cap: M'], ['IO-1-T', 'IO-1-T', 'IO-1', 'Import cap: M']));
check('a variant that is left out adds no size to its main product', [$got['rows'] ?? $got, $sizes()], [['length', 'follow', 'new', 'twice'], 'L,M,S']);
importPage('undo', $got['id']);
check('when it is taken back its size goes too', [importWork($got['id']), $sizes(), $named('IO-1-R')], ['undone', 'L,S', 0]);
$got = import(csv(['SKU', 'Model', 'Main product of the variant', 'What the variant is'], ['IO-1-R', 'IO-1-R', 'IO-1', 'Import cap: M']));
$id = $got['id'];
$got = api('POST', '/products/' . $named('IO-1') . '/variants', ['model' => 'IO-1-M2', 'values' => ['Import cap' => 'M']])[0];
api('DELETE', '/products/' . $named('IO-1-R'));
$got = [$got, api('POST', '/products/' . $named('IO-1') . '/variants', ['model' => 'IO-1-M2', 'values' => ['Import cap' => 'M']])[0]];
importPage('undo', $id);
check('but not when somebody made a variant of it since then', [$got, importWork($id), $sizes()], [[422, 201], 'undone', 'L,M,S']);
$got = import(csv(['SKU', 'Name', 'Options', 'Main product of the variant', 'What the variant is', 'Related', 'Price', 'Stock'], ['IY-1', 'Glove', 'Import cap: S {stock 2.9}', '', '', '', 5, 1], ['IY-2', 'Glove', 'Import cap: S {stock 2}', '', '', 'IY-3; IM-1', 5, 1], ['IY-3', 'Scarf', '', '', '', '', 5, 1], ['IY-2-S', 'Small glove', '', 'IY-2', 'Import cap: S', '', '', 1]), [], false);
$page = importPage('rows', $got['id'], null, '&result=new');
check('the preview shows the own name of a variant and related products that come with the file', [$got['preview'] ?? $got, str_contains($page, 'Small glove'), (bool)preg_match('~<ins>IM-1; IY-3</ins>~', $page)], [['whole', 'new', 'new', 'new'], true, true]);
$ties = static fn (): string => value('SELECT GROUP_CONCAT(related_id ORDER BY related_id) FROM fc_product_related WHERE product_id = ' . $GLOBALS['table']);
$got = [import(csv(['SKU', 'Related'], ['IM-1', '']), ['empty' => 'clear', 'match' => 'SKU'], true, ['columns' => ['0' => $columns['0'], '1' => ['field' => 'related', 'when' => 'new']]])['rows'] ?? [], $ties(), import(csv(['SKU', 'Related'], ['IM-1', 'IM-2; NONE-1']))['rows'] ?? [], $ties(), import(csv(['SKU', 'Related'], ['IM-1', 'IM-2']))['rows'] ?? [], $ties()];
check('related products stay when they are for new products only, or when one is not clear', $got, [['same'], $chair . ',' . $shirt, ['same'], $chair . ',' . $shirt, ['change'], (string)$chair]);
sql("INSERT INTO fc_product_code SET product_id = " . $shirt . ", code = 'MPN', value = 'IM-2'");
check('a product that is not clear by its model is written as #number', (bool)preg_match('/(^|[;"])#' . $chair . '[;"]/m', importPage('export', 0, null, '&kind=csv&filter_name=' . rawurlencode('Oak'))), true);
sql("DELETE FROM fc_product_code WHERE product_id = " . $shirt . " AND code = 'MPN'");
api('PATCH', '/products/' . $table, ['related' => [$chair, $shirt]]);
$got = import(csv(['SKU', 'Name', 'Related'], ['IM-1', '', 'IT-1'], ['IT-1', 'Tie', 'IT-2'], ['IT-2', 'Tie two', 'IM-1']));
$tied = $ties() === $named('IT-1') . ',' . $named('IT-2');
api('PATCH', '/products/' . $table, ['related' => [$named('IT-1'), $named('IT-2'), PRODUCT]]);
importPage('undo', $got['id']);
$own = [$chair, $shirt, PRODUCT];
sort($own);
check('taken back: related products as before, also when new ones came for them, and what somebody added stays', [$got['rows'] ?? $got, $tied, importWork($got['id']), $ties(), importRows($got['id'], 'undo')], [['change', 'new', 'new'], true, 'undone', implode(',', $own), ['undone', 'undone', 'undone']]);
api('PATCH', '/products/' . $table, ['related' => [$chair, $shirt]]);

echo "\nImport: taken back in the middle, and changed since\n";
$price = $column('IM-3-S', 'price');
$got = import(csv(['SKU', 'Price', 'Weight'], ['IM-3-S', '33', '3']));
change($small, ['price' => 34, 'location' => 'Shelf']);
importPage('undo', $got['id']);
$own = [importWork($got['id']), importRows($got['id'], 'undo'), $column('IM-3-S', 'price'), array_keys(json_decode($column('IM-3-S', 'override'), true))];
check('what a variant has by itself since then stays its own', [array_slice($own, 0, 3), in_array('price', $own[3], true), in_array('weight', $own[3], true), in_array('location', $own[3], true)], [['undone', ['kept'], '34.0000'], true, false, true]);
api('PATCH', '/products/' . $small, ['follow' => ['price', 'location']]);
check('it follows again', $column('IM-3-S', 'price'), $price);
$got = import(csv(['SKU', 'Stock'], ['IM-1', 30], ['IM-2', 30]));
sql('UPDATE fc_product SET quantity = 5 WHERE product_id = ' . $table);
sql('UPDATE fc_product SET quantity = 28 WHERE product_id = ' . $chair);
importPage('undo', $got['id']);
check('the stock never goes below 0, and that is said', [importWork($got['id']), $column('IM-1', 'quantity'), $column('IM-2', 'quantity'), importRows($got['id'], 'undo')], ['undone', '0', '3', ['kept', 'undone']]);
sql('UPDATE fc_product SET quantity = IF(product_id = ' . $table . ', 12, 5) WHERE product_id IN (' . $table . ',' . $chair . ')');
$id = import(csv(['SKU', 'Price', 'Name'], ['IM-1', '1', ''], ['IM-40', '1', 'Forty']), [], false)['id'];
importPage('run', $id);
importPage('stop', $id);
$page = importPage('form', $id, null);
importPage('undo', $id);
check('stopped before it changed anything: there is nothing to take back', [str_contains($page, 'before it changed anything'), $state($id)[0], $column('IM-1', 'price')], [true, 'ready', '1249.5000']);
$id = import(csv(['SKU', 'Price'], ['IM-1', '7'], ['IM-2', '8']))['id'];
sql("UPDATE fc_product_batch SET state = 'run', position = '{\"phase\":\"done\"}' WHERE product_batch_id = " . $id);
check('it broke off after the last product', [importWork($id), importRows($id)], ['done', ['change', 'change']]);
importPage('undo', $id);
sql("UPDATE fc_product_batch SET state = 'stopped' WHERE product_batch_id = " . $id);
$page = importPage('form', $id, null);
importPage('run', $id);
check('taking it back broke off: to go on is to go on with that', [str_contains($page, 'stopped in the middle'), $state($id)[0], importWork($id), $column('IM-1', 'price')], [true, 'undo', 'undone', '1249.5000']);

echo "\nImport: files that say less than they seem to\n";
$got = import(csv(['SKU', 'Stock'], ['No such', 'product']), ['mode' => 'change', 'rest' => 'stock', 'brands' => [$brand]]);
check('a file in which no product is known changes no others', [$got['rows'] ?? $got, $column('IM-1', 'quantity')], [['skip', 'skip'], '12']);
$id = importFile('formula.xlsx', xlsx('<row><c t="s"><v>0</v></c><c t="s"><v>1</v></c></row><row><c t="inlineStr"><is><t>IM-1</t></is></c><c><f>1+1</f><v></v></c></row><row><c t="inlineStr"><is><t>IM-2</t></is></c><c t="str"><f>""</f><v></v></c></row>', ['SKU', 'Price']));
importPage('save', $id, ['setting' => json_encode(['reading' => ['sheet' => 1]])]);
importWork($id);
$got = import($id, ['empty' => 'clear'], false);
check('a formula that nobody worked out is not an empty cell', $got['preview'] ?? $got, ['formula', 'same']);
sql('INSERT INTO fc_product_discount SET product_id = ' . $chair . ', customer_group_id = ' . value("SELECT value FROM fc_setting WHERE `key` = 'config_customer_group_id' AND store_id = 0") . ", quantity = 1, priority = 1, price = 0, type = 'F', special = 1, date_start = '0000-00-00', date_end = '0000-00-00'");
sql("UPDATE fc_product_description SET name = 'Chair _x0041_ _x000D_' WHERE product_id = " . $chair);
$before = whole($chair);

foreach (['csv', 'xlsx'] as $kind) {
	$got = import(importPage('export', 0, null, '&kind=' . $kind), [], true, [], 'all.' . $kind);
	check('a sale price of 0 and letters that Excel writes another way, as ' . $kind, [array_unique($got['rows'] ?? [$got]), whole($chair) === $before], [['same'], true]);
}

sql('DELETE FROM fc_product_discount WHERE product_id = ' . $chair);
sql("UPDATE fc_product_description SET name = 'Chair; &quot;red&quot;' WHERE product_id = " . $chair);

foreach (['cells', 'charset', 'reader'] as $class) {
	require_once '/var/www/html/system/library/import/' . $class . '.php';
}

@mkdir('/tmp/reading');
file_put_contents('/tmp/reading/source', "SKU;Price\n" . implode('', array_map(static fn (int $i): string => 'R-' . $i . ";1\n", range(1, 1200))));
$reader = new \Fcommerce\System\Library\Import\Reader('/tmp/reading');
$setting = $reader->look();

for ($place = [], $step = 0; ($place['phase'] ?? '') != 'done' && $step < 20; $step++) {
	// Each step runs, breaks off before it is saved where it was, and runs again
	$reader->read($setting, $place, 0.0);
	$place = $reader->read($setting, $place, 0.0);
}

check('a step of reading that breaks off is not read twice', [$place['rows'] ?? 0, count(file('/tmp/reading/rows')), count(array_unique(file('/tmp/reading/rows')))], [1201, 1201, 1201]);
exec('rm -rf /tmp/reading');

echo "\nImport: taken back after somebody went on with the products\n";
/** Send something, do the task while it waits, and give back the answer */
$meanwhile = static function (CurlHandle $curl, callable $task): string {
	$all = curl_multi_init();
	curl_multi_add_handle($all, $curl);

	for ($end = microtime(true) + 1; microtime(true) < $end; usleep(20000)) {
		curl_multi_exec($all, $busy);
	}

	$task();

	do {
		curl_multi_exec($all, $busy);
		curl_multi_select($all, 0.1);
	} while ($busy);

	return (string)curl_multi_getcontent($curl);
};
$send = static function (string $route, array $post = []) use ($session): CurlHandle {
	$curl = curl_init('http://127.0.0.1/admin/index.php?route=' . $route . $session);
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 admin operations test', CURLOPT_COOKIE => 'FCSESSID=' . value("SELECT session_id FROM fc_session WHERE data LIKE '%user_token%' ORDER BY expire DESC LIMIT 1"), CURLOPT_POSTFIELDS => $post ? http_build_query($post) : '']);

	return $curl;
};
$back = static function (int $id): array {
	importPage('undo', $id);

	return [importWork($id), importRows($id, 'undo')];
};
$got = import(csv(['SKU', 'Name', 'Price'], ['IZ-1', 'Untouched', 1], ['IZ-2', 'Edited', 1], ['IZ-3', 'Edited too', 1]), ['status' => 'on']);
sleep(1);
change($named('IZ-2'), ['price' => 2]);
sql("UPDATE fc_product_batch SET state = 'stopped' WHERE product_batch_id = " . $got['id']);
sql("UPDATE fc_product SET date_modified = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE product_id = " . $named('IZ-3'));
api('PATCH', '/products/' . $named('IZ-3'), ['price' => 3]);
sql("UPDATE fc_product SET date_modified = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE product_id = " . $named('IZ-3'));
check('new products that somebody changed since then are switched off, also when it was not finished', [$back($got['id']), $named('IZ-1'), $column('IZ-2', 'status'), $column('IZ-2', 'price'), $column('IZ-3', 'status')], [['undone', ['undone', 'off', 'off']], 0, '0', '2.0000', '0']);

$got = import(csv(['SKU', 'Name', 'Price'], ['IZ-5', 'Edited at once', 1]), ['status' => 'on']);
api('PATCH', '/products/' . $named('IZ-5'), ['price' => 4]);
sql('UPDATE fc_product_batch SET date_modified = (SELECT date_modified FROM fc_product WHERE product_id = ' . $named('IZ-5') . ') WHERE product_batch_id = ' . $got['id']);
check('also one that was changed in the second in which the import finished', [$back($got['id']), $column('IZ-5', 'price')], [['undone', ['off']], '4.0000']);

$got = import(csv(['SKU', 'Name', 'Price'], ['IM-1', '', 77], ['IZ-4', 'With a document', 1]));
$paper = 'manual.pdf.' . str_repeat('a', 32);
@mkdir('/var/www/html/system/storage/download/product', 0755, true);
file_put_contents('/var/www/html/system/storage/download/product/' . $paper, '%PDF');
sql('INSERT INTO fc_product_document SET product_id = ' . $named('IZ-4') . ", language_id = 0, name = 'Manual', filename = '" . $paper . "', sort_order = 0");
sql('CREATE TRIGGER fc_stop BEFORE UPDATE ON fc_product FOR EACH ROW IF NEW.product_id = ' . $table . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'; END IF");
$first = $back($got['id'])[0];
$there = [is_file('/var/www/html/system/storage/download/product/' . $paper), $named('IZ-4') > 0];
sql('DROP TRIGGER fc_stop');
importPage('run', $got['id']);
clearstatcache();
check('a document stays when the product is not deleted after all, and goes with it', [$first, $there, importWork($got['id']), is_file('/var/www/html/system/storage/download/product/' . $paper), $named('IZ-4')], ['stopped', [true, true], 'undone', false, 0]);

$got = import(csv(['SKU', 'Price'], ['IM-1', '7']))['id'];
sql("UPDATE fc_product_batch SET state = 'stopped', position = '{\"undo\":1,\"phase\":\"done\"}' WHERE product_batch_id = " . $got);
importPage('run', $got);
check('taking it back broke off after the last product: it is not an import again', [$state($got)[0], importWork($got), $column('IM-1', 'price')], ['undo', 'undone', '1249.5000']);

$got = import(csv(['SKU', 'Price'], ['IM-3-S', '15']))['id'];
change($shirt, ['price' => 25]);
$first = $back($got);
check('a variant that follows its main product again gets the price that has now', [$first, $column('IM-3-S', 'price'), isset(json_decode($column('IM-3-S', 'override') ?: '[]', true)['price'])], [['undone', ['undone']], '25.0000', false]);
change($shirt, ['price' => 20]);

$wide = api('POST', '/attributes', ['name' => 'Import cloth', 'group_id' => (int)value('SELECT attribute_group_id FROM fc_attribute_group LIMIT 1')])[1]['data']['id'] ?? 0;
$cloth = static fn (string $text): array => ['attributes' => [['attribute_id' => $wide, 'text' => $text]]];
change($shirt, $cloth('Wool'));
$got = import(csv(['SKU', 'Width'], ['IM-3-S', '5 cm']), [], true, ['columns' => ['0' => $columns['0'], '1' => ['field' => 'attribute', 'arg' => 'Import sizes > Width']]])['id'];
change($small, ['attributes' => [['attribute' => 'Import sizes > Width', 'text' => '5 cm'], ...$cloth('Silk')['attributes']]]);
$back($got);
change($shirt, $cloth('Cotton'));
check('an attribute that somebody gave a variant since then stays its own', value('SELECT text FROM fc_product_attribute WHERE language_id = 1 AND attribute_id = ' . $wide . ' AND product_id = ' . $small), 'Silk');
api('PATCH', '/products/' . $small, ['follow' => ['attributes']]);
change($shirt, ['attributes' => []]);
api('DELETE', '/attributes/' . $wide);

$got = import(csv(['SKU', 'Name', 'Options'], ['IZ-5', 'Lamp', 'Import lamp: Red; Blue']))['id'];
$next = import(csv(['SKU', 'Options'], ['IZ-5', 'Import lamp: Red']))['id'];
sql("DELETE ov, ovd FROM fc_option_value ov INNER JOIN fc_option_value_description ovd ON (ovd.option_value_id = ov.option_value_id) WHERE ov.option_value_id IN (SELECT option_value_id FROM (SELECT option_value_id FROM fc_option_value_description WHERE name = 'Blue' AND option_id = (SELECT MAX(option_id) FROM fc_option_description WHERE name = 'Import lamp')) x)");
check('a value that is not in the shop any more does not come back', [$back($next), value('SELECT COUNT(*) FROM fc_product_option_value pov LEFT JOIN fc_option_value ov ON (ov.option_value_id = pov.option_value_id) WHERE ov.option_value_id IS NULL AND pov.product_id = ' . $named('IZ-5')), value('SELECT COUNT(*) FROM fc_product_option_value WHERE product_id = ' . $named('IZ-5'))], [['undone', ['kept']], '0', '1']);
$back($got);

$got = import(csv(['SKU', 'Stock'], ['IM-1', 30]))['id'];
sql('UPDATE fc_product SET quantity = -1 WHERE product_id = ' . $table);
check('a stock below 0 does not get lower', [$back($got), $column('IM-1', 'quantity')], [['undone', ['kept']], '-1']);
sql('UPDATE fc_product SET quantity = 12 WHERE product_id = ' . $table);

change($table, ['safety' => ['descriptions' => ['en-gb' => ['warning' => 'Hot']]]]);
$got = import(csv(['SKU', 'Warning'], ['IM-1', '']), ['empty' => 'clear'], true, ['columns' => ['0' => $columns['0'], '1' => ['field' => 'warning_text', 'language' => 'en-gb']]])['id'];
$none = value('SELECT COUNT(*) FROM fc_product_safety_description WHERE product_id = ' . $table);
check('a warning that was emptied comes back', [$none, $back($got), value('SELECT warning FROM fc_product_safety_description WHERE product_id = ' . $table)], ['0', ['undone', ['undone']], 'Hot']);
change($table, ['safety' => ['descriptions' => ['en-gb' => ['warning' => '']]]]);

echo "\nImport: several at the same moment\n";
$got = import(csv(['SKU', 'Name', 'Options'], ['IZ-6', 'Cup', 'Import cup: S; M; L']), ['status' => 'on'])['id'];
$cup = $named('IZ-6');
$cups = array_column(sql("SELECT pov.product_option_value_id AS id, ovd.name FROM fc_product_option_value pov INNER JOIN fc_option_value_description ovd ON (ovd.option_value_id = pov.option_value_id AND ovd.language_id = 1) WHERE pov.product_id = " . $cup), 'id', 'name');
$option_id = value('SELECT product_option_id FROM fc_product_option WHERE product_id = ' . $cup);
$add = static function (string $size) use ($cup, $cups, $option_id): void {
	sql("INSERT INTO fc_product (master_id, model, variant, override, date_added, date_modified, date_available, contents_unit, location, image) VALUES (" . $cup . ", 'IZ-6-" . $size . "', '{\"" . $option_id . "\":\"" . $cups[$size] . "\"}', '', NOW(), NOW(), NOW(), '', '', '')");
	sql('COMMIT');
};
$names = static fn (): string => value('SELECT GROUP_CONCAT(ovd.name ORDER BY ovd.name) FROM fc_product_option_value pov INNER JOIN fc_option_value_description ovd ON (ovd.option_value_id = pov.option_value_id AND ovd.language_id = 1) WHERE pov.product_id = ' . $cup);
$next = import(csv(['SKU', 'Options'], ['IZ-6', 'Import cup: S; M']), [], false)['id'];
importPage('run', $next);
importPage('step', $next);
importPage('undo', $next);
importWork($next);
$next = import(csv(['SKU', 'Options'], ['IZ-6', 'Import cup: S; M']), [], false)['id'];
importPage('run', $next);
sql('START TRANSACTION');
sql('SELECT * FROM fc_product WHERE product_id = ' . $cup . ' FOR UPDATE');
$meanwhile($send('catalog/import.step&product_batch_id=' . $next), static fn () => $add('L'));
importWork($next);
check('a variant that is added while the import waits for the product keeps its size', $names(), 'L,M,S');
$row = sql('SELECT * FROM fc_product WHERE product_id = ' . $cup)[0];
$rows = sql('SELECT * FROM fc_product_option_value WHERE product_id = ' . $cup . ' AND product_option_value_id != ' . $cups['M']);
$form = ['product_id' => $cup, 'image' => '', 'product_store' => [0], 'product_description' => [1 => ['name' => 'Cup', 'description' => '', 'tag' => '', 'meta_title' => 'Cup', 'meta_description' => '', 'meta_keyword' => '']], 'product_seo_url' => [0 => [1 => 'cup-form']], 'product_option' => [['product_option_id' => $option_id, 'option_id' => $rows[0]['option_id'], 'name' => 'Import cup', 'type' => 'select', 'required' => 0, 'product_option_value' => $rows]]] + array_diff_key($row, ['variant' => 1, 'override' => 1]);
sql('START TRANSACTION');
sql('SELECT * FROM fc_product WHERE product_id = ' . $cup . ' FOR UPDATE');
$answer = $meanwhile($send('catalog/product.save', $form), static fn () => $add('M'));
check('and the product form does not take it away either', [str_contains($answer, 'IZ-6-M'), $names()], [true, 'L,M,S']);

foreach (sql('SELECT product_id FROM fc_product WHERE master_id = ' . $cup) as $row) {
	api('DELETE', '/products/' . $row['product_id']);
}

$name = static fn (int $id): string => 'fc_import_' . substr(hash('sha256', DB_DATABASE . DB_PREFIX), 0, 16) . ($id ? '_' . $id : '');
$id = (int)importPage('start', 0, ['name' => 'twice.csv'])['product_batch_id'];
$folder = '/var/www/html/system/storage/import/' . value('SELECT folder FROM fc_product_batch WHERE product_batch_id = ' . $id) . '/source';
file_put_contents('/tmp/piece', str_repeat('x', 900000));
together(array_map(static function () use ($session, $id): CurlHandle {
	$curl = curl_init('http://127.0.0.1/admin/index.php?route=catalog/import.upload' . $session);
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 admin operations test', CURLOPT_COOKIE => 'FCSESSID=' . value("SELECT session_id FROM fc_session WHERE data LIKE '%user_token%' ORDER BY expire DESC LIMIT 1"), CURLOPT_POSTFIELDS => ['product_batch_id' => $id, 'offset' => 0, 'total' => 1800000, 'file' => new CURLFile('/tmp/piece')]]);

	return $curl;
}, range(1, 8)));
clearstatcache();
check('the same piece of a file that comes eight times is there once', is_file($folder) ? filesize($folder) : 0, 900000);
importPage('delete', 0, ['product_batch_id' => $id]);

$id = import(csv(['SKU', 'Price'], ['IM-1', '7']), [], false)['id'];
sql("UPDATE fc_product_batch SET date_modified = DATE_SUB(NOW(), INTERVAL 3 DAY) WHERE product_batch_id = " . $id);
sql("SELECT GET_LOCK('" . $name($id) . "', 5)");
shop('cron', 'run', 'import');
$there = $state($id)[0] ?? '';
sql("SELECT RELEASE_LOCK('" . $name($id) . "')");
check('what somebody goes on with right now is not old', $there, 'previewed');

echo "\nImport: more that a file says\n";
$got = import(csv(['SKU', 'Stock', 'Options'], ['IM-1', '3000000000', ''], ['IM-2', '5', 'Import cap: S {stock 3000000000}']), [], false);
check('numbers that the shop cannot keep', $got['preview'] ?? $got, ['high', 'high']);
change($table, ['discounts' => [['quantity' => 5, 'priority' => 0, 'price' => 3, 'customer_group_id' => (int)value('SELECT MAX(customer_group_id) FROM fc_customer_group')]]]);
check('a discount with priority 0 keeps it', [array_unique(import(importPage('export', 0, null, '&kind=csv&filter_name=' . rawurlencode('Oak')))['rows'] ?? []), value('SELECT priority FROM fc_product_discount WHERE product_id = ' . $table)], [['same'], '0']);
change($table, ['discounts' => []]);
$got = import(csv(['Model', 'SKU', 'Name', 'Related'], ['BLUE-I', 'IZ-7', 'Blue', ''], ['GREEN-I', 'IZ-8', 'Green', 'iz-7']), ['match' => 'model'], false);
check('the preview finds a product that comes with the file by its SKU too', [$got['preview'] ?? $got, str_contains(implode('', importRows($got['id'], 'message')), 'no_related'), str_contains(importRows($got['id'], 'after')[1] ?? '', 'related_new')], [['new', 'new'], false, true]);
$tie = static function (int $between) use ($table, $chair, $ties): array {
	api('PATCH', '/products/' . $table, ['related' => []]);
	$got = import(csv(['SKU', 'Related'], ['IM-1', 'IM-2'], ...array_map(static fn (int $i): array => ['Nothing ' . $i, ''], $between ? range(1, $between) : []), ...[['IM-2', '']]), ['empty' => 'clear', 'match' => 'SKU']);
	$after = $ties();
	importPage('undo', $got['id']);
	importWork($got['id']);

	return [$after, $got['rows'] === $got['preview'], $ties()];
};
check('a link that one of two rows wants is there, however the file is cut', [$tie(0), $tie(1100)], [[(string)$chair, true, ''], [(string)$chair, true, '']]);
api('PATCH', '/products/' . $table, ['related' => [$chair, $shirt]]);
$got = import(csv(['SKU', 'Related'], ['IM-1', 'IM-3'], ['IM-2', '']), ['empty' => 'clear']);
check('and one that nobody wants goes', [$got['rows'] ?? $got, $ties()], [['change', 'change'], (string)$shirt]);
$back($got['id']);
check('until it is taken back', $ties(), $chair . ',' . $shirt);

echo "\nImport: profiles\n";
$id = importFile('supplier.csv', csv(['Code', 'What', 'How much'], ['IM-1', 'Oak table', '1249.5'], ['IM-2', 'Chair', '60']));
$answer = importPage('keep', $id, ['name' => 'Supplier <A>', 'setting' => json_encode(['columns' => ['0' => $columns['0'], '1' => ['field' => 'name', 'when' => 'new'], '2' => $columns['5']], 'rules' => ['match' => 'SKU', 'percent' => 5]])]);
$id = importFile('next month.csv', csv(['How much', 'Code', 'What', 'New column'], ['1249.5', 'IM-1', 'Oak table', ''], ['60', 'IM-2', 'Chair', '']));
$setting = json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $id), true);
check('a file with the same columns uses it by itself, wherever they are', [$answer['success'] ?? $answer, $setting['profile'], array_map(static fn (array $column): string => $column['field'] . $column['when'], $setting['columns']), (int)$setting['rules']['percent']], ['Saved.', 'Supplier <A>', ['price', 'code', 'namenew'], 5]);
check('its name does no harm on the page', [str_contains(importPage('', 0, null), 'Supplier &lt;A&gt;'), str_contains(importPage('form', $id, null), 'Supplier <A>')], [true, false]);
$got = import($id, $setting['rules']);
check('a field for new products only', [$got['rows'] ?? $got, value('SELECT name FROM fc_product_description WHERE product_id = ' . $chair), $column('IM-2', 'price')], [['change', 'change'], 'Chair; &quot;red&quot;', '63.0000']);
file_put_contents('/tmp/supplier.csv', csv(['Code', 'What', 'How much'], ['IM-2', 'Chair', '70']));
$own = importFile('own.csv', csv(['Code', 'What', 'How much', 'Brand', 'Stock'], ['IM-2', 'Chair', '49.9', 'Import & Sons', 5]));
check('not for a file that has more columns that are known', json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $own), true)['profile'], '');
$bare = importFile('bare.csv', csv(['IM-2', '71'], ['IM-1', '72']));
importPage('keep', $bare, ['name' => 'Bare', 'setting' => json_encode(['header' => 0, 'columns' => ['0' => $columns['0'], '1' => $columns['5']], 'rules' => ['match' => 'SKU']])]);
file_put_contents('/tmp/bare.csv', csv(['IM-2', 'Price'], ['IM-1', '1.5']));
check('a profile knows that its files have no names of columns', [str_contains(shop('product', 'import', '/tmp/bare.csv', '--profile=Bare', '--dry-run', '--format=json'), '"Price\" is not a number')], [true]);
check('the command line does the same with nobody there', [str_contains(shop('product', 'import', '/tmp/supplier.csv', '--profile=Supplier <A>'), '1'), $column('IM-2', 'price')], [true, '73.5000']);
$id = importFile('export.csv', importPage('export', 0, null, '&kind=csv'));
$places = array_column(array_map(static fn (string $place, array $column): array => [$column['field'], $place], array_keys($setting = json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $id), true)['columns']), $setting), 1, 0);
importPage('keep', $id, ['name' => 'Whole export', 'setting' => json_encode(['columns' => [$places['id'] => ['field' => 'id'], $places['price'] => ['field' => 'price']], 'rules' => ['match' => 'id', 'percent' => 24]])]);
$id = importFile('export 2.csv', importPage('export', 0, null, '&kind=csv'));
check('a profile that changes prices is not used by itself for a file of the shop', json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $id), true)['profile'], '');
$sheet = [['Code', 'What', 'How much', 'Extra'], ['', 'Some words', '', ''], ['Code', 'What', 'How much', 'Extra'], ['IM-1', 'Oak table', '1', '']];
$id = importFile('third.csv', csv(...$sheet));
importPage('keep', $id, ['name' => 'Third row', 'setting' => json_encode(['header' => 3, 'columns' => ['0' => $columns['0'], '1' => $columns['3'], '2' => $columns['5'], '3' => ['field' => 'location']], 'rules' => ['match' => 'SKU']])]);
$third = (int)value("SELECT import_profile_id FROM fc_import_profile WHERE name = 'Third row'");
$id = importFile('third again.csv', csv(...$sheet));
importPage('use', $id, ['import_profile_id' => $third]);
check('the row with the names is the one that was chosen, also when another one has the same words', json_decode(value('SELECT setting FROM fc_product_batch WHERE product_batch_id = ' . $id), true)['header'], 3);
sql("SELECT GET_LOCK('" . $name($id) . "', 5)");
$answer = $meanwhile($send('catalog/import.use&product_batch_id=' . $id, ['import_profile_id' => $third]), static function () use ($id, $name): void {
	sql("UPDATE fc_product_batch SET state = 'run', position = '{\"phase\":\"products\",\"offset\":5}' WHERE product_batch_id = " . $id);
	sql("SELECT RELEASE_LOCK('" . $name($id) . "')");
});
check('a profile does not change an import that has just started', [isset(json_decode($answer, true)['error']), $state($id)[0], str_contains(value('SELECT position FROM fc_product_batch WHERE product_batch_id = ' . $id), 'products')], [true, 'run', true]);
sql("UPDATE fc_product_batch SET state = 'ready' WHERE product_batch_id = " . $id);

echo "\nImport: stopped, two at once, and who may\n";
$many = [['SKU', 'Name', 'Price', 'Stock']];

for ($i = 1; $i <= 3000; $i++) {
	$many[] = ['IB-' . $i, 'Bulk ' . $i, $i / 100, $i % 50];
}

@mkdir('/var/www/html/extension/listen/admin/controller/event', 0755, true);
file_put_contents('/var/www/html/extension/listen/admin/controller/event/listen.php', '<?php namespace Fcommerce\Admin\Controller\Extension\Listen\Event; class Listen extends \Fcommerce\System\Engine\Controller {
	public function saved(string &$route, array &$args): void { if (is_file("/tmp/die")) { unlink("/tmp/die"); posix_kill(getmypid(), 9); } }
	public function fields(string &$route, array &$args): void { $args[0]["shelf"] = ["group" => "other", "label" => "Shelf of the shop"]; }
	public function check(string &$route, array &$args): void { file_put_contents("/tmp/checked.txt", json_encode(array_map(static fn(mixed $arg): string => gettype($arg), $args)) . "\n", FILE_APPEND); foreach ($args[0] as $number => $row) { if (($row["values"]["shelf"] ?? "") == "none") { $args[1][$number] = "No such shelf"; } } }
	public function kinds(string &$route, array &$args): void { $args[0][] = "xml"; }
	public function file(string &$route, array &$args): void { if (str_ends_with($args[1], ".xml")) { $rows = ["SKU;Price"]; foreach (simplexml_load_file($args[0])->item as $item) { $rows[] = $item["code"] . ";" . $item; } file_put_contents($args[0], implode("\n", $rows)); } }
}');
sql("INSERT INTO fc_extension_install SET extension_id = 0, extension_download_id = 0, name = 'listen', description = '', code = 'listen', version = '1', author = '', link = '', status = 1, date_added = NOW()");
sql("INSERT INTO fc_event (code, description, `trigger`, action, status, sort_order) VALUES ('listen', '', 'admin/import/saved', 'extension/listen/event/listen.saved', 1, 0), ('listen', '', 'admin/import/fields', 'extension/listen/event/listen.fields', 1, 0), ('listen', '', 'admin/import/check', 'extension/listen/event/listen.check', 1, 0), ('listen', '', 'admin/import/kinds', 'extension/listen/event/listen.kinds', 1, 0), ('listen', '', 'admin/import/file', 'extension/listen/event/listen.file', 1, 0)");
shop('cache', 'flush');
$big = importFile('bulk.csv', csv(...$many));
$got = import($big, ['match' => 'SKU', 'status' => 'on', 'decimal' => '.'], false);
check('3000 rows', array_count_values($got['preview'] ?? []), ['new' => 3000]);
importPage('run', $big);
touch('/tmp/die');
importPage('step', $big);
$count = static fn (): int => (int)value("SELECT COUNT(*) FROM fc_product WHERE model LIKE 'IB-%'");
$left = $count();
check('the server stops in the middle: what was not finished is not there', [is_file('/tmp/die'), $left < 3000, (int)value("SELECT COUNT(*) FROM fc_product_batch_row WHERE product_id > 0 AND product_batch_id = " . $big) === $left], [false, true, true]);
$other = importFile('other.csv', csv(['SKU', 'Price'], ['IM-1', '5']));
check('another import waits', [importPage('save', $other, ['setting' => json_encode(['preview' => 1])])['error'] ?? '', importWork($other), str_contains(importPage('run', $other)['error'] ?? '', 'bulk.csv')], ['', 'previewed', true]);
importPage('stop', $big);
check('it can be stopped, and says so', [value('SELECT state FROM fc_product_batch WHERE product_batch_id = ' . $big), str_contains(importPage('form', $big, null), 'You can go on where it stopped')], ['stopped', true]);
importPage('run', $big);
$step = static function (string $method = 'step', int $id = 0, array $post = []) use ($big, $session): CurlHandle {
	$curl = curl_init('http://127.0.0.1/admin/index.php?route=catalog/import.' . $method . '&product_batch_id=' . ($id ?: $big) . $session);
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 admin operations test', CURLOPT_COOKIE => 'FCSESSID=' . value("SELECT session_id FROM fc_session WHERE data LIKE '%user_token%' ORDER BY expire DESC LIMIT 1"), CURLOPT_POSTFIELDS => $post ? http_build_query($post) : '']);

	return $curl;
};
together([$step(), $step(), $step()]);
check('two windows do not import twice', [importWork($big), $count(), value("SELECT COUNT(DISTINCT model) FROM fc_product WHERE model LIKE 'IB-%'"), value("SELECT ROUND(SUM(price), 2) FROM fc_product WHERE model LIKE 'IB-%'"), value("SELECT SUM(quantity) FROM fc_product WHERE model LIKE 'IB-%'")], ['done', 3000, '3000', '45015.00', '73500']);
check('extensions hear of each part', str_contains((string)@file_get_contents('/tmp/checked.txt'), 'array'), true);
check('and can add fields and kinds of files', [str_contains(importPage('form', $other, null, '&edit=1'), 'Shelf of the shop'), importRows(import('<list><item code="IM-1">1250</item><item code="IB-1">2</item></list>', [], false, [], 'list.xml')['id'])], [true, ['change', 'change']]);
$got = import(csv(['SKU', 'Main', 'Variant', 'Shelf'], ['IO-1-Z', 'IO-1', 'Import cap: XXXL', 'none'], ['IO-1-M3', 'IO-1', 'Import cap: XS', 'B4']), [], true, ['columns' => ['0' => $columns['0'], '1' => ['field' => 'main'], '2' => ['field' => 'variant'], '3' => ['field' => 'shelf']]]);
check('a variant that an extension does not want gives its main product no size', [$got['rows'] ?? $got, $sizes()], [['text', 'follow', 'new'], 'L,M,S,XS']);
importPage('undo', $got['id']);
importWork($got['id']);
importPage('undo', $big);
check('3000 are taken back', [importWork($big), $count()], ['undone', 0]);
$twins = [import(csv(['SKU', 'Price'], ['IM-1', '6']), [], false)['id'], import(csv(['SKU', 'Price'], ['IM-1', '6.5']), [], false)['id']];
together([$step('run', $twins[0]), $step('run', $twins[1])]);
check('two that start at the same moment: one of them waits', array_diff(['previewed', 'run'], array_map(static fn (int $id): string => $state($id)[0], $twins)), []);
array_map('importWork', $twins);

foreach ($twins as $id) {
	importPage('undo', $id);
	importWork($id);
}

$id = import(importFile('changed.csv', csv(...$many)), [], false)['id'];
importPage('save', $id, ['setting' => json_encode(['preview' => 1])]);
together([$step('step', $id), $step('save', $id, ['setting' => json_encode(['rules' => ['status' => 'on', 'percent' => 100], 'preview' => 1])])]);
check('new settings while the preview goes on: it is made again with them', [importWork($id), value('SELECT COUNT(*) FROM fc_product_batch_row WHERE product_batch_id = ' . $id), str_contains(value('SELECT after FROM fc_product_batch_row WHERE `row` = 50 AND product_batch_id = ' . $id), '0.98')], ['previewed', '3000', true]);
sql("DELETE FROM fc_event WHERE code = 'listen'");
sql("DELETE FROM fc_extension_install WHERE code = 'listen'");
exec('rm -rf /var/www/html/extension/listen');
shop('cache', 'flush');

$rights = value('SELECT permission FROM fc_user_group WHERE user_group_id = 1');
$without = static function (string ...$routes) use ($rights): void {
	$permission = json_decode($rights, true);
	$permission['modify'] = array_values(array_diff($permission['modify'], $routes));
	sql("UPDATE fc_user_group SET permission = '" . $GLOBALS['db']->real_escape_string((string)json_encode($permission)) . "' WHERE user_group_id = 1");
	shop('cache', 'flush');
};
$ready = import(csv(['SKU', 'Name', 'Brand'], ['IM-30', 'Thirty', 'Fresh brand']), [], false)['id'];
$without('catalog/manufacturer');
$got = import(csv(['SKU', 'Name', 'Brand'], ['IM-31', 'New', 'Unseen brand'], ['IM-32', 'New', 'Import & Sons']), [], false);
check('who may not add brands cannot do it with a file', [$got['preview'] ?? $got, str_contains(importPage('form', $got['id'], null, '&edit=1'), 'You do not have the right to add: Brands')], [['no_right', 'new'], true]);
importPage('run', $ready);
check('not even with the preview of somebody who may', [importWork($ready), importRows($ready), value("SELECT COUNT(*) FROM fc_manufacturer WHERE name = 'Fresh brand'")], ['done', ['no_right'], '0']);

foreach (['catalog/product', 'catalog/import'] as $route) {
	$without($route);
	$answers = array_map(static fn (string $method): bool => isset(importPage($method, $other, ['name' => 'a.csv', 'setting' => '{}'])['error']), ['start', 'upload', 'step', 'save', 'run', 'stop', 'undo', 'delete', 'keep', 'use', 'forget']);
	check('without the right to change ' . $route . ' nothing can be done', array_unique($answers), [true]);
}

sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string($rights) . "' WHERE user_group_id = 1");
shop('feature', 'off', 'product_import');
check('switched off, it is not there', [str_contains(importPage('', 0, null), 'import-drop'), str_contains(adminRequest('common/dashboard' . $session), 'route=catalog/import&')], [false, false]);
shop('feature', 'on', 'product_import');
shop('cache', 'flush');
check('switched on, it is back', str_contains(importPage('', 0, null), 'import-drop'), true);
importPage('delete', 0, ['product_batch_id' => $other]);
check('an import can be deleted from the list', $state($other), []);
sql("UPDATE fc_product_batch SET date_modified = DATE_SUB(NOW(), INTERVAL 3 DAY)");
shop('cron', 'run', 'import');
check('files that nobody goes on with are deleted, and what can be taken back stays', [glob('/var/www/html/system/storage/import/*-*') ?: [], (int)value("SELECT COUNT(*) FROM fc_product_batch WHERE state = 'done'") > 0, value("SELECT COUNT(*) FROM fc_product_batch WHERE state IN ('ready', 'previewed', 'error', 'upload')")], [[], true, '0']);

// The tests after this one count what they see on the pages
foreach (sql('SELECT product_id FROM fc_product WHERE product_id > ' . $largest . ' ORDER BY master_id DESC') as $row) {
	api('DELETE', '/products/' . $row['product_id']);
}

foreach (['manufacturer' => 'manufacturers', 'category' => 'categories'] as $table => $path) {
	foreach (sql('SELECT t.' . $table . '_id AS id FROM fc_' . $table . ($table == 'category' ? '_description' : '') . " t WHERE t.name LIKE 'Import %' ORDER BY t." . $table . '_id DESC') as $row) {
		api('DELETE', '/' . $path . '/' . $row['id']);
	}
}

sql('DELETE FROM fc_tax_class WHERE tax_class_id = 990');
sql('DELETE FROM fc_tax_rule WHERE tax_class_id = 990');
sql('DELETE FROM fc_tax_rate WHERE tax_rate_id = 990');
sql('DELETE FROM fc_tax_rate_to_customer_group WHERE tax_rate_id = 990');
sql('DELETE FROM fc_zone_to_geo_zone WHERE geo_zone_id = 990');
sql('DELETE FROM fc_geo_zone WHERE geo_zone_id = 990');
sql('DELETE FROM fc_import_profile');
shop('cache', 'flush');
check('nothing is left of these products', (int)value('SELECT MAX(product_id) FROM fc_product'), $largest);
