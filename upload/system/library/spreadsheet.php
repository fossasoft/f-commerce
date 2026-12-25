<?php
namespace Fcommerce\System\Library;
/**
 * Class Spreadsheet
 *
 * Writes an Excel file (.xlsx) row by row, so long lists do not fill the memory
 *
 * $sheet = new \Fcommerce\System\Library\Spreadsheet('Products');
 * $sheet->row(['Name', 'Price'], true);
 * $sheet->row(['Small box', 19.0]);
 * $file = $sheet->save(); // a temporary file: send it, then delete it
 */
class Spreadsheet {
	/**
	 * @var resource
	 */
	private $handle;
	private string $path;
	private string $name;
	private int $rows = 0;
	private int $columns = 0;
	/**
	 * @var array<int, int>
	 */
	private array $widths = [];

	/**
	 * Constructor
	 *
	 * @param string $name of the sheet
	 */
	public function __construct(string $name = 'Sheet1') {
		$this->name = mb_substr((string)preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $name), 0, 31, 'UTF-8');
		$this->path = (string)tempnam(sys_get_temp_dir(), 'fcx');

		$handle = fopen($this->path, 'w');

		if (!$handle) {
			throw new \RuntimeException('Could not write a temporary file.');
		}

		$this->handle = $handle;
	}

	/**
	 * Numbers (int and float) become numbers in Excel, everything else text
	 *
	 * @param array<int, mixed> $values
	 * @param bool              $bold
	 *
	 * @return void
	 */
	public function row(array $values, bool $bold = false): void {
		$this->rows++;

		$xml = '<row r="' . $this->rows . '">';

		foreach (array_values($values) as $index => $value) {
			$cell = self::letter($index) . $this->rows;
			$style = $bold ? ' s="1"' : '';

			if (is_int($value) || (is_float($value) && is_finite($value))) {
				$xml .= '<c r="' . $cell . '"' . $style . '><v>' . json_encode($value) . '</v></c>';
			} elseif ((string)$value !== '') {
				// Characters XML does not allow, and Excel's limit for a cell
				$value = mb_substr((string)preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub((string)$value, 'UTF-8')), 0, 32000, 'UTF-8');

				// Excel takes _x0041_ for the letter A, unless the first _ is written this way too
				$text = (string)preg_replace('/_(?=x[0-9A-Fa-f]{4}_)/', '_x005F_', $value);

				$xml .= '<c r="' . $cell . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
			}

			$this->widths[$index] = min(60, max($this->widths[$index] ?? 8, mb_strlen((string)$value, 'UTF-8') + 2));
		}

		$this->columns = max($this->columns, count($values));

		fwrite($this->handle, $xml . '</row>');
	}

	/**
	 * Finish the file
	 *
	 * @return string path of a temporary file
	 */
	public function save(): string {
		fclose($this->handle);

		$columns = '';

		foreach ($this->widths as $index => $width) {
			$columns .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . $width . '" customWidth="1"/>';
		}

		$head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		$package = 'http://schemas.openxmlformats.org/package/2006';

		// The widths go before the rows, and are known only now
		$sheet = (string)tempnam(sys_get_temp_dir(), 'fcx');
		$to = fopen($sheet, 'w');
		$from = fopen($this->path, 'r');

		fwrite($to, $head . '<worksheet xmlns="' . $main . '"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' . ($columns ? '<cols>' . $columns . '</cols>' : '') . '<sheetData>');
		stream_copy_to_stream($from, $to);
		fwrite($to, '</sheetData>' . ($this->rows > 1 ? '<autoFilter ref="A1:' . self::letter(max(0, $this->columns - 1)) . $this->rows . '"/>' : '') . '</worksheet>');
		fclose($from);
		fclose($to);

		$file = (string)tempnam(sys_get_temp_dir(), 'fcx');

		$zip = new \ZipArchive();

		if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			throw new \RuntimeException('Could not write the Excel file.');
		}

		$zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="' . $package . '/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
		$zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="' . $package . '/relationships"><Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
		$zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="' . $main . '" xmlns:r="' . $office . '"><sheets><sheet name="' . htmlspecialchars($this->name, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
		$zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="' . $package . '/relationships"><Relationship Id="rId1" Type="' . $office . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $office . '/styles" Target="styles.xml"/></Relationships>');
		$zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="' . $main . '"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf xfId="0"/><xf fontId="1" applyFont="1" xfId="0"/></cellXfs></styleSheet>');
		$zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
		$zip->close();

		unlink($sheet);
		unlink($this->path);

		return $file;
	}

	/**
	 * @param int $index
	 *
	 * @return string A, B ... Z, AA
	 */
	private static function letter(int $index): string {
		$letter = '';

		for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
			$letter = chr(65 + ($index - 1) % 26) . $letter;
		}

		return $letter;
	}
}
