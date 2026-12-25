<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Marketing
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Marketing extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$consent = \Fcommerce\System\Library\Storefront::consent($this->config, $this->request, 'marketing');

		// A no to cookies is a no to this too
		if ($consent === false) {
			unset($this->session->data['tracking'], $this->session->data['tracking_counted']);

			return;
		}

		$tracking = '';

		if (isset($this->request->get['tracking'])) {
			$tracking = (string)$this->request->get['tracking'];
		}

		if (isset($this->request->cookie['tracking'])) {
			$tracking = (string)$this->request->cookie['tracking'];
		}

		// The cookie waits for a yes to cookies. Until then the visit remembers the code.
		if (!$tracking && $consent) {
			$tracking = (string)($this->session->data['tracking'] ?? '');
		}

		// Tracking Code
		if ($tracking) {
			// A visit counts once, not on every page, and only after a yes: the report has the address of the visitor
			$counted = !$consent || ($this->session->data['tracking_counted'] ?? '') === $tracking;

			if ($consent) {
				$this->session->data['tracking_counted'] = $tracking;
			}

			$this->load->model('marketing/marketing');

			$marketing_info = $this->model_marketing_marketing->getMarketingByCode($tracking);

			if ($marketing_info && !$counted) {
				$this->model_marketing_marketing->addReport($marketing_info['marketing_id'], fc_get_ip());
			}

			// Affiliate
			if ($this->config->get('config_affiliate_status')) {
				$this->load->model('account/affiliate');

				$affiliate_info = $this->model_account_affiliate->getAffiliateByTracking($tracking);

				if ($affiliate_info && $affiliate_info['status']) {
					if (!$counted) {
						$this->model_account_affiliate->addReport($affiliate_info['customer_id'], fc_get_ip());
					}
				}

				if ($marketing_info || ($affiliate_info && $affiliate_info['status'])) {
					$this->session->data['tracking'] = $tracking;

					if ($consent && !isset($this->request->cookie['tracking'])) {
						$option = [
							'expires'  => $this->config->get('config_affiliate_expire') ? time() + (int)$this->config->get('config_affiliate_expire') : 0,
							'path'     => $this->config->get('session_path'),
							'secure'   => $this->request->server['HTTPS'],
							'httponly' => true,
							'samesite' => 'Lax'
						];

						setcookie('tracking', $tracking, $option);
					}
				}
			}
		}
	}
}
