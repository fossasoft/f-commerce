<?php
namespace Fcommerce\Admin\Controller\Startup;
/**
 * Class Login
 *
 * @package Fcommerce\Admin\Controller\Startup
 */
class Login extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Fcommerce\System\Engine\Action
	 */
	public function index(): ?object {
		if (isset($this->request->get['route'])) {
			$route = (string)$this->request->get['route'];
		} else {
			$route = '';
		}

		// Remove any method call for checking ignore pages.
		$pos = strrpos($route, '.');

		if ($pos !== false) {
			$route = substr($route, 0, $pos);
		}

		$ignore = [
			'common/login',
			'common/forgotten',
			'common/language',
			'common/authorize'
		];

		// User
		$this->registry->set('user', new \Fcommerce\System\Library\Cart\User($this->registry));

		if (!$this->user->isLogged() && !in_array($route, $ignore)) {
			return new \Fcommerce\System\Engine\Action('common/login');
		}

		$ignore = [
			'common/login',
			'common/logout',
			'common/forgotten',
			'common/language',
			'common/authorize',
			'error/not_found',
			'error/permission'
		];

		if (!in_array($route, $ignore) && (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || !hash_equals((string)$this->session->data['user_token'], (string)$this->request->get['user_token']))) {
			return new \Fcommerce\System\Engine\Action('common/login');
		}

		return null;
	}
}
