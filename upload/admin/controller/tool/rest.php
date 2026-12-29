<?php
namespace Fcommerce\Admin\Controller\Tool;
/**
 * Class Rest
 *
 * System > REST API: settings, keys, a request explorer and the request log.
 *
 * @package Fcommerce\Admin\Controller\Tool
 */
class Rest extends \Fcommerce\System\Engine\Controller {
	/**
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/rest');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('tool/rest', $token)]
		];

		$this->load->model('setting/setting');
		$this->load->model('rest/key');
		$this->load->model('rest/spec');

		$setting = $this->model_setting_setting->getSetting('rest');

		$data['rest_status'] = (int)($setting['rest_status'] ?? 0);
		$data['rest_log'] = (int)($setting['rest_log'] ?? 1);
		$data['rest_log_days'] = (int)($setting['rest_log_days'] ?? 30);
		$data['rest_rate_limit'] = (int)($setting['rest_rate_limit'] ?? 120);
		$data['rest_cors'] = (string)($setting['rest_cors'] ?? '');

		$data['mcp'] = rtrim(HTTP_SERVER, '/') . '/rest.php/mcp';
		$data['base'] = rtrim(HTTP_SERVER, '/') . '/rest.php/v1';
		$data['scopes'] = \Fcommerce\Admin\Model\Rest\Key::SCOPES;

		$endpoints = [];

		foreach ($this->model_rest_spec->endpoints() as $endpoint) {
			$endpoints[] = [
				'method'  => $endpoint['method'],
				'path'    => $endpoint['path'],
				'scope'   => $endpoint['scope'],
				'access'  => $endpoint['access'],
				'summary' => $endpoint['summary'],
				'query'   => $endpoint['query'],
				'body'    => $endpoint['body'] !== null
			];
		}

		$data['endpoints'] = $endpoints;
		$data['endpoints_json'] = json_encode($endpoints, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

		$data['keys_filter'] = [];

		foreach ($this->model_rest_key->getKeys() as $key) {
			$data['keys_filter'][] = ['rest_key_id' => $key['rest_key_id'], 'name' => $key['name']];
		}

		$data['save'] = $this->url->link('tool/rest.save', $token);
		$data['key_list'] = $this->url->link('tool/rest.keys', $token);
		$data['key_save'] = $this->url->link('tool/rest.saveKey', $token);
		$data['key_roll'] = $this->url->link('tool/rest.roll', $token);
		$data['key_delete'] = $this->url->link('tool/rest.deleteKey', $token);
		$data['log_list'] = $this->url->link('tool/rest.log', $token);
		$data['log_clear'] = $this->url->link('tool/rest.clearLog', $token);
		$data['openapi'] = $this->url->link('tool/rest.openapi', $token);

		$data['keys'] = $this->getKeys();
		$data['log'] = $this->getLog();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/rest', $data));
	}

	/**
	 * Save the API settings
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('tool/rest');

		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/rest')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$days = (int)($post['rest_log_days'] ?? 30);
		$limit = (int)($post['rest_rate_limit'] ?? 120);

		if ($days < 1 || $days > 3650) {
			$json['error']['log-days'] = $this->language->get('error_log_days');
		}

		if ($limit < 0 || $limit > 100000) {
			$json['error']['rate-limit'] = $this->language->get('error_rate_limit');
		}

		$origins = [];

		foreach (preg_split('/[\s,]+/', html_entity_decode((string)($post['rest_cors'] ?? ''), ENT_QUOTES, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) as $origin) {
			if ($origin == '*' || preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#i', $origin)) {
				$origins[] = $origin;
			} else {
				$json['error']['cors'] = sprintf($this->language->get('error_cors'), htmlspecialchars($origin, ENT_QUOTES, 'UTF-8'));
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('rest', [
				'rest_status'     => (int)!empty($post['rest_status']),
				'rest_log'        => (int)!empty($post['rest_log']),
				'rest_log_days'   => $days,
				'rest_rate_limit' => $limit,
				'rest_cors'       => implode("\n", array_unique($origins))
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The keys table, loaded again after a change
	 *
	 * @return void
	 */
	public function keys(): void {
		$this->load->language('tool/rest');

		$this->response->setOutput($this->getKeys());
	}

