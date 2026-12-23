<?php
namespace Fcommerce\Admin\Controller\Tool;

class RecordList extends \Fcommerce\System\Engine\Controller {
	private const ROUTES = ['order' => 'sale/order', 'customer' => 'customer/customer'];

	public function index(): void {
		$data = $this->load->language('tool/record_list');
		$this->document->setTitle($data['heading_title']);
		$this->load->model('tool/record_list');

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['home'] = $this->url->link('common/dashboard', $token);
		$data['save'] = $this->url->link('tool/record_list.save', $token);
		$data['notice'] = $this->session->data['record_list_notice'] ?? '';
		unset($this->session->data['record_list_notice']);
		$data['can_edit'] = $this->user->hasPermission('modify', 'tool/record_list');
		$data['lists'] = [];

		foreach ($this->model_tool_record_list->getLists() as $list) {
			foreach (self::ROUTES as $type => $route) {
				$list[$type . '_url'] = $this->user->hasPermission('access', $route) ? $this->url->link($route, $token . '&filter_list_id=' . (int)$list['list_id']) : '';
			}

			$data['lists'][] = $list;
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/record_list', $data));
	}

	public function save(): void {
		$this->load->language('tool/record_list');
		$post = $this->request->post;
		$list_id = filter_var($post['list_id'] ?? 0, FILTER_VALIDATE_INT);
		$name = is_string($post['name'] ?? null) ? trim(html_entity_decode($post['name'], ENT_QUOTES, 'UTF-8')) : '';
		$colour = $post['colour'] ?? '';
		$delete = ($post['operation'] ?? '') === 'delete';

		if (!$this->canWrite()) {
			$key = 'error_permission';
		} elseif ($list_id === false || $list_id < 0 || ($delete && !$list_id) || (!$delete && ($name === '' || fc_strlen($name) > 80 || !is_string($colour) || !preg_match('/^#[0-9a-f]{6}$/iD', $colour)))) {
			$key = 'error_list';
		} else {
			$this->load->model('tool/record_list');

			if ($delete) {
				$this->model_tool_record_list->deleteList($list_id);
				$key = 'text_deleted';
			} else {
				$this->model_tool_record_list->saveList($list_id, $name, strtolower($colour));
				$key = 'text_saved';
			}
		}

		$this->session->data['record_list_notice'] = ['text' => $this->language->get($key), 'error' => str_starts_with($key, 'error_')];
		$this->response->redirect($this->url->link('tool/record_list', 'user_token=' . $this->session->data['user_token']));
	}

	public function panel(string $type = '', int $id = 0, int $customer_id = 0): string {
		if (!$id || !isset(self::ROUTES[$type]) || !$this->user->hasPermission('access', 'tool/record_list') || !$this->user->hasPermission('access', self::ROUTES[$type])) {
			return '';
		}

		$data = $this->load->language('tool/record_list', 'record_list');
		$this->load->model('tool/record_list');
		$token = 'user_token=' . $this->session->data['user_token'];
		$data['manager'] = $this->url->link('tool/record_list', $token);
		$data['assign'] = $this->url->link('tool/record_list.assign', $token);
		$data['scope'] = $type;
		$data['record_id'] = $id;
		$data['can_edit'] = $this->user->hasPermission('modify', self::ROUTES[$type]);
		$data['memberships'] = $this->model_tool_record_list->getMemberships($type, [$id])[$id] ?? [];
		$data['inherited'] = $customer_id ? ($this->model_tool_record_list->getMemberships('customer', [$customer_id])[$customer_id] ?? []) : [];
		$data['available'] = array_diff_key(array_column($this->model_tool_record_list->getLists(), null, 'list_id'), array_column($data['memberships'], null, 'list_id'));

		return $this->load->view('tool/record_list_panel', $data);
	}

	public function assign(): void {
		$post = $this->request->post;
		$type = $post['scope'] ?? '';
		$id = filter_var($post['record_id'] ?? 0, FILTER_VALIDATE_INT);
		$list_id = filter_var($post['list_id'] ?? 0, FILTER_VALIDATE_INT);
		$token = 'user_token=' . $this->session->data['user_token'];

		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($type) || !isset(self::ROUTES[$type]) || !$this->user->hasPermission('access', self::ROUTES[$type]) || !$this->user->hasPermission('modify', self::ROUTES[$type]) || $id < 1 || $list_id < 1) {
			$this->response->redirect($this->url->link('tool/record_list', $token));
		}

		$this->load->model('tool/record_list');
		$this->model_tool_record_list->assign($type, $id, $list_id, ($post['operation'] ?? '') !== 'remove');
		$method = $type === 'order' ? '.info' : '.form';
		$this->response->redirect($this->url->link(self::ROUTES[$type] . $method, $token . '&' . $type . '_id=' . $id) . '#record-lists');
	}

	private function canWrite(): bool {
		return ($this->request->server['REQUEST_METHOD'] ?? '') === 'POST' && $this->user->hasPermission('modify', 'tool/record_list');
	}
}
