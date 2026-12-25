<?php
namespace Fcommerce\Catalog\Controller\Cron;
/**
 * Class Builder
 *
 * Publishes the pages of the Page Builder whose date has come. A visitor who opens such a page does the same, so this only
 * looks after pages that nobody opened, such as campaign pages that the sitemap should have.
 *
 * @package Fcommerce\Catalog\Controller\Cron
 */
class Builder extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param int    $cron_id
	 * @param string $code
	 * @param string $cycle
	 * @param string $date_added
	 * @param string $date_modified
	 *
	 * @return void
	 */
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		$this->load->model('design/builder');

		$this->model_design_builder->publishDue();
	}
}
