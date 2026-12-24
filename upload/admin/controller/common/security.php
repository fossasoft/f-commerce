<?php
namespace Fcommerce\Admin\Controller\Common;
/**
 * Class Security
 *
 * Can be loaded using $this->load->controller('common/security');
 *
 * @package Fcommerce\Admin\Controller\Common
 */
class Security extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/security');

		$data['list'] = $this->load->controller('common/security.getList');

		$data['user_token'] = $this->session->data['user_token'];

		return $this->load->view('common/security', $data);
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('common/security');

		$this->response->setOutput($this->load->controller('common/security.getList'));
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		// Install directory exists
		$path = DIR_FCOMMERCE . 'install/';

		if (is_dir($path)) {
			$data['install'] = $path;
		} else {
			$data['install'] = '';
		}

		// Storage directory exists
		$path = DIR_SYSTEM . 'storage/';

		if (DIR_STORAGE == $path) {
			$data['storage'] = $path;

			$data['document_root'] = str_replace('\\', '/', realpath($this->request->server['DOCUMENT_ROOT'] . '/../')) . '/';

			$path = '';

			$data['paths'] = [];

			$parts = explode('/', rtrim($data['document_root'], '/'));

			foreach ($parts as $part) {
				$path .= $part . '/';

				$data['paths'][] = $path;
			}

			rsort($data['paths']);
		} else {
			$data['storage'] = '';
		}

		// Storage delete
		$path = DIR_SYSTEM . 'storage/';

		if (is_dir($path) && DIR_STORAGE != $path) {
			$data['storage_delete'] = $path;
		} else {
			$data['storage_delete'] = '';
		}

		// Check admin directory is renamed
		$path = DIR_FCOMMERCE . 'admin/';

		if (DIR_APPLICATION == $path) {
			$data['admin'] = 'admin';
		} else {
			$data['admin'] = '';
		}

		// Admin delete
		$path = DIR_FCOMMERCE . 'admin/';

		if (is_dir($path) && DIR_APPLICATION != $path) {
			$data['admin_delete'] = $path;
		} else {
			$data['admin_delete'] = '';
		}

		$data['user_token'] = $this->session->data['user_token'];

		if ($data['install'] || $data['storage'] || $data['storage_delete'] || $data['admin'] || $data['admin_delete']) {
			return $this->load->view('common/security_list', $data);
		} else {
			return '';
		}
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		$this->load->language('common/security');

		$json = [];

		if (!$this->user->hasPermission('modify', 'common/security')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			if (!is_dir(DIR_FCOMMERCE . 'install/')) {
				$json['error'] = $this->language->get('error_install');
			}
		}

		if (!$json) {
			$files = [];

			$path = DIR_FCOMMERCE . 'install/';

			// Make path into an array
			$directory = [$path];

			// While the path array is still populated keep looping through
			while (count($directory) != 0) {
				$next = array_shift($directory);

				if (is_dir($next)) {
					foreach (fc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
						// If directory add to path array
						if (is_dir($file)) {
							$directory[] = $file;
						}

						// Add the file to the files to be deleted array
						$files[] = $file;
					}
				}
			}

			rsort($files);

			foreach ($files as $file) {
				if (is_file($file)) {
					unlink($file);
				} elseif (is_dir($file)) {
					rmdir($file);
				}
			}

			rmdir($path);

			// What the installer kept between its screens
			foreach (fc_glob(DIR_STORAGE . 'install-*.php') as $file) {
				unlink($file);
			}

			$json['success'] = $this->language->get('text_install_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Storage
	 *
	 * @return void
	 */
	public function storage(): void {
		$this->load->language('common/security');

		$json = [];

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		if (isset($this->request->get['name'])) {
			$name = preg_replace('/[^a-zA-Z0-9_\.-]/', '', basename(html_entity_decode(trim($this->request->get['name']), ENT_QUOTES, 'UTF-8')));
		} else {
			$name = '';
		}

		if (isset($this->request->get['path'])) {
			$path = preg_replace('/[^a-zA-Z0-9_\:\/\.-]/', '', html_entity_decode(trim($this->request->get['path']), ENT_QUOTES, 'UTF-8'));
		} else {
			$path = '';
		}

		if (!$this->user->hasPermission('modify', 'common/security')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$base_old = DIR_STORAGE;
			$base_new = $path . $name . '/';

			// Check current storage path exists
			if (!is_dir($base_old)) {
				$json['error'] = $this->language->get('error_storage');
			}

			// Moving storage into itself, or to where it already is, would delete it
			$real_old = rtrim(str_replace('\\', '/', (string)realpath($base_old)), '/') . '/';
			$real_new = is_dir($base_new) ? rtrim(str_replace('\\', '/', (string)realpath($base_new)), '/') . '/' : rtrim(str_replace('\\', '/', (string)realpath($path)), '/') . '/' . $name . '/';

			if (!$json && (str_starts_with($real_new, $real_old) || str_starts_with($real_old, $real_new))) {
				$json['error'] = $this->language->get('error_storage_same');
			}

			if (!$json) {
				// Check the chosen directory is not in the public webspace
				$root = str_replace('\\', '/', realpath($this->request->server['DOCUMENT_ROOT']));

				if (!str_starts_with($root, rtrim($path, '/') . '/')) {
					$json['error'] = $this->language->get('error_storage_root');
				}
			}

			if (!$json) {
				// check the storage name starts with 'storage'
				if (!str_starts_with($name, 'storage')) {
					$json['error'] = $this->language->get('error_storage_name');
				}
			}

			if (!$json) {
				// check the config files are writeable, needed for modifications
				if (!is_writable(DIR_FCOMMERCE . 'config.php') || !is_writable(DIR_APPLICATION . 'config.php')) {
					$json['error'] = $this->language->get('error_writable');
				}
			}

			if (!$json) {
				if (!is_dir($base_new)) {
					// check the new storage folder can be created
					if (!is_writable($path)) {
						$json['error'] = str_replace('%s', $path, $this->language->get('error_writable_path'));
					}
				} else {
					// check the new storage folder can be written to
					if (!is_writable($base_new)) {
						$json['error'] = str_replace('%s', $path, $this->language->get('error_writable_path'));
					}
				}
			}
		}

		if (!$json) {
			$files = [];

			// Make path into an array
			$directory = [$base_old];

			// While the path array is still populated keep looping through
			while (count($directory) != 0) {
				$next = array_shift($directory);

				foreach (fc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
					// If directory add to path array
					if (is_dir($file)) {
						$directory[] = $file;
					}

					// Add the file to the files to be deleted array
					$files[] = $file;
				}
			}

			// Create the new storage folder
			if (!is_dir($base_new)) {
				mkdir($base_new, 0755);
			}

			$total = count($files);
			$limit = 200;

			$start = ($page - 1) * $limit;
			$end = ($start > ($total - $limit)) ? $total : ($start + $limit);

			for ($i = $start; $i < $end; $i++) {
				$destination = substr($files[$i], strlen($base_old));

				// Must not have a path before files and directories can be moved
				$path_new = '';

				$directories = explode('/', dirname($destination));

				foreach ($directories as $directory) {
					if (!$path_new) {
						$path_new = $directory;
					} else {
						$path_new = $path_new . '/' . $directory;
					}

					// To fix storage location
					if (!is_dir($base_new . $path_new)) {
						mkdir($base_new . $path_new, 0755);
					}
				}

				if (is_file($base_old . $destination) && !is_file($base_new . $destination)) {
					copy($base_old . $destination, $base_new . $destination);
				}
			}

			if ($end < $total) {
				$json['text'] = sprintf($this->language->get('text_storage_move'), $start, $end, $total);

				$json['next'] = $this->url->link('common/security.storage', '&user_token=' . $this->session->data['user_token'] . '&name=' . $name . '&path=' . $path . '&page=' . ($page + 1), true);
			} else {
				// Copy anything still missing, then check every file arrived before deleting anything
				$missing = [];

				foreach ($files as $file) {
					if (is_file($file)) {
						$target = $base_new . substr($file, strlen($base_old));

						if (!is_dir(dirname($target))) {
							mkdir(dirname($target), 0755, true);
						}

						// Compare contents, not only sizes: a file there before with the same size is not a copy
						if (!is_file($target) || hash_file('sha256', $target) !== hash_file('sha256', $file)) {
							copy($file, $target);
						}

						if (!is_file($target) || hash_file('sha256', $target) !== hash_file('sha256', $file)) {
							$missing[] = substr($file, strlen($base_old));
						}
					}
				}

				if ($missing) {
					$json['error'] = sprintf($this->language->get('error_storage_copy'), htmlspecialchars(implode(', ', array_slice($missing, 0, 5)), ENT_QUOTES, 'UTF-8'));
				}
			}

			if (!isset($json['next']) && !isset($json['error'])) {
				// Point both config files at the new folder. Each is written next to itself and then renamed over it,
				// and the old folder is deleted only when both were written.
				$configs = [
					DIR_APPLICATION . 'config.php',
					DIR_FCOMMERCE . 'config.php'
				];

				$written = true;
				$saved = [];

				foreach ($configs as $config) {
					$original = (string)file_get_contents($config);
					$output = '';

					foreach (preg_split('/(?<=\n)/', $original) as $line) {
						if (str_contains($line, 'define(\'DIR_STORAGE')) {
							$output .= 'define(\'DIR_STORAGE\', \'' . $base_new . '\');' . "\n";
						} else {
							$output .= $line;
						}
					}

					// The temporary file ends in .php, so a web server runs it (it prints nothing) instead of showing it
					$temp = dirname($config) . '/config-' . bin2hex(random_bytes(8)) . '.php';

					if (!str_contains($output, $base_new) || $original === '') {
						$written = false;
					} elseif (@file_put_contents($temp, $output) === strlen($output) && @rename($temp, $config)) {
						$saved[$config] = $original;
					} else {
						// Only the config file itself may be writable: write it in place. The original is kept first,
						// so a write that stops half way is put back too, and the result is read back to check it.
						$saved[$config] = $original;

						clearstatcache(true, $config);

						if (@file_put_contents($config, $output) !== strlen($output) || @file_get_contents($config) !== $output) {
							$written = false;
						}
					}

					if (is_file($temp)) {
						@unlink($temp);
					}

					// The next request must read the new file, not a copy PHP still keeps of the old one
					if (function_exists('opcache_invalidate')) {
						@opcache_invalidate($config, true);
					}

					if (!$written) {
						break;
					}
				}

				// Put back a config file already changed, so both still point at the old folder, and check it
				if (!$written) {
					$broken = [];

					foreach ($saved as $config => $original) {
						clearstatcache(true, $config);

						if (@file_put_contents($config, $original) !== strlen($original) || @file_get_contents($config) !== $original) {
							$broken[] = $config;
						}

						if (function_exists('opcache_invalidate')) {
							@opcache_invalidate($config, true);
						}
					}

					if ($broken) {
						// The new folder is a full copy, so the shop works whichever folder a config file names
						$json['error'] = sprintf($this->language->get('error_storage_restore'), htmlspecialchars(implode(', ', $broken), ENT_QUOTES, 'UTF-8'), htmlspecialchars($base_old, ENT_QUOTES, 'UTF-8'));
					} else {
						$json['error'] = $this->language->get('error_writable');
					}
				}
			}

			if (!isset($json['next']) && !isset($json['error'])) {
				// Remove old directories and files
				rsort($files);

				foreach ($files as $file) {
					if (is_file($file)) {
						unlink($file);
					} elseif (is_dir($file)) {
						rmdir($file);
					}
				}

				@rmdir($base_old);

				$json['success'] = $this->language->get('text_storage_success');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Admin
	 *
	 * @return void
	 */
	public function admin(): void {
		$this->load->language('common/security');

		$json = [];

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		if (isset($this->request->get['name'])) {
			$name = preg_replace('/[^a-zA-Z0-9]/', '', basename(html_entity_decode(trim((string)$this->request->get['name']), ENT_QUOTES, 'UTF-8')));
		} else {
			$name = 'admin';
		}

		if (!$this->user->hasPermission('modify', 'common/security')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$base_old = DIR_FCOMMERCE . 'admin/';
			$base_new = DIR_FCOMMERCE . $name . '/';

			if (!is_dir($base_old)) {
				$json['error'] = $this->language->get('error_admin');
			}

			if ($page == 1 && is_dir($base_new)) {
				$json['error'] = $this->language->get('error_admin_exists');
			}

			$blocked = [
				'admin',
				'catalog',
				'extension',
				'image',
				'install',
				'system'
			];

			if (in_array($name, $blocked)) {
				$json['error'] = sprintf($this->language->get('error_admin_allowed'), $name);
			}

			if (!is_writable(DIR_FCOMMERCE . 'config.php') || !is_writable(DIR_APPLICATION . 'config.php')) {
				$json['error'] = $this->language->get('error_writable');
			}
		}

		if (!$json) {
			// 1. We need to copy the files, as rename cannot be used on any directory, the executing script is running under
			$files = [];

			// Make path into an array
			$directory = [$base_old];

			// While the path array is still populated keep looping through
			while (count($directory) != 0) {
				$next = array_shift($directory);

				foreach (fc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
					// If directory, add to path array
					if (is_dir($file)) {
						$directory[] = $file;
					}

					// Add the file to the files to be deleted array
					$files[] = $file;
				}
			}

			// 2. Create the new admin folder name
			if (!is_dir($base_new)) {
				mkdir($base_new, 0755);
			}

			// 3. Split the file copies into chunks.
			$total = count($files);
			$limit = 200;

			$start = ($page - 1) * $limit;
			$end = ($start > ($total - $limit)) ? $total : ($start + $limit);

			// 4. Copy the files across
			foreach (array_slice($files, $start, $end) as $file) {
				$destination = substr($file, strlen($base_old));

				// Must not have a path before files and directories can be moved
				$path_new = '';

				$directories = explode('/', dirname($destination));

				foreach ($directories as $directory) {
					if (!$path_new) {
						$path_new = $directory;
					} else {
						$path_new = $path_new . '/' . $directory;
					}

					if (!is_dir($base_new . $path_new)) {
						mkdir($base_new . $path_new, 0755);
					}
				}

				if (is_file($base_old . $destination) && !is_file($base_new . $destination)) {
					copy($base_old . $destination, $base_new . $destination);
				}
			}

			if ($end < $total) {
				$json['text'] = sprintf($this->language->get('text_admin_move'), $start, $end, $total);

				$json['next'] = $this->url->link('common/security.admin', '&user_token=' . $this->session->data['user_token'] . '&name=' . $name . '&page=' . ($page + 1), true);
			} else {
				// Update the old config files
				$file = $base_new . 'config.php';

				$output = '';

				$lines = file($file);

				foreach ($lines as $line_id => $line) {
					$status = true;

					if (strpos($line, 'define(\'HTTP_SERVER') !== false) {
						$output .= 'define(\'HTTP_SERVER\', \'' . substr(HTTP_SERVER, 0, strrpos(HTTP_SERVER, '/admin/')) . '/' . $name . '/\');' . "\n";

						$status = false;
					}

					if (strpos($line, 'define(\'DIR_APPLICATION') !== false) {
						$output .= 'define(\'DIR_APPLICATION\', DIR_FCOMMERCE . \'' . $name . '/\');' . "\n";

						$status = false;
					}

					if ($status) {
						$output .= $line;
					}
				}

				$file = fopen($file, 'w');

				fwrite($file, $output);

				fclose($file);

				$this->session->data['success'] = $this->language->get('text_admin_success');

				// 6. Redirect to the new admin
				$json['redirect'] = str_replace('&amp;', '&', substr(HTTP_SERVER, 0, -6) . $name . '/index.php?route=common/login');
			}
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
		$this->load->language('common/security');

		$json = [];

		if (isset($this->request->get['remove'])) {
			$remove = (string)$this->request->get['remove'];
		} else {
			$remove = '';
		}

		if (!$this->user->hasPermission('modify', 'common/security')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$path = '';

			if ($remove == 'storage') {
				// Storage directory exists
				$path = DIR_SYSTEM . 'storage/';

				if (!is_dir($path) || DIR_STORAGE == $path) {
					$json['error'] = $this->language->get('error_storage');
				}
			}

			// Admin directory exists
			if ($remove == 'admin') {
				$path = DIR_FCOMMERCE . 'admin/';

				if (!is_dir($path) || DIR_APPLICATION == $path) {
					$json['error'] = $this->language->get('error_admin');
				}
			}

			if (!$path) {
				$json['error'] = $this->language->get('error_remove');
			}
		}

		if (!$json) {
			// Delete old admin directory
			$directory = [$path];

			// Remove paths
			foreach ($directory as $path) {
				$files = [];

				// While the path array is still populated keep looping through
				while (count($directory) != 0) {
					$next = array_shift($directory);

					if (is_dir($next)) {
						foreach (fc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
							// If directory add to path array
							if (is_dir($file)) {
								$directory[] = $file;
							}

							// Add the file to the files to be deleted array
							$files[] = $file;
						}
					}
				}

				rsort($files);

				foreach ($files as $file) {
					if (is_file($file)) {
						unlink($file);
					} elseif (is_dir($file)) {
						rmdir($file);
					}
				}

				rmdir($path);
			}

			$json['success'] = $this->language->get('text_' . $remove . '_delete_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
