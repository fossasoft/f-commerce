<?php
namespace Fcommerce\System\Library\Import;

use Fcommerce\System\Library\BackOffice;
use Fcommerce\System\Library\ProductImport;
use Fcommerce\System\Library\ProductNames;
use Fcommerce\System\Library\Secret;

/**
 * Class Schedule
 *
 * Files that the shop fetches and imports by itself: the price list of a supplier, every night. The page Catalog > Import, the scheduled
 * task import_auto and php fc product fetch use it.
 *
 * Each time it fetches the file, makes the preview, and looks whether something is strange: see limits(). Then nothing is saved, and the
 * preview waits for somebody. Otherwise it imports, in the name of the user who set it up and with the rights this user has now.
 *
 *   ''     nothing goes on
 *   work   a file is being read, looked at or imported. The next call goes on with it.
 *   wait   the preview waits for somebody, and message says why
 *   look   somebody fetched the file to look at it
 *
 * @package Fcommerce\System\Library\Import
 */
class Schedule {
	/**
	 * When it says that something is strange. In per cent, or nothing to leave it out.
	 *
	 *   rows    the file has so many fewer rows than the last time
	 *   errors  so many rows have an error
	 *   price   a price changes by so much ...
	 *   prices  ... on so many products
	 *   stock   so many products would have no stock any more, or be switched off
	 *   zero    1: a price becomes 0
	 */
	public const LIMITS = ['rows' => 20.0, 'errors' => 10.0, 'price' => 30.0, 'prices' => 5.0, 'stock' => 20.0, 'zero' => 1.0];
	public const SETTING = ['cycle' => 'day', 'every' => 1, 'hour' => 3, 'days' => [1, 2, 3, 4, 5, 6, 7], 'mail' => 'problem', 'email' => '', 'limits' => self::LIMITS];
	/**
	 * Hours between two times
	 */
	public const EVERY = [1, 2, 3, 4, 6, 8, 12];
	public const MAILS = ['problem', 'always', 'never'];
	/**
	 * Messages about something that somebody has to look at
	 */
	private const PROBLEMS = ['fetch', 'file', 'failed', 'gone', 'stopped', 'owner', 'profile', 'other'];
	/**
	 * A few products are never too many
	 */
	private const FEW = 5;
	private object $db;
	private ProductImport $import;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry of the admin
	 */
	public function __construct(private \Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->import = new ProductImport($registry);
	}

	/**
	 * Is there something to do? This is asked every hour, before the admin is started for it.
	 */
	public static function waits(object $db): bool {
		return (bool)$db->query("SELECT `import_schedule_id` FROM `" . DB_PREFIX . "import_schedule` WHERE `state` = 'work' OR (`status` = '1' AND `date_next` <= NOW()) OR `message` LIKE '%\"unsent\":1%' LIMIT 1")->num_rows;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function list(): array {
		return array_map(fn (array $row): array => $this->fresh(self::decode($row)), $this->db->query("SELECT * FROM `" . DB_PREFIX . "import_schedule` ORDER BY `name`, `import_schedule_id`")->rows);
	}

	/**
	 * @param int|string $which its number or its name
	 *
	 * @return array<string, mixed> nothing when there is none
	 */
	public function get(int|string $which): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "import_schedule` WHERE " . (is_int($which) ? "`import_schedule_id` = '" . $which . "'" : "`name` = '" . $this->db->escape(trim($which)) . "'") . " LIMIT 1")->row;

