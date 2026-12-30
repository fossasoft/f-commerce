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
				['GET', '/' . $path . '/{id}', $scope, 'read', $model, 'get', 'Get a ' . $one, $one == 'product' ? array_intersect_key($filters, ['include' => 1]) : [], null, $schema],
				['PATCH', '/' . $path . '/{id}', $scope, 'write', $model, 'update', 'Change a ' . $one . ' (send only the fields to change)', [], $schema . 'Input', $schema],
				['DELETE', '/' . $path . '/{id}', $scope, 'write', $model, 'delete', 'Delete a ' . $one, [], null, null]
			];
		};

		$include = ['string', 'More about each product, with commas: stores, images, seo_urls, options, attributes, filters, discounts, related, variants. One product alone always has everything but its variants.'];

		$rows = array_merge(
			[['GET', '/store', 'store', 'read', 'store', 'get', 'The shop, its stores, languages, currencies and the lists other resources refer to', [], null, 'Store']],
			$crud('products', 'products', 'product', 'product', 'products', $page + [
				'search'          => ['string', 'Words in the name'],
				'model'           => ['string', 'Exact model'],
				'sku'             => ['string', 'Exact SKU'],
				'code'            => ['string', 'Exact code of any kind, also of variants, such as 5201234567890 or EAN:5201234567890'],
				'ids'             => ['string', 'These products or variants, such as 42,43'],
				'main_id'         => ['integer', 'The variants of this product'],
				'category_id'     => ['integer', 'In this category'],
				'manufacturer_id' => ['integer', 'Of this brand'],
				'status'          => ['boolean', 'Enabled or not'],
				'modified_since'  => ['string', 'Changed at or after this date and time (ISO 8601)'],
				'sort'            => ['string', 'id, price, quantity, model, date_modified or sort_order'],
				'order'           => ['string', 'asc or desc'],
				'include'         => $include
			], 'Product'),
			[
				['GET', '/products/{id}/variants', 'products', 'read', 'product', 'variants', 'List the variants of a product', $page + ['status' => ['boolean', 'Enabled or not'], 'include' => $include], null, 'ProductList'],
				['POST', '/products/{id}/variants', 'products', 'write', 'product', 'addVariant', 'Add a variant. What you leave out it has from its main product, also when that changes later.', [], 'VariantInput', 'Product'],
				['POST', '/products/batch', 'products', 'write', 'product', 'batch', 'Create or change up to 100 products. Each one is saved by itself and has its own answer.', [], 'BatchInput', 'BatchResult'],
				['GET', '/stock', 'stock', 'read', 'product', 'stock', 'Codes, stock and price of all products and variants', [
					'page'           => $page['page'],
					'limit'          => ['integer', 'Items per page, 1 to 500 (default 100)'],
					'sku'            => ['string', 'Exact SKU'],
					'code'           => ['string', 'Exact code of any kind'],
					'model'          => ['string', 'Exact model'],
					'modified_since' => ['string', 'Changed at or after this date and time (ISO 8601)']
				], null, 'StockList'],
				['POST', '/stock', 'stock', 'write', 'product', 'editStock', 'Change stock and prices, up to 500 lines, found by SKU or another code', [], 'StockInput', 'StockResult'],
				['POST', '/images', 'images', 'write', 'image', 'create', 'Add a picture to the file manager: send a file (multipart/form-data), its address or its data. Use the path in "image" and "images" of a product.', [], 'ImageInput', 'Image']
			],
			$crud('options', 'options', 'option', 'option with its values', 'options, such as Size', $page + [
				'search' => ['string', 'Words in the name']
			], 'Option'),
			$crud('attribute-groups', 'options', 'attribute_group', 'group of attributes', 'groups of attributes', $page + [
				'search' => ['string', 'Words in the name']
			], 'AttributeGroup'),
			$crud('attributes', 'options', 'attribute', 'attribute', 'attributes, such as Material', $page + [
				'search'   => ['string', 'Words in the name'],
				'group_id' => ['integer', 'In this group']
			], 'Attribute'),
			$crud('filter-groups', 'options', 'filter_group', 'group of filters', 'groups of filters', $page + [
				'search' => ['string', 'Words in the name']
			], 'FilterGroup'),
			$crud('filters', 'options', 'filter', 'filter', 'filters', $page + [
				'search'   => ['string', 'Words in the name'],
				'group_id' => ['integer', 'In this group']
			], 'Filter'),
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

	/** One permission check for REST, MCP discovery and MCP execution. */
	public function allowed(array $endpoint, array $scopes): bool {
		$scope = $scopes[$endpoint['scope']] ?? 'none';

		if ($endpoint['scope'] === 'stock' && $scope !== 'write' && ($scopes['products'] ?? 'none') !== 'none') {
			$scope = $scopes['products'];
		}

		return $scope === 'write' || ($scope === 'read' && $endpoint['access'] === 'read');
	}

	private function toolName(array $endpoint): string {
		return strtolower($endpoint['method']) . '_' . str_replace(['/', '-', '{id}'], ['_', '_', 'id'], trim($endpoint['path'], '/'));
	}

	/** Inline the OpenAPI references so every tool schema stands on its own. */
	private function expand(array $schema, array $schemas): array {
		if (isset($schema['$ref'])) {
			return $this->expand($schemas[basename($schema['$ref'])], $schemas);
		}

		foreach ($schema as $name => $value) {
			if (is_array($value)) {
				$schema[$name] = $this->expand($value, $schemas);
			}
		}

		return $schema;
	}

	public function tools(array $scopes): array {
		$schemas = $this->schemas();
		$tools = [];

		foreach ($this->endpoints() as $endpoint) {
			if (!$this->allowed($endpoint, $scopes)) {
				continue;
			}

			$fields = [];
			$required = [];

			if (str_contains($endpoint['path'], '{id}')) {
				$fields['id'] = ['type' => 'integer', 'minimum' => 1];
				$required[] = 'id';
			}

			foreach ($endpoint['query'] as $name => [$type, $description]) {
				$fields[$name] = compact('type', 'description');
			}

			if ($endpoint['body']) {
				$fields['body'] = $this->expand($schemas[$endpoint['body']], $schemas);
				$required[] = 'body';
			}

			if ($endpoint['method'] === 'POST') {
				$fields['idempotency_key'] = ['type' => 'string', 'description' => 'Unique per operation. Reuse for retries of the same request.'];
			}

			$tools[] = [
				'name' => $this->toolName($endpoint),
				'description' => $endpoint['summary'],
				'inputSchema' => ['type' => 'object', 'properties' => (object)$fields, 'required' => $required, 'additionalProperties' => false],
				'annotations' => ['readOnlyHint' => $endpoint['access'] === 'read', 'destructiveHint' => $endpoint['access'] === 'write']
			];
		}

		return $tools;
	}

	/** Map only registered tools to REST requests. Never accept a caller-supplied route. */
	public function toolRequest(string $name, array $args, array $scopes): array {
		foreach ($this->endpoints() as $endpoint) {
			if ($name !== $this->toolName($endpoint) || !$this->allowed($endpoint, $scopes)) {
				continue;
			}

			$path = $endpoint['path'];
			$input = [];
			$token = '';

			if (str_contains($path, '{id}')) {
				if (!is_int($args['id'] ?? null) || $args['id'] < 1) {
					return [];
				}

				$path = str_replace('{id}', (string)$args['id'], $path);
				unset($args['id']);
			}

			if ($endpoint['body']) {
				if (!is_object($args['body'] ?? null)) {
					return [];
				}

				$input = json_decode(json_encode($args['body']), true);
				unset($args['body']);
			}

			if ($endpoint['method'] === 'POST' && array_key_exists('idempotency_key', $args)) {
				$token = $args['idempotency_key'];
				unset($args['idempotency_key']);

				if (!is_string($token) || trim($token) === '') {
					return [];
				}
			}

			foreach ($args as $field => $value) {
				if (gettype($value) !== ($endpoint['query'][$field][0] ?? '')) {
					return [];
				}

				$args[$field] = is_bool($value) ? (string)(int)$value : (string)$value;
			}

			return [$endpoint['method'], '/v1' . $path, $args, $input, $token];
		}

		return [];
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
				$operation['responses']['413'] = $operation['responses']['422'] = ['$ref' => '#/components/responses/Error'];
			}

			if ($endpoint['path'] == '/images') {
				$operation['requestBody']['content']['multipart/form-data'] = ['schema' => ['type' => 'object', 'required' => ['file'], 'properties' => ['file' => ['type' => 'string', 'format' => 'binary'], 'folder' => ['type' => 'string']]]];
			}

			if ($endpoint['method'] == 'POST') {
				$operation['parameters'][] = ['$ref' => '#/components/parameters/IdempotencyKey'];
				$operation['responses']['409'] = ['$ref' => '#/components/responses/Error'];
			}

			if ($endpoint['response']) {
				$schema = ['$ref' => '#/components/schemas/' . $endpoint['response']];

				if (!str_ends_with($endpoint['response'], 'List') && !str_ends_with($endpoint['response'], 'Result')) {
					$schema = ['type' => 'object', 'properties' => ['data' => $schema]];
				}

				$operation['responses'][$endpoint['call'] == 'create' || $endpoint['call'] == 'addVariant' ? '201' : '200'] = ['description' => 'OK', 'content' => ['application/json' => ['schema' => $schema]]];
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
				'parameters'      => ['IdempotencyKey' => ['name' => 'Idempotency-Key', 'in' => 'header', 'description' => 'Your own name for this request, such as a UUID. When the answer gets lost, send the same request again with it: it is not done twice, and you get the first answer. Kept for a day.', 'schema' => ['type' => 'string', 'maxLength' => 255]]],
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
		$date = fn (string $description): array => ['type' => ['string', 'null'], 'description' => $description];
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
			'location' => $s('string'), 'sort_order' => $s('integer'), 'date_available' => $date('YYYY-MM-DD, or null'),
			'descriptions' => $text(['name', 'description', 'tag', 'meta_title', 'meta_description', 'meta_keyword']),
			'categories' => $ids, 'stores' => $ids, 'images' => ['type' => 'array', 'items' => ['type' => 'string']], 'seo_urls' => $seo,
			'options'    => ['type' => 'array', 'description' => 'All options of the product. Send the id of those that stay. Values that variants are made of cannot go.', 'items' => ['$ref' => '#/components/schemas/ProductOption']],
			'attributes' => ['type' => 'array', 'description' => 'All attributes', 'items' => ['type' => 'object', 'properties' => ['attribute_id' => $s('integer'), 'attribute' => $s('string', 'Instead of the id: its name, such as "Size > Width"'), 'text' => ['description' => 'One text, or one for each language, such as {"en-gb": "20 cm"}', 'type' => ['string', 'object']]]]],
			'filters'    => $ids, 'related' => $ids,
			'discounts'  => ['type' => 'array', 'description' => 'All sale prices and discounts of the product, without those of campaigns', 'items' => ['type' => 'object', 'required' => ['price'], 'properties' => ['customer_group_id' => $s('integer', 'The group of the shop when left out'), 'quantity' => $s('integer', 'From this many pieces'), 'priority' => $s('integer'), 'price' => $s('number', 'The new price, or how much less'), 'type' => ['type' => 'string', 'enum' => ['fixed', 'subtract', 'percent']], 'sale' => $s('boolean', 'Shown as a sale price'), 'date_start' => $date('YYYY-MM-DD, or null'), 'date_end' => $date('YYYY-MM-DD, or null')]]],
			'safety' => ['type' => 'object', 'description' => 'Product safety. Send only what changes. Documents are added in the admin. A variant has the details of its main product: change them there.', 'properties' => [
				'maker_id' => $s('integer', 'Safety contact, 0 = the one of the brand'), 'responsible_id' => $s('integer', 'Safety contact in the EU, 0 = the one of the brand'), 'batch' => $s('string'),
				'warnings' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => \Fcommerce\System\Library\ProductSafety::WARNINGS]], 'exempt' => $s('boolean', 'Needs no safety details, such as food'),
				'guarantee_years' => $s('integer', 'Guarantee of durability by the maker. More than 2 years shows the EU label.'), 'guarantee_brand' => $s('string'), 'guarantee_model' => $s('string'),
				'descriptions' => $text(['warning', 'repair', 'updates'])
			]]
		];

		$variant = [
			'values' => ['description' => 'What the variant is, such as {"Size": "M", "Colour": "Red"}. In answers a list with the numbers too.', 'type' => ['object', 'array']],
			'follow' => ['type' => 'array', 'description' => 'Fields that get the value of the main product again, such as ["price", "descriptions.en-gb.name"]', 'items' => ['type' => 'string']]
		];

		$result = fn (array $results): array => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['index' => $s('integer', 'Its place in the request, from 0'), 'id' => ['type' => ['integer', 'null']], 'result' => ['type' => 'string', 'enum' => [...$results, 'error']], 'error' => $s('object', 'code, message and fields, the same as Error')]]], 'meta' => ['type' => 'object', 'properties' => array_fill_keys([...$results, 'errors'], ['type' => 'integer'])]]];

		$named = ['sort_order' => $s('integer'), 'descriptions' => $text(['name'])];
		$option = ['type' => ['type' => 'string', 'enum' => Option::TYPES], 'validation' => $s('string', 'Regular expression that a text has to match'), 'sort_order' => $s('integer'), 'descriptions' => $text(['name']), 'values' => ['type' => 'array', 'description' => 'All values. Send the id of those that stay.', 'items' => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'image' => $s('string'), 'sort_order' => $s('integer'), 'descriptions' => $text(['name'])]]]];

		$contact = ['name' => $s('string'), 'address' => $s('string'), 'country_id' => $s('integer'), 'country' => $s('string', 'Code such as GR'), 'email' => $s('string'), 'url' => $s('string')];
		$category = ['parent_id' => $s('integer'), 'image' => $s('string'), 'sort_order' => $s('integer'), 'status' => $s('boolean'), 'safety_exempt' => $s('boolean', 'Food, medicine and the like: no maker needed'), 'descriptions' => $text(['name', 'description', 'meta_title', 'meta_description', 'meta_keyword']), 'stores' => $ids, 'seo_urls' => $seo];
		$manufacturer = ['name' => $s('string'), 'image' => $s('string'), 'sort_order' => $s('integer'), 'maker_id' => $s('integer', 'Safety contact of the maker'), 'responsible_id' => $s('integer', 'Safety contact in the EU'), 'stores' => $ids, 'seo_urls' => $seo];
		$customer = ['firstname' => $s('string'), 'lastname' => $s('string'), 'email' => $s('string'), 'telephone' => $s('string'), 'customer_group_id' => $s('integer'), 'store_id' => $s('integer'), 'language' => $s('string'), 'newsletter' => $s('boolean'), 'status' => $s('boolean'), 'safe' => $s('boolean'), 'commenter' => $s('boolean')];

		$read = fn (array $properties, array $extra = []): array => ['type' => 'object', 'properties' => ['id' => $s('integer')] + $properties + $extra];

		return [
			'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => $s('string', 'Such as not_found, invalid, unauthorized'), 'message' => $s('string'), 'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]]]],
			'Meta'  => ['type' => 'object', 'properties' => ['page' => $s('integer'), 'limit' => $s('integer'), 'total' => $s('integer'), 'pages' => $s('integer')]],
			'Store' => ['type' => 'object', 'properties' => ['name' => $s('string'), 'url' => $s('string'), 'version' => $s('string'), 'currency' => $s('string'), 'language' => $s('string'), 'stores' => $s('array'), 'languages' => $s('array'), 'currencies' => $s('array'), 'order_statuses' => $s('array'), 'stock_statuses' => $s('array'), 'customer_groups' => $s('array'), 'tax_classes' => $s('array'), 'weight_classes' => $s('array'), 'length_classes' => $s('array'), 'features' => ['type' => 'object', 'description' => 'What the shop can do, and whether it is switched on', 'additionalProperties' => ['type' => 'boolean']], 'product_codes' => $s('array')]],
			'Product'          => $read($product, ['main_id' => $s('integer', 'The main product of a variant, or 0')] + $variant + ['own' => ['type' => 'array', 'description' => 'What a variant has by itself. All the rest follows its main product.', 'items' => ['type' => 'string']], 'variants' => ['type' => 'array', 'description' => 'With include=variants', 'items' => ['type' => 'object']], 'date_added' => $s('string'), 'date_modified' => $s('string')]),
			'ProductInput'     => ['type' => 'object', 'description' => 'To create: descriptions (at least one name) and model are required. SEO keywords are made from the name when not given.', 'properties' => $product + $variant],
			'ProductList'      => $list('Product'),
			'ProductOption'    => ['type' => 'object', 'properties' => ['id' => $s('integer', 'Its number on this product'), 'option_id' => $s('integer'), 'option' => $s('string', 'Instead of option_id: its name'), 'type' => $s('string'), 'required' => $s('boolean'), 'value' => $s('string', 'The first text, for options without a list'), 'values' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'option_value_id' => $s('integer'), 'value' => $s('string', 'Instead of option_value_id: its name'), 'quantity' => $s('integer'), 'subtract' => $s('boolean'), 'price' => $s('number', 'Added to the price, below 0 to take off'), 'points' => $s('integer'), 'weight' => $s('number'), 'contents' => $s('number'), 'contents_unit' => $s('string')]]]]],
			'VariantInput'     => ['type' => 'object', 'description' => 'values and model are required', 'required' => ['values', 'model'], 'properties' => $variant + array_diff_key($product, ['options' => 1, 'safety' => 1])],
			'BatchInput'       => ['type' => 'object', 'required' => ['products'], 'properties' => ['match' => $s('string', 'How to find a product without an id: id (default), model or a code such as SKU'), 'create' => $s('boolean', 'Create those that are not there (default true)'), 'products' => ['type' => 'array', 'maxItems' => 100, 'items' => ['allOf' => [['type' => 'object', 'properties' => ['id' => $s('integer'), 'main_id' => $s('integer', 'To create a variant')]], ['$ref' => '#/components/schemas/ProductInput']]]]]],
			'BatchResult'      => $result(['created', 'changed', 'same']),
			'Stock'            => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'main_id' => $s('integer'), 'model' => $s('string'), 'codes' => $s('object'), 'quantity' => $s('integer'), 'price' => $s('number'), 'status' => $s('boolean'), 'date_modified' => $s('string')]],
			'StockList'        => $list('Stock'),
			'StockInput'       => ['type' => 'object', 'required' => ['items'], 'properties' => ['match' => $s('string', 'How to find a product: SKU (default), model, id or another code'), 'items' => ['type' => 'array', 'maxItems' => 500, 'items' => ['type' => 'object', 'properties' => ['sku' => $s('string', 'Or the code named in match'), 'codes' => $s('object', 'Or the same as in a product: {"SKU": "A-1"}'), 'model' => $s('string', 'With match: model'), 'id' => $s('integer'), 'quantity' => $s('integer', 'The new stock'), 'add' => $s('integer', 'Instead of quantity: how many came in, below 0 for how many went out'), 'price' => $s('number')]]]]],
			'StockResult'      => $result(['changed', 'same']),
			'ImageInput'       => ['type' => 'object', 'properties' => ['url' => $s('string', 'Public web address of a JPEG, PNG, WebP or GIF up to 15 MB'), 'data' => $s('string', 'Or the picture itself in base64'), 'name' => $s('string', 'What it is called, with data'), 'folder' => $s('string', 'Folder in the file manager (default products)')]],
			'Image'            => ['type' => 'object', 'properties' => ['path' => $s('string', 'For image and images of a product, such as catalog/products/shirt-1f0c9a5b7e.jpg'), 'url' => $s('string'), 'width' => $s('integer'), 'height' => $s('integer'), 'bytes' => $s('integer')]],
			'Option'           => $read($option),
			'OptionInput'      => ['type' => 'object', 'properties' => $option],
			'OptionList'       => $list('Option'),
			'AttributeGroup' => $read($named),
			'AttributeGroupInput' => ['type' => 'object', 'properties' => $named],
			'AttributeGroupList' => $list('AttributeGroup'),
			'Attribute' => $read(['group_id' => $s('integer')] + $named),
			'AttributeInput' => ['type' => 'object', 'properties' => ['group_id' => $s('integer')] + $named],
			'AttributeList' => $list('Attribute'),
			'FilterGroup' => $read($named),
			'FilterGroupInput' => ['type' => 'object', 'properties' => $named],
			'FilterGroupList' => $list('FilterGroup'),
			'Filter' => $read(['group_id' => $s('integer')] + $named),
			'FilterInput' => ['type' => 'object', 'properties' => ['group_id' => $s('integer')] + $named],
			'FilterList' => $list('Filter'),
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
			'Order'            => $read(['status_id' => $s('integer'), 'status' => $s('string'), 'store_id' => $s('integer'), 'invoice' => $s('string'), 'customer' => $s('object'), 'business' => $s('object', 'Business details for an invoice, or null for a receipt'), 'payment_address' => $s('object'), 'shipping_address' => $s('object'), 'payment_method' => $s('object'), 'shipping_method' => $s('object'), 'comment' => $s('string'), 'total' => $s('number'), 'currency' => $s('string'), 'language' => $s('string'), 'products' => $s('array'), 'totals' => $s('array'), 'history' => $s('array'), 'shipments' => $s('array'), 'refunds' => $s('array'), 'date_added' => $s('string'), 'date_modified' => $s('string')]),
			'OrderList'        => $list('Order'),
			'OrderHistory'     => ['type' => 'object', 'properties' => ['status_id' => $s('integer'), 'status' => $s('string'), 'comment' => $s('string'), 'notify' => $s('boolean'), 'date_added' => $s('string')]],
			'OrderHistoryList' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/OrderHistory']]]],
			'OrderHistoryInput'=> ['type' => 'object', 'required' => ['status_id'], 'properties' => ['status_id' => $s('integer'), 'comment' => $s('string'), 'notify' => $s('boolean', 'Email the customer'), 'override' => $s('boolean', 'Skip fraud checks')]]
		];
	}
}
