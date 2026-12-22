<?php
namespace Fcommerce\Catalog\Model\Design;
/**
 * Class Translation
 *
 * Can be called using $this->load->model('design/translation');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class Translation extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<int, array<int, array<string, array<int, array<string, mixed>>>>> per store, language and route
	 */
	private array $translations = [];

	/**
	 * Get Translations
	 *
	 * Get the record of the translation records in the database.
	 *
	 * @param string $route
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @example
	 *
	 * $this->load->model('design/translation');
	 *
	 * $results = $this->model_design_translation->getTranslations($route);
	 */
	public function getTranslations(string $route): array {
		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');

		// Read once: every language file of a page asks for its own
		if (!isset($this->translations[$store_id][$language_id])) {
			$this->translations[$store_id][$language_id] = [];

			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "translation` WHERE `store_id` = '" . $store_id . "' AND `language_id` = '" . $language_id . "'")->rows as $row) {
				$this->translations[$store_id][$language_id][$row['route']][] = $row;
			}
		}

		return $this->translations[$store_id][$language_id][$route] ?? [];
	}
}
