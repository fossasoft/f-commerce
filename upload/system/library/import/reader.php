<?php
namespace Fcommerce\System\Library\Import;
/**
 * Class Reader
 *
 * Turns an Excel or text file into a simple file with one row on each line, in pieces of a few seconds. All that comes after works with
 * that file: it can go on from any row, whatever was sent.
 *
 * Each line is JSON: [number of the row in the file, [cell, cell, ...]]. Numbers of Excel stay numbers, dates are texts like
 * 2026-12-31, and an empty cell is ''.
 *
 * Errors are RuntimeExceptions with a code of a text: old, ods, kind, broken, large, rows, cell, empty or write
 *
 * @package Fcommerce\System\Library\Import
 */
class Reader {
	/**
	 * Most rows, columns, and characters of a cell
	 */
	public const ROWS = 50000;
	public const COLUMNS = 500;
	public const CELL = 1000000;
	/**
	 * Largest file that is sent, and largest parts of an Excel file: a small one can be packed so that it fills the disk
	 */
	public const BYTES = 52428800;
	private const PARTS = ['sheet' => 524288000, 'strings' => 314572800, 'other' => 16777216];
	private const PIECE = 1048576;
	/**
	 * Largest file of rows, and how much of it is in the memory at the same time. A long text may be in thousands of cells.
	 */
	private const WHOLE = 1073741824;
	private const MEMORY = 8388608;
	/**
	 * Files that grow from piece to piece
	 */
	private const GROW = ['rows', 'strings', 'places'];
	/**
	 * How many columns the rows that were just written have, with the empty ones at their end
	 */
	private int $width = 0;
	private const DELIMITERS = [';', ',', "\t", '|'];
	private string $folder;

	/**
	 * Constructor
	 *
	 * @param string $folder with the file "source", and where the others go
	 */
	public function __construct(string $folder) {
		$this->folder = rtrim($folder, '/') . '/';
	}

	/**
	 * What the file is, before it is read
	 *
	 * @param array<int, string> $languages codes of the languages of the shop
	 *
	 * @return array<string, mixed> kind (xlsx or csv), sheets and sheet, or charset and delimiter
	 */
	public function look(array $languages = []): array {
		$source = $this->folder . 'source';
		$start = is_file($source) ? (string)file_get_contents($source, false, null, 0, 4096) : '';

		if (trim($start) === '') {
			throw new \RuntimeException('empty');
		}

		if (filesize($source) > self::BYTES) {
			throw new \RuntimeException('large');
		}

		// Excel before 2007, and a new one with a password
		if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
			throw new \RuntimeException('old');
		}

		if (str_starts_with($start, "PK\x03\x04")) {
			$sheets = $this->workbook()['sheets'];

			return ['kind' => 'xlsx', 'sheets' => array_column($sheets, 'name'), 'sheet' => (int)array_search(true, array_column($sheets, 'visible'), true)];
		}

		// A web page or something else that is called .xls or .csv, a PDF, a picture
		if (preg_match('/^(?:\xEF\xBB\xBF)?\s*<(?:!doctype|html|table|\?xml|\?mso)/i', $start) || preg_match('/^(?:%PDF|\x89PNG|GIF8|\xFF\xD8|Rar!|7z\xBC|\x1F\x8B)/', $start)) {
			throw new \RuntimeException('kind');
		}

		$charset = Charset::find($source, $languages);

