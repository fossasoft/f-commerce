<?php
namespace Fcommerce\System\Library;
/**
 * Class ProductChange
 *
 * Changes products, one or many at once. It takes only what changes, saves it, lets the variants follow their main product and says
 * what every value was before. The REST API, php fc, the import and the switch in the product list save with it. The product form
 * saves whole products with the product model, which tells this class about it: see saved().
 *
 * $change = new \Fcommerce\System\Library\ProductChange($this->registry);
 * $done = $change->change([42 => ['price' => 12.5, 'quantity' => 7]]);
 * // [42 => ['master_id' => 0, 'before' => ['price' => '10.0000', 'quantity' => 9], 'after' => ['price' => '12.5000', 'quantity' => 7], 'follow' => false]]
 *
 * The fields are those of the product form (see COLUMNS, TEXTS and LISTS), and:
 *
 *   product_description  [language_id => ['name' => ...]], only the texts that change
 *   product_code         ['SKU' => 'A-1'], '' takes a code away
 *   product_image        ['catalog/a.jpg', ...], all of them
 *   product_attribute    [attribute_id => [language_id => 'Blue']], null takes one away
 *   product_discount     all own sale prices and discounts, see DISCOUNT
 *   product_option       all options with their values. What is there already keeps its number and what is not said about it.
 *   product_seo_url      [store_id => [language_id => 'page-address']], '' takes one away
 *   product_safety       what changes of ProductSafety::get()
 *   variant              [product_option_id => product_option_value_id], for a variant
 *   follow               for a variant: the fields that get the value of the main product again, such as ['price' => 1]
 */
class ProductChange {
	/**
	 * Columns of the table product, with their kind: text (longest length), int, bool, date, or a number with its decimals
	 */
	public const COLUMNS = [
		'model'           => ['text', 64],
		'location'        => ['text', 128],
		'quantity'        => ['int'],
		'minimum'         => ['int'],
		'subtract'        => ['bool'],
		'stock_status_id' => ['int'],
		'date_available'  => ['date'],
		'manufacturer_id' => ['int'],
		'shipping'        => ['bool'],
		'price'           => ['number', 4],
		'points'          => ['int'],
		'weight'          => ['number', 8],
		'weight_class_id' => ['int'],
		'length'          => ['number', 8],
		'width'           => ['number', 8],
		'height'          => ['number', 8],
		'length_class_id' => ['int'],
		'contents'        => ['number', 4],
		'contents_unit'   => ['text', 8],
		'status'          => ['bool'],
		'tax_class_id'    => ['int'],
		'sort_order'      => ['int'],
		'image'           => ['text', 255]
	];
	/**
	 * Texts in each language, with their longest length
	 */
	public const TEXTS = ['name' => 255, 'description' => 0, 'tag' => 0, 'meta_title' => 255, 'meta_description' => 255, 'meta_keyword' => 255];
	/**
	 * Lists of ids: table and column
	 */
	public const LISTS = [
		'product_category' => ['product_to_category', 'category_id'],
		'product_store'    => ['product_to_store', 'store_id'],
		'product_filter'   => ['product_filter', 'filter_id'],
		'product_download' => ['product_to_download', 'download_id'],
		'product_related'  => ['product_related', 'related_id']
	];
	/**
	 * A sale price or discount, when nothing else is said
	 */
	public const DISCOUNT = ['customer_group_id' => 0, 'quantity' => 1, 'priority' => 1, 'price' => 0, 'type' => 'F', 'special' => 1, 'date_start' => '0000-00-00', 'date_end' => '0000-00-00'];
	/**
	 * A value of an option, when nothing else is said
	 */
	public const OPTION_VALUE = ['quantity' => 0, 'subtract' => 1, 'price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'contents' => 0, 'contents_unit' => ''];
	/**
	 * What each product has by itself: a variant never gets these from its main product
	 */
	private const EACH = ['quantity' => 1, 'model' => 1, 'product_code' => 1, 'product_seo_url' => 1, 'product_safety' => 1, 'product_option' => 1, 'variant' => 1, 'override' => 1];
	/**
	 * What the price of a product, or the campaigns it is in, depend on
	 */
	private const PRICE = ['price', 'status', 'date_available', 'manufacturer_id', 'product_category', 'product_discount'];
	/**
	 * Fields of which a change has only a piece
	 */
	private const PIECES = ['product_description', 'product_code', 'product_attribute', 'product_seo_url', 'product_safety'];
	/**
	 * @var array<int, array<string, mixed>> products that were saved, and not finished yet
	 */
	private static array $saved = [];
	private static int $held = 0;
	private static bool $busy = false;
	/**
	 * @var array<int, callable> what is done when these changes are saved for good, see later()
	 */
	private static array $later = [];
	/**
	 * The import that saves now: what it does itself is no change by somebody else
	 */
	public static int $batch = 0;
	/**
	 * What starts a transaction on this database
	 */
	private static ?string $level = null;
	private \Fcommerce\System\Engine\Registry $registry;
	private object $db;
	/**
	 * @var array<string, array<int|string, mixed>>
	 */
	private array $known = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
	}

	/**
	 * Change products and save them
	 *
	 * @param array<int, array<string, mixed>> $changes [product_id => fields that change]
	 * @param array<string, mixed>             $option  given: everything that a variant is given is its own from now on, also when it
	 *                                                  has the same value already. raw: save the values as they are, variants do not
	 *                                                  follow (undo).
	 *
	 * @return array<int, array<string, mixed>> what changed, by product_id, with the variants that followed: master_id, before, after,
	 *                                          follow (nothing was asked for it, it followed its main product)
	 */
	public function change(array $changes, array $option = []): array {
		return $this->transaction(function () use ($changes, $option): array {
			$plan = $this->plan($changes, ['lock' => true] + $option);

			foreach ($plan as $product_id => $row) {
				$plan[$product_id]['after'] = $this->write($product_id, $row['state'], $row['after']);

				unset($plan[$product_id]['state']);

				$this->saved($product_id, 'change', array_keys($row['after']));
			}

			return $plan;
		});
	}

	/**
	 * Something else saved these fields of a product: its variants follow, and what a variant was given is its own
	 *
	 * @param int                  $product_id
	 * @param array<string, mixed> $fields     such as ['price' => 1, 'product_description' => [1 => ['name' => 1]]]
	 * @param array<string, mixed> $before     their values before
	 *
	 * @return array<int, int> variants that changed
	 */
	public function follows(int $product_id, array $fields, array $before): array {
		foreach ($before as $key => $value) {
			if (isset(self::COLUMNS[$key])) {
				$before[$key] = self::column($key, $value);
			} elseif (isset(self::LISTS[$key])) {
				$before[$key] = array_map('intval', (array)$value);

				sort($before[$key]);
			} elseif ($key == 'product_image') {
				$before[$key] = array_map(static fn (mixed $image): string => (string)(is_array($image) ? $image['image'] ?? '' : $image), (array)$value);
			}
		}

		return $this->transaction(function () use ($product_id, $fields, $before): array {
			$now = $this->read([$product_id], array_keys($fields), true)[$product_id] ?? [];

			if (!$now) {
				return [];
			}

			if ($now['master_id']) {
				$this->change([$product_id => ['override' => array_replace_recursive($now['override'], self::fields(array_diff_key($fields, ['quantity' => 1])))]], ['raw' => true]);

				return [];
			}

			$state = self::apply($now, array_intersect_key($before, $fields, $now));
			$plan = $this->planVariants([], [$product_id => $state], [$product_id => $this->differs($state, array_intersect_key($now, $before, $fields), true)], ['lock' => true]);

			foreach ($plan as $variant_id => $row) {
				$this->write($variant_id, $row['state'], $row['after']);
				$this->saved($variant_id, 'change', array_keys($row['after']));
			}

			return array_keys($plan);
		});
	}

	/**
	 * What change() would do. Nothing is saved.
	 *
	 * @param array<int, array<string, mixed>> $changes
	 * @param array<string, mixed>             $option  overlay: a function that says what these products will be given before this:
	 *                                                  fn (array $product_ids): array [product_id => list of "after"]
	 *
	 * @return array<int, array<string, mixed>> the same as change()
	 */
	public function preview(array $changes, array $option = []): array {
		return array_map(static fn (array $row): array => array_diff_key($row, ['state' => 1]), $this->plan($changes, $option));
	}

