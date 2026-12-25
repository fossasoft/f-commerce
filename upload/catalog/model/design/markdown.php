<?php
namespace Fcommerce\Catalog\Model\Design;

use Fcommerce\System\Library\Markdown as Library;

/**
 * Class Markdown
 *
 * What llms.txt and the Markdown version of a page both say about the shop and its products
 *
 * Can be called using $this->load->model('design/markdown');
 *
 * @package Fcommerce\Catalog\Model\Design
 */
class Markdown extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Facts
	 *
	 * What assistants get asked about: contact, delivery and returns
	 *
	 * @param bool $contact
	 *
	 * @return array<string, string> name and value
	 */
	public function getFacts(bool $contact = true): array {
		$this->load->language('seo/llms', 'llms');

		$currency = (string)$this->config->get('config_currency');
		$facts = [];

		if ($contact) {
			$facts = [
				'website'   => (string)$this->config->get('config_url'),
				'email'     => (string)$this->config->get('config_email'),
				'telephone' => (string)$this->config->get('config_telephone'),
				'address'   => implode(', ', array_filter([(string)$this->config->get('seo_street'), (string)$this->config->get('seo_postcode'), (string)$this->config->get('seo_city'), (string)$this->config->get('seo_country')])),
				'currency'  => $currency
			];
		}

		if ($this->config->get('seo_shipping_status')) {
			$rate = number_format((float)$this->config->get('seo_shipping_rate'), 2, '.', '') . ' ' . $currency;

			if ((string)$this->config->get('seo_shipping_free') !== '') {
				$rate .= ', ' . sprintf($this->language->get('llms_text_free_over'), number_format((float)$this->config->get('seo_shipping_free'), 2, '.', '') . ' ' . $currency);
			}

			$facts['shipping'] = $rate . ', ' . sprintf($this->language->get('llms_text_days'), (int)$this->config->get('seo_handling_min') + (int)$this->config->get('seo_transit_min'), (int)$this->config->get('seo_handling_max') + (int)$this->config->get('seo_transit_max'));
		}

		if ($this->config->get('seo_return_status')) {
			$facts['returns'] = (int)$this->config->get('seo_return_days') ? sprintf($this->language->get('llms_text_return_days'), (int)$this->config->get('seo_return_days')) : (string)$this->language->get('llms_text_no_returns');
		}

		$data = [];

		foreach ($facts as $key => $value) {
			$data[(string)$this->language->get('llms_text_' . $key)] = $value;
		}

		return $data;
	}

	/**
	 * Get List
	 *
	 * @param array<string, string> $facts
	 *
	 * @return string a line for each one that is not empty
	 */
	public function getList(array $facts): string {
		$text = '';

		foreach ($facts as $name => $value) {
			$value = Library::line((string)$value);

			if ($value !== '') {
				$text .= '- ' . Library::line((string)$name) . ': ' . $value . "\n";
			}
		}

		return $text;
	}

	/**
	 * Get Price
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return string in the shop's own currency, or nothing when only customers see prices
	 */
	public function getPrice(array $product_info): string {
		if ($this->config->get('config_customer_price')) {
			return '';
		}

		$this->load->language('seo/llms', 'llms');

		$price = fn (float $amount): string => number_format((float)$this->tax->calculate($amount, (int)$product_info['tax_class_id'], (bool)$this->config->get('config_tax')), 2, '.', '') . ' ' . $this->config->get('config_currency');

		return (float)$product_info['special'] ? sprintf($this->language->get('llms_text_special'), $price((float)$product_info['special']), $price((float)$product_info['price'])) : $price((float)$product_info['price']);
	}

	/**
	 * Get Unit Price
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return string the price of one kilogram, litre or piece, in the shop's own currency
	 */
	public function getUnitPrice(array $product_info): string {
		$base = \Fcommerce\System\Library\UnitPrice::base((float)$product_info['contents'], $product_info['contents_unit']);

		if (!$base['unit'] || $this->config->get('config_customer_price') || !$this->feature->on('unit_price')) {
			return '';
		}

		$price = round((float)$this->tax->calculate((float)$product_info['special'] ?: (float)$product_info['price'], (int)$product_info['tax_class_id'], (bool)$this->config->get('config_tax')), 2) / $base['amount'];

		return sprintf($this->load->texts('product/unit')['text_per_' . $base['unit']], number_format($price, \Fcommerce\System\Library\UnitPrice::places($price, 2), '.', '') . ' ' . $this->config->get('config_currency'));
	}

	/**
	 * Get Safety
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return array<string, string> maker, responsible person and warnings as text
	 */
	public function getSafety(array $product_info): array {
		if (!$this->feature->on('safety')) {
			return ['maker' => '', 'responsible' => '', 'warnings' => ''];
		}

		$this->load->model('catalog/safety');

		$safety = $this->model_catalog_safety->getSafety($product_info);

		$contact = static fn (array $contact): string => implode(', ', array_filter(array_map('trim', [$contact['name'] ?? '', preg_replace('/\s*\R\s*/', ', ', $contact['address'] ?? ''), $contact['country'] ?? '', $contact['email'] ?? '', $contact['url'] ?? '']), 'strlen'));

		$texts = $this->load->texts('product/safety');

		$warnings = array_map(static fn (string $code): string => $texts['text_warning_' . $code] ?? '', $safety['warnings']);
		$warnings[] = $safety['warning'];

		return [
			'maker'       => $contact($safety['maker']),
			'responsible' => $contact($safety['responsible']),
			'warnings'    => trim(implode(' ', $warnings))
		];
	}

	/**
	 * Get Stock
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return string "in stock", what the product's stock status says when it takes orders without stock, or "out of stock"
	 */
	public function getStock(array $product_info): string {
		$this->load->language('seo/llms', 'llms');

		if ((int)$product_info['quantity'] > 0) {
			return (string)$this->language->get('llms_text_in_stock');
		}

		if ($this->cart->isStockCheckout((int)$product_info['stock_status_id'])) {
			$this->load->model('localisation/stock_status');

			$status = $this->model_localisation_stock_status->getStockStatus((int)$product_info['stock_status_id']);

			if ($status && (int)$product_info['stock_status_id'] != (int)$this->config->get('config_stock_status_id')) {
				return Library::line($status['name']);
			}
		}

		return (string)$this->language->get('llms_text_out_of_stock');
	}

	/**
	 * Get Item
	 *
	 * @param string $name
	 * @param string $link
	 * @param string $description
	 *
	 * @return string a line with a link
	 */
	public function getItem(string $name, string $link, string $description = ''): string {
		$description = Library::line($description, 200);

		return '- [' . Library::line($name) . '](' . $link . ')' . ($description !== '' ? ': ' . $description : '') . "\n";
	}

	/**
	 * Get Product Item
	 *
	 * @param array<string, mixed> $product_info
	 * @param string               $link
	 *
	 * @return string
	 */
	public function getProductItem(array $product_info, string $link): string {
		$description = Library::line((string)$product_info['meta_description'], 200);

		return '- [' . Library::line($product_info['name']) . '](' . $link . '): ' . implode(', ', array_filter([$this->getPrice($product_info), $this->getUnitPrice($product_info), $this->getStock($product_info)])) . '.' . ($description !== '' ? ' ' . $description : '') . "\n";
	}
}
