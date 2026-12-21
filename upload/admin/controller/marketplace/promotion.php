<?php
namespace Fcommerce\Admin\Controller\Marketplace;
/**
 * Class Promotion
 *
 * Can be loaded using $this->load->controller('marketplace/promotion');
 *
 * @package Fcommerce\Admin\Controller\Marketplace
 */
class Promotion extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		// f-commerce does not load content from other servers into the admin
		return '';
	}
}
