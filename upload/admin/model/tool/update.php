<?php
namespace Fcommerce\Admin\Model\Tool;
/**
 * Class Update
 *
 * Core updates from GitHub releases. Only the f-commerce core is replaced:
 * extensions (except the built-in one), themes, images, settings, config files
 * and stored data are left alone.
 *
 * The update runs in steps, each in its own request: download, extract, backup,
 * install and migrate. The last step runs on the new code, so database changes
 * always come from the version being installed.
 *
 * @package Fcommerce\Admin\Model\Tool
 */
class Update extends \Fcommerce\System\Engine\Model {
	public const REPO = 'fossasoft/f-commerce';

	/**
	 * The Ed25519 public key official releases are signed with. Each release has a .zip.sig file: the signature
	 * of "f-commerce", the version and the zip's SHA-256, one per line. A zip changed on GitHub or on the way,
	 * or an old release offered as a new one, does not match it and is not installed.
	 */
	public const PUBLIC_KEY = 'EvL6pLl7xDaN3yv1/ClwShX0d3SygGC95LFoAhCKn18=';

	/**
	 * Files a shop owner may have changed: never replaced
	 */
	private const KEEP = ['config.php', 'admin/config.php', '.htaccess', 'robots.txt', 'php.ini'];

	/**
	 * The latest release, from cache unless $force or older than 12 hours
	 *
	 * @return array<string, mixed> version, name, notes, date, url, download, size, sha256, signature; or error
	 */
	public function getLatest(bool $force = false): array {
		$cache = $this->dir() . 'latest.json';

		if (!$force && is_file($cache) && filemtime($cache) > time() - 43200) {
			$latest = json_decode((string)file_get_contents($cache), true);

			if (is_array($latest) && ($latest['repo'] ?? '') == $this->repo() && array_key_exists('signature', $latest)) {
				return $latest;
			}
		}

		$latest = $this->fetchLatest();
		$latest['repo'] = $this->repo();
		$latest['checked'] = time();

		file_put_contents($cache, json_encode($latest));

		return $latest;
	}

	/**
	 * Is the latest release newer than this shop?
	 */
	public function hasUpdate(array $latest): bool {
		return !empty($latest['version']) && version_compare($latest['version'], VERSION, '>');
	}

	/**
	 * owner/repo of the releases to follow
	 */
	public function repo(): string {
		$repo = (string)$this->config->get('update_repo');

		return preg_match('#^[\w.-]+/[\w.-]+$#', $repo) ? $repo : self::REPO;
	}

	/**
	 * A file of a language other than English, such as admin/language/el-gr/default.php. Releases are English only
	 * since 1.7.0, and other languages come as language packs, but shops that started in another language keep the
	 * files they had: updates never remove them.
	 */
	public static function languageFile(string $path): bool {
		return (bool)preg_match('#(^|/)language/(?!en-gb/)[a-z]{2,3}(-[a-z0-9]{2,8})?/#', $path);
	}

	/**
	 * The key releases must be signed with: the built-in one for the official releases, the saved one for another
	 * source. Empty when another source has no key: its releases are then only checked against their SHA-256.
	 */
	public function publicKey(): string {
		// GitHub does not look at capitals: another spelling is still the official source
		if (strcasecmp($this->repo(), self::REPO) == 0) {
			return self::PUBLIC_KEY;
		}

		return self::validKey((string)$this->config->get('update_key')) ? (string)$this->config->get('update_key') : '';
	}

	/**
	 * A base64 Ed25519 public key (32 bytes)
	 */
	public static function validKey(string $key): bool {
		$raw = base64_decode($key, true);

		return $raw !== false && strlen($raw) == 32;
	}

	/**
	 * The text a release signature is made for
	 */
	public static function signedText(string $version, string $sha256): string {
		return "f-commerce\n" . $version . "\n" . $sha256 . "\n";
	}

