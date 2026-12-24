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

		// PHP method names ignore case, so compare in lower case
		$route = strtolower((string)($this->request->get['route'] ?? 'install/setup'));
		$language = 'language=' . $this->config->get('language_code');

		if (in_array($route, ['install/setup.unlock', 'install/setup.done'])) {
			return;
		}

		// A finished shop keeps the installer closed. The last screen only links to the shop and the admin.
		if (\Setup::configured() && !\Setup::pending()) {
			// Whoever made the shop can still set up its email, and nothing else
			$mail = \Setup::mailing() && self::unlocked($this->request);

			if ($mail && $route == 'install/setup.email') {
				return;
			}

			$this->response->redirect($this->url->link($mail ? 'install/setup.email' : 'install/setup.done', $language, true));
		}

		// Only the welcome and check screens are open. Every other screen needs the code from the server file.
		if (!in_array($route, ['install/setup', 'install/setup.index', 'install/setup.check'], true) && !self::unlocked($this->request)) {
			$this->response->redirect($this->url->link('install/setup.unlock', $language, true));
		}
	}

	/**
	 * Unlocked: the visitor entered the code from the server file
	 *
	 * @param object $request
	 *
	 * @return bool
	 */
	public static function unlocked(object $request): bool {
		if (!\Setup::folder()) {
			return false;
		}

		$cookie = $request->cookie['fc_setup'] ?? '';

		return is_string($cookie) && hash_equals(\Setup::pass(\Setup::code()), $cookie);
	}
}
