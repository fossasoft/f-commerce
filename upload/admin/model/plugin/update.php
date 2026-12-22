<?php
namespace Fcommerce\Admin\Model\Plugin;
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

		return $this->validSource($source) ? $source : '';
	}

	public function editSource(int $extension_install_id, string $source): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "extension_install` SET `source` = '" . $this->db->escape($source) . "' WHERE `extension_install_id` = '" . (int)$extension_install_id . "'");
	}

	/**
	 * The newest release at the extension's source
	 *
	 * @return array<string, mixed> version, download, sha256, notes, url, update (bool); or error
	 */
	public function check(array $install): array {
		$source = (string)($install['source'] ?? '');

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
		}

		return $release;
	}

	/**
	 * Replace an installed extension with a release. Settings stay, because they are stored by code.
	 *
	 * @return array{version: string, backup: string, modifications: int}
	 */
	public function update(array $install, array $release): array {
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

		$this->fetch((string)$release['download'], $file);

		if (!hash_equals($release['sha256'], hash_file('sha256', $file))) {
			unlink($file);

			throw new \RuntimeException('The download does not match its SHA-256 checksum. It was deleted.');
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
		[$status, $body] = $this->get('https://api.github.com/repos/' . $repo . '/releases/latest', ['Accept: application/vnd.github+json']);

		if ($status != 200) {
			return ['error' => 'GitHub answered ' . ($status ?: 'nothing') . ' for ' . $repo . '.'];
		}

		$release = json_decode($body, true);

		if (!is_array($release) || empty($release['tag_name'])) {
			return ['error' => 'GitHub sent an answer that could not be read.'];
		}

		$asset = [];
		$checksum = '';

		foreach ($release['assets'] ?? [] as $item) {
			$name = (string)$item['name'];

			if ($name == $code . '.fcmod.zip' || (!$asset && str_ends_with($name, '.fcmod.zip'))) {
				$asset = $item;
			} elseif ($name == $code . '.fcmod.zip.sha256' || (!$checksum && str_ends_with($name, '.fcmod.zip.sha256'))) {
				$checksum = (string)$item['browser_download_url'];
			}
		}

		if (!$asset) {
			return ['error' => 'The latest release of ' . $repo . ' has no .fcmod.zip file.'];
		}

		$sha256 = '';

		if (preg_match('/^sha256:([0-9a-f]{64})$/', (string)($asset['digest'] ?? ''), $match)) {
			$sha256 = $match[1];
		} elseif ($checksum) {
			[$status, $body] = $this->get($checksum);

			if ($status == 200 && preg_match('/\b([0-9a-f]{64})\b/', $body, $match)) {
				$sha256 = $match[1];
			}
		}

		return [
			'version'  => ltrim((string)$release['tag_name'], 'vV'),
			'download' => (string)$asset['browser_download_url'],
			'sha256'   => $sha256,
			'notes'    => (string)($release['body'] ?? ''),
			'url'      => (string)($release['html_url'] ?? '')
		];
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
			'version'  => ltrim((string)$data['version'], 'vV'),
			'download' => (string)$data['download'],
			'sha256'   => strtolower((string)($data['sha256'] ?? '')),
			'notes'    => (string)($data['notes'] ?? ''),
			'url'      => filter_var($data['url'] ?? '', FILTER_VALIDATE_URL) ? (string)$data['url'] : ''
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

		curl_close($curl);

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
			CURLOPT_TIMEOUT        => 300,
			CURLOPT_USERAGENT      => 'f-commerce/' . VERSION,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_FAILONERROR    => true
		]);

		$ok = curl_exec($curl);
		$error = curl_error($curl);

		curl_close($curl);
		fclose($handle);

		if (!$ok) {
			@unlink($file);

			throw new \RuntimeException('The download failed: ' . $error);
		}
	}
}
