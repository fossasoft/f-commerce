<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Api
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Api extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Fcommerce\System\Engine\Action|null
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		if (isset($this->request->get['route'])) {
			$route = strtolower((string)$this->request->get['route']);
		} else {
			$route = '';
		}

		$allowed = [
			'api/order',
			'api/subscription'
		];

		// Block direct access to other methods
		if (substr($route, 0, 4) == 'api/' && !in_array($route, $allowed)) {
			return new \Fcommerce\System\Engine\Action('startup/api.permission');
		}

		if (in_array($route, $allowed)) {
			$status = true;

			$required = [
				'route',
				'call',
				'username',
				'store_id',
				'language',
				'currency',
				'time',
				'signature'
			];

			foreach ($required as $key) {
				if (!isset($this->request->get[$key])) {
					$status = false;
				}
			}

			if ($status) {
				// API
				$this->load->model('user/api');

				$api_info = $this->model_user_api->getApiByUsername((string)$this->request->get['username']);

				if ($api_info) {
					// Check if IP is allowed
					$ip_data = [];

					$results = $this->model_user_api->getIps($api_info['api_id']);

					foreach ($results as $result) {
						$ip_data[] = trim($result['ip']);
					}

					if (!in_array(fc_get_ip(), $ip_data)) {
						$status = false;
					}
				} else {
					$status = false;
				}

				$time = (int)$this->request->get['time'];

				$time_start = time() - 450;
				$time_end = time() + 450;

				if ($time < $time_start || $time > $time_end) {
					$status = false;
				}
			}

			if ($status) {
				$string  = (string)$this->request->get['route'] . "\n";
				$string .= (string)$this->request->get['call'] . "\n";
				$string .= $api_info['username'] . "\n";
				$string .= (string)$this->request->server['HTTP_HOST'] . "\n";
				$string .= (!empty($this->request->server['PHP_SELF']) ? rtrim(dirname($this->request->server['PHP_SELF']), '/') . '/' : '/') . "\n";
				$string .= (int)$this->request->get['store_id'] . "\n";
				$string .= (string)$this->request->get['language'] . "\n";
				$string .= (string)$this->request->get['currency'] . "\n";
				$string .= md5(http_build_query($this->request->post)) . "\n";
				$string .= $time . "\n";

				if (!hash_equals(base64_encode(hash_hmac('sha1', $string, $api_info['key'], true)), rawurldecode($this->request->get['signature']))) {
					$status = false;
				}
			}

			// A signed request works once: the same signature cannot be sent again while its time is valid
			if ($status) {
				// The same value that was verified above, and checked and stored under a lock so two requests cannot both pass
				$replay = 'api_signature.' . hash('sha256', rawurldecode((string)$this->request->get['signature']));
				$lock = DB_PREFIX . 'api_replay';

				if (!(int)($this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 5) AS `ok`")->row['ok'] ?? 0)) {
					$status = false;
				} else {
					try {
						if ($this->cache->get($replay)) {
							$status = false;
						} else {
							$this->cache->set($replay, 1, 1000);
						}
					} finally {
						$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')");
					}
				}
			}

			if ($status) {
				$this->model_user_api->addHistory($api_info['api_id'], $this->request->get['call'], fc_get_ip());
			} else {
				return new \Fcommerce\System\Engine\Action('startup/api.permission');
			}
		}

		return null;
	}

	/**
	 * Permission
	 *
	 * @return void
	 */
	public function permission(): void {
		$this->language->load('error/permission');

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
		$this->response->setOutput(json_encode(['error' => $this->language->get('text_error')]));
	}
}
