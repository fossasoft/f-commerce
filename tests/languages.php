<?php
// f-commerce is English only: another language brings its own notice and editor. Runs after features.php.

require_once '/var/www/html/system/library/unit_price.php';

echo "\nLanguages\n";

$root = '/var/www/html/';
$other = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
	$path = substr($file->getPathname(), strlen($root));

	if (preg_match('#^(system/storage|image|extension/(?!fcommerce/))#', $path)) {
		continue;
	}

	// Texts, words of the editor and pictures with text
	$name = preg_match('#(^|/)(language|lang)/(?!en-gb/|en(-\w+)?\.js$)[^/]+(/|\.js$)#', $path) || preg_match('#/guarantee/notice-(?!en\.)#', $path);

	// Greek, Cyrillic, Arabic, Hebrew and Chinese in our own code. Seo turns such letters into Latin ones, and currencies have signs.
	$text = preg_match('/\.(php|twig|js|css)$/', $path) && !preg_match('#(ckeditor|codemirror|jquery)/|system/library/seo\.php|system/helper/currency_seed\.php#', $path) && preg_match('/[\x{0370}-\x{05FF}\x{0600}-\x{06FF}\x{1F00}-\x{1FFF}\x{4E00}-\x{9FFF}]/u', (string)file_get_contents($file->getPathname()));

	if ($name || $text) {
		$other[] = $path;
	}
}

check('there is only English in the release', $other, []);

check('grams and kilos in the words of a language', [
	\Fcommerce\System\Library\UnitPrice::weight(500, 'Grammi.', ['g' => ['g', ' grammi']]),
	\Fcommerce\System\Library\UnitPrice::weight(2, 'chilo', ['g' => ['grammi'], 'kg' => ['chili', 'chilo']]),
	\Fcommerce\System\Library\UnitPrice::weight(2, 'kg', ['kg' => ['chili']]),
	\Fcommerce\System\Library\UnitPrice::weight(2, 'chilo'),
	\Fcommerce\System\Library\UnitPrice::weight(2, '', ['kg' => ['']])
], [[500.0, 'g'], [2.0, 'kg'], [2.0, 'kg'], [0.0, ''], [0.0, '']]);

// A shop from before 3.3.2 with Italian from a pack, and Dutch as files of its own. The old files are here after a copy by hand,
// and in the backup after an update.
$put = static function (string $file, string $text) use ($root): void {
	if (!is_dir(dirname($root . $file))) {
		mkdir(dirname($root . $file), 0755, true);
	}

	file_put_contents($root . $file, $text);
};

$pack = 'extension/test_it/';
$put($pack . 'admin/language/it-it/default.php', "<?php\n\$_['code'] = 'it';\n\$_['ckeditor'] = 'it';\n");
$put($pack . 'catalog/language/it-it/default.php', "<?php\n\$_['code'] = 'it';\n");
$put($pack . 'admin/language/it-it/tool/shop_health.php', "<?php\n\$_['heading_title'] = 'Salute del negozio';\n");
$put($pack . 'admin/language/it-it/sale/payment_exception.php', "<?php\n\$_['heading_title'] = 'Pagamenti da controllare';\n");
$put($pack . 'admin/language/it-it/tool/record_list.php', "<?php\n\$_['heading_title'] = 'Elenchi';\n");
$put($pack . 'admin/language/it-it/common/business.php', "<?php\n\$_['text_invoice'] = 'Dati per la fattura';\n\$_['entry_vat_id'] = 'Partita IVA';\n");
$put('admin/language/nl-nl/default.php', "<?php\n\$_['code'] = 'nl';\n\$_['ckeditor'] = 'nl';\n");
$put('catalog/language/nl-nl/default.php', "<?php\n\$_['code'] = 'nl';\n");

$columns = implode(', ', array_diff(array_column(sql('SHOW COLUMNS FROM fc_product_description'), 'Field'), ['language_id']));

foreach (['it-it' => 'test_it', 'nl-nl' => ''] as $code => $extension) {
	sql("INSERT INTO fc_language SET name = '" . $code . "', code = '" . $code . "', locale = '" . $code . "', extension = '" . $extension . "', sort_order = 9, status = 1");
	sql('INSERT INTO fc_product_description (language_id, ' . $columns . ") SELECT (SELECT language_id FROM fc_language WHERE code = '" . $code . "'), " . $columns . ' FROM fc_product_description WHERE language_id = 1 AND product_id = ' . PRODUCT);
}

$notice = static fn (string $language): string => preg_match('#"([^"]*(?:guarantee|notice-\w+)\.webp)"#', page(PRODUCT, $language), $match) ? $match[1] : '';
check('a language without its own notice has the English one', [$notice('it-it'), $notice('nl-nl')], ['catalog/view/image/guarantee/notice-en.webp', 'catalog/view/image/guarantee/notice-en.webp']);

$editor = static function (string $language) use ($session): array {
	setting('config_language_admin', $language);
	$page = adminRequest('catalog/information.form&information_id=1' . $session);
	setting('config_language_admin', 'en-gb');

	return preg_match('/editorLanguage\((\{.*?\})\);/', $page, $match) ? json_decode($match[1], true) : [];
};
check('and the English editor', $editor('it-it'), ['code' => 'it', 'path' => '']);