	/**
	 * Add a product, or a variant with master_id. A variant has everything that is not given from its main product.
	 *
	 * @param array<string, mixed> $data
	 * @param bool                 $given everything that a variant is given is its own. Without it only what is not the same on the
	 *                                    main product.
	 *
	 * @return int product_id
	 */
	public function add(array $data, bool $given = true): int {
		return $this->transaction(fn (): int => $this->insert($data, $given));
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function insert(array $data, bool $given): int {
		$load = $this->registry->get('load');
		$load->model('catalog/product');

		$master_id = (int)($data['master_id'] ?? 0);
		$languages = $this->languages();

		if ($master_id) {
			$master = $this->read([$master_id], $given ? ['product_description', 'product_store'] : ['product_description', 'product_store', ...array_keys($data)], true)[$master_id];

			if (!$given) {
				$each = self::EACH + ['master_id' => 1];
				$own = $this->differs($master, array_diff_key($data, $each), false);

				// Attributes belong together: those of the main product, and what is different
				if (isset($own['product_attribute'])) {
					$own['product_attribute'] = array_filter(array_replace($master['product_attribute'], $own['product_attribute']), static fn (?array $texts): bool => $texts !== null);
				}

				$data = array_intersect_key($data, $each) + $own;
			}

			// So do an amount and its unit
			if (isset($data['contents']) || isset($data['contents_unit'])) {
				$data += ['contents' => $master['contents'], 'contents_unit' => $master['contents_unit']];
			}

			// What it is given is its own. Only its stock, address and place among the variants need no word about it.
			$data['override'] = self::mask(array_diff_key($data, ['master_id' => 1])) + ['model' => 1];
		} else {
			$master = [];
		}

		$descriptions = $data['product_description'] ?? [];
		$first = $descriptions[(int)$this->registry->get('config')->get('config_language_id')] ?? (reset($descriptions) ?: []);

		foreach ($languages as $language_id) {
			if ($master_id) {
				$descriptions[$language_id] = ($descriptions[$language_id] ?? []) + ($master['product_description'][$language_id] ?? []) + array_fill_keys(array_keys(self::TEXTS), '');
			} else {
				$descriptions[$language_id] = ($descriptions[$language_id] ?? $first) + array_fill_keys(array_keys(self::TEXTS), '');

				if ($descriptions[$language_id]['name'] === '') {
					$descriptions[$language_id]['name'] = $first['name'] ?? '';
				}
			}

			if ($descriptions[$language_id]['meta_title'] === '') {
				$descriptions[$language_id]['meta_title'] = $descriptions[$language_id]['name'];
			}
		}

		$data['product_description'] = $descriptions;
		$data['product_store'] ??= $master['product_store'] ?? [0];

		$words = $master_id ? $this->words($master_id, $data['variant'] ?? []) : [];

		foreach ($data['product_store'] as $store_id) {
			foreach ($languages as $language_id) {
				if (($data['product_seo_url'][$store_id][$language_id] ?? '') === '') {
					$data['product_seo_url'][$store_id][$language_id] = $this->address(trim($descriptions[$language_id]['name'] . ' ' . ($words[$language_id] ?? '')), (int)$store_id);
				}
			}
		}

		$form = $this->form($data);

		$model = $this->registry->get('model_catalog_product');

		$product_id = $master_id ? $model->addVariant($master_id, ['master_id' => $master_id] + $form + ['quantity' => 0]) : $model->addProduct($form + $this->defaults());

		$this->others(array_diff(array_unique(array_map('intval', $data['product_related'] ?? [])), [0, $product_id]));

		return $product_id;
	}

	/**
	 * A product that nothing is said about, for the product model
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		$config = $this->registry->get('config');

		return [
			'master_id'       => 0,
			'model'           => '',
			'location'        => '',
			'quantity'        => 0,
			'minimum'         => 1,
			'subtract'        => 1,
			'stock_status_id' => (int)$config->get('config_stock_status_id'),
			'date_available'  => date('Y-m-d'),
			'manufacturer_id' => 0,
			'shipping'        => 1,
			'price'           => 0,
			'points'          => 0,
			'weight'          => 0,
			'weight_class_id' => (int)$config->get('config_weight_class_id'),
			'length'          => 0,
			'width'           => 0,
			'height'          => 0,
			'length_class_id' => (int)$config->get('config_length_class_id'),
			'contents'        => 0,
			'contents_unit'   => '',
			'status'          => 1,
			'tax_class_id'    => 0,
			'sort_order'      => 0,
			'image'           => ''
		];
	}

	/**
	 * Several changes that are saved together or not at all. Another one inside it belongs to the same.
	 *
	 * @param callable $task may run again when somebody else, such as an order, was writing the same products
	 *
	 * @return mixed what the task gives back
	 */
	public function transaction(callable $task): mixed {
		if (self::$busy) {
			return $task();
		}

		for ($try = 1; ; $try++) {
			$saved = self::$saved;

			// Who waited for a product sees what the one before did to it, also in the other tables
			if ($this->level() !== '') {
				$this->db->query($this->level());
			}

			$this->db->query("START TRANSACTION");

			self::$busy = true;
			self::$later = [];

			try {
				$result = $task();

				$this->touched(array_filter(self::$saved, static fn (array $row, int $product_id): bool => ($saved[$product_id] ?? null) !== $row, ARRAY_FILTER_USE_BOTH));

				$this->db->query("COMMIT");

				self::$busy = false;

				break;
			} catch (\Throwable $e) {
				self::$busy = false;
				self::$saved = $saved;
				self::$later = [];

				$this->known = [];

				$this->db->query("ROLLBACK");

				// Two that wait for each other, one that waited too long, or one that read a product before somebody else changed it
				if ($try >= 4 || !preg_match('/^Error: .*(deadlock found|lock wait timeout|record has changed since last read)/i', $e->getMessage())) {
					throw $e;
				}

				usleep(50000 * $try);
			}
		}

		$tasks = self::$later;

		self::$later = [];

		foreach ($tasks as $task) {
			$this->attempt($task);
		}

		if (!self::$held) {
			$this->finish();
		}

		return $result;
	}

	/**
	 * A database that writes its log as statements refuses changes with this level. It keeps its own.
	 */
	private function level(): string {
		if (self::$level === null) {
			try {
				$row = $this->db->query("SELECT @@GLOBAL.log_bin AS `log`, @@SESSION.binlog_format AS `format`")->row;
			} catch (\Throwable) {
				$row = [];
			}

			self::$level = !empty($row['log']) && strtoupper((string)($row['format'] ?? '')) == 'STATEMENT' ? '' : 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED';
		}

		return self::$level;
	}

	/**
	 * Do something that cannot be taken back, such as deleting a file, when the changes are saved for good. When they are not saved, it is
	 * not done.
	 *
	 * @param callable $task
	 *
	 * @return void
	 */
	public static function later(callable $task): void {
		if (self::$busy) {
			self::$later[] = $task;
		} else {
			$task();
		}
	}

	/**
	 * The products are saved. An error in here, such as one of an extension, must not look as if they were not.
	 */
	private function attempt(callable $task): void {
		try {
			$task();
		} catch (\Throwable $e) {
			$this->registry->get('log')->write('After saving products: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());
		}
	}

	/**
	 * Finish once after many changes: prices of campaigns, price history, recalls, caches and extensions
	 *
	 * @param callable $task
	 *
	 * @return mixed what the task gives back
	 */
	public function hold(callable $task): mixed {
		self::$held++;

		try {
			return $task();
		} finally {
			self::$held--;

			if (!self::$held && !self::$busy) {
				$this->finish();
			}
		}
	}

	/**
	 * A product was saved, added or deleted. The product model says it too.
	 *
	 * @param int                $product_id
	 * @param string             $action     add, edit (a whole product, with the form), change (some fields) or delete
	 * @param array<int, string> $fields     what changed, when that is known
	 *
	 * @return void
	 */
	public function saved(int $product_id, string $action, array $fields = []): void {
		$have = self::$saved[$product_id] ?? ['action' => $action, 'fields' => []];

		self::$saved[$product_id] = [
			'action' => $action == 'delete' || $have['action'] == 'change' ? $action : $have['action'],
			'fields' => array_values(array_unique([...$have['fields'], ...$fields]))
		];

		if (!self::$busy) {
			$this->touched([$product_id => self::$saved[$product_id]]);
		}

		if (!self::$held && !self::$busy) {
			$this->finish();
		}
	}

	/**
	 * What follows from a change, once for all products that were saved
	 *
	 * @return void
	 */
	public function finish(): void {
		$saved = self::$saved;

		self::$saved = [];

		if (!$saved) {
			return;
		}

		$prices = array_keys(array_filter($saved, static fn (array $row): bool => $row['action'] == 'add' || $row['action'] == 'edit' || ($row['action'] == 'change' && array_intersect(self::PRICE, $row['fields']))));

		$tasks = [
			fn () => $this->registry->get('cache')->delete('product'),
			// Prices of sale campaigns, and the lowest price of the last 30 days
			fn () => $prices ? (new Campaign($this->registry))->refresh($prices) : null,
			// A variant of a product that is called back
			fn () => array_filter($saved, static fn (array $row): bool => $row['action'] != 'change') ? (new Recall($this->registry))->follow() : null,
			fn () => $this->tell($saved)
		];

		foreach ($tasks as $task) {
			$this->attempt($task);
		}
	}

	/**
	 * Somebody changed products that an import added, and that import is not finished or finished just now: taking it back must not delete
	 * them. Later their dates say it.
	 *
	 * @param array<int, array<string, mixed>> $saved
	 *
	 * @return void
	 */
	private function touched(array $saved): void {
		$product_ids = array_keys(array_filter($saved, static fn (array $row): bool => $row['action'] == 'edit' || ($row['action'] == 'change' && $row['fields'] != ['product_related'])));
		$batches = !$product_ids ? [] : array_column($this->db->query("SELECT `product_batch_id` FROM `" . DB_PREFIX . "product_batch` WHERE (`state` IN ('run', 'stopped', 'undo') OR (`state` = 'done' AND `date_modified` > DATE_SUB(NOW(), INTERVAL 1 MINUTE))) AND `product_batch_id` != '" . self::$batch . "'")->rows, 'product_batch_id');

		if ($batches) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product_batch_row` SET `before` = '{\"edited\":1}' WHERE `product_batch_id` IN (" . implode(',', array_map('intval', $batches)) . ") AND `product_id` IN (" . implode(',', $product_ids) . ") AND `result` = 'new'");
		}
	}

	/**
	 * Tell the extensions
	 *
	 * @param array<int, array<string, mixed>> $saved
	 *
	 * @return void
	 */
	private function tell(array $saved): void {
		$event = $this->registry->get('event');

		// One that waits for the product form to be saved hears of these changes the same way
		if ($event->has('model/catalog/product.editProduct/after', 'event/seo.after')) {
			foreach ($saved as $product_id => $row) {
				if ($row['action'] == 'change' && ($data = $this->whole($product_id))) {
					$route = 'catalog/product.editProduct';
					$args = [$product_id, $data];
					$output = null;

					$event->trigger('model/catalog/product.editProduct/after', [&$route, &$args, &$output]);
				}
			}
		}

		$route = 'product/change';
		$args = [array_map(static fn (array $row): array => ['action' => $row['action'] == 'edit' ? 'change' : $row['action'], 'fields' => $row['fields']], $saved)];

		$event->trigger('product/change', [&$route, &$args]);
	}

	/**
	 * Many products at once, the way they are in the database
	 *
	 * @param array<int, int>    $product_ids
	 * @param array<int, string> $parts       product_description, product_code and so on. The columns are always there.
	 * @param bool               $lock        nobody else may change them until the end of the transaction
	 *
	 * @return array<int, array<string, mixed>> by product_id
	 */
	public function read(array $product_ids, array $parts = [], bool $lock = false): array {
		$states = [];
		$product_ids = array_unique(array_map('intval', $product_ids));

		sort($product_ids);

		if (!$product_ids) {
			return [];
		}

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(',', $product_ids) . ") ORDER BY `product_id`" . ($lock ? " FOR UPDATE" : ""))->rows as $row) {
			$state = ['product_id' => (int)$row['product_id'], 'master_id' => (int)$row['master_id']];

			foreach (array_keys(self::COLUMNS) as $name) {
				$state[$name] = self::column($name, $row[$name]);
			}

			$state['variant'] = (array)json_decode($row['variant'] ?: '[]', true);
			$state['override'] = self::own((array)json_decode($row['override'] ?: '[]', true));

			$states[$state['product_id']] = $state;
		}

		return $this->load($states, $parts);
	}

	/**
	 * More about products that were read
	 *
	 * @param array<int, array<string, mixed>> $states
	 * @param array<int, string>               $parts
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function load(array $states, array $parts): array {
		if (!$states) {
			return [];
		}

		foreach (array_unique($parts) as $part) {
			// Those that have it already keep it
			$product_ids = array_keys(array_filter($states, static fn (array $state): bool => !array_key_exists($part, $state)));

			if (!$product_ids) {
				continue;
			}

			$in = "`product_id` IN (" . implode(',', $product_ids) . ")";

			$found = [];

			if (isset(self::LISTS[$part])) {
				[$table, $column] = self::LISTS[$part];

				foreach ($this->db->query("SELECT `product_id`, `" . $column . "` AS `id` FROM `" . DB_PREFIX . $table . "` WHERE " . $in . " ORDER BY `" . $column . "`")->rows as $row) {
					$found[$row['product_id']][] = (int)$row['id'];
				}
			} elseif ($part == 'product_description') {
				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_description` WHERE " . $in)->rows as $row) {
					$found[$row['product_id']][(int)$row['language_id']] = array_map('strval', array_intersect_key($row, self::TEXTS));
				}
			} elseif ($part == 'product_code') {
				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_code` WHERE " . $in . " ORDER BY `product_code_id` DESC")->rows as $row) {
					if ((string)$row['value'] !== '') {
						$found[$row['product_id']][$row['code']] = (string)$row['value'];
					}
				}
			} elseif ($part == 'product_image') {
				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_image` WHERE " . $in . " ORDER BY `sort_order`, `product_image_id`")->rows as $row) {
					$found[$row['product_id']][] = (string)$row['image'];
				}
			} elseif ($part == 'product_attribute') {
				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_attribute` WHERE " . $in)->rows as $row) {
					$found[$row['product_id']][(int)$row['attribute_id']][(int)$row['language_id']] = (string)$row['text'];
				}
			} elseif ($part == 'product_discount') {
				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_discount` WHERE " . $in . " AND `campaign_id` = '0'")->rows as $row) {
					$found[$row['product_id']][] = $row;
				}

