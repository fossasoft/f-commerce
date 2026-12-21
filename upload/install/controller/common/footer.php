<?php
namespace Fcommerce\Install\Controller\Common;
/**
 * Class Footer
 *
 * @package Fcommerce\Install\Controller\Common
 */
class Footer extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/footer');

		$data['text_footer'] = $this->language->get('text_footer');

		return $this->load->view('common/footer', $data);
	}
}
