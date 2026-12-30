<?php
namespace Fcommerce\Admin\Controller\Plugin;
use Fcommerce\System\Library\Compatibility;
/**
 * Class Installer
 *
 * @package Fcommerce\Admin\Controller\Plugin
 */
class Installer extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('plugin/installer');
		$this->load->language('plugin/library');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('plugin/installer', 'user_token=' . $this->session->data['user_token'])
		];

		if ($this->user->hasPermission('access', 'plugin/extension')) {
			$data['manage_extensions'] = $this->url->link('plugin/extension', 'user_token=' . $this->session->data['user_token']);
		}

		$data['list'] = $this->getList();
		$data['search'] = is_string($this->request->get['search'] ?? null) ? html_entity_decode($this->request->get['search'], ENT_QUOTES, 'UTF-8') : '';

		if (isset($this->request->get['filter_extension_download_id'])) {
			$data['filter_extension_download_id'] = (int)$this->request->get['filter_extension_download_id'];
		} else {
			$data['filter_extension_download_id'] = '';
		}

		$data['github'] = $this->load->controller('plugin/github.panel');

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('plugin/installer', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('plugin/installer');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$this->load->language('plugin/installer');
		$this->load->language('plugin/library');

		if (isset($this->request->get['filter_extension_download_id'])) {
			$filter_extension_download_id = (int)$this->request->get['filter_extension_download_id'];
		} else {
			$filter_extension_download_id = '';
		}

		if (isset($this->request->get['sort'])) {
			$sort = (string)$this->request->get['sort'];
		} else {
			$sort = 'name';
		}

		if (isset($this->request->get['order'])) {
			$order = (string)$this->request->get['order'];
		} else {
			$order = 'ASC';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$search = $this->request->get['search'] ?? '';
		$search = is_string($search) ? mb_substr(trim(html_entity_decode($search, ENT_QUOTES, 'UTF-8')), 0, 100, 'UTF-8') : '';
		$search_url = $search !== '' ? '&search=' . rawurlencode($search) : '';
		$data['empty_search'] = $search !== '';

		// Extension
		$this->load->model('setting/extension');

		// Look for any new extensions
		$files = glob(DIR_STORAGE . 'packages/*.fcmod.zip');

		foreach ($files as $file) {
			$code = basename($file, '.fcmod.zip');

			$install_info = $this->model_setting_extension->getInstallByCode($code);

			if (!$install_info) {
				// Unzip the files
				$zip = new \ZipArchive();

				if ($zip->open($file, \ZipArchive::RDONLY) === true) {
					$install_info = json_decode($zip->getFromName('install.json'), true);

					if ($install_info) {
						$keys = [
							'extension_id',
							'extension_download_id',
							'name',
							'description',
							'code',
							'version',
							'author',
							'link'
						];

						foreach ($keys as $key) {
							if (!isset($install_info[$key])) {
								$install_info[$key] = '';
							}
						}

						$extension_data = [
							'extension_id'          => $install_info['extension_id'],
							'extension_download_id' => $install_info['extension_download_id'],
							'name'                  => strip_tags($install_info['name']),
							'description'           => nl2br(strip_tags($install_info['description'])),
							'code'                  => $code,
							'version'               => $install_info['version'],
							'author'                => $install_info['author'],
							'link'                  => $install_info['link'],
				'source'                => (string)($install_info['update'] ?? (!empty($install_info['github']) ? 'github:' . $install_info['github'] : ''))
						];

						$this->model_setting_extension->addInstall($extension_data);
					}

					$zip->close();
				}
			}
		}

		// Extension
		$data['extensions'] = [];

		$filter_data = [
			'filter_extension_download_id' => $filter_extension_download_id,
			'filter_search'                => $search,
			'sort'                         => $sort,
			'order'                        => $order,
			'start'                        => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit'                        => $this->config->get('config_pagination_admin')
		];

		$this->load->model('plugin/update');

		$results = $this->model_setting_extension->getInstalls($filter_data);

		foreach ($results as $result) {
			if ($result['link']) {
				$link = $result['link'];
			} else {
				$link = '';
			}

			$found = $this->model_plugin_update->compatibility((string)$result['code']);

			$data['extensions'][] = [
				'min'        => $found['min'],
				'tested'     => $found['tested'],
				'needs'      => Compatibility::needs($found),
				'untested'   => $found['tested'] !== '' && Compatibility::untested($found),
				'link'       => $link,
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'install'    => $this->url->link('plugin/installer.install', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $result['extension_install_id']),
				'uninstall'  => $this->url->link('plugin/installer.uninstall', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $result['extension_install_id']),
				'delete'     => $this->url->link('plugin/installer.delete', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $result['extension_install_id']),
				'source'     => htmlspecialchars((string)($result['source'] ?? ''), ENT_QUOTES, 'UTF-8'),
				'icon'       => $this->model_setting_extension->getIcon($result['code']),
				'auto_update' => $this->model_plugin_update->autoUpdateEnabled($result),
				'core'       => $result['code'] == 'fcommerce'
			] + $result;
		}

		$url = $search_url;

		if (isset($this->request->get['filter_extension_id'])) {
			$url .= '&filter_extension_id=' . $this->request->get['filter_extension_id'];
		}

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		$data['sort_name'] = $this->url->link('plugin/installer.list', 'user_token=' . $this->session->data['user_token'] . '&sort=name' . $url);
		$data['sort_version'] = $this->url->link('plugin/installer.list', 'user_token=' . $this->session->data['user_token'] . '&sort=version' . $url);
		$data['sort_date_added'] = $this->url->link('plugin/installer.list', 'user_token=' . $this->session->data['user_token'] . '&sort=date_added' . $url);

		$extension_total = $this->model_setting_extension->getTotalInstalls($filter_data);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $extension_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('plugin/installer.list', 'user_token=' . $this->session->data['user_token'] . $search_url . '&sort=' . rawurlencode($sort) . '&order=' . rawurlencode($order) . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($extension_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($extension_total - $this->config->get('config_pagination_admin'))) ? $extension_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $extension_total, ceil($extension_total / $this->config->get('config_pagination_admin')));

		$data['sort'] = $sort;
		$data['order'] = $order;

		return $this->load->view('plugin/installer_extension', $data);
	}

	/**
	 * Upload
	 *
	 * @return void
	 */
	public function upload(): void {
		$this->load->language('plugin/installer');

		$json = [];

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// 1. Validate the file uploaded.
		if (isset($this->request->files['file']['name'])) {
			$filename = basename($this->request->files['file']['name']);
			$code = basename($filename, '.fcmod.zip');

			// Use the temporary upload path
			$temp_file = $this->request->files['file']['tmp_name'];

			// Initialise ZipArchive
			$zip = new \ZipArchive();

			// Zip error codes
			$zip_errors = [
				\ZipArchive::ER_EXISTS => $this->language->get('zip_error_exists'),
				\ZipArchive::ER_INCONS => $this->language->get('zip_error_incons'),
				\ZipArchive::ER_INVAL  => $this->language->get('zip_error_inval'),
				\ZipArchive::ER_MEMORY => $this->language->get('zip_error_memory'),
				\ZipArchive::ER_NOENT  => $this->language->get('zip_error_noent'),
				\ZipArchive::ER_NOZIP  => $this->language->get('zip_error_nozip'),
				\ZipArchive::ER_OPEN   => $this->language->get('zip_error_open'),
				\ZipArchive::ER_READ   => $this->language->get('zip_error_read'),
				\ZipArchive::ER_SEEK   => $this->language->get('zip_error_seek'),
			];

			// Check if the zip is valid
			$result_code = $zip->open($temp_file);
			if ($result_code !== true) {

				$json['error'] = $zip_errors[$result_code] ?? $this->language->get('error_unknown');

				if (is_file($temp_file)) {
					unlink($temp_file);
				}

				$this->response->setOutput(json_encode($json));

				return;
			}

			$zip->close();

			// 2. Validate the filename.
			if (!fc_validate_length($filename, 1, 128)) {
				$json['error'] = $this->language->get('error_filename');
			}

			// 3. Validate is fcmod file and the extension code cannot escape the extension directory.
			if (substr($filename, -10) != '.fcmod.zip' || $code == '.' || $code == '..') {
				$json['error'] = $this->language->get('error_file_type');
			}

			// An installed extension: a newer package uploaded by hand updates it
			$this->load->model('setting/extension');

			$installed = $this->model_setting_extension->getInstallByCode($code);

			if (!$json && $installed && $installed['status'] && $this->request->files['file']['error'] == UPLOAD_ERR_OK) {
				$this->load->model('plugin/update');

				$work = DIR_STORAGE . 'update/extensions/';

				if (!is_dir($work)) {
					mkdir($work, 0755, true);
				}

				try {
					if (!fc_move_upload($temp_file, $work . $code . '.upload.zip')) {
						throw new \RuntimeException($this->language->get('error_upload'));
					}

					$result = $this->model_plugin_update->apply($installed, $work . $code . '.upload.zip');

					$json['success'] = sprintf($this->language->get('text_updated'), htmlspecialchars($result['version'], ENT_QUOTES, 'UTF-8')) . ($result['modifications'] ? ' ' . $this->language->get('text_refresh') : '');
				} catch (\Throwable $e) {
					@unlink($work . $code . '.upload.zip');

					$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
				}

				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput(json_encode($json));

				return;
			}

			// 4. Check if there is already a file.
			$file = DIR_STORAGE . 'packages/' . $filename;

			if (is_file($file)) {
				$json['error'] = $this->language->get('error_file_exists');

				unlink($this->request->files['file']['tmp_name']);
			}

			if ($this->request->files['file']['error'] != UPLOAD_ERR_OK) {
				$json['error'] = $this->language->get('error_upload_' . $this->request->files['file']['error']);
			}

			if ($this->model_setting_extension->getInstallByCode($code)) {
				$json['error'] = $this->language->get('error_installed');
			}
		} else {
			$json['error'] = $this->language->get('error_upload');
		}

		// 5. Validate if the file can be opened and there is install.json that can be read.
		if (!$json) {
			fc_move_upload($this->request->files['file']['tmp_name'], $file);

			// Unzip the files
			$zip = new \ZipArchive();

			if ($zip->open($file, \ZipArchive::RDONLY) === true) {
				$install_info = json_decode($zip->getFromName('install.json'), true);

				if ($install_info) {
					$keys = [
						'extension_id',
						'extension_download_id',
						'name',
						'description',
						'code',
						'version',
						'author',
						'link'
					];

					foreach ($keys as $key) {
						if (!isset($install_info[$key])) {
							$install_info[$key] = '';
						}
					}
				} else {
					$json['error'] = $this->language->get('error_install');
				}

				$zip->close();
			} else {
				$json['error'] = $this->language->get('error_unzip');
			}
		}

		// A package that this shop is too old for does not stay behind
		if (!$json) {
			$this->load->model('plugin/update');

			$needs = $this->model_plugin_update->needsText(Compatibility::read($install_info));

			if ($needs !== '') {
				$json['error'] = $needs;

				unlink($file);
			}
		}

		if (!$json) {
			// Extension
			$extension_data = [
				'extension_id'          => 0,
				'extension_download_id' => 0,
				'name'                  => $install_info['name'],
				'description'           => $install_info['description'],
				'code'                  => $code,
				'version'               => $install_info['version'],
				'author'                => $install_info['author'],
				'link'                  => $install_info['link'],
				'source'                => (string)($install_info['update'] ?? (!empty($install_info['github']) ? 'github:' . $install_info['github'] : ''))
			];

			$this->load->model('setting/extension');

			$this->model_setting_extension->addInstall($extension_data);

			$json['success'] = $this->language->get('text_upload');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Look for a newer release at an extension's update source
	 *
	 * @return void
	 */
	public function check(): void {
		$this->load->language('plugin/installer');

		$json = [];

		$this->load->model('setting/extension');
		$this->load->model('plugin/update');

		$install = $this->model_setting_extension->getInstall((int)($this->request->get['extension_install_id'] ?? 0));

		if (!$this->user->hasPermission('access', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$install) {
			$json['error'] = $this->language->get('error_extension');
		} elseif (!function_exists('curl_init')) {
			$json['error'] = $this->language->get('error_curl');
		}

		if (!$json) {
			$release = $this->model_plugin_update->check($install);

			if (!empty($release['error'])) {
				$json['error'] = $this->model_plugin_update->errorText((string)$release['error']);
			} elseif (!empty($release['needs'])) {
				$json['needs'] = $release['needs'];
				$json['text'] = sprintf($this->language->get('text_update_needs'), htmlspecialchars((string)$release['version'], ENT_QUOTES, 'UTF-8'), $release['needs']);
			} elseif ($release['update']) {
				$json['version'] = htmlspecialchars($release['version'], ENT_QUOTES, 'UTF-8');
				$json['verified'] = (bool)preg_match('/^[0-9a-f]{64}$/', (string)$release['sha256']);
				$json['text'] = sprintf($this->language->get('text_update_available'), $json['version']) . ($json['verified'] ? '' : ' ' . $this->language->get('error_no_checksum'));
				$json['url'] = str_starts_with((string)$release['url'], 'https://') ? htmlspecialchars($release['url'], ENT_QUOTES, 'UTF-8') : '';
			} else {
				$json['text'] = sprintf($this->language->get('text_update_none'), htmlspecialchars($install['version'], ENT_QUOTES, 'UTF-8'));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Download and install the newest release from an extension's update source
	 *
	 * @return void
	 */
	public function update(): void {
		$this->load->language('plugin/installer');

		$json = [];
		$automatic = ($this->request->post['automatic'] ?? '') === '1';

		$this->load->model('setting/extension');
		$this->load->model('plugin/update');

		$install = $this->model_setting_extension->getInstall((int)($this->request->post['extension_install_id'] ?? 0));

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$install || !$install['status'] || ($automatic && !$this->model_plugin_update->autoUpdateEnabled($install))) {
			$json['error'] = $this->language->get('error_extension');
		}

		if (!$json) {
			@set_time_limit(600);

			try {
				$release = $this->model_plugin_update->check($install);

				if (!empty($release['error'])) {
					throw new \RuntimeException((string)$release['error']);
				}

				if (!$release['update']) {
					$message = !empty($release['needs']) ? sprintf($this->language->get('text_update_needs'), $release['version'], $release['needs']) : sprintf($this->language->get('text_update_none'), $install['version']);

					if (!$automatic) {
						throw new \RuntimeException($message);
					}

					$json['success'] = $message;
				} else {
					$result = $this->model_plugin_update->update($install, $release);
					$json['updated'] = true;
					$json['refresh'] = (bool)$result['modifications'];
					$json['success'] = sprintf($this->language->get('text_updated'), htmlspecialchars($result['version'], ENT_QUOTES, 'UTF-8')) . ($result['modifications'] ? ' ' . $this->language->get('text_refresh') : '');
				}
			} catch (\Throwable $e) {
				$json['error'] = $this->model_plugin_update->errorText($e->getMessage());
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Set where an extension's updates come from
	 *
	 * @return void
	 */
	public function source(): void {
		$this->load->language('plugin/installer');

		$json = [];

		$this->load->model('setting/extension');
		$this->load->model('plugin/update');

		$install = $this->model_setting_extension->getInstall((int)($this->request->post['extension_install_id'] ?? 0));
		$value = $this->request->post['source'] ?? '';
		$source = is_string($value) ? trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')) : '';

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$install || $install['code'] == 'fcommerce') {
			$json['error'] = $this->language->get('error_extension');
		} elseif (!is_string($value) || !$this->model_plugin_update->validSource($source)) {
			$json['error'] = $this->language->get('error_source');
		}

		if (!$json) {
			$id = (int)$install['extension_install_id'];
			$this->model_plugin_update->editSource($id, $source);
			$this->model_plugin_update->setAutoUpdate($id, $source, ($this->request->post['auto_update'] ?? '') === '1');

			$json['success'] = $this->language->get('text_source_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Add a published GitHub release package and return the first installation step.
	 *
	 * @return void
	 */
	public function github(): void {
		$this->load->language('plugin/installer');

		$json = [];

		$this->load->model('plugin/update');

		$url = $this->request->post['github_url'] ?? '';
		$url = is_string($url) ? trim(html_entity_decode($url, ENT_QUOTES, 'UTF-8')) : '';

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (($this->request->server['REQUEST_METHOD'] ?? '') != 'POST') {
			$json['error'] = $this->language->get('error_github_url');
		} elseif (!function_exists('curl_init')) {
			$json['error'] = $this->language->get('error_curl');
		} elseif ($url === '' || strlen($url) > 512) {
			$json['error'] = $this->language->get('error_github_url');
		}

		if (!$json) {
			@set_time_limit(600);

			$result = $this->model_plugin_update->addFromGithub($url);

			if (!empty($result['error'])) {
				$json['error'] = $this->model_plugin_update->errorText((string)$result['error']);
			} else {
				$json['success'] = $this->language->get('text_github');
				$json['code'] = (string)$result['code'];
				$json['name'] = (string)$result['name'];
				$json['version'] = (string)$result['version'];
				$json['source'] = (string)$result['source'];
				$json['extension_install_id'] = (int)$result['extension_install_id'];
				$this->model_plugin_update->setAutoUpdate($json['extension_install_id'], $json['source'], ($this->request->post['auto_update'] ?? '') === '1');
				$json['next'] = $this->url->link('plugin/installer.install', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $json['extension_install_id'], true);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		$this->load->language('plugin/installer');

		$json = [];

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Extension
		$this->load->model('setting/extension');

		$extension_install_info = $this->model_setting_extension->getInstall($extension_install_id);

		if ($extension_install_info) {
			$file = DIR_STORAGE . 'packages/' . $extension_install_info['code'] . '.fcmod.zip';

			if (!is_file($file)) {
				$json['error'] = sprintf($this->language->get('error_file'), $extension_install_info['code'] . '.fcmod.zip');
			}

			if ($page == 1 && is_dir(DIR_EXTENSION . $extension_install_info['code'] . '/')) {
				$json['error'] = sprintf($this->language->get('error_directory_exists'), $extension_install_info['code'] . '/');
			}

			if ($page > 1 && !is_dir(DIR_EXTENSION . $extension_install_info['code'] . '/')) {
				$json['error'] = sprintf($this->language->get('error_directory'), $extension_install_info['code'] . '/');
			}

			if (!$json && $page == 1) {
				$this->load->model('plugin/update');

				$needs = $this->model_plugin_update->needsText($this->model_plugin_update->packageCompatibility($file));

				if ($needs !== '') {
					$json['error'] = $needs;
				}
			}
		} else {
			$json['error'] = $this->language->get('error_extension');
		}

		if (!$json) {
			// Unzip the files
			$zip = new \ZipArchive();

			if ($zip->open($file, \ZipArchive::RDONLY) === true) {
				$total = $zip->numFiles;
				$limit = 200;

				$start = ($page - 1) * $limit;
				$end = $start > ($total - $limit) ? $total : ($start + $limit);

				// Check if any of the files already exist.
				for ($i = $start; $i < $end; $i++) {
					$source = $zip->getNameIndex($i);

					$destination = str_replace('\\', '/', $source);

					// Reject any entry that traverses outside the install directory
					if (in_array('..', explode('/', $destination))) {
						continue;
					}

					// Only extract the contents of the upload folder
					$path = $extension_install_info['code'] . '/' . $destination;
					$base = DIR_EXTENSION;
					$prefix = '';

					// FCMOD files should not be copied across
					if (substr($destination, 0, 6) == 'fcmod/') {
						continue;
					}

					// image > image
					if (substr($destination, 0, 6) == 'image/') {
						$path = $destination;
						$base = substr(DIR_IMAGE, 0, -6);
					}

					// We need to store the path differently for vendor folders.
					if (substr($destination, 0, 15) == 'system/storage/') {
						$path = substr($destination, 15);
						$base = DIR_STORAGE;
						$prefix = 'system/storage/';
					}

					// Must not have a path before files and directories can be moved
					$path_new = '';

					$directories = explode('/', dirname($path));

					foreach ($directories as $directory) {
						if (!$path_new) {
							$path_new = $directory;
						} else {
							$path_new = $path_new . '/' . $directory;
						}

						// To fix storage location
						if (!is_dir($base . $path_new . '/') && mkdir($base . $path_new . '/', 0755)) {
							$this->model_setting_extension->addPath($extension_install_id, $prefix . $path_new);
						}
					}

					// If check if the path is not directory and check there is no existing file
					if (substr($source, -1) != '/') {
						if (!is_file($base . $path) && file_put_contents($base . $path, $zip->getFromIndex($i)) !== false) {
							$this->model_setting_extension->addPath($extension_install_id, $prefix . $path);
						}
					}
				}

				$zip->close();

				$this->model_setting_extension->editStatus($extension_install_id, true);
			} else {
				$json['error'] = $this->language->get('error_unzip');
			}
		}

		if (!$json) {
			$json['text'] = sprintf($this->language->get('text_install'), $start, $end, $total);

			$url = '';

			if (isset($this->request->get['extension_install_id'])) {
				$url .= '&extension_install_id=' . $this->request->get['extension_install_id'];
			}

			if ($end < $total) {
				$json['next'] = $this->url->link('plugin/installer.install', 'user_token=' . $this->session->data['user_token'] . $url . '&page=' . ($page + 1), true);
			} else {
				$json['next'] = $this->url->link('plugin/installer.xml', 'user_token=' . $this->session->data['user_token'] . $url, true);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Xml
	 *
	 * @return void
	 */
	public function xml(): void {
		$this->load->language('plugin/installer');

		$json = [];

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = $this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Extension
		$this->load->model('setting/extension');

		$extension_install_info = $this->model_setting_extension->getInstall($extension_install_id);

		if ($extension_install_info) {
			$file = DIR_STORAGE . 'packages/' . $extension_install_info['code'] . '.fcmod.zip';

			if (!is_file($file)) {
				$json['error'] = sprintf($this->language->get('error_file'), $extension_install_info['code'] . '.fcmod.zip');
			}
		} else {
			$json['error'] = $this->language->get('error_extension');
		}

		if (!$json) {
			// Unzip the files
			$zip = new \ZipArchive();

			if ($zip->open($file, \ZipArchive::RDONLY) === true) {
				// Modification
				$this->load->model('setting/modification');

				// If xml file, just put it straight into the DB
				// Check if any of the files already exist.
				for ($i = 0; $i < $zip->numFiles; $i++) {
					$source = $zip->getNameIndex($i);

					if (substr($source, 0, 6) == 'fcmod/' && substr($source, -10) == '.fcmod.xml') {
						$code = basename($source, '.fcmod.xml');

						// Check to see if the modification is already installed or not.
						$modification_info = $this->model_setting_modification->getModificationByCode($code);

						if (!$modification_info) {
							$xml = $zip->getFromName($source);

							if ($xml) {
								try {
									$dom = new \DOMDocument('1.0', 'UTF-8');
									$dom->loadXml($xml);

									$name = $dom->getElementsByTagName('name')->item(0);

									if ($name) {
										$name = $name->nodeValue;
									} else {
										$name = '';
									}

									$description = $dom->getElementsByTagName('description')->item(0);

									if ($description) {
										$description = $description->nodeValue;
									} else {
										$description = '';
									}

									$author = $dom->getElementsByTagName('author')->item(0);

									if ($author) {
										$author = $author->nodeValue;
									} else {
										$author = '';
									}

									$version = $dom->getElementsByTagName('version')->item(0);

									if ($version) {
										$version = $version->nodeValue;
									} else {
										$version = '';
									}

									$link = $dom->getElementsByTagName('link')->item(0);

									if ($link) {
										$link = $link->nodeValue;
									} else {
										$link = '';
									}

									$modification_data = [
										'extension_install_id' => $extension_install_id,
										'name'                 => strip_tags($name),
										'description'          => nl2br(strip_tags($description)),
										'code'                 => $code,
										'author'               => $author,
										'version'              => $version,
										'link'                 => $link,
										'xml'                  => $xml,
										'status'               => 0
									];

									$this->model_setting_modification->addModification($modification_data);
								} catch (\Exception $exception) {
									$json['error'] = sprintf($this->language->get('error_exception'), $exception->getCode(), $exception->getMessage(), $exception->getFile(), $exception->getLine());
								}
							}
						}
					}
				}
			} else {
				$json['error'] = $this->language->get('error_unzip');
			}
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Uninstall
	 *
	 * @return void
	 */
	public function uninstall(): void {
		$this->load->language('plugin/installer');

		$json = [];

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Extension
		$this->load->model('setting/extension');

		$extension_install_info = $this->model_setting_extension->getInstall($extension_install_id);

		if ($extension_install_info) {
			if ($extension_install_info['code'] == 'fcommerce') {
				$json['error'] = $this->language->get('error_default');
			}

			// Validate if extension being uninstalled
			$extension_total = $this->model_setting_extension->getTotalExtensionsByExtension($extension_install_info['code']);

			if ($extension_total) {
				$json['error'] = sprintf($this->language->get('error_uninstall'), $extension_total);
			}
		} else {
			$json['error'] = $this->language->get('error_extension');
		}

		if (!$json) {
			$files = [];

			// Make path into an array
			$directory = [DIR_EXTENSION . $extension_install_info['code'] . '/'];

			// While the path array is still populated keep looping through
			while (count($directory) != 0) {
				$next = array_shift($directory);

				if (is_dir($next)) {
					foreach (fc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
						// If directory add to path array
						$directory[] = $file;
					}
				}

				// Add the file to the files to be deleted array
				$files[] = $next;
			}

			// Reverse sort the file array
			rsort($files);

			foreach ($files as $file) {
				// If file just delete
				if (is_file($file)) {
					unlink($file);
				}

				// If directory use the remove directory function
				if (is_dir($file)) {
					rmdir($file);
				}
			}

			// Remove extension directory and files
			$results = $this->model_setting_extension->getPathsByExtensionInstallId($extension_install_id);

			rsort($results);

			foreach ($results as $result) {
				$path = '';

				// Remove images
				if (substr($result['path'], 0, 6) == 'image/') {
					$path = DIR_IMAGE . substr($result['path'], 6);
				}

				// Remove vendor files or any connected extensions that was also installed.
				if (substr($result['path'], 0, 15) == 'system/storage/') {
					$path = DIR_STORAGE . substr($result['path'], 15);
				}

				// Check if the location exists or not
				$path_total = $this->model_setting_extension->getTotalPaths($result['path']);

				if ($path_total < 2) {
					if (is_file($path)) {
						unlink($path);
					}

					if (is_dir($path)) {
						rmdir($path);
					}
				}

				$this->model_setting_extension->deletePath($result['extension_path_id']);
			}

			// Remove extension directory
			$this->model_setting_extension->editStatus($extension_install_id, false);

			// Remove any FCMOD modifications
			$this->load->model('setting/modification');

			$this->model_setting_modification->deleteModificationsByExtensionInstallId($extension_install_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('plugin/installer');

		$json = [];

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'plugin/installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Extension
		$this->load->model('setting/extension');

		$extension_install_info = $this->model_setting_extension->getInstall($extension_install_id);

		if ($extension_install_info && $extension_install_info['code'] == 'fcommerce') {
			$json['error'] = $this->language->get('error_default');
		}

		if (!$extension_install_info) {
			$json['error'] = $this->language->get('error_extension');
		}

		if (!$json) {
			$file = DIR_STORAGE . 'packages/' . $extension_install_info['code'] . '.fcmod.zip';

			// Remove file
			if (is_file($file)) {
				unlink($file);
			}

			$this->model_setting_extension->deleteInstall($extension_install_id);
			$this->load->model('plugin/update');
			$this->model_plugin_update->setAutoUpdate($extension_install_id, '', false);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
