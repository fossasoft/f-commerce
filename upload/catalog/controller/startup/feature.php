<?php
namespace Fcommerce\Catalog\Controller\Startup;
/**
 * Class Feature
 *
 * Pages of features that are switched off in System > Features are not found
 *
 * @package Fcommerce\Catalog\Controller\Startup
 */
class Feature extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$route = (string)($this->request->get['route'] ?? '');

		$this->paid($route);

		// The Markdown version of a page goes with the page
		if ($this->feature->blocks($route) || ($route == 'seo/markdown' && $this->feature->blocks((string)($this->request->get['of'] ?? '')))) {
			$this->request->get['route'] = $this->config->get('action_error');
		}

		// The button that places the order: the words that EU law asks for, or the usual ones
		if (!$this->feature->on('order_button')) {
			$this->language->set('button_confirm', $this->language->get('button_order'));
		}
	}

	/**
	 * Files that a customer has paid for, and subscriptions that run, stay in the account of this customer. Somebody who comes
	 * from the email signs in first.
	 *
	 * @param string $route
	 *
	 * @return void
	 */
	private function paid(string $route): void {
		foreach (['download', 'subscription'] as $code) {
			$page = 'account/' . $code;

			if ($this->feature->on($code)) {
				continue;
			}

			if (!$this->customer->isLogged()) {
				if (explode('.', $route)[0] == $page) {
					$this->feature->open($page);
				}

				continue;
			}

			$this->load->model($page);

			if ($code == 'download' ? $this->model_account_download->getTotalDownloads() : $this->model_account_subscription->getTotalSubscriptions()) {
				$this->feature->open($page);
			}
		}
	}
}
