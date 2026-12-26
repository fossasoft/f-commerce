<?php
namespace Fcommerce\System\Library;
/**
 * Class Product Safety
 *
 * What an online shop in the EU shows next to a product (regulation 2023/988, article 19): who makes it, who answers for it in
 * the EU when the maker is elsewhere, and the warnings. With it the documents, what can be repaired and the guarantee of the
 * maker.
 *
 * The maker and the responsible person come from the brand, unless the product has its own. A variant has the details of its
 * main product.
 */
class ProductSafety {
	/**
	 * Warnings that are used often. The texts are in the language files: catalog/language/.../product/safety.php
	 */
	public const WARNINGS = ['age_3', 'small_parts', 'small_ball', 'long_cord', 'magnets', 'button_battery', 'adult', 'protective', 'water', 'fire', 'flammable', 'reach', 'plastic_bag', 'hot', 'sharp'];
	/**
	 * Where the regulation applies: the EU, Iceland, Liechtenstein and Norway
	 */
	public const COUNTRIES = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IS', 'IT', 'LI', 'LT', 'LU', 'LV', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];
	/**
	 * Where the documents are, in DIR_DOWNLOAD
	 */
	public const FOLDER = 'product/';
	/**
	 * @var object
	 */
	private object $db;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
	}

	/**
	 * Everything that was saved for a product, for the form
	 *
	 * @param int $product_id
	 *
	 * @return array<string, mixed>
	 */
	public function get(int $product_id): array {
		return $this->getAll([$product_id])[$product_id];
	}

	/**
	 * The same for many products at once
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<string, mixed>> by product_id, also those of which nothing was saved
	 */
	public function getAll(array $product_ids): array {
		if (!$product_ids) {
			return [];
		}

		$where = " WHERE `product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ")";
		$rows = array_column($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_safety`" . $where)->rows, null, 'product_id');
		$safety = [];

		foreach ($product_ids as $product_id) {
			$row = $rows[$product_id] ?? [];

			$safety[$product_id] = [
				'maker_id'        => (int)($row['maker_id'] ?? 0),
				'responsible_id'  => (int)($row['responsible_id'] ?? 0),
				'batch'           => $row['batch'] ?? '',
				'warnings'        => array_values(array_intersect(self::WARNINGS, explode(',', $row['warnings'] ?? ''))),
				'exempt'          => (int)($row['exempt'] ?? 0),
				'guarantee_years' => (int)($row['guarantee_years'] ?? 0),
				'guarantee_brand' => $row['guarantee_brand'] ?? '',
				'guarantee_model' => $row['guarantee_model'] ?? '',
				'description'     => [],
				'document'        => []
			];
		}

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_safety_description`" . $where)->rows as $row) {
			$safety[(int)$row['product_id']]['description'][(int)$row['language_id']] = ['warning' => $row['warning'], 'repair' => $row['repair'], 'updates' => $row['updates']];
		}

		foreach ($this->db->query("SELECT `product_id`, `product_document_id`, `language_id`, `name`, `filename`, `sort_order` FROM `" . DB_PREFIX . "product_document`" . $where . " ORDER BY `sort_order`, `product_document_id`")->rows as $row) {
			$safety[(int)$row['product_id']]['document'][] = array_diff_key($row, ['product_id' => 1]);
		}

		return $safety;
	}

	/**
	 * One of the details the way it is saved
	 *
	 * @param string $name  as in get()
	 * @param mixed  $value
	 *
	 * @return mixed
	 */
	public static function value(string $name, mixed $value): mixed {
		$text = static fn (mixed $value, int $length): string => fc_substr(trim(is_scalar($value) ? (string)$value : ''), 0, $length);

		return match ($name) {
			'maker_id', 'responsible_id'         => (int)$value,
			'batch'                              => $text($value, 128),
			'guarantee_brand', 'guarantee_model' => $text($value, 64),
			'guarantee_years'                    => max(0, min(99, (int)$value)),
			'exempt'                             => (int)!empty($value),
			'warnings'                           => array_values(array_intersect(self::WARNINGS, array_filter((array)$value, 'is_string'))),
			'description'                        => array_map(static fn (array $texts): array => array_map(static fn (mixed $entry): string => $text($entry, 10000), array_intersect_key($texts, ['warning' => 1, 'repair' => 1, 'updates' => 1]) + ['warning' => '', 'repair' => '', 'updates' => '']), array_filter((array)$value, 'is_array')),
			default                              => $value
		};
	}

	/**
	 * Save the details of a product. A file that no product has any more is deleted.
	 *
	 * @param int                  $product_id
	 * @param array<string, mixed> $data as from get(). What is not in it stays as it is.
	 *
	 * @return void
	 */
	public function save(int $product_id, array $data): void {
		$data += $this->get($product_id);

		foreach ($data as $name => $value) {
			$data[$name] = self::value($name, $value);
		}

		$text = fn (string $value): string => $this->db->escape($value);

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "product_safety` SET `product_id` = '" . (int)$product_id . "', `maker_id` = '" . (int)$data['maker_id'] . "', `responsible_id` = '" . (int)$data['responsible_id'] . "', `batch` = '" . $text($data['batch']) . "', `warnings` = '" . $text(implode(',', $data['warnings'])) . "', `exempt` = '" . (int)$data['exempt'] . "', `guarantee_years` = '" . (int)$data['guarantee_years'] . "', `guarantee_brand` = '" . $text($data['guarantee_brand']) . "', `guarantee_model` = '" . $text($data['guarantee_model']) . "'");

		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_safety_description` WHERE `product_id` = '" . (int)$product_id . "'");

		foreach ($data['description'] as $language_id => $value) {
			if ($value['warning'] !== '' || $value['repair'] !== '' || $value['updates'] !== '') {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_safety_description` SET `product_id` = '" . (int)$product_id . "', `language_id` = '" . (int)$language_id . "', `warning` = '" . $text($value['warning']) . "', `repair` = '" . $text($value['repair']) . "', `updates` = '" . $text($value['updates']) . "'");
			}
		}

		// A document keeps its number, so that a link to it still works
		$before = array_column($this->documents($product_id), 'filename', 'product_document_id');

		$left = $before;

		foreach ((array)$data['document'] as $document) {
			$filename = is_array($document) && is_string($document['filename'] ?? null) ? $document['filename'] : '';

			if (self::file($filename) === '') {
				continue;
			}

			$name = is_string($document['name'] ?? null) && trim($document['name']) !== '' ? $document['name'] : self::name($filename);

			$set = "`product_id` = '" . (int)$product_id . "', `language_id` = '" . (int)($document['language_id'] ?? 0) . "', `name` = '" . $text(fc_substr(trim($name), 0, 128)) . "', `filename` = '" . $this->db->escape($filename) . "', `sort_order` = '" . (int)($document['sort_order'] ?? 0) . "'";

			$product_document_id = array_search($filename, $left, true);

			if ($product_document_id !== false) {
				unset($left[$product_document_id]);

				$this->db->query("UPDATE `" . DB_PREFIX . "product_document` SET " . $set . " WHERE `product_document_id` = '" . (int)$product_document_id . "'");
			} else {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_document` SET " . $set);
			}
		}

		if ($left) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_document` WHERE `product_document_id` IN (" . implode(',', array_map('intval', array_keys($left))) . ")");

			$this->clean($left);
		}
	}

	/**
	 * Forget a product
	 *
	 * @param int $product_id
	 *
	 * @return void
	 */
	public function delete(int $product_id): void {
		$files = array_column($this->documents($product_id), 'filename');

		foreach (['product_safety', 'product_safety_description', 'product_document'] as $table) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . $table . "` WHERE `product_id` = '" . (int)$product_id . "'");
		}

		$this->clean($files);
	}

	/**
	 * What the shop shows for a product
	 *
	 * @param int $product_id  the main product of a variant
	 * @param int $language_id
	 *
	 * @return array{maker: array<string, mixed>, responsible: array<string, mixed>, batch: string, warnings: array<int, string>, warning: string, repair: string, updates: string, documents: array<int, array<string, mixed>>, guarantee: array<string, mixed>}
	 */
	public function show(int $product_id, int $language_id): array {
		$row = $this->db->query("SELECT `ps`.*, `m`.`name` AS `brand`, `m`.`maker_id` AS `brand_maker_id`, `m`.`responsible_id` AS `brand_responsible_id`, `p`.`model` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_safety` `ps` ON (`ps`.`product_id` = `p`.`product_id`) LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `p`.`product_id` = '" . (int)$product_id . "'")->row;

		// A warning in another language is better than none
		$description = [];

		foreach ($this->db->query("SELECT `warning`, `repair`, `updates` FROM `" . DB_PREFIX . "product_safety_description` WHERE `product_id` = '" . (int)$product_id . "' ORDER BY `language_id` = '" . (int)$language_id . "' DESC, `language_id`")->rows as $text) {
			$description += array_filter($text, static fn (string $value): bool => $value !== '');
		}

		$maker_id = (int)(($row['maker_id'] ?? 0) ?: ($row['brand_maker_id'] ?? 0));
		$responsible_id = (int)(($row['responsible_id'] ?? 0) ?: ($row['brand_responsible_id'] ?? 0));

		$contacts = [];

		if ($maker_id || $responsible_id) {
			$query = $this->db->query("SELECT `sc`.*, `c`.`iso_code_2`, `cd`.`name` AS `country` FROM `" . DB_PREFIX . "safety_contact` `sc` LEFT JOIN `" . DB_PREFIX . "country` `c` ON (`c`.`country_id` = `sc`.`country_id`) LEFT JOIN `" . DB_PREFIX . "country_description` `cd` ON (`cd`.`country_id` = `sc`.`country_id` AND `cd`.`language_id` = '" . (int)$language_id . "') WHERE `sc`.`safety_contact_id` IN ('" . $maker_id . "', '" . $responsible_id . "')");

			$contacts = array_column($query->rows, null, 'safety_contact_id');
		}

		// A maker in the EU answers for the product itself
		$inside = in_array($contacts[$maker_id]['iso_code_2'] ?? '', self::COUNTRIES, true);

		return [
			'maker'       => $contacts[$maker_id] ?? [],
			'responsible' => !$inside && $responsible_id != $maker_id ? $contacts[$responsible_id] ?? [] : [],
			'batch'       => $row['batch'] ?? '',
			'warnings'    => array_values(array_intersect(self::WARNINGS, explode(',', $row['warnings'] ?? ''))),
			'warning'     => $description['warning'] ?? '',
			'repair'      => $description['repair'] ?? '',
			'updates'     => $description['updates'] ?? '',
			'documents'   => array_values(array_filter($this->documents($product_id), static fn (array $document): bool => !$document['language_id'] || $document['language_id'] == $language_id)),
			'guarantee'   => $this->guarantee($row)
		];
	}

	/**
	 * The guarantees of the makers of these products. Only one of more than two years for the whole product, at no extra cost,
	 * gets the label (regulation 2025/1960).
	 *
	 * @param array<int, int> $product_ids main products
	 *
	 * @return array<int, array{years: int, brand: string, model: string}> by product ID
	 */
	public function guarantees(array $product_ids): array {
		if (!$product_ids) {
			return [];
		}

		$query = $this->db->query("SELECT `ps`.`product_id`, `ps`.`guarantee_years`, `ps`.`guarantee_brand`, `ps`.`guarantee_model`, `m`.`name` AS `brand`, `p`.`model` FROM `" . DB_PREFIX . "product_safety` `ps` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `ps`.`product_id`) LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `ps`.`product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ") AND `ps`.`guarantee_years` > 2");

		$guarantees = [];

		foreach ($query->rows as $row) {
			$guarantees[(int)$row['product_id']] = $this->guarantee($row);
		}

		return $guarantees;
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function guarantee(array $row): array {
		if ((int)($row['guarantee_years'] ?? 0) <= 2) {
			return [];
		}

		return [
			'years' => (int)$row['guarantee_years'],
			'brand' => ($row['guarantee_brand'] ?? '') !== '' ? $row['guarantee_brand'] : (string)($row['brand'] ?? ''),
			'model' => ($row['guarantee_model'] ?? '') !== '' ? $row['guarantee_model'] : (string)($row['model'] ?? '')
		];
	}

	/**
	 * Which products still need details: no maker, or one outside the EU without a responsible person in it. Not variants, and
	 * not what the regulation leaves out, such as food.
	 *
	 * @return string condition on `p`
	 */
	public static function missingSql(): string {
		$countries = "('" . implode("','", self::COUNTRIES) . "')";

		$own = static fn (string $column): string => "COALESCE(NULLIF((SELECT `ps`.`" . $column . "` FROM `" . DB_PREFIX . "product_safety` `ps` WHERE `ps`.`product_id` = `p`.`product_id`), 0), (SELECT `m`.`" . $column . "` FROM `" . DB_PREFIX . "manufacturer` `m` WHERE `m`.`manufacturer_id` = `p`.`manufacturer_id`), 0)";

		return "(`p`.`master_id` = '0'
			AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_safety` `pe` WHERE `pe`.`product_id` = `p`.`product_id` AND `pe`.`exempt` = '1')
			AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_category` `p2x` INNER JOIN `" . DB_PREFIX . "category_path` `cx` ON (`cx`.`category_id` = `p2x`.`category_id`) INNER JOIN `" . DB_PREFIX . "category` `c` ON (`c`.`category_id` = `cx`.`path_id`) WHERE `p2x`.`product_id` = `p`.`product_id` AND `c`.`safety_exempt` = '1')
			AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "safety_contact` `sc` LEFT JOIN `" . DB_PREFIX . "country` `co` ON (`co`.`country_id` = `sc`.`country_id`) WHERE `sc`.`safety_contact_id` = " . $own('maker_id') . " AND (`co`.`iso_code_2` IN " . $countries . " OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "safety_contact` `sr` INNER JOIN `" . DB_PREFIX . "country` `cr` ON (`cr`.`country_id` = `sr`.`country_id`) WHERE `sr`.`safety_contact_id` = " . $own('responsible_id') . " AND `cr`.`iso_code_2` IN " . $countries . "))))";
	}

	/**
	 * The documents of a product, in their order
	 *
	 * @param int $product_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function documents(int $product_id): array {
		return $this->db->query("SELECT `product_document_id`, `language_id`, `name`, `filename`, `sort_order` FROM `" . DB_PREFIX . "product_document` WHERE `product_id` = '" . (int)$product_id . "' ORDER BY `sort_order` ASC, `product_document_id` ASC")->rows;
	}

	/**
	 * The path of a document
	 *
	 * @param string $filename such as manual.pdf.k3...
	 *
	 * @return string empty when the name is not one of ours or the file is gone
	 */
	public static function file(string $filename): string {
		if (!preg_match('/^[a-zA-Z0-9._-]{1,120}\.pdf\.[a-zA-Z0-9]{32}$/D', $filename) || str_contains($filename, '..')) {
			return '';
		}

		$file = DIR_DOWNLOAD . self::FOLDER . $filename;

		return is_file($file) ? $file : '';
	}

	/**
	 * Take a new document
	 *
	 * @param string $file from the upload
	 * @param string $name as the visitor of the shop will download it
	 *
	 * @return string the file name to save, empty when it could not be written
	 */
	public function store(string $file, string $name): string {
		$folder = DIR_DOWNLOAD . self::FOLDER;

		if (!is_dir($folder) && !@mkdir($folder, 0755, true) && !is_dir($folder)) {
			return '';
		}

		$this->tidy($folder);

		$name = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', preg_replace('/\.pdf$/i', '', $name)), '-');

		$filename = (substr($name, 0, 80) ?: 'document') . '.pdf.' . fc_token(32);

		return move_uploaded_file($file, $folder . $filename) ? $filename : '';
	}

	/**
	 * Files that were taken but never saved with a product, after a day
	 *
	 * @param string $folder
	 *
	 * @return void
	 */
	private function tidy(string $folder): void {
		$old = array_filter(array_map('basename', glob($folder . '*.pdf.*') ?: []), static fn (string $filename): bool => (int)@filemtime($folder . $filename) < time() - 86400);

		if ($old) {
			$this->clean(array_diff($old, array_column($this->db->query("SELECT DISTINCT `filename` FROM `" . DB_PREFIX . "product_document`")->rows, 'filename')));
		}
	}

	/**
	 * The name for a visitor: without what makes it unique
	 *
	 * @param string $filename
	 *
	 * @return string
	 */
	public static function name(string $filename): string {
		return substr($filename, 0, -33);
	}

	/**
	 * Delete files that no product has any more. A copy of a product shares them. When the change of the product is not saved after all,
	 * they stay.
	 *
	 * @param array<int, string> $filenames
	 *
	 * @return void
	 */
	private function clean(array $filenames): void {
		if (!$filenames) {
			return;
		}

		ProductChange::later(function () use ($filenames): void {
			foreach (array_unique($filenames) as $filename) {
				if (!$this->db->query("SELECT `product_document_id` FROM `" . DB_PREFIX . "product_document` WHERE `filename` = '" . $this->db->escape($filename) . "' LIMIT 1")->num_rows) {
					$file = self::file($filename);

					if ($file) {
						@unlink($file);
					}
				}
			}
		});
	}
}
