<?php
// Further checks of product imports, the REST API and the command line. Runs after product_import.php.
use Fcommerce\System\Library\Import\Cells;
use Fcommerce\System\Library\Import\Reader;

echo "\nImport files and interrupted reads\n";

(static function (): void {
	$folder = sys_get_temp_dir() . '/import-' . bin2hex(random_bytes(6));
	mkdir($folder);
	$reader = new Reader($folder);
	$csv = ['kind' => 'csv', 'charset' => 'utf-8', 'delimiter' => ';'];
	$excel = ['kind' => 'xlsx', 'sheet' => 1];
	$failure = static function (array $setting, array $position = []) use ($reader): string {
		try {
			$reader->read($setting, $position, PHP_FLOAT_MAX);
		} catch (RuntimeException $e) {
			return $e->getMessage();
		}

		return '';
	};

	try {
		foreach (["\"open\nB;two\nC;three\n", '"open'] as $bad) {
			file_put_contents($folder . '/source', "SKU;Name\nA;first\nB;" . $bad);
			check('an open quote stops reading before missing products can be changed', $failure($csv), 'cell:3');
		}

		file_put_contents($folder . '/source', "SKU;Name\nA;\"long\n\"\"name\"\"\"\nB;12\" box");
		$reader->read($csv, [], PHP_FLOAT_MAX);
		check('quoted newlines, doubled quotes and inches', $reader->rows(0, 10)[0], [[1, ['SKU', 'Name']], [2, ['A', "long\n\"name\""]], [3, ['B', '12" box']]]);

		$handle = fopen($folder . '/source', 'wb');
		for ($i = 1; $i <= 24; $i++) {
			fwrite($handle, $i . ';' . str_repeat('x', 400000) . "\n");
		}
		fclose($handle);
		$start = $reader->read($csv, [], 0);
		$part = $reader->read($csv, $start, 0);
		check('large CSV rows are processed in several pieces', [$part['rows'] > 0 && $part['rows'] < 24, $reader->read($csv, $part, PHP_FLOAT_MAX)['rows']], [true, 24]);
		file_put_contents($folder . '/rows', '');
		check('a lost part of a checkpoint is refused', $failure($csv, $part), 'broken');

		$sheet = '<row><c t="str"><f>A1</f></c><c t="b"><f>TRUE()</f></c><c t="b"><f>FALSE()</f><v>0</v></c><c t="str"><f>A2</f><v/></c><c t="s"><v>0</v></c></row>';
		file_put_contents($folder . '/source', xlsx($sheet, ['Text']));
		$start = $reader->read($excel, [], 0);
		$reader->read($excel, $start, PHP_FLOAT_MAX);
		check('only formulas without a cached result are marked', $reader->rows(0, 1)[0][0][1], [Cells::FORMULA, Cells::FORMULA, '0', '', 'Text']);
		file_put_contents($folder . '/source', xlsx('<row><c t="s"><v>1</v></c></row>', ['Only one']));
		check('an unknown shared text is refused', $failure($excel), 'broken');
		file_put_contents($folder . '/source', xlsx('<row><c t="s"><v>0</v></c><c t="s"><v>1</v></c><c t="s"><v>2</v></c><c t="s"><v>0</v></c></row>', [], ['xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>ABC</t></si><si/><si /></sst>']));
		$start = $reader->read($excel, [], 0);
		$reader->read($excel, $start, PHP_FLOAT_MAX);
		check('empty shared texts at the end are empty cells', $reader->rows(0, 1)[0][0][1], ['ABC', '', '', 'ABC']);
	} finally {
		foreach (glob($folder . '/*') as $file) {
			unlink($file);
		}

		rmdir($folder);
	}
})();

echo "\nImport upgrade\n";

