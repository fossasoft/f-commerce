<?php
namespace Fcommerce\Catalog\Controller\Common;

use Fcommerce\System\Library\Markdown;
use Fcommerce\System\Library\Seo as Library;
use Fcommerce\System\Library\UnitPrice;

/**
 * Class Seo
 *
 * Everything in the page's head for search engines, social networks and assistants. It works out what the page is from
 * its address, so themes and extensions get it without doing anything. A page can add to it or change it through the
 * document library: setRobots(), setImage() and addSchema().
 *
 * Can be called from $this->load->controller('common/seo');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Seo extends \Fcommerce\System\Engine\Controller {
	/**
	 * Pages of the shop itself that search engines should skip. Pages of extensions are left alone.
	 */
	private const NOINDEX = '~^(account|checkout|product/(search|compare)|common/(maintenance)|error|information/gdpr|tool|api|mail)(/|$|\.)~';

	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$route = (string)($this->request->get['route'] ?? $this->config->get('action_default'));
		$known = in_array($route, Library::INDEX) && !str_starts_with($this->document->getRobots(), 'noindex');

		if ($known) {
			$this->texts($route);
		}

		$page = $known ? $this->page($route) : [];
		// Pages without an id, such as Specials, go by their route
		$key = $page['key'] ?? 'route';
		$value = (string)($page['value'] ?? $route);
		$override = $known ? $this->override($key, $value) : [];
		$texts = $known ? $this->extra($route, $value) : [];

		// The one address of this page
		$canonical = '';

		foreach ($this->document->getLinks() as $link) {
			if ($link['rel'] == 'canonical') {
				$canonical = $link['href'];
			}
		}

		$args = $page['args'] ?? '';

		if ($known && !$canonical) {
			$canonical = $this->url->link($route, 'language=' . $this->config->get('config_language') . $args);
		} else {
			$data['canonical_set'] = (bool)$canonical;
		}

		$data['canonical_set'] ??= false;
		$data['canonical'] = $canonical;

		// Robots
		$robots = $this->document->getRobots();

		if (!$robots) {
			$filtered = false;

			if ($this->config->get('seo_noindex_filter')) {
				foreach (Library::FILTERS as $name) {
					$filtered = $filtered || !empty($this->request->get[$name]);
				}
			}

			if (!empty($override['noindex']) || preg_match(self::NOINDEX, $route) || ($known && $filtered) || ($route == 'product/category' && $this->isEmpty($value))) {
				$robots = 'noindex, follow';
			} else {
				$robots = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
			}
		}

		$data['robots'] = $robots;

		$index = !str_starts_with($robots, 'noindex');

		// The same page in the shop's other languages
		$data['alternates'] = $known && $index ? $this->alternates($route, $args . (!empty($this->request->get['page']) && (int)$this->request->get['page'] > 1 ? '&page=' . (int)$this->request->get['page'] : '')) : [];

		// The same page as plain text, for AI assistants. It has the whole list, so the pages after the first one have none
		$data['markdown'] = $known && $index && (int)($this->request->get['page'] ?? 1) < 2 && $this->config->get('seo_markdown') ? Markdown::link($this->link($route, $args), (string)$this->config->get('config_url')) : '';

		// A page without a description of its own gets the start of its text
		if ($known && !$this->document->getDescription() && !empty($page['description'])) {
			$this->document->setDescription(htmlspecialchars(Library::plain($page['description'], 160), ENT_QUOTES, 'UTF-8'));
		}

		// Open Graph and Twitter
		$title = Library::plain($this->document->getTitle());
		$description = Library::plain($this->document->getDescription() ?: ($page['description'] ?? ''), 300);

		$data['name'] = Library::plain((string)$this->config->get('config_name'));
		$data['title'] = Library::plain($texts['share_title'] ?? '') ?: $title ?: $data['name'];
		$data['description'] = Library::plain($texts['share_description'] ?? '') ?: $description;
		$data['type'] = $page['og'] ?? 'website';
		$data['url'] = $canonical;
		$data['image'] = $this->image($override['image'] ?? '') ?: $this->document->getImage() ?: $this->image($page['image'] ?? '') ?: $this->image((string)$this->config->get('seo_image')) ?: $this->image((string)$this->config->get('config_logo'));
		$data['image_alt'] = Library::plain($texts['image_alt'] ?? '') ?: ($page['name'] ?? $data['title']);
		$data['locale'] = $this->locale((string)$this->config->get('config_language'));
		$data['locales'] = [];

		foreach ($data['alternates'] as $alternate) {
			if ($alternate['code'] != 'x-default' && $alternate['locale'] != $data['locale']) {
				$data['locales'][] = $alternate['locale'];
			}
		}

		$data['properties'] = $page['properties'] ?? [];
		$data['twitter'] = (string)$this->config->get('seo_twitter');

		if ($data['twitter'] && $data['twitter'][0] != '@') {
			$data['twitter'] = '@' . $data['twitter'];
		}

		// Who owns this site
		$data['verifications'] = [];

		foreach (['google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'yandex' => 'yandex-verification', 'pinterest' => 'p:domain_verify', 'facebook' => 'facebook-domain-verification'] as $code => $name) {
			$value = (string)$this->config->get('seo_' . $code);

			// Whole tags pasted from the search engine work too
			if (preg_match('/content=(?:&quot;|"|\')?([^"\'&>\s]+)/i', $value, $match)) {
				$value = $match[1];
			}

			if ($value) {
				$data['verifications'][] = ['name' => $name, 'content' => $value];
			}
		}

		// Structured data
		$data['schema'] = '';

		if ($this->config->get('seo_schema')) {
			$graph = [];

			if ($known) {
				$graph[] = $this->organization();
				$graph[] = $this->website();

				foreach ($page['schema'] ?? [] as $schema) {
					$graph[] = $schema;
				}
			}

			foreach ($this->document->getSchemas() as $schema) {
				$graph[] = $schema;
			}

			if ($graph) {
				$data['schema'] = Library::json(['@context' => 'https://schema.org', '@graph' => $graph]);
			}
		}

		return $this->load->view('common/seo', $data);
	}

	/**
	 * Is Empty
	 *
	 * Whether the page is a category without products that the shop keeps out of search engines
	 *
	 * @param string $path
	 *
	 * @return bool
	 */
	private function isEmpty(string $path): bool {
		if (!$this->config->get('seo_noindex_empty')) {
			return false;
		}

		$parts = explode('_', $path);

		$this->load->model('design/sitemap');

		return !$this->model_design_sitemap->hasProducts((int)end($parts));
	}

	/**
	 * Titles and descriptions of pages that have no form of their own for them: brands, Specials, Contact and the like
	 *
	 * @param string $route
	 *
	 * @return void
	 */
	private function texts(string $route): void {
		if (in_array($route, ['product/product', 'product/category', 'information/information', 'cms/blog.info']) || ($route == 'cms/blog' && !empty($this->request->get['topic_id']))) {
			return;
		}

		$texts = $this->extra($route, (string)(int)($this->request->get['manufacturer_id'] ?? 0));

		if ($texts['meta_title'] !== '') {
			$this->document->setTitle($texts['meta_title']);
		}

		if ($texts['meta_description'] !== '') {
			$this->document->setDescription($texts['meta_description']);
		}
	}

	/**
	 * What the shop wrote for this page in Marketing > SEO > Pages
	 *
	 * @param string $route
	 * @param string $value the page's id, or a category's path
	 *
	 * @return array<string, string>
	 */
	private function extra(string $route, string $value): array {
		$types = ['product/product' => 'product', 'product/category' => 'category', 'product/manufacturer.info' => 'manufacturer', 'information/information' => 'information', 'cms/blog.info' => 'article'];

		$type = $types[$route] ?? ($route == 'cms/blog' && !empty($this->request->get['topic_id']) ? 'topic' : 'route');

		$this->load->model('design/seo_text');

		return $this->model_design_seo_text->getTexts($type, $type == 'route' ? $route : (string)(int)substr((string)strrchr('_' . $value, '_'), 1));
	}

	/**
	 * What this page is
	 *
	 * @param string $route
	 *
	 * @return array<string, mixed>
	 */
	private function page(string $route): array {
		switch ($route) {
			case 'product/product':
				return $this->product();
			case 'product/category':
				return $this->category();
			case 'product/manufacturer.info':
				return $this->manufacturer();
			case 'information/information':
				return $this->information();
			case 'cms/blog.info':
				return $this->article();
			case 'cms/blog':
				return $this->blog();
			case 'information/contact':
				return ['schema' => [$this->webpage('ContactPage', $route), $this->breadcrumb([[$this->document->getTitle(), $this->link($route)]])]];
			case 'common/home':
				$this->load->model('design/builder');

				// Questions and answers of a home page made in the Page Builder
				return ['schema' => array_merge([$this->webpage('WebPage', $route, '', ['about' => ['@id' => $this->id('organization')]])], $this->questions($this->model_design_builder->getText('home'), $this->link($route)))];
			default:
				return ['schema' => [$this->webpage('CollectionPage', $route), $this->breadcrumb([[$this->document->getTitle(), $this->link($route)]])]];
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function product(): array {
		$product_id = (int)($this->request->get['product_id'] ?? 0);

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			return [];
		}

		$args = '&product_id=' . $product_id;
		$url = $this->link('product/product', $args);
		$name = Library::plain($product_info['name']);

		// The questions and answers of its page in the Page Builder count too
		$this->load->model('design/builder');

		$text = $this->config->get('seo_schema_faq') ? $this->model_design_builder->getProductText($product_info) : '';

		$description = Library::plain($product_info['meta_description'] ?: $product_info['description'], 5000);
		$image = $this->picture($product_info['image']);

		$images = $image ? [$this->image($product_info['image'])] : [];

		foreach ($this->model_catalog_product->getImages($product_id) as $result) {
			if ($this->picture($result['image'])) {
				$images[] = $this->image($result['image']);
			}
		}

		$schema = [
			'@type'       => 'Product',
			'@id'         => $url . '#product',
			'name'        => $name,
			'url'         => $url,
			'description' => Library::plain($product_info['description'], 5000) ?: $description
		];

		if ($images) {
			$schema['image'] = array_slice(array_values(array_unique($images)), 0, 10);
		}

		$schema += $this->codes($product_info);

		$this->load->model('catalog/manufacturer');

		$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer((int)$product_info['manufacturer_id']);

		if ($manufacturer_info) {
			$schema['brand'] = ['@type' => 'Brand', 'name' => Library::plain($manufacturer_info['name'])];
		}

		$properties = [];

		foreach ($this->model_catalog_product->getAttributes($product_id) as $attribute_group) {
			foreach ($attribute_group['attribute'] as $attribute) {
				$properties[] = ['@type' => 'PropertyValue', 'name' => Library::plain($attribute['name']), 'value' => Library::plain($attribute['text'])];
			}
		}

		if ($properties) {
			$schema['additionalProperty'] = $properties;
		}

		if ((float)$product_info['weight'] > 0) {
			$schema['weight'] = ['@type' => 'QuantitativeValue', 'value' => (float)$product_info['weight'], 'unitText' => trim($this->weight->getUnit((int)$product_info['weight_class_id']))];
		}

		$og = [];
		$offer = $this->offer($product_info, $url);

		if ($offer) {
			$schema['offers'] = $offer;

			$og = [
				'product:price:amount'   => $offer['price'],
				'product:price:currency' => $offer['priceCurrency'],
				'product:availability'   => ['https://schema.org/InStock' => 'in stock', 'https://schema.org/BackOrder' => 'available for order'][$offer['availability']] ?? 'out of stock',
				'product:condition'      => 'new'
			];

			if ($manufacturer_info) {
				$og['product:brand'] = Library::plain($manufacturer_info['name']);
			}

			if (!empty($schema['sku'])) {
				$og['product:retailer_item_id'] = $schema['sku'];
			}
		}

		// Reviews
		if ($this->config->get('config_review_status') && (int)$product_info['reviews'] && (float)$product_info['rating']) {
			$schema['aggregateRating'] = [
				'@type'       => 'AggregateRating',
				'ratingValue' => round((float)$product_info['rating'], 1),
				'reviewCount' => (int)$product_info['reviews'],
				'bestRating'  => 5,
				'worstRating' => 1
			];

			$this->load->model('catalog/review');

			foreach ($this->model_catalog_review->getReviewsByProductId($product_id, 0, 5) as $result) {
				$schema['review'][] = [
					'@type'         => 'Review',
					'author'        => ['@type' => 'Person', 'name' => Library::plain($result['author'])],
					'datePublished' => date('Y-m-d', strtotime($result['date_added'])),
					'reviewBody'    => Library::plain($result['text'], 1000),
					'reviewRating'  => ['@type' => 'Rating', 'ratingValue' => (int)$result['rating'], 'bestRating' => 5, 'worstRating' => 1]
				];
			}
		}

		$schemas = [$this->variants($product_info, $schema)];

		// Where it is in the shop
		$trail = [];

		foreach ($this->model_catalog_product->getMainCategories($product_id) as $category) {
			$trail[] = [$category['name'], $this->link('product/category', '&path=' . $category['path'])];
		}

		if ($trail) {
			$schemas[0]['category'] = implode(' > ', array_map(static fn (array $item): string => Library::plain($item[0]), $trail));
		}

		$trail[] = [$name, $url];

		$schemas[] = $this->breadcrumb($trail);

		return [
			'key'         => 'product_id',
			'value'       => $product_id,
			'args'        => $args,
			'name'        => $name,
			'description' => $description,
			'image'       => $image,
			'og'          => 'product',
			'properties'  => $og,
			'schema'      => array_merge($schemas, $this->questions($text, $url))
		];
	}

	/**
	 * A product with variants as one group, so search engines show its colours and sizes together
	 *
	 * @param array<string, mixed> $product_info
	 * @param array<string, mixed> $schema
	 *
	 * @return array<string, mixed>
	 */
	private function variants(array $product_info, array $schema): array {
		$master_id = (int)($product_info['master_id'] ?: $product_info['product_id']);

		$variants = $this->model_catalog_product->getVariants($master_id);

		if (!$variants) {
			return $schema;
		}

		$group = array_diff_key($schema, array_flip(['offers', 'sku', 'mpn', 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14']));

		$group['@type'] = 'ProductGroup';
		$group['productGroupID'] = (string)$master_id;
		$group['hasVariant'] = [];

		foreach (array_slice($variants, 0, 50) as $variant_id) {
			$variant_info = $this->model_catalog_product->getProduct((int)$variant_id);

			if (!$variant_info) {
				continue;
			}

			$url = $this->link('product/product', '&product_id=' . $variant_id);

			$variant = [
				'@type'       => 'Product',
				'@id'         => $url . '#product-' . $variant_id,
				'name'        => Library::plain($variant_info['name']),
				'url'         => $url,
				'description' => Library::plain($variant_info['description'], 500) ?: $schema['description']
			] + $this->codes($variant_info);

			if ($this->picture($variant_info['image'])) {
				$variant['image'] = $this->image($variant_info['image']);
			}

			$offer = $this->offer($variant_info, $url);

			if ($offer) {
				$variant['offers'] = $offer;
			}

			$group['hasVariant'][] = $variant;
		}

		return $group;
	}

	/**
	 * SKU, MPN and barcode
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return array<string, string>
	 */
	private function codes(array $product_info): array {
		$codes = ['sku' => Library::plain((string)$product_info['model'])];

		foreach ($this->model_catalog_product->getCodes((int)$product_info['product_id']) as $result) {
			$code = strtolower($result['code']);
			$value = Library::plain($result['value']);

			if (in_array($code, ['sku', 'mpn'])) {
				$codes[$code] = $value;
			} elseif (in_array($code, ['ean', 'upc', 'jan', 'isbn', 'gtin']) && preg_match('/^\d{8}$|^\d{12,14}$/', preg_replace('/[\s-]/', '', $value))) {
				$value = preg_replace('/[\s-]/', '', $value);
				$codes['gtin' . strlen($value)] = $value;
			}
		}

		return array_filter($codes, 'strlen');
	}

	/**
	 * The price, as the page shows it
	 *
	 * @param array<string, mixed> $product_info
	 * @param string               $url
	 *
	 * @return array<string, mixed>
	 */
	private function offer(array $product_info, string $url): array {
		if ($this->config->get('config_customer_price') && !$this->customer->isLogged()) {
			return [];
		}

		$currency = (string)($this->session->data['currency'] ?? $this->config->get('config_currency'));
		$amount = fn (float $price): string => number_format((float)$this->currency->convert((float)$this->tax->calculate($price, (int)$product_info['tax_class_id'], (bool)$this->config->get('config_tax')), (string)$this->config->get('config_currency'), $currency), max(2, (int)$this->currency->getDecimalPlace($currency)), '.', '');

		$special = (float)$product_info['special'];

		if (!empty($product_info['recall_id'])) {
			$availability = 'OutOfStock';
		} elseif ((int)$product_info['quantity'] > 0) {
			$availability = 'InStock';
		} elseif ($this->cart->isStockCheckout((int)$product_info['stock_status_id'])) {
			$availability = 'BackOrder';
		} else {
			$availability = 'OutOfStock';
		}

		$offer = [
			'@type'         => 'Offer',
			'url'           => $url,
			'price'         => $amount($special ?: (float)$product_info['price']),
			'priceCurrency' => $currency,
			'availability'  => 'https://schema.org/' . $availability,
			'itemCondition' => 'https://schema.org/NewCondition',
			'seller'        => ['@id' => $this->id('organization')]
		];

		$specification = [];

		// What is in the package, and the unit its price is compared in
		$base = UnitPrice::base((float)$product_info['contents'], $product_info['contents_unit']);

		if (isset(UnitPrice::CODES[$base['unit']]) && $this->feature->on('unit_price')) {
			$specification[] = [
				'@type'             => 'UnitPriceSpecification',
				'price'             => $offer['price'],
				'priceCurrency'     => $currency,
				'referenceQuantity' => [
					'@type'          => 'QuantitativeValue',
					'value'          => round($base['amount'], 6),
					'unitCode'       => UnitPrice::CODES[$base['unit']],
					'valueReference' => ['@type' => 'QuantitativeValue', 'value' => 1, 'unitCode' => UnitPrice::CODES[$base['unit']]]
				]
			];
		}

		if ($special) {
			// The price before the offer
			$specification[] = [
				'@type'         => 'UnitPriceSpecification',
				'priceType'     => 'https://schema.org/StrikethroughPrice',
				'price'         => $amount((float)$product_info['price']),
				'priceCurrency' => $currency
			];

			$date_end = $this->model_catalog_product->getSpecialDateEnd((int)$product_info['product_id']);

			if ($date_end) {
				$offer['priceValidUntil'] = $date_end;
			}
		}

		if ($specification) {
			$offer['priceSpecification'] = count($specification) > 1 ? $specification : $specification[0];
		}

		$countries = $this->countries();

		if ($this->config->get('seo_shipping_status') && $countries && $product_info['shipping']) {
			$free = (string)$this->config->get('seo_shipping_free');
			$rate = $free !== '' && (float)$offer['price'] >= (float)$free ? 0.0 : (float)$this->config->get('seo_shipping_rate');

			$offer['shippingDetails'] = [
				'@type'               => 'OfferShippingDetails',
				'shippingRate'        => ['@type' => 'MonetaryAmount', 'value' => number_format($rate, 2, '.', ''), 'currency' => (string)$this->config->get('config_currency')],
				'shippingDestination' => array_map(static fn (string $country): array => ['@type' => 'DefinedRegion', 'addressCountry' => $country], $countries),
				'deliveryTime'        => [
					'@type'        => 'ShippingDeliveryTime',
					'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => (int)$this->config->get('seo_handling_min'), 'maxValue' => (int)$this->config->get('seo_handling_max'), 'unitCode' => 'DAY'],
					'transitTime'  => ['@type' => 'QuantitativeValue', 'minValue' => (int)$this->config->get('seo_transit_min'), 'maxValue' => (int)$this->config->get('seo_transit_max'), 'unitCode' => 'DAY']
				]
			];
		}

		$returns = $this->returns();

		if ($returns) {
			$offer['hasMerchantReturnPolicy'] = $returns;
		}

		return $offer;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function returns(): array {
		$countries = $this->countries();

		if (!$this->config->get('seo_return_status') || !$countries) {
			return [];
		}

		$days = (int)$this->config->get('seo_return_days');

		if (!$days) {
			return ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => $countries, 'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'];
		}

		return [
			'@type'                => 'MerchantReturnPolicy',
			'applicableCountry'    => $countries,
			'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
			'merchantReturnDays'   => $days,
			'returnMethod'         => 'https://schema.org/' . $this->config->get('seo_return_method'),
			'returnFees'           => 'https://schema.org/' . $this->config->get('seo_return_fees')
		];
	}

	/**
	 * @return array<int, string>
	 */
	private function countries(): array {
		preg_match_all('/\b[A-Z]{2}\b/', strtoupper((string)$this->config->get('seo_shipping_countries')) ?: strtoupper((string)$this->config->get('seo_country')), $match);

		return array_values(array_unique($match[0]));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function category(): array {
		$parts = array_map('intval', explode('_', (string)($this->request->get['path'] ?? '')));

		$this->load->model('catalog/category');

		$trail = [];
		$path = [];
		$category_info = [];

		foreach ($parts as $category_id) {
			$category_info = $this->model_catalog_category->getCategory($category_id);

			if (!$category_info) {
				return [];
			}

			$path[] = $category_id;
			$trail[] = [$category_info['name'], $this->link('product/category', '&path=' . implode('_', $path))];
		}

		$args = '&path=' . implode('_', $path);

		return $this->collection([
			'key'         => 'path',
			'value'       => implode('_', $path),
			'args'        => $args,
			'name'        => Library::plain($category_info['name']),
			'description' => $category_info['meta_description'] ?: $category_info['description'],
			'image'       => $this->picture((string)$category_info['image'])
		], 'product/category', $trail, ['filter_category_id' => end($parts), 'filter_sub_category' => false], (string)$category_info['description']);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function manufacturer(): array {
		$manufacturer_id = (int)($this->request->get['manufacturer_id'] ?? 0);

		$this->load->model('catalog/manufacturer');

		$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($manufacturer_id);

		if (!$manufacturer_info) {
			return [];
		}

		$args = '&manufacturer_id=' . $manufacturer_id;

		return $this->collection([
			'key'         => 'manufacturer_id',
			'value'       => $manufacturer_id,
			'args'        => $args,
			'name'        => Library::plain($manufacturer_info['name']),
			'description' => $manufacturer_info['meta_description'] ?? '',
			'image'       => $this->picture((string)$manufacturer_info['image'])
		], 'product/manufacturer.info', [[$manufacturer_info['name'], $this->link('product/manufacturer.info', $args)]], ['filter_manufacturer_id' => $manufacturer_id], (string)($manufacturer_info['description'] ?? ''));
	}

	/**
	 * A list of products
	 *
	 * @param array<string, mixed>              $page
	 * @param string                            $route
	 * @param array<int, array<int, string>>    $trail
	 * @param array<string, mixed>              $filter
	 * @param string                            $text
	 *
	 * @return array<string, mixed>
	 */
	private function collection(array $page, string $route, array $trail, array $filter, string $text): array {
		$this->load->model('catalog/product');

		$limit = (int)($this->request->get['limit'] ?? 0) ?: (int)$this->config->get('config_pagination');
		$limit = max(1, min(100, $limit));
		$start = (max(1, (int)($this->request->get['page'] ?? 1)) - 1) * $limit;

		$items = [];

		foreach ($this->model_catalog_product->getProducts($filter + ['sort' => (string)($this->request->get['sort'] ?? 'p.sort_order'), 'order' => (string)($this->request->get['order'] ?? 'ASC'), 'start' => $start, 'limit' => $limit]) as $result) {
			$items[] = [
				'@type'    => 'ListItem',
				'position' => $start + count($items) + 1,
				'url'      => $this->link('product/product', '&product_id=' . $result['product_id']),
				'name'     => Library::plain($result['name'])
			];
		}

		$extra = $items ? ['mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items]] : [];

		$page['schema'] = array_merge([
			$this->webpage('CollectionPage', $route, (string)$page['args'], $extra),
			$this->breadcrumb($trail)
		], $this->questions($text, $this->link($route, (string)$page['args'])));

		return $page;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function information(): array {
		$information_id = (int)($this->request->get['information_id'] ?? 0);

		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation($information_id);

		if (!$information_info) {
			return [];
		}

		$args = '&information_id=' . $information_id;
		$url = $this->link('information/information', $args);

		// The words of the page as it is shown, also when it was made in the Page Builder
		$this->load->model('design/builder');

		$information_info['description'] = $this->model_design_builder->getText('information', $information_id, $information_info['description']);

		return [
			'key'         => 'information_id',
			'value'       => $information_id,
			'args'        => $args,
			'name'        => Library::plain($information_info['title']),
			'description' => $information_info['meta_description'] ?: $information_info['description'],
			'schema'      => array_merge([$this->webpage('WebPage', 'information/information', $args), $this->breadcrumb([[$information_info['title'], $url]])], $this->questions($information_info['description'], $url))
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function article(): array {
		$article_id = (int)($this->request->get['article_id'] ?? 0);

		$this->load->model('cms/article');

		$article_info = $this->model_cms_article->getArticle($article_id);

		if (!$article_info) {
			return [];
		}

		$args = '&article_id=' . $article_id;
		$url = $this->link('cms/blog.info', $args);
		$name = Library::plain($article_info['name']);
		$image = $this->picture((string)$article_info['image']);
		$text = Library::plain($article_info['description']);

		$published = date('c', strtotime($article_info['date_added']));
		$modified = date('c', strtotime($article_info['date_modified']) ?: strtotime($article_info['date_added']));
		$author = Library::plain((string)$article_info['author']);

		$schema = [
			'@type'            => 'BlogPosting',
			'@id'              => $url . '#article',
			'headline'         => mb_substr($name, 0, 110, 'UTF-8'),
			'description'      => Library::plain($article_info['meta_description'] ?: $article_info['description'], 300),
			'url'              => $url,
			'mainEntityOfPage' => $url,
			'datePublished'    => $published,
			'dateModified'     => $modified,
			'inLanguage'       => (string)$this->config->get('config_language'),
			'wordCount'        => count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []),
			'author'           => $author ? ['@type' => 'Person', 'name' => $author, 'url' => $this->link('cms/blog', '&author=' . rawurlencode($author))] : ['@id' => $this->id('organization')],
			'publisher'        => ['@id' => $this->id('organization')]
		];

		if ($image) {
			$schema['image'] = $this->image($image);
		}

		if ($article_info['tag']) {
			$schema['keywords'] = Library::plain(trim($article_info['tag'], ','));
		}

		return [
			'key'         => 'article_id',
			'value'       => $article_id,
			'args'        => $args,
			'name'        => $name,
			'description' => $schema['description'],
			'image'       => $image,
			'og'          => 'article',
			'properties'  => ['article:published_time' => $published, 'article:modified_time' => $modified] + ($author ? ['article:author' => $author] : []),
			'schema'      => array_merge([$schema, $this->breadcrumb([[$this->language('cms/blog', 'text_blog'), $this->link('cms/blog')], [$name, $url]])], $this->questions($article_info['description'], $url))
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function blog(): array {
		$topic_id = (int)($this->request->get['topic_id'] ?? 0);
		$args = $topic_id ? '&topic_id=' . $topic_id : '';
		$trail = [[$this->language('cms/blog', 'text_blog'), $this->link('cms/blog')]];

		$page = ['args' => $args];

		if ($topic_id) {
			$this->load->model('cms/topic');

			$topic_info = $this->model_cms_topic->getTopic($topic_id);

			if (!$topic_info) {
				return [];
			}

			$trail[] = [$topic_info['name'], $this->link('cms/blog', $args)];

			$page += ['key' => 'topic_id', 'value' => $topic_id, 'name' => Library::plain($topic_info['name']), 'description' => $topic_info['meta_description'] ?: $topic_info['description'], 'image' => $this->picture((string)$topic_info['image'])];
		}

		$page['schema'] = [$this->webpage('Blog', 'cms/blog', $args, ['publisher' => ['@id' => $this->id('organization')]]), $this->breadcrumb($trail)];

		return $page;
	}

	/**
	 * @param string $route language file
	 * @param string $key
	 *
	 * @return string
	 */
	private function language(string $route, string $key): string {
		$this->load->language($route, 'seo');

		return (string)$this->language->get('seo_' . $key);
	}

	/**
	 * The shop itself
	 *
	 * @return array<string, mixed>
	 */
	private function organization(): array {
		$type = (string)$this->config->get('seo_type') ?: 'OnlineStore';

		$schema = [
			'@type' => $type,
			'@id'   => $this->id('organization'),
			'name'  => Library::plain((string)$this->config->get('config_name')),
			'url'   => (string)$this->config->get('config_url')
		];

		$logo = $this->image((string)$this->config->get('config_logo'));

		if ($logo) {
			$schema['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
			$schema['image'] = $this->image((string)$this->config->get('seo_image')) ?: $logo;
		}

		$fields = [
			'legalName' => Library::plain((string)$this->config->get('seo_legal_name')),
			'vatID'     => Library::plain((string)$this->config->get('seo_vat_id')),
			'email'     => Library::plain((string)$this->config->get('config_email')),
			'telephone' => Library::plain((string)$this->config->get('config_telephone'))
		];

		$address = array_filter([
			'streetAddress'   => Library::plain((string)$this->config->get('seo_street')),
			'addressLocality' => Library::plain((string)$this->config->get('seo_city')),
			'addressRegion'   => Library::plain((string)$this->config->get('seo_region')),
			'postalCode'      => Library::plain((string)$this->config->get('seo_postcode')),
			'addressCountry'  => strtoupper(Library::plain((string)$this->config->get('seo_country')))
		], 'strlen');

		$schema += array_filter($fields, 'strlen');

		if ($address) {
			$schema['address'] = ['@type' => 'PostalAddress'] + $address;
		}

		if (!empty($fields['telephone']) || !empty($fields['email'])) {
			$schema['contactPoint'] = array_filter(['@type' => 'ContactPoint', 'contactType' => 'customer service', 'telephone' => $fields['telephone'], 'email' => $fields['email']], 'strlen');
		}

		$profiles = array_values(array_filter(Library::lines($this->config->get('seo_profiles')), static fn (string $line): bool => (bool)preg_match('~^https?://~', $line)));

		if ($profiles) {
			$schema['sameAs'] = $profiles;
		}

		// A shop with a door has a place and opening hours
		if (!in_array($type, ['OnlineStore', 'Organization'])) {
			if ((string)$this->config->get('seo_latitude') !== '' && (string)$this->config->get('seo_longitude') !== '') {
				$schema['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$this->config->get('seo_latitude'), 'longitude' => (float)$this->config->get('seo_longitude')];
			}

			if ($this->config->get('seo_hours')) {
				$schema['openingHours'] = Library::lines($this->config->get('seo_hours'));
			}

			if ($this->config->get('seo_price_range')) {
				$schema['priceRange'] = Library::plain((string)$this->config->get('seo_price_range'));
			}
		}

		$returns = $this->returns();

		if ($returns) {
			$schema['hasMerchantReturnPolicy'] = $returns;
		}

		return $schema;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function website(): array {
		$search = $this->link('product/search', '&search=');

		return [
			'@type'           => 'WebSite',
			'@id'             => $this->id('website'),
			'url'             => (string)$this->config->get('config_url'),
			'name'            => Library::plain((string)$this->config->get('config_name')),
			'inLanguage'      => (string)$this->config->get('config_language'),
			'publisher'       => ['@id' => $this->id('organization')],
			'potentialAction' => [
				'@type'       => 'SearchAction',
				'target'      => ['@type' => 'EntryPoint', 'urlTemplate' => $search . '{search_term_string}'],
				'query-input' => 'required name=search_term_string'
			]
		];
	}

	/**
	 * @param string               $type
	 * @param string               $route
	 * @param string               $args
	 * @param array<string, mixed> $extra
	 *
	 * @return array<string, mixed>
	 */
	private function webpage(string $type, string $route, string $args = '', array $extra = []): array {
		$url = $this->link($route, $args);

		$schema = [
			'@type'      => $type,
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => Library::plain($this->document->getTitle()),
			'inLanguage' => (string)$this->config->get('config_language'),
			'isPartOf'   => ['@id' => $this->id('website')]
		];

		$description = Library::plain($this->document->getDescription(), 300);

		if ($description) {
			$schema['description'] = $description;
		}

		return $schema + $extra;
	}

	/**
	 * @param array<int, array<int, string>> $trail name and address of each page after the home page
	 *
	 * @return array<string, mixed>
	 */
	private function breadcrumb(array $trail): array {
		array_unshift($trail, [$this->config->get('config_name'), $this->link('common/home')]);

		$items = [];

		foreach ($trail as $key => [$name, $url]) {
			$items[] = ['@type' => 'ListItem', 'position' => $key + 1, 'name' => Library::plain((string)$name), 'item' => $url];
		}

		return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
	}

	/**
	 * Questions and answers written in the page's text
	 *
	 * @param string $html
	 * @param string $url
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function questions(string $html, string $url): array {
		if (!$this->config->get('seo_schema_faq')) {
			return [];
		}

		$questions = Library::questions($html);

		if (!$questions) {
			return [];
		}

		return [[
			'@type'      => 'FAQPage',
			'@id'        => $url . '#faq',
			'mainEntity' => array_map(static fn (array $item): array => ['@type' => 'Question', 'name' => $item['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']]], $questions)
		]];
	}

	/**
	 * This page in every language of the shop
	 *
	 * @param string $route
	 * @param string $args
	 *
	 * @return array<int, array<string, string>>
	 */
	private function alternates(string $route, string $args): array {
		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		if (count($languages) < 2) {
			return [];
		}

		$language_id = $this->config->get('config_language_id');
		$alternates = [];

		foreach ($languages as $language) {
			// The address uses the words of that language
			$this->config->set('config_language_id', $language['language_id']);

			$alternate = ['code' => $this->hreflang($language['code'], array_column($languages, 'code')), 'locale' => $this->locale($language['code']), 'href' => $this->link($route, $args, $language['code'])];

			$alternates[] = $alternate;

			if ($language['code'] == $this->config->get('config_language_catalog')) {
				$default = ['code' => 'x-default'] + $alternate;
			}
		}

		$this->config->set('config_language_id', $language_id);

		if (isset($default)) {
			$alternates[] = $default;
		}

		return $alternates;
	}

	/**
	 * "el" for the shop's only Greek, "en-GB" when there is more than one English
	 *
	 * @param string             $code
	 * @param array<int, string> $codes
	 *
	 * @return string
	 */
	private function hreflang(string $code, array $codes): string {
		$short = strtolower(explode('-', $code)[0]);

		$same = array_filter($codes, static fn (string $other): bool => strtolower(explode('-', $other)[0]) == $short);

		return count($same) > 1 ? str_replace('_', '-', $this->locale($code)) : $short;
	}

	/**
	 * @param string $code
	 *
	 * @return string such as el_GR
	 */
	private function locale(string $code): string {
		$parts = explode('-', $code);

		return strtolower($parts[0]) . '_' . strtoupper($parts[1] ?? $parts[0]);
	}

	/**
	 * @param string $key
	 * @param string $value
	 *
	 * @return array<string, mixed>
	 */
	private function override(string $key, string $value): array {
		$query = $this->db->query("SELECT `noindex`, `image` FROM `" . DB_PREFIX . "seo_page` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' LIMIT 1");

		return $query->row;
	}

	/**
	 * @param string $route
	 * @param string $args
	 * @param string $language
	 *
	 * @return string address without HTML escaping
	 */
	private function link(string $route, string $args = '', string $language = ''): string {
		return $this->url->link($route, 'language=' . ($language ?: $this->config->get('config_language')) . $args, true);
	}

	/**
	 * @param string $name
	 *
	 * @return string
	 */
	private function id(string $name): string {
		return $this->config->get('config_url') . '#' . $name;
	}

	/**
	 * @param ?string $image
	 *
	 * @return string the image, if the shop has it
	 */
	private function picture(?string $image): string {
		return $image && is_file(DIR_IMAGE . html_entity_decode($image, ENT_QUOTES, 'UTF-8')) ? $image : '';
	}

	/**
	 * @param string $image path in the image folder
	 *
	 * @return string its full address, in the original size
	 */
	private function image(string $image): string {
		$image = $this->picture($image);

		if (!$image) {
			return '';
		}

		return $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', html_entity_decode($image, ENT_QUOTES, 'UTF-8'))));
	}
}
