<?php
namespace Fcommerce\Admin\Controller\Extension\AcsCourier\Event;
/**
 * Class Acs Courier
 *
 * @package Fcommerce\Admin\Controller\Extension\AcsCourier\Event
 */
class AcsCourier extends \Fcommerce\System\Engine\Controller {
	/**
	 * Adds the ACS Courier tab to the order page
	 *
	 * Trigger: admin/view/sale/order_info/before
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function order(string &$route, array &$data): void {
		if (empty($data['order_id']) || !$this->config->get('other_acs_courier_status') || !$this->user->hasPermission('access', 'extension/acs_courier/other/acs_courier')) {
			return;
		}

		$content = $this->load->controller('extension/acs_courier/other/acs_courier.order', (int)$data['order_id']);

		if (is_string($content) && $content !== '') {
			$data['tabs'][] = [
				'code'    => 'acs-courier',
				'title'   => 'ACS Courier',
				'content' => $content
			];
		}
	}
}