(static function ($db): void {
	$upgrade = require DIR_SYSTEM . 'upgrade/3.4.0.php';
	$update = require DIR_SYSTEM . 'upgrade/3.4.1.php';
	$registry = new Fcommerce\System\Engine\Registry();
	$registry->set('db', $db);
	$marker = "SELECT COUNT(*) AS n FROM fc_setting WHERE `key` = 'upgrade_import_permissions'";
	check('a new shop records the permission grant', (int)$db->query($marker)->row['n'], 1);
	$db->query('START TRANSACTION');

	try {
		$db->query("DELETE FROM fc_setting WHERE `key` = 'upgrade_import_permissions'");
		$db->query("DELETE FROM fc_cron WHERE action = 'cron/import'");
		$permission = json_encode(['access' => [], 'modify' => ['catalog/product']]);
		$db->query("INSERT INTO fc_user_group SET name = 'Test import', permission = '" . $db->escape($permission) . "'");
		$id = (int)$db->getLastId();
		$granted = static fn (): bool => in_array('catalog/import', json_decode($db->query('SELECT permission FROM fc_user_group WHERE user_group_id = ' . $id)->row['permission'], true)['modify'], true);
		$upgrade($registry);
		check('an older shop receives the initial grant', $granted(), true);
		$db->query("UPDATE fc_user_group SET permission = '" . $db->escape($permission) . "' WHERE user_group_id = " . $id);
		$db->query("DELETE FROM fc_cron WHERE action = 'cron/import'");
		$upgrade($registry);
		$upgrade($registry);
		check('repeating the upgrade repairs only the task', [$granted(), (int)$db->query("SELECT COUNT(*) AS n FROM fc_cron WHERE action = 'cron/import'")->row['n'], (int)$db->query($marker)->row['n']], [false, 1, 1]);
		$db->query("DELETE FROM fc_setting WHERE `key` = 'upgrade_import_permissions'");
		$db->query("DELETE FROM fc_cron WHERE action = 'cron/import'");
		$update($registry);
		check('a 3.4.0 shop keeps its permission choices', [$granted(), (int)$db->query($marker)->row['n']], [false, 1]);
	} finally {
		$db->query('ROLLBACK');
	}
})($registry->get('db'));

echo "\nProduct API and command line\n";

