<?php
namespace Fcommerce\Admin\Model\Design;
/**
 * Class Theme Installer
 *
 * Installs, activates and removes store themes. A theme is an extension package (.fcmod.zip)
 * with at least one admin/controller/theme/<code>.php and its files in catalog/view/theme/<code>/.
 *
 * @package Fcommerce\Admin\Model\Design
 */
class ThemeInstaller extends \Fcommerce\System\Engine\Model {
	/**
	 * Read a package and list the themes in it
	 *
	 * @param string $file
	 *
	 * @return array{info: array<string, mixed>, themes: array<int, string>, error: string}
	 */
	public function inspect(string $file): array {
		$result = ['info' => [], 'themes' => [], 'error' => ''];

		$zip = new \ZipArchive();

		if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
			$result['error'] = 'unzip';

			return $result;
		}

		$info = json_decode((string)$zip->getFromName('install.json'), true);

		if (!is_array($info)) {
			$zip->close();

			$result['error'] = 'install';

			return $result;
		}

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = str_replace('\\', '/', (string)$zip->getNameIndex($i));

			if ($name === '' || $name[0] == '/' || in_array('..', explode('/', $name), true)) {
				$zip->close();

				$result['error'] = 'path';

				return $result;
			}

			if (preg_match('#^admin/controller/theme/([a-z0-9_]+)\.php$#', $name, $match)) {
				$result['themes'][] = $match[1];
			}
		}

		$zip->close();

		$result['info'] = $info;

		return $result;
	}

	/**
	 * Unpack a package into the extension folder, recording each file and folder
	 *
	 * @param int    $extension_install_id
	 * @param string $code
	 * @param string $file
	 *
	 * @return void
	 */
	public function extract(int $extension_install_id, string $code, string $file): void {
		$this->load->model('setting/extension');

		$zip = new \ZipArchive();

		if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
			throw new \RuntimeException('unzip');
		}

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$source = (string)$zip->getNameIndex($i);
			$destination = str_replace('\\', '/', $source);

			if ($destination === '' || $destination[0] == '/' || in_array('..', explode('/', $destination), true)) {
				continue;
			}

			// Modifications are not part of a theme: they are installed from Extensions > Installer
			if (str_starts_with($destination, 'fcmod/')) {
				continue;
			}

			$path = $code . '/' . $destination;
			$base = DIR_EXTENSION;
			$prefix = '';

			if (str_starts_with($destination, 'image/')) {
				$path = $destination;
				$base = substr(DIR_IMAGE, 0, -6);
			}

			if (str_starts_with($destination, 'system/storage/')) {
				$path = substr($destination, 15);
				$base = DIR_STORAGE;
				$prefix = 'system/storage/';
			}

			$path_new = '';

			foreach (explode('/', dirname($path)) as $directory) {
				$path_new = $path_new === '' ? $directory : $path_new . '/' . $directory;

				if (!is_dir($base . $path_new . '/') && mkdir($base . $path_new . '/', 0755)) {
					$this->model_setting_extension->addPath($extension_install_id, $prefix . $path_new);
				}
			}

			if (!str_ends_with($source, '/') && !is_file($base . $path) && file_put_contents($base . $path, $zip->getFromIndex($i)) !== false) {
				$this->model_setting_extension->addPath($extension_install_id, $prefix . $path);
			}
		}

		$zip->close();

		$this->model_setting_extension->editStatus($extension_install_id, true);

		if (function_exists('opcache_reset')) {
			opcache_reset();
		}
	}

	/**
	 * Remove the files a package installed
	 *
	 * @param array<string, mixed> $install
	 *
	 * @return void
	 */
	public function removeFiles(array $install): void {
		$this->load->model('setting/extension');

		$code = (string)$install['code'];

		if ($code === '' || $code === 'fcommerce' || $code === 'fcmod') {
			return;
		}

		$this->removeDir(DIR_EXTENSION . $code . '/');

		$results = $this->model_setting_extension->getPathsByExtensionInstallId((int)$install['extension_install_id']);

		rsort($results);

		foreach ($results as $result) {
			$path = '';

			if (str_starts_with($result['path'], 'image/')) {
				$path = DIR_IMAGE . substr($result['path'], 6);
			}

			if (str_starts_with($result['path'], 'system/storage/')) {
				$path = DIR_STORAGE . substr($result['path'], 15);
			}

			// A folder or file that another extension also installed stays
			if ($path && $this->model_setting_extension->getTotalPaths($result['path']) < 2) {
				if (is_file($path)) {
					unlink($path);
				} elseif (is_dir($path)) {
					@rmdir($path);
				}
			}

			$this->model_setting_extension->deletePath((int)$result['extension_path_id']);
		}

		$this->load->model('setting/modification');

		$this->model_setting_modification->deleteModificationsByExtensionInstallId((int)$install['extension_install_id']);

		if (is_file(DIR_STORAGE . 'packages/' . $code . '.fcmod.zip')) {
			unlink(DIR_STORAGE . 'packages/' . $code . '.fcmod.zip');
		}

		$this->model_setting_extension->deleteInstall((int)$install['extension_install_id']);

		if (function_exists('opcache_reset')) {
			opcache_reset();
		}
	}

	/**
	 * Use a theme in a store
	 *
	 * @param int    $store_id
	 * @param string $code
	 *
	 * @return void
	 */
	public function setTheme(int $store_id, string $code): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `code` = 'config' AND `key` = 'config_theme'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = 'config', `key` = 'config_theme', `value` = '" . $this->db->escape($code) . "', `serialized` = '0'");
	}

	/**
	 * Delete a folder and everything in it
	 *
	 * @param string $directory
	 *
	 * @return void
	 */
	private function removeDir(string $directory): void {
		if (!is_dir($directory)) {
			return;
		}

		$items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

		foreach ($items as $item) {
			$item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
		}

		rmdir($directory);
	}
}
