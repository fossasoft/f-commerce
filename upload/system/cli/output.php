<?php
namespace Fcommerce\System\Cli;
/**
 * Class Output
 *
 * Everything a command prints: messages, tables, JSON and CSV. Data goes to standard output, messages and
 * progress to standard error, so `php fc product list --format=json > products.json` keeps the file clean.
 *
 * @package Fcommerce\System\Cli
 */
class Output {
	/**
	 * @param string $format table, json, csv, yaml, ids or count
	 * @param bool   $quiet  no messages, only data and errors
	 * @param bool   $color
	 */
	public function __construct(public string $format = 'table', public bool $quiet = false, public bool $color = false) {
	}

	/**
	 * A line of data
	 */
	public function line(string $text = ''): void {
		$this->write($text . "\n");
	}

	private function write(string $text): void {
		if ($this->pending) {
			fwrite(STDERR, "\r\033[K");

			$this->pending = false;
		}

		fwrite(STDOUT, $text);
	}

	/**
	 * @var bool a progress line is on the screen and must be cleared before the next message
	 */
	private bool $pending = false;

	/**
	 * A message: to standard error, left out with --quiet
	 */
	public function info(string $text): void {
		if (!$this->quiet) {
			$this->message($text);
		}
	}

	public function success(string $text): void {
		if (!$this->quiet) {
			$this->message($this->paint('Success:', '32') . ' ' . self::bare($text));
		}
	}

	public function warning(string $text): void {
		$this->message($this->paint('Warning:', '33') . ' ' . self::bare($text));
	}

	public function error(string $text): void {
		$this->message($this->paint('Error:', '31') . ' ' . self::bare($text));
	}

	/**
	 * Progress of a long step: one line written over and over on a terminal, nothing in logs
	 */
	public function progress(string $text): void {
		if ($this->quiet || $text === '' || !stream_isatty(STDERR)) {
			return;
		}

		fwrite(STDERR, "\r\033[K" . mb_strimwidth($text, 0, 100, '…'));

		$this->pending = true;
	}

	private function message(string $text): void {
		if ($this->pending) {
			fwrite(STDERR, "\r\033[K");

			$this->pending = false;
		}

		fwrite(STDERR, $text . "\n");
	}

	/**
	 * Messages of the admin often start with their own "Success:" or "Warning:"
	 */
	private static function bare(string $text): string {
		return (string)preg_replace('/^(Success|Warning|Error)\s*:\s*/i', '', $text);
	}

	/**
	 * Ask before something that cannot be undone. --yes answers for the person.
	 */
	public function confirm(string $question, bool $yes): void {
		if ($yes) {
			return;
		}

		if (!stream_isatty(STDIN)) {
			throw new Error($question . ' Add --yes to answer yes without being asked.');
		}

		fwrite(STDERR, $question . ' [y/N] ');

		$answer = strtolower(trim((string)fgets(STDIN)));

		if ($answer != 'y' && $answer != 'yes') {
			throw new Error('Nothing was changed.');
		}
	}