(static function (callable $meanwhile): void {
	$name = static fn (string $text): array => ['descriptions' => ['en-gb' => ['name' => $text]]];
	$option = api('POST', '/options', ['type' => 'select', 'values' => [$name('500 g')]] + $name('Test packet'))[1]['data'];
	$option_id = $option['id'];
	$value_id = $option['values'][0]['id'];
	$folder = sys_get_temp_dir() . '/products-' . bin2hex(random_bytes(6));
	mkdir($folder);

	try {
		// Hold the option while the other request tries to rename it. It must see the newly committed sort order.
		$curl = curl_init('http://127.0.0.1/admin/rest.php/v1/options/' . $option_id);
		curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $GLOBALS['api_key']], CURLOPT_POSTFIELDS => json_encode($name('Packet weight'))]);
		sql('START TRANSACTION');
		sql('SELECT option_id FROM fc_option WHERE option_id = ' . $option_id . ' FOR UPDATE');
		sql('UPDATE fc_option_value SET sort_order = 17 WHERE option_value_id = ' . $value_id);
		$answer = json_decode($meanwhile($curl, static fn () => sql('COMMIT')), true);
		check('renaming an option keeps the concurrent change to its value', [$answer['data']['id'] ?? 0, value('SELECT sort_order FROM fc_option_value WHERE option_value_id = ' . $value_id)], [$option_id, '17']);

		$packet = ['contents' => 500, 'contents_unit' => 'g'];
		$data = ['model' => 'CHECK-PACKET', 'codes' => ['SKU' => 'CHECK-BLUE'], 'quantity' => 23, 'options' => [['option_id' => $option_id, 'values' => [['option_value_id' => $value_id] + $packet]]]] + $packet + $name('Check packet');
		$product = api('POST', '/products', $data)[1]['data'];
		$id = $product['id'];
		$choice = $product['options'][0]['id'];
		$number = $product['options'][0]['values'][0]['id'];
		$patch = static fn (array $body): int => api('PATCH', '/products/' . $id, $body)[0];
		$change = static fn (array $fields): int => $patch(['options' => [['id' => $choice, 'values' => [['id' => $number] + $fields]]]]);
		check('partial package changes cannot erase a valid quantity', [$patch(['contents' => -5]), $change(['contents_unit' => 'bad']), $change(['points' => 2.9]), (int)value('SELECT contents FROM fc_product WHERE product_id = ' . $id), (int)value('SELECT contents FROM fc_product_option_value WHERE product_option_value_id = ' . $number)], [422, 422, 422, 500, 500]);
		check('invalid references are refused', [$patch(['related' => [0]]), $patch(['seo_urls' => [['store_id' => 999999, 'keyword' => 'test-packet']]]), $patch(['safety' => ['maker_id' => 1.9]])], [422, 422, 422]);
		$variant = static fn (mixed $option, mixed $value): int => api('POST', '/products/' . $id . '/variants', ['model' => 'CHECK-VARIANT', 'values' => [['product_option_id' => $option, 'product_option_value_id' => $value]]])[0];
		check('booleans never select an option or value', [$variant(true, $number), $variant($choice, true)], [422, 422]);
		check('a stock price cannot overflow', api('POST', '/stock', ['items' => [['id' => $id, 'price' => 100000000000]]])[1]['data'][0]['error']['code'] ?? '', 'invalid');
		$blank = ['model' => 'CHECK-EMPTY', 'sku' => '   '] + $name('Missing code');
		check('empty matching codes cannot create duplicates', array_column(api('POST', '/products/batch', ['match' => 'SKU', 'products' => [$blank, $blank]])[1]['data'], 'result'), ['error', 'error']);

		imagepng(imagecreatetruecolor(5, 5), $folder . '/test.png');
		$send = static fn (string $file): array => api('POST', '/images', ['file' => new CURLFile($folder . '/test.png', 'image/png', $file)], '', ['Idempotency-Key: image-name']);
		[$status, $picture] = $send('check-red.png');
		check('an image retry includes the file name', [$status, $send('check-red.png')[0], $send('check-blue.png')[1]['error']['code'] ?? ''], [201, 201, 'idempotency_key_used']);

		check('stock IDs are product numbers', trim(shop('product', 'stock', '--sku=CHECK-BLUE', '--format=ids', '--all', '--quiet')), (string)$id);
		$file = $folder . '/stock.csv';
		shop('product', 'export', $file, '--groups=stock', '--ids=' . $id);
		$handle = fopen($file, 'rb');
		$fields = fgetcsv($handle, null, ';', '"', '');
		$row = array_combine($fields, fgetcsv($handle, null, ';', '"', ''));
		fclose($handle);
		check('the stock export still has its identifiers and quantity', [$row['model'], $row['SKU'], $row['quantity'], isset($row['price']), isset($row['warnings'])], ['CHECK-PACKET', 'CHECK-BLUE', '23', false, false]);

		$file = $folder . '/preview.csv';
		$rows = array_map(static fn (int $i): array => ['CHECK-' . $i, 'Item ' . $i, $i === 205 ? 'wrong' : '5'], range(1, 205));
		file_put_contents($file, csv(['Model', 'Name', 'Price'], ...$rows));
		$table = shop('product', 'import', $file, '--match=model', '--dry-run');
		check('the dry run reports errors after the first page', (bool)preg_match('/\b206\s+error\b/', $table), true);
	} finally {
		sql('ROLLBACK');
		foreach (sql("SELECT product_id FROM fc_product WHERE model IN ('CHECK-PACKET', 'CHECK-VARIANT', 'CHECK-EMPTY') ORDER BY master_id DESC") as $item) {
			api('DELETE', '/products/' . $item['product_id']);
		}

		api('DELETE', '/options/' . $option_id);
		sql("DELETE FROM fc_rest_request WHERE key_hash = SHA2(CONCAT((SELECT rest_key_id FROM fc_rest_key WHERE prefix = '" . substr($GLOBALS['api_key'], 0, 11) . "'), '\\n', 'image-name'), 256)");

		if (!empty($picture['data']['path'])) {
			unlink('/var/www/html/image/' . $picture['data']['path']);
		}

		foreach (glob($folder . '/*') as $file) {
			unlink($file);
		}

		rmdir($folder);
	}
})($meanwhile);
