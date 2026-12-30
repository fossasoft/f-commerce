<?php
namespace Fcommerce\Admin\Model\Plugin;
use Fcommerce\System\Library\Compatibility;
/**
 * Class Update
 *
 * Updates for plugins and themes that were installed by hand. Each extension can name
 * where its updates come from, in install.json ("update") or in Extensions > Installer:
 *
 *   github:owner/repository                 the latest GitHub release, its .fcmod.zip asset
 *   https://example.com/my-plugin.json      a JSON file: {"version", "download", "sha256", "notes"}
 *
 * Every download must match a SHA-256 checksum. There is no public marketplace.
 *
 * @package Fcommerce\Admin\Model\Plugin
 */
class Update extends \Fcommerce\System\Engine\Model {
	/**
	 * What a package or an installed extension says about the f-commerce it is made for
	 *
	 * @param string $code
	 *
	 * @return array{min: string, tested: string}
	 */
	public function compatibility(string $code): array {
		if (!preg_match('/\A[\w.-]+\z/', $code) || $code === '.' || $code === '..') {
			return Compatibility::read([]);
		}

		$file = DIR_EXTENSION . $code . '/install.json';

		return is_file($file) ? Compatibility::read(json_decode((string)file_get_contents($file), true)) : $this->packageCompatibility(DIR_STORAGE . 'packages/' . $code . '.fcmod.zip');
	}

	/**
	 * @param string $file a .fcmod.zip
	 *
	 * @return array{min: string, tested: string}
	 */
	public function packageCompatibility(string $file): array {
		$zip = new \ZipArchive();

		if (!is_file($file) || $zip->open($file, \ZipArchive::RDONLY) !== true) {
			return Compatibility::read([]);
		}

		$info = json_decode((string)$zip->getFromName('install.json', 65536), true);

		$zip->close();

		return Compatibility::read($info);
	}

	/**
	 * Why a package cannot be used in this shop, as text
	 *
	 * @param array{min: string, tested: string} $found
	 *
	 * @return string empty when it can
	 */
	public function needsText(array $found): string {
		$needs = Compatibility::needs($found);

		if ($needs === '') {
			return '';
		}

		$this->load->language('plugin/installer', 'update');

		return sprintf($this->language->get('update_error_needs'), $needs, VERSION);
	}

	/**
	 * Installed extensions that were not tested with the first number of another f-commerce version
	 *
	 * @param string $version
	 *
	 * @return array<int, string> names
	 */
	public function untested(string $version): array {
		$names = [];

		$this->load->model('setting/extension');

		foreach ($this->model_setting_extension->getInstalls(['start' => 0, 'limit' => 1000]) as $install) {
			if ($install['status'] && $install['code'] != 'fcommerce' && Compatibility::untested($this->compatibility((string)$install['code']), $version)) {
				$names[] = strip_tags(html_entity_decode((string)$install['name'], ENT_QUOTES, 'UTF-8'));
			}
		}

		return $names;
	}

	/**
	 * Is this a source updates can come from?
	 */
	public function validSource(string $source): bool {
		return $source === '' || (bool)preg_match('#^github:[\w.-]+/[\w.-]+$#', $source) || (filter_var($source, FILTER_VALIDATE_URL) && str_starts_with($source, 'https://'));
	}

	/**
	 * The source an install.json names: "update", or "github" as owner/repository
	 */
	public function sourceFromInfo(array $info): string {
		$source = trim((string)($info['update'] ?? ''));

		if ($source === '' && !empty($info['github'])) {
			$source = 'github:' . trim((string)$info['github']);
		}

		return $this->validSource($source) ? $this->normalizeSource($source) : '';
	}