				$found = array_map([self::class, 'discounts'], $found);
			} elseif ($part == 'product_option') {
				$found = $this->options($in);
			} elseif ($part == 'product_seo_url') {
				foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'product_id' AND `value` IN ('" . implode("','", $product_ids) . "')")->rows as $row) {
					$found[$row['value']][(int)$row['store_id']][(int)$row['language_id']] = (string)$row['keyword'];
				}
			} elseif ($part == 'product_safety') {
				$found = (new ProductSafety($this->registry))->getAll($product_ids);
			} else {
				continue;
			}

			foreach ($product_ids as $product_id) {
				$states[$product_id][$part] = $found[$product_id] ?? [];
			}
		}

		return $states;
	}

	/**
	 * Products with this model or code
	 *
	 * The form copies the model and the codes of a main product to its variants. So when a main product and its variants have the same
	 * one, and no variant was given it, the main product is meant.
	 *
	 * @param string $match id, model or a code such as SKU
	 * @param string $value the way it is in the database
	 *
	 * @return array<int, int> product_ids, more than one when it is not clear which
	 */
	public function find(string $match, string $value): array {
		return $this->findAll($match, [$value])[fc_strtolower($value)] ?? [];
	}

	/**
	 * The same for many at once
	 *
	 * @param string             $match
	 * @param array<int, string> $values
	 *
	 * @return array<string, array<int, int>> by value in small letters
	 */
	public function findAll(string $match, array $values): array {
		$values = array_filter(array_unique($values), static fn (string $value): bool => $value !== '');

		if (!$values) {
			return [];
		}

		$in = implode(', ', array_map(fn (string $value): string => "'" . $this->db->escape($value) . "'", $values));

		if ($match == 'id') {
			$sql = "SELECT `product_id`, `master_id`, `override`, `product_id` AS `value` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(', ', array_map('intval', $values)) . ")";
		} elseif ($match == 'model') {
			$sql = "SELECT `product_id`, `master_id`, `override`, `model` AS `value` FROM `" . DB_PREFIX . "product` WHERE `model` IN (" . $in . ")";
		} else {
			$sql = "SELECT `p`.`product_id`, `p`.`master_id`, `p`.`override`, `pc`.`value` FROM `" . DB_PREFIX . "product_code` `pc` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `pc`.`product_id`) WHERE `pc`.`code` = '" . $this->db->escape($match) . "' AND `pc`.`value` IN (" . $in . ")";
		}

		$found = [];

		foreach ($this->db->query($sql)->rows as $row) {
			$found[fc_strtolower((string)$row['value'])][(int)$row['product_id']] = $row;
		}

		$key = $match == 'model' ? 'model' : 'product_code';

		return array_map(static function (array $rows) use ($key): array {
			if (count($rows) > 1) {
				// Without the variants that only have it from one of these main products
				$rows = array_filter($rows, static fn (array $row): bool => !$row['master_id'] || !isset($rows[$row['master_id']]) || !empty(((array)json_decode($row['override'] ?: '[]', true))[$key]));
			}

			return array_map('intval', array_keys($rows));
		}, $found);
	}

	/**
	 * What is wrong with a change, before it is saved
	 *
	 * @param array<string, mixed> $state from read(), or nothing for a new product
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, array<int, mixed>> field => [code, more], such as ['model' => ['length', 1, 64]]
	 */
	public function check(array $state, array $data): array {
		$errors = [];
		$new = !$state;
		$master_id = (int)($state['master_id'] ?? $data['master_id'] ?? 0);

		if ($new && !$master_id) {
			$data += ['model' => ''];
		}

		foreach (self::COLUMNS as $name => $type) {
			if (!array_key_exists($name, $data)) {
				continue;
			}

			$value = $data[$name];

			// It has this already: whatever it is, it is not this change that is wrong
			if ($state && (string)$value === (string)$state[$name] || ($type[0] != 'text' && $type[0] != 'date' && $state && is_numeric($value) && self::column($name, $value) === $state[$name])) {
				continue;
			}

			if ($type[0] == 'text' && fc_strlen(self::plain((string)$value)) > $type[1]) {
				$errors[$name] = ['length', $name == 'model' ? 1 : 0, $type[1]];
			} elseif ($type[0] == 'number' && (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value >= 10 ** (15 - $type[1]))) {
				$errors[$name] = ['number'];
			} elseif ($type[0] == 'int' && (!is_numeric($value) || abs((float)$value) > 2147483647 || floor((float)$value) != (float)$value)) {
				$errors[$name] = ['whole'];
			} elseif ($type[0] == 'date' && (string)$value !== '' && $value !== '0000-00-00' && !self::isDate((string)$value)) {
				$errors[$name] = ['date'];
			}
		}

		if (isset($data['model']) && trim(self::plain((string)$data['model'])) === '') {
			$errors['model'] = ['length', 1, 64];
		}

		$contents = array_intersect_key($data, ['contents' => 0, 'contents_unit' => '']);

		if ($contents && !isset($errors['contents'])) {
			$contents += array_intersect_key($state, ['contents' => 0, 'contents_unit' => '']) + ['contents' => 0, 'contents_unit' => ''];

			if ($contents['contents_unit'] !== '' && !isset(UnitPrice::UNITS[$contents['contents_unit']]) || (float)$contents['contents'] > 0 && $contents['contents_unit'] === '') {
				$errors['contents_unit'] = ['unit', implode(', ', array_keys(UnitPrice::UNITS))];
			}
		}

		foreach (['manufacturer_id' => 'manufacturer', 'tax_class_id' => 'tax_class', 'stock_status_id' => 'stock_status', 'weight_class_id' => 'weight_class', 'length_class_id' => 'length_class'] as $name => $table) {
			if (!empty($data[$name]) && !isset($errors[$name]) && (int)$data[$name] !== ($state[$name] ?? 0) && !$this->exists($table, (int)$data[$name])) {
				$errors[$name] = ['unknown', (string)$data[$name]];
			}
		}

		$names = 0;

		foreach ($data['product_description'] ?? [] as $language_id => $texts) {
			foreach (array_intersect_key($texts, self::TEXTS) as $key => $value) {
				$length = fc_strlen(self::plain((string)$value));

				if ($key == 'name' && $length) {
					$names++;
				}

				if ($key == 'name' && !$length || self::TEXTS[$key] && $length > self::TEXTS[$key]) {
					$errors['product_description.' . $language_id . '.' . $key] = ['length', $key == 'name' ? 1 : 0, self::TEXTS[$key] ?: 65535];
				}
			}
		}

		if ($new && !$master_id && !$names && !array_filter(array_keys($errors), static fn (string $key): bool => str_starts_with($key, 'product_description'))) {
			$errors['product_description'] = ['name'];
		}

		foreach ($data['product_code'] ?? [] as $code => $value) {
			$identifier = $this->identifiers()[$code] ?? null;

			if (!$identifier) {
				$errors['product_code.' . $code] = ['unknown', (string)$code];
			} elseif (fc_strlen(self::plain((string)$value)) > 255) {
				$errors['product_code.' . $code] = ['length', 0, 255];
			} elseif ((string)$value !== '' && $identifier['validation'] && !fc_validate_regex((string)$value, (string)$identifier['validation'])) {
				$errors['product_code.' . $code] = ['code'];
			}
		}

		foreach (['product_category' => 'category', 'product_store' => 'store', 'product_filter' => 'filter', 'product_download' => 'download'] as $part => $table) {
			foreach (array_diff($data[$part] ?? [], $state[$part] ?? []) as $id) {
				if (!($part == 'product_store' && !$id) && !$this->exists($table, (int)$id)) {
					$errors[$part] = ['unknown', (string)$id];
				}
			}
		}

		$related = array_diff(array_map('intval', $data['product_related'] ?? []), $state['product_related'] ?? []);

		if ($related) {
			$unknown = array_diff($related, array_map('intval', array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(',', $related) . ")")->rows, 'product_id')));

			if ($unknown) {
				$errors['product_related'] = ['unknown', (string)reset($unknown)];
			}
		}

		foreach (array_keys($data['product_attribute'] ?? []) as $attribute_id) {
			if (!$this->exists('attribute', (int)$attribute_id)) {
				$errors['product_attribute'] = ['unknown', (string)$attribute_id];
			}
		}

		foreach (self::discounts($data['product_discount'] ?? []) as $row) {
			if (!$this->exists('customer_group', $row['customer_group_id'])) {
				$errors['product_discount'] = ['group', (string)$row['customer_group_id']];
			} elseif ((float)$row['price'] < 0 || (float)$row['price'] >= 10 ** 11 || ($row['type'] == 'P' && (float)$row['price'] > 100) || $row['quantity'] < 1 || $row['quantity'] > 2147483647 || abs($row['priority']) > 2147483647) {
				$errors['product_discount'] = ['number'];
			}
		}

		foreach ($data['product_discount'] ?? [] as $row) {
			foreach (['date_start', 'date_end'] as $key) {
				if (!in_array((string)($row[$key] ?? ''), ['', '0000-00-00'], true) && !self::isDate((string)$row[$key])) {
					$errors['product_discount'] = ['date'];
				}
			}
		}

		foreach (['product_option', 'product_safety'] as $part) {
			if ($master_id && !empty($data[$part])) {
				$errors[$part] = ['main'];
			}
		}

		if (isset($data['product_option']) && !isset($errors['product_option'])) {
			$errors += $this->checkOptions($state, $data['product_option']);
		}

		if (isset($data['variant'])) {
			$errors += $master_id ? $this->checkVariant((int)($state['product_id'] ?? 0), $master_id, $data['variant']) : ['variant' => ['variant']];
		}

		foreach ($data['product_seo_url'] ?? [] as $store_id => $languages) {
			foreach ($languages as $language_id => $keyword) {
				$keyword = (string)$keyword;
				$field = 'product_seo_url.' . $store_id . '.' . $language_id;

				if ($keyword === '') {
					continue;
				}

				if ($store_id && !$this->exists('store', (int)$store_id)) {
					$errors[$field] = ['unknown', (string)$store_id];
				} elseif (!fc_validate_length($keyword, 1, 64) || !fc_validate_path($keyword)) {
					$errors[$field] = ['address'];
				} elseif (($state['product_seo_url'][$store_id][$language_id] ?? '') !== $keyword && $this->addressUsed($keyword, (int)$store_id, (int)($state['product_id'] ?? 0))) {
					$errors[$field] = ['used', $keyword];
				}
			}
		}

		return $errors;
	}

	/**
	 * @param array<string, mixed>             $state
	 * @param array<int, array<string, mixed>> $options
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private function checkOptions(array $state, array $options): array {
		$numbers = [];
		$have = array_merge([], ...array_column($state['product_option'] ?? [], 'product_option_value'));

		foreach ($options as $option) {
			$option_id = (int)($option['option_id'] ?? 0);
			$type = $this->optionTypes()[$option_id] ?? '';
			$numbers[] = 'o' . (int)($option['product_option_id'] ?? 0);

			if ($type === '') {
				return ['product_option' => ['unknown', (string)$option_id]];
			}

			// Nothing said about its values: they stay
			if (!isset($option['product_option_value']) && in_array($option_id, array_column($state['product_option'] ?? [], 'option_id'), true)) {
				continue;
			}

			$values = $option['product_option_value'] ?? [];

			if (in_array($type, ['select', 'radio', 'checkbox'], true) && !$values) {
				return ['product_option' => ['values']];
			}

			foreach ($values as $value) {
				if (($this->optionValues()[(int)($value['option_value_id'] ?? 0)] ?? 0) != $option_id) {
					return ['product_option' => ['unknown', (string)($value['option_value_id'] ?? '')]];
				}

				$numbers[] = 'v' . (int)($value['product_option_value_id'] ?? 0);

				foreach (['price' => 10 ** 11, 'weight' => 10 ** 7, 'contents' => 10 ** 11] as $key => $most) {
					if (isset($value[$key]) && (!is_numeric($value[$key]) || (float)$value[$key] < 0 || (float)$value[$key] >= $most)) {
						return ['product_option' => ['number']];
					}
				}

				foreach (['quantity', 'points'] as $key) {
					if (isset($value[$key]) && (!is_numeric($value[$key]) || abs((float)$value[$key]) > 2147483647 || floor((float)$value[$key]) != (float)$value[$key])) {
						return ['product_option' => ['whole']];
					}
				}

				// An amount and its unit, with the one of them that is there already
				if (isset($value['contents']) || isset($value['contents_unit'])) {
					$number = (int)($value['product_option_value_id'] ?? 0);
					$old = array_filter($have, static fn (array $row): bool => $number ? $row['product_option_value_id'] == $number : $row['option_value_id'] == $value['option_value_id']);
					$value += reset($old) ?: self::OPTION_VALUE;

					if ($value['contents_unit'] !== '' ? !isset(UnitPrice::UNITS[$value['contents_unit']]) : (float)$value['contents'] > 0) {
						return ['product_option' => ['unit', implode(', ', array_keys(UnitPrice::UNITS))]];
					}
				}
			}
		}

		foreach (array_count_values(array_diff($numbers, ['o0', 'v0'])) as $number => $count) {
			if ($count > 1) {
				return ['product_option' => ['twice', substr($number, 1)]];
			}
		}

		// A value that a variant is made of has to stay
		if ($gone = $this->needed($state, $options)) {
			return ['product_option' => ['in_use', self::plain((string)reset($gone))]];
		}

		return [];
	}

	/**
	 * What variants are made of and these options do not have
	 *
	 * @param array<string, mixed>             $state   of the main product
	 * @param array<int, array<string, mixed>> $options
	 *
	 * @return array<string, string> o and product_option_id, or v and product_option_value_id => model of a variant that needs it
	 */
	private function needed(array $state, array $options): array {
		return empty($state['product_option']) ? [] : $this->users((int)$state['product_id'], array_diff(self::numbers($state['product_option']), self::numbers($this->merge($state['product_option'], $options))));
	}

	/**
	 * Which of these numbers variants are made of
	 *
	 * @param int                $product_id of the main product
	 * @param array<int, string> $gone       from numbers()
	 *
	 * @return array<string, string> number => model of a variant that needs it
	 */
	private function users(int $product_id, array $gone): array {
		$needed = [];

		if ($gone) {
			foreach ($this->db->query("SELECT `model`, `variant` FROM `" . DB_PREFIX . "product` WHERE `master_id` = '" . $product_id . "' ORDER BY `product_id` LOCK IN SHARE MODE")->rows as $row) {
				foreach ((array)json_decode($row['variant'] ?: '[]', true) as $product_option_id => $values) {
					foreach (['o' . $product_option_id, ...array_map(static fn (mixed $value): string => 'v' . (is_scalar($value) ? $value : ''), (array)$values)] as $number) {
						if (in_array($number, $gone, true)) {
							$needed[$number] ??= (string)$row['model'];
						}
					}
				}
			}
		}

		return $needed;
	}

	/**
	 * Options of the product form with the numbers they have already: one that was taken away and chosen again is the same one
	 *
	 * @param int                              $product_id
	 * @param array<int, array<string, mixed>> $options    as the form sends them
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} the options, and models of variants that are made of one that
	 *                                                                           is not there any more
	 */
	public function numbered(int $product_id, array $options): array {
		$have = $this->read([$product_id], ['product_option'])[$product_id]['product_option'] ?? [];

		$number = static function (array $rows, array $have, string $key, string $name): array {
			// Those that were not sent
			$left = array_column(array_filter($have, static fn (array $row): bool => !in_array($row[$key], array_map('intval', array_column($rows, $key)), true)), $key, $name);

			foreach ($rows as $i => $row) {
				if (empty($row[$key]) && isset($left[$row[$name] ?? 0])) {
					$rows[$i][$key] = $left[$row[$name]];

					unset($left[$row[$name]]);
				}
			}

			return $rows;
		};

		$options = $number($options, $have, 'product_option_id', 'option_id');
		$values = array_column($have, 'product_option_value', 'product_option_id');

		foreach ($options as $i => $option) {
			if (!empty($option['product_option_value'])) {
				$options[$i]['product_option_value'] = $number($option['product_option_value'], $values[(int)($option['product_option_id'] ?? 0)] ?? [], 'product_option_value_id', 'option_value_id');
			}
		}

		$left = array_map(static fn (array $option): array => ['product_option_id' => (int)($option['product_option_id'] ?? 0), 'product_option_value' => array_map(static fn (array $value): array => ['product_option_value_id' => (int)($value['product_option_value_id'] ?? 0)], $option['product_option_value'] ?? [])], $options);

		return [$options, array_map([self::class, 'plain'], array_values(array_unique($this->users($product_id, array_diff(self::numbers($have), self::numbers($left))))))];
	}

	/**
	 * The same options, and with them what variants are made of. A list that leaves it out does not take it away.
	 *
	 * @param array<string, mixed>             $state   of the main product
	 * @param array<int, array<string, mixed>> $options with option_id and option_value_id
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} the options, and models of variants that needed one
	 */
	public function keep(array $state, array $options): array {
		$needed = $this->needed($state, $options);

		foreach ($needed ? $state['product_option'] : [] as $have) {
			$values = [];

			foreach ($have['product_option_value'] as $value) {
				if (isset($needed['v' . $value['product_option_value_id']])) {
					$values[] = ['product_option_value_id' => $value['product_option_value_id'], 'option_value_id' => $value['option_value_id']];
				}
			}

			if (!$values && !isset($needed['o' . $have['product_option_id']])) {
				continue;
			}

			$place = array_search($have['option_id'], array_column($options, 'option_id'));

			if ($place === false) {
				$options[] = ['product_option_id' => $have['product_option_id'], 'option_id' => $have['option_id'], 'product_option_value' => $values];
			} else {
				$options[$place]['product_option_value'] = [...$options[$place]['product_option_value'] ?? [], ...$values];
			}
		}

		return [$options, array_map([self::class, 'plain'], array_values(array_unique($needed)))];
	}

	/**
	 * @param int                  $product_id 0 for a new one
	 * @param int                  $master_id
	 * @param array<int|string, mixed> $variant
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private function checkVariant(int $product_id, int $master_id, array $variant): array {
		$master = $this->read([$master_id], ['product_option'])[$master_id] ?? [];

		if (!$master || $master['master_id']) {
			return ['master_id' => ['unknown', (string)$master_id]];
		}

		$options = array_column($master['product_option'], null, 'product_option_id');

		foreach ($variant as $product_option_id => $values) {
			if (!isset($options[$product_option_id])) {
				return ['variant' => ['unknown', (string)$product_option_id]];
			}

			$known = array_column($options[$product_option_id]['product_option_value'], 'product_option_value_id');

			foreach (in_array($options[$product_option_id]['type'], ['select', 'radio', 'checkbox'], true) ? (array)$values : [] as $value) {
				if (!in_array((int)$value, $known, true)) {
					return ['variant' => ['unknown', is_scalar($value) ? (string)$value : '']];
				}
			}
		}

		if (!array_filter($variant)) {
			return ['variant' => ['values']];
		}

		foreach ($this->db->query("SELECT `product_id`, `model`, `variant` FROM `" . DB_PREFIX . "product` WHERE `master_id` = '" . $master_id . "' AND `product_id` != '" . $product_id . "'")->rows as $row) {
			if (self::variant((array)json_decode($row['variant'] ?: '[]', true)) == self::variant($variant)) {
				return ['variant' => ['same', self::plain($row['model'])]];
			}
		}

		return [];
	}

	/**
	 * What will change, for the products that are asked for and for the variants that follow them
	 *
	 * @param array<int, array<string, mixed>> $changes
	 * @param array<string, mixed>             $option
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function plan(array $changes, array $option): array {
		$lock = !empty($option['lock']);
		$raw = !empty($option['raw']);
		$parts = array_keys(array_merge([], ...array_values($changes)));

		$states = $this->overlay($this->read(array_keys($changes), $parts, $lock), $option);

		$plan = [];
		$masters = [];

		foreach ($changes as $product_id => $data) {
			if (!isset($states[$product_id]) || ($states[$product_id]['master_id'] && !$raw)) {
				continue;
			}

			$after = $this->differs($states[$product_id], $data, $raw);

			if ($after) {
				$plan[$product_id] = $this->row($states[$product_id], $after, false);

				if (!$raw && (array_diff_key($after, self::EACH) || isset($after['product_option']))) {
					$masters[$product_id] = $after;
				}
			}
		}

		if ($raw) {
			return $plan;
		}

		return $plan + $this->planVariants($changes, $states, $masters, $option);
	}

	/**
	 * What will change for variants
	 *
	 * @param array<int, array<string, mixed>> $changes
	 * @param array<int, array<string, mixed>> $states  products before the change
	 * @param array<int, array<string, mixed>> $masters what changes on main products
	 * @param array<string, mixed>             $option
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function planVariants(array $changes, array $states, array $masters, array $option): array {
		$lock = !empty($option['lock']);
		$plan = [];

		// The variants of what changed, and those that were asked for
		$variants = array_filter($states, static fn (array $state): bool => (bool)$state['master_id']);

		if ($masters) {
			$follow = array_keys(array_diff_key(array_merge([], ...array_values($masters)), self::EACH));
			$ids = array_map('intval', array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `master_id` IN (" . implode(',', array_keys($masters)) . ")")->rows, 'product_id'));

			if ($ids) {
				$variants += $this->overlay($this->read(array_diff($ids, array_keys($variants)), $follow, $lock), $option);
				$variants = $this->load($variants, $follow);

				ksort($variants);

				// How much is in the package may depend on the size
				if (array_filter($masters, static fn (array $after): bool => isset($after['contents']) || isset($after['contents_unit']) || isset($after['product_option']))) {
					$states = $this->load($states, ['product_option']);
				}
			}
		}

		// A variant that gets something back, or another size, needs its main product
		$back = array_filter($changes, static fn (array $data): bool => !empty($data['follow']) || isset($data['variant']));

		if ($back) {
			$need = array_keys(array_merge([], ...array_values(array_map(static fn (array $data): array => (array)($data['follow'] ?? []), $back))));
			$main = array_diff(array_map(static fn (array $state): int => $state['master_id'], array_intersect_key($variants, $back)), [0]);
			$states += $this->overlay($this->read(array_diff($main, array_keys($states)), [...$need, 'product_option'], $lock), $option);
			$states = $this->load($states, [...$need, 'product_option']);
			$variants = $this->load($variants, $need);
		}

		foreach ($variants as $product_id => $state) {
			$master = $states[$state['master_id']] ?? [];
			$after = isset($masters[$state['master_id']]) ? $this->follow($master, $masters[$state['master_id']], $state) : [];
			$follows = (bool)$after;

			if (isset($changes[$product_id])) {
				$data = $changes[$product_id];
				$now = self::apply($state, $after);

				if (!empty($data['follow'])) {
					$data += $this->back(self::apply($master, $masters[$state['master_id']] ?? []), $now, (array)$data['follow']);
				}

				$own = $this->differs($now, array_diff_key($data, ['follow' => 1, 'product_option' => 1, 'product_safety' => 1, 'override' => 1]), false);

				$override = isset($data['override']) ? (array)$data['override'] : $now['override'];

				$marks = self::mask(empty($option['given']) ? $own : array_diff_key($data, ['follow' => 1, 'override' => 1]));

				// What it was given back is not its own any more
				if (!empty($data['follow'])) {
					$marks = self::without($marks, self::fields((array)$data['follow']));
				}

				// What it is made of now, and nothing of what it was made of before
				if (isset($marks['variant'])) {
					unset($override['variant']);
				}

				$own['override'] = array_replace_recursive($override, $marks);

				// How much is in the package may depend on the size
				if ($master && isset($own['variant']) && empty($own['override']['contents']) && !isset($changes[$product_id]['contents'])) {
					$main = self::apply($master, $masters[$state['master_id']] ?? []);
					$size = self::contents($main, ['variant' => $own['variant'], 'override' => $own['override']]);

					if ($size != self::contents($main, $now) || isset($own['contents']) || isset($own['contents_unit'])) {
						$own = $size + $own;
					}
				}

				$after = $this->differs($state, self::merged($state, $after, $own), true);
			}

			if ($after) {
				$plan[$product_id] = $this->row($state, $after, $follows && !isset($changes[$product_id]));
			}
		}

		return $plan;
	}

	/**
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $after
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $state, array $after, bool $follow): array {
		return ['master_id' => $state['master_id'], 'before' => self::pick($state, $after), 'after' => $after, 'follow' => $follow, 'state' => $state];
	}

	/**
	 * What these products will be given before this change: only for a preview
	 *
	 * @param array<int, array<string, mixed>> $states
	 * @param array<string, mixed>             $option
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function overlay(array $states, array $option): array {
		if ($states && isset($option['overlay'])) {
			foreach ($option['overlay'](array_keys($states)) as $product_id => $list) {
				foreach ($list as $after) {
					// What was not read is not half there either
					$states[$product_id] = self::apply($states[$product_id], array_filter($after, static fn (string $key): bool => isset($states[$product_id][$key]) || !in_array($key, self::PIECES, true), ARRAY_FILTER_USE_KEY));
				}
			}
		}

		return $states;
	}

	/**
	 * What a variant gets when its main product changes: everything that is not its own
	 *
	 * @param array<string, mixed> $master before the change
	 * @param array<string, mixed> $after  what changes on it
	 * @param array<string, mixed> $state  the variant
	 *
	 * @return array<string, mixed>
	 */
	private function follow(array $master, array $after, array $state): array {
		$override = $state['override'];
		$data = [];

		// One that somebody switched off while the main product was on stays off
		if (isset($after['status']) && !$after['status'] && !$state['status'] && empty($override['status'])) {
			$override['status'] = 1;

			$data['override'] = $override;
		}

		foreach (array_diff_key($after, self::EACH, ['contents' => 1, 'contents_unit' => 1]) as $key => $value) {
			if ($key == 'product_description') {
				foreach ($value as $language_id => $texts) {
					$texts = array_diff_key($texts, (array)($override['product_description'][$language_id] ?? []));

					if ($texts) {
						$data[$key][$language_id] = $texts;
					}
				}
			} elseif (empty($override[$key])) {
				$data[$key] = $value;
			}
		}

		if (empty($override['contents']) && (isset($after['contents']) || isset($after['contents_unit']) || isset($after['product_option']))) {
			$was = self::contents($master, $state);
			$now = self::contents(self::apply($master, $after), $state);

			if ($was != $now) {
				$data += $now;
			}
		}

		return $this->differs($state, $data, true);
	}

	/**
	 * What a variant gets when it follows its main product again
	 *
	 * @param array<string, mixed> $master
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $fields
	 *
	 * @return array<string, mixed>
	 */
	private function back(array $master, array $state, array $fields): array {
		$fields = self::fields($fields);

		if (isset($fields['manufacturer_id'])) {
			$fields['manufacturer'] = 1;
		}

		$data = array_intersect_key($master, array_diff_key($fields, self::EACH, ['contents' => 1, 'contents_unit' => 1, 'product_description' => 1]));

		if (isset($fields['contents'])) {
			$data += self::contents($master, $state);
		}

		foreach (isset($fields['product_description']) && is_array($fields['product_description']) ? $fields['product_description'] : [] as $language_id => $keys) {
			$data['product_description'][$language_id] = array_intersect_key($master['product_description'][$language_id] ?? [], $keys);
		}

		// Attributes that only the variant has
		if (isset($data['product_attribute'])) {
			$data['product_attribute'] += array_fill_keys(array_keys($state['product_attribute'] ?? []), null);
		}

		$data['override'] = self::without($state['override'], $fields);

		return $data;
	}

	/**
	 * What a variant has when these fields are not its own any more
	 *
	 * @param array<string, mixed> $state  the variant, from read()
	 * @param array<string, mixed> $fields such as ['price' => 1]
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} the fields, and the main product
	 */
	public function inherited(array $state, array $fields): array {
		$fields = isset($fields['manufacturer']) ? $fields + ['manufacturer_id' => 1] : $fields;
		$need = array_keys($fields);
		$master = $this->read([$state['master_id']], [...$need, 'product_option'], true)[$state['master_id']] ?? [];

		return [$master ? array_diff_key($this->back($master, $this->load([$state['product_id'] => $state], $need)[$state['product_id']], $fields), ['override' => 1]) : [], $master];
	}

	/**
	 * How much is in the package of a variant: that of its size when it has one, or that of the main product
	 *
	 * @param array<string, mixed> $master with product_option
	 * @param array<string, mixed> $state
	 *
	 * @return array<string, mixed>
	 */
	private static function contents(array $master, array $state): array {
		$variant = array_filter(array_intersect_key($state['variant'], (array)($state['override']['variant'] ?? [])));

		foreach ($variant as $product_option_id => $values) {
			foreach ($master['product_option'] ?? [] as $option) {
				foreach ($option['product_option_id'] == $product_option_id ? $option['product_option_value'] : [] as $value) {
					if ((float)$value['contents'] > 0 && in_array($value['product_option_value_id'], array_map('intval', array_filter((array)$values, 'is_scalar')), true)) {
						return ['contents' => $value['contents'], 'contents_unit' => $value['contents_unit']];
					}
				}
			}
		}

		return ['contents' => $master['contents'], 'contents_unit' => $master['contents_unit']];
	}

	/**
	 * Only what is not the same already
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $data
	 * @param bool                 $raw   take the values as they are, add nothing
	 *
	 * @return array<string, mixed>
	 */
	private function differs(array $state, array $data, bool $raw): array {
		$after = [];

		foreach ($data as $key => $value) {
			if (isset(self::COLUMNS[$key])) {
				$value = self::column($key, $value);

				if (self::COLUMNS[$key][0] == 'text' ? self::plain($value) !== self::plain($state[$key]) : $value !== $state[$key]) {
					$after[$key] = $value;
				}
			} elseif (isset(self::LISTS[$key])) {
				$value = array_values(array_unique(array_map('intval', (array)$value)));

				sort($value);

				// A product is not related to itself
				if ($key == 'product_related') {
					$value = array_values(array_diff($value, [$state['product_id']]));
				}

				if ($value !== $state[$key]) {
					$after[$key] = $value;
				}
			} elseif ($key == 'product_description') {
				foreach ($value as $language_id => $texts) {
					$have = $state[$key][$language_id] ?? array_fill_keys(array_keys(self::TEXTS), '');
					$texts = array_map('strval', array_intersect_key($texts, self::TEXTS));
					$texts = array_filter($texts, static fn (string $text, string $name): bool => self::plain($text) !== self::plain($have[$name]), ARRAY_FILTER_USE_BOTH);

					if ($texts && !$raw && ($texts['meta_title'] ?? $have['meta_title']) === '' && ($texts['name'] ?? $have['name']) !== '') {
						$texts['meta_title'] = $texts['name'] ?? $have['name'];
					}

					if ($texts) {
						$after[$key][$language_id] = $texts;
					}
				}
			} elseif ($key == 'product_code') {
				foreach ($value as $code => $text) {
					if (self::plain((string)$text) !== self::plain($state[$key][$code] ?? '')) {
						$after[$key][$code] = (string)$text;
					}
				}
			} elseif ($key == 'product_image') {
				$value = array_values(array_filter(array_map('strval', (array)$value), static fn (string $image): bool => $image !== ''));

				if (array_map([self::class, 'plain'], $value) !== array_map([self::class, 'plain'], $state[$key])) {
					$after[$key] = $value;
				}
			} elseif ($key == 'product_attribute') {
				foreach ($value as $attribute_id => $texts) {
					$have = $state[$key][$attribute_id] ?? null;

					if ($texts !== null) {
						$texts = array_map('strval', $texts) + ($have ?? []);

						// In a language that was not said it is better than nothing
						if (!$raw && $have === null) {
							$texts += array_fill_keys($this->languages(), reset($texts));
						}

						$texts = array_filter($texts, static fn (string $text): bool => $text !== '') ? $texts : null;
					}

					if (($texts === null) !== ($have === null) || ($texts !== null && self::flat($texts) !== self::flat($have))) {
						$after[$key][$attribute_id] = $texts;
					}
				}
			} elseif ($key == 'product_discount') {
				$value = self::discounts($value);

				if ($value !== $state[$key]) {
					$after[$key] = $value;
				}
			} elseif ($key == 'product_option') {
				$value = $this->merge($state[$key], $value, $raw);

				if (self::sorted($value) !== self::sorted($state[$key])) {
					$after[$key] = $value;
				}
			} elseif ($key == 'product_seo_url') {
				foreach ($value as $store_id => $languages) {
					foreach ($languages as $language_id => $keyword) {
						if ((string)$keyword !== ($state[$key][$store_id][$language_id] ?? '')) {
							$after[$key][$store_id][$language_id] = (string)$keyword;
						}
					}
				}
			} elseif ($key == 'product_safety') {
				foreach (array_intersect_key($value, $state[$key]) as $name => $entry) {
					if ($name == 'description') {
						$entry = array_replace_recursive($state[$key][$name], (array)$entry);
					}

					$entry = $raw ? $entry : ProductSafety::value($name, $entry);

					if (self::flat($entry) !== self::flat($state[$key][$name])) {
						$after[$key][$name] = $entry;
					}
				}
			} elseif ($key == 'variant') {
				if (self::variant((array)$value) != self::variant($state[$key])) {
					$after[$key] = (array)$value;
				}
			} elseif ($key == 'override') {
				if (self::sortedKeys(self::own((array)$value)) !== self::sortedKeys($state[$key])) {
					$after[$key] = (array)$value;
				}
			}
		}

		return $after;
	}

	/**
	 * A product with a change
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $after
	 *
	 * @return array<string, mixed>
	 */
	public static function apply(array $state, array $after): array {
		return self::merged($state, $after) + $state;
	}

	/**
	 * Several changes of a product, as one. Values that are kept by language, code and the like are put together.
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> ...$changes
	 *
	 * @return array<string, mixed>
	 */
	private static function merged(array $state, array ...$changes): array {
		$data = [];

		foreach ($changes as $after) {
			foreach ($after as $key => $value) {
				if ($key == 'product_description' || $key == 'product_seo_url') {
					$data[$key] = array_replace_recursive($data[$key] ?? $state[$key] ?? [], $value);
				} elseif ($key == 'product_code' || $key == 'product_attribute' || $key == 'product_safety') {
					$data[$key] = array_replace($data[$key] ?? $state[$key] ?? [], $value);
				} else {
					$data[$key] = $value;
				}
			}
		}

		return $data;
	}

	/**
	 * The values that a change replaces, in the same form: '' or null for what was not there
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $after
	 *
	 * @return array<string, mixed>
	 */
	public static function pick(array $state, array $after): array {
		$before = [];

		foreach ($after as $key => $value) {
			if ($key == 'product_description' || $key == 'product_seo_url') {
				foreach ($value as $id => $entries) {
					foreach (array_keys($entries) as $name) {
						$before[$key][$id][$name] = $state[$key][$id][$name] ?? '';
					}
				}
			} elseif ($key == 'product_code' || $key == 'product_attribute' || $key == 'product_safety') {
				foreach (array_keys($value) as $name) {
					$before[$key][$name] = $state[$key][$name] ?? ($key == 'product_attribute' ? null : '');
				}
			} else {
				$before[$key] = $state[$key] ?? null;
			}
		}

		return $before;
	}

	/**
	 * Save what changes of one product
	 *
	 * @param int                  $product_id
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $after
	 *
	 * @return array<string, mixed> with the numbers of new options
	 */
	private function write(int $product_id, array $state, array $after): array {
		$set = [];

		foreach ($after as $key => $value) {
			if (isset(self::COLUMNS[$key])) {
				$set[] = "`" . $key . "` = '" . $this->db->escape((string)$value) . "'";
			} elseif ($key == 'variant' || $key == 'override') {
				$set[] = "`" . $key . "` = '" . $this->db->escape($value ? (string)json_encode($value) : '') . "'";
			} elseif ($key == 'product_related') {
				$this->writeRelated($product_id, $state[$key], $value);
			} elseif (isset(self::LISTS[$key])) {
				[$table, $column] = self::LISTS[$key];

				$gone = array_diff($state[$key], $value);
				$new = array_diff($value, $state[$key]);

				if ($gone) {
					$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "` WHERE `product_id` = '" . $product_id . "' AND `" . $column . "` IN (" . implode(',', $gone) . ")");
				}

				if ($new) {
					$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . $table . "` (`product_id`, `" . $column . "`) VALUES " . implode(', ', array_map(static fn (int $id): string => "('" . $product_id . "', '" . $id . "')", $new)));
				}
			} elseif ($key == 'product_description') {
				foreach ($value as $language_id => $texts) {
					$columns = implode(', ', array_map(fn (string $name, string $text): string => "`" . $name . "` = '" . $this->db->escape($text) . "'", array_keys($texts), $texts));

					if (isset($state[$key][$language_id])) {
						$this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET " . $columns . " WHERE `product_id` = '" . $product_id . "' AND `language_id` = '" . (int)$language_id . "'");
					} else {
						$columns = implode(', ', array_map(fn (string $name): string => "`" . $name . "` = '" . $this->db->escape($texts[$name] ?? '') . "'", array_keys(self::TEXTS)));

						$this->db->query("INSERT INTO `" . DB_PREFIX . "product_description` SET `product_id` = '" . $product_id . "', `language_id` = '" . (int)$language_id . "', " . $columns);
					}
				}
			} elseif ($key == 'product_code') {
				foreach ($value as $code => $text) {
					$this->db->query("DELETE FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = '" . $product_id . "' AND `code` = '" . $this->db->escape((string)$code) . "'");

					if ($text !== '') {
						$this->db->query("INSERT INTO `" . DB_PREFIX . "product_code` SET `product_id` = '" . $product_id . "', `code` = '" . $this->db->escape((string)$code) . "', `value` = '" . $this->db->escape($text) . "'");
					}
				}
			} elseif ($key == 'product_image') {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "product_image` WHERE `product_id` = '" . $product_id . "'");

				foreach ($value as $i => $image) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_image` SET `product_id` = '" . $product_id . "', `image` = '" . $this->db->escape($image) . "', `sort_order` = '" . (int)$i . "'");
				}
			} elseif ($key == 'product_attribute') {
				foreach ($value as $attribute_id => $texts) {
					$this->db->query("DELETE FROM `" . DB_PREFIX . "product_attribute` WHERE `product_id` = '" . $product_id . "' AND `attribute_id` = '" . (int)$attribute_id . "'");

					foreach ($texts ?? [] as $language_id => $text) {
						$this->db->query("INSERT INTO `" . DB_PREFIX . "product_attribute` SET `product_id` = '" . $product_id . "', `attribute_id` = '" . (int)$attribute_id . "', `language_id` = '" . (int)$language_id . "', `text` = '" . $this->db->escape($text) . "'");
					}
				}
			} elseif ($key == 'product_discount') {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` = '" . $product_id . "' AND `campaign_id` = '0'");

				foreach ($value as $row) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_discount` SET `product_id` = '" . $product_id . "', " . $this->set($row));
				}
			} elseif ($key == 'product_option') {
				$after[$key] = $this->writeOptions($product_id, $state[$key], $value);
			} elseif ($key == 'product_seo_url') {
				$this->writeAddress($product_id, $value);
			} elseif ($key == 'product_safety') {
				(new ProductSafety($this->registry))->save($product_id, $value);
			}
		}

		$set[] = "`date_modified` = NOW()";

		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET " . implode(', ', $set) . " WHERE `product_id` = '" . $product_id . "'");

		return $after;
	}

	/**
	 * Two products are related to each other, in both directions
	 *
	 * @param int             $product_id
	 * @param array<int, int> $have
	 * @param array<int, int> $value
	 *
	 * @return void
	 */
	private function writeRelated(int $product_id, array $have, array $value): void {
		$gone = array_diff($have, $value);
		$new = array_diff($value, $have);

		if ($gone) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_related` WHERE (`product_id` = '" . $product_id . "' AND `related_id` IN (" . implode(',', $gone) . ")) OR (`related_id` = '" . $product_id . "' AND `product_id` IN (" . implode(',', $gone) . "))");
		}

		foreach ($new as $related_id) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "product_related` (`product_id`, `related_id`) VALUES ('" . $product_id . "', '" . $related_id . "'), ('" . $related_id . "', '" . $product_id . "')");
		}

		$this->others([...$gone, ...$new]);
	}

	/**
	 * Products that another one is related to, or not any more: they changed too
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return void
	 */
	private function others(array $product_ids): void {
		if ($product_ids) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `date_modified` = NOW() WHERE `product_id` IN (" . implode(',', $product_ids) . ")");
		}

		foreach ($product_ids as $product_id) {
			$this->saved($product_id, 'change', ['product_related']);
		}
	}

	/**
	 * Options and their values keep their numbers: carts, orders and variants name them
	 *
	 * @param int                              $product_id
	 * @param array<int, array<string, mixed>> $have
	 * @param array<int, array<string, mixed>> $options
	 *
	 * @return array<int, array<string, mixed>> with the numbers of the new ones
	 */
	private function writeOptions(int $product_id, array $have, array $options): array {
		$old = array_column($have, null, 'product_option_id');
		$old_values = array_column(array_merge([], ...array_column($have, 'product_option_value')), null, 'product_option_value_id');

		foreach ($options as $key => $option) {
			$product_option_id = $option['product_option_id'];

			$columns = $this->set(array_intersect_key($option, ['option_id' => 0, 'value' => '', 'required' => 0]));

			if (isset($old[$product_option_id])) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_option` SET " . $columns . " WHERE `product_option_id` = '" . $product_option_id . "'");

				unset($old[$product_option_id]);
			} else {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_option` SET " . ($product_option_id ? "`product_option_id` = '" . $product_option_id . "', " : "") . "`product_id` = '" . $product_id . "', " . $columns);

				$product_option_id = $options[$key]['product_option_id'] = $product_option_id ?: $this->db->getLastId();
			}

			foreach ($option['product_option_value'] as $value_key => $value) {
				$product_option_value_id = $value['product_option_value_id'];

				$columns = "`product_option_id` = '" . $product_option_id . "', `option_id` = '" . $option['option_id'] . "', " . $this->set(array_diff_key($value, ['product_option_value_id' => 0]));

				if (isset($old_values[$product_option_value_id])) {
					// Only what is different: an order may have taken some of the stock a moment ago
					if ($different = array_diff_assoc($value, $old_values[$product_option_value_id])) {
						$this->db->query("UPDATE `" . DB_PREFIX . "product_option_value` SET " . $this->set($different) . " WHERE `product_option_value_id` = '" . $product_option_value_id . "'");
					}

					unset($old_values[$product_option_value_id]);
				} else {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_option_value` SET " . ($product_option_value_id ? "`product_option_value_id` = '" . $product_option_value_id . "', " : "") . "`product_id` = '" . $product_id . "', " . $columns);

					$options[$key]['product_option_value'][$value_key]['product_option_value_id'] = $product_option_value_id ?: $this->db->getLastId();
				}
			}
		}

		if ($old) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_option` WHERE `product_option_id` IN (" . implode(',', array_keys($old)) . ")");
		}

		if ($old_values) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_option_value` WHERE `product_option_value_id` IN (" . implode(',', array_keys($old_values)) . ")");
		}

		return $options;
	}

	/**
	 * Page addresses. An old one still leads to the page, see the model design/seo_url.
	 *
	 * @param int                            $product_id
	 * @param array<int, array<int, string>> $value
	 *
	 * @return void
	 */
	private function writeAddress(int $product_id, array $value): void {
		$this->registry->get('load')->model('design/seo_url');

		$model = $this->registry->get('model_design_seo_url');

		$have = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'product_id' AND `value` = '" . $product_id . "'")->rows as $row) {
			$have[(int)$row['store_id']][(int)$row['language_id']][] = $row;
		}

		foreach ($value as $store_id => $languages) {
			foreach ($languages as $language_id => $keyword) {
				$rows = $have[$store_id][$language_id] ?? [];

				foreach ($rows as $i => $row) {
					if ($keyword === '' || $i) {
						$model->deleteSeoUrl((int)$row['seo_url_id']);
					} else {
						$model->editSeoUrl((int)$row['seo_url_id'], 'product_id', (string)$product_id, $keyword, (int)$store_id, (int)$language_id, (int)$row['sort_order']);
					}
				}

				if (!$rows && $keyword !== '') {
					$model->addSeoUrl('product_id', (string)$product_id, $keyword, (int)$store_id, (int)$language_id);
				}
			}
		}
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return string `column` = 'value', ...
	 */
	private function set(array $row): string {
		return implode(', ', array_map(fn (string $name, mixed $value): string => "`" . $name . "` = '" . $this->db->escape((string)$value) . "'", array_keys($row), $row));
	}

	/**
	 * Options of products, with all their values
	 *
	 * @param string $in SQL condition
	 *
	 * @return array<int, array<int, array<string, mixed>>> by product_id
	 */
	private function options(string $in): array {
		$values = [];

		foreach ($this->db->query("SELECT `pov`.* FROM `" . DB_PREFIX . "product_option_value` `pov` LEFT JOIN `" . DB_PREFIX . "option_value` `ov` ON (`ov`.`option_value_id` = `pov`.`option_value_id`) WHERE `pov`." . $in . " ORDER BY `ov`.`sort_order`, `pov`.`product_option_value_id`")->rows as $row) {
			$values[$row['product_option_id']][] = ['product_option_value_id' => (int)$row['product_option_value_id'], 'option_value_id' => (int)$row['option_value_id']] + self::optionValue($row);
		}

		$options = [];

		foreach ($this->db->query("SELECT `po`.*, `o`.`type` FROM `" . DB_PREFIX . "product_option` `po` LEFT JOIN `" . DB_PREFIX . "option` `o` ON (`o`.`option_id` = `po`.`option_id`) WHERE `po`." . $in . " ORDER BY `o`.`sort_order`, `po`.`product_option_id`")->rows as $row) {
			$options[$row['product_id']][] = [
				'product_option_id'    => (int)$row['product_option_id'],
				'option_id'            => (int)$row['option_id'],
				'type'                 => (string)$row['type'],
				'value'                => (string)$row['value'],
				'required'             => (int)$row['required'],
				'product_option_value' => $values[$row['product_option_id']] ?? []
			];
		}

		return $options;
	}

	/**
	 * The options that a product will have: what is there already keeps its number, and what is not said about it
	 *
	 * @param array<int, array<string, mixed>> $have
	 * @param array<int, array<string, mixed>> $options
	 * @param bool                             $raw     bring back numbers that are gone
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function merge(array $have, array $options, bool $raw = false): array {
		// By its number, or else the same option
		$find = static function (array &$rows, array $wanted) use ($raw): array {
			foreach ($raw ? array_slice($wanted, 0, 1) : array_filter($wanted) as $column => $value) {
				foreach ($rows as $key => $row) {
					// A number never gets another meaning: carts, orders and variants name it
					if ($row[$column] == $value && ($raw || !end($wanted) || $row[array_key_last($wanted)] == end($wanted))) {
						unset($rows[$key]);

						return $row;
					}
				}
			}

			return [];
		};

		$merged = [];

		foreach ($options as $option) {
			$option_id = (int)($option['option_id'] ?? 0);
			$number = (int)($option['product_option_id'] ?? 0);
			$old = $find($have, ['product_option_id' => $number, 'option_id' => $option_id]);

			$row = [
				'product_option_id'    => (int)($old['product_option_id'] ?? ($raw ? $number : 0)),
				'option_id'            => $option_id ?: (int)($old['option_id'] ?? 0),
				'type'                 => '',
				'value'                => (string)($option['value'] ?? $old['value'] ?? ''),
				'required'             => (int)(bool)($option['required'] ?? $old['required'] ?? 0),
				'product_option_value' => []
			];

			$row['type'] = $this->optionTypes()[$row['option_id']] ?? '';

			$left = $old['product_option_value'] ?? [];

			// Nothing said about its values: they stay
			foreach ($option['product_option_value'] ?? $left as $value) {
				$number = (int)($value['product_option_value_id'] ?? 0);
				$old_value = $find($left, ['product_option_value_id' => $number, 'option_value_id' => (int)($value['option_value_id'] ?? 0)]);

				$row['product_option_value'][] = [
					'product_option_value_id' => (int)($old_value['product_option_value_id'] ?? ($raw ? $number : 0)),
					'option_value_id'         => (int)($value['option_value_id'] ?? $old_value['option_value_id'] ?? 0)
				] + self::optionValue($value + $old_value + self::OPTION_VALUE);
			}

			$merged[] = $row;
		}

		return $merged;
	}

	/**
	 * @param array<string, mixed> $value
	 *
	 * @return array<string, mixed>
	 */
	private static function optionValue(array $value): array {
		[$contents, $unit] = UnitPrice::clean((float)$value['contents'], (string)$value['contents_unit']);

		return [
			'quantity'      => (int)$value['quantity'],
			'subtract'      => (int)(bool)$value['subtract'],
			'price'         => self::decimal($value['price'], 4),
			'price_prefix'  => $value['price_prefix'] == '-' ? '-' : '+',
			'points'        => (int)$value['points'],
			'points_prefix' => $value['points_prefix'] == '-' ? '-' : '+',
			'weight'        => self::decimal($value['weight'], 8),
			'weight_prefix' => $value['weight_prefix'] == '-' ? '-' : '+',
			'contents'      => self::decimal($contents, 4),
			'contents_unit' => $unit
		];
	}

	/**
	 * Sale prices and discounts, always in the same order
	 *
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function discounts(array $rows): array {
		$discounts = [];

		foreach ($rows as $row) {
			$row += self::DISCOUNT;

			$discounts[] = [
				'customer_group_id' => (int)$row['customer_group_id'],
				'quantity'          => (int)$row['quantity'],
				'priority'          => (int)$row['priority'],
				'price'             => self::decimal($row['price'], 4),
				'type'              => in_array($row['type'], ['F', 'S', 'P'], true) ? $row['type'] : 'F',
				'special'           => (int)(bool)$row['special'],
				'date_start'        => self::date($row['date_start']),
				'date_end'          => self::date($row['date_end'])
			];
		}

		sort($discounts);

		return $discounts;
	}

	/**
	 * A value the way the table has it
	 *
	 * @param string $name
	 * @param mixed  $value
	 *
	 * @return int|string
	 */
	public static function column(string $name, mixed $value): int|string {
		$type = self::COLUMNS[$name];

		return match ($type[0]) {
			'int'    => (int)$value,
			'bool'   => (int)(bool)$value,
			'number' => self::decimal($value, $type[1]),
			'date'   => self::date($value),
			default  => (string)$value
		};
	}

	private static function decimal(mixed $value, int $places): string {
		$number = number_format(round((float)$value, $places), $places, '.', '');

		return (float)$number == 0 ? number_format(0, $places, '.', '') : $number;
	}

	private static function date(mixed $value): string {
		return self::isDate((string)$value) ? substr((string)$value, 0, 10) : '0000-00-00';
	}

	private static function isDate(string $value): bool {
		return preg_match('/^(\d{4})-(\d{2})-(\d{2})(\s|T|$)/', $value, $match) && $match[1] != '0000' && checkdate((int)$match[2], (int)$match[3], (int)$match[1]);
	}

	/**
	 * The text itself: the form keeps ' as &#039; and the REST API does not
	 */
	private static function plain(string $text): string {
		return html_entity_decode($text, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param array<int|string, mixed> $variant
	 *
	 * @return array<int|string, array<int, string>>
	 */
	private static function variant(array $variant): array {
		$flat = [];

		foreach ($variant as $product_option_id => $values) {
			$values = array_filter(array_map('strval', array_filter((array)$values, 'is_scalar')), static fn (string $value): bool => $value !== '');

			sort($values);

			if ($values) {
				$flat[$product_option_id] = $values;
			}
		}

		ksort($flat);

		return $flat;
	}

	/**
	 * Fields that belong to a variant itself, the way they are kept in the column override
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private static function mask(array $data): array {
		$mask = [];

		foreach (array_diff_key($data, ['quantity' => 1, 'product_seo_url' => 1, 'product_safety' => 1, 'product_option' => 1, 'override' => 1, 'follow' => 1, 'master_id' => 1]) as $key => $value) {
			if ($key == 'product_description') {
				foreach ($value as $language_id => $texts) {
					$mask[$key][$language_id] = array_fill_keys(array_keys($texts), 1);
				}
			} elseif ($key == 'variant') {
				$mask[$key] = array_fill_keys(array_keys(array_filter($value)), 1);
			} else {
				$mask[$key] = 1;
			}
		}

		return self::fields($mask);
	}

	/**
	 * Amount and unit are one thing
	 *
	 * @param array<string, mixed> $fields
	 *
	 * @return array<string, mixed>
	 */
	private static function fields(array $fields): array {
		if (!empty($fields['contents']) || !empty($fields['contents_unit'])) {
			$fields['contents'] = $fields['contents_unit'] = 1;
		}

		return $fields;
	}

	/**
	 * @param array<int|string, mixed> $have
	 * @param array<int|string, mixed> $take
	 *
	 * @return array<int|string, mixed>
	 */
	private static function without(array $have, array $take): array {
		foreach ($take as $key => $value) {
			if (is_array($value) && is_array($have[$key] ?? null)) {
				$have[$key] = self::without($have[$key], $value);

				if (!$have[$key]) {
					unset($have[$key]);
				}
			} else {
				unset($have[$key]);
			}
		}

		return $have;
	}

	/**
	 * Fields a variant has by itself. The form calls its own brand "manufacturer", the table "manufacturer_id".
	 *
	 * @param array<string, mixed> $override
	 *
	 * @return array<string, mixed>
	 */
	public static function own(array $override): array {
		return !empty($override['manufacturer']) ? $override + ['manufacturer_id' => 1] : $override;
	}

	/**
	 * @param array<int, array<string, mixed>> $options
	 *
	 * @return array<int, string> o12 for an option, v34 for a value
	 */
	private static function numbers(array $options): array {
		$numbers = [];

		foreach ($options as $option) {
			$numbers[] = 'o' . $option['product_option_id'];

			foreach ($option['product_option_value'] as $value) {
				$numbers[] = 'v' . $value['product_option_value_id'];
			}
		}

		return $numbers;
	}

	/**
	 * Options in an order that says nothing, to compare them
	 *
	 * @param array<int, array<string, mixed>> $options
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sorted(array $options): array {
		foreach ($options as $key => $option) {
			usort($options[$key]['product_option_value'], static fn (array $a, array $b): int => $a['product_option_value_id'] <=> $b['product_option_value_id']);

			$options[$key]['value'] = self::plain($option['value']);
		}

		usort($options, static fn (array $a, array $b): int => $a['product_option_id'] <=> $b['product_option_id']);

		return $options;
	}

	/**
	 * @param array<int|string, mixed> $data
	 *
	 * @return array<int|string, mixed>
	 */
	private static function sortedKeys(array $data): array {
		ksort($data);

		return array_map(static fn (mixed $value): mixed => is_array($value) ? self::sortedKeys($value) : (string)$value, $data);
	}

	/**
	 * A detail of the product safety as text, to compare it
	 */
	private static function flat(mixed $value): string {
		if (!is_array($value)) {
			return self::plain((string)$value);
		}

		if (!array_is_list($value)) {
			ksort($value);
		}

		$flat = array_filter(array_map([self::class, 'flat'], $value), static fn (string $text): bool => $text !== '' && $text !== '[]');

		return $flat ? (string)json_encode($flat) : '';
	}

	/**
	 * The whole product, the way the product form sends it
	 *
	 * @param int $product_id
	 *
	 * @return array<string, mixed>
	 */
	private function whole(int $product_id): array {
		$this->registry->get('load')->model('catalog/product');

		$model = $this->registry->get('model_catalog_product');

		$data = $model->getProduct($product_id);

		if (!$data) {
			return [];
		}

		foreach (['attribute' => 'getAttributes', 'code' => 'getCodes', 'category' => 'getCategories', 'description' => 'getDescriptions', 'discount' => 'getDiscounts', 'download' => 'getDownloads', 'filter' => 'getFilters', 'image' => 'getImages', 'layout' => 'getLayouts', 'option' => 'getOptions', 'subscription' => 'getSubscriptions', 'related' => 'getRelated', 'reward' => 'getRewards', 'seo_url' => 'getSeoUrls', 'store' => 'getStores'] as $name => $method) {
			$data['product_' . $name] = $model->{$method}($product_id);
		}

		return $data;
	}

	/**
	 * A new product, the way the product model takes it
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function form(array $data): array {
		if (isset($data['product_code'])) {
			$codes = array_filter($data['product_code'], static fn (mixed $value): bool => (string)$value !== '');

			$data['product_code'] = array_map(static fn (int|string $code, mixed $value): array => ['code' => (string)$code, 'value' => (string)$value], array_keys($codes), $codes);
		}

		if (isset($data['product_image'])) {
			$data['product_image'] = array_map(static fn (int $i, string $image): array => ['image' => $image, 'sort_order' => $i], array_keys(array_values($data['product_image'])), array_values($data['product_image']));
		}

		if (isset($data['product_attribute'])) {
			$rows = [];

			foreach ($data['product_attribute'] as $attribute_id => $texts) {
				if ($texts && array_filter($texts, static fn (mixed $text): bool => (string)$text !== '')) {
					$texts += array_fill_keys($this->languages(), reset($texts));

					$rows[] = ['attribute_id' => $attribute_id, 'product_attribute_description' => array_map(static fn (mixed $text): array => ['text' => (string)$text], $texts)];
				}
			}

			$data['product_attribute'] = $rows;
		}

		if (isset($data['product_discount'])) {
			$data['product_discount'] = self::discounts($data['product_discount']);
		}

		if (isset($data['product_option'])) {
			$data['product_option'] = array_map(static function (array $option): array {
				// The model tells an option with values from one with a text by this
				if (!in_array($option['type'], ['select', 'radio', 'checkbox'], true)) {
					unset($option['product_option_value']);
				}

				return $option;
			}, $this->merge([], $data['product_option']));
		}

		return $data;
	}

	/**
	 * What makes a variant different, in each language: "M Red"
	 *
	 * @param int                      $master_id
	 * @param array<int|string, mixed> $variant
	 *
	 * @return array<int, string>
	 */
	private function words(int $master_id, array $variant): array {
		$ids = array_map('intval', array_merge([], ...array_values(array_map(static fn (mixed $value): array => array_filter((array)$value, 'is_scalar'), $variant))));

		if (!$ids) {
			return [];
		}

		$words = [];

		foreach ($this->db->query("SELECT `ovd`.`language_id`, `ovd`.`name` FROM `" . DB_PREFIX . "product_option_value` `pov` INNER JOIN `" . DB_PREFIX . "option_value_description` `ovd` ON (`ovd`.`option_value_id` = `pov`.`option_value_id`) WHERE `pov`.`product_id` = '" . $master_id . "' AND `pov`.`product_option_value_id` IN (" . implode(',', $ids) . ") ORDER BY `pov`.`product_option_id`")->rows as $row) {
			$words[(int)$row['language_id']][] = $row['name'];
		}

		return array_map(static fn (array $names): string => implode(' ', $names), $words);
	}

	/**
	 * A free page address for a name
	 *
	 * @param string $name
	 * @param int    $store_id
	 *
	 * @return string
	 */
	private function address(string $name, int $store_id): string {
		return $this->free(trim(mb_substr(Seo::slug($name), 0, 56, 'UTF-8'), '-') ?: 'product', $store_id);
	}

	/**
	 * This page address, or with a number after it when another page has it
	 *
	 * @param string $slug
	 * @param int    $store_id
	 * @param string $key      a page that may have it already, such as product_id
	 * @param string $value    and its number
	 *
	 * @return string
	 */
	public function free(string $slug, int $store_id, string $key = '', string $value = ''): string {
		$rows = $this->db->query("SELECT `keyword`, `key`, `value` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id` = '" . $store_id . "' AND (`keyword` = '" . $this->db->escape($slug) . "' OR `keyword` LIKE '" . $this->db->escape(addcslashes($slug, '%_\\')) . "-%')")->rows;
		$used = array_map(static fn (array $row): string => fc_strtolower((string)$row['keyword']), array_filter($rows, static fn (array $row): bool => $key === '' || $row['key'] !== $key || $row['value'] !== $value));
		$used = array_flip([...$used, ...array_map('strval', array_keys($this->endings($store_id)))]);

		for ($i = 1, $try = $slug; isset($used[$try]); $try = $slug . '-' . ++$i);

		return $try;
	}

	/**
	 * Another page has this address
	 */
	private function addressUsed(string $keyword, int $store_id, int $product_id): bool {
		return isset($this->endings($store_id)[fc_strtolower($keyword)]) || $this->db->query("SELECT `seo_url_id` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id` = '" . $store_id . "' AND `keyword` = '" . $this->db->escape($keyword) . "' AND NOT (`key` = 'product_id' AND `value` = '" . $product_id . "') LIMIT 1")->num_rows > 0;
	}

	/**
	 * The last word of addresses such as shoes/sandals. They are read once.
	 *
	 * @param int $store_id
	 *
	 * @return array<string, true>
	 */
	private function endings(int $store_id): array {
		return $this->known['ending' . $store_id] ??= array_fill_keys(array_map(static fn (array $row): string => fc_strtolower((string)substr((string)strrchr($row['keyword'], '/'), 1)), $this->db->query("SELECT DISTINCT `keyword` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id` = '" . $store_id . "' AND `keyword` LIKE '%/%'")->rows), true);
	}

	/**
	 * @return array<string, int> code => language_id
	 */
	private function languages(): array {
		return $this->known['language'] ??= array_map('intval', array_column($this->db->query("SELECT `language_id`, `code` FROM `" . DB_PREFIX . "language` ORDER BY `sort_order`, `language_id`")->rows, 'language_id', 'code'));
	}

	/**
	 * @return array<string, array<string, mixed>> by code
	 */
	private function identifiers(): array {
		return $this->known['identifier'] ??= array_column($this->db->query("SELECT * FROM `" . DB_PREFIX . "identifier`")->rows, null, 'code');
	}

	/**
	 * @return array<int, string> option_id => type
	 */
	public function optionTypes(): array {
		return $this->known['type'] ??= array_column($this->db->query("SELECT `option_id`, `type` FROM `" . DB_PREFIX . "option`")->rows, 'type', 'option_id');
	}

	/**
	 * @return array<int, int> option_value_id => option_id
	 */
	public function optionValues(): array {
		return $this->known['value'] ??= array_map('intval', array_column($this->db->query("SELECT `option_value_id`, `option_id` FROM `" . DB_PREFIX . "option_value`")->rows, 'option_id', 'option_value_id'));
	}

	private function exists(string $table, int $id): bool {
		$this->known[$table] ??= array_fill_keys(array_column($this->db->query("SELECT `" . $table . "_id` AS `id` FROM `" . DB_PREFIX . $table . "`")->rows, 'id'), true);

		return isset($this->known[$table][$id]);
	}

	/**
	 * Something new was added, such as a brand: read the lists again
	 *
	 * @return void
	 */
	public function forget(): void {
		$this->known = [];
	}
}
