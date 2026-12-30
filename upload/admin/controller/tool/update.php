<?php
namespace Fcommerce\Admin\Controller\Tool;
/**
 * Class Update
 *
 * System > Maintenance > Updates: core updates from GitHub releases, backups and rollback.
 *
 * @package Fcommerce\Admin\Controller\Tool
 */
class Update extends \Fcommerce\System\Engine\Controller {
	private const STEPS = ['download', 'extract', 'backup', 'install', 'migrate'];

	/**
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/update');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('tool/update', $token)]
		];

		$this->load->model('tool/update');

		$data['version'] = VERSION;
		$data['repo'] = $this->model_tool_update->repo();
		$data['repo_url'] = 'https://github.com/' . $data['repo'] . '/releases';
		$data['missing'] = $this->model_tool_update->requirements();
		$data['pending'] = $this->model_tool_update->pending();

		$data['update_check'] = (int)($this->config->get('update_check') === '' ? 1 : $this->config->get('update_check'));
		$data['update_repo'] = (string)$this->config->get('update_repo');
		$data['update_key'] = (string)$this->config->get('update_key');
		$data['default_repo'] = \Fcommerce\Admin\Model\Tool\Update::REPO;

		$data['backup_table'] = $this->load->view('tool/update_backup', ['backups' => $this->getBackups(), 'download' => $this->url->link('tool/update.downloadBackup', $token)]);
		$data['log'] = $this->model_tool_update->getLog();

		$data['check'] = $this->url->link('tool/update.check', $token);
		$data['step'] = $this->url->link('tool/update.step', $token);
		$data['cancel'] = $this->url->link('tool/update.cancel', $token);
		$data['restore'] = $this->url->link('tool/update.restore', $token);
		$data['delete'] = $this->url->link('tool/update.deleteBackup', $token);
		$data['save'] = $this->url->link('tool/update.save', $token);
		$data['database'] = $this->url->link('tool/update.database', $token);
		$data['backup_list'] = $this->url->link('tool/update.backups', $token);
		$data['download'] = $this->url->link('tool/update.downloadBackup', $token);

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/update', $data));
	}

	/**
	 * Look for a newer release. ?force=1 skips the 12 hour cache.
	 *
	 * @return void
	 */
	public function check(): void {
		$this->load->language('tool/update');

		$json = [];

		$this->load->model('tool/update');

		if (!$this->can('access')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($missing = $this->model_tool_update->requirements()) {
			$json['error'] = sprintf($this->language->get('error_requirements'), implode(', ', $missing));
		}

		if (!$json) {
			$latest = $this->model_tool_update->getLatest(!empty($this->request->get['force']));

			if (!empty($latest['error'])) {
				$json['error'] = htmlspecialchars($latest['error'], ENT_QUOTES, 'UTF-8');
			} else {
				$json['version'] = htmlspecialchars($latest['version'], ENT_QUOTES, 'UTF-8');
				$json['name'] = htmlspecialchars($latest['name'], ENT_QUOTES, 'UTF-8');
				$json['notes'] = $this->markdown($latest['notes']);
				$json['date'] = $latest['date'] ? date($this->language->get('date_format_short'), strtotime($latest['date'])) : '';
				$json['url'] = str_starts_with($latest['url'], 'https://github.com/') ? $latest['url'] : '';
				$json['size'] = $latest['size'] ? round($latest['size'] / 1048576, 1) . ' MB' : '';
				$json['verified'] = (bool)$latest['sha256'];

				// Signed with the right key, so the install button shows only for a release that will pass
				if ($json['verified']) {
					try {
						$this->model_tool_update->verifySignature($latest);
					} catch (\RuntimeException $e) {
						$json['verified'] = false;
					}
				}
				$json['update'] = $this->model_tool_update->hasUpdate($latest);
				$json['checked'] = date($this->language->get('datetime_format'), (int)$latest['checked']);
				$json['text'] = $json['update'] ? sprintf($this->language->get('text_available'), $json['version']) : sprintf($this->language->get('text_latest'), VERSION);

				// Extensions keep working in versions with the same first number
				if ($json['update'] && (int)$latest['version'] > (int)VERSION) {
					$this->load->model('plugin/update');

					$json['extensions'] = array_map(static fn (string $name): string => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), $this->model_plugin_update->untested((string)$latest['version']));

					if ($json['extensions']) {
						$json['extensions_text'] = sprintf($this->language->get('text_untested'), (int)$latest['version'], implode(', ', $json['extensions']));
					}
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * A short notice for the dashboard when a newer version is out
	 *
	 * @return void
	 */
	public function notice(): void {
		$this->load->language('tool/update');

		$json = [];

		if ($this->can('access', true) && $this->config->get('update_check') !== '0' && $this->config->get('update_check') !== 0) {
			$this->load->model('tool/update');

			if (!$this->model_tool_update->requirements()) {
				$latest = $this->model_tool_update->getLatest();

				if ($this->model_tool_update->hasUpdate($latest)) {
					$json['text'] = sprintf($this->language->get('text_notice'), htmlspecialchars($latest['version'], ENT_QUOTES, 'UTF-8'), VERSION);
					$json['href'] = $this->url->link('tool/update', 'user_token=' . $this->session->data['user_token']);
					$json['button'] = $this->language->get('button_view');
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Run one update step: download, extract, backup, install or migrate
	 *
	 * @return void
	 */
	public function step(): void {
		$this->load->language('tool/update');

		$json = [];

		$step = (string)($this->request->post['step'] ?? '');

		if (!$this->can('modify')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!in_array($step, self::STEPS, true)) {
			$json['error'] = $this->language->get('error_step');
		}

		$this->load->model('tool/update');

		if (!$json && ($missing = $this->model_tool_update->requirements())) {
			$json['error'] = sprintf($this->language->get('error_requirements'), implode(', ', $missing));
		}

		if (!$json) {
			@set_time_limit(900);
			ignore_user_abort(true);

			try {
				switch ($step) {
					case 'download':
						$this->model_tool_update->download($this->model_tool_update->getLatest(true));
						$json['text'] = $this->language->get('text_step_download');
						$json['next'] = 'extract';
						break;
					case 'extract':
						$result = $this->model_tool_update->extract();

						if ($result['unwritable']) {
							$json['error'] = $this->language->get('error_unwritable');
							$json['files'] = array_map(fn ($path) => htmlspecialchars($path, ENT_QUOTES, 'UTF-8'), $result['unwritable']);

							$this->model_tool_update->cancel();
						} else {
							$json['text'] = sprintf($this->language->get('text_step_extract'), $result['files'], $result['remove']);

							if ($result['modified']) {
								$json['warning'] = sprintf($this->language->get('text_modified'), count($result['modified']));
								$json['files'] = array_map(fn ($path) => htmlspecialchars($path, ENT_QUOTES, 'UTF-8'), array_slice($result['modified'], 0, 50));
							}

							$json['next'] = 'backup';
						}
						break;
					case 'backup':
						$name = $this->model_tool_update->backup();
						$json['text'] = sprintf($this->language->get('text_step_backup'), htmlspecialchars($name, ENT_QUOTES, 'UTF-8'));
						$json['next'] = 'install';
						break;
					case 'install':
						$result = $this->model_tool_update->install();
						$json['text'] = sprintf($this->language->get('text_step_install'), $result['copied'], $result['removed']);
						$json['next'] = 'migrate';
						break;
					case 'migrate':
						$done = $this->model_tool_update->migrate();
						$json['text'] = sprintf($this->language->get('text_step_migrate'), count($done));
						$json['success'] = sprintf($this->language->get('text_success'), VERSION);
						break;
				}
			} catch (\Throwable $e) {
				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

				// Before files are copied nothing has changed: start clean next time
				if (in_array($step, ['download', 'extract', 'backup'], true)) {
					$this->model_tool_update->cancel();
				}

				$this->log->write('Update ' . $step . ': ' . $e->getMessage());
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Database changes and upgrade scripts for files copied by hand
	 *
	 * @return void
	 */
	public function database(): void {
		$this->load->language('tool/update');

		$json = [];

		if (!$this->can('modify', true)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('tool/update');

			try {
				$done = $this->model_tool_update->migrate(true);

				$json['success'] = sprintf($this->language->get('text_database'), count($done));
			} catch (\Throwable $e) {
				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Throw away an update that did not finish copying files
	 *
	 * @return void
	 */
	public function cancel(): void {
		$this->load->language('tool/update');

		$json = [];

		if (!$this->can('modify')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('tool/update');

		if (!$json && $this->model_tool_update->pending() == 'install') {
			$json['error'] = $this->language->get('error_cancel_install');
		}

		if (!$json) {
			$this->model_tool_update->cancel();

			$json['success'] = $this->language->get('text_cancelled');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Put back the core files from a backup
	 *
	 * @return void
	 */
	public function restore(): void {
		$this->load->language('tool/update');

		$json = [];

		if (!$this->can('modify')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('tool/update');

			try {
				$count = $this->model_tool_update->restore((string)($this->request->post['name'] ?? ''));

				$json['success'] = sprintf($this->language->get('text_restored'), $count);
			} catch (\Throwable $e) {
				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return void
	 */
	public function deleteBackup(): void {
		$this->load->language('tool/update');

		$json = [];

		if (!$this->can('modify')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('tool/update');

			$this->model_tool_update->deleteBackup((string)($this->request->post['name'] ?? ''));

			$json['success'] = $this->language->get('text_backup_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Download a backup zip
	 *
	 * @return void
	 */
	public function downloadBackup(): void {
		if (!$this->can('modify')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token']));

			return;
		}

		$name = basename((string)($this->request->get['name'] ?? ''));
		$file = DIR_STORAGE . 'update/backup/' . $name;

		if (!preg_match('/^f-commerce-[\w.-]+\.zip$/', $name) || !is_file($file)) {
			$this->response->redirect($this->url->link('tool/update', 'user_token=' . $this->session->data['user_token']));

			return;
		}

		$this->response->addHeader('Content-Type: application/zip');
		$this->response->addHeader('Content-Disposition: attachment; filename="' . $name . '"');
		$this->response->addHeader('Content-Length: ' . filesize($file));
		$this->response->setOutput((string)file_get_contents($file));
	}

	/**
	 * The backups table
	 *
	 * @return void
	 */
	public function backups(): void {
		$this->load->language('tool/update');

		$data['backups'] = $this->getBackups();
		$data['download'] = $this->url->link('tool/update.downloadBackup', 'user_token=' . $this->session->data['user_token']);

		$this->response->setOutput($this->load->view('tool/update_backup', $data));
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function getBackups(): array {
		$this->load->model('tool/update');

		$backups = [];

		foreach ($this->model_tool_update->getBackups() as $backup) {
			$backups[] = [
				'name' => $backup['name'],
				'size' => round($backup['size'] / 1048576, 1) . ' MB',
				'date' => date($this->language->get('datetime_format'), $backup['date'])
			];
		}

		return $backups;
	}

	/**
	 * Save update settings
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('tool/update');

		$json = [];

		if (!$this->can('modify')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$repo = trim((string)($this->request->post['update_repo'] ?? ''));

		if ($repo !== '' && !preg_match('#^[\w.-]+/[\w.-]+$#', $repo)) {
			$json['error']['repo'] = $this->language->get('error_repo');
		}

		$key = trim((string)($this->request->post['update_key'] ?? ''));

		$this->load->model('tool/update');

		if ($key !== '' && !\Fcommerce\Admin\Model\Tool\Update::validKey($key)) {
			$json['error']['key'] = $this->language->get('error_key');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('update', [
				'update_check' => (int)!empty($this->request->post['update_check']),
				'update_repo'  => $repo,
				'update_key'   => $key
			]);

			@unlink(DIR_STORAGE . 'update/latest.json');

			$json['success'] = $this->language->get('text_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * May the user do this? Users who may change the shop settings may also view the page and run
	 * "Update the database" ($manual), so an update copied by hand can be finished before the upgrade
	 * script gives them the new permission. Installing releases and changing the source needs tool/update.
	 */
	private function can(string $type, bool $manual = false): bool {
		return $this->user->hasPermission($type, 'tool/update') || ($manual && $this->user->hasPermission('modify', 'setting/setting'));
	}

	/**
	 * Release notes are Markdown. Show them as simple, safe HTML: headings, lists, bold, code and links.
	 */
	private function markdown(string $text): string {
		$html = '';
		$list = false;

		foreach (preg_split('/\r\n|\r|\n/', htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) as $line) {
			$line = rtrim($line);

			$line = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $line);
			$line = preg_replace('/`([^`]+)`/', '<code>$1</code>', $line);
			$line = preg_replace('/\[([^\]]+)\]\((https:\/\/[^\s)]+)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $line);

			if (preg_match('/^\s*[-*] (.*)$/', $line, $match)) {
				$html .= ($list ? '' : '<ul>') . '<li>' . $match[1] . '</li>';
				$list = true;

				continue;
			}

			if ($list) {
				$html .= '</ul>';
				$list = false;
			}

			if (preg_match('/^(#{1,4}) (.*)$/', $line, $match)) {
				$html .= '<h6>' . $match[2] . '</h6>';
			} elseif ($line !== '') {
				$html .= '<p>' . $line . '</p>';
			}
		}

		return $html . ($list ? '</ul>' : '');
	}
}