	public function editSource(int $extension_install_id, string $source): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "extension_install` SET `source` = '" . $this->db->escape($this->normalizeSource($source)) . "' WHERE `extension_install_id` = '" . (int)$extension_install_id . "'");
	}

	public function setAutoUpdate(int $id, string $source, bool $enabled): void {
		$source = $this->normalizeSource($source);
		$key = 'extension_auto_update_' . $id;

		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting($key, $enabled && str_starts_with($source, 'github:') ? [$key => $source] : []);
	}

	public function getAutoUpdates(): array {
		$query = $this->db->query("SELECT ei.* FROM `" . DB_PREFIX . "extension_install` ei JOIN `" . DB_PREFIX . "setting` s ON s.`store_id` = 0 AND s.`code` = CONCAT('extension_auto_update_', ei.`extension_install_id`) AND s.`key` = s.`code` AND BINARY s.`value` = BINARY ei.`source` WHERE ei.`status` = 1 AND ei.`code` <> 'fcommerce' AND ei.`source` LIKE 'github:%' ORDER BY ei.`extension_install_id`");

		return $query->rows;
	}

	public function autoUpdateEnabled(array $install): bool {
		$key = 'extension_auto_update_' . (int)$install['extension_install_id'];
		$this->load->model('setting/setting');
		$setting = $this->model_setting_setting->getSetting($key);

		return isset($setting[$key]) && $setting[$key] === $install['source'];
	}

	private function normalizeSource(string $source): string {
		$github = $this->parseGithubUrl($source);

		return isset($github['repo']) ? 'github:' . $github['repo'] : $source;
	}

	/**
	 * Read a GitHub repository or release URL. Source archives are refused.
	 *
	 * @return array{repo: string, tag: string, asset: string}|array{error: string}
	 */
	public function parseGithubUrl(string $input): array {
		$input = trim($input);

		if ($input === '') {
			return ['error' => 'github_url'];
		}

		if (preg_match('#^github:([\w.-]+)/([\w.-]+)$#', $input, $match) || (!str_contains($input, '://') && preg_match('#^([\w.-]+)/([\w.-]+)$#', $input, $match))) {
			return $this->githubTarget($match[1], $match[2], '', '');
		}

		$parts = parse_url($input);

		if (!$parts || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || !empty($parts['user']) || !empty($parts['pass'])) {
			return ['error' => 'github_url'];
		}

		$host = strtolower((string)($parts['host'] ?? ''));

		if (($host !== 'github.com' && $host !== 'www.github.com') || isset($parts['port']) && $parts['port'] !== 443) {
			return ['error' => 'github_url'];
		}

		$segments = array_values(array_filter(explode('/', trim((string)($parts['path'] ?? ''), '/')), fn (string $part): bool => $part !== ''));

		if (count($segments) < 2) {
			return ['error' => 'github_url'];
		}

		$owner = $segments[0];
		$repo = (string)preg_replace('/\.git$/', '', $segments[1]);
		$rest = array_slice($segments, 2);

		if ($rest === []) {
			return $this->githubTarget($owner, $repo, '', '');
		}

		if (($rest[0] ?? '') !== 'releases') {
			return ['error' => 'github_url'];
		}

		if (count($rest) === 1 || ($rest === ['releases', 'latest'])) {
			return $this->githubTarget($owner, $repo, '', '');
		}

		if (($rest[1] ?? '') === 'tag' && count($rest) === 3) {
			return $this->githubTarget($owner, $repo, rawurldecode($rest[2]), '');
		}

		if (count($rest) === 4 && $rest[1] === 'download') {
			return $this->githubTarget($owner, $repo, rawurldecode($rest[2]), rawurldecode($rest[3]));
		}

		if (count($rest) === 4 && $rest[1] === 'latest' && $rest[2] === 'download') {
			return $this->githubTarget($owner, $repo, '', rawurldecode($rest[3]));
		}

		return ['error' => 'github_url'];
	}

	/**
	 * Download a published GitHub .fcmod.zip into the installer. Does not deploy files.
	 *
	 * @return array<string, mixed>
	 */
	public function addFromGithub(string $github_url): array {
		if (!function_exists('curl_init')) {
			return ['error' => 'curl'];
		}

		$parsed = $this->parseGithubUrl($github_url);

		if (!empty($parsed['error'])) {
			return $parsed;
		}

		$release = $this->githubRelease($parsed['repo'], $parsed['tag'], $parsed['asset'], '');

		if (!empty($release['error'])) {
			return $release;
		}

		if (!preg_match('/^[0-9a-f]{64}$/', (string)($release['sha256'] ?? ''))) {
			return ['error' => 'github_checksum'];
		}

		$code = (string)$release['code'];
		$source = 'github:' . $parsed['repo'];
		$package = DIR_STORAGE . 'packages/' . $code . '.fcmod.zip';

		$this->load->model('setting/extension');

		if ($this->model_setting_extension->getInstallByCode($code)) {
			return ['error' => 'installed'];
		}

		if (is_file($package)) {
			return ['error' => 'file_exists'];
		}

		$work = DIR_STORAGE . 'update/extensions/';

		if (!is_dir($work)) {
			mkdir($work, 0755, true);
		}

		if (!is_file(DIR_STORAGE . 'update/.htaccess')) {
			file_put_contents(DIR_STORAGE . 'update/.htaccess', "Require all denied\n");
		}

		$file = tempnam($work, 'github-');

		if ($file === false) {
			return ['error' => 'The package could not be stored.'];
		}

		$claimed = false;

		try {
			$this->fetch((string)$release['download'], $file, true, !empty($release['private']));
			$checksum = hash_file('sha256', $file);

			if ($checksum === false || !hash_equals((string)$release['sha256'], $checksum)) {
				return ['error' => 'github_checksum'];
			}

			$info = $this->inspectPackage($file, $code);

			if (($needs = $this->needsText(Compatibility::read($info))) !== '') {
				return ['error' => $needs];
			}

			if (!is_dir(DIR_STORAGE . 'packages') && !@mkdir(DIR_STORAGE . 'packages', 0755, true) && !is_dir(DIR_STORAGE . 'packages')) {
				return ['error' => 'The package could not be stored.'];
			}

			// Publish only if the destination does not exist. Another request may be adding the same package.
			if (!@link($file, $package)) {
				return ['error' => is_file($package) ? 'file_exists' : 'The package could not be stored.'];
			}

			$claimed = true;
			$install_id = $this->model_setting_extension->addInstall([
				'extension_id'          => 0,
				'extension_download_id' => 0,
				'name'                  => $info['name'],
				'description'           => $info['description'],
				'code'                  => $code,
				'version'               => $info['version'],
				'author'                => $info['author'],
				'link'                  => $info['link'],
				'source'                => $source
			]);
		} catch (\RuntimeException $error) {
			if ($claimed) {
				@unlink($package);

				return ['error' => 'The package could not be registered.'];
			}

			return ['error' => $error->getMessage()];
		} catch (\Throwable $error) {
			if ($claimed) {
				@unlink($package);
			}

			return ['error' => 'The package could not be registered.'];
		} finally {
			@unlink($file);
		}

		return [
			'code'                  => $code,
			'name'                  => (string)$info['name'],
			'version'               => (string)$info['version'],
			'source'                => $source,
			'extension_install_id'  => $install_id
		];
	}

	/**
	 * Check a package file without extracting it.
	 *
	 * @return array<string, string>
	 */
	public function inspectPackage(string $file, string $code): array {
		if (!preg_match('/\A[a-z0-9_]{1,128}\z/', $code) || $code === '.' || $code === '..') {
			throw new \RuntimeException('github_identity');
		}

		$zip = new \ZipArchive();

		if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
			throw new \RuntimeException('unzip');
		}

		try {
			$manifest = $zip->statName('install.json');

			if (!$manifest || $manifest['size'] > 65536) {
				throw new \RuntimeException('install');
			}

			$info = json_decode((string)$zip->getFromIndex($manifest['index'], 65536), true);

			if (!is_array($info)) {
				throw new \RuntimeException('install');
			}

			$bytes = 0;

			if ($zip->numFiles > 10000) {
				throw new \RuntimeException('github_size');
			}

			for ($i = 0; $i < $zip->numFiles; $i++) {
				$name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
				$stat = $zip->statIndex($i);

				if (!$stat || $name === '' || $name[0] === '/' || in_array('..', explode('/', $name), true)) {
					throw new \RuntimeException('github_unsafe');
				}

				$bytes += (int)($stat['size'] ?? 0);

				if ($stat['size'] > 33554432 || $bytes > 268435456) {
					throw new \RuntimeException('github_size');
				}
			}
		} finally {
			$zip->close();
		}

		foreach (['name', 'version', 'author', 'description', 'link', 'code'] as $key) {
			$value = $info[$key] ?? '';

			if (!is_string($value)) {
				throw new \RuntimeException('install');
			}

			$info[$key] = trim($value);
		}

		if ($info['code'] !== '' && $info['code'] !== $code) {
			throw new \RuntimeException('github_identity');
		}

		if ($info['name'] === '' || strlen($info['name']) > 128 || $info['author'] === '' || strlen($info['author']) > 128 || strlen($info['link']) > 255 || !preg_match('/\A[0-9][0-9A-Za-z.+_-]{0,127}\z/', $info['version'])) {
			throw new \RuntimeException('install');
		}

		if (!str_starts_with($info['link'], 'https://') || !filter_var($info['link'], FILTER_VALIDATE_URL)) {
			$info['link'] = '';
		}

		return $info;
	}

	/**
	 * @return array{repo: string, tag: string, asset: string}|array{error: string}
	 */
	private function githubTarget(string $owner, string $repo, string $tag, string $asset): array {
		if (!preg_match('/\A[\w.-]+\z/', $owner) || !preg_match('/\A[\w.-]+\z/', $repo) || $owner === '.' || $owner === '..' || $repo === '.' || $repo === '..') {
			return ['error' => 'github_url'];
		}

		if ($tag !== '' && (!preg_match('/\A[^\/\\\\]+\z/', $tag) || str_contains($tag, '..'))) {
			return ['error' => 'github_url'];
		}

		if ($asset !== '' && (!preg_match('/\A[a-z0-9_]{1,128}\.fcmod\.zip\z/', $asset))) {
			return ['error' => 'github_asset'];
		}

		return ['repo' => $owner . '/' . $repo, 'tag' => $tag, 'asset' => $asset];
	}

	/**
	 * The newest release at the extension's source
	 *
	 * @return array<string, mixed> version, download, sha256, notes, url, update (bool), needs (the f-commerce version to update to first); or error
	 */
	public function check(array $install): array {
		$source = $this->normalizeSource((string)($install['source'] ?? ''));

		if ($source === '') {
			return ['error' => 'no_source'];
		}

		if (str_starts_with($source, 'github:')) {
			$release = $this->github(substr($source, 7), (string)$install['code']);
		} else {
			$release = $this->manifest($source);
		}

		if (empty($release['error'])) {
			$release['update'] = version_compare((string)$release['version'], (string)$install['version'], '>');

			// The tag of a GitHub release is not always the version of the package: a repository can publish several
			// packages, or a theme together with a shop. Only the install.json inside the package tells.
			if ($release['update'] && str_starts_with($source, 'github:') && preg_match('/^[0-9a-f]{64}$/', (string)$release['sha256'])) {
				$version = $this->publishedVersion($release, (string)$install['code']);

				if (isset($version['error'])) {
					return $version;
				}

				$release['version'] = $version['version'];
				$release['update'] = version_compare($version['version'], (string)$install['version'], '>');
				$release['fcommerce'] = $version['fcommerce'];
			}

			// A newer version that this shop is too old for is not an update yet
			$release['needs'] = $release['update'] ? Compatibility::needs(Compatibility::read($release)) : '';

			if ($release['needs'] !== '') {
				$release['update'] = false;
			}
		}

		return $release;
	}

	/**
	 * Check, but ask GitHub about the same extension only once in a while. For pages that check by themselves.
	 *
	 * @return array<string, mixed>
	 */
	public function checkCached(array $install, bool $fresh = false): array {
		$key = 'plugin.check.' . md5(VERSION . '|' . $install['code'] . '|' . $install['version'] . '|' . ($install['source'] ?? ''));
		$release = $fresh ? [] : $this->cache->get($key);

		if (!is_array($release) || !$release) {
			$release = $this->check($install);

			unset($release['notes']);

			$this->cache->set($key, $release, empty($release['error']) ? 21600 : 900);
		}

		return $release;
	}

	/**
	 * What an error of this model says to the user, as HTML
	 */
	public function errorText(string $error): string {
		$this->load->language('plugin/installer', 'update');

		$key = 'update_error_' . $error;
		$text = $this->language->get($key);

		return $text !== $key ? $text : htmlspecialchars($error, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * The version in the install.json of a published package, and the f-commerce it is made for. Remembered by checksum, so
	 * a package is read once.
	 *
	 * @param array<string, mixed> $release
	 *
	 * @return array{version: string, fcommerce: array{min: string, tested: string}}|array{error: string}
	 */
	private function publishedVersion(array $release, string $code): array {
		$key = 'plugin.release.' . $release['sha256'];
		$published = $this->cache->get($key);

		if (is_array($published) && !empty($published['version'])) {
			return $published;
		}

		$work = DIR_STORAGE . 'update/extensions/';

		if (!is_dir($work)) {
			mkdir($work, 0755, true);
		}

		$file = tempnam($work, 'check-');

		if ($file === false) {
			return ['error' => 'The package could not be stored.'];
		}

		try {
			$this->fetch((string)$release['download'], $file, true, !empty($release['private']));

			if (!hash_equals((string)$release['sha256'], (string)hash_file('sha256', $file))) {
				return ['error' => 'The download does not match its SHA-256 checksum. It was deleted.'];
			}

			$info = $this->inspectPackage($file, $code);
			$published = ['version' => $info['version'], 'fcommerce' => Compatibility::read($info)];
		} catch (\RuntimeException $error) {
			return ['error' => $error->getMessage()];
		} finally {
			@unlink($file);
		}

		$this->cache->set($key, $published, 2592000);

		return $published;
	}

	/**
	 * Replace an installed extension with a release. Settings stay, because they are stored by code.
	 *
	 * @return array{version: string, backup: string, modifications: int}
	 */
	public function update(array $install, array $release): array {
		$id = (int)$install['extension_install_id'];
		$lock = 'fc_extension_' . substr(hash('sha256', DB_DATABASE . DB_PREFIX . $id), 0, 40);

		if (!(int)$this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 0) AS `ok`")->row['ok']) {
			throw new \RuntimeException('This extension is already updating.');
		}

		try {
			$this->load->model('setting/extension');
			$current = $this->model_setting_extension->getInstall($id);

			if (!$current || !$current['status'] || $current['source'] !== $install['source'] || $current['version'] !== $install['version']) {
				throw new \RuntimeException('The extension changed while checking for updates. Check again.');
			}

			return $this->updatePackage($current, $release);
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')");
		}
	}

	private function updatePackage(array $install, array $release): array {
		$code = (string)$install['code'];

		if ($code === 'fcommerce') {
			throw new \RuntimeException('The built-in extension updates with f-commerce itself.');
		}

		if (!preg_match('/^[0-9a-f]{64}$/', (string)($release['sha256'] ?? ''))) {
			throw new \RuntimeException('The release has no SHA-256 checksum, so it cannot be checked.');
		}

		if (!str_starts_with((string)$release['download'], 'https://')) {
			throw new \RuntimeException('The download address is not secure.');
		}

		$work = DIR_STORAGE . 'update/extensions/';

		if (!is_dir($work)) {
			mkdir($work, 0755, true);
		}

		if (!is_file(DIR_STORAGE . 'update/.htaccess')) {
			file_put_contents(DIR_STORAGE . 'update/.htaccess', "Require all denied\n");
		}

		$file = $work . $code . '.download.zip';

		$github = str_starts_with($this->normalizeSource((string)($install['source'] ?? '')), 'github:');
		$this->fetch((string)$release['download'], $file, $github, !empty($release['private']));

		if (!hash_equals($release['sha256'], hash_file('sha256', $file))) {
			unlink($file);

			throw new \RuntimeException('The download does not match its SHA-256 checksum. It was deleted.');
		}

		if ($github) {
			try {
				$info = $this->inspectPackage($file, $code);

				if (!version_compare($info['version'], (string)$install['version'], '>')) {
					throw new \RuntimeException('The published package is not newer than the installed extension.');
				}
			} catch (\RuntimeException $error) {
				unlink($file);

				throw $error;
			}
		}

		return $this->apply($install, $file);
	}

	/**
	 * Replace an installed extension with a package file, downloaded or uploaded by hand.
	 * The file is moved into storage as the extension's package.
	 *
	 * @return array{version: string, backup: string, modifications: int}
	 */
	public function apply(array $install, string $file): array {
		$code = (string)$install['code'];

		if ($code === 'fcommerce') {
			throw new \RuntimeException('The built-in extension updates with f-commerce itself.');
		}

		$work = DIR_STORAGE . 'update/extensions/';

		if (!is_dir($work)) {
			mkdir($work, 0755, true);
		}

		$zip = new \ZipArchive();

		if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
			unlink($file);

			throw new \RuntimeException('The download is not a zip file.');
		}

		$info = json_decode((string)$zip->getFromName('install.json'), true);

		if (!is_array($info)) {
			$zip->close();
			unlink($file);

			throw new \RuntimeException('The download has no install.json.');
		}

		if (!empty($info['code']) && $info['code'] !== $code) {
			$zip->close();
			unlink($file);

			throw new \RuntimeException('The download is for another extension (' . $info['code'] . ').');
		}

		if (($needs = $this->needsText(Compatibility::read($info))) !== '') {
			$zip->close();
			unlink($file);

			throw new \RuntimeException($needs);
		}

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = str_replace('\\', '/', (string)$zip->getNameIndex($i));

			if ($name === '' || $name[0] == '/' || in_array('..', explode('/', $name), true)) {
				$zip->close();
				unlink($file);

				throw new \RuntimeException('The download holds an unsafe path: ' . $name);
			}
		}

		// Back up the installed files and package
		$backup = $code . '-' . preg_replace('/[^\w.-]/', '', (string)$install['version']) . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
		$this->backup(DIR_EXTENSION . $code . '/', DIR_STORAGE . 'packages/' . $code . '.fcmod.zip', $work . $backup);

		// Unpack next to the old folder, then swap the two, so the shop never sees a half copied extension
		$fresh = DIR_EXTENSION . '.' . $code . '-new/';
		$old = DIR_EXTENSION . '.' . $code . '-old/';

		$this->removeDir($fresh);
		$this->removeDir($old);

		mkdir($fresh, 0755, true);

		$this->load->model('setting/extension');

		$known = array_column($this->model_setting_extension->getPathsByExtensionInstallId((int)$install['extension_install_id']), 'path');
		$skipped = [];

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = str_replace('\\', '/', (string)$zip->getNameIndex($i));

			if (str_ends_with($name, '/') || str_starts_with($name, 'fcmod/')) {
				continue;
			}

			if (str_starts_with($name, 'image/')) {
				$target = DIR_IMAGE . substr($name, 6);
				$record = $name;
			} elseif (str_starts_with($name, 'system/storage/')) {
				$target = DIR_STORAGE . substr($name, 15);
				$record = $name;
			} else {
				$target = $fresh . $name;
				$record = '';
			}

			// Never write over a shop file that this extension did not install
			if ($record !== '' && file_exists($target) && !in_array($record, $known, true)) {
				$skipped[] = $name;

				continue;
			}

			if (!is_dir(dirname($target))) {
				mkdir(dirname($target), 0755, true);
			}

			if (file_put_contents($target, $zip->getFromIndex($i)) === false) {
				$zip->close();
				$this->removeDir($fresh);

				throw new \RuntimeException('Could not write ' . $name . '. Nothing was changed in the extension folder.');
			}

			// Files outside the extension folder are recorded, so uninstall removes them
			if ($record !== '' && !in_array($record, $known, true)) {
				$this->model_setting_extension->addPath((int)$install['extension_install_id'], $record);
			}
		}

		$zip->close();

		if (is_dir(DIR_EXTENSION . $code)) {
			rename(DIR_EXTENSION . $code, rtrim($old, '/'));
		}

		rename(rtrim($fresh, '/'), DIR_EXTENSION . $code);

		$this->removeDir($old);

		// The package stays in storage so the extension can be reinstalled
		rename($file, DIR_STORAGE . 'packages/' . $code . '.fcmod.zip');

		$version = (string)($info['version'] ?? '');

		$this->db->query("UPDATE `" . DB_PREFIX . "extension_install` SET `version` = '" . $this->db->escape($version) . "', `name` = '" . $this->db->escape(strip_tags((string)($info['name'] ?? $install['name']))) . "', `description` = '" . $this->db->escape(nl2br(strip_tags((string)($info['description'] ?? '')))) . "', `link` = '" . $this->db->escape((string)($info['link'] ?? $install['link'])) . "' WHERE `extension_install_id` = '" . (int)$install['extension_install_id'] . "'");

		// A source set by hand in the admin wins over the package's
		if (($source = $this->sourceFromInfo($info)) !== '' && empty($install['source'])) {
			$this->editSource((int)$install['extension_install_id'], $source);
		}

		$modifications = $this->modifications((int)$install['extension_install_id'], DIR_STORAGE . 'packages/' . $code . '.fcmod.zip');

		if (function_exists('opcache_reset')) {
			opcache_reset();
		}

		if ($skipped) {
			$this->log->write('Extension update ' . $code . ' skipped files it does not own: ' . implode(', ', array_slice($skipped, 0, 20)));
		}

		return ['version' => $version, 'backup' => $backup, 'modifications' => $modifications, 'skipped' => $skipped];
	}

	/**
	 * Replace the extension's modifications with the ones in the new package, keeping which were on
	 *
	 * @return int how many are switched on (they need a refresh in Extensions > Modifications)
	 */
	private function modifications(int $extension_install_id, string $package): int {
		$status = [];

		foreach ($this->db->query("SELECT `code`, `status` FROM `" . DB_PREFIX . "modification` WHERE `extension_install_id` = '" . (int)$extension_install_id . "'")->rows as $row) {
			$status[$row['code']] = (int)$row['status'];
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "modification` WHERE `extension_install_id` = '" . (int)$extension_install_id . "'");

		$zip = new \ZipArchive();

		if ($zip->open($package, \ZipArchive::RDONLY) !== true) {
			return 0;
		}

		$this->load->model('setting/modification');

		$on = 0;

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);

			if (!str_starts_with($name, 'fcmod/') || !str_ends_with($name, '.fcmod.xml')) {
				continue;
			}

			$code = basename($name, '.fcmod.xml');
			$xml = (string)$zip->getFromIndex($i);

			if ($xml === '' || $this->model_setting_modification->getModificationByCode($code)) {
				continue;
			}

			$dom = new \DOMDocument('1.0', 'UTF-8');

			if (!@$dom->loadXML($xml)) {
				continue;
			}

			$tag = fn (string $tag): string => (string)($dom->getElementsByTagName($tag)->item(0)?->nodeValue ?? '');

			$this->model_setting_modification->addModification([
				'extension_install_id' => $extension_install_id,
				'name'                 => strip_tags($tag('name')),
				'description'          => nl2br(strip_tags($tag('description'))),
				'code'                 => $code,
				'author'               => $tag('author'),
				'version'              => $tag('version'),
				'link'                 => $tag('link'),
				'xml'                  => $xml,
				'status'               => $status[$code] ?? 0
			]);

			$on += $status[$code] ?? 0;
		}

		$zip->close();

		return $on;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function github(string $repo, string $code): array {
		return $this->githubRelease($repo, '', '', $code);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function githubRelease(string $repo, string $tag, string $assetName, string $code): array {
		if (!preg_match('#\A[\w.-]+/[\w.-]+\z#', $repo)) {
			return ['error' => 'github_url'];
		}

		$path = $tag === '' ? '/releases/latest' : '/releases/tags/' . rawurlencode($tag);

		$api = 'https://api.github.com/repos/' . $repo;
		$private = false;

		[$status, $body] = $this->get($api . $path, ['Accept: application/vnd.github+json'], true);

		// GitHub answers 404 for a private repository, and 403 or 429 when this server asked too often. Try again as the
		// connected account, if there is one.
		if (in_array($status, [401, 403, 404, 429], true)) {
			$this->load->model('plugin/github');

			if ($this->model_plugin_github->token() !== '') {
				$private = true;

				[$status, $body] = $this->get($api . $path, ['Accept: application/vnd.github+json'], true, true);
			}
		}

		if ($status == 401 && $private) {
			$this->model_plugin_github->end();

			return ['error' => 'github_ended'];
		}

		if ($status == 404) {
			return ['error' => $private ? 'github_no_access' : 'github_private'];
		}

		if ($status == 403 || $status == 429) {
			return ['error' => 'github_limit'];
		}

		if ($status != 200) {
			return ['error' => $tag === '' && $assetName === '' && $code !== '' ? 'GitHub answered ' . ($status ?: 'nothing') . ' for ' . $repo . '.' : 'github_release'];
		}

		$release = json_decode($body, true);

		if (!is_array($release) || empty($release['tag_name']) || !empty($release['draft'])) {
			return ['error' => $code !== '' && $tag === '' ? 'GitHub sent an answer that could not be read.' : 'github_release'];
		}

		$packages = [];
		$checksums = [];

		foreach ($release['assets'] ?? [] as $item) {
			$name = (string)($item['name'] ?? '');

			if (str_ends_with($name, '.fcmod.zip')) {
				$packages[$name] = $item;
			} elseif (str_ends_with($name, '.fcmod.zip.sha256')) {
				$checksums[$name] = $item;
			}
		}

		$asset = [];

		if ($assetName !== '') {
			$asset = $packages[$assetName] ?? [];
		} elseif ($code !== '') {
			$asset = $packages[$code . '.fcmod.zip'] ?? [];
		} elseif (count($packages) === 1) {
			$asset = reset($packages) ?: [];
		} elseif (count($packages) > 1) {
			return ['error' => 'github_asset'];
		}

		if (!$asset) {
			return ['error' => $code !== '' ? 'The latest release of ' . $repo . ' has no .fcmod.zip file.' : 'github_asset'];
		}

		$name = (string)$asset['name'];
		$picked = basename($name, '.fcmod.zip');
		$download = (string)($asset['browser_download_url'] ?? '');

		if (($code === '' && !preg_match('/\A[a-z0-9_]{1,128}\z/', $picked)) || !$this->githubDownloadUrl($download, $repo)) {
			return ['error' => $code !== '' ? 'The latest release of ' . $repo . ' has no .fcmod.zip file.' : 'github_asset'];
		}

		$sha256 = '';
		$checksum = $checksums[$name . '.sha256'] ?? [];

		if (preg_match('/^sha256:([0-9a-f]{64})$/', (string)($asset['digest'] ?? ''), $match)) {
			$sha256 = $match[1];
		} elseif ($checksum && $this->githubDownloadUrl((string)($checksum['browser_download_url'] ?? ''), $repo)) {
			[$status, $body] = $this->get($private ? $api . '/releases/assets/' . (int)$checksum['id'] : (string)$checksum['browser_download_url'], $private ? ['Accept: application/octet-stream'] : [], true, $private);

			if ($status == 200 && preg_match('/\b([0-9a-f]{64})\b/', $body, $match)) {
				$sha256 = $match[1];
			}
		}

		return [
			'code'     => $picked,
			'version'  => ltrim((string)$release['tag_name'], 'vV'),
			// Files of a private repository only come from the API, with the token
			'download' => $private ? $api . '/releases/assets/' . (int)$asset['id'] : $download,
			'private'  => $private,
			'sha256'   => $sha256,
			'notes'    => (string)($release['body'] ?? ''),
			'url'      => (string)($release['html_url'] ?? '')
		];
	}

	private function githubDownloadUrl(string $url, string $repo): bool {
		return (bool)preg_match('#\Ahttps://github\.com/' . preg_quote($repo, '#') . '/releases/download/[^/]+/[^/]+\z#i', $url);
	}

	private function githubHost(string $url): bool {
		$host = strtolower((string)parse_url($url, PHP_URL_HOST));

		return in_array($host, ['github.com', 'api.github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'], true);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function manifest(string $url): array {
		[$status, $body] = $this->get($url, ['Accept: application/json']);

		if ($status != 200) {
			return ['error' => 'The update address answered ' . ($status ?: 'nothing') . '.'];
		}

		$data = json_decode($body, true);

		if (!is_array($data) || empty($data['version']) || empty($data['download'])) {
			return ['error' => 'The update file needs "version" and "download".'];
		}

		return [
			'version'   => ltrim((string)$data['version'], 'vV'),
			'download'  => (string)$data['download'],
			'sha256'    => strtolower((string)($data['sha256'] ?? '')),
			'notes'     => (string)($data['notes'] ?? ''),
			'url'       => filter_var($data['url'] ?? '', FILTER_VALIDATE_URL) ? (string)$data['url'] : '',
			'fcommerce' => Compatibility::read($data)
		];
	}

	private function backup(string $dir, string $package, string $file): void {
		$zip = new \ZipArchive();

		if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			throw new \RuntimeException('The backup could not be made.');
		}

		if (is_dir($dir)) {
			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

			foreach ($iterator as $item) {
				if ($item->isFile()) {
					$zip->addFile($item->getPathname(), 'extension/' . substr(str_replace('\\', '/', $item->getPathname()), strlen($dir)));
				}
			}
		}

		if (is_file($package)) {
			$zip->addFile($package, basename($package));
		}

		if (!$zip->close()) {
			throw new \RuntimeException('The backup could not be written.');
		}
	}

	private function removeDir(string $dir): void {
		if (!is_dir($dir)) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

		foreach ($iterator as $item) {
			$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
		}

		rmdir($dir);
	}

	/**
	 * @return array{0: int, 1: string}
	 */
	private function get(string $url, array $headers = [], bool $github = false, bool $private = false): array {
		if (!str_starts_with($url, 'https://') || ($github && !$this->githubHost($url))) {
			return [0, ''];
		}

		if ($private) {
			$headers[] = $this->authorization($url);
		}

		$body = '';
		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 5,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 20,
			CURLOPT_USERAGENT      => 'f-commerce/' . VERSION,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_WRITEFUNCTION  => function ($curl, string $chunk) use (&$body): int {
				if (strlen($body) + strlen($chunk) > 2097152) {
					return 0;
				}

				$body .= $chunk;

				return strlen($chunk);
			}
		]);

		curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$final = (string)curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);

		unset($curl);

		if ($github && !$this->githubHost($final)) {
			return [0, ''];
		}

		return [$status, $body];
	}

	private function fetch(string $url, string $file, bool $github = false, bool $private = false): void {
		if (!str_starts_with($url, 'https://') || ($github && !$this->githubHost($url))) {
			throw new \RuntimeException('The download address is not secure.');
		}

		$headers = $private ? ['Accept: application/octet-stream', $this->authorization($url)] : [];

		$handle = fopen($file, 'wb');

		if ($handle === false) {
			throw new \RuntimeException('The download failed: could not write the file.');
		}

		$limit = $this->downloadLimit();
		$written = 0;
		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 5,
			CURLOPT_CONNECTTIMEOUT => 15,
			CURLOPT_TIMEOUT        => 300,
			CURLOPT_USERAGENT      => 'f-commerce/' . VERSION,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_FAILONERROR    => true,
			CURLOPT_WRITEFUNCTION  => function ($curl, string $chunk) use ($handle, $limit, &$written): int {
				$written += strlen($chunk);

				if ($written > $limit) {
					return 0;
				}

				$done = fwrite($handle, $chunk);

				return $done === false ? 0 : $done;
			}
		]);

		$ok = curl_exec($curl);
		$error = curl_error($curl);
		$final = (string)curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);

		unset($curl);
		fclose($handle);

		if (!$ok || ($github && !$this->githubHost($final)) || !is_file($file) || filesize($file) > $limit) {
			@unlink($file);

			throw new \RuntimeException($written > $limit ? 'github_size' : 'The download failed: ' . $error);
		}
	}

	/**
	 * The header that signs in at GitHub. It belongs to api.github.com alone: curl leaves it out when GitHub redirects
	 * to the server that holds the file.
	 */
	private function authorization(string $url): string {
		if (strtolower((string)parse_url($url, PHP_URL_HOST)) !== 'api.github.com') {
			throw new \RuntimeException('The download address is not secure.');
		}

		$this->load->model('plugin/github');

		return 'Authorization: Bearer ' . $this->model_plugin_github->token();
	}

	private function downloadLimit(): int {
		$upload = ini_parse_quantity((string)ini_get('upload_max_filesize'));

		return max(1048576, min(67108864, $upload ?: 67108864));
	}
}
