<?php
namespace Fcommerce\Admin\Controller\Common;
/**
 * Class Header
 *
 * Can be loaded using $this->load->controller('common/header');
 *
 * @package Fcommerce\Admin\Controller\Common
 */
class Header extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');

		// Every admin page: F-Commerce | Page title
		$title = trim(strip_tags($this->document->getTitle()));

		$data['title'] = $title === '' || strcasecmp($title, 'f-commerce') == 0 ? 'F-Commerce' : 'F-Commerce | ' . $title;
		$data['base'] = HTTP_SERVER;
		$data['description'] = $this->document->getDescription();
		$data['keywords'] = $this->document->getKeywords();

		// Hard coding css so they can be replaced via the event's system.
		$data['bootstrap'] = 'view/stylesheet/shadcn.css';
		$data['icons'] = fc_asset('view/stylesheet/fonts/fontawesome/css/all.min.css', DIR_APPLICATION);
		$data['stylesheet'] = 'view/stylesheet/stylesheet.css';

		foreach (['bootstrap', 'stylesheet'] as $style) {
			$path = DIR_APPLICATION . $data[$style];

			if (is_file($path)) {
				$data[$style] .= '?v=' . filemtime($path);
			}
		}

		// Hard coding scripts so they can be replaced via the event's system.
		$data['jquery'] = fc_asset('view/javascript/jquery/jquery-3.7.1.min.js', DIR_APPLICATION);
		$data['common'] = 'view/javascript/common.js';

		if (is_file(DIR_APPLICATION . $data['common'])) {
			$data['common'] .= '?v=' . filemtime(DIR_APPLICATION . $data['common']);
		}

		// Fields and tabs of features that are switched off
		$data['feature_css'] = $this->feature->css();

		$data['links'] = $this->document->getLinks();
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts();

		// Fav icon
		if (is_file(DIR_IMAGE . $this->config->get('config_icon'))) {
			$data['icon'] = HTTP_CATALOG . 'image/' . $this->config->get('config_icon');
		} else {
			$data['icon'] = '';
		}

		$this->load->language('common/header');

		if (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || !hash_equals((string)$this->session->data['user_token'], (string)$this->request->get['user_token'])) {
			$data['logged'] = false;

			$data['home'] = $this->url->link('common/login');
		} else {
			$data['logged'] = true;

			$data['home'] = $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token']);

			$data['language'] = $this->load->controller('common/language');

			// Notifications
			$filter_data = [
				'start' => 0,
				'limit' => 5
			];

			$data['notifications'] = [];

			$this->load->model('tool/notification');

			$results = $this->model_tool_notification->getNotifications($filter_data);

			foreach ($results as $result) {
				$data['notifications'][] = [
					'title' => $result['title'],
					'href'  => $this->url->link('tool/notification.info', 'user_token=' . $this->session->data['user_token'] . '&notification_id=' . $result['notification_id'])
				];
			}

			$data['notification_all'] = $this->url->link('tool/notification', 'user_token=' . $this->session->data['user_token']);
			$data['notification_total'] = $this->model_tool_notification->getTotalNotifications(['filter_status' => 0]);

			$data['profile'] = $this->url->link('user/profile', 'user_token=' . $this->session->data['user_token']);

			// User
			$this->load->model('user/user');

			$user_info = $this->model_user_user->getUser($this->user->getId());

			if ($user_info) {
				$data['firstname'] = $user_info['firstname'];
				$data['lastname'] = $user_info['lastname'];
			} else {
				$data['firstname'] = '';
				$data['lastname'] = '';
			}

			// Image
			$this->load->model('tool/image');

			if ($user_info && $user_info['image'] && is_file(DIR_IMAGE . html_entity_decode($user_info['image'], ENT_QUOTES, 'UTF-8'))) {
				$data['image'] = $this->model_tool_image->resize($user_info['image'], 90, 90);
			} else {
				$data['image'] = $this->model_tool_image->resize('profile.png', 90, 90);
			}

			// Stores
			$stores = [];

			$stores[] = [
				'name' => $this->config->get('config_name'),
				'href' => HTTP_CATALOG
			];

			$this->load->model('setting/store');

			$data['stores'] = array_merge($stores, $this->model_setting_store->getStores());

			$data['logout'] = $this->url->link('common/logout', 'user_token=' . $this->session->data['user_token']);
		}

		return $this->load->view('common/header', $data);
	}
}
