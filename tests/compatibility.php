<?php
/**
 * Extensions say which f-commerce they are made for: install.json, "fcommerce": {"min", "tested"}.
 * It runs after admin_operations.php, in the same shop.
 */
echo "\nCompatibility of extensions\n";

use Fcommerce\System\Library\Compatibility;

$version = (string)preg_replace('/.*\'VERSION\', \'([\d.]+)\'.*/s', '$1', (string)file_get_contents('/var/www/html/index.php'));
require_once '/var/www/html/system/library/compatibility.php';

$read = static fn (mixed $says): array => array_values(Compatibility::read(['fcommerce' => $says]));
check('install.json is read, and nonsense is not', [$read(['min' => '3.6', 'tested' => ' 3.11.0 ']), $read(['min' => 3.6, 'tested' => '<b>']), $read('3.6.0'), $read(['min' => ['3'], 'tested' => '3.x']), array_values(Compatibility::read(null))], [['3.6', '3.11.0'], ['', ''], ['', ''], ['', ''], ['', '']]);
$needs = static fn (string $min, string $shop): string => Compatibility::needs(['min' => $min, 'tested' => ''], $shop);
check('needs a newer shop', [$needs('3.6', '3.6.0'), $needs('3.6.0', '3.10.1'), $needs('3.10.0', '3.9.9'), $needs('4', '3.99.0'), $needs('4', '4.0.0'), $needs('', '1.0.0')], ['', '', '3.10.0', '4', '', '']);
$old = static fn (string $tested, string $shop): bool => Compatibility::untested(['min' => '', 'tested' => $tested], $shop);
check('only another first number is a reason to look', [$old('3.6.0', '3.11.0'), $old('3.6.0', '4.0.0'), $old('4.0.0', '3.11.0'), $old('', '3.11.0')], [false, true, false, true]);

$package = static function (string $file, array $info, array $files = []): string {
	$zip = new ZipArchive();
	$zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('install.json', json_encode($info + ['name' => 'Gift wrap', 'code' => basename($file, '.fcmod.zip'), 'author' => 'Acme', 'version' => '1.0.0']));

	foreach ($files + ['readme.txt' => 'Hello'] as $name => $text) {
		$zip->addFromString($name, $text);
	}

	$zip->close();

	return $file;
};

