<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Event
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Event extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		// Add events from the DB
		$this->load->model('setting/event');

		$results = $this->model_setting_event->getEvents();

		foreach ($results as $result) {
			$part = explode('/', $result['trigger']);

			if ($part[0] == 'catalog') {
				array_shift($part);

				$this->event->register(implode('/', $part), new \Fcommerce\System\Engine\Action($result['action']), $result['sort_order']);
			}

			if ($part[0] == 'system') {
				$this->event->register($result['trigger'], new \Fcommerce\System\Engine\Action($result['action']), $result['sort_order']);
			}
		}
	}
}
