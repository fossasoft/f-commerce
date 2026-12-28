<?php
namespace Fcommerce\Admin\Model\Catalog;
/**
 * Class Import
 *
 * Example rows for a file with products. The work itself is in \Fcommerce\System\Library\ProductImport.
 *
 * @package Fcommerce\Admin\Model\Catalog
 */
class Import extends \Fcommerce\System\Engine\Model {
	/**
	 * A simple product, and one with two variants. The words are texts of the language, so that each language has its own example.
	 *
	 * @return array<int, array<string, mixed>> field, or field:arg => value
	 */
	public function getExample(): array {
		$this->load->language('catalog/import');

		$text = fn (string $key): string => (string)$this->language->get('example_' . $key);

		$date = strtotime('first day of next month');

		$common = [
			'subtract'     => 1,
			'minimum'      => 1,
			'status'       => 1,
			'shipping'     => 1,
			'stores'       => '0',
			'weight_class' => 'kg',
			'length_class' => 'cm'
		];

		return [
			[
				'model'           => 'MUG-1',
				'code:SKU'        => 'MUG-1',
				'code:EAN'        => '4006381333931',
				'name'            => $text('mug'),
				'description'     => '<p>' . $text('mug_text') . '</p>',
				'tag'             => $text('mug_words'),
				'meta_title'      => $text('mug'),
				'price'           => 9.5,
				'sale_price'      => 7.9,
				'sale_start'      => date('Y-m-d', $date),
				'sale_end'        => date('Y-m-d', strtotime('+2 weeks', $date)),
				'discounts'       => '10: 8.50; 50: -20%',
				'quantity'        => 40,
				'brand'           => $text('brand'),
				'categories'      => $text('kitchen') . ' > ' . $text('mugs'),
				'image'           => 'https://www.example.com/mug-front.jpg',
				'images'          => "https://www.example.com/mug-side.jpg\nhttps://www.example.com/mug-box.jpg",
				'attributes'      => $text('details') . ' > ' . $text('material') . ': ' . $text('clay') . ' | ' . $text('details') . ' > ' . $text('colour') . ': ' . $text('blue'),
				'weight'          => 0.35,
				'length'          => 12,
				'width'           => 9,
				'height'          => 10
			] + $common,
			[
				'model'       => 'SHIRT',
				'code:SKU'    => 'SHIRT',
				'name'        => $text('shirt'),
				'description' => '<p>' . $text('shirt_text') . '</p>',
				'price'       => 15,
				'quantity'    => 20, // The total of its variants: the checkout looks at both
				'brand'       => $text('brand'),
				'categories'  => $text('clothes') . ' > ' . $text('shirts') . '; ' . $text('new'),
				'options'     => $text('size') . '*: S; M',
				'weight'      => 0.2
			] + $common,
			['model' => 'SHIRT-S', 'code:SKU' => 'SHIRT-S', 'main' => 'SHIRT', 'variant' => $text('size') . ': S', 'quantity' => 12],
			['model' => 'SHIRT-M', 'code:SKU' => 'SHIRT-M', 'main' => 'SHIRT', 'variant' => $text('size') . ': M', 'quantity' => 8, 'price' => 16]
		];
	}
}