	/**
	 * What the server needs for updates, as problems to show. Empty when all is fine.
	 *
	 * @return array<int, string>
	 */
	public function requirements(): array {
		$missing = [];

		if (!class_exists('ZipArchive')) {
			$missing[] = 'zip';
		}

		if (!function_exists('curl_init')) {
			$missing[] = 'curl';
		}

		if ($this->publicKey() !== '' && !function_exists('sodium_crypto_sign_verify_detached')) {
			$missing[] = 'sodium';
		}

		return $missing;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function fetchLatest(): array {
		[$status, $body] = $this->get('https://api.github.com/repos/' . $this->repo() . '/releases/latest', ['Accept: application/vnd.github+json']);

		if ($status != 200) {
			return ['error' => $status == 404 ? 'No published release found for ' . $this->repo() . '.' : 'GitHub answered ' . ($status ?: 'nothing') . '.'];
		}

		$release = json_decode($body, true);

		if (!is_array($release) || empty($release['tag_name'])) {
			return ['error' => 'GitHub sent an answer that could not be read.'];
		}

		$version = ltrim((string)$release['tag_name'], 'vV');
		$zip = [];
		$checksum = '';
		$signature = '';

		foreach ($release['assets'] ?? [] as $asset) {
			$name = (string)$asset['name'];

			if (preg_match('/^f-commerce-[\d.]+[\w.-]*\.zip$/', $name)) {
				$zip = $asset;
			} elseif (str_ends_with($name, '.zip.sha256')) {
				$checksum = (string)$asset['browser_download_url'];
			} elseif (str_ends_with($name, '.zip.sig')) {
				$signature = (string)$asset['browser_download_url'];
			}
		}

		if (!$zip) {
			return ['error' => 'Release ' . $version . ' has no f-commerce zip.', 'version' => $version];
		}

		$sha256 = '';

		if (preg_match('/^sha256:([0-9a-f]{64})$/', (string)($zip['digest'] ?? ''), $match)) {
			$sha256 = $match[1];
		} elseif ($checksum) {
			[$status, $body] = $this->get($checksum);

			if ($status == 200 && preg_match('/\b([0-9a-f]{64})\b/', $body, $match)) {
				$sha256 = $match[1];
			}
		}

		if ($signature) {
			[$status, $body] = $this->get($signature);

			$signature = $status == 200 ? trim($body) : '';
		}

		return [
			'version'   => $version,
			'name'      => (string)($release['name'] ?: $release['tag_name']),
			'notes'     => (string)($release['body'] ?? ''),
			'date'      => (string)($release['published_at'] ?? ''),
			'url'       => (string)($release['html_url'] ?? ''),
			'download'  => (string)$zip['browser_download_url'],
			'size'      => (int)($zip['size'] ?? 0),
			'sha256'    => $sha256,
			'signature' => $signature
		];
	}

	/**
	 * Step 1: download the release and check its SHA-256
	 */
	public function download(array $latest): void {
		if (!$this->hasUpdate($latest)) {
			throw new \RuntimeException('There is no newer version to install.');
		}

		if (!preg_match('/^[0-9a-f]{64}$/', (string)$latest['sha256'])) {
			throw new \RuntimeException('The release has no SHA-256 checksum, so it cannot be checked. It was not downloaded.');
		}

		if (!str_starts_with((string)$latest['download'], 'https://')) {
			throw new \RuntimeException('The download address is not secure.');
		}

		// Checked before anything is downloaded: the signed SHA-256 is then compared with the file
		$this->verifySignature($latest);

		$this->clean();

		$file = $this->dir() . 'package.zip';

		$this->fetch((string)$latest['download'], $file);

		if (!hash_equals($latest['sha256'], hash_file('sha256', $file))) {
			unlink($file);

			throw new \RuntimeException('The downloaded file does not match its SHA-256 checksum. It was deleted.');
		}

		$this->saveState(['step' => 'download', 'from' => VERSION, 'to' => $latest['version'], 'sha256' => $latest['sha256']]);
	}

	/**
	 * The release must be signed with the key, unless its source has none
	 */
	public function verifySignature(array $latest): void {
		$key = $this->publicKey();

		if ($key === '') {
			return;
		}

		if (!function_exists('sodium_crypto_sign_verify_detached')) {
			throw new \RuntimeException('The PHP extension sodium is needed to check the release signature. Turn it on, or update by hand.');
		}

		$signature = base64_decode((string)($latest['signature'] ?? ''), true);

		if ($signature === false || strlen($signature) != SODIUM_CRYPTO_SIGN_BYTES) {
			throw new \RuntimeException('Release ' . $latest['version'] . ' is not signed, so it cannot be trusted. It was not downloaded.');
		}

		if (!sodium_crypto_sign_verify_detached($signature, self::signedText((string)$latest['version'], (string)$latest['sha256']), base64_decode($key))) {
			throw new \RuntimeException('The signature of release ' . $latest['version'] . ' does not match. It was not downloaded.');
		}
	}

	/**
	 * Step 2: unpack, read the manifest and check every target can be written
	 *
	 * @return array{files: int, remove: int, modified: array<int, string>, kept: array<int, string>, unwritable: array<int, string>}
	 */
	public function extract(): array {
		$state = $this->state('download');

		// Still the file that was checked?
		if (!is_file($this->dir() . 'package.zip') || !hash_equals((string)($state['sha256'] ?? ''), (string)hash_file('sha256', $this->dir() . 'package.zip'))) {
			throw new \RuntimeException('The downloaded file changed after it was checked. Start the update again.');
		}

		$zip = new \ZipArchive();

		if ($zip->open($this->dir() . 'package.zip') !== true) {
			throw new \RuntimeException('The package could not be opened.');
		}

		$root = $this->dir() . 'package/';

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);

			// No absolute paths or ../ in a package
			if ($name === '' || $name[0] == '/' || str_contains($name, '..') || str_contains($name, '\\')) {
				$zip->close();

				throw new \RuntimeException('The package holds an unsafe path: ' . $name);
			}
		}

