<?php
namespace Fcommerce\Admin\Controller\Common;
/**
 * Class Logout
 *
 * Can be loaded using $this->load->controller('common/logout');
 *
 * @package Fcommerce\Admin\Controller\Common
 */
class Logout extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->user->logout();

		unset($this->session->data['user_token']);

		$this->session->regenerate();

		$this->response->redirect($this->url->link('common/login', '', true));
	}
}
