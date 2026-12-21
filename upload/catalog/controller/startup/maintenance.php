<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Maintenance
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Maintenance extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Fcommerce\System\Engine\Action|null
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		if ($this->config->get('config_maintenance')) {
			// Route
			if (isset($this->request->get['route'])) {
				$route = $this->request->get['route'];
			} else {
				$route = $this->config->get('action_default');
			}

			$ignore = [
				'common/language/language',
				'common/currency/currency'
			];

			// Show site if logged in as admin
			$user = new \Fcommerce\System\Library\Cart\User($this->registry);

			if (substr($route, 0, 3) != 'api' && !in_array($route, $ignore) && !$user->isLogged()) {
				return new \Fcommerce\System\Engine\Action('common/maintenance');
			}
		}

		return null;
	}
}