		$zip->extractTo($root);
		$zip->close();

		$base = $root . 'f-commerce/';

		if (!is_file($base . 'index.php') || !is_dir($base . 'system')) {
			throw new \RuntimeException('The package is not an f-commerce release.');
		}

		if (!preg_match("/define\('VERSION', '([^']+)'\)/", (string)file_get_contents($base . 'index.php'), $match) || $match[1] != $state['to']) {
			throw new \RuntimeException('The package version does not match the release.');
		}

		$new = $this->manifest($base . 'system/manifest.json');
		if (isset($new['min_php']) && version_compare(PHP_VERSION, $new['min_php'], '<')) {
			throw new \RuntimeException('This release requires PHP ' . $new['min_php'] . ' or newer. Upgrade PHP before updating f-commerce.');
		}

		$old = $this->manifest(DIR_SYSTEM . 'manifest.json');

		$files = [];
		$modified = [];
		$unwritable = [];

		foreach ($this->packageFiles($base) as $path) {
			$target = $this->target($path);

			if ($target === null) {
				continue;
			}

			$files[$path] = $target;

			// Core files changed on this shop since its version was installed
			if (isset($old['files'][$path]) && is_file($target) && hash_file('sha256', $target) !== $old['files'][$path]) {
				$modified[] = $path;
			}

			if (!$this->writable($target)) {
				$unwritable[] = $path;
			}
		}

		// Files that earlier versions shipped and this one does not. Only removed when unchanged,
		// so a file the shop owner edited or added with the same name is never lost.
		$known = $new['removed'] ?? [];

		foreach ($old['files'] ?? [] as $path => $hash) {
			$known[$path][] = $hash;
		}

		$remove = [];
		$kept = [];

		foreach ($known as $path => $hashes) {
			$path = (string)$path;

			if (isset($files[$path]) || isset($new['files'][$path]) || self::languageFile($path)) {
				continue;
			}

			$target = $this->target($path);

			if ($target === null || !is_file($target)) {
				continue;
			}

			if (in_array(hash_file('sha256', $target), (array)$hashes, true)) {
				$remove[$path] = $target;

				if (!$this->writable($target)) {
					$unwritable[] = $path;
				}
			} else {
				$kept[] = $path;
			}
		}

		$state['step'] = 'extract';
		$state['files'] = $files;
		$state['remove'] = $remove;

		$this->saveState($state);

