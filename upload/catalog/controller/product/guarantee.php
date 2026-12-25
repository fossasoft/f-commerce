<?php
namespace Fcommerce\Catalog\Controller\Product;
/**
 * Class Guarantee
 *
 * The two signs of the EU about guarantees (regulation 2025/1960, from 27 September 2026): the notice about the legal guarantee,
 * and the label GARAN for a guarantee of the maker of more than two years. Their look is laid down, so they are pictures. Only
 * the years, the brand and the model of the label are filled in.
 *
 * @package Fcommerce\Catalog\Controller\Product
 */
class Guarantee extends \Fcommerce\System\Engine\Controller {
	private const FOLDER = 'catalog/view/image/guarantee/';

	/**
	 * Notice
	 *
	 * Can be loaded using $this->load->controller('product/guarantee.notice');
	 *
	 * @param bool $small a small one that opens the notice, for a product page
	 *
	 * @return string empty when the shop does not show it
	 */
	public function notice(bool $small = false): string {
		if (!$this->config->get('config_guarantee_notice')) {
			return '';
		}

		$data = $this->load->texts('product/guarantee');

		$data['notice'] = $this->picture();
		$data['small'] = $small;

		return $this->load->view('product/guarantee_notice', $data);
	}

	/**
	 * Label
	 *
	 * Can be loaded using $this->load->controller('product/guarantee.label', $guarantee);
	 *
	 * @param array<string, mixed> $guarantee years, brand and model
	 * @param string               $name      the product, where several are on the page
	 *
	 * @return string
	 */
	public function label(array $guarantee, string $name = ''): string {
		if (!$guarantee || (int)$guarantee['years'] <= 2) {
			return '';
		}

		$data = $this->load->texts('product/guarantee');

		$data['years'] = (int)$guarantee['years'];
		$data['brand'] = $guarantee['brand'];
		$data['model'] = $guarantee['model'];
		$data['name'] = $name;
		$data['brand_size'] = $this->fit((string)$guarantee['brand']);
		$data['model_size'] = $this->fit((string)$guarantee['model']);
		$data['alt'] = sprintf($data['text_label_alt'], $data['years'], $guarantee['brand'], $guarantee['model']);
		$data['label'] = self::FOLDER . 'garan.webp';
		$data['label_small'] = self::FOLDER . 'garan-small.webp';

		return $this->load->view('product/guarantee_label', $data);
	}

	/**
	 * The notice in the language of the page. English is here. Another language has it in its language pack, next to the flag:
	 * catalog/language/<code>/guarantee.webp
	 *
	 * @return string
	 */
	private function picture(): string {
		$this->load->model('localisation/language');

		$language = $this->model_localisation_language->getLanguages()[$this->config->get('config_language')] ?? [];

		if ($language) {
			$file = 'language/' . $language['code'] . '/guarantee.webp';

			if ($language['extension'] && is_file(DIR_EXTENSION . $language['extension'] . '/catalog/' . $file)) {
				return 'extension/' . $language['extension'] . '/catalog/' . $file;
			}

			if (!$language['extension'] && is_file(DIR_APPLICATION . $file)) {
				return 'catalog/' . $file;
			}
		}

		return self::FOLDER . 'notice-en.webp';
	}

	/**
	 * The size of the letters for half the width of the label. The official size is 49.5.
	 *
	 * @param string $text
	 *
	 * @return float
	 */
	private function fit(string $text): float {
		$length = fc_strlen(html_entity_decode($text, ENT_QUOTES, 'UTF-8'));

		return round(min(49.5, 690 / max(1, $length * 0.62)), 1);
	}
}