(static function () use ($package, $session, $version): void {
	$upload = static fn (string $route, string $file): array => json_decode(adminRequest($route . $session, ['file' => new CURLFile($file, 'application/zip', basename($file))]), true) ?? [];
	$known = static fn (string $code): string => value("SELECT version FROM fc_extension_install WHERE code = '" . $code . "'");
	$major = (int)$version;
	$next = $major + 1 . '.0.0';
	$files = '/var/www/html/extension/';
	$stored = '/var/www/html/system/storage/packages/';

	// A first upload
	$answer = $upload('plugin/installer.upload', $package('/tmp/gift_wrap.fcmod.zip', ['fcommerce' => ['min' => $next, 'tested' => $next]]));
	check('a package for a newer f-commerce is refused and not kept', [str_contains($answer['error'] ?? '', 'needs f-commerce ' . $next), str_contains($answer['error'] ?? '', $version), $known('gift_wrap'), is_file($stored . 'gift_wrap.fcmod.zip')], [true, true, '', false]);

	// One that was put into the folder by hand shows in the list, but does not install
	copy('/tmp/gift_wrap.fcmod.zip', $stored . 'gift_wrap.fcmod.zip');
	$list = adminRequest('plugin/installer.list' . $session);
	$id = value("SELECT extension_install_id FROM fc_extension_install WHERE code = 'gift_wrap'");
	$answer = json_decode(adminRequest('plugin/installer.install' . $session . '&extension_install_id=' . $id), true) ?? [];
	check('the list says so, and Install does nothing', [str_contains($list, 'Needs f-commerce ' . $next . ' or newer'), str_contains($answer['error'] ?? '', 'needs f-commerce ' . $next), is_dir($files . 'gift_wrap')], [true, true, false]);
	unlink($stored . 'gift_wrap.fcmod.zip');
	sql("DELETE FROM fc_extension_install WHERE code = 'gift_wrap'");

	// One that fits, on the command line
	$out = shop('package', 'add', $package('/tmp/gift_wrap.fcmod.zip', ['fcommerce' => ['min' => $major . '.0', 'tested' => $version]]), '--install');
	$rows = json_decode(shop('package', 'list', '--format=json'), true) ?? [];
	$row = array_values(array_filter($rows, static fn (array $row): bool => $row['code'] == 'gift_wrap'))[0] ?? [];
	check('one that fits installs', [is_file($files . 'gift_wrap/install.json'), $row['needs'] ?? $out, $row['tested'] ?? ''], [true, $major . '.0', $version]);
	$list = adminRequest('plugin/installer.list' . $session);
	check('the list says what it was tested with', [str_contains($list, 'Tested up to f-commerce ' . $version), str_contains($list, 'newer main version')], [true, false]);

	// Updates by hand
	$answer = $upload('plugin/installer.upload', $package('/tmp/gift_wrap.fcmod.zip', ['version' => '1.1.0', 'fcommerce' => ['min' => $next]]));
	check('an update for a newer f-commerce changes nothing', [str_contains($answer['error'] ?? '', 'needs f-commerce ' . $next), $known('gift_wrap'), is_dir($files . 'gift_wrap'), json_decode((string)file_get_contents($files . 'gift_wrap/install.json'), true)['version']], [true, '1.0.0', true, '1.0.0']);
	$answer = $upload('plugin/installer.upload', $package('/tmp/gift_wrap.fcmod.zip', ['version' => '1.2.0', 'fcommerce' => ['tested' => $major - 1 . '.4.0']]));
	$list = adminRequest('plugin/installer.list' . $session);
	check('one from an older main version updates, and says so', [isset($answer['success']), $known('gift_wrap'), str_contains($list, 'newer main version')], [true, '1.2.0', true]);
	$upload('plugin/installer.upload', $package('/tmp/gift_wrap.fcmod.zip', ['version' => '1.3.0']));
	$list = adminRequest('plugin/installer.list' . $session);
	check('one that does not say keeps working', [$known('gift_wrap'), str_contains($list, 'does not say which f-commerce')], ['1.3.0', true]);

	// Themes have an installer of their own
	$theme = ['admin/controller/theme/night_market.php' => '<?php'];
	$answer = $upload('design/theme_installer.upload', $package('/tmp/night_market.fcmod.zip', ['fcommerce' => ['min' => $next]], $theme));
	check('a theme for a newer f-commerce is refused', [str_contains($answer['error'] ?? '', 'needs f-commerce ' . $next), $known('night_market'), is_dir($files . 'night_market'), glob('/var/www/html/system/storage/update/extensions/night_market*')], [true, '', false, []]);

	// Before the shop itself updates
	$latest = static function (string $new) use ($session): string {
		$checked = ['version' => $new, 'name' => 'f-commerce ' . $new, 'notes' => '', 'date' => '', 'url' => '', 'download' => 'https://example.com/a.zip', 'sha256' => '', 'signature' => '', 'size' => 0, 'checked' => time()];
		@mkdir('/var/www/html/system/storage/update', 0755, true);
		file_put_contents('/var/www/html/system/storage/update/latest.json', json_encode($checked + ['repo' => 'fossasoft/f-commerce']));

		return (string)(json_decode(adminRequest('tool/update.check' . $session), true)['extensions_text'] ?? '');
	};
	check('a new main version names the extensions that were not tested with it, a smaller update does not', [str_contains($latest($next), 'Gift wrap'), $latest($major . '.999.0')], [true, '']);

	unlink('/var/www/html/system/storage/update/latest.json');
	shop('package', 'uninstall', 'gift_wrap', '--yes');
	shop('package', 'delete', 'gift_wrap', '--yes');
	check('and it can be removed', [$known('gift_wrap'), is_dir($files . 'gift_wrap')], ['', false]);
})();