		return ['files' => count($files), 'remove' => count($remove), 'modified' => $modified, 'kept' => $kept, 'unwritable' => array_slice($unwritable, 0, 50)];
	}

	/**
	 * Step 3: back up every file that will be replaced or removed, then turn on maintenance mode
	 *
	 * @return string backup file name
	 */
	public function backup(): string {
		$state = $this->state('extract');

		foreach (array_merge($state['files'], $state['remove']) as $path => $target) {
			if (!$this->writable($target)) {
				throw new \RuntimeException('Cannot write ' . $path . '. Fix the file permissions and check again.');
			}
		}

		$dir = $this->dir() . 'backup/';

		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}

		$name = 'f-commerce-' . VERSION . '-' . date('Ymd-His') . '.zip';

		$zip = new \ZipArchive();

		if ($zip->open($dir . $name, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			throw new \RuntimeException('The backup file could not be made.');
		}

		$created = [];

		foreach (array_merge($state['files'], $state['remove']) as $path => $target) {
			if (is_file($target)) {
				$zip->addFile($target, 'files/' . $path);
			} else {
				$created[] = $path;
			}
		}

		$zip->addFromString('backup.json', json_encode(['from' => VERSION, 'to' => $state['to'], 'date' => date('c'), 'created' => $created, 'targets' => array_merge($state['files'], $state['remove'])]));

		if (!$zip->close()) {
			throw new \RuntimeException('The backup file could not be written.');
		}

		$this->load->model('setting/setting');

		$state['maintenance'] = (int)$this->config->get('config_maintenance');
		$this->model_setting_setting->editValue('config', 'config_maintenance', '1');

		$state['step'] = 'backup';
		$state['backup'] = $name;

		$this->saveState($state);

		return $name;
	}

	/**
	 * Step 4: copy the new files and remove the ones this version dropped
	 *
	 * @return array{copied: int, removed: int}
	 */
	public function install(): array {
		$state = $this->state('backup');

		$base = $this->dir() . 'package/f-commerce/';
		$copied = 0;
		$removed = 0;

		foreach ($state['files'] as $path => $target) {
			$dir = dirname($target);

			if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
				throw new \RuntimeException('Could not make the folder for ' . $path . '. Restore the backup.');
			}

			// Write next to the target, then rename, so no request ever sees half a file
			$temp = $target . '.fc-update';

			if (!copy($base . $path, $temp) || !rename($temp, $target)) {
				@unlink($temp);

				throw new \RuntimeException('Could not write ' . $path . '. Restore the backup.');
			}

			$copied++;
		}

		foreach ($state['remove'] as $target) {
			if (is_file($target) && unlink($target)) {
				$this->pruneDirs(dirname($target));
				$removed++;
			}
		}

		if (function_exists('opcache_reset')) {
			opcache_reset();
		}

		$state['step'] = 'install';

		$this->saveState($state);

		return ['copied' => $copied, 'removed' => $removed];
	}

	/**
	 * Step 5, on the new code: database changes, upgrade scripts, caches, maintenance mode back
	 *
	 * @return array<int, string> what was done
	 */
	public function migrate(bool $manual = false): array {
		// After a copy by hand there is no saved state: run every upgrade script. They are safe to run twice.
		$state = $manual ? ['from' => '0.0.0', 'maintenance' => (int)$this->config->get('config_maintenance')] : $this->state('install');

		$done = [];

		require_once(DIR_SYSTEM . 'helper/db_schema.php');

		foreach (fc_db_sync($this->db, DB_PREFIX) as $change) {
			$done[] = $change;
		}

		$scripts = glob(DIR_SYSTEM . 'upgrade/*.php') ?: [];

		usort($scripts, fn ($a, $b) => version_compare(basename($a, '.php'), basename($b, '.php')));

		foreach ($scripts as $script) {
			$version = basename($script, '.php');

			if (version_compare($version, $state['from'], '>') && version_compare($version, VERSION, '<=')) {
				$upgrade = require $script;

				if (is_callable($upgrade)) {
					$upgrade($this->registry);

					$done[] = 'Ran the ' . $version . ' upgrade';
				}
			}
		}

		// Files copied by hand leave the old versions' files behind: remove the ones nobody changed
		if ($manual) {
			$removed = 0;

			foreach ($this->manifest(DIR_SYSTEM . 'manifest.json')['removed'] ?? [] as $path => $hashes) {
				if (self::languageFile((string)$path)) {
					continue;
				}

				$target = $this->target((string)$path);

				if ($target !== null && is_file($target) && in_array(hash_file('sha256', $target), (array)$hashes, true) && @unlink($target)) {
					$this->pruneDirs(dirname($target));
					$removed++;
				}
			}

			if ($removed) {
				$done[] = 'Removed ' . $removed . ' files of older versions';
			}
		}

		$this->clearCache();

		$this->load->model('setting/setting');
		$this->model_setting_setting->editValue('config', 'config_maintenance', (string)(int)($state['maintenance'] ?? 0));

		$this->writeLog(($manual ? 'Updated the database for ' . VERSION : 'Updated from ' . $state['from'] . ' to ' . VERSION) . ($done ? ': ' . implode('; ', $done) : ''));

		if (!$manual) {
			$this->clean();
		}

		@unlink($this->dir() . 'latest.json');

		return $done;
	}

	/**
	 * Put back the files from a backup. Database changes stay: they only add.
	 */
	public function restore(string $name): int {
		$file = $this->dir() . 'backup/' . basename($name);

		if (!preg_match('/^f-commerce-[\w.-]+\.zip$/', basename($name)) || !is_file($file)) {
			throw new \RuntimeException('That backup does not exist.');
		}

		$zip = new \ZipArchive();

		if ($zip->open($file) !== true) {
			throw new \RuntimeException('The backup could not be opened.');
		}

		$info = json_decode((string)$zip->getFromName('backup.json'), true);

		if (!is_array($info)) {
			$zip->close();

			throw new \RuntimeException('The backup has no description.');
		}

		$count = 0;

		foreach ($info['targets'] as $path => $target) {
			// Paths are taken again from this shop, not from the file, in case the folders moved
			$target = $this->target($path);

			if ($target === null) {
				continue;
			}

			if (in_array($path, $info['created'], true)) {
				if (is_file($target)) {
					unlink($target);
					$count++;
				}

				continue;
			}

			$data = $zip->getFromName('files/' . $path);

			if ($data !== false) {
				if (!is_dir(dirname($target))) {
					mkdir(dirname($target), 0755, true);
				}

				file_put_contents($target . '.fc-update', $data);
				rename($target . '.fc-update', $target);
				$count++;
			}
		}

		$zip->close();

		if (function_exists('opcache_reset')) {
			opcache_reset();
		}

		$this->clearCache();
		$this->clean();

		$this->load->model('setting/setting');
		$this->model_setting_setting->editValue('config', 'config_maintenance', '0');

		$this->writeLog('Restored the backup ' . basename($name) . ' (version ' . $info['from'] . ')');

		return $count;
	}

	/**
	 * @return array<int, array{name: string, size: int, date: int}>
	 */
	public function getBackups(): array {
		$backups = [];

		foreach (glob($this->dir() . 'backup/f-commerce-*.zip') ?: [] as $file) {
			$backups[] = ['name' => basename($file), 'size' => filesize($file), 'date' => filemtime($file)];
		}

		usort($backups, fn ($a, $b) => $b['date'] <=> $a['date']);

		return $backups;
	}

	public function deleteBackup(string $name): void {
		$file = $this->dir() . 'backup/' . basename($name);

		if (preg_match('/^f-commerce-[\w.-]+\.zip$/', basename($name)) && is_file($file)) {
			unlink($file);
		}
	}

	/**
	 * @return array<int, string> newest first
	 */
	public function getLog(): array {
		$file = $this->dir() . 'update.log';

		return is_file($file) ? array_reverse(array_filter(explode("\n", (string)file_get_contents($file)))) : [];
	}

	/**
	 * The step an unfinished update stopped at, or ''
	 */
	public function pending(): string {
		$state = $this->loadState();

		return (string)($state['step'] ?? '');
	}

	/**
	 * Stop an unfinished update before its files are copied
	 */
	public function cancel(): void {
		$state = $this->loadState();

		if (in_array($state['step'] ?? '', ['backup'], true)) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editValue('config', 'config_maintenance', (string)(int)($state['maintenance'] ?? 0));
		}

		$this->clean();
	}

	/**
	 * Where a package path goes on this shop, or null when updates leave it alone.
	 * The admin folder may have been renamed and storage moved, so the configured folders are used.
	 */
	public function target(string $path): ?string {
		$path = ltrim(str_replace('\\', '/', $path), '/');

		if ($path === '' || str_contains($path, '..') || in_array($path, self::KEEP, true)) {
			return null;
		}

		$top = strstr($path, '/', true);
		$rest = $top === false ? '' : substr($path, strlen($top) + 1);

		if ($top === false) {
			// Files in the shop root: index.php, cron.php, error.html, .htaccess.txt and the command line (fc). Not the licence and readme files.
			return preg_match('/^[\w-]+\.(php|html)$/', $path) || $path == '.htaccess.txt' || $path == 'fc' ? DIR_FCOMMERCE . $path : null;
		}

		switch ($top) {
			case 'admin':
				return DIR_APPLICATION . $rest;
			case 'catalog':
				return DIR_CATALOG . $rest;
			case 'system':
				if (str_starts_with($rest, 'storage/')) {
					$storage = substr($rest, 8);

					// Composer libraries and the built-in extension's own package
					if (str_starts_with($storage, 'vendor/') || $storage == 'packages/fcommerce.fcmod.zip') {
						return DIR_STORAGE . $storage;
					}

					return null;
				}

				return DIR_SYSTEM . $rest;
			case 'image':
				// Shop images and the thumbnail cache belong to the shop
				return str_starts_with($rest, 'catalog/') || str_starts_with($rest, 'cache/') ? null : DIR_IMAGE . $rest;
			case 'extension':
				// Only the built-in extension: other extensions update on their own
				return str_starts_with($rest, 'fcommerce/') || $rest == 'index.html' ? DIR_EXTENSION . $rest : null;
			default:
				// install/ is never copied: a working shop must not get an installer back
				return null;
		}
	}

	/**
	 * @return array<int, string> package paths of all files
	 */
	private function packageFiles(string $base): array {
		$files = [];

		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {
			if ($file->isFile()) {
				$files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($base));
			}
		}

		sort($files);

		return $files;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function manifest(string $file): array {
		$manifest = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

		return is_array($manifest) ? $manifest : ['files' => [], 'removed' => []];
	}

	private function writable(string $target): bool {
		if (is_file($target)) {
			return is_writable($target) && is_writable(dirname($target));
		}

		$dir = dirname($target);

		while (!is_dir($dir) && $dir != dirname($dir)) {
			$dir = dirname($dir);
		}

		return is_writable($dir);
	}

	private function clearCache(): void {
		foreach (glob(DIR_CACHE . '*') ?: [] as $file) {
			if (is_file($file) && basename($file) != 'index.html' && !str_starts_with(basename($file), 'rest.rate.')) {
				@unlink($file);
			}
		}

		// Compiled templates
		$this->removeDir(DIR_CACHE . 'template/', false);
	}

	/**
	 * Work folder for updates
	 */
	private function dir(): string {
		$dir = DIR_STORAGE . 'update/';

		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}

		if (!is_file($dir . '.htaccess')) {
			file_put_contents($dir . '.htaccess', "Require all denied\n");
		}

		return $dir;
	}

	/**
	 * Remove the download, the unpacked files and the step state
	 */
	private function clean(): void {
		$dir = $this->dir();

		@unlink($dir . 'package.zip');
		@unlink($dir . 'state.json');

		$this->removeDir($dir . 'package/', true);
	}

	/**
	 * Remove folders left empty, up to the shop's own top folders
	 */
	private function pruneDirs(string $dir): void {
		$stop = array_map(fn ($path) => rtrim($path, '/'), [DIR_FCOMMERCE, DIR_APPLICATION, DIR_CATALOG, DIR_SYSTEM, DIR_STORAGE, DIR_IMAGE, DIR_EXTENSION]);

		$dir = rtrim($dir, '/');

		while ($dir !== '' && !in_array($dir, $stop, true) && is_dir($dir) && count(scandir($dir)) == 2 && @rmdir($dir)) {
			$dir = dirname($dir);
		}
	}

	private function removeDir(string $dir, bool $self): void {
		if (!is_dir($dir)) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

		foreach ($iterator as $file) {
			$file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
		}

		if ($self) {
			@rmdir($dir);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function loadState(): array {
		$file = $this->dir() . 'state.json';

		$state = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

		return is_array($state) ? $state : [];
	}

	/**
	 * The saved state, which must be at $step
	 *
	 * @return array<string, mixed>
	 */
	private function state(string $step): array {
		$state = $this->loadState();

		if (($state['step'] ?? '') != $step) {
			throw new \RuntimeException('The update steps ran out of order. Start again.');
		}

		return $state;
	}

	private function saveState(array $state): void {
		file_put_contents($this->dir() . 'state.json', json_encode($state));
	}

	private function writeLog(string $message): void {
		file_put_contents($this->dir() . 'update.log', date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
	}

	/**
	 * @return array{0: int, 1: string} status and body
	 */
	private function get(string $url, array $headers = []): array {
		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 5,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 20,
			CURLOPT_USERAGENT      => 'f-commerce/' . VERSION,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS
		]);

		$body = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		return [$status, is_string($body) ? $body : ''];
	}

	private function fetch(string $url, string $file): void {
		$handle = fopen($file, 'wb');

		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_FILE           => $handle,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 5,
			CURLOPT_CONNECTTIMEOUT => 15,
			CURLOPT_TIMEOUT        => 600,
			CURLOPT_USERAGENT      => 'f-commerce/' . VERSION,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_FAILONERROR    => true
		]);

		$ok = curl_exec($curl);
		$error = curl_error($curl);

		unset($curl);
		fclose($handle);

		if (!$ok) {
			@unlink($file);

			throw new \RuntimeException('The download failed: ' . $error);
		}
	}
}
