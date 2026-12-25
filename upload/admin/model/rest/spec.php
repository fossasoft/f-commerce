<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Spec
 *
 * Every REST endpoint, in one place. The API routes requests with it, and it
 * becomes the OpenAPI document at /v1/openapi.json and the admin explorer.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Spec extends \Fcommerce\System\Engine\Model {
	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function endpoints(): array {
		$page = [
			'page'  => ['integer', 'Page number, from 1'],
			'limit' => ['integer', 'Items per page, 1 to 100 (default 20)']
		];

		$crud = function (string $path, string $scope, string $model, string $one, string $many, array $filters, string $schema): array {
			return [
				['GET', '/' . $path, $scope, 'read', $model, 'list', 'List ' . $many, $filters, null, $schema . 'List'],
				['POST', '/' . $path, $scope, 'write', $model, 'create', 'Create a ' . $one, [], $schema . 'Input', $schema],
				['GET', '/' . $path . '/{id}', $scope, 'read', $model, 'get', 'Get a ' . $one, [], null, $schema],
				['PATCH', '/' . $path . '/{id}', $scope, 'write', $model, 'update', 'Change a ' . $one . ' (send only the fields to change)', [], $schema . 'Input', $schema],
				['DELETE', '/' . $path . '/{id}', $scope, 'write', $model, 'delete', 'Delete a ' . $one, [], null, null]
			];
		};

		$rows = array_merge(
			[['GET', '/store', 'store', 'read', 'store', 'get', 'The shop, its stores, languages, currencies and the lists other resources refer to', [], null, 'Store']],
			$crud('products', 'products', 'product', 'product', 'products', $page + [
				'search'          => ['string', 'Words in the name'],
				'model'           => ['string', 'Exact model'],
				'sku'             => ['string', 'Exact SKU'],
				'category_id'     => ['integer', 'In this category'],
				'manufacturer_id' => ['integer', 'Of this brand'],
				'status'          => ['boolean', 'Enabled or not'],
				'modified_since'  => ['string', 'Changed at or after this date and time (ISO 8601)'],
				'sort'            => ['string', 'id, price, quantity, model, date_modified or sort_order'],
				'order'           => ['string', 'asc or desc']
			], 'Product'),
			$crud('categories', 'categories', 'category', 'category', 'categories', $page + [
				'search'    => ['string', 'Words in the name'],
				'parent_id' => ['integer', 'Children of this category (0 for top level)'],
				'status'    => ['boolean', 'Enabled or not']
			], 'Category'),
			$crud('manufacturers', 'manufacturers', 'manufacturer', 'manufacturer', 'manufacturers (brands)', $page + [
				'search' => ['string', 'Words in the name']
			], 'Manufacturer'),
			$crud('safety-contacts', 'manufacturers', 'safety_contact', 'safety contact', 'safety contacts: makers and responsible persons in the EU', $page + [
				'search' => ['string', 'Words in the name']
			], 'SafetyContact'),
			$crud('customers', 'customers', 'customer', 'customer', 'customers', $page + [
				'search'            => ['string', 'Name, email or telephone'],
				'email'             => ['string', 'Exact email'],
				'customer_group_id' => ['integer', 'In this group'],
				'status'            => ['boolean', 'Enabled or not']
			], 'Customer'),
			[
				['GET', '/orders', 'orders', 'read', 'order', 'list', 'List orders, newest first', $page + [
					'status_id'      => ['integer', 'With this status'],
					'customer_id'    => ['integer', 'Of this customer'],
					'email'          => ['string', 'Exact customer email'],
					'date_from'      => ['string', 'Placed on or after (YYYY-MM-DD)'],
					'date_to'        => ['string', 'Placed on or before (YYYY-MM-DD)'],
					'modified_since' => ['string', 'Changed at or after this date and time (ISO 8601)']
				], null, 'OrderList'],
				['GET', '/orders/{id}', 'orders', 'read', 'order', 'get', 'Get an order with its products, totals and history', [], null, 'Order'],
				['GET', '/orders/{id}/history', 'orders', 'read', 'order', 'history', 'Status history of an order', [], null, 'OrderHistoryList'],
				['POST', '/orders/{id}/history', 'orders', 'write', 'order', 'addHistory', 'Change the status of an order. Stock, points and emails work like in the admin.', [], 'OrderHistoryInput', 'Order']
			]
		);

		$endpoints = [];

		foreach ($rows as $row) {
			$endpoints[] = array_combine(['method', 'path', 'scope', 'access', 'model', 'call', 'summary', 'query', 'body', 'response'], $row);
		}

		return $endpoints;
	}

	/**
	 * The endpoint for a method and path, with the id from the path
	 *
	 * @return array{0: array<string, mixed>|null, 1: int|null, 2: bool} endpoint, id, path exists with another method
	 */
	public function match(string $method, string $path): array {
		$other = false;

		foreach ($this->endpoints() as $endpoint) {
			$pattern = '#^' . str_replace('\{id\}', '(\d+)', preg_quote($endpoint['path'], '#')) . '$#';

			if (preg_match($pattern, $path, $match)) {
				if ($endpoint['method'] == $method) {
					return [$endpoint, isset($match[1]) ? (int)$match[1] : null, true];
				}

				$other = true;
			}
		}

		return [null, null, $other];
	}

	/**
	 * OpenAPI 3.1 document
	 *
	 * @return array<string, mixed>
	 */
	public function openapi(string $server): array {
		$paths = [];

		foreach ($this->endpoints() as $endpoint) {
			$operation = [
				'summary'     => $endpoint['summary'],
				'operationId' => $endpoint['call'] . str_replace(' ', '', ucwords(str_replace(['/', '{id}', '-'], ' ', $endpoint['path']))),
				'tags'        => [explode('/', trim($endpoint['path'], '/'))[0]],
				'description' => 'Needs the key scope **' . $endpoint['scope'] . ': ' . $endpoint['access'] . '**.',
				'parameters'  => [],
				'responses'   => [
					'401' => ['$ref' => '#/components/responses/Error'],
					'403' => ['$ref' => '#/components/responses/Error'],
					'429' => ['$ref' => '#/components/responses/Error']
				]
			];

			if (str_contains($endpoint['path'], '{id}')) {
				$operation['parameters'][] = ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
				$operation['responses']['404'] = ['$ref' => '#/components/responses/Error'];
			}

			foreach ($endpoint['query'] as $name => [$type, $description]) {
				$operation['parameters'][] = ['name' => $name, 'in' => 'query', 'description' => $description, 'schema' => ['type' => $type]];
			}

			if ($endpoint['body']) {
				$operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/' . $endpoint['body']]]]];
				$operation['responses']['422'] = ['$ref' => '#/components/responses/Error'];
			}

			if ($endpoint['response']) {
				$schema = ['$ref' => '#/components/schemas/' . $endpoint['response']];

				if (!str_ends_with($endpoint['response'], 'List')) {
					$schema = ['type' => 'object', 'properties' => ['data' => $schema]];
				}

				$operation['responses'][$endpoint['method'] == 'POST' && $endpoint['call'] == 'create' ? '201' : '200'] = ['description' => 'OK', 'content' => ['application/json' => ['schema' => $schema]]];
			} else {
				$operation['responses']['204'] = ['description' => 'Done'];
			}

			ksort($operation['responses']);

			$paths[$endpoint['path']][strtolower($endpoint['method'])] = $operation;
		}

		return [
			'openapi' => '3.1.0',
			'info'    => [
				'title'       => 'f-commerce REST API',
				'version'     => '1.0.0',
				'description' => 'Make a key in the admin under System > REST API and send it as `Authorization: Bearer <key>`. Text is plain text, prices are in the shop currency, dates are ISO 8601.'
			],
			'servers'    => [['url' => $server]],
			'security'   => [['bearer' => []]],
			'paths'      => $paths,
			'components' => [
				'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']],
				'responses'       => ['Error' => ['description' => 'Error', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]]],
				'schemas'         => $this->schemas()
			]
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function schemas(): array {
		$s = fn (string $type, string $description = ''): array => array_filter(['type' => $type, 'description' => $description]);
		$ids = ['type' => 'array', 'items' => ['type' => 'integer']];
		$seo = ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['store_id' => $s('integer'), 'language' => $s('string', 'Language code, such as en-gb'), 'keyword' => $s('string')]]];
		$text = fn (array $fields): array => ['type' => 'object', 'description' => 'Keyed by language code, such as {"en-gb": {...}}', 'additionalProperties' => ['type' => 'object', 'properties' => array_fill_keys($fields, ['type' => 'string'])]];
		$list = fn (string $item): array => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . $item]], 'meta' => ['$ref' => '#/components/schemas/Meta']]];

		$product = [
			'model' => $s('string'), 'codes' => ['type' => 'object', 'description' => 'Product codes such as {"SKU": "A-1", "EAN": "..."}', 'additionalProperties' => ['type' => 'string']],
			'price' => $s('number'), 'quantity' => $s('integer'), 'minimum' => $s('integer'), 'subtract' => $s('boolean', 'Take sold items off the stock'),
			'stock_status_id' => $s('integer'), 'status' => $s('boolean'), 'image' => $s('string', 'Path under image/, such as catalog/shirt.jpg'),
			'manufacturer_id' => $s('integer'), 'tax_class_id' => $s('integer'), 'shipping' => $s('boolean'), 'points' => $s('integer'),
			'weight' => $s('number'), 'weight_class_id' => $s('integer'), 'length' => $s('number'), 'width' => $s('number'), 'height' => $s('number'), 'length_class_id' => $s('integer'),
			'contents' => $s('number', 'How much is in the package, for the price per kilogram, litre or piece'), 'contents_unit' => $s('string', 'One of: ' . implode(', ', array_keys(\Fcommerce\System\Library\UnitPrice::UNITS))),
			'location' => $s('string'), 'sort_order' => $s('integer'), 'date_available' => $s('string', 'YYYY-MM-DD'),
			'descriptions' => $text(['name', 'description', 'tag', 'meta_title', 'meta_description', 'meta_keyword']),
			'categories' => $ids, 'stores' => $ids, 'images' => ['type' => 'array', 'items' => ['type' => 'string']], 'seo_urls' => $seo,
			'safety' => ['type' => 'object', 'description' => 'Product safety. Send only what changes. Documents are added in the admin. A variant has the details of its main product: change them there.', 'properties' => [
				'maker_id' => $s('integer', 'Safety contact, 0 = the one of the brand'), 'responsible_id' => $s('integer', 'Safety contact in the EU, 0 = the one of the brand'), 'batch' => $s('string'),
				'warnings' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => \Fcommerce\System\Library\ProductSafety::WARNINGS]], 'exempt' => $s('boolean', 'Needs no safety details, such as food'),
				'guarantee_years' => $s('integer', 'Guarantee of durability by the maker. More than 2 years shows the EU label.'), 'guarantee_brand' => $s('string'), 'guarantee_model' => $s('string'),
				'descriptions' => $text(['warning', 'repair', 'updates'])
			]]
		];

		$contact = ['name' => $s('string'), 'address' => $s('string'), 'country_id' => $s('integer'), 'country' => $s('string', 'Code such as GR'), 'email' => $s('string'), 'url' => $s('string')];
		$category = ['parent_id' => $s('integer'), 'image' => $s('string'), 'sort_order' => $s('integer'), 'status' => $s('boolean'), 'safety_exempt' => $s('boolean', 'Food, medicine and the like: no maker needed'), 'descriptions' => $text(['name', 'description', 'meta_title', 'meta_description', 'meta_keyword']), 'stores' => $ids, 'seo_urls' => $seo];
		$manufacturer = ['name' => $s('string'), 'image' => $s('string'), 'sort_order' => $s('integer'), 'maker_id' => $s('integer', 'Safety contact of the maker'), 'responsible_id' => $s('integer', 'Safety contact in the EU'), 'stores' => $ids, 'seo_urls' => $seo];
		$customer = ['firstname' => $s('string'), 'lastname' => $s('string'), 'email' => $s('string'), 'telephone' => $s('string'), 'customer_group_id' => $s('integer'), 'store_id' => $s('integer'), 'language' => $s('string'), 'newsletter' => $s('boolean'), 'status' => $s('boolean'), 'safe' => $s('boolean'), 'commenter' => $s('boolean')];

		$read = fn (array $properties, array $extra = []): array => ['type' => 'object', 'properties' => ['id' => $s('integer')] + $properties + $extra];

		return [
			'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => $s('string', 'Such as not_found, invalid, unauthorized'), 'message' => $s('string'), 'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]]]],
			'Meta'  => ['type' => 'object', 'properties' => ['page' => $s('integer'), 'limit' => $s('integer'), 'total' => $s('integer'), 'pages' => $s('integer')]],
			'Store' => ['type' => 'object', 'properties' => ['name' => $s('string'), 'url' => $s('string'), 'version' => $s('string'), 'currency' => $s('string'), 'language' => $s('string'), 'stores' => $s('array'), 'languages' => $s('array'), 'currencies' => $s('array'), 'order_statuses' => $s('array'), 'stock_statuses' => $s('array'), 'customer_groups' => $s('array'), 'tax_classes' => $s('array'), 'weight_classes' => $s('array'), 'length_classes' => $s('array'), 'features' => ['type' => 'object', 'description' => 'What the shop can do, and whether it is switched on', 'additionalProperties' => ['type' => 'boolean']], 'product_codes' => $s('array')]],
			'Product'          => $read($product, ['date_added' => $s('string'), 'date_modified' => $s('string')]),
			'ProductInput'     => ['type' => 'object', 'description' => 'To create: descriptions (at least one name) and model are required. SEO keywords are made from the name when not given.', 'properties' => $product],
			'ProductList'      => $list('Product'),
			'Category'         => $read($category, ['path' => $s('string', 'Ids from the top, such as 20_27')]),
			'CategoryInput'    => ['type' => 'object', 'properties' => $category],
			'CategoryList'     => $list('Category'),
			'Manufacturer'     => $read($manufacturer),
			'ManufacturerInput'=> ['type' => 'object', 'properties' => $manufacturer],
			'ManufacturerList' => $list('Manufacturer'),
			'SafetyContact'    => $read($contact, ['date_modified' => $s('string')]),
			'SafetyContactInput' => ['type' => 'object', 'description' => 'To create: name, address, country and an email address or a website are required.', 'properties' => $contact],
			'SafetyContactList' => $list('SafetyContact'),
			'Customer'         => $read($customer, ['date_added' => $s('string'), 'addresses' => $s('array')]),
			'CustomerInput'    => ['type' => 'object', 'properties' => $customer + ['password' => $s('string', 'Set a password. It is never returned.')]],
			'CustomerList'     => $list('Customer'),
			'Order'            => $read(['status_id' => $s('integer'), 'status' => $s('string'), 'store_id' => $s('integer'), 'invoice' => $s('string'), 'customer' => $s('object'), 'business' => $s('object', 'Business details for an invoice, or null for a receipt'), 'payment_address' => $s('object'), 'shipping_address' => $s('object'), 'payment_method' => $s('object'), 'shipping_method' => $s('object'), 'comment' => $s('string'), 'total' => $s('number'), 'currency' => $s('string'), 'language' => $s('string'), 'products' => $s('array'), 'totals' => $s('array'), 'history' => $s('array'), 'date_added' => $s('string'), 'date_modified' => $s('string')]),
			'OrderList'        => $list('Order'),
			'OrderHistory'     => ['type' => 'object', 'properties' => ['status_id' => $s('integer'), 'status' => $s('string'), 'comment' => $s('string'), 'notify' => $s('boolean'), 'date_added' => $s('string')]],
			'OrderHistoryList' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/OrderHistory']]]],
			'OrderHistoryInput'=> ['type' => 'object', 'required' => ['status_id'], 'properties' => ['status_id' => $s('integer'), 'comment' => $s('string'), 'notify' => $s('boolean', 'Email the customer'), 'override' => $s('boolean', 'Skip fraud checks')]]
		];
	}
}