// These pages take their texts from what load->language() gives back
$titles = static function (string $language) use ($session): array {
	setting('config_language_admin', $language);
	$titles = array_map(static fn (string $route): string => preg_match('#<title>(?:[^<|]*\| )?(.*?)</title>#s', adminRequest($route . $session), $match) ? trim($match[1]) : '', ['tool/shop_health', 'sale/payment_exception', 'tool/record_list']);
	setting('config_language_admin', 'en-gb');

	return $titles;
};
check('the texts a page asks for are in the language of the admin', $titles('it-it'), ['Salute del negozio', 'Pagamenti da controllare', 'Elenchi']);
check('and in English when the language does not have them', $titles('nl-nl'), $titles('en-gb'));

$order_id = (int)value('SELECT MAX(order_id) FROM fc_order WHERE order_status_id > 0 AND order_id NOT IN (SELECT order_id FROM fc_order_business)');
sql('INSERT INTO fc_order_business SET order_id = ' . $order_id . ", company = 'Rossi', vat_id = 'IT123', tax_office = '', activity = '', address = '', verified = 0, exempt = 0");
setting('config_language_admin', 'it-it');
$page = adminRequest('sale/order.info' . $session . '&order_id=' . $order_id);
$paper = adminRequest('sale/order.invoice' . $session . '&order_id=' . $order_id);
setting('config_language_admin', 'en-gb');
check('the business details of an order too', [str_contains($page, 'Dati per la fattura'), substr_count($page, 'Partita IVA') > 1, str_contains($paper, 'Partita IVA')], [true, true, true]);
sql('DELETE FROM fc_order_business WHERE order_id = ' . $order_id);

$old = 'admin/view/javascript/ckeditor/';
$put('catalog/view/image/guarantee/notice-it.webp', 'Italian notice');
$put($old . 'lang/it.js', 'Italian editor');
$put($old . 'plugins/youtube/lang/it.js', 'Italian videos');

preg_match("/'VERSION', '([^']+)'/", (string)file_get_contents($root . 'index.php'), $version);
$backup = $root . 'system/storage/update/backup/f-commerce-0.0.1-test.zip';
is_dir(dirname($backup)) || mkdir(dirname($backup), 0755, true);
$zip = new ZipArchive();
$zip->open($backup, ZipArchive::CREATE);
$zip->addFromString('backup.json', json_encode(['from' => '3.3.1', 'to' => $version[1], 'targets' => [], 'created' => []]));
$zip->addFromString('files/catalog/view/image/guarantee/notice-nl.webp', 'Dutch notice');
$zip->addFromString('files/' . $old . 'lang/nl.js', 'Dutch editor');
$zip->close();

shop('core', 'update-db');
$put($pack . 'catalog/language/it-it/guarantee.webp', 'from a newer pack');
$answer = shop('core', 'update-db');
$read = static fn (string $file): string => (string)@file_get_contents($root . $file);
check('an update gives the old files to the languages of the shop', [
	$read($pack . 'admin/language/it-it/ckeditor/lang/it.js'), $read($pack . 'admin/language/it-it/ckeditor/plugins/youtube/lang/it.js'),
	$read('catalog/language/nl-nl/guarantee.webp'), $read('admin/language/nl-nl/ckeditor/lang/nl.js'), is_file($root . 'admin/language/nl-nl/ckeditor/plugins/youtube/lang/nl.js')
], ['Italian editor', 'Italian videos', 'Dutch notice', 'Dutch editor', false]);
check('and never writes over the file of a newer pack', $read($pack . 'catalog/language/it-it/guarantee.webp'), 'from a newer pack');
check('the notice in the language of the page', [$notice('it-it'), $notice('nl-nl'), $notice('en-gb')], ['extension/test_it/catalog/language/it-it/guarantee.webp', 'catalog/language/nl-nl/guarantee.webp', 'catalog/view/image/guarantee/notice-en.webp']);
check('the editor in the language of the admin', [str_ends_with($editor('it-it')['path'] ?? '', '/extension/test_it/admin/language/it-it/ckeditor/'), str_ends_with($editor('nl-nl')['path'] ?? '', '/admin/language/nl-nl/ckeditor/'), $editor('en-gb')], [true, true, ['code' => 'en', 'path' => '']]);

// As it was
sql("DELETE FROM fc_product_description WHERE language_id IN (SELECT language_id FROM fc_language WHERE code IN ('it-it', 'nl-nl'))");
sql("DELETE FROM fc_language WHERE code IN ('it-it', 'nl-nl')");
unlink($backup);
unlink($root . 'catalog/view/image/guarantee/notice-it.webp');
unlink($root . $old . 'lang/it.js');
unlink($root . $old . 'plugins/youtube/lang/it.js');
exec('rm -rf ' . implode(' ', array_map(static fn (string $path): string => escapeshellarg($root . $path), [$pack, 'admin/language/nl-nl', 'catalog/language/nl-nl'])));
shop('cache', 'flush');