		return ['kind' => 'csv', 'charset' => $charset, 'delimiter' => $this->delimiter($charset)];
	}

	/**
	 * Read on
	 *
	 * @param array<string, mixed> $setting  from look(), perhaps changed by somebody
	 * @param array<string, mixed> $position from the last time, or nothing to start
	 * @param float                $until    microtime(true) when to stop for now
	 *
	 * @return array<string, mixed> where it is: phase (done at the end), rows, and part (0 to 1)
	 */
	public function read(array $setting, array $position, float $until): array {
		$position += ['phase' => 'start', 'offset' => 0, 'rows' => 0, 'last' => 0, 'part' => 0.0, 'sizes' => []];

		// A step that broke off wrote more than anybody knows of
		clearstatcache();

		foreach ($position['sizes'] as $name => $size) {
			if (!in_array($name, self::GROW, true)) {
				continue;
			}

			$file = $this->folder . $name;

			if (!is_file($file) || ($length = filesize($file)) === false || $length < $size) {
				throw new \RuntimeException('broken');
			}

			if ($length > $size) {
				$handle = fopen($file, 'r+b');

				if (!$handle || !ftruncate($handle, $size)) {
					throw new \RuntimeException('write');
				}

				fclose($handle);
			}
		}

		clearstatcache();

		do {
			$position = match ($position['phase']) {
				'start'   => $this->start($setting, $position),
				'strings' => $this->strings($position),
				'sheet'   => $this->sheet($setting, $position),
				'text'    => $this->text($setting, $position),
				default   => $position
			};
		} while ($position['phase'] != 'done' && microtime(true) < $until);

		if ($position['phase'] == 'done' && !$position['rows']) {
			throw new \RuntimeException('empty');
		}

		clearstatcache();

		foreach (self::GROW as $name) {
			if (is_file($this->folder . $name)) {
				$position['sizes'][$name] = (int)filesize($this->folder . $name);
			}
		}

		return $position;
	}

	/**
	 * Rows that were read
	 *
	 * @param int $offset where to start in the file, from the last time
	 * @param int $limit  fewer when they are very long
	 *
	 * @return array{0: array<int, array{0: int, 1: array<int, mixed>}>, 1: int, 2: bool} rows, where the next one starts, and whether
	 *                                                                                    these were the last
	 */
	public function rows(int $offset, int $limit): array {
		$handle = is_file($this->folder . 'rows') ? fopen($this->folder . 'rows', 'rb') : false;

		if (!$handle) {
			throw new \RuntimeException('empty');
		}

		if (fseek($handle, $offset) || $offset > fstat($handle)['size']) {
			throw new \RuntimeException('broken');
		}

		$rows = [];

		while (count($rows) < $limit && ftell($handle) - $offset < self::MEMORY && ($line = fgets($handle)) !== false) {
			$row = json_decode($line, true);

			if (!is_array($row) || !str_ends_with($line, "\n")) {
				throw new \RuntimeException('broken');
			}

			$rows[] = $row;
		}

		$offset = (int)ftell($handle);
		$last = $offset >= (int)fstat($handle)['size'];

		fclose($handle);

		return [$rows, $offset, $last];
	}

	/**
	 * Delete what is not needed any more after reading: when it is saved that all is read
	 *
	 * @return void
	 */
	public function clean(): void {
		foreach (['text', 'sheet', 'shared', 'strings', 'places', 'styles'] as $name) {
			if (is_file($this->folder . $name)) {
				unlink($this->folder . $name);
			}
		}
	}

	/**
	 * @param array<string, mixed> $setting
	 * @param array<string, mixed> $position
	 *
	 * @return array<string, mixed>
	 */
	private function start(array $setting, array $position): array {
		$this->clean();

		$this->put('rows', '');

		if ($setting['kind'] != 'xlsx') {
			Charset::convert($this->folder . 'source', $this->folder . 'text', in_array($setting['charset'] ?? '', Charset::all(), true) ? $setting['charset'] : 'utf-8');

			return ['phase' => 'text'] + $position;
		}

		$book = $this->workbook();
		$sheet = $book['sheets'][(int)($setting['sheet'] ?? 0)] ?? $book['sheets'][0];

		$this->unpack($sheet['path'], 'sheet', self::PARTS['sheet']);

		$this->put('styles', (string)json_encode(['from1904' => $book['from1904'], 'styles' => $this->styles($book['styles'])]));

		if ($book['strings'] === '') {
			return ['phase' => 'sheet'] + $position;
		}

		$this->unpack($book['strings'], 'shared', self::PARTS['strings']);

		$this->put('strings', '');
		$this->put('places', pack('P', 0));

		return ['phase' => 'strings'] + $position;
	}

	/**
	 * @param string $name of a file
	 */
	private function put(string $name, string $text): void {
		if (file_put_contents($this->folder . $name, $text) !== strlen($text)) {
			throw new \RuntimeException('write');
		}
	}

	/*
	 * Text files
	 */

	/**
	 * The sign between the cells: the one that gives the same number of columns on most rows
	 */
	private function delimiter(string $charset): string {
		$file = $this->folder . 'look';

		// The first part is enough
		$from = fopen($this->folder . 'source', 'rb');
		$start = (string)fread($from, 65536);
		fclose($from);

		$this->put('look.raw', $start);
		Charset::convert($file . '.raw', $file, $charset);
		unlink($file . '.raw');

		$best = ';';
		$most = 0.0;

		foreach (self::DELIMITERS as $delimiter) {
			$handle = fopen($file, 'rb');
			$counts = [];

			$said = (string)fgets($handle);

			// Excel writes and reads this first line
			if (preg_match('/^"?sep=(.)"?\s*$/i', $said, $match) && in_array($match[1], self::DELIMITERS, true)) {
				fclose($handle);
				unlink($file);

				return $match[1];
			}

			rewind($handle);

			while (count($counts) < 50 && ($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
				// The last one may be cut
				if ($row !== [null] && (strlen($start) < 65536 || !feof($handle))) {
					$counts[] = count($row);
				}
			}

			fclose($handle);

			if (!$counts) {
				continue;
			}

			$times = array_count_values($counts);
			arsort($times);
			$columns = (int)array_key_first($times);
			$score = ($columns - 1) * (reset($times) / count($counts)) ** 2;

			if ($score > $most) {
				$most = $score;
				$best = $delimiter;
			}
		}

		unlink($file);

		return $best;
	}

	/**
	 * @param array<string, mixed> $setting
	 * @param array<string, mixed> $position
	 *
	 * @return array<string, mixed>
	 */
	private function text(array $setting, array $position): array {
		$delimiter = in_array($setting['delimiter'] ?? '', self::DELIMITERS, true) ? $setting['delimiter'] : ';';

		$in = fopen($this->folder . 'text', 'rb');
		$size = max(1, (int)filesize($this->folder . 'text'));

		if (!$in || fseek($in, $position['offset']) || $position['offset'] > $size) {
			throw new \RuntimeException('broken');
		}

		$rows = [];
		$end = false;
		$at = $position['offset'];

		// Not more in the memory than it takes
		for ($i = 0; $i < 500 && $at - $position['offset'] < self::MEMORY / 2; $i++) {
			$from = $at;
			$cells = fgetcsv($in, null, $delimiter, '"', '');

			if ($cells === false) {
				if (!feof($in)) {
					throw new \RuntimeException('broken');
				}

				$end = true;

				break;
			}

			$at = (int)ftell($in);
			$position['last']++;

			// A quote that was never closed takes the rest of the file with it
			if (array_any($cells, static fn (mixed $cell): bool => strlen((string)$cell) > self::CELL)) {
				throw new \RuntimeException('cell:' . $position['last']);
			}

			// fgetcsv also accepts an open quote on the last line, even without a newline in the cell.
			if (feof($in) || array_filter($cells, static fn (mixed $cell): bool => str_contains((string)$cell, "\n"))) {
				$record = stream_get_contents($in, $at - $from, $from);

				if ($record === false || strlen($record) !== $at - $from || !self::closed($record, $delimiter)) {
					throw new \RuntimeException('cell:' . $position['last']);
				}

				unset($record);
			}

			if ($position['last'] == 1 && count($cells) <= 2 && preg_match('/^sep=.?$/i', (string)$cells[0])) {
				// Not a row for who looks at it in Excel
				$position['last'] = 0;

				continue;
			}

			$rows[] = [$position['last'], array_map(static function (mixed $cell): string {
				$cell = mb_scrub((string)$cell, 'UTF-8');

				// ="00123" is how a number keeps its zeros in Excel, and '=1+1 how a text is no formula
				if (preg_match('/^="([^"]*)"$/', $cell, $match) || preg_match('/^\'([=+\-@\t\r].*)$/s', $cell, $match)) {
					return $match[1];
				}

				return $cell;
			}, $cells)];
		}

		$position['offset'] = (int)ftell($in);
		$position['rows'] = $this->write($rows, $position['rows']);
		$position['width'] = max($position['width'] ?? 0, $this->width);
		$position['part'] = min(1.0, $position['offset'] / $size);

		fclose($in);

		if ($end) {
			$position['phase'] = 'done';
		}

		return $position;
	}

	/**
	 * Does each cell of this row that begins with a quote end with one? When one is missing, the cell goes on until the next quote in the
	 * file, and the products in between are gone.
	 */
	private static function closed(string $row, string $delimiter): bool {
		$blank = str_replace($delimiter, '', " \t\r\n");
		$length = strlen($row);

		for ($at = 0; $at < $length; $at++) {
			$at += strspn($row, $blank, $at);

			if (($row[$at] ?? '') === '"') {
				$from = $at++;

				while (($at = strpos($row, '"', $at)) !== false && ($row[$at + 1] ?? '') === '"') {
					$at += 2;

					if ($at >= $length) {
						return false;
					}
				}

				if ($at === false) {
					return false;
				}

				$rest = strcspn($row, $delimiter . "\n", ++$at);

				if (trim(substr($row, $at, $rest)) !== '' && str_contains(substr($row, $from, $at - $from), "\n")) {
					return false;
				}

				$at += $rest;
			} elseif ($at < $length) {
				$at += strcspn($row, $delimiter . "\n", $at);
			}
		}

		return true;
	}

	/*
	 * Excel files: a zip with XML files. Its parts are cut into whole rows, and each piece is read by itself with a frame of our own. So
	 * nothing that the file declares, such as entities, is ever used.
	 */

	/**
	 * @return array<string, mixed> sheets (name, path, visible), strings, styles, from1904
	 */
	private function workbook(): array {
		$zip = new \ZipArchive();

		if ($zip->open($this->folder . 'source', \ZipArchive::RDONLY) !== true || $zip->numFiles > 10000) {
			throw new \RuntimeException('broken');
		}

		$type = (string)$zip->getFromName('mimetype', 200);

		if (str_contains($type, 'opendocument')) {
			$zip->close();

			throw new \RuntimeException('ods');
		}

		$root = 'xl/workbook.xml';

		foreach ($this->tags($this->part($zip, '_rels/.rels', false), 'Relationship') as $tag) {
			if (str_ends_with($tag['Type'] ?? '', '/officeDocument')) {
				$root = ltrim($tag['Target'] ?? $root, '/');
			}
		}

		if ($zip->locateName($root) === false) {
			$zip->close();

			throw new \RuntimeException('kind');
		}

		$xml = $this->part($zip, $root);
		$folder = str_contains($root, '/') ? dirname($root) . '/' : '';

		$links = [];

		foreach ($this->tags($this->part($zip, $folder . '_rels/' . basename($root) . '.rels', false), 'Relationship') as $tag) {
			$target = $tag['Target'] ?? '';
			$links[$tag['Id'] ?? ''] = [basename($tag['Type'] ?? ''), str_starts_with($target, '/') ? ltrim($target, '/') : $folder . preg_replace('#^\./#', '', $target)];
		}

		$book = ['sheets' => [], 'strings' => '', 'styles' => '', 'from1904' => false];

		foreach ($links as [$type, $path]) {
			if ($type == 'sharedStrings' && $zip->locateName($path) !== false) {
				$book['strings'] = $path;
			} elseif ($type == 'styles' && $zip->locateName($path) !== false) {
				$book['styles'] = $path;
			}
		}

		foreach ($this->tags($xml, 'workbookPr') as $tag) {
			$book['from1904'] = in_array($tag['date1904'] ?? '', ['1', 'true'], true);
		}

		foreach ($this->tags($xml, 'sheet') as $tag) {
			$link = $links[$tag['id'] ?? ''] ?? null;

			// Not a chart
			if ($link && $link[0] == 'worksheet' && $zip->locateName($link[1]) !== false) {
				$book['sheets'][] = ['name' => mb_substr($tag['name'] ?? '', 0, 100, 'UTF-8'), 'path' => $link[1], 'visible' => ($tag['state'] ?? 'visible') == 'visible'];
			}
		}

		$zip->close();

		if (!$book['sheets']) {
			throw new \RuntimeException('empty');
		}

		return $book;
	}

	/**
	 * A small part as text
	 */
	private function part(\ZipArchive $zip, string $name, bool $must = true): string {
		$stat = $zip->statName($name);

		if (!$stat) {
			if ($must) {
				throw new \RuntimeException('broken');
			}

			return '';
		}

		if ($stat['size'] > self::PARTS['other']) {
			throw new \RuntimeException('large');
		}

		return (string)$zip->getFromName($name, self::PARTS['other']);
	}

	/**
	 * All tags with this name and their attributes, without the letters in front (x:sheet, r:id)
	 *
	 * @return array<int, array<string, string>>
	 */
	private function tags(string $xml, string $name): array {
		preg_match_all('/<(?:\w+:)?' . $name . '\b((?:\s+[\w:.-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'))*)\s*\/?>/', $xml, $tags);

		return array_map([self::class, 'attributes'], $tags[1]);
	}

	/**
	 * @return array<string, string>
	 */
	private static function attributes(string $text): array {
		preg_match_all('/(?:[\w.-]+:)?([\w.-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $text, $match, PREG_SET_ORDER);

		$attributes = [];

		foreach ($match as $set) {
			$attributes[$set[1]] = html_entity_decode($set[3] ?? $set[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
		}

		return $attributes;
	}

	/**
	 * Write a part of the zip to the disk, and stop when it is larger than it may be, whatever the zip says about its size
	 */
	private function unpack(string $path, string $name, int $most): void {
		$zip = new \ZipArchive();

		if ($zip->open($this->folder . 'source', \ZipArchive::RDONLY) !== true) {
			throw new \RuntimeException('broken');
		}

		$stat = $zip->statName($path);
		$in = $zip->getStream($path);
		$out = fopen($this->folder . $name, 'wb');

		if (!$in || !$out) {
			throw new \RuntimeException($out ? 'broken' : 'write');
		}

		if ($stat && $stat['size'] > $most) {
			throw new \RuntimeException('large');
		}

		$size = 0;

		while (!feof($in)) {
			$piece = fread($in, self::PIECE);

			if ($piece === false) {
				throw new \RuntimeException('broken');
			}

			$size += strlen($piece);

			if ($size > $most) {
				fclose($out);
				unlink($this->folder . $name);

				throw new \RuntimeException('large');
			}

			if (fwrite($out, $piece) !== strlen($piece)) {
				throw new \RuntimeException('write');
			}
		}

		fclose($in);

		if (!fclose($out)) {
			throw new \RuntimeException('write');
		}

		$zip->close();

		if ($stat && $stat['size'] != $size) {
			throw new \RuntimeException('broken');
		}
	}

	/**
	 * What the numbers with each style are: a date, a time, a percentage, or how many digits they have
	 *
	 * @return array<int, string|int>
	 */
	private function styles(string $path): array {
		if ($path === '') {
			return [];
		}

		$zip = new \ZipArchive();
		$zip->open($this->folder . 'source', \ZipArchive::RDONLY);
		$xml = $this->part($zip, $path);
		$zip->close();

		$formats = array_column($this->tags($xml, 'numFmt'), 'formatCode', 'numFmtId');

		if (!preg_match('/<(\w+:)?cellXfs\b.*?<\/\1?cellXfs>/s', $xml, $match)) {
			return [];
		}

		return array_map(static function (array $tag) use ($formats): string|int {
			$id = (int)($tag['numFmtId'] ?? 0);

			// Those that every Excel has have no code in the file
			if (!isset($formats[$id])) {
				return match (true) {
					$id >= 14 && $id <= 17, $id == 22, $id >= 27 && $id <= 36, $id >= 50 && $id <= 58 => 'date',
					$id >= 18 && $id <= 21, $id >= 45 && $id <= 47 => 'time',
					$id == 9, $id == 10 => 'percent',
					default => ''
				};
			}

			$code = strtolower(explode(';', $formats[$id])[0]);

			// Without texts and colours
			$code = (string)preg_replace('/"[^"]*"|\\\\.|_.|\*.|\[(?!h|m|s)[^\]]*\]/', '', $code);

			if (preg_match('/^0{2,}$/', $code)) {
				return strlen($code);
			}

			if (str_contains($code, '%')) {
				return 'percent';
			}

			if (str_contains($code, 'general') || !preg_match('/[ymdhs]/', $code)) {
				return '';
			}

			return preg_match('/[yd]/', $code) ? 'date' : 'time';
		}, $this->tags($match[0], 'xf'));
	}

	/**
	 * Texts that are used in several cells are in a list of their own. It goes to the disk: it may not fit in the memory.
	 *
	 * @param array<string, mixed> $position
	 *
	 * @return array<string, mixed>
	 */
	private function strings(array $position): array {
		[$xml, $next, $part] = $this->piece('shared', 'si', $position['offset']);

		$texts = fopen($this->folder . 'strings', 'ab');
		$places = fopen($this->folder . 'places', 'ab');

		if (!$texts || !$places || ($at = filesize($this->folder . 'strings')) === false) {
			throw new \RuntimeException('write');
		}

		$text = '';
		$inside = false;

		$save = static function (mixed $file, string $text): void {
			if (fwrite($file, $text) !== strlen($text)) {
				throw new \RuntimeException('write');
			}
		};

		$this->walk($xml, static function (\XMLReader $reader) use (&$text, &$at, &$inside, $texts, $places, $save): void {
			$name = $reader->localName;

			if ($reader->nodeType == \XMLReader::ELEMENT) {
				if ($name == 'si') {
					$text = '';

					if ($reader->isEmptyElement) {
						$save($places, pack('P', $at));
					}
				} elseif ($name == 'rPh') {
					// How the word is said, in Japanese
					$inside = !$reader->isEmptyElement;
				} elseif ($name == 't' && !$inside) {
					$text .= $reader->readString();
				}
			} elseif ($reader->nodeType == \XMLReader::END_ELEMENT) {
				if ($name == 'rPh') {
					$inside = false;
				} elseif ($name == 'si') {
					$text = self::unescape($text);
					$at += strlen($text);

					$save($texts, $text);
					$save($places, pack('P', $at));
				}
			}
		});

		if (!fclose($texts) || !fclose($places)) {
			throw new \RuntimeException('write');
		}

		clearstatcache();

		$position['part'] = $part / 3;
		$position['offset'] = $next;

		if ($next < 0) {
			$position['phase'] = 'sheet';
			$position['offset'] = 0;
		}

		return $position;
	}

	/**
	 * @param array<string, mixed> $setting
	 * @param array<string, mixed> $position
	 *
	 * @return array<string, mixed>
	 */
	private function sheet(array $setting, array $position): array {
		[$xml, $next, $part] = $this->piece('sheet', 'row', $position['offset']);

		['styles' => $styles, 'from1904' => $from1904] = json_decode((string)file_get_contents($this->folder . 'styles'), true);

		$rows = [];
		$shared = [];
		$row = $position['last'];
		$column = -1;
		$type = $style = $value = $inline = '';
		$formula = $said = false;

		$this->walk($xml, static function (\XMLReader $reader) use (&$rows, &$shared, &$row, &$column, &$type, &$style, &$value, &$inline, &$formula, &$said, $styles, $from1904): void {
			$name = $reader->localName;

			if ($reader->nodeType == \XMLReader::ELEMENT) {
				if ($name == 'row') {
					$row = (int)($reader->getAttribute('r') ?: $row + 1);
					$rows[] = [$row, []];
					$column = -1;
				} elseif ($name == 'c') {
					$place = (string)$reader->getAttribute('r');
					$column = preg_match('/^([A-Z]{1,3})\d*$/', $place, $match) ? self::column($match[1]) : $column + 1;
					$type = (string)$reader->getAttribute('t');
					$style = $styles[(int)$reader->getAttribute('s')] ?? '';
					$value = $inline = '';
					$formula = $said = false;
				} elseif ($name == 'f') {
					$formula = true;
				} elseif ($name == 'v') {
					$value = $reader->readString();
					$said = true;
				} elseif ($name == 't') {
					$inline .= $reader->readString();
				}
			} elseif ($reader->nodeType == \XMLReader::END_ELEMENT && $name == 'c' && $rows && $column < self::COLUMNS) {
				$at = count($rows) - 1;

				if ($formula && !$said && $type != 'inlineStr') {
					// A program wrote it and nobody worked it out. As an empty cell it would be wrong.
					$rows[$at][1][$column] = Cells::FORMULA;
				} elseif ($type == 's' && $value !== '') {
					if (!preg_match('/^\d+$/D', $value) || (int)$value > self::PARTS['strings']) {
						throw new \RuntimeException('broken');
					}

					$shared[(int)$value][] = [$at, $column];
					$rows[$at][1][$column] = '';
				} elseif ($type == 'inlineStr' || $type == 'str') {
					$rows[$at][1][$column] = self::unescape($type == 'str' ? $value : $inline);
				} elseif ($type == 'b' && $value !== '') {
					$rows[$at][1][$column] = $value === '1' ? '1' : '0';
				} elseif ($value !== '') {
					$rows[$at][1][$column] = $type == '' || $type == 'n' ? self::number($value, $style, (bool)$from1904) : $value;
				} elseif ($formula) {
					$rows[$at][1][$column] = Cells::FORMULA;
				}
			}
		});

		$this->share($rows, $shared);

		$position['last'] = $row;
		$position['rows'] = $this->write($rows, $position['rows']);
		$position['width'] = max($position['width'] ?? 0, $this->width);
		$position['part'] = 1 / 3 + $part * 2 / 3;
		$position['offset'] = $next;

		if ($next < 0) {
			$position['phase'] = 'done';
		}

		return $position;
	}

	/**
	 * Put the shared texts into their cells, in the order they are on the disk
	 *
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 * @param array<int, array<int, array{0: int, 1: int}>>   $shared number of the text => cells
	 */
	private function share(array &$rows, array $shared): void {
		if (!$shared) {
			return;
		}

		// A text that is not there is no empty cell
		if (!is_file($this->folder . 'places') || !is_file($this->folder . 'strings')) {
			throw new \RuntimeException('broken');
		}

		ksort($shared);

		$places = fopen($this->folder . 'places', 'rb');
		$texts = fopen($this->folder . 'strings', 'rb');

		if (!$places || !$texts) {
			throw new \RuntimeException('broken');
		}

		$size = fstat($texts)['size'];

		foreach ($shared as $number => $cells) {
			if ($number < 0 || fseek($places, $number * 8) || strlen($place = (string)fread($places, 16)) != 16) {
				throw new \RuntimeException('broken');
			}

			['from' => $from, 'to' => $to] = unpack('Pfrom/Pto', $place);

			if ($from < 0 || $to < $from || $to > $size || fseek($texts, $from)) {
				throw new \RuntimeException('broken');
			}

			if ($to - $from > self::CELL) {
				throw new \RuntimeException('cell:' . $rows[$cells[0][0]][0]);
			}

			$text = $to > $from ? (string)stream_get_contents($texts, $to - $from) : '';

			if (strlen($text) != $to - $from) {
				throw new \RuntimeException('broken');
			}

			foreach ($cells as [$row, $column]) {
				$rows[$row][1][$column] = $text;
			}
		}

		fclose($places);
		fclose($texts);
	}

	/**
	 * The next whole elements of a large file
	 *
	 * @param string $name   file
	 * @param string $tag    such as row
	 * @param int    $offset
	 *
	 * @return array{0: string, 1: int, 2: float} XML that can be read by itself, where the next piece starts (-1 at the end), and how
	 *                                            much is done (0 to 1)
	 */
	private function piece(string $name, string $tag, int $offset): array {
		$handle = fopen($this->folder . $name, 'rb');
		$size = (int)filesize($this->folder . $name);
		$start = (string)fread($handle, 65536);

		// Excel writes UTF-8, and nobody needs a document type
		if (str_contains($start, '<!DOCTYPE') || str_contains($start, '<!ENTITY') || str_contains(substr($start, 0, 200), "\0") || !preg_match('/<((?:\w+:)?)(?:worksheet|sst)\b[^>]*>/', $start, $root)) {
			throw new \RuntimeException('broken');
		}

		$prefix = $root[1];

		if (!$offset) {
			$offset = strpos($start, $root[0]) + strlen($root[0]);
		}

		$end = '</' . $prefix . $tag . '>';
		$text = '';
		$cut = false;

		fseek($handle, $offset);

		while ($cut === false && !feof($handle)) {
			$text .= fread($handle, self::PIECE);
			$cut = strrpos($text, $end);

			if ($cut === false && strlen($text) > 67108864) {
				throw new \RuntimeException('broken');
			}
		}

		fclose($handle);

		if ($cut !== false) {
			$cut += strlen($end);
		} elseif ($tag == 'si' && preg_match_all('/<' . $prefix . 'si\s*\/>/', $text, $empty, PREG_OFFSET_CAPTURE)) {
			// Empty texts at the end have a number too, and cells that use it
			[$last, $cut] = end($empty[0]);
			$cut += strlen($last);
		} else {
			// No more of them, or only empty rows
			return ['', -1, 1.0];
		}

		$text = substr($text, 0, $cut);

		// The first piece still has what is before the rows
		$first = strpos($text, '<' . $prefix . $tag);

		return [preg_replace('/\/>$/', '>', $root[0]) . substr($text, (int)$first) . '</' . substr(strtok($root[0], " \t\r\n>/"), 1) . '>', $offset + $cut, ($offset + $cut) / max(1, $size)];
	}

	/**
	 * @param callable $each gets the reader at every element and at every end of one
	 */
	private function walk(string $xml, callable $each): void {
		if ($xml === '') {
			return;
		}

		$errors = libxml_use_internal_errors(true);
		$reader = \XMLReader::XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);

		if (!$reader instanceof \XMLReader) {
			throw new \RuntimeException('broken');
		}

		while ($reader->read()) {
			$each($reader);
		}

		$reader->close();

		$fatal = array_filter(libxml_get_errors(), static fn (\LibXMLError $error): bool => $error->level == LIBXML_ERR_FATAL);

		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		if ($fatal) {
			throw new \RuntimeException('broken');
		}
	}

	/**
	 * @param string     $value
	 * @param string|int $style from styles()
	 */
	private static function number(string $value, string|int $style, bool $from1904): string|int|float {
		if (!is_numeric($value)) {
			return $value;
		}

		$number = (float)$value;

		if ($style === 'date' || $style === 'time') {
			// Days since 1900, which Excel takes for a leap year, or since 1904
			$days = $from1904 ? $number + 1462 : ($number < 60 ? $number + 1 : $number);

			if ($days < 0 || $days > 2958466) {
				return $value;
			}

			$seconds = (int)round(($days - floor($days)) * 86400);
			$time = gmdate(($seconds % 60) ? 'H:i:s' : 'H:i', $seconds);

			if ($style === 'time' && $days < 1.5) {
				return $time;
			}

			return gmdate('Y-m-d', ((int)floor($days) - 25569) * 86400) . ($seconds ? ' ' . $time : '');
		}

		if ($style === 'percent') {
			return (float)sprintf('%.13G', $number * 100) . '%';
		}

		// Whole ones without a point, also the 13 digits of a barcode. Excel knows 15 digits, the rest is noise.
		if (floor($number) == $number && abs($number) < 1e15) {
			return is_int($style) && $number >= 0 ? str_pad((string)(int)$number, $style, '0', STR_PAD_LEFT) : (int)$number;
		}

		return (float)sprintf('%.15G', $number);
	}

	/**
	 * Excel writes signs that XML does not have as _x000D_
	 */
	private static function unescape(string $text): string {
		if (!str_contains($text, '_x')) {
			return $text;
		}

		return (string)preg_replace_callback('/_x([0-9A-Fa-f]{4})_/', static function (array $match): string {
			$code = hexdec($match[1]);

			return $code == 13 || ($code < 32 && $code != 9 && $code != 10) ? '' : (string)mb_chr((int)$code, 'UTF-8');
		}, $text);
	}

	private static function column(string $letters): int {
		$column = 0;

		foreach (str_split($letters) as $letter) {
			$column = $column * 26 + ord($letter) - 64;
		}

		return $column - 1;
	}

	/**
	 * @param array<int, array{0: int, 1: array<int, mixed>}> $rows
	 * @param int                                             $total rows that are there already
	 *
	 * @return int rows that are there now
	 */
	private function write(array $rows, int $total): int {
		$lines = '';
		$file = $this->folder . 'rows';

		clearstatcache();

		$size = is_file($file) ? (int)filesize($file) : 0;

		$save = static function () use (&$lines, &$size, $file): void {
			$size += strlen($lines);

			if ($size > self::WHOLE) {
				throw new \RuntimeException('large');
			}

			if ($lines !== '' && file_put_contents($file, $lines, FILE_APPEND) !== strlen($lines)) {
				throw new \RuntimeException('write');
			}

			$lines = '';
		};

		$this->width = 0;

		foreach ($rows as [$number, $cells]) {
			$this->width = $cells ? max($this->width, max(array_keys($cells)) + 1) : $this->width;
			$cells = array_filter($cells, static fn (mixed $cell): bool => is_string($cell) ? trim($cell) !== '' : $cell !== null);

			if (!$cells) {
				continue;
			}

			$last = min(self::COLUMNS, max(array_keys($cells)) + 1);
			$row = [];
			$length = 0;

			for ($i = 0; $i < $last; $i++) {
				$row[] = $cells[$i] ?? '';
				$length += strlen((string)$row[$i]);
			}

			if ($length > self::MEMORY) {
				throw new \RuntimeException('cell:' . $number);
			}

			$lines .= json_encode([$number, $row], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
			$total++;

			if (strlen($lines) > self::MEMORY) {
				$save();
			}
		}

		// One more for the names of the columns, and some lines above them
		if ($total > self::ROWS + 20) {
			throw new \RuntimeException('rows');
		}

		$save();

		return $total;
	}
}
