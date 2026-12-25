<?php
namespace Fcommerce\Catalog\Model\Catalog;
/**
 * Class Safety
 *
 * Can be called using $this->load->model('catalog/safety');
 *
 * @package Fcommerce\Catalog\Model\Catalog
 */
class Safety extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Safety
	 *
	 * Maker, responsible person, warnings, documents and guarantee of a product. Any product of the shop has them, also from an
	 * extension that asks for a product by itself.
	 *
	 * @param array<string, mixed> $product_info from the product model
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('catalog/safety');
	 *
	 * $safety = $this->model_catalog_safety->getSafety($product_info);
	 */
	public function getSafety(array $product_info): array {
		return (new \Fcommerce\System\Library\ProductSafety($this->registry))->show((int)$product_info['master_id'] ?: (int)$product_info['product_id'], (int)$this->config->get('config_language_id'));
	}

	/**
	 * Get Document
	 *
	 * A document of a product that is for sale in this store
	 *
	 * @param int $product_document_id primary key of the product document record
	 *
	 * @return array<string, mixed>
	 */
	public function getDocument(int $product_document_id): array {
		return $this->db->query("SELECT `pd`.* FROM `" . DB_PREFIX . "product_document` `pd` WHERE `pd`.`product_document_id` = '" . (int)$product_document_id . "' AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p`.`product_id`) WHERE (`p`.`product_id` = `pd`.`product_id` OR `p`.`master_id` = `pd`.`product_id`) AND `p`.`status` = '1' AND `p`.`date_available` <= NOW() AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "')")->row;
	}
}
