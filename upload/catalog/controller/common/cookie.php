<?php
namespace Fcommerce\Catalog\Controller\Common;

use Fcommerce\System\Library\Storefront;

/**
 * Class Cookie
 *
 * The cookie notice. The answer can be changed later with the same buttons, from "Cookie settings" in the footer: EU law
 * asks that a no is as easy as a yes, at any time.
 *
 * Can be called from $this->load->controller('common/cookie');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Cookie extends \Fcommerce\System\Engine\Controller {
	/**
	 * Cookies that statistics and advertising leave behind. After a no they are removed.
	 */
	private const TRACKING = [
		'statistics' => '/^(_ga|_gid|_gat|_clck|_clsk|_hj)/',
		'marketing'  => '/^(_gcl|_gac|_dc_gtm|_fbp|_fbc|_ttp|_tt_|ttclid|ttcsid|_uet|_pin_|tracking$)/'
	];

	/**
	 * Index
	 *
	 * @return string the notice for a visitor who has not answered
	 */
	public function index(): string {
		// Analytics may have written its cookies again while the page was closing
		if (isset($this->session->data['cookie_forget'])) {
			unset($this->session->data['cookie_forget']);

			$this->forget($this->answer());
		}

		return isset($this->request->cookie['policy']) ? '' : $this->notice();
	}

	/**
	 * The notice again, to change the answer
	 *
	 * @return void
	 */
	public function settings(): void {
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($this->notice());
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$json = [];

		$before = $this->answer();

		// Accept all and Only necessary say "agree". Somebody who chooses says each kind.
		$choice = $this->feature->on('cookie_choice') && !isset($this->request->get['agree']);

		$answer = [];

		foreach (Storefront::COOKIES as $kind) {
			$answer[$kind] = !empty($this->request->get[$choice ? $kind : 'agree']);
		}

		// Only the shop's own page can give or change an answer, not a link somewhere else
		$own = ($this->request->server['HTTP_SEC_FETCH_SITE'] ?? '') !== 'cross-site';

		if ($this->config->get('config_cookie_id') && $own && ($before === null || !empty($this->request->server['HTTP_X_REQUESTED_WITH']))) {
			$this->load->language('common/cookie');

			$option = [
				'expires'  => time() + 60 * 60 * 24 * 365,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => 'Lax'
			];

			$yes = array_keys(array_filter($answer));
			$all = count($yes) == count($answer);

			// "policy" is a yes to all, as it always was. "policy_choice" is a yes to one kind.
			setcookie('policy', $all ? '1' : '0', $option);
			setcookie('policy_choice', $all || !$yes ? '' : $yes[0], $all || !$yes ? ['expires' => 1] + $option : $option);

			if (!$all) {
				$this->forget($answer);

				if (!$answer['marketing']) {
					unset($this->session->data['tracking'], $this->session->data['tracking_counted']);
				}

				if ($before && array_filter($before)) {
					$this->session->data['cookie_forget'] = true;
				}
			}

			$this->record($answer, $option);

			$json['success'] = $this->language->get('text_success');
			$json['agree'] = $all;
			$json['kinds'] = $answer;

			// Code that already runs stops, and code that was left out comes back, only with a new page
			$json['reload'] = $before !== null && $before !== $answer;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The notice, with the answer so far
	 *
	 * @return string
	 */
	private function notice(): string {
		if (!$this->config->get('config_cookie_id')) {
			return '';
		}

		// Information
		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_cookie_id'));

		if (!$information_info) {
			return '';
		}

		$this->load->language('common/cookie');

		$data['text_cookie'] = sprintf($this->language->get('text_cookie'), $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . $information_info['information_id']));

		$data['agree'] = $this->url->link('common/cookie.confirm', 'language=' . $this->config->get('config_language') . '&agree=1');
		$data['disagree'] = $this->url->link('common/cookie.confirm', 'language=' . $this->config->get('config_language') . '&agree=0');

		$data['answer'] = '';

		$answer = $this->answer();

		if ($answer !== null) {
			$yes = array_keys(array_filter($answer));

			$data['answer'] = $this->language->get(count($yes) == count($answer) ? 'text_agreed' : ($yes ? 'text_only_' . $yes[0] : 'text_disagreed'));
		}

		// Yes to one kind and no to the other
		$data['kinds'] = [];

		if ($this->feature->on('cookie_choice')) {
			foreach (Storefront::COOKIES as $kind) {
				$data['kinds'][] = ['code' => $kind, 'name' => $this->language->get('entry_' . $kind), 'help' => $this->language->get('help_' . $kind), 'on' => (bool)($answer[$kind] ?? false)];
			}
		}

		$data['choose'] = $this->url->link('common/cookie.confirm', 'language=' . $this->config->get('config_language'), true);

		// To find the saved answer again in Customers > Cookie answers
		$reference = (string)($this->request->cookie['policy_id'] ?? '');

		$data['reference'] = $answer !== null && $this->feature->on('cookie_record') && preg_match('/^[a-f0-9]{16}$/D', $reference) ? sprintf($this->language->get('text_reference'), $reference) : '';

		return $this->load->view('common/cookie', $data);
	}

	/**
	 * What the visitor said until now
	 *
	 * @return ?array<string, bool> by kind, null when there is no answer
	 */
	private function answer(): ?array {
		if (!isset($this->request->cookie['policy'])) {
			return null;
		}

		$answer = [];

		foreach (Storefront::COOKIES as $kind) {
			$answer[$kind] = (bool)$this->request->cookie['policy'] || ($this->request->cookie['policy_choice'] ?? '') === $kind;
		}

		return $answer;
	}

	/**
	 * Write the answer down, as proof that somebody agreed: when, to what and to which text. Nothing says who it was. Only a
	 * browser that said yes to something keeps the number of its answer.
	 *
	 * @param array<string, bool>  $answer
	 * @param array<string, mixed> $option of the cookie
	 *
	 * @return void
	 */
	private function record(array $answer, array $option): void {
		$old = (string)($this->request->cookie['policy_id'] ?? '');

		if (!$this->feature->on('cookie_record') || !array_filter($answer)) {
			if ($old !== '') {
				setcookie('policy_id', '', ['expires' => 1] + $option);
			}
		}

		// A robot could fill the table
		if (!$this->feature->on('cookie_record') || !fc_rate_limit($this->cache, 'cookie.' . fc_get_ip(), 20, 3600)) {
			return;
		}

		$reference = '';

		if (array_filter($answer)) {
			$reference = preg_match('/^[a-f0-9]{16}$/D', $old) ? $old : bin2hex(random_bytes(8));

			setcookie('policy_id', $reference, $option);
		}

		$this->load->model('account/cookie');

		$this->model_account_cookie->addConsent($reference, $answer, $this->language->get('text_settings'), $this->text());
	}

	/**
	 * The words that the visitor answers to, with what there was to choose from
	 *
	 * @return string
	 */
	private function text(): string {
		$text = '<p>' . sprintf($this->language->get('text_cookie'), $this->config->get('config_url') . 'index.php?route=information/information&amp;information_id=' . (int)$this->config->get('config_cookie_id')) . '</p>';

		if ($this->feature->on('cookie_choice')) {
			$text .= '<ul>';

			foreach (['necessary', ...Storefront::COOKIES] as $kind) {
				$text .= '<li><strong>' . $this->language->get('entry_' . $kind) . '</strong> ' . $this->language->get('help_' . $kind) . '</li>';
			}

			$text .= '</ul>';
		}

		return $text . '<p>' . $this->language->get('button_disagree') . ' / ' . $this->language->get('button_agree') . '</p>';
	}

	/**
	 * Remove what a no leaves in the browser. Such cookies belong to the shop's address or to the domain above it.
	 *
	 * @param ?array<string, bool> $answer
	 *
	 * @return void
	 */
	private function forget(?array $answer): void {
		$patterns = array_intersect_key(self::TRACKING, array_filter($answer ?? [], static fn (bool $yes): bool => !$yes));

		if (!$patterns) {
			return;
		}

		$host = explode('.', (string)preg_replace('/:\d+$/', '', (string)($this->request->server['HTTP_HOST'] ?? '')));
		$domains = [''];

		while (count($host) > 1) {
			$domains[] = implode('.', $host);

			array_shift($host);
		}

		foreach (array_keys($this->request->cookie) as $name) {
			if (!array_filter($patterns, static fn (string $pattern): bool => (bool)preg_match($pattern, (string)$name))) {
				continue;
			}

			foreach ($domains as $domain) {
				foreach (array_unique(['/', (string)$this->config->get('session_path')]) as $path) {
					setcookie((string)$name, '', ['expires' => 1, 'path' => $path] + ($domain !== '' ? ['domain' => $domain] : []));
				}
			}
		}
	}
}