	/**
	 * @return string
	 */
	private function getKeys(): string {
		$this->load->model('rest/key');

		$data['keys'] = [];

		foreach ($this->model_rest_key->getKeys() as $key) {
			$expired = $key['date_expire'] && $key['date_expire'] < date('Y-m-d');

			$data['keys'][] = [
				'rest_key_id'    => $key['rest_key_id'],
				'name'           => $key['name'],
				'prefix'         => $key['prefix'],
				'scope'          => $key['scope'],
				'status'         => (int)$key['status'],
				'expired'        => $expired,
				'date_expire'    => $key['date_expire'] ? date($this->language->get('date_format_short'), strtotime($key['date_expire'])) : '',
				'date_last_used' => $key['date_last_used'] ? date($this->language->get('datetime_format'), strtotime($key['date_last_used'])) : '',
				'date_added'     => date($this->language->get('date_format_short'), strtotime($key['date_added'])),
				'json'           => json_encode([
					'rest_key_id' => (int)$key['rest_key_id'],
					'name'        => html_entity_decode($key['name'], ENT_QUOTES, 'UTF-8'),
					'scope'       => $key['scope'],
					'ip'          => implode("\n", $key['ip']),
					'date_expire' => (string)$key['date_expire'],
					'status'      => (int)$key['status']
				])
			];
		}

		$data['scopes'] = \Fcommerce\Admin\Model\Rest\Key::SCOPES;

		return $this->load->view('tool/rest_key', $data);
	}

