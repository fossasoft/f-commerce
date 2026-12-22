<?php
namespace Fcommerce\Admin\Controller\Tool;
/**
 * Class Backup
 *
 * @package Fcommerce\Admin\Controller\Tool
 */
class Backup extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/backup');

		$this->document->setTitle($this->language->get('heading_title'));

		// Use the ini_get('upload_max_filesize') for the max file size
		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), ini_get('upload_max_filesize'));

		$data['config_file_max_size'] = ((int)preg_filter('/[^0-9]/', '', ini_get('upload_max_filesize')) * 1024 * 1024);

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('tool/backup', 'user_token=' . $this->session->data['user_token'])
		];

		$data['upload'] = $this->url->link('tool/backup.upload', 'user_token=' . $this->session->data['user_token']);

		$this->load->model('tool/backup');

		$ignore = [
			DB_PREFIX . 'user',
			DB_PREFIX . 'user_group'
		];

		$data['tables'] = [];

		$results = $this->model_tool_backup->getTables();

		foreach ($results as $result) {
			if (!in_array($result, $ignore)) {
				$data['tables'][] = $result;
			}
		}

		$data['history'] = $this->getHistory();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/backup', $data));
	}

	/**
	 * History
	 *
	 * @return void
	 */
	public function history(): void {
		$this->load->language('tool/backup');

		$this->response->setOutput($this->getHistory());
	}

	/**
	 * Get History
	 *
	 * @return string
	 */
	public function getHistory(): string {
		$this->load->language('tool/backup');

		$data['histories'] = [];

		$files = glob(DIR_STORAGE . 'backup/*.sql');

		foreach ($files as $file) {
			$size = filesize($file);

			$i = 0;

			$suffix = [
				'B',
				'KB',
				'MB',
				'GB',
				'TB',
				'PB',
				'EB',
				'ZB',
				'YB'
			];

			while (($size / 1024) > 1) {
				$size /= 1024;

				$i++;
			}

			$data['histories'][] = [
				'filename'   => basename($file),
				'size'       => round(substr($size, 0, strpos($size, '.') + 4), 2) . $suffix[$i],
				'date_added' => date($this->language->get('datetime_format'), filemtime($file)),
				'download'   => $this->url->link('tool/backup.download', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode(basename($file))),
			];
		}

		return $this->load->view('tool/backup_history', $data);
	}

	/**
	 * Backup
	 *
	 * @return void
	 */
	public function backup(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename'])) {
			$filename = basename(html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8'));

			if (!self::validName($filename)) {
				$filename = '';
			}
		} else {
			// A random part, so the name cannot be guessed if the storage folder is ever reachable from the web
			$filename = date('Y-m-d H.i.s') . '-' . bin2hex(random_bytes(6)) . '.sql';
		}

		if (isset($this->request->get['table'])) {
			$table = $this->request->get['table'];
		} else {
			$table = '';
		}

		if (isset($this->request->post['backup'])) {
			$backup = $this->request->post['backup'];
		} else {
			$backup = [];
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!self::validName($filename)) {
			$json['error'] = $this->language->get('error_filename');
		}

		$this->load->model('tool/backup');

		$allowed = $this->model_tool_backup->getTables();

		if (!in_array($table, $allowed)) {
			$json['error'] = sprintf($this->language->get('error_table'), $table);
		}

		if (!$json) {
			$output = '';

			if ($page == 1) {
				$output .= 'TRUNCATE TABLE `' . $this->db->escape($table) . '`;' . "\n\n";
			}

			$results = $this->model_tool_backup->getRecords($table, ($page - 1) * 200, 200);

			foreach ($results as $result) {
				$fields = '';

				foreach (array_keys($result) as $value) {
					$fields .= '`' . $value . '`, ';
				}

				$values = '';

				foreach (array_values($result) as $value) {
					if ($value !== null) {
						$value = str_replace(['\\', "\x00", "\n", "\r", "\x1a", '\'', '"'], ['\\\\', '\0', '\n', '\r', '\Z', '\\\'', '\"'], $value);
						$values .= '\'' . $value . '\', ';
					} else {
						$values .= 'NULL, ';
					}
				}

				$output .= 'INSERT INTO `' . $table . '` (' . preg_replace('/, $/', '', $fields) . ') VALUES (' . preg_replace('/, $/', '', $values) . ');' . "\n";
			}

			$position = array_search($table, $backup);

			$record_total = $this->model_tool_backup->getTotalRecords($table);

			if (($page * 200) >= $record_total) {
				$output .= "\n";

				if (isset($backup[$position + 1])) {
					$table = $backup[$position + 1];
				} else {
					$table = '';
				}
			}

			if ($position !== false) {
				$json['progress'] = round(($position / count($backup)) * 100);
			} else {
				$json['progress'] = 0;
			}

			$handle = @fopen(DIR_STORAGE . 'backup/' . $filename, 'a');
			$written = $handle ? @fwrite($handle, $output) : false;
			$closed = $handle && @fclose($handle);

			if ($written !== strlen($output) || !$closed) {
				$health = new \Fcommerce\System\Library\ShopHealth($this->registry);
				$health->record('database_export', 0, 'failed');
				$json = ['error' => $this->language->get('error_write')];
			} elseif (!$table) {
				$health = new \Fcommerce\System\Library\ShopHealth($this->registry);
				$health->record('database_export', 0, 'ok');
				$json['success'] = $this->language->get('text_success');
			} elseif (($page * 200) >= $record_total) {
				$json['text'] = sprintf($this->language->get('text_backup'), $table, ($page - 1) * 200, $record_total);

				$json['next'] = $this->url->link('tool/backup.backup', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($filename) . '&table=' . $table . '&page=1', true);
			} else {
				$json['text'] = sprintf($this->language->get('text_backup'), $table, ($page - 1) * 200, $page * 200);

				$json['next'] = $this->url->link('tool/backup.backup', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($filename) . '&table=' . $table . '&page=' . ($page + 1), true);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Restore
	 *
	 * @return void
	 */
	public function restore(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename'])) {
			$filename = basename(html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8'));

			if (!self::validName($filename)) {
				$filename = '';
			}
		} else {
			$filename = '';
		}

		if (isset($this->request->get['position'])) {
			$position = (int)$this->request->get['position'];
		} else {
			$position = 0;
		}

		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$file = DIR_STORAGE . 'backup/' . $filename;

		if (!is_file($file)) {
			$json['error'] = $this->language->get('error_file');
		}

		if (!$json) {
			$this->load->model('tool/backup');

			$tables = $this->model_tool_backup->getTables();

			// We set $i so we can batch execute the queries rather than do them all at once.
			$i = 0;

			$skipped = (int)($this->request->get['skipped'] ?? 0);

			$handle = fopen($file, 'r');

			// Before the first table is emptied, check the whole file is in the backup format
			if ($position == 0) {
				$bad = 0;

				while (($check = fgets($handle)) !== false) {
					if (trim($check) !== '' && self::table($check) === '') {
						$bad++;
					}
				}

				if ($bad) {
					fclose($handle);

					$json['error'] = sprintf($this->language->get('error_format'), $bad);

					$this->response->addHeader('Content-Type: application/json');
					$this->response->setOutput(json_encode($json));

					return;
				}
			}

			fseek($handle, $position, SEEK_SET);

			while (!feof($handle) && ($i < 100)) {
				$position = ftell($handle);

				// A whole line, however long: one record can hold megabytes of text
				$line = fgets($handle);

				if ($i > 0 && (substr($line, 0, strlen('TRUNCATE TABLE `' . DB_PREFIX . 'user`')) == 'TRUNCATE TABLE `' . DB_PREFIX . 'user`' || substr($line, 0, strlen('TRUNCATE TABLE `' . DB_PREFIX . 'user_group`')) == 'TRUNCATE TABLE `' . DB_PREFIX . 'user_group`')) {
					fseek($handle, $position, SEEK_SET);

					break;
				}

				// Only whole lines in the exact format that backups are written in: TRUNCATE, or INSERT with quoted
				// values and NULL, on the shop's own tables. Tables that control logins, settings and code also need
				// the right to change user permissions. Anything else is skipped and counted.
				$table = self::table((string)$line);

				if ($table !== '' && in_array($table, $tables, true) && (!in_array(substr($table, strlen(DB_PREFIX)), self::SENSITIVE, true) || $this->user->hasPermission('modify', 'user/user_permission'))) {
					$this->db->query(substr($line, 0, strlen($line) - 2));
				} elseif (trim((string)$line) !== '') {
					$skipped++;
				}

				$i++;
			}

			$position = ftell($handle);

			$size = filesize($file);

			if ($position) {
				$json['progress'] = round(($position / $size) * 100);
			} else {
				$json['progress'] = 0;
			}

			if ($position && !feof($handle)) {
				$json['text'] = sprintf($this->language->get('text_restore'), $position, $size);

				$json['next'] = $this->url->link('tool/backup.restore', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($filename) . '&position=' . $position . '&skipped=' . $skipped, true);
			} else {
				$json['success'] = $this->language->get('text_success') . ($skipped ? ' ' . sprintf($this->language->get('text_skipped'), $skipped) : '');

				$this->cache->clear();
			}

			fclose($handle);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Upload
	 *
	 * @return void
	 */
	public function upload(): void {
		$this->load->language('tool/backup');

		$json = [];

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (empty($this->request->files['upload']['name']) || !is_file($this->request->files['upload']['tmp_name'])) {
			$json['error'] = $this->language->get('error_upload');
		}

		if (!$json) {
			// Sanitize the filename
			$filename = basename(html_entity_decode($this->request->files['upload']['name'], ENT_QUOTES, 'UTF-8'));

			// The same rule as restore and download use
			if (!self::validName($filename)) {
				$json['error'] = $this->language->get('error_file_type');
			}
		}

		if (!$json) {
			fc_move_upload($this->request->files['upload']['tmp_name'], DIR_STORAGE . 'backup/' . $filename);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Download
	 *
	 * @return void
	 */
	public function download(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename'])) {
			$filename = basename(html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8'));

			if (!self::validName($filename)) {
				$filename = '';
			}
		} else {
			$filename = '';
		}

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));
		}

		$file = DIR_STORAGE . 'backup/' . $filename;

		if (!is_file($file)) {
			$this->response->redirect($this->url->link('error/not_found', 'user_token=' . $this->session->data['user_token'], true));
		}

		if (!headers_sent()) {
			header('Content-Type: application/octet-stream');
			header('Content-Disposition: attachment; filename="' . $filename . '"');
			header('Expires: 0');
			header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
			header('Pragma: public');
			header('Content-Length: ' . filesize($file));

			if (ob_get_level()) {
				ob_end_clean();
			}

			readfile($file);

			exit();
		} else {
			exit($this->language->get('error_headers_sent'));
		}
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename'])) {
			$filename = basename(html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8'));

			if (!self::validName($filename)) {
				$filename = '';
			}
		} else {
			$filename = '';
		}

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$file = DIR_STORAGE . 'backup/' . $filename;

		if (!is_file($file)) {
			$json['error'] = $this->language->get('error_file');
		}

		if (!$json) {
			unlink($file);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Tables that control logins, settings and code
	 */
	private const SENSITIVE = ['session', 'customer_token', 'customer_authorize', 'customer_login', 'user', 'user_group', 'user_login', 'user_login_attempt', 'user_token', 'user_authorize', 'api', 'api_ip', 'api_session', 'setting', 'extension', 'extension_install', 'extension_path', 'modification', 'event', 'startup', 'cron', 'theme', 'rest_key'];

	/**
	 * A backup is a .sql file with a plain name
	 *
	 * @param string $filename
	 *
	 * @return bool
	 */
	private static function validName(string $filename): bool {
		return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,120}\.sql$/D', $filename);
	}

	/**
	 * The table of a backup line, or '' when the line is not exactly in the format backups are written in
	 *
	 * @param string $line
	 *
	 * @return string
	 */
	private static function table(string $line): string {
		if (preg_match('/^TRUNCATE TABLE `([a-z0-9_]+)`;\n$/D', $line, $match)) {
			return $match[1];
		}

		$value = "(?:'(?:[^'\\\\]++|\\\\.)*+'|NULL)";

		if (preg_match('/^INSERT INTO `([a-z0-9_]+)` \((?:`[a-z0-9_]+`, )*`[a-z0-9_]+`\) VALUES \(' . $value . '(?:, ' . $value . ')*\);\n$/Ds', $line, $match)) {
			return $match[1];
		}

		return '';
	}
}