		return $row ? $this->fresh(self::decode($row)) : [];
	}

	/**
	 * Does somebody have to look?
	 *
	 * @param array<string, mixed> $row
	 */
	public function isProblem(array $row): bool {
		return $row['state'] == 'wait' || in_array($row['message']['code'] ?? '', self::PROBLEMS, true);
	}

	/**
	 * What happened, in words
	 *
	 * @param array<string, mixed> $message
	 *
	 * @return array{text: string, reasons: array<int, string>} without HTML
	 */
	public function words(array $message): array {
		$texts = $this->registry->get('load')->texts('catalog/import');
		$code = (string)($message['code'] ?? '');
		$word = (string)($message['word'] ?? '');

		if ($code === '') {
			return ['text' => '', 'reasons' => []];
		}

		$text = match ($code) {
			'fetch', 'file' => $this->error($word),
			'other'         => sprintf($texts['auto_said_other'], $word),
			default         => $texts['auto_said_' . $code] ?? $code
		};

		$totals = [];

		foreach ((array)($message['totals'] ?? []) as $name => $total) {
			$totals[] = ($texts['text_total_' . $name] ?? $name) . ': ' . $total;
		}

		return [
			'text'    => $text . ($totals ? ' ' . implode(', ', $totals) . '.' : ''),
			'reasons' => array_map(static fn (array $reason): string => sprintf($texts['auto_why_' . $reason[0]] ?? $reason[0], ...array_slice($reason, 1)), array_values((array)($message['reasons'] ?? [])))
		];
	}

	/**
	 * Why a file could not be fetched or read, in words
	 *
	 * @param string $message code, or code:more
	 */
	public function error(string $message): string {
		$texts = $this->registry->get('load')->texts('catalog/import');
		[$code, $more] = explode(':', $message, 2) + [1 => ''];

		foreach (['error_fetch_' . $code . ($code == 'answer' && $more === '' ? '_none' : ''), 'error_' . $code] as $key) {
			if (isset($texts[$key])) {
				return sprintf($texts[$key], $code == 'rows' ? number_format(Reader::ROWS, 0, '', $this->registry->get('language')->get('thousand_point')) : $more);
			}
		}

		return $texts['error_failed'];
	}

	/**
	 * What has to be put right before it can be saved
	 *
	 * @param array<string, mixed> $data name, url, import_profile_id, setting
	 *
	 * @return array<string, string> field => code of a text
	 */
	public function problems(int $import_schedule_id, array $data): array {
		$problems = [];
		$name = trim((string)($data['name'] ?? ''));

		if ($name === '' || mb_strlen($name, 'UTF-8') > 64) {
			$problems['name'] = 'auto_name';
		} elseif ($this->db->query("SELECT `import_schedule_id` FROM `" . DB_PREFIX . "import_schedule` WHERE `name` = '" . $this->db->escape($name) . "' AND `import_schedule_id` != '" . $import_schedule_id . "'")->num_rows) {
			$problems['name'] = 'auto_twice';
		}

		$part = parse_url(trim((string)($data['url'] ?? '')));

		if (!$part || !in_array(strtolower($part['scheme'] ?? ''), ['http', 'https'], true) || empty($part['host'])) {
			$problems['url'] = 'auto_address';
		} elseif (isset($part['user']) || isset($part['pass'])) {
			$problems['url'] = 'auto_login';
		}

		if (!$this->import->profile((int)($data['import_profile_id'] ?? 0))) {
			$problems['profile'] = 'auto_profile';
		}

		$email = trim((string)($data['setting']['email'] ?? ''));

		if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$problems['email'] = 'auto_email';
		}

		return $problems;
	}

	/**
	 * @param int                  $import_schedule_id 0 for a new one
	 * @param array<string, mixed> $data               name, url, username, password (null: as it is), import_profile_id, status, setting
	 * @param int                  $user_id            who answers for it: it has the rights of this user
	 *
	 * @throws \RuntimeException busy, while it imports
	 *
	 * @return int import_schedule_id
	 */
	public function save(int $import_schedule_id, array $data, int $user_id): int {
		if ($import_schedule_id && !$this->alone($import_schedule_id, function () use (&$import_schedule_id, $data, $user_id): void {
			$import_schedule_id = $this->keep($this->get($import_schedule_id), $data, $user_id);
		})) {
			throw new \RuntimeException('busy');
		}

		return $import_schedule_id ?: $this->keep([], $data, $user_id);
	}

	/**
	 * @param array<string, mixed> $have
	 * @param array<string, mixed> $data
	 */
	private function keep(array $have, array $data, int $user_id): int {
		$setting = self::setting((array)($data['setting'] ?? []));
		$data['username'] = trim((string)($data['username'] ?? ''));
		$url = trim((string)$data['url']);

		$set = [
			'name'              => trim((string)$data['name']),
			'url'               => $url,
			'username'          => mb_substr($data['username'], 0, 255, 'UTF-8'),
			'import_profile_id' => (int)$data['import_profile_id'],
			'user_id'           => $user_id,
			'status'            => (int)!empty($data['status']),
			'setting'           => $setting,
			'date_next'         => self::next($setting)
		];

		$other = $have && self::host($have['url']) !== self::host($url);

		// The password for one server is nobody else's business
		if (isset($data['password']) || !$have || $other || $data['username'] === '') {
			$password = (string)($data['password'] ?? '');
			$set['password'] = $password === '' ? '' : Secret::lock($password);
		}

		// Another file or other columns: somebody looks at the first one
		if (!$have || $url !== $have['url'] || $set['import_profile_id'] != $have['import_profile_id']) {
			$set += ['hash' => '', 'hash_batch' => '', 'rows' => 0, 'date_good' => null];

			if ($have && $have['state'] != '') {
				$this->discard($have);

				$set += ['state' => '', 'product_batch_id' => 0, 'message' => []];
			}
		} elseif (!$set['status'] && $have['state'] == 'work' && !$this->hasSaved($have)) {
			// Switched off before it saved anything. One that is in the middle goes on to its end.
			$this->discard($have);

			$set += ['state' => '', 'product_batch_id' => 0, 'message' => []];
		}

		if ($have) {
			// What was wrong before may be put right now
			if ($have['state'] == '') {
				$set['message'] = [];
			}

			$this->write($have['import_schedule_id'], $set);

			return $have['import_schedule_id'];
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "import_schedule` SET " . $this->set($set + ['message' => []]) . ", `date_added` = NOW(), `date_modified` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * What it imported stays, and can still be taken back
	 *
	 * @return bool false while it imports
	 */
	public function delete(int $import_schedule_id): bool {
		return $this->alone($import_schedule_id, function () use ($import_schedule_id): void {
			$row = $this->get($import_schedule_id);

			if ($row) {
				$this->discard($row);

				$this->db->query("DELETE FROM `" . DB_PREFIX . "import_schedule` WHERE `import_schedule_id` = '" . $import_schedule_id . "'");
			}
		});
	}

	/**
	 * Does one of them need this profile?
	 *
	 * @return string its name
	 */
	public function uses(int $import_profile_id): string {
		return (string)($this->db->query("SELECT `name` FROM `" . DB_PREFIX . "import_schedule` WHERE `import_profile_id` = '" . $import_profile_id . "' LIMIT 1")->row['name'] ?? '');
	}

	/**
	 * Fetch the file so that somebody can look at it, and import it by hand
	 *
	 * @param int $import_schedule_id
	 * @param int $user_id            who looks
	 *
	 * @throws \RuntimeException with the code of a text
	 *
	 * @return int product_batch_id
	 */
	public function look(int $import_schedule_id, int $user_id): int {
		$id = 0;

		$done = $this->alone($import_schedule_id, function () use ($import_schedule_id, $user_id, &$id): void {
			$row = $this->get($import_schedule_id);

			if (!$row || $row['state'] == 'work') {
				throw new \RuntimeException('busy');
			}

			if (!$this->import->profile($row['import_profile_id'])) {
				throw new \RuntimeException('profile');
			}

			[$file, $name, $hash] = $this->fetch($row);

			try {
				$id = $this->begin(['user_id' => $user_id] + $row, $file, $name, $hash, 'look');
			} finally {
				@unlink($file);
			}
		});

		if (!$done) {
			throw new \RuntimeException('busy');
		}

		return $id;
	}

	/**
	 * All that are due
	 *
	 * @param float $until when to stop: microtime(true)
	 *
	 * @return bool false when something is not finished. Call it again.
	 */
	public function work(float $until): bool {
		$finished = true;

		// Emails that did not go out the last time, also about one that is switched off now
		foreach ($this->db->query("SELECT `import_schedule_id` FROM `" . DB_PREFIX . "import_schedule` WHERE `message` LIKE '%\"unsent\":1%'")->rows as $row) {
			$this->alone((int)$row['import_schedule_id'], function () use ($row): void {
				$row = $this->get((int)$row['import_schedule_id']);
				$message = array_diff_key($row['message'] ?? [], ['unsent' => 1]);

				if (!empty($row['message']['unsent']) && ($row['setting']['mail'] == 'never' || $this->tell(['message' => $message] + $row))) {
					$this->write($row['import_schedule_id'], ['message' => $message]);
				}
			}, 0);
		}

		foreach ($this->db->query("SELECT `import_schedule_id` FROM `" . DB_PREFIX . "import_schedule` WHERE `state` = 'work' OR (`status` = '1' AND `date_next` <= NOW()) ORDER BY `state` = 'work' DESC, `date_next`")->rows as $row) {
			if (microtime(true) >= $until) {
				return false;
			}

			$finished = $this->go((int)$row['import_schedule_id'], $until) && $finished;
		}

		return $finished;
	}

	/**
	 * One of them
	 *
	 * @param int   $import_schedule_id
	 * @param float $until
	 * @param bool  $now                also when it is not due, and when the file is the same as the last time
	 *
	 * @return bool false when it is not finished
	 */
	public function go(int $import_schedule_id, float $until, bool $now = false): bool {
		$before = $this->registry->get('user');
		$finished = false;

		try {
			$this->alone($import_schedule_id, function () use ($import_schedule_id, $until, $now, &$finished): void {
				$row = $this->get($import_schedule_id);

				// Somebody else did it while this waited
				if (!$row || ($row['state'] != 'work' && !$now && (!$row['status'] || strtotime($row['date_next']) > time()))) {
					$finished = true;

					return;
				}

				try {
					$finished = $this->advance($row, $until, $now);
				} catch (\Throwable $e) {
					$this->registry->get('log')->write('Automatic import ' . $row['name'] . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());

					$this->fail($this->get($import_schedule_id) ?: $row, 'failed');

					$finished = true;
				}
			});
		} finally {
			if ($before) {
				$this->registry->set('user', $before);
			}
		}

		return $finished;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function advance(array $row, float $until, bool $now): bool {
		$user = BackOffice::user($this->registry, $row['user_id']);

		// Who set it up is not there any more, or may not do this by hand either
		if (!$user->hasPermission('modify', 'catalog/import') || !$user->hasPermission('modify', 'catalog/product')) {
			return $this->pause($row, 'owner');
		}

		if (!$this->import->profile($row['import_profile_id'])) {
			return $this->pause($row, 'profile');
		}

		// The last import was taken back while the next one was being prepared
		if ($row['state'] == 'work' && !$now && !$row['status'] && !$this->hasSaved($row)) {
			$this->discard($row);
			$this->write($row['import_schedule_id'], ['state' => '', 'product_batch_id' => 0]);

			return true;
		}

		if ($row['state'] != 'work') {
			$batch = $row['state'] == '' ? [] : $this->import->get($row['product_batch_id']);

			// Somebody is importing it by hand, or looking at the file: do not take it away
			if ($batch && ($this->import->hasSaved($batch) || $batch['state'] == 'run' || ($row['state'] == 'look' && !$now && strtotime($batch['date_modified']) > time() - 7200))) {
				$this->write($row['import_schedule_id'], ['date_next' => date('Y-m-d H:i:s', time() + 3600)]);

				return true;
			}

			$this->write($row['import_schedule_id'], ['date_next' => self::next($row['setting']), 'date_run' => date('Y-m-d H:i:s')]);

			try {
				[$file, $name, $hash] = $this->fetch($row);
			} catch (\RuntimeException $e) {
				return $this->fail($row, 'fetch', $e->getMessage());
			}

			try {
				// Somebody took the last import back while this fetched
				if (!$now && !$this->isOn($row)) {
					return true;
				}

				// The file that waits goes on waiting
				if ($hash === $row['hash_batch'] && !$now && $row['state'] == 'wait') {
					$this->say(['message' => array_diff_key($row['message'], ['word' => 1, 'code' => 1]) + ['code' => 'wait']] + $row, 'wait', ['reasons' => $row['message']['reasons'] ?? []], true);

					return true;
				}

				// The same as the last one that was imported
				if ($hash === $row['hash'] && !$now) {
					if ($row['state'] == 'wait') {
						$this->discard($row);
						$this->write($row['import_schedule_id'], ['state' => '', 'product_batch_id' => 0]);
					}

					if ($row['state'] != 'look') {
						$this->say($row, 'same');
					}

					return true;
				}

				$this->begin($row, $file, $name, $hash, 'work');
			} finally {
				@unlink($file);
			}

			$row = $this->get($row['import_schedule_id']);
		}

		return $this->finish($row, $until, ProductNames::allowed($user), $now);
	}

	/**
	 * From the file to the result
	 *
	 * @param array<string, mixed> $row
	 * @param array<int, string>   $create what its user may add
	 */
	private function finish(array $row, float $until, array $create, bool $now): bool {
		$id = $row['product_batch_id'];
		$first = true;

		while (true) {
			$batch = $this->import->get($id);

			// Its user may add less than when it began
			if ($first && ($batch['state'] ?? '') == 'run' && !$this->import->narrow($id, $create)) {
				return false;
			}

			$first = false;

			if (!$batch) {
				return $this->fail($row, 'gone');
			}

			switch ($batch['state']) {
				case 'read':
				case 'preview':
				case 'run':
				case 'undo':
					if (microtime(true) >= $until) {
						return false;
					}

					$step = $this->import->step($id, max(1.0, min(5.0, $until - microtime(true))));

					// Another window may be at it
					if ($step['busy'] && $step['part'] == round((float)($batch['position']['part'] ?? 0), 4)) {
						usleep(200000);
					}

					break;
				case 'ready':
					if ($batch['message'] !== '') {
						return $this->fail($row, 'failed');
					}

					$lost = $this->lost($row, $batch);

					if ($lost) {
						return $this->stay($row, [$lost]);
					}

					$this->import->set($id, ['rules' => ['create' => $create]]);

					if ($this->import->problems($this->import->get($id)['setting'])) {
						return $this->stay($row, [['problems']]);
					}

					if (!$this->import->preview($id)) {
						return $this->fail($row, 'failed');
					}

					break;
				case 'previewed':
					$reasons = [];
					$stale = $undone = false;

					// While nobody can change the preview or the products
					$started = $this->import->run($id, $create, function (array $batch) use ($row, $now, &$reasons, &$stale, &$undone): bool {
						$undone = !$now && !$this->isOn($row);
						$stale = $this->import->isStale($batch);
						$reasons = $stale ? [] : $this->limits($row, $batch);

						return !$undone && !$stale && !$reasons;
					});

					if ($started) {
						break;
					}

					// Somebody took the last import back in the meantime
					if ($undone) {
						$this->discard($row);
						$this->write($row['import_schedule_id'], ['state' => '', 'product_batch_id' => 0]);

						return true;
					}

					if ($reasons) {
						return $this->stay($row, $reasons);
					}

					if ($stale) {
						// The preview is about prices that are not there any more
						if (microtime(true) >= $until || !$this->import->preview($id)) {
							return false;
						}

						break;
					}

					// Somebody imports by hand: this one waits until that is finished
					if ($this->import->running($id)) {
						// It takes too long: perhaps somebody closed the page in the middle
						if (strtotime((string)$row['date_run']) < time() - 10800) {
							$this->say($row, 'other', ['word' => $this->import->running($id)['name'] ?? ''], true);
						}

						return false;
					}

					// Or somebody changed it at this moment: look again
					if (microtime(true) >= $until) {
						return false;
					}

					break;
				case 'done':
					$this->good($row, $batch);

					return true;
				case 'error':
					return $this->fail($row, 'file', $batch['message']);
				case 'undone':
					return $this->pause($row, 'undone');
				default:
					return $this->fail($row, 'stopped');
			}
		}
	}

	/**
	 * What is strange about a preview
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed> $batch
	 *
	 * @return array<int, array<int, mixed>> code of a text and what goes into it
	 */
	public function limits(array $row, array $batch): array {
		$limits = $row['setting']['limits'];
		$id = $batch['product_batch_id'];
		$reasons = [];

		$rows = $this->rows($id);
		$totals = $this->import->totals($id);

		// Somebody looks at the first one. When every row is a product as it is now, somebody just imported it by hand.
		if (!$row['date_good'] && ($totals['new'] + $totals['change'] + $totals['missing'] + $totals['error'] || !$totals['same'])) {
			$reasons[] = ['first'];
		}

		if ($limits['rows'] && $row['rows'] - $rows >= self::FEW && $rows < $row['rows'] * (1 - $limits['rows'] / 100)) {
			$reasons[] = ['rows', $rows, $row['rows']];
		}

		if ($limits['errors'] && $totals['error'] && ($totals['error'] >= self::FEW || $totals['error'] == $rows) && $totals['error'] > $rows * $limits['errors'] / 100) {
			$reasons[] = ['errors', $totals['error'], $rows];
		}

		// A variant can have a row of its own and follow its main product too
		$count = fn (string $results): int => (int)$this->db->query("SELECT COUNT(DISTINCT `product_id`) AS `total` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "' AND `product_id` > '0' AND `result` IN (" . $results . ")")->row['total'];
		$known = $count("'change', 'same', 'follow'");
		$all = $count("'change', 'same', 'follow', 'missing'");
		$zero = $prices = $gone = [];
		$last = 0;

		do {
			$found = $this->db->query("SELECT `r`.`product_batch_row_id`, `r`.`product_id`, `r`.`result`, `r`.`before`, `r`.`after`, `p`.`price` FROM `" . DB_PREFIX . "product_batch_row` `r` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `r`.`product_id`) WHERE `r`.`product_batch_id` = '" . $id . "' AND `r`.`product_batch_row_id` > '" . $last . "' AND `r`.`result` IN ('new', 'change', 'follow', 'missing') ORDER BY `r`.`product_batch_row_id` LIMIT 1000")->rows;
			$discounts = $this->discounts(array_column($found, 'product_id'));
			$mains = $this->mains(array_filter($found, static fn (array $line): bool => $line['result'] == 'new'));

			foreach ($found as $line) {
				$last = (int)$line['product_batch_row_id'];
				$before = (array)json_decode($line['before'] ?: '[]', true);
				$after = (array)json_decode($line['after'] ?: '[]', true);

				if ($line['result'] == 'new') {
					// What a variant does not have itself is that of its main product
					$main = empty($after['master_id']) ? ['status' => 0, 'price' => 0] : $mains[(int)$after['master_id']] ?? ['status' => 1, 'price' => null];
					$price = $after['price'] ?? $main['price'];

					// One that is off sells nothing
					if (($after['status'] ?? $main['status']) && $price !== null) {
						foreach (self::points($after['product_discount'] ?? []) as $point) {
							if (self::pay((float)$price, $after['product_discount'] ?? [], ...$point) <= 0) {
								$zero['new' . $last] = 1;
							}
						}
					}

					continue;
				}

				$product_id = (int)$line['product_id'];

				if (array_intersect_key($after, ['price' => 1, 'product_discount' => 1])) {
					$price = (float)($before['price'] ?? $line['price']);
					$have = $before['product_discount'] ?? $discounts[$product_id] ?? [];
					$then = $after['product_discount'] ?? $have;

					// What a customer pays now and then, wherever a discount begins
					foreach (self::points($have, $then) as $point) {
						$from = self::pay($price, $have, ...$point);
						$to = self::pay((float)($after['price'] ?? $price), $then, ...$point);

						if ($from > 0 && $to <= 0) {
							$zero[$product_id] = 1;
						}

						if ($from > 0 && abs($to - $from) > $from * $limits['price'] / 100) {
							$prices[$product_id] = 1;
						}
					}
				}

				if ((isset($after['quantity']) && (float)$after['quantity'] <= 0 && (float)($before['quantity'] ?? 0) > 0) || (isset($after['status']) && !$after['status'] && !empty($before['status']))) {
					$gone[$product_id] = 1;
				}
			}
		} while (count($found) == 1000);

		$zero = count($zero);
		$prices = count($prices);
		$gone = count($gone);

		if ($limits['zero'] && $zero) {
			$reasons[] = ['zero', $zero];
		}

		if ($limits['price'] && $limits['prices'] && $prices >= self::FEW && $prices > $known * $limits['prices'] / 100) {
			$reasons[] = ['price', $prices, $known, self::number($limits['price'])];
		}

		if ($limits['stock'] && $gone >= self::FEW && $gone > $all * $limits['stock'] / 100) {
			$reasons[] = ['stock', $gone, $all];
		}

		return $reasons;
	}

	/**
	 * What a customer pays. The same choice as in the cart, see Cart.
	 *
	 * @param array<int, array<string, mixed>> $discounts
	 */
	private static function pay(float $price, array $discounts, int $group, int $quantity, string $date): float {
		$discounts = array_filter($discounts, static function (array $row) use ($group, $quantity, $date): bool {
			$start = substr((string)($row['date_start'] ?? ''), 0, 10);
			$end = substr((string)($row['date_end'] ?? ''), 0, 10);

			return (int)$row['customer_group_id'] == $group && (int)$row['quantity'] <= $quantity && $start <= $date && ($end <= '0000-00-00' || $end > $date);
		});

		if (!$discounts) {
			return $price;
		}

		usort($discounts, static fn (array $a, array $b): int => [(int)$b['quantity'], (int)($b['special'] ?? 0), (int)($a['priority'] ?? 0), (float)$a['price']] <=> [(int)$a['quantity'], (int)($a['special'] ?? 0), (int)($b['priority'] ?? 0), (float)$b['price']]);

		$amount = (float)$discounts[0]['price'];

		return match ($discounts[0]['type'] ?? 'F') {
			'P'     => $price * (1 - $amount / 100),
			'S'     => $price - $amount,
			default => $amount
		};
	}

	/**
	 * Where the price can be another one: for each customer group the quantities and days at which a discount begins
	 *
	 * @param array<int, array<string, mixed>> ...$lists of discounts
	 *
	 * @return array<int, array{0: int, 1: int, 2: string}> group, quantity and day
	 */
	private static function points(array ...$lists): array {
		$today = date('Y-m-d');
		$places = [0 => [[1 => 1], [$today => $today]]];

		foreach (array_merge(...$lists) as $row) {
			$group = (int)$row['customer_group_id'];
			$start = substr((string)($row['date_start'] ?? ''), 0, 10);
			$places[$group] ??= $places[0];
			$places[$group][0][(int)$row['quantity']] = (int)$row['quantity'];

			if ($start > $today) {
				$places[$group][1][$start] = $start;
			}
		}

		$points = [];

		foreach ($places as $group => [$quantities, $days]) {
			foreach ($quantities as $quantity) {
				foreach ($days as $day) {
					$points[] = [$group, $quantity, $day];
				}
			}
		}

		return $points;
	}

	/**
	 * Main products of new variants
	 *
	 * @param array<int, array<string, mixed>> $rows of a preview
	 *
	 * @return array<int, array<string, mixed>> status and price
	 */
	private function mains(array $rows): array {
		$ids = array_unique(array_filter(array_map(static fn (array $row): int => (int)(((array)json_decode($row['after'] ?: '[]', true))['master_id'] ?? 0), $rows)));

		return $ids ? array_column($this->db->query("SELECT `product_id`, `status`, `price` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(', ', $ids) . ")")->rows, null, 'product_id') : [];
	}

	/**
	 * The discounts that products have now
	 *
	 * @param array<int, int|string> $product_ids
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private function discounts(array $product_ids): array {
		$product_ids = array_unique(array_filter(array_map('intval', $product_ids)));
		$discounts = [];

		foreach ($product_ids ? $this->db->query("SELECT `product_id`, `customer_group_id`, `quantity`, `special`, `priority`, `price`, `type`, `date_start`, `date_end` FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` IN (" . implode(', ', $product_ids) . ")")->rows : [] as $row) {
			$discounts[(int)$row['product_id']][] = $row;
		}

		return $discounts;
	}

	/**
	 * What the profile needs and the file does not have any more. Nothing is guessed when nobody looks.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed> $batch
	 *
	 * @return array<int, string> code of a text and what goes into it, or nothing
	 */
	private function lost(array $row, array $batch): array {
		$profile = $this->import->profile($row['import_profile_id'])['setting'] ?? [];
		$reading = $batch['setting']['reading'];
		$sheet = (string)($profile['reading']['sheet_name'] ?? '');

		// A supplier may write the date into the name of the only sheet
		if ($sheet !== '' && isset($reading['sheets']) && ($reading['sheets'][$reading['sheet']] ?? '') !== $sheet && !(!empty($profile['reading']['sheet_only']) && count($reading['sheets']) == 1)) {
			return ['sheet', $sheet];
		}

		$names = $batch['setting']['header'] ? array_map(static fn (string $name): string => mb_strtolower($name, 'UTF-8'), $batch['setting']['names']) : [];
		$width = (int)($batch['setting']['width'] ?? 0);
		$lost = [];

		foreach ((array)($profile['columns'] ?? []) as $column) {
			$name = (string)($column['name'] ?? '');

			if (($name !== '' ? !in_array(mb_strtolower($name, 'UTF-8'), $names, true) : (int)$column['place'] >= $width) || !$this->import->fields()->clean($column)) {
				$lost[] = $name !== '' ? $name : ProductImport::letters((int)$column['place']);
			}
		}

		return $lost ? ['columns', implode(', ', $lost)] : [];
	}

	/*
	 * What came out of it
	 */

	/**
	 * It is imported, by itself or by hand
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed> $batch
	 *
	 * @return array<string, mixed> how it is now
	 */
	private function good(array $row, array $batch): array {
		$id = $batch['product_batch_id'];
		$totals = array_filter(array_intersect_key($this->import->totals($id), ['new' => 1, 'change' => 1, 'same' => 1, 'missing' => 1, 'error' => 1]));
		$byHand = $row['state'] != 'work';
		$rows = $this->rows($id);

		// One that changed nothing only makes the list of imports longer
		if (!array_diff_key($totals, ['same' => 1])) {
			$this->import->delete($id);

			$id = 0;
		} else {
			$this->import->slim($id);
		}

		$set = ['state' => '', 'rows' => $rows, 'hash' => $row['hash_batch'], 'date_good' => date('Y-m-d H:i:s'), 'product_batch_id' => $id, 'message' => ['code' => 'done', 'totals' => $totals]];

		$this->write($row['import_schedule_id'], $set);

		$row = $set + $row;

		if (!$byHand && $row['setting']['mail'] == 'always') {
			$this->tell($row);
		}

		return $row;
	}

	/**
	 * It waits for somebody
	 *
	 * @param array<string, mixed>          $row
	 * @param array<int, array<int, mixed>> $reasons
	 */
	private function stay(array $row, array $reasons): bool {
		$this->write($row['import_schedule_id'], ['state' => 'wait']);
		$this->say(['state' => 'wait'] + $row, 'wait', ['reasons' => $reasons], true);

		return true;
	}

	/**
	 * It did not work this time. The next time it tries again.
	 *
	 * @param array<string, mixed> $row
	 */
	private function fail(array $row, string $code, string $word = ''): bool {
		$more = $word === '' ? [] : ['word' => $word];

		if ($code == 'fetch') {
			// What waits goes on waiting
			if ($row['state'] == 'wait') {
				$more['reasons'] = $row['message']['reasons'] ?? [];
			}
		} else {
			$this->discard($row);

			// It stopped in the middle: somebody goes on with it or takes it back. Another one on top of it would mix the two.
			if ($this->hasSaved($row)) {
				$code = 'stopped';
				$more = [];

				$this->write($row['import_schedule_id'], ['state' => '', 'status' => 0, 'hash' => $row['hash_batch']]);
			} else {
				$this->write($row['import_schedule_id'], ['state' => '', 'product_batch_id' => 0]);
			}

			$row['state'] = '';
		}

		$this->say($row, $code, $more, true);

		return true;
	}

	/**
	 * It stops until somebody turns it on again
	 *
	 * @param array<string, mixed> $row
	 */
	private function pause(array $row, string $code): bool {
		$this->discard($row);
		$this->write($row['import_schedule_id'], ['state' => '', 'status' => 0, 'product_batch_id' => $this->hasSaved($row) ? $row['product_batch_id'] : 0]);
		$this->say(['state' => '', 'status' => 0] + $row, $code, [], true);

		return true;
	}

	/**
	 * Keep what happened, and send it
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, mixed> $more
	 */
	private function say(array $row, string $code, array $more = [], bool $problem = false): void {
		$message = ['code' => $code] + $more;
		$unsent = !empty($row['message']['unsent']);

		// Every hour the same is not news, unless the email did not go out
		$news = $row['setting']['mail'] != 'never' && ($problem ? $unsent || $message != $row['message'] : $row['setting']['mail'] == 'always' && $code != 'same');

		$this->write($row['import_schedule_id'], ['message' => $message + ($news ? ['unsent' => 1] : [])]);

		if ($news && $this->tell(['message' => $message] + $row)) {
			$this->write($row['import_schedule_id'], ['message' => $message]);
		}
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function tell(array $row): bool {
		try {
			$sent = $this->registry->get('load')->controller('mail/import', $row);

			if ($sent instanceof \Throwable) {
				throw $sent;
			}

			return (bool)$sent;
		} catch (\Throwable $e) {
			$this->registry->get('log')->write('The email about the automatic import ' . $row['name'] . ' was not sent: ' . $e->getMessage());

			return false;
		}
	}

	/**
	 * How it is now, unless the scheduled task is at it
	 *
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function fresh(array $row): array {
		if ($row['product_batch_id'] && $row['state'] != 'work') {
			$this->alone($row['import_schedule_id'], function () use (&$row): void {
				$now = $this->db->query("SELECT * FROM `" . DB_PREFIX . "import_schedule` WHERE `import_schedule_id` = '" . $row['import_schedule_id'] . "'")->row;

				$row = $now ? $this->settle(self::decode($now)) : $row;
			}, 0);
		}

		return $row;
	}

	/**
	 * Somebody may have imported what waited, deleted it or taken it back
	 *
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private function settle(array $row): array {
		if (!$row['product_batch_id'] || $row['state'] == 'work') {
			return $row;
		}

		$batch = $this->import->get($row['product_batch_id']);
		$state = $batch['state'] ?? '';
		$set = [];

		if ($state == 'undone') {
			$set = ['state' => '', 'product_batch_id' => 0, 'status' => 0, 'message' => ['code' => 'undone']];
		} elseif ($row['state'] == '') {
			return $row;
		} elseif ($state == '') {
			$set = ['state' => '', 'product_batch_id' => 0, 'message' => ['code' => $row['state'] == 'wait' ? 'declined' : 'looked']] + ($row['state'] == 'wait' ? ['hash' => $row['hash_batch']] : []);
		} elseif ($state == 'done') {
			return $this->good($row, $batch);
		}

		if ($set) {
			$this->write($row['import_schedule_id'], $set);
		}

		return $set + $row;
	}

	/*
	 * Small things
	 */

	/**
	 * @param array<string, mixed> $row
	 *
	 * @throws \RuntimeException
	 *
	 * @return array{0: string, 1: string, 2: string} path of a temporary file, its name, and what says that it is another one
	 */
	private function fetch(array $row): array {
		$password = $row['password'] === '' ? '' : Secret::open($row['password']);

		if ($password === null) {
			throw new \RuntimeException('password');
		}

		$file = (string)tempnam(sys_get_temp_dir(), 'fci');

		try {
			$name = Fetch::get($row['url'], $row['username'], $password, $file, $this->import->kinds());
		} catch (\RuntimeException $e) {
			@unlink($file);

			throw $e;
		}

		// Other rules of the profile make something else out of the same file
		return [$file, $name, hash('sha256', hash_file('sha256', $file) . ProductImport::encode($this->import->profile($row['import_profile_id'])['setting'] ?? []))];
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function begin(array $row, string $file, string $name, string $hash, string $state): int {
		$this->discard($row);

		$user = $this->db->query("SELECT `username` FROM `" . DB_PREFIX . "user` WHERE `user_id` = '" . $row['user_id'] . "'")->row;
		$id = $this->import->start($name, $row['user_id'], (string)($user['username'] ?? ''), $row['import_schedule_id']);

		$this->write($row['import_schedule_id'], ['state' => $state, 'product_batch_id' => $id, 'hash_batch' => $hash] + (($row['message']['code'] ?? '') == 'undone' ? ['message' => []] : []));

		$this->import->file($id, $file, $this->import->profile($row['import_profile_id'])['name'] ?? '');

		return $id;
	}

	/**
	 * A preview that nobody wants any more. What was imported stays in the list.
	 *
	 * @param array<string, mixed> $row
	 *
	 * @return bool it is not there any more
	 */
	private function discard(array $row): bool {
		$id = $row['product_batch_id'];
		$batch = $id && $row['state'] != '' ? $this->import->get($id) : [];

		if (!$batch) {
			return false;
		}

		// Nobody would go on with it, and other imports would wait for it
		if ($row['state'] == 'work' && $batch['state'] == 'run') {
			$this->import->stop($id);

			$batch = $this->import->get($id);
		}

		return $batch && !$this->import->hasSaved($batch) && $this->import->delete($id);
	}

	/**
	 * May somebody who has its page open go on with it? It still belongs to the user of the schedule, with the rights of now.
	 *
	 * @param array<string, mixed> $row whose import works
	 */
	public function mayGoOn(array $row): bool {
		$before = $this->registry->get('user');

		try {
			$user = BackOffice::user($this->registry, $row['user_id']);

			return $user->hasPermission('modify', 'catalog/import') && $user->hasPermission('modify', 'catalog/product') && $this->import->narrow($row['product_batch_id'], ProductNames::allowed($user));
		} finally {
			$this->registry->set('user', $before);
		}
	}

	/**
	 * Is it switched on right now? Taking an import back switches it off at any moment.
	 *
	 * @param array<string, mixed> $row
	 */
	private function isOn(array $row): bool {
		return (bool)$this->db->query("SELECT `import_schedule_id` FROM `" . DB_PREFIX . "import_schedule` WHERE `import_schedule_id` = '" . $row['import_schedule_id'] . "' AND `status` = '1'")->num_rows;
	}

	/**
	 * Did the import of this schedule save something?
	 *
	 * @param array<string, mixed> $row
	 */
	private function hasSaved(array $row): bool {
		$batch = $row['product_batch_id'] ? $this->import->get($row['product_batch_id']) : [];

		return $batch && $this->import->hasSaved($batch);
	}

	/**
	 * Only one at a time does something with a schedule
	 */
	private function alone(int $import_schedule_id, callable $task, int $seconds = 2): bool {
		$lock = 'fc_schedule_' . substr(hash('sha256', DB_DATABASE . DB_PREFIX), 0, 16) . '_' . $import_schedule_id;

		if (!(int)($this->db->query("SELECT GET_LOCK('" . $lock . "', " . $seconds . ") AS `ok`")->row['ok'] ?? 0)) {
			return false;
		}

		try {
			$task();
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
		}

		return true;
	}

	/**
	 * When it runs again, in the time zone of the shop
	 *
	 * @param array<string, mixed> $setting
	 */
	public static function next(array $setting, string $from = 'now'): string {
		$now = new \DateTimeImmutable($from);

		if ($setting['cycle'] == 'hours') {
			$hour = intdiv((int)$now->format('G'), $setting['every']) * $setting['every'] + $setting['every'];

			return $now->setTime($hour, 0)->format('Y-m-d H:i:s');
		}

		$next = $now->setTime($setting['hour'], 0);

		while ($next <= $now || !in_array((int)$next->format('N'), $setting['days'], true)) {
			$next = $next->modify('+1 day')->setTime($setting['hour'], 0);
		}

		return $next->format('Y-m-d H:i:s');
	}

	/**
	 * @param array<string, mixed> $setting
	 *
	 * @return array<string, mixed>
	 */
	public static function setting(array $setting): array {
		$clean = self::SETTING;

		$clean['cycle'] = ($setting['cycle'] ?? '') === 'hours' ? 'hours' : 'day';
		$clean['every'] = in_array((int)($setting['every'] ?? 0), self::EVERY, true) ? (int)$setting['every'] : 1;
		$clean['hour'] = max(0, min(23, (int)($setting['hour'] ?? self::SETTING['hour'])));
		$clean['days'] = array_values(array_intersect(self::SETTING['days'], array_map('intval', array_filter((array)($setting['days'] ?? []), 'is_scalar')))) ?: self::SETTING['days'];
		$clean['mail'] = in_array($setting['mail'] ?? '', self::MAILS, true) ? $setting['mail'] : 'problem';
		$clean['email'] = trim(is_scalar($setting['email'] ?? '') ? (string)($setting['email'] ?? '') : '');

		foreach (self::LIMITS as $name => $limit) {
			if (isset($setting['limits'][$name])) {
				$value = $setting['limits'][$name];
				$value = is_scalar($value) ? Cells::number((string)$value, '.') : null;

				$clean['limits'][$name] = $name == 'zero' ? (float)(bool)$value : max(0.0, min(1000.0, round((float)$value, 2)));
			}
		}

		return $clean;
	}

	public static function number(float $number): string {
		return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
	}

	/**
	 * How many rows of the file have something in them, below the names. Its preview or import has to be ready.
	 */
	private function rows(int $id): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product_batch_row` WHERE `product_batch_id` = '" . $id . "' AND `row` > '0' AND `result` IN ('new', 'change', 'same', 'skip', 'error')")->row['total'];
	}

	private static function host(string $url): string {
		$part = parse_url($url) ?: [];

		return strtolower(($part['scheme'] ?? '') . '://' . ($part['host'] ?? '') . ':' . ($part['port'] ?? ''));
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function write(int $import_schedule_id, array $data): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "import_schedule` SET " . $this->set($data) . ", `date_modified` = NOW() WHERE `import_schedule_id` = '" . $import_schedule_id . "'");
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function set(array $data): string {
		return implode(', ', array_map(fn (string $name, mixed $value): string => "`" . $name . "` = " . ($value === null ? "NULL" : "'" . $this->db->escape(is_array($value) ? ProductImport::encode($value) : (string)$value) . "'"), array_keys($data), $data));
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array<string, mixed>
	 */
	private static function decode(array $row): array {
		foreach (['import_schedule_id', 'import_profile_id', 'user_id', 'status', 'product_batch_id', 'rows'] as $key) {
			$row[$key] = (int)$row[$key];
		}

		$row['message'] = (array)json_decode($row['message'] ?: '[]', true);
		$row['setting'] = self::setting((array)json_decode($row['setting'] ?: '[]', true));

		return $row;
	}
}
