<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Cron
 *
 * Scheduled tasks (cron/...) run from cron.php on the command line. Over the web they need the cron key
 * shown in Extensions > Cron Jobs: index.php?route=cron/cron&key=...
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Cron extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$route = (string)($this->request->get['route'] ?? '');

		if (!str_starts_with($route, 'cron/') || defined('FC_CRON')) {
			return;
		}

		$key = (string)$this->config->get('config_cron_key');
		$given = $this->request->get['key'] ?? '';

		// Only cron/cron may be called, and only with the key. Each task runs from there on its schedule.
		if ($route == 'cron/cron' && strlen($key) >= 32 && is_string($given) && hash_equals($key, $given)) {
			define('FC_CRON', true);

			return;
		}

		// Show "page not found", after the other startup steps have run (the page needs the session)
		$this->request->get['route'] = 'error/not_found';
	}
}
