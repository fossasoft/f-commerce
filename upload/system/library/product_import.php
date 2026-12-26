<?php
namespace Fcommerce\System\Library;

use Fcommerce\System\Library\Import\Cells;
use Fcommerce\System\Library\Import\Charset;
use Fcommerce\System\Library\Import\Fields;
use Fcommerce\System\Library\Import\Reader;
use Fcommerce\System\Library\Import\Runner;
use Fcommerce\System\Library\Import\Undo;

/**
 * Class ProductImport
 *
 * Products from a file: reading it, a preview of what would change, the import itself, and taking it back. The page Catalog > Import and
 * php fc product import use it.
 *
 * All work is done in steps of a few seconds. Somebody calls step() until the state says that it is finished. A step that breaks off in the
 * middle is continued by the next one: what is saved and where it was are saved together.
 *
 *   upload     the file is coming
 *   read       it is being read
 *   ready      columns and rules can be chosen
 *   preview    it is finding out what would change
 *   previewed  that is ready to look at
 *   run        products are being saved
 *   stopped    somebody stopped it, or something went wrong. run() goes on, undo() takes back what was done.
 *   done
 *   undo       it is being taken back
 *   undone
 *   error      the file cannot be read: see message
 *
 * $import = new \Fcommerce\System\Library\ProductImport($this->registry);
 * $id = $import->start('prices.xlsx');
 * $import->file($id, '/tmp/prices.xlsx');
 * while ($import->step($id)['busy']);
 */
