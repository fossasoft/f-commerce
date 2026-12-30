<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Currency
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Currency extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$code = '';

		// Currency
		$this->load->model('localisation/currency');

		$currencies = $this->model_localisation_currency->getCurrencies();

		if (isset($this->session->data['currency'])) {
			$code = $this->session->data['currency'];
		}

		if (isset($this->request->cookie['currency']) && !array_key_exists($code, $currencies)) {
			$code = $this->request->cookie['currency'];
		}

		if (!array_key_exists($code, $currencies)) {
			$code = $this->config->get('config_currency');
		}

		if (!isset($this->session->data['currency']) || $this->session->data['currency'] != $code) {
			$this->session->data['currency'] = $code;
		}

		// Set a new currency cookie if the code does not match the current one. Not when the admin works with the shop from the
		// inside (createStoreInstance()): that is no visitor, and the cookie would be the one of who is logged in there.
		if ($this->request instanceof \Fcommerce\System\Library\Request && (!isset($this->request->cookie['currency']) || $this->request->cookie['currency'] != $code)) {
			$option = [
				'expires'  => time() + 60 * 60 * 24 * 30,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => 'Lax'
			];

			setcookie('currency', $code, $option);
		}

		$this->registry->set('currency', new \Fcommerce\System\Library\Cart\Currency($this->registry));
	}
}
