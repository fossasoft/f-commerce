<?php
namespace Fcommerce\Admin\Controller\Tool;

class ShopHealth extends \Fcommerce\System\Engine\Controller {
	public function index(): void {
		$data = $this->load->language('tool/shop_health');
		$this->document->setTitle($data['heading_title']);
		$this->load->model('sale/payment_exception');

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['home'] = $this->url->link('common/dashboard', $token);

		foreach (['cron' => 'plugin/cron', 'mail' => 'setting/setting', 'backup' => 'tool/backup', 'log' => 'tool/log', 'payments' => 'sale/payment_exception'] as $name => $route) {
			$data[$name . '_url'] = $this->user->hasPermission('access', $route) ? $this->url->link($route, $token) : '';
		}

		$runner = $this->db->query("SELECT `date_modified` FROM `" . DB_PREFIX . "shop_health` WHERE `code` = 'cron' AND `subject_id` = 0")->row;
		$data['cron_last'] = $runner['date_modified'] ?? '';
		$data['cron_late'] = $data['cron_last'] && strtotime($data['cron_last']) < time() - 2 * 3600;

		$data['tasks'] = $this->db->query("SELECT c.`code`, c.`cycle`, c.`status`, h.`state`, h.`date_modified` FROM `" . DB_PREFIX . "cron` AS c LEFT JOIN `" . DB_PREFIX . "shop_health` AS h ON (h.`code` = 'cron_task' AND h.`subject_id` = c.`cron_id`) ORDER BY c.`status` DESC, c.`code`")->rows;

		foreach ($data['tasks'] as &$task) {
			$last = $task['date_modified'] ? strtotime($task['date_modified']) : 0;
			$next = $last ? strtotime('+1 ' . $task['cycle'], $last) : false;

			if (!$task['status']) {
				$task['state'] = 'disabled';
			} elseif ($task['state'] === 'running' && $last < time() - 3600) {
				$task['state'] = 'interrupted';
			} elseif ($task['state'] === 'ok' && $next && $next < time() - 3600) {
				$task['state'] = 'overdue';
			}

			$task['label'] = $data['text_state_' . ($task['state'] ?? 'unknown')];
		}
		unset($task);

		// Automatic imports that somebody has to look at
		$data['import_count'] = 0;
		$data['import_url'] = $this->user->hasPermission('access', 'catalog/import') ? $this->url->link('catalog/import', $token) : '';

		if ($this->feature->on('product_import_auto') && $data['import_url']) {
			$schedule = new \Fcommerce\System\Library\Import\Schedule($this->registry);

			$data['import_count'] = count(array_filter($schedule->list(), $schedule->isProblem(...)));
		}

		$data['mail'] = $this->db->query("SELECT s.`store_id`, s.`name`, h.`state`, h.`date_modified` FROM (SELECT 0 AS `store_id`, '" . $this->db->escape((string)$this->config->get('config_name')) . "' AS `name` UNION ALL SELECT `store_id`, `name` FROM `" . DB_PREFIX . "store`) AS s LEFT JOIN `" . DB_PREFIX . "shop_health` AS h ON (h.`code` = 'order_mail' AND h.`subject_id` = s.`store_id`) ORDER BY s.`store_id`")->rows;

		$latest = 0;

		foreach (glob(DIR_STORAGE . 'backup/*.sql') ?: [] as $backup) {
			if (is_file($backup) && filesize($backup) > 0) {
				$latest = max($latest, (int)filemtime($backup));
			}
		}

		$data['backup_last'] = $latest ? date('Y-m-d H:i:s', $latest) : '';
		$data['backup_export'] = $this->db->query("SELECT `state`, `date_modified` FROM `" . DB_PREFIX . "shop_health` WHERE `code` = 'database_export' AND `subject_id` = 0")->row;
		$providers = $this->model_sale_payment_exception->getProviders();
		$data['payment_providers'] = [];

		foreach ($providers as $code => $name) {
			$data['payment_providers'][] = ['name' => $name, 'last' => $this->model_sale_payment_exception->getLastPaid($code)];
		}

		$data['payment_status'] = $this->feature->on('payment_exception');
		$data['payment_count'] = $this->model_sale_payment_exception->getTotalExceptions($providers);

		// Selling in the EU: what is still missing
		$this->load->model('catalog/product');

		$product = $this->user->hasPermission('access', 'catalog/product');

		$data['low_count'] = $product ? $this->model_catalog_product->getTotalProducts(['filter_low' => true, 'filter_status' => 1]) : 0;
		$data['low_url'] = $product ? $this->url->link('catalog/product', $token . '&filter_status=1&filter_low=1') : '';

		foreach (['safety', 'contents'] as $missing) {
			$data[$missing . '_count'] = $this->model_catalog_product->getTotalProducts(['filter_missing' => $missing, 'filter_status' => 1]);
			$data[$missing . '_url'] = $product ? $this->url->link('catalog/product', $token . '&filter_status=1&filter_missing=' . $missing) : '';
		}

		$data['gdpr_limit'] = (int)$this->config->get('config_gdpr_limit');
		$data['eu'] = [];

		foreach (['safety', 'unit_price', 'gdpr'] as $code) {
			$data['eu'][$code] = $this->feature->on($code);
		}

		// Features of the list that wait for a detail, and those that somebody switched off, for each store
		$this->load->model('setting/store');

		$stores = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['eu_stores'] = [];

		foreach ($stores as $store) {
			$waiting = [];
			$off = [];

			foreach ($this->feature->all((int)$store['store_id']) as $code => $feature) {
				if ($feature['group'] != 'eu') {
					continue;
				}

				if (!$feature['on']) {
					$off[] = $this->feature->texts($code)['name'];
				} elseif ($feature['empty'] && !$feature['missing']) {
					$waiting[] = $this->feature->texts($code)['name'];
				}
			}

			$data['eu_stores'][] = [
				'name'    => count($stores) > 1 ? $store['name'] : '',
				'waiting' => implode(', ', $waiting),
				'off'     => implode(', ', $off)
			];
		}

		$data['feature_url'] = $this->user->hasPermission('access', 'setting/feature') ? $this->url->link('setting/feature', $token) : '';
		$data['legal_url'] = $this->user->hasPermission('access', 'setting/legal') ? $this->url->link('setting/legal', $token) : '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/shop_health', $data));
	}
}
