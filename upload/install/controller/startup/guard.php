<?php
namespace Fcommerce\Install\Controller\Startup;
/**
 * Class Guard
 *
 * Decides which setup screens can be opened. A finished shop keeps them all closed.
 *
 * @package Fcommerce\Install\Controller\Startup
 */
class Guard extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		require_once(DIR_APPLICATION . 'setup.php');

		$route = (string)($this->request->get['route'] ?? 'install/setup');
		$language = 'language=' . $this->config->get('language_code');

		if (in_array($route, ['install/setup.unlock', 'install/setup.done'])) {
			return;
		}

		// A finished shop keeps the installer closed. The last screen only links to the shop and the admin.
		if (\Setup::configured() && !\Setup::pending()) {
			$this->response->redirect($this->url->link('install/setup.done', $language, true));
		}

		if (in_array($route, ['install/setup.database', 'install/setup.shop']) && !$this->unlocked()) {
			$this->response->redirect($this->url->link('install/setup.unlock', $language, true));
		}
	}

	/**
	 * Unlocked
	 *
	 * @return bool
	 */
	private function unlocked(): bool {
		if (!\Setup::folder()) {
			return false;
		}

		return hash_equals(\Setup::pass(\Setup::code()), (string)($this->request->cookie['fc_setup'] ?? ''));
	}
}