	/**
	 * Add or change a key. A new key's secret is returned once.
	 *
	 * @return void
	 */
	public function saveKey(): void {
		$this->load->language('tool/rest');

		$json = [];

		$post = $this->request->post;
		$rest_key_id = (int)($post['rest_key_id'] ?? 0);

		if (!$this->user->hasPermission('modify', 'tool/rest')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$name = trim((string)($post['name'] ?? ''));

		if (fc_strlen($name) < 1 || fc_strlen($name) > 64) {
			$json['error']['key-name'] = $this->language->get('error_key_name');
		}

		$expire = (string)($post['date_expire'] ?? '');

		if ($expire !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expire)) {
			$json['error']['key-expire'] = $this->language->get('error_key_expire');
		}

		foreach (preg_split('/[\s,]+/', (string)($post['ip'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			[$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
			$packed = @inet_pton($net);

			if ($packed === false || ($bits !== null && (!ctype_digit($bits) || (int)$bits > strlen($packed) * 8))) {
				$json['error']['key-ip'] = sprintf($this->language->get('error_key_ip'), htmlspecialchars($entry, ENT_QUOTES, 'UTF-8'));

				break;
			}
		}

		$this->load->model('rest/key');

		if ($rest_key_id && !$this->model_rest_key->getKey($rest_key_id)) {
			$json['error']['warning'] = $this->language->get('error_key_missing');
		}

		if (!$json && ($scope = $this->overreach((array)($post['scope'] ?? [])))) {
			$json['error']['warning'] = sprintf($this->language->get('error_key_scope'), $scope);
		}

		if (!$json) {
			$input = [
				'name'        => $name,
				'scope'       => (array)($post['scope'] ?? []),
				'ip'          => (string)($post['ip'] ?? ''),
				'date_expire' => $expire,
				'status'      => !empty($post['status'])
			];

			if ($rest_key_id) {
				$this->model_rest_key->editKey($rest_key_id, $input);
			} else {
				[$rest_key_id, $json['key']] = $this->model_rest_key->addKey($input);
			}

			$json['success'] = $this->language->get('text_key_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Give a key a new secret
	 *
	 * @return void
	 */
	public function roll(): void {
		$this->load->language('tool/rest');

		$json = [];

		$rest_key_id = (int)($this->request->post['rest_key_id'] ?? 0);

		$this->load->model('rest/key');

		if (!$this->user->hasPermission('modify', 'tool/rest')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->model_rest_key->getKey($rest_key_id)) {
			$json['error'] = $this->language->get('error_key_missing');
		} elseif ($scope = $this->overreach((array)($this->model_rest_key->getKey($rest_key_id)['scope'] ?? []))) {
			$json['error'] = sprintf($this->language->get('error_key_scope'), $scope);
		}

		if (!$json) {
			$json['key'] = $this->model_rest_key->rollKey($rest_key_id);
			$json['success'] = $this->language->get('text_key_rolled');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return void
	 */
	public function deleteKey(): void {
		$this->load->language('tool/rest');

		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/rest')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('rest/key');

			$this->model_rest_key->deleteKey((int)($this->request->post['rest_key_id'] ?? 0));

			$json['success'] = $this->language->get('text_key_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The request log table
	 *
	 * @return void
	 */
	public function log(): void {
		$this->load->language('tool/rest');

		$this->response->setOutput($this->getLog());
	}

	/**
	 * @return string
	 */
	private function getLog(): string {
		$this->load->model('rest/key');

		$get = $this->request->get;

		$filter = [
			'rest_key_id' => (int)($get['filter_rest_key_id'] ?? 0),
			'status'      => preg_match('/^[2-5]xx$/', (string)($get['filter_status'] ?? '')) ? $get['filter_status'] : ''
		];

		$page = max(1, (int)($get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 10;

		$data['logs'] = [];

		foreach ($this->model_rest_key->getLogs($filter + ['start' => ($page - 1) * $limit, 'limit' => $limit]) as $row) {
			$data['logs'][] = [
				'name'       => $row['name'] ?? '',
				'method'     => htmlspecialchars($row['method'], ENT_QUOTES, 'UTF-8'),
				'path'       => htmlspecialchars($row['path'], ENT_QUOTES, 'UTF-8'),
				'status'     => (int)$row['status'],
				'ip'         => htmlspecialchars($row['ip'], ENT_QUOTES, 'UTF-8'),
				'duration'   => (int)$row['duration'],
				'date_added' => date($this->language->get('datetime_format'), strtotime($row['date_added']))
			];
		}

		$total = $this->model_rest_key->getTotalLogs($filter);

		$url = '';

		if ($filter['rest_key_id']) {
			$url .= '&filter_rest_key_id=' . $filter['rest_key_id'];
		}

		if ($filter['status']) {
			$url .= '&filter_status=' . $filter['status'];
		}

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('tool/rest.log', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($total, $page * $limit), $total, ceil($total / $limit));

		return $this->load->view('tool/rest_log', $data);
	}

	/**
	 * @return void
	 */
	public function clearLog(): void {
		$this->load->language('tool/rest');

		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/rest')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('rest/key');

			$this->model_rest_key->clearLogs();

			$json['success'] = $this->language->get('text_log_cleared');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Download the OpenAPI description
	 *
	 * @return void
	 */
	public function openapi(): void {
		$this->load->model('rest/spec');

		$spec = $this->model_rest_spec->openapi(rtrim(HTTP_SERVER, '/') . '/rest.php/v1');

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Content-Disposition: attachment; filename="f-commerce-openapi.json"');
		$this->response->setOutput(json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

	/**
	 * The first scope in $scope that the signed-in user may not use, or ''
	 *
	 * @param array<string, mixed> $scope
	 *
	 * @return string
	 */
	private function overreach(array $scope): string {
		foreach (\Fcommerce\Admin\Model\Rest\Key::ROUTES as $name => $routes) {
			$level = $scope[$name] ?? 'none';

			foreach ((array)$routes as $route) {
				if (($level == 'read' || $level == 'write') && !$this->user->hasPermission('access', $route)) {
					return $name;
				}

				if ($level == 'write' && !$this->user->hasPermission('modify', $route)) {
					return $name;
				}
			}
		}

		return '';
	}
}