class ProductImport {
	/**
	 * How the file is understood and what may happen, when nothing else is said
	 *
	 *   match       how a product is found: id, model or a code such as SKU
	 *   mode        both, change (only products that are there) or add (only new ones)
	 *   empty       an empty cell: keep changes nothing, clear empties the field
	 *   missing     a brand, category, option, attribute or filter that is not there: create or report
	 *   create      kinds that may be created: the rights of who runs it
	 *   status      new products: off or on
	 *   decimal     . or , for a number such as 1.234
	 *   dates       dmy or mdy for a date such as 3/4/2026
	 *   list, path  the signs between categories, and between a category and what is inside it
	 *   percent     how much is added to each price
	 *   round       to a step (0.01, 0.05, 0.10, 1), or up to the next price with this end (.90, .95, .99)
	 *   tax         with when the prices of the file have the tax in them
	 *   html        clean or keep for descriptions
	 *   rest        products that are not in the file: nothing, stock (none left) or off
	 *   brands, categories   where rest counts
	 */
	public const RULES = ['match' => '', 'mode' => 'both', 'empty' => 'keep', 'missing' => 'create', 'create' => [], 'status' => 'off', 'decimal' => '.', 'dates' => 'dmy', 'list' => ';', 'path' => '>', 'percent' => 0.0, 'round' => '', 'tax' => 'without', 'html' => 'clean', 'rest' => 'nothing', 'brands' => [], 'categories' => []];
	/**
	 * What can be chosen
	 */
	public const CHOICES = [
		'mode'    => ['both', 'change', 'add'],
		'empty'   => ['keep', 'clear'],
		'missing' => ['create', 'report'],
		'status'  => ['off', 'on'],
		'decimal' => ['.', ','],
		'dates'   => ['dmy', 'mdy'],
		'list'    => [';', '|', ','],
		'path'    => ['>', '/', '|'],
		'round'   => ['', '0.01', '0.05', '0.10', '1', '.90', '.95', '.99'],
		'tax'     => ['without', 'with'],
		'html'    => ['clean', 'keep'],
		'rest'    => ['nothing', 'stock', 'off']
	];
	public const DELIMITERS = [';', ',', "\t", '|'];
	/**
	 * States with work to do
	 */
	public const BUSY = ['read', 'preview', 'run', 'undo'];
	/**
	 * How long an import can be taken back
	 */
	public const DAYS = 30;
	/**
	 * Kinds of files
	 */
	private const KINDS = ['xlsx', 'xlsm', 'csv', 'tsv', 'txt'];
	private \Fcommerce\System\Engine\Registry $registry;
	private object $db;
	private ?Fields $fields = null;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
	}

	public function fields(): Fields {
		return $this->fields ??= new Fields($this->registry);
	}

	/**
	 * Endings of files that can be read. An extension adds its own with the event import/kinds, and makes a CSV of them with
	 * import/file.
	 *
	 * @return array<int, string>
	 */
	public function kinds(): array {
		$kinds = self::KINDS;
		$route = 'import/kinds';
		$args = [&$kinds];

		$this->registry->get('event')->trigger('import/kinds', [&$route, &$args]);

		return array_values(array_filter($kinds, 'is_string'));
	}

	/**
	 * A new import
	 *
	 * @param string $name     of the file
	 * @param int    $user_id
	 * @param string $username
	 * @param int    $import_schedule_id when it starts by itself, see Import\Schedule
	 *
	 * @return int product_batch_id
	 */
	public function start(string $name, int $user_id = 0, string $username = '', int $import_schedule_id = 0): int {
		$this->clean();

		$name = mb_substr(basename(str_replace('\\', '/', mb_scrub($name, 'UTF-8'))), 0, 255, 'UTF-8');

		$this->db->query("INSERT INTO `" . DB_PREFIX . "product_batch` SET `type` = 'import', `name` = '" . $this->db->escape($name) . "', `user_id` = '" . $user_id . "', `username` = '" . $this->db->escape($username) . "', `import_schedule_id` = '" . $import_schedule_id . "', `state` = 'upload', `setting` = '{}', `position` = '{}', `date_added` = NOW(), `date_modified` = NOW()");

		$id = $this->db->getLastId();

		// Nobody can guess where it is, and it has no ending that a web server would run
		$folder = $id . '-' . bin2hex(random_bytes(16));

		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `folder` = '" . $this->db->escape($folder) . "' WHERE `product_batch_id` = '" . $id . "'");

		if (!@mkdir(self::folder($folder), 0700, true) && !is_dir(self::folder($folder))) {
			$this->fail($id, 'write');
		}

		return $id;
	}

	/**
	 * A piece of the file
	 *
	 * @param int    $id
	 * @param string $data
	 * @param int    $offset where it belongs
	 *
	 * @return int how much of the file is here: where the next piece belongs. The same as before when this piece did not fit.
	 */
	public function upload(int $id, string $data, int $offset): int {
		$size = -1;

		// The same piece may come twice at the same moment
		$this->alone($id, false, function () use ($id, $data, $offset, &$size): bool {
			$size = $this->append($id, $data, $offset);

			return true;
		});

		return $size;
	}

	private function append(int $id, string $data, int $offset): int {
		$batch = $this->get($id);

		if (!$batch || $batch['state'] != 'upload') {
			return -1;
		}

		$file = self::folder($batch['folder']) . 'source';

		clearstatcache();

		$size = is_file($file) ? (int)filesize($file) : 0;

		if ($offset != $size) {
			return $size;
		}

		if ($size + strlen($data) > Reader::BYTES) {
			$this->fail($id, 'large');

			return -1;
		}

		if (file_put_contents($file, $data, FILE_APPEND | LOCK_EX) !== strlen($data)) {
			$this->fail($id, 'write');

			return -1;
		}

		return $size + strlen($data);
	}

	/**
	 * A file that is on this computer already
	 *
	 * @param int    $id
	 * @param string $path
	 * @param string $profile name of a profile, or nothing to find one
	 * @param string $sheet   name of a sheet, or nothing for the first one
	 *
	 * @return void
	 */
	public function file(int $id, string $path, string $profile = '', string $sheet = ''): void {
		$batch = $this->get($id);

		if ($batch && $batch['state'] == 'upload') {
			if ((int)filesize($path) > Reader::BYTES) {
				$this->fail($id, 'large');
			} elseif (!@copy($path, self::folder($batch['folder']) . 'source')) {
				$this->fail($id, 'write');
			} else {
				$this->uploaded($id, $profile, $sheet);
			}
		}
	}

	/**
	 * The whole file is here
	 *
	 * @param int    $id
	 * @param string $profile name of a profile, or nothing to find one that has the same columns
	 * @param string $sheet   name of a sheet, or nothing for the first one or that of the profile
	 *
	 * @return void
	 */
	public function uploaded(int $id, string $profile = '', string $sheet = ''): void {
		$this->alone($id, false, function () use ($id, $profile, $sheet): bool {
			$this->arrived($id, $profile, $sheet);

			return true;
		});
	}

	private function arrived(int $id, string $profile, string $sheet): void {
		$batch = $this->get($id);

		if (!$batch || $batch['state'] != 'upload') {
			return;
		}

		$folder = self::folder($batch['folder']);

		try {
			$route = 'import/file';
			$args = [$folder . 'source', $batch['name']];

			$this->registry->get('event')->trigger('import/file', [&$route, &$args]);

			$reading = (new Reader($folder))->look(array_keys($this->fields()->languages()));
			$wanted = $profile === '' ? [] : (array)($this->profile($profile)['setting']['reading'] ?? []);

			$place = array_search($sheet !== '' ? $sheet : $wanted['sheet_name'] ?? null, $reading['sheets'] ?? [], true);

			if ($sheet !== '' && $place === false) {
				throw new \RuntimeException('sheet:' . implode(', ', $reading['sheets'] ?? []));
			}

			$reading = $this->reading($reading, $wanted + ($place === false ? [] : ['sheet' => $place]));
		} catch (\RuntimeException $e) {
			$this->fail($id, $e->getMessage());

			return;
		}

		$this->save($id, ['state' => 'read', 'setting' => ['reading' => $reading, 'profile' => $profile], 'position' => []]);
	}

	/**
	 * @return array<string, mixed> nothing when there is none
	 */
	public function get(int $id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_batch` WHERE `product_batch_id` = '" . $id . "' AND `type` = 'import'")->row;

		return $row ? self::decode($row) : [];
	}

	/**
	 * The last ones first
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list(int $start = 0, int $limit = 20): array {
		return array_map([self::class, 'decode'], $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_batch` WHERE `type` = 'import' ORDER BY `product_batch_id` DESC LIMIT " . max(0, $start) . "," . max(1, $limit))->rows);
	}

	public function count(): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product_batch` WHERE `type` = 'import'")->row['total'];
	}

	/**
	 * How many rows have which result
	 *
	 * @return array<string, int> new, change, same, follow, missing, skip, error, and undone, kept, off
	 */
	public function totals(int $id): array {
		$totals = ['new' => 0, 'change' => 0, 'same' => 0, 'follow' => 0, 'missing' => 0, 'skip' => 0, 'error' => 0, 'undone' => 0, 'kept' => 0, 'off' => 0];

		foreach ($this->db->query("SELECT `result`, `undo`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "' GROUP BY `result`, `undo`")->rows as $row) {
			$totals[$row['result']] = ($totals[$row['result']] ?? 0) + (int)$row['total'];

			if ($row['undo'] !== '') {
				$totals[$row['undo']] = ($totals[$row['undo']] ?? 0) + (int)$row['total'];
			}
		}

		// An automatic import keeps only how many rows were the same, see slim()
		if (!$totals['same'] && ($row = $this->db->query("SELECT `position` FROM `" . DB_PREFIX . "product_batch` WHERE `product_batch_id` = '" . $id . "' AND `import_schedule_id` > '0'")->row)) {
			$totals['same'] = (int)(json_decode($row['position'] ?: '[]', true)['same'] ?? 0);
		}

		return $totals;
	}

	/**
	 * Forget the rows that changed nothing: taking it back does not need them, and a long list every night fills the database
	 *
	 * @param int $id of an import that is done
	 *
	 * @return void
	 */
	public function slim(int $id): void {
		$this->alone($id, false, function () use ($id): bool {
			$batch = $this->get($id);

			if (!$batch || $batch['state'] != 'done') {
				return false;
			}

			$batch['position']['same'] = $this->totals($id)['same'];

			// The day it finished is not touched: new products that were changed later are known by it
			$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `position` = '" . $this->db->escape(self::encode($batch['position'])) . "' WHERE `product_batch_id` = '" . $id . "'");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "' AND `result` = 'same'");

			return true;
		});
	}

	/**
	 * What happened to the rows
	 *
	 * @param int    $id
	 * @param string $result one of totals(), or nothing for all
	 * @param int    $start
	 * @param int    $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rows(int $id, string $result = '', int $start = 0, int $limit = 50): array {
		$sql = "SELECT * FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "'";

		if (in_array($result, ['undone', 'kept', 'off'], true)) {
			$sql .= " AND `undo` = '" . $result . "'";
		} elseif ($result !== '') {
			$sql .= " AND `result` = '" . $this->db->escape($result) . "'";
		}

		$rows = $this->db->query($sql . " ORDER BY `row`, `product_batch_row_id` LIMIT " . max(0, $start) . "," . max(1, $limit))->rows;

		// What they are called now, when the file does not say it
		$ids = array_filter(array_map('intval', array_column(array_filter($rows, static fn (array $row): bool => $row['name'] === '' || $row['model'] === ''), 'product_id')));
		$names = !$ids ? [] : array_column($this->db->query("SELECT `p`.`product_id`, `p`.`model`, `pd`.`name` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id` AND `pd`.`language_id` = '" . (int)$this->registry->get('config')->get('config_language_id') . "') WHERE `p`.`product_id` IN (" . implode(',', $ids) . ")")->rows, null, 'product_id');

		return array_map(static function (array $row) use ($names): array {
			foreach (['message', 'pictures', 'before', 'after'] as $key) {
				$row[$key] = (array)json_decode($row[$key] ?: '[]', true);
			}

			foreach (['name', 'model'] as $key) {
				$row[$key] = $row[$key] !== '' ? $row[$key] : html_entity_decode((string)($names[$row['product_id']][$key] ?? ''), ENT_QUOTES, 'UTF-8');
			}

			return ['product_batch_row_id' => (int)$row['product_batch_row_id'], 'row' => (int)$row['row'], 'product_id' => (int)$row['product_id']] + $row;
		}, $rows);
	}

	/**
	 * The first rows of the file, to see what is in which column
	 *
	 * @return array<int, array{0: int, 1: array<int, mixed>}>
	 */
	public function sample(int $id, int $limit = 20): array {
		$batch = $this->get($id);

		try {
			return $batch ? (new Reader(self::folder($batch['folder'])))->rows(0, $limit)[0] : [];
		} catch (\RuntimeException) {
			return [];
		}
	}

	/**
	 * Choose how the file is read, what its columns are, and the rules. Only what is given changes.
	 *
	 * @param int                  $id
	 * @param array<string, mixed> $setting reading, header, columns, fixed, rules
	 *
	 * @return bool false when it cannot be changed now
	 */
	public function set(int $id, array $setting): bool {
		// A preview that still goes on is about the old settings
		$this->stop($id, 'preview');

		return $this->alone($id, false, fn (): bool => $this->change($id, $setting));
	}

	/**
	 * @param array<string, mixed> $setting
	 */
	private function change(int $id, array $setting): bool {
		$batch = $this->get($id);

		if (!$batch || !in_array($batch['state'], ['ready', 'preview', 'previewed', 'error'], true) || !isset($batch['setting']['reading'])) {
			return false;
		}

		$have = $batch['setting'];

		if (isset($setting['reading']) && is_array($setting['reading'])) {
			$reading = $this->reading($have['reading'], $setting['reading']);

			// Another sheet or another sign between the cells: read it again
			if ($reading != $have['reading'] || $batch['state'] == 'error') {
				$this->save($id, ['state' => 'read', 'setting' => ['reading' => $reading, 'profile' => ''], 'position' => [], 'message' => '']);

				return true;
			}
		}

		if ($batch['state'] == 'error') {
			return false;
		}

		if (isset($setting['header'])) {
			$header = max(0, (int)$setting['header']);

			if ($header != $have['header']) {
				$have = $this->guess($batch, $header) + $have;
			}
		}

		if (isset($setting['columns']) && is_array($setting['columns'])) {
			$have['columns'] = [];

			foreach ($setting['columns'] as $place => $column) {
				if (is_numeric($place) && (int)$place >= 0 && (int)$place < Reader::COLUMNS && ($column = $this->fields()->clean($column))) {
					$have['columns'][(int)$place] = $column;
				}
			}

			ksort($have['columns']);
		}

		if (isset($setting['fixed']) && is_array($setting['fixed'])) {
			$have['fixed'] = $this->fixed($setting['fixed']);
		}

		if (isset($setting['rules']) && is_array($setting['rules'])) {
			$have['rules'] = $this->rules($setting['rules'] + $have['rules']);
		}

		$this->save($id, ['state' => 'ready', 'setting' => $have, 'position' => []]);

		return true;
	}

	/**
	 * What has to be put right before it can start
	 *
	 * @param array<string, mixed> $setting
	 *
	 * @return array<int, array{0: string, 1: string}> code of a text, and the name of a column
	 */
	public function problems(array $setting): array {
		$problems = [];
		$used = [];
		$match = false;

		foreach ($setting['columns'] ?? [] as $place => $column) {
			$key = $column['field'] . '|' . Seo::latin($column['arg']) . '|' . $column['language'];

			if (isset($used[$key])) {
				$problems[] = ['two_columns', self::title($setting, $place)];
			}

			$used[$key] = true;
			$match = $match || $setting['rules']['match'] === ($column['field'] == 'code' ? $column['arg'] : $column['field']);
		}

		if (!$match) {
			$problems[] = ['no_match', $setting['rules']['match'] ?? ''];
		}

		if (count($used) < 2 && empty($setting['fixed']) && $match) {
			$problems[] = ['no_columns', ''];
		}

		if (($setting['rules']['rest'] ?? 'nothing') != 'nothing' && empty($setting['rules']['brands']) && empty($setting['rules']['categories'])) {
			$problems[] = ['no_rest', ''];
		}

		return $problems;
	}

	/**
	 * Find out what would change
	 */
	public function preview(int $id): bool {
		return $this->alone($id, false, fn (): bool => $this->begin($id, 'preview', ['ready', 'previewed']));
	}

	/**
	 * Save the products
	 *
	 * @param int                 $id
	 * @param ?array<int, string> $create what who starts it may add: perhaps less than who made the preview
	 * @param ?callable           $check  only when its preview is ready and this says yes to it, while nobody can change anything
	 *
	 * @return bool false when it cannot start now, or when another import is not finished: see running()
	 */
	public function run(int $id, ?array $create = null, ?callable $check = null): bool {
		return !$this->running($id) && $this->alone($id, true, fn (): bool => $this->launch($id, $create, $check));
	}

	/**
	 * One that goes on may not add more than who it belongs to may add now
	 *
	 * @param array<int, string> $create
	 */
	public function narrow(int $id, array $create): bool {
		if (!array_diff($this->get($id)['setting']['rules']['create'] ?? [], $create)) {
			return true;
		}

		return $this->alone($id, true, function () use ($id, $create): bool {
			$batch = $this->get($id);

			if ($batch && array_diff($batch['setting']['rules']['create'] ?? [], $create)) {
				$batch['setting']['rules']['create'] = array_values(array_intersect($batch['setting']['rules']['create'], $create));

				$this->save($id, ['setting' => $batch['setting']]);
			}

			return true;
		});
	}

	/**
	 * Has something else changed the products since this preview began?
	 *
	 * @param array<string, mixed> $batch
	 */
	public function isStale(array $batch): bool {
		$id = $batch['product_batch_id'];
		$begun = $this->db->escape((string)($batch['setting']['begun'] ?? ''));

		if ($begun === '' || $this->db->query("SELECT `product_batch_id` FROM `" . DB_PREFIX . "product_batch` WHERE `product_batch_id` != '" . $id . "' AND `state` IN ('run', 'stopped', 'done', 'undo', 'undone') AND `date_modified` >= '" . $begun . "' LIMIT 1")->num_rows) {
			return true;
		}

		// One that somebody edits does not matter: each product is looked at again before it is saved
		return $this->db->query("SELECT `r`.`product_id` FROM `" . DB_PREFIX . "product_batch_row` `r` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `r`.`product_id`) WHERE `r`.`product_batch_id` = '" . $id . "' AND `r`.`result` != 'error' AND `p`.`date_modified` >= '" . $begun . "' LIMIT 5")->num_rows == 5;
	}

	/**
	 * @param ?array<int, string> $create
	 */
	private function launch(int $id, ?array $create, ?callable $check = null): bool {
		$batch = $this->get($id);

		// Two may have started at the same moment
		if (!$batch || !isset($batch['setting']['rules']) || $this->running($id)) {
			return false;
		}

		if ($check && ($batch['state'] != 'previewed' || !$check($batch))) {
			return false;
		}

		// It stopped while it was being taken back
		if ($batch['state'] == 'stopped' && $this->isUndo($batch)) {
			return $this->back($batch);
		}

		if ($create !== null && array_diff($batch['setting']['rules']['create'], $create)) {
			$batch['setting']['rules']['create'] = array_values(array_intersect($batch['setting']['rules']['create'], $create));

			$this->save($id, ['setting' => $batch['setting']]);
		}

		// Go on where it stopped
		if ($this->canGoOn($batch)) {
			$this->save($id, ['state' => 'run', 'message' => '']);

			return true;
		}

		return $this->begin($id, 'run', ['ready', 'previewed']);
	}

	/**
	 * It stopped, and everything is there that it needs to go on
	 *
	 * @param array<string, mixed> $batch
	 */
	public function canGoOn(array $batch): bool {
		return $batch['state'] == 'stopped' && !empty($batch['position']['phase']);
	}

	/**
	 * Was it being taken back when it stopped?
	 *
	 * @param array<string, mixed> $batch
	 */
	public function isUndo(array $batch): bool {
		return !empty($batch['position']['undo']) || ($batch['position']['phase'] ?? '') == 'undo';
	}

	/**
	 * Is its list about what was saved? Until an import has forgotten the preview, it is that.
	 *
	 * @param array<string, mixed> $batch
	 */
	public function hasSaved(array $batch): bool {
		return in_array($batch['state'], ['run', 'stopped', 'done', 'undo', 'undone'], true) && ($batch['position']['phase'] ?? '') != 'clear';
	}

	/**
	 * Take back what an import did
	 */
	public function undo(int $id): bool {
		return !$this->running($id) && $this->alone($id, true, function () use ($id): bool {
			$batch = $this->get($id);

			return $batch && !$this->running($id) && $this->canUndo($batch) && $this->back($batch);
		});
	}

	/**
	 * @param array<string, mixed> $batch
	 */
	private function back(array $batch): bool {
		$position = $batch['position'];

		// It was still forgetting the preview: nothing is saved, and what is in the list would have been
		if (($position['phase'] ?? '') == 'clear') {
			$this->save($batch['product_batch_id'], ['state' => 'ready', 'position' => [], 'message' => '']);
		} else {
			// New products that somebody changed since then are not deleted
			if (!$this->isUndo($batch)) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_batch_row` `r` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `r`.`product_id`) SET `r`.`before` = '{\"edited\":1}' WHERE `r`.`product_batch_id` = '" . $batch['product_batch_id'] . "' AND `r`.`result` = 'new' AND `p`.`date_modified` > '" . $this->db->escape($batch['date_modified']) . "'");
			}

			// An automatic import would do the same again with the next file
			if ($batch['import_schedule_id']) {
				$this->db->query("UPDATE `" . DB_PREFIX . "import_schedule` SET `status` = '0', `message` = IF(`state` = 'wait', `message`, '{\"code\":\"undone\"}'), `date_modified` = NOW() WHERE `import_schedule_id` = '" . $batch['import_schedule_id'] . "'");
			}

			// What it does is kept apart from where it is: it may break off after its last product
			$this->save($batch['product_batch_id'], ['state' => 'undo', 'position' => ['undo' => 1, 'phase' => 'undo', 'last' => 0, 'open' => $position['open'] ?? null, 'added' => $position['added'] ?? []], 'message' => '']);
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $batch
	 */
	public function canUndo(array $batch): bool {
		return in_array($batch['state'], ['done', 'stopped'], true) && strtotime($batch['date_finished'] ?: $batch['date_modified']) > strtotime('-' . self::DAYS . ' days');
	}

	/**
	 * Stop for now
	 *
	 * @param int    $id
	 * @param string $state only when it is doing this: run or preview
	 *
	 * @return bool false when the last step of it is still saving
	 */
	public function stop(int $id, string $state = ''): bool {
		// A preview that is not wanted any more is nothing
		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `state` = IF(`state` = 'run', 'stopped', 'ready'), `date_finished` = IF(`state` = 'stopped', NOW(), NULL), `date_modified` = NOW() WHERE `product_batch_id` = '" . $id . "' AND `state` IN (" . (in_array($state, ['run', 'preview'], true) ? "'" . $state . "'" : "'run', 'preview'") . ")");

		// Who asks for one state waits by itself, see alone()
		if ($state != '') {
			return true;
		}

		// The step that goes on saves its last products first. Who looks now has to see them too.
		$lock = self::lock(($this->get($id)['state'] ?? '') == 'stopped' ? 0 : $id);

		if (!$this->take($lock, 50)) {
			return false;
		}

		$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");

		return true;
	}

	/**
	 * Another import that is saving products
	 *
	 * @return array<string, mixed>
	 */
	public function running(int $id = 0): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_batch` WHERE `state` IN ('run', 'undo') AND `product_batch_id` != '" . $id . "' ORDER BY `product_batch_id` LIMIT 1")->row;

		return $row ? self::decode($row) : [];
	}

	/**
	 * Go on for some seconds
	 *
	 * @param int   $id
	 * @param float $seconds
	 *
	 * @return array<string, mixed> state, busy (call it again), part (0 to 1), phase and message
	 */
	public function step(int $id, float $seconds = 5.0): array {
		$until = microtime(true) + $seconds;
		$batch = $this->get($id);

		if (!$batch || !in_array($batch['state'], self::BUSY, true)) {
			return $this->progress($batch);
		}

		$state = $batch['state'];

		// Only one at a time saves products. Reading and looking disturbs nobody.
		$lock = self::lock(in_array($state, ['run', 'undo'], true) ? 0 : $id);

		if (!$this->take($lock, 1)) {
			// Another window does it
			return $this->progress($batch);
		}

		try {
			// It may have gone on while this waited, or it does something else now
			$batch = $this->get($id);

			match (($batch['state'] ?? '') == $state ? $state : '') {
				'read'           => $this->read($batch, $until),
				'preview', 'run' => $this->work($batch, $until),
				'undo'           => $this->takeBack($batch, $until),
				default          => null
			};
		} catch (\Throwable $e) {
			$this->registry->get('log')->write('Import ' . $id . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());

			$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `state` = '" . (['preview' => 'ready', 'read' => 'error'][$state] ?? 'stopped') . "', `message` = 'failed', `date_finished` = NOW(), `date_modified` = NOW() WHERE `product_batch_id` = '" . $id . "' AND `state` IN ('" . $state . "', 'stopped')");
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
		}

		return $this->progress($this->get($id));
	}

	/**
	 * Do something with an import while no step of it goes on. What a step still writes would undo it.
	 *
	 * @param int      $id
	 * @param bool     $all  and no step of another one that saves products
	 * @param callable $task
	 * @param int      $seconds how long to wait for others
	 *
	 * @return bool what the task says, or false when somebody else is at it for too long
	 */
	private function alone(int $id, bool $all, callable $task, int $seconds = 20): bool {
		$locks = [];

		try {
			foreach ($all ? [self::lock(), self::lock($id)] : [self::lock($id)] as $lock) {
				if (!$this->take($lock, $seconds)) {
					return false;
				}

				$locks[] = $lock;
			}

			return $task();
		} finally {
			foreach (array_reverse($locks) as $lock) {
				$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
			}
		}
	}

	private function take(string $lock, int $seconds): bool {
		return (bool)(int)($this->db->query("SELECT GET_LOCK('" . $lock . "', " . $seconds . ") AS `ok`")->row['ok'] ?? 0);
	}

	/**
	 * @param int $id of one import, or 0 for all that save products
	 */
	private static function lock(int $id = 0): string {
		return 'fc_import_' . substr(hash('sha256', DB_DATABASE . DB_PREFIX), 0, 16) . ($id ? '_' . $id : '');
	}

	/**
	 * @param array<string, mixed> $batch
	 *
	 * @return array<string, mixed>
	 */
	public function progress(array $batch): array {
		return [
			'state'   => $batch['state'] ?? '',
			'busy'    => in_array($batch['state'] ?? '', self::BUSY, true),
			'part'    => round((float)($batch['position']['part'] ?? 0), 4),
			'phase'   => ($batch['position']['phase'] ?? '') == 'links' ? 'related' : $batch['position']['phase'] ?? '',
			'message' => $batch['message'] ?? ''
		];
	}

	/**
	 * Delete an import with all that is known about it. The products stay as they are.
	 *
	 * @return bool false while it is saving
	 */
	public function delete(int $id): bool {
		$state = $this->state($id);

		if ($state === '' || in_array($state, ['run', 'undo'], true)) {
			return false;
		}

		$this->stop($id, 'preview');

		// The last step of one that was stopped may still be saving
		return $this->alone($id, $state == 'stopped', function () use ($id): bool {
			$batch = $this->get($id);

			if (!$batch || in_array($batch['state'], ['run', 'undo'], true)) {
				return false;
			}

			$this->remove($id, $batch['folder']);

			return true;
		});
	}

	private function remove(int $id, string $folder): void {
		$this->drop($folder);

		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_batch` WHERE `product_batch_id` = '" . $id . "'");
	}

	/**
	 * Files that nobody goes on with, and what is too old to be taken back
	 *
	 * @return void
	 */
	public function clean(): void {
		$old = "(`date_modified` < DATE_SUB(NOW(), INTERVAL " . self::DAYS . " DAY)";
		$sql = "SELECT *, " . $old . ") AS `old` FROM `" . DB_PREFIX . "product_batch` WHERE `product_batch_id` NOT IN (SELECT `product_batch_id` FROM `" . DB_PREFIX . "import_schedule` WHERE `state` = 'wait') AND ((" . $old . ") OR (`date_modified` < DATE_SUB(NOW(), INTERVAL 2 DAY) AND `state` NOT IN ('done', 'undone') AND `message` != 'old:import')))";

		foreach ($this->db->query($sql . " LIMIT 100")->rows as $row) {
			// Somebody may go on with it right now: then it is not old any more. One that is busy waits until the next time.
			$this->alone((int)$row['product_batch_id'], in_array($row['state'], ['run', 'undo', 'stopped'], true), function () use ($sql, $row): bool {
				$row = $this->db->query($sql . " AND `product_batch_id` = '" . (int)$row['product_batch_id'] . "'")->row;

				if ($row) {
					$this->expire(self::decode($row));
				}

				return true;
			}, 0);
		}

		// Folders of imports that are not in the list any more
		foreach (glob(self::folder('') . '*-*', GLOB_ONLYDIR) ?: [] as $folder) {
			if (filemtime($folder) < time() - 172800 && !$this->db->query("SELECT `product_batch_id` FROM `" . DB_PREFIX . "product_batch` WHERE `folder` = '" . $this->db->escape(basename($folder)) . "' LIMIT 1")->num_rows) {
				$this->drop(basename($folder));
			}
		}
	}

	/**
	 * @param array<string, mixed> $batch that nobody goes on with
	 */
	private function expire(array $batch): void {
		$id = $batch['product_batch_id'];

		// One that was just starting has not saved anything
		if ($batch['old'] || !in_array($batch['state'], ['run', 'undo', 'stopped'], true) || ($batch['state'] != 'undo' && ($batch['position']['phase'] ?? '') == 'clear')) {
			$this->remove($id, $batch['folder']);

			return;
		}

		$this->drop($batch['folder']);

		// It cannot go on without its file, but it can still be taken back. Taking it back needs no file.
		$position = $this->isUndo($batch) ? $batch['position'] : ['open' => $batch['position']['open'] ?? null, 'added' => $batch['position']['added'] ?? []];

		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `state` = 'stopped', `message` = 'old:import', `position` = '" . $this->db->escape(self::encode($position)) . "', `date_finished` = COALESCE(`date_finished`, `date_modified`) WHERE `product_batch_id` = '" . $id . "'");
	}

	/*
	 * Profiles: the columns and rules for the files of a supplier
	 */

	/**
	 * @return array<int, array<string, mixed>> import_profile_id, name, setting
	 */
	public function profiles(): array {
		return array_map(static fn (array $row): array => ['import_profile_id' => (int)$row['import_profile_id'], 'name' => $row['name'], 'setting' => (array)json_decode($row['setting'], true)], $this->db->query("SELECT * FROM `" . DB_PREFIX . "import_profile` ORDER BY `name`")->rows);
	}

	/**
	 * @param int|string $which its number or its name
	 *
	 * @return array<string, mixed>
	 */
	public function profile(int|string $which): array {
		foreach ($this->profiles() as $profile) {
			if (is_int($which) ? $profile['import_profile_id'] === $which : fc_strtolower($profile['name']) === fc_strtolower(trim($which))) {
				return $profile;
			}
		}

		return [];
	}

	/**
	 * Keep the columns and rules of an import under a name. One with this name is replaced.
	 */
	public function keep(int $id, string $name): int {
		$batch = $this->get($id);
		$name = trim(mb_substr($name, 0, 64, 'UTF-8'));

		if (!$batch || !isset($batch['setting']['rules']) || $name === '') {
			return 0;
		}

		$setting = $batch['setting'];
		$columns = [];

		// By the name of the column: next time it may be at another place
		foreach ($setting['columns'] as $place => $column) {
			$columns[] = ['name' => $setting['header'] ? ($setting['names'][$place] ?? '') : '', 'place' => $place] + $column;
		}

		$data = [
			'reading' => array_intersect_key($setting['reading'], ['charset' => 1, 'delimiter' => 1]) + (isset($setting['reading']['sheets']) ? ['sheet_name' => $setting['reading']['sheets'][$setting['reading']['sheet']] ?? '', 'sheet_only' => count($setting['reading']['sheets']) == 1] : []),
			'header'  => $setting['header'],
			'names'   => $setting['header'] ? array_values(array_filter($setting['names'], static fn (string $name): bool => $name !== '')) : [],
			'columns' => $columns,
			'fixed'   => $setting['fixed'],
			'rules'   => array_diff_key($setting['rules'], ['create' => 1])
		];

		$have = $this->profile($name);
		$sql = "`" . DB_PREFIX . "import_profile` SET `name` = '" . $this->db->escape($name) . "', `setting` = '" . $this->db->escape((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . "', `date_modified` = NOW()";

		if ($have) {
			$this->db->query("UPDATE " . $sql . " WHERE `import_profile_id` = '" . $have['import_profile_id'] . "'");
		} else {
			$this->db->query("INSERT INTO " . $sql);
		}

		return $have ? $have['import_profile_id'] : $this->db->getLastId();
	}

	public function deleteProfile(int $import_profile_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "import_profile` WHERE `import_profile_id` = '" . $import_profile_id . "'");
	}

	/**
	 * Use a profile for a file that was read
	 */
	public function useProfile(int $id, int|string $which): bool {
		$this->stop($id, 'preview');

		return $this->alone($id, false, fn (): bool => $this->apply($id, $which));
	}

	private function apply(int $id, int|string $which): bool {
		$batch = $this->get($id);
		$profile = $this->profile($which);

		if (!$profile || !in_array($batch['state'] ?? '', ['ready', 'preview', 'previewed'], true)) {
			return false;
		}

		$setting = $this->guess($batch, null, $profile) + $batch['setting'];
		$setting['rules']['create'] = $batch['setting']['rules']['create'] ?? [];

		$this->save($id, ['state' => 'ready', 'setting' => $setting, 'position' => []]);

		return true;
	}

	/**
	 * What a column is called: its name in the file, or its letters
	 *
	 * @param array<string, mixed> $setting
	 */
	public static function title(array $setting, int $place): string {
		$name = Cells::text($setting['names'][$place] ?? '');

		return $name !== '' ? $name : self::letters($place);
	}

	/**
	 * A, B ... Z, AA
	 */
	public static function letters(int $place): string {
		$letters = '';

		for ($place++; $place > 0; $place = intdiv($place - 1, 26)) {
			$letters = chr(65 + ($place - 1) % 26) . $letters;
		}

		return $letters;
	}

	/*
	 * Steps
	 */

	/**
	 * @param array<string, mixed> $batch
	 */
	private function read(array $batch, float $until): void {
		$id = $batch['product_batch_id'];

		$reader = new Reader(self::folder($batch['folder']));

		try {
			$position = $reader->read($batch['setting']['reading'], $batch['position'], $until);
		} catch (\RuntimeException $e) {
			$this->fail($id, $e->getMessage());

			return;
		}

		if ($position['phase'] != 'done') {
			$this->save($id, ['position' => $position]);

			return;
		}

		$setting = ['rows' => $position['rows'], 'width' => $position['width'] ?? 0, 'size' => (int)filesize(self::folder($batch['folder']) . 'rows')] + $batch['setting'];

		$profile = $setting['profile'] === '' ? [] : $this->profile($setting['profile']);

		$this->save($id, ['state' => 'ready', 'setting' => $this->guess(['setting' => $setting] + $batch, null, $profile ?: null) + $setting, 'position' => []]);

		$reader->clean();
	}

	/**
	 * @param array<string, mixed> $batch
	 */
	private function work(array $batch, float $until): void {
		$id = $batch['product_batch_id'];
		$live = $batch['state'] == 'run';

		$position = (new Runner($this->registry, $this, $batch, new Reader(self::folder($batch['folder']))))->go($until);

		if ($position['phase'] != 'done') {
			return;
		}

		// Somebody who stopped an import after its last product came too late
		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `state` = '" . ($live ? 'done' : 'previewed') . "', `date_finished` = NOW(), `date_modified` = NOW() WHERE `product_batch_id` = '" . $id . "' AND `state` IN (" . ($live ? "'run', 'stopped'" : "'preview'") . ")");

		if ($live) {
			$this->drop($batch['folder']);
		}
	}

	/**
	 * @param array<string, mixed> $batch
	 */
	private function takeBack(array $batch, float $until): void {
		$position = (new Undo($this->registry, $this, $batch))->go($until);

		if ($position['phase'] == 'done') {
			$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `state` = 'undone', `date_finished` = NOW(), `date_modified` = NOW() WHERE `product_batch_id` = '" . $batch['product_batch_id'] . "'");

			$this->drop($batch['folder']);
		}
	}

	/**
	 * Where it is. This is saved together with the products.
	 *
	 * @param array<string, mixed> $position
	 */
	public function mark(int $id, array $position): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET `position` = '" . $this->db->escape(self::encode($position)) . "', `date_modified` = NOW() WHERE `product_batch_id` = '" . $id . "'");
	}

	/**
	 * Is it still wanted?
	 */
	public function state(int $id): string {
		return (string)($this->db->query("SELECT `state` FROM `" . DB_PREFIX . "product_batch` WHERE `product_batch_id` = '" . $id . "'")->row['state'] ?? '');
	}

	/**
	 * @param array<int, string> $states
	 */
	private function begin(int $id, string $state, array $states): bool {
		$batch = $this->get($id);

		if (!$batch || !in_array($batch['state'], $states, true) || $this->problems($batch['setting'])) {
			return false;
		}

		$this->save($id, ['state' => $state, 'position' => ['phase' => 'clear'], 'message' => ''] + ($state == 'preview' ? ['setting' => ['begun' => date('Y-m-d H:i:s')] + $batch['setting']] : []));

		return true;
	}

	/*
	 * Settings
	 */

	/**
	 * What the columns are and how numbers are written, from the first rows
	 *
	 * @param array<string, mixed>  $batch
	 * @param ?int                  $header  number of the row with the names, 0 when there is none, null to find it
	 * @param ?array<string, mixed> $profile
	 *
	 * @return array<string, mixed> header, names, columns, fixed, rules, profile
	 */
	private function guess(array $batch, ?int $header = null, ?array $profile = null): array {
		$rows = (new Reader(self::folder($batch['folder'])))->rows(0, 200)[0];
		$names = $columns = [];

		// Somebody said which row it is when the profile was made
		if ($header === null && $profile) {
			$header = $this->header($profile['setting'], $rows);
		}

		if ($header === null) {
			$header = 0;

			foreach (array_slice($rows, 0, 20) as [$number, $cells]) {
				$found = $this->fields()->recognise($cells);

				if (count($found) > count($columns)) {
					[$header, $names, $columns] = [$number, $cells, $found];
				}
			}

			// Nothing that is known. When the first full row has only words, these are the names.
			if (!$columns) {
				foreach (array_slice($rows, 0, 20) as [$number, $cells]) {
					$cells = array_filter(array_map([Cells::class, 'text'], $cells), static fn (string $text): bool => $text !== '');

					if (count($cells) >= max(2, 0.6 * max(array_map(static fn (array $row): int => count(array_filter($row[1], static fn (mixed $cell): bool => Cells::text($cell) !== '')), $rows)))) {
						if (!array_filter($cells, static fn (string $text): bool => Cells::number($text) !== null)) {
							$header = $number;
						}

						break;
					}
				}
			}
		}

		foreach ($rows as [$number, $cells]) {
			if ($number == $header) {
				$names = $cells;
				$columns = $this->fields()->recognise($cells);
			}
		}

		$names = array_map(static fn (mixed $name): string => mb_substr(Cells::text($name), 0, 255, 'UTF-8'), $header ? $names : []);
		$sample = array_values(array_filter($rows, static fn (array $row): bool => $row[0] > $header));

		// A profile that knows this file
		$profile ??= $this->fits($names, $columns);

		$setting = ['header' => $header, 'names' => $names, 'columns' => $columns, 'fixed' => [], 'profile' => ''];
		$rules = self::RULES;

		if ($profile) {
			$setting['profile'] = $profile['name'];
			$setting['columns'] = $this->places((array)($profile['setting']['columns'] ?? []), $names, $header);
			$setting['fixed'] = $this->fixed((array)($profile['setting']['fixed'] ?? []));
			$rules = $this->rules((array)($profile['setting']['rules'] ?? []));
		} else {
			$rules['decimal'] = $this->decimal($batch['setting']['reading'], $columns, $sample);
			$rules['dates'] = Cells::order($this->cells($columns, $sample, ['date_available', 'sale_start', 'sale_end']));
			$rules['match'] = $this->matching($columns, $sample);
		}

		$rules['create'] = $batch['setting']['rules']['create'] ?? [];

		return ['rules' => $rules] + $setting;
	}

	/**
	 * Columns of a profile in this file
	 *
	 * @param array<int, array<string, mixed>> $columns
	 * @param array<int, string>               $names
	 *
	 * @return array<int, array<string, string>>
	 */
	private function places(array $columns, array $names, int $header): array {
		$places = [];
		$names = array_map(static fn (string $name): string => mb_strtolower($name, 'UTF-8'), $names);

		foreach ($columns as $column) {
			$name = mb_strtolower((string)($column['name'] ?? ''), 'UTF-8');
			$place = $header && $name !== '' ? array_search($name, $names, true) : (int)($column['place'] ?? 0);

			if ($place !== false && !isset($places[$place]) && ($column = $this->fields()->clean($column))) {
				$places[$place] = $column;
			}
		}

		ksort($places);

		return $places;
	}

	/**
	 * The row with the names in a file of this profile
	 *
	 * @param array<string, mixed>                            $setting of the profile
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 *
	 * @return ?int its number, 0 when these files have none, or null when it is not clear
	 */
	private function header(array $setting, array $rows): ?int {
		if (empty($setting['header'])) {
			return 0;
		}

		$small = static fn (mixed $name): string => mb_strtolower(Cells::text($name), 'UTF-8');
		$wanted = array_filter(array_map(static fn (array $column): string => $small($column['name'] ?? ''), $setting['columns'] ?? []), static fn (string $name): bool => $name !== '');
		$header = null;
		$most = 0;

		foreach (array_slice($rows, 0, 20) as [$number, $cells]) {
			$found = count(array_intersect($wanted, array_map($small, $cells)));

			// Another row may have the same words: then it is the one that was chosen
			if ($found > $most || ($found && $found == $most && $number == $setting['header'])) {
				$header = $number;
				$most = $found;
			}
		}

		return $header;
	}

	/**
	 * The profile for files like this one: all its columns are there, and none that would be known and was not there when it was made. So
	 * the prices of a supplier are not worked out again for a file of the shop itself. That one has the numbers of the products and no
	 * column that is not known.
	 *
	 * @param array<int, string>                $names
	 * @param array<int, array<string, string>> $columns those that are known by their names
	 *
	 * @return array<string, mixed>
	 */
	private function fits(array $names, array $columns): array {
		$own = in_array('id', array_column($columns, 'field'), true) && !array_filter(array_diff_key($names, $columns), static fn (string $name): bool => $name !== '');
		$small = static fn (array $names): array => array_filter(array_map(static fn (mixed $name): string => mb_strtolower((string)$name, 'UTF-8'), $names), static fn (string $name): bool => $name !== '');
		$known = $small(array_intersect_key($names, $columns));
		$names = $small($names);
		$best = [];
		$most = 1;

		foreach ($names ? $this->profiles() : [] as $profile) {
			$rules = (array)($profile['setting']['rules'] ?? []) + self::RULES;

			if ($own && ((float)$rules['percent'] || $rules['round'] !== '' || $rules['tax'] != 'without')) {
				continue;
			}

			$wanted = $small(array_column($profile['setting']['columns'] ?? [], 'name'));

			if (count($wanted) > $most && count($wanted) == count($profile['setting']['columns']) && !array_diff($wanted, $names) && !array_diff($known, $wanted, $small($profile['setting']['names'] ?? []))) {
				$best = $profile;
				$most = count($wanted);
			}
		}

		return $best;
	}

	/**
	 * Cells of these fields
	 *
	 * @param array<int, array<string, string>>               $columns
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 * @param array<int, string>                              $fields
	 *
	 * @return array<int, mixed>
	 */
	private function cells(array $columns, array $rows, array $fields): array {
		$cells = [];

		foreach ($columns as $place => $column) {
			if (in_array($column['field'], $fields, true)) {
				foreach ($rows as [, $row]) {
					if (Cells::text($row[$place] ?? '') !== '') {
						$cells[] = $row[$place];
					}
				}
			}
		}

		return $cells;
	}

	/**
	 * @param array<string, mixed>                            $reading
	 * @param array<int, array<string, string>>               $columns
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 */
	private function decimal(array $reading, array $columns, array $rows): string {
		$found = Cells::decimal($this->cells($columns, $rows, ['price', 'sale_price', 'weight', 'length', 'width', 'height', 'contents']));

		if ($found !== '') {
			return $found;
		}

		// Where the comma is the decimal sign, Excel puts ; between the cells
		return $reading['kind'] == 'csv' && $reading['delimiter'] == ';' ? ',' : '.';
	}

	/**
	 * How the products are found. The numbers of another shop mean other products here: they count only when these are the same.
	 *
	 * @param array<int, array<string, string>>               $columns
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 */
	private function matching(array $columns, array $rows): string {
		$have = [];

		foreach ($columns as $place => $column) {
			$have[$column['field'] == 'code' ? $column['arg'] : $column['field']] ??= $place;
		}

		// The first one that nearly all products have
		$others = [];

		foreach (array_unique(['SKU', 'model', ...$this->fields()->codes()]) as $match) {
			if (isset($have[$match])) {
				$filled = count(array_filter($rows, static fn (array $row): bool => Cells::text($row[1][$have[$match]] ?? '') !== ''));

				$others[$match] = min(0.9, $filled / max(1, count($rows)));
			}
		}

		arsort($others);

		$other = (string)array_key_first($others);

		if (isset($have['id'])) {
			if (!$others) {
				return 'id';
			}

			$change = new ProductChange($this->registry);
			$ids = [];

			foreach ($rows as [, $cells]) {
				$id = Cells::text($cells[$have['id']] ?? '');
				$value = Cells::text($cells[$have[$other]] ?? '');

				if (ctype_digit($id) && $value !== '') {
					$ids[$id] = $value;
				}
			}

			$ids = array_slice($ids, 0, 50, true);
			$states = $change->read(array_keys($ids), ['product_code']);
			$same = 0;

			foreach ($ids as $id => $value) {
				$now = $other == 'model' ? $states[$id]['model'] ?? '' : $states[$id]['product_code'][$other] ?? '';

				$same += (int)(html_entity_decode((string)$now, ENT_QUOTES, 'UTF-8') === $value);
			}

			if ($ids && $same >= count($ids) / 2) {
				return 'id';
			}
		}

		return $other;
	}

	/**
	 * @param array<string, mixed> $have
	 * @param array<string, mixed> $wanted
	 *
	 * @return array<string, mixed>
	 */
	private function reading(array $have, array $wanted): array {
		if ($have['kind'] == 'xlsx') {
			if (isset($wanted['sheet']) && isset($have['sheets'][(int)$wanted['sheet']])) {
				$have['sheet'] = (int)$wanted['sheet'];
			}

			return $have;
		}

		if (in_array($wanted['charset'] ?? '', Charset::all(), true)) {
			$have['charset'] = $wanted['charset'];
		}

		if (in_array($wanted['delimiter'] ?? '', self::DELIMITERS, true)) {
			$have['delimiter'] = $wanted['delimiter'];
		}

		return $have;
	}

	/**
	 * @param array<int|string, mixed> $fixed
	 *
	 * @return array<int, array<string, string>>
	 */
	private function fixed(array $fixed): array {
		$clean = [];

		foreach (array_slice($fixed, 0, 50) as $row) {
			$column = $this->fields()->clean($row);
			$value = is_array($row) && is_scalar($row['value'] ?? null) ? mb_substr(trim((string)$row['value']), 0, 5000, 'UTF-8') : '';

			// How a product is found cannot be the same for all
			if ($column && $value !== '' && !in_array($column['field'], ['id', 'model', 'code', 'variant', 'main'], true)) {
				$clean[] = $column + ['value' => $value];
			}
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $rules
	 *
	 * @return array<string, mixed>
	 */
	private function rules(array $rules): array {
		$clean = self::RULES;

		foreach (self::CHOICES as $name => $choices) {
			if (isset($rules[$name]) && in_array($rules[$name], $choices, true)) {
				$clean[$name] = $rules[$name];
			}
		}

		$match = is_string($rules['match'] ?? null) ? $rules['match'] : '';

		if (in_array($match, ['id', 'model', ...$this->fields()->codes()], true)) {
			$clean['match'] = $match;
		}

		$percent = Cells::number($rules['percent'] ?? 0, '.');

		$clean['percent'] = max(-99.0, min(1000.0, round((float)$percent, 4)));

		foreach (['brands', 'categories'] as $name) {
			$clean[$name] = array_values(array_unique(array_filter(array_map('intval', array_filter((array)($rules[$name] ?? []), 'is_scalar')), static fn (int $id): bool => $id > 0)));
		}

		$clean['create'] = array_values(array_intersect(array_keys(ProductNames::ADD), (array)($rules['create'] ?? [])));

		return $clean;
	}

	/*
	 * Keeping it
	 */

	/**
	 * The file cannot be used
	 */
	private function fail(int $id, string $message): void {
		$this->save($id, ['state' => 'error', 'message' => mb_substr($message, 0, 255, 'UTF-8')]);
	}

	/**
	 * @param array<string, mixed> $data state, setting, position, message
	 */
	private function save(int $id, array $data): void {
		$set = '';

		foreach ($data as $name => $value) {
			$set .= "`" . $name . "` = '" . $this->db->escape(is_array($value) ? self::encode($value) : (string)$value) . "', ";
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "product_batch` SET " . $set . "`date_modified` = NOW() WHERE `product_batch_id` = '" . $id . "'");
	}

	/**
	 * @param array<int|string, mixed> $value
	 */
	public static function encode(array $value): string {
		return $value ? (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION) : '';
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private static function decode(array $row): array {
		foreach (['setting', 'position'] as $key) {
			$row[$key] = (array)json_decode($row[$key] ?: '[]', true);
		}

		return ['product_batch_id' => (int)$row['product_batch_id'], 'user_id' => (int)$row['user_id'], 'import_schedule_id' => (int)($row['import_schedule_id'] ?? 0)] + $row;
	}

	private static function folder(string $name): string {
		return DIR_STORAGE . 'import/' . ($name === '' ? '' : basename($name) . '/');
	}

	/**
	 * Delete the files of an import
	 */
	private function drop(string $folder): void {
		if ($folder === '' || !is_dir(self::folder($folder))) {
			return;
		}

		foreach (scandir(self::folder($folder)) ?: [] as $file) {
			if (is_file(self::folder($folder) . $file)) {
				@unlink(self::folder($folder) . $file);
			}
		}

		@rmdir(self::folder($folder));
	}
}