	/**
	 * Rows of data in the chosen format. Only a table needs all of them at the same time.
	 *
	 * @param iterable<int, array<string, mixed>> $rows
	 * @param array<int, string>                  $fields the columns to show, in order; empty for all
	 */
	public function rows(iterable $rows, array $fields = []): void {
		// Here each row says itself what it has
		$own = !$fields && in_array($this->format, ['json', 'yaml'], true);

		$items = (static function () use ($rows, &$fields, $own): \Generator {
			foreach ($rows as $row) {
				if ($own) {
					yield $row;

					continue;
				}

				$fields = $fields ?: array_keys($row);
				$item = [];

				foreach ($fields as $field) {
					$item[$field] = $row[$field] ?? null;
				}

				yield $item;
			}
		})();

		// The first row says which fields there are. Without one it is over already, and cannot be gone through.
		if (!$items->valid()) {
			$items = [];
		}

		switch ($this->format) {
			case 'json':
				$line = '';

				foreach ($items as $item) {
					$this->line($line === '' ? '[' : $line . ',');

					$line = (string)preg_replace('/^/m', '    ', (string)json_encode($item ?: (object)[], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
				}

				$this->line($line === '' ? '[]' : $line . "\n]");
				break;
			case 'csv':
				$handle = fopen('php://output', 'w');

				fputcsv($handle, $fields, ',', '"', '');

				foreach ($items as $item) {
					fputcsv($handle, array_map([$this, 'scalar'], $item), ',', '"', '');
				}

				fclose($handle);
				break;
			case 'yaml':
				foreach ($items as $item) {
					$first = true;

					foreach ($item as $key => $value) {
						$this->line(($first ? '- ' : '  ') . $key . ': ' . $this->yaml($value));

						$first = false;
					}
				}
				break;
			case 'ids':
				$separator = '';

				foreach ($items as $item) {
					$this->write($separator . $this->scalar(reset($item)));
					$separator = ' ';
				}

				$this->line();
				break;
			case 'count':
				$this->line((string)iterator_count($items));
				break;
			default:
				$data = iterator_to_array($items, false);

				$this->table($fields, $data);
		}
	}

	/**
	 * One record: a two column table, or the record as JSON
	 *
	 * @param array<string, mixed> $item
	 * @param array<int, string>   $fields
	 */
	public function item(array $item, array $fields = []): void {
		if ($fields) {
			$item = array_intersect_key($item, array_flip($fields));
		}

		if ($this->format == 'json') {
			$this->line((string)json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

			return;
		}

		if ($this->format == 'yaml') {
			foreach ($item as $key => $value) {
				$this->line($key . ': ' . $this->yaml($value));
			}

			return;
		}

		$rows = [];

		foreach ($item as $key => $value) {
			$rows[] = ['field' => (string)$key, 'value' => $value];
		}

		$format = $this->format;

		if ($format != 'csv') {
			$this->format = 'table';
		}

		$this->rows($rows, ['field', 'value']);

		$this->format = $format;
	}

	/**
	 * A plain table with a header line
	 *
	 * @param array<int, string>               $fields
	 * @param array<int, array<string, mixed>> $data
	 */
	private function table(array $fields, array $data): void {
		if (!$data) {
			$this->info('Nothing found.');

			return;
		}

		$width = [];

		foreach ($fields as $field) {
			$width[$field] = mb_strwidth($field);
		}

		$cells = [];

		foreach ($data as $item) {
			$row = [];

			foreach ($fields as $field) {
				$text = $this->scalar($item[$field]);

				// One line per row, and no column wider than 60
				$text = preg_replace('/\s+/u', ' ', $text);

				if (mb_strwidth($text) > 60) {
					$text = mb_strimwidth($text, 0, 60, '…');
				}

				$row[$field] = $text;
				$width[$field] = max($width[$field], mb_strwidth($text));
			}

			$cells[] = $row;
		}

		$pad = static fn (string $text, int $size): string => $text . str_repeat(' ', max(0, $size - mb_strwidth($text)));

		$this->line($this->paint(rtrim(implode('  ', array_map(fn ($field) => $pad($field, $width[$field]), $fields))), '1'));

		foreach ($cells as $row) {
			$this->line(rtrim(implode('  ', array_map(fn ($field) => $pad($row[$field], $width[$field]), $fields))));
		}
	}

	/**
	 * A value as one line of text
	 */
	public function scalar(mixed $value): string {
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}

		if ($value === null) {
			return '';
		}

		if (is_array($value) || is_object($value)) {
			return (string)json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}

		return (string)$value;
	}

	private function yaml(mixed $value): string {
		if (is_array($value) || is_object($value)) {
			return (string)json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}

		$text = $this->scalar($value);

		return $text === '' || preg_match('/[:#\'"\n]|^\s|\s$/', $text) ? (string)json_encode($text, JSON_UNESCAPED_UNICODE) : $text;
	}

	private function paint(string $text, string $code): string {
		return $this->color ? "\033[" . $code . 'm' . $text . "\033[0m" : $text;
	}

	/**
	 * Text written for a web page (HTML, entities) as plain text
	 */
	public static function plain(mixed $text): string {
		if (is_array($text)) {
			$text = implode(' ', array_map([self::class, 'plain'], $text));
		}

		return trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', (string)$text)), ENT_QUOTES, 'UTF-8'));
	}
}
