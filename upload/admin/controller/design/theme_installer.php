<?php
namespace Fcommerce\Admin\Controller\Design;
/**
 * Class Theme Installer
 *
 * Design > Themes: upload a theme package, use a theme in a store, and remove themes.
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class ThemeInstaller extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/theme_installer');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('design/theme_installer', 'user_token=' . $this->session->data['user_token'])
		];

		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), ini_get('upload_max_filesize'));
		$data['config_file_max_size'] = ((int)preg_filter('/[^0-9]/', '', ini_get('upload_max_filesize')) * 1024 * 1024);

		$data['theme_builder'] = $this->url->link('design/theme_builder', 'user_token=' . $this->session->data['user_token']);
		$data['docs'] = 'https://docs.f-commerce.io/themes';

		$data['list'] = $this->getList();
		$data['github'] = $this->load->controller('plugin/github.panel');

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/theme_installer', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('design/theme_installer');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$this->load->language('design/theme_installer');

		$this->load->model('setting/extension');
		$this->load->model('setting/setting');
		$this->load->model('setting/store');

		$stores = [];

		$stores[] = [
			'store_id' => 0,
			'name'     => $this->config->get('config_name'),
			'theme'    => $this->model_setting_setting->getValue('config_theme', 0)
		];

		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[] = [
				'store_id' => (int)$store['store_id'],
				'name'     => $store['name'],
				'theme'    => $this->model_setting_setting->getValue('config_theme', (int)$store['store_id'])
			];
		}

		$installed = array_column($this->model_setting_extension->getExtensionsByType('theme'), 'extension', 'code');

		$data['themes'] = [];

		foreach (glob(DIR_EXTENSION . '*/admin/controller/theme/*.php') ?: [] as $file) {
			$path = substr($file, strlen(DIR_EXTENSION));
			$extension = substr($path, 0, strpos($path, '/'));
			$code = basename($file, '.php');

			$this->language->addPath('extension/' . $extension, DIR_EXTENSION . $extension . '/admin/language/');
			$this->load->language('extension/' . $extension . '/theme/' . $code, 'theme_' . $code);

			$name = $this->language->get('theme_' . $code . '_heading_title');

			if ($name == 'theme_' . $code . '_heading_title') {
				$name = ucwords(str_replace('_', ' ', $code));
			}

			$install = $extension == 'fcommerce' ? [] : $this->model_setting_extension->getInstallByCode($extension);

			if (is_file(DIR_EXTENSION . $extension . '/admin/view/image/' . $code . '.png')) {
				$image = HTTP_CATALOG . 'extension/' . $extension . '/admin/view/image/' . $code . '.png?v=' . filemtime(DIR_EXTENSION . $extension . '/admin/view/image/' . $code . '.png');
			} else {
				$image = HTTP_CATALOG . 'image/no_image.png';
			}

			$folder = DIR_EXTENSION . $extension . '/catalog/view/theme/' . $code . '/';

			$active = [];

			foreach ($stores as $store) {
				if ($store['theme'] == $code) {
					$active[] = $store['name'];
				}
			}

			$data['themes'][] = [
				'code'        => $code,
				'extension'   => $extension,
				'name'        => $name,
				'image'       => $image,
				'version'     => $install['version'] ?? ($extension == 'fcommerce' ? VERSION : ''),
				'author'      => $install ? strip_tags((string)$install['author']) : 'f-commerce',
				'link'        => $install && str_starts_with((string)$install['link'], 'https://') ? $install['link'] : '',
				'templates'   => is_dir($folder . 'template/') ? count($this->files($folder . 'template/', 'twig')) : 0,
				'stylesheet'  => is_file($folder . 'stylesheet/theme.css'),
				'installed'   => isset($installed[$code]),
				'active'      => $active,
				'builtin'     => $extension == 'fcommerce',
				'source'      => $install && str_starts_with((string)$install['source'], 'github:') ? htmlspecialchars(substr((string)$install['source'], 7), ENT_QUOTES, 'UTF-8') : '',
				'updates'     => !empty($install['source']) && !empty($install['status']),
				'edit'        => $this->url->link('extension/' . $extension . '/theme/' . $code, 'user_token=' . $this->session->data['user_token'] . '&store_id=0'),
				'remove'      => $this->url->link('design/theme_installer.remove', 'user_token=' . $this->session->data['user_token'] . '&extension=' . $extension)
			];
		}

		// Themes in use come first, then by name
		usort($data['themes'], fn($a, $b) => [!$a['active'], !$a['builtin'], $a['name']] <=> [!$b['active'], !$b['builtin'], $b['name']]);

		$data['stores'] = $stores;
		$data['activate'] = $this->url->link('design/theme_installer.activate', 'user_token=' . $this->session->data['user_token']);
		$data['store_url'] = HTTP_CATALOG;

		return $this->load->view('design/theme_installer_list', $data);
	}

	/**
	 * Upload and install a theme package, or update an installed one
	 *
	 * @return void
	 */
	public function upload(): void {
		$this->load->language('design/theme_installer');

		$json = [];

		if (!$this->user->hasPermission('modify', 'design/theme_installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			if (!isset($this->request->files['file']['name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
				$json['error'] = $this->language->get('error_upload');
			} elseif ($this->request->files['file']['error'] != UPLOAD_ERR_OK) {
				$json['error'] = $this->language->get('error_upload');
			}
		}

		if (!$json) {
			$filename = basename(html_entity_decode((string)$this->request->files['file']['name'], ENT_QUOTES, 'UTF-8'));
			$code = basename($filename, '.fcmod.zip');

			if (!str_ends_with($filename, '.fcmod.zip') || !preg_match('/^[a-z0-9_]{1,64}$/', $code) || in_array($code, ['fcommerce', 'fcmod'])) {
				$json['error'] = $this->language->get('error_file_type');
			}
		}

		$work = DIR_STORAGE . 'update/extensions/';

		if (!$json) {
			if (!is_dir($work)) {
				mkdir($work, 0755, true);
			}

			$file = $work . $code . '.theme-' . bin2hex(random_bytes(4)) . '.zip';

			if (!fc_move_upload($this->request->files['file']['tmp_name'], $file)) {
				$json['error'] = $this->language->get('error_upload');
			}
		}

		if (!$json) {
			$this->load->model('design/theme_installer');
			$this->load->model('setting/extension');

			$package = $this->model_design_theme_installer->inspect($file);

			if ($package['error']) {
				$json['error'] = $this->language->get('error_' . $package['error']);
			} elseif (!$package['themes']) {
				$json['error'] = $this->language->get('error_not_theme');
			} elseif (!empty($package['info']['code']) && $package['info']['code'] !== $code) {
				$json['error'] = sprintf($this->language->get('error_code'), htmlspecialchars((string)$package['info']['code'], ENT_QUOTES, 'UTF-8'));
			}

			if ($json) {
				unlink($file);
			}
		}

		if (!$json) {
			$info = $package['info'];
			$install = $this->model_setting_extension->getInstallByCode($code);

			$this->load->model('plugin/update');

			try {
				if (($needs = $this->model_plugin_update->needsText(\Fcommerce\System\Library\Compatibility::read($info))) !== '') {
					throw new \RuntimeException($needs);
				}

				if ($install && $install['status']) {
					// Installed already: replace it, keeping a backup
					$result = $this->model_plugin_update->apply($install, $file);

					$json['success'] = sprintf($this->language->get('text_updated'), htmlspecialchars($result['version'], ENT_QUOTES, 'UTF-8'));
				} else {
					if (is_dir(DIR_EXTENSION . $code . '/')) {
						throw new \RuntimeException(sprintf($this->language->get('error_directory_exists'), $code . '/'));
					}

					if (!$install) {
						$extension_install_id = $this->model_setting_extension->addInstall([
							'extension_id'          => 0,
							'extension_download_id' => 0,
							'name'                  => strip_tags((string)($info['name'] ?? $code)),
							'description'           => nl2br(strip_tags((string)($info['description'] ?? ''))),
							'code'                  => $code,
							'version'               => (string)($info['version'] ?? ''),
							'author'                => strip_tags((string)($info['author'] ?? '')),
							'link'                  => (string)($info['link'] ?? ''),
							'source'                => $this->model_plugin_update->sourceFromInfo($info)
						]);
					} else {
						$extension_install_id = (int)$install['extension_install_id'];
					}

					if (!is_dir(DIR_STORAGE . 'packages/')) {
						mkdir(DIR_STORAGE . 'packages/', 0755, true);
					}

					rename($file, DIR_STORAGE . 'packages/' . $code . '.fcmod.zip');

					$this->model_design_theme_installer->extract($extension_install_id, $code, DIR_STORAGE . 'packages/' . $code . '.fcmod.zip');

					$json['success'] = sprintf($this->language->get('text_installed'), htmlspecialchars(strip_tags((string)($info['name'] ?? $code)), ENT_QUOTES, 'UTF-8'));
				}

				foreach ($package['themes'] as $theme) {
					$this->installTheme($code, $theme);
				}
			} catch (\Throwable $e) {
				if (is_file($file)) {
					unlink($file);
				}

				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install a theme from a GitHub release
	 *
	 * @return void
	 */
	public function github(): void {
		$this->load->language('design/theme_installer');

		$json = [];

		$url = $this->request->post['github_url'] ?? '';
		$url = is_string($url) ? trim(html_entity_decode($url, ENT_QUOTES, 'UTF-8')) : '';

		if (!$this->user->hasPermission('modify', 'design/theme_installer')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (($this->request->server['REQUEST_METHOD'] ?? '') != 'POST' || $url === '' || strlen($url) > 512) {
			$json['error'] = $this->language->get('error_github');
		}

		if (!$json) {
			@set_time_limit(600);

			$this->load->model('design/theme_installer');
			$this->load->model('plugin/update');
			$this->load->model('setting/extension');

			$added = $this->model_plugin_update->addFromGithub($url);

			if (!empty($added['error'])) {
				$json['error'] = in_array($added['error'], ['installed', 'file_exists']) ? $this->language->get('error_exists') : $this->model_plugin_update->errorText((string)$added['error']);
			}
		}

		if (!$json) {
			$code = (string)$added['code'];
			$file = DIR_STORAGE . 'packages/' . $code . '.fcmod.zip';
			$package = $this->model_design_theme_installer->inspect($file);

			if ($package['error']) {
				$json['error'] = $this->language->get('error_' . $package['error']);
			} elseif (!$package['themes']) {
				$json['error'] = $this->language->get('error_not_theme_github');
			} elseif (is_dir(DIR_EXTENSION . $code . '/')) {
				$json['error'] = sprintf($this->language->get('error_directory_exists'), $code . '/');
			}

			if ($json) {
				// Nothing was unpacked yet, so nothing stays behind
				$this->model_setting_extension->deleteInstall((int)$added['extension_install_id']);

				unlink($file);
			}
		}

		if (!$json) {
			try {
				$this->model_plugin_update->setAutoUpdate((int)$added['extension_install_id'], (string)$added['source'], ($this->request->post['auto_update'] ?? '') === '1');

				$this->model_design_theme_installer->extract((int)$added['extension_install_id'], $code, $file);

				foreach ($package['themes'] as $theme) {
					$this->installTheme($code, $theme);
				}

				$json['success'] = sprintf($this->language->get('text_installed'), htmlspecialchars(strip_tags((string)$added['name']), ENT_QUOTES, 'UTF-8'));
			} catch (\Throwable $e) {
				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Newer versions of the installed themes. The page asks when it opens; the answer is kept for some hours.
	 *
	 * @return void
	 */
	public function updates(): void {
		$this->load->language('design/theme_installer');

		$this->load->model('plugin/update');
		$this->load->model('setting/extension');

		$json = ['updates' => [], 'errors' => []];

		foreach (glob(DIR_EXTENSION . '*/admin/controller/theme', GLOB_ONLYDIR) ?: [] as $folder) {
			$code = basename(dirname($folder, 3));
			$install = $code == 'fcommerce' ? [] : $this->model_setting_extension->getInstallByCode($code);

			if (!$install || !$install['status'] || empty($install['source']) || !function_exists('curl_init')) {
				continue;
			}

			$release = $this->model_plugin_update->checkCached($install, !empty($this->request->get['fresh']));

			if (!empty($release['error'])) {
				$json['errors'][] = htmlspecialchars(strip_tags((string)$install['name']), ENT_QUOTES, 'UTF-8') . ': ' . $this->model_plugin_update->errorText((string)$release['error']);
			} elseif ($release['update'] && preg_match('/^[0-9a-f]{64}$/', (string)$release['sha256'])) {
				$json['updates'][$code] = [
					'text' => sprintf($this->language->get('text_update'), htmlspecialchars((string)$release['version'], ENT_QUOTES, 'UTF-8')),
					'url'  => str_starts_with((string)$release['url'], 'https://') ? (string)$release['url'] : ''
				];
			} elseif (!empty($release['needs'])) {
				$json['errors'][] = htmlspecialchars(strip_tags((string)$install['name']), ENT_QUOTES, 'UTF-8') . ': ' . sprintf($this->language->get('text_update_needs'), htmlspecialchars((string)$release['version'], ENT_QUOTES, 'UTF-8'), $release['needs']);
			}
		}

		if (!$json['updates']) {
			$json['text'] = $this->language->get('text_no_updates');

			unset($json['updates']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Update a theme from its update source
	 *
	 * @return void
	 */
	public function update(): void {
		$this->load->language('design/theme_installer');

		$json = [];

		$code = $this->request->post['extension'] ?? '';
		$code = is_string($code) ? basename($code) : '';

		$this->load->model('plugin/update');
		$this->load->model('setting/extension');

		$install = $code && $code != 'fcommerce' ? $this->model_setting_extension->getInstallByCode($code) : [];

		if (!$this->user->hasPermission('modify', 'design/theme_installer')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$install || !$install['status'] || !glob(DIR_EXTENSION . $code . '/admin/controller/theme/*.php')) {
			$json['error'] = $this->language->get('error_theme');
		}

		if (!$json) {
			@set_time_limit(600);

			try {
				$release = $this->model_plugin_update->check($install);

				if (!empty($release['error'])) {
					throw new \RuntimeException((string)$release['error']);
				}

				if ($release['update']) {
					$result = $this->model_plugin_update->update($install, $release);

					foreach (glob(DIR_EXTENSION . $code . '/admin/controller/theme/*.php') ?: [] as $file) {
						$this->installTheme($code, basename($file, '.php'));
					}

					$json['success'] = sprintf($this->language->get('text_updated'), htmlspecialchars($result['version'], ENT_QUOTES, 'UTF-8'));
				} else {
					if (!empty($release['needs'])) {
						throw new \RuntimeException(sprintf($this->language->get('text_update_needs'), $release['version'], $release['needs']));
					}

					$json['success'] = $this->language->get('text_no_updates');
				}
			} catch (\Throwable $e) {
				$json['error'] = $this->model_plugin_update->errorText($e->getMessage());
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Use a theme in a store
	 *
	 * @return void
	 */
	public function activate(): void {
		$this->load->language('design/theme_installer');

		$json = [];

		$code = basename((string)($this->request->post['code'] ?? ''));
		$store_id = (int)($this->request->post['store_id'] ?? 0);

		if (!$this->user->hasPermission('modify', 'design/theme_installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('setting/extension');
		$this->load->model('setting/store');

		if (!$json) {
			$theme = $this->model_setting_extension->getExtensionByCode('theme', $code);

			// A theme that was copied in by hand but not installed yet is installed now
			if (!$theme) {
				$found = glob(DIR_EXTENSION . '*/admin/controller/theme/' . $code . '.php') ?: [];

				if ($code && $found) {
					$path = substr($found[0], strlen(DIR_EXTENSION));

					$this->installTheme(substr($path, 0, strpos($path, '/')), $code);
				} else {
					$json['error'] = $this->language->get('error_theme');
				}
			}

			if ($store_id && !$this->model_setting_store->getStore($store_id)) {
				$json['error'] = $this->language->get('error_store');
			}
		}

		if (!$json) {
			$this->load->model('design/theme_installer');

			$this->model_design_theme_installer->setTheme($store_id, $code);

			$json['success'] = $this->language->get('text_activated');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Remove a theme package
	 *
	 * @return void
	 */
	public function remove(): void {
		$this->load->language('design/theme_installer');

		$json = [];

		$extension = basename((string)($this->request->get['extension'] ?? ''));

		if (!$this->user->hasPermission('modify', 'design/theme_installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('setting/extension');
		$this->load->model('setting/setting');
		$this->load->model('setting/store');

		if (!$json) {
			$install = $this->model_setting_extension->getInstallByCode($extension);

			if (!$extension || $extension == 'fcommerce' || !$install) {
				$json['error'] = $this->language->get('error_builtin');
			}
		}

		if (!$json) {
			$themes = array_map(fn($file) => basename($file, '.php'), glob(DIR_EXTENSION . $extension . '/admin/controller/theme/*.php') ?: []);

			$store_ids = array_merge([0], array_map('intval', array_column($this->model_setting_store->getStores(), 'store_id')));

			foreach ($store_ids as $store_id) {
				if (in_array($this->model_setting_setting->getValue('config_theme', $store_id), $themes, true)) {
					$json['error'] = $this->language->get('error_active');

					break;
				}
			}
		}

		if (!$json) {
			foreach ($themes as $theme) {
				if ($this->model_setting_extension->getExtensionByCode('theme', $theme)) {
					$this->model_setting_extension->uninstall('theme', $theme);

					$this->load->controller('extension/' . $extension . '/theme/' . $theme . '.uninstall');
				}
			}

			// The package also holds other extensions that are still installed
			$total = $this->model_setting_extension->getTotalExtensionsByExtension($extension);

			if ($total) {
				$json['error'] = sprintf($this->language->get('error_other'), $total);
			}
		}

		if (!$json) {
			$this->load->model('design/theme_installer');

			$this->model_design_theme_installer->removeFiles($install);

			$json['success'] = $this->language->get('text_removed');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install a theme extension: record it, give this user group its settings page and turn it on
	 *
	 * @param string $extension
	 * @param string $code
	 *
	 * @return void
	 */
	private function installTheme(string $extension, string $code): void {
		$this->load->model('setting/extension');
		$this->load->model('setting/setting');
		$this->load->model('user/user_group');

		if (!$this->model_setting_extension->getExtensionByCode('theme', $code)) {
			$this->model_setting_extension->install('theme', $extension, $code);
		}

		$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/' . $extension . '/theme/' . $code);
		$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/' . $extension . '/theme/' . $code);

		$namespace = str_replace(['_', '/'], ['', '\\'], ucwords($extension, '_/'));

		$this->autoloader->register('Fcommerce\Admin\Controller\Extension\\' . $namespace, DIR_EXTENSION . $extension . '/admin/controller/');
		$this->autoloader->register('Fcommerce\Admin\Model\Extension\\' . $namespace, DIR_EXTENSION . $extension . '/admin/model/');
		$this->autoloader->register('Fcommerce\System\Extension\\' . $namespace, DIR_EXTENSION . $extension . '/system/');

		$this->template->addPath('extension/' . $extension, DIR_EXTENSION . $extension . '/admin/view/template/');
		$this->language->addPath('extension/' . $extension, DIR_EXTENSION . $extension . '/admin/language/');
		$this->config->addPath('extension/' . $extension, DIR_EXTENSION . $extension . '/system/config/');

		if (!$this->model_setting_setting->getValue('theme_' . $code . '_status', 0)) {
			$this->model_setting_setting->editSetting('theme_' . $code, ['theme_' . $code . '_status' => 1], 0);
		}

		// The theme's own install method, if it has one
		if (is_file(DIR_EXTENSION . $extension . '/admin/controller/theme/' . $code . '.php') && method_exists('Fcommerce\Admin\Controller\Extension\\' . $namespace . '\Theme\\' . str_replace('_', '', ucwords($code, '_')), 'install')) {
			$this->load->controller('extension/' . $extension . '/theme/' . $code . '.install');
		}
	}

	/**
	 * Files with an extension in a folder, at any depth
	 *
	 * @param string $directory
	 * @param string $type
	 *
	 * @return array<int, string>
	 */
	private function files(string $directory, string $type): array {
		$files = [];

		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->isFile() && $file->getExtension() == $type) {
				$files[] = $file->getPathname();
			}
		}

		return $files;
	}
}
