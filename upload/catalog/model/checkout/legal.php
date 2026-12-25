<?php
namespace Fcommerce\Catalog\Model\Checkout;

use Fcommerce\System\Library\Builder\Html;
use Fcommerce\System\Library\Legal as Library;

/**
 * Class Legal
 *
 * What goes with an order as it is today: the terms, the returns page, the withdrawal form and what the customer agreed to
 *
 * Can be called using $this->load->model('checkout/legal');
 *
 * @package Fcommerce\Catalog\Model\Checkout
 */
class Legal extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Texts
	 *
	 * @param bool $business an order of a company, which cannot withdraw
	 *
	 * @return array<string, array<string, string>> title and text by kind, for the order model
	 */
	public function getTexts(bool $business = false): array {
		$texts = [];

		if ($this->feature->on('order_terms')) {
			$pages = array_unique(array_filter([
				'terms'   => (int)$this->config->get('config_checkout_id'),
				'returns' => (int)$this->config->get('config_return_id')
			]));

			foreach ($pages as $code => $information_id) {
				$text = $this->getPage($information_id);

				if ($text) {
					$texts[$code] = $text;
				}
			}

			if (!$business && $this->feature->on('withdrawal')) {
				$words = $this->load->texts('account/withdrawal_form');

				$texts['withdrawal'] = [
					'title' => $words['text_form_title'],
					'text'  => (new Library($this->registry))->withdrawalForm((int)$this->config->get('config_store_id'), (int)$this->config->get('config_language_id'), $words)
				];
			}
		}

		if (!$business && $this->hasConsent()) {
			$texts['download'] = ['title' => $this->load->texts('checkout/legal')['text_download_title'], 'text' => '<p>' . $this->getConsentText() . '</p>'];
		}

		return $texts;
	}

	/**
	 * Get Page
	 *
	 * An information page as text with headings, lists and links: what an email can show and what stays the same for years
	 *
	 * @param int $information_id
	 *
	 * @return array<string, string> title and text, empty when there is no such page
	 */
	public function getPage(int $information_id): array {
		$this->load->model('catalog/information');
		$this->load->model('design/builder');

		$information_info = $this->model_catalog_information->getInformation($information_id);

		if (!$information_info) {
			return [];
		}

		// The words of the page as it is shown, also when it was made in the Page Builder
		$html = html_entity_decode($this->model_design_builder->getText('information', $information_id, (string)$information_info['description']), ENT_QUOTES, 'UTF-8');

		// Cells of a table must not grow together
		$html = Html::clean((string)preg_replace('~</t[dh]>~i', ' ', $html));

		// A link has to work from an email too
		$html = (string)preg_replace('~ href="(?!https?:|mailto:|tel:|#)/?~i', ' href="' . $this->config->get('config_url'), $html);

		return trim(strip_tags($html)) === '' ? [] : ['title' => $information_info['title'], 'text' => $html];
	}

	/**
	 * Needs Consent
	 *
	 * A download can start before the withdrawal period ends only when the consumer asks for it
	 *
	 * @param bool $business an order of a company
	 *
	 * @return bool
	 */
	public function needsConsent(bool $business = false): bool {
		return !$business && $this->feature->on('download_consent') && $this->getDownloads();
	}

	/**
	 * Has Consent
	 *
	 * @return bool whether the customer agreed, for the downloads that are in the cart now
	 */
	public function hasConsent(): bool {
		$code = $this->getConsentCode();

		return $code !== '' && $this->feature->on('download_consent') && ($this->session->data['download_consent'] ?? null) === $code;
	}

	/**
	 * Set Consent
	 *
	 * @param bool $consent
	 *
	 * @return void
	 */
	public function setConsent(bool $consent): void {
		if ($consent) {
			$this->session->data['download_consent'] = $this->getConsentCode();
		} else {
			// The order that was prepared says yes. It cannot be placed any more, not from another tab either.
			unset($this->session->data['download_consent'], $this->session->data['order_id']);
		}
	}

	/**
	 * Get Consent Code
	 *
	 * Who agreed to what: another customer, another download or another text needs a new answer
	 *
	 * @return string empty when there is nothing to agree to
	 */
	private function getConsentCode(): string {
		$downloads = $this->getDownloads();

		return $downloads ? md5(json_encode([(int)$this->config->get('config_store_id'), (int)$this->customer->getId(), $downloads, $this->getConsentText()])) : '';
	}

	/**
	 * Get Consent Text
	 *
	 * @return string safe HTML
	 */
	public function getConsentText(): string {
		$text = (new Library($this->registry))->text('legal_download_text', (int)$this->config->get('config_store_id'), (int)$this->config->get('config_language_id'));

		return $text !== '' ? nl2br($text, false) : $this->load->texts('checkout/legal')['text_download_consent'];
	}

	/**
	 * @return array<int, int> products in the cart that have a download
	 */
	private function getDownloads(): array {
		$product_ids = [];

		foreach ($this->cart->getProducts() as $product) {
			if ($product['download']) {
				$product_ids[(int)$product['product_id']] = (int)$product['product_id'];
			}
		}

		sort($product_ids);

		return $product_ids;
	}
}
