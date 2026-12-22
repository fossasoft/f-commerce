<?php
namespace Fcommerce\Catalog\Model\Design;

use Fcommerce\System\Library\Seo as Library;

/**
 * Class Seo Text
 *
 * The texts of Marketing > SEO > Pages that a page has next to its title and description
 *
 * Can be called using $this->load->model('design/seo_text');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class SeoText extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<string, array<string, string>>
	 */
	private array $data = [];

	/**
	 * Get Texts
	 *
	 * @param string $type product, category, manufacturer, information, article, topic, or route for a page without an id
	 * @param string $id   the page's id, or its route
	 *
	 * @return array{meta_title: string, meta_description: string, heading: string, image_alt: string, share_title: string, share_description: string, ai_text: string} empty where the shop wrote nothing
	 *
	 * @example
	 *
	 * $this->load->model('design/seo_text');
	 *
	 * $data['heading_title'] = $this->model_design_seo_text->getTexts('product', $product_id)['heading'] ?: $product_info['name'];
	 */
	public function getTexts(string $type, string $id): array {
		$language_id = (int)$this->config->get('config_language_id');
		$index = $type . ':' . $id . ':' . $language_id;

		if (!isset($this->data[$index])) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_page_description` WHERE `key` = '" . $this->db->escape(Library::PAGES[$type]['key'] ?? 'route') . "' AND `value` = '" . $this->db->escape($id) . "' AND `language_id` = '" . $language_id . "'");

			$this->data[$index] = [];

			foreach (['meta_title' => 0, 'meta_description' => 0] + Library::TEXTS as $name => $length) {
				$this->data[$index][$name] = (string)($query->row[$name] ?? '');
			}
		}

		return $this->data[$index];
	}
}
