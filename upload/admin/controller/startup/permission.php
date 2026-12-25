<?php
namespace Fcommerce\Admin\Controller\Startup;
/**
 * Class Permission
 *
 * @package Fcommerce\Admin\Controller\Startup
 */
class Permission extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Fcommerce\System\Engine\Action|null
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		if (isset($this->request->get['route'])) {
			$pos = strrpos($this->request->get['route'], '.');

			if ($pos === false) {
				$route = $this->request->get['route'];
			} else {
				$route = substr($this->request->get['route'], 0, $pos);
			}

			// We want to ignore some pages from having its permission checked.
			$ignore = [
				'common/dashboard',
				'common/login',
				'common/logout',
				'common/forgotten',
				'common/authorize',
				'common/language',
				'error/not_found',
				'error/permission'
			];

			// Users who may change the settings may open Updates and press "Update the database", so an update
			// copied by hand can be finished before its upgrade script hands out the new permission. Nothing else:
			// downloading and installing releases needs the tool/update permission itself.
			$method = $pos === false ? 'index' : substr($this->request->get['route'], $pos + 1);

			if ($route == 'tool/update' && in_array($method, ['index', 'notice', 'database'], true) && $this->user->hasPermission('modify', 'setting/setting')) {
				return null;
			}

			if ($this->feature->blocks($this->request->get['route'])) {
				return new \Fcommerce\System\Engine\Action('error/feature');
			}

			if (!in_array($route, $ignore) && !$this->user->hasPermission('access', $route)) {
				return new \Fcommerce\System\Engine\Action('error/permission');
			}
		}

		return null;
	}
}
