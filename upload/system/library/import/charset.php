<?php
namespace Fcommerce\System\Library\Import;
/**
 * Class Charset
 *
 * Which alphabet a text file is written in, and the same file in UTF-8. The tables are here because not every server has them: PHP
 * knows no windows-1253, and what iconv knows depends on the server.
 *
 * @package Fcommerce\System\Library\Import
 */
class Charset {
	/**
	 * What the bytes from 80 to ff mean, four hexadecimal digits each
	 */
	private const TABLES = [
		'windows-1250' => '20acfffd201afffd201e202620202021fffd203001602039015a0164017d0179fffd20182019201c201d202220132014fffd21220161203a015b0165017e017a00a002c702d8014100a4010400a600a700a800a9015e00ab00ac00ad00ae017b00b000b102db014200b400b500b600b700b80105015f00bb013d02dd013e017c015400c100c2010200c40139010600c7010c00c9011800cb011a00cd00ce010e01100143014700d300d4015000d600d70158016e00da017000dc00dd016200df015500e100e2010300e4013a010700e7010d00e9011900eb011b00ed00ee010f01110144014800f300f4015100f600f70159016f00fa017100fc00fd016302d9',
		'windows-1251' => '04020403201a0453201e20262020202120ac203004092039040a040c040b040f045220182019201c201d202220132014fffd21220459203a045a045c045b045f00a0040e045e040800a4049000a600a7040100a9040400ab00ac00ad00ae040700b000b104060456049100b500b600b704512116045400bb04580405045504570410041104120413041404150416041704180419041a041b041c041d041e041f0420042104220423042404250426042704280429042a042b042c042d042e042f0430043104320433043404350436043704380439043a043b043c043d043e043f0440044104420443044404450446044704480449044a044b044c044d044e044f',
		'windows-1252' => '20acfffd201a0192201e20262020202102c62030016020390152fffd017dfffdfffd20182019201c201d20222013201402dc21220161203a0153fffd017e017800a000a100a200a300a400a500a600a700a800a900aa00ab00ac00ad00ae00af00b000b100b200b300b400b500b600b700b800b900ba00bb00bc00bd00be00bf00c000c100c200c300c400c500c600c700c800c900ca00cb00cc00cd00ce00cf00d000d100d200d300d400d500d600d700d800d900da00db00dc00dd00de00df00e000e100e200e300e400e500e600e700e800e900ea00eb00ec00ed00ee00ef00f000f100f200f300f400f500f600f700f800f900fa00fb00fc00fd00fe00ff',
		'windows-1253' => '20acfffd201a0192201e202620202021fffd2030fffd2039fffdfffdfffdfffdfffd20182019201c201d202220132014fffd2122fffd203afffdfffdfffdfffd00a00385038600a300a400a500a600a700a800a9fffd00ab00ac00ad00ae201500b000b100b200b3038400b500b600b703880389038a00bb038c00bd038e038f0390039103920393039403950396039703980399039a039b039c039d039e039f03a003a1fffd03a303a403a503a603a703a803a903aa03ab03ac03ad03ae03af03b003b103b203b303b403b503b603b703b803b903ba03bb03bc03bd03be03bf03c003c103c203c303c403c503c603c703c803c903ca03cb03cc03cd03cefffd',
		'windows-1254' => '20acfffd201a0192201e20262020202102c62030016020390152fffdfffdfffdfffd20182019201c201d20222013201402dc21220161203a0153fffdfffd017800a000a100a200a300a400a500a600a700a800a900aa00ab00ac00ad00ae00af00b000b100b200b300b400b500b600b700b800b900ba00bb00bc00bd00be00bf00c000c100c200c300c400c500c600c700c800c900ca00cb00cc00cd00ce00cf011e00d100d200d300d400d500d600d700d800d900da00db00dc0130015e00df00e000e100e200e300e400e500e600e700e800e900ea00eb00ec00ed00ee00ef011f00f100f200f300f400f500f600f700f800f900fa00fb00fc0131015f00ff',
		'cp737' => '039103920393039403950396039703980399039a039b039c039d039e039f03a003a103a303a403a503a603a703a803a903b103b203b303b403b503b603b703b803b903ba03bb03bc03bd03be03bf03c003c103c303c203c403c503c603c703c8259125922593250225242561256225562555256325512557255d255c255b251025142534252c251c2500253c255e255f255a25542569256625602550256c25672568256425652559255825522553256b256a2518250c25882584258c2590258003c903ac03ad03ae03ca03af03cc03cd03cb03ce038603880389038a038c038e038f00b12265226403aa03ab00f7224800b0221900b7221a207f00b225a000a0'
	];
	/**
	 * Languages of a shop that say which alphabet an old file has. Everything else is windows-1252.
	 */
	private const LANGUAGES = [
		'windows-1253' => ['el'],
		'windows-1251' => ['bg', 'ru', 'uk', 'be', 'mk', 'sr'],
		'windows-1250' => ['pl', 'cs', 'sk', 'hu', 'ro', 'hr', 'sl', 'bs', 'sq'],
		'windows-1254' => ['tr', 'az']
	];
	private const PIECE = 1048576;

	/**
	 * @return array<int, string>
	 */
	public static function all(): array {
		return ['utf-8', 'utf-16le', 'utf-16be', ...array_keys(self::TABLES)];
	}

	/**
	 * @param string             $file
	 * @param array<int, string> $languages codes of the languages of the shop, such as en-gb
	 *
	 * @return string one of all()
	 */
	public static function find(string $file, array $languages = []): string {
		$handle = fopen($file, 'rb');

		if (!$handle) {
			return 'utf-8';
		}

		$start = (string)fread($handle, 4096);

		if (str_starts_with($start, "\xEF\xBB\xBF")) {
			fclose($handle);

			return 'utf-8';
		}

		// With its mark, or with an empty byte next to every letter
		$even = $odd = 0;

		for ($i = 0, $length = strlen($start); $i < $length; $i++) {
			if ($start[$i] === "\0") {
				$i % 2 ? $odd++ : $even++;
			}
		}

		if (str_starts_with($start, "\xFF\xFE") || $odd > $length / 5) {
			fclose($handle);

			return 'utf-16le';
		}

		if (str_starts_with($start, "\xFE\xFF") || $even > $length / 5) {
			fclose($handle);

			return 'utf-16be';
		}

		rewind($handle);

		$rest = '';
		$bytes = array_fill(128, 128, 0);
		$pairs = 0;
		$valid = true;

		while (!feof($handle)) {
			$piece = $rest . fread($handle, self::PIECE);

			if ($valid) {
				// A letter that is cut in two waits for its other half
				$cut = strlen($piece);

				for ($i = 1; $i <= 3 && $i <= $cut; $i++) {
					$byte = ord($piece[$cut - $i]);

					if ($byte >= 0xC0) {
						$cut -= $i;

						break;
					}

					if ($byte < 0x80) {
						break;
					}
				}

				$rest = feof($handle) ? '' : substr($piece, $cut);

				if (mb_check_encoding(feof($handle) ? $piece : substr($piece, 0, $cut), 'UTF-8')) {
					continue;
				}

				// Count from the start
				$valid = false;
				$rest = '';

				rewind($handle);

				continue;
			}

			foreach (count_chars($piece, 1) as $byte => $total) {
				if ($byte >= 128) {
					$bytes[$byte] += $total;
				}
			}

			$pairs += (int)preg_match_all('/[\x80-\xff](?=[\x80-\xff])/', $piece);
		}

		fclose($handle);

		return $valid ? 'utf-8' : self::guess($bytes, $pairs, $languages);
	}

	/**
	 * Whole words of other letters are Greek or Cyrillic. Single ones between Latin letters are accents.
	 *
	 * @param array<int, int>    $bytes how often each is there
	 * @param int                $pairs how many have another one next to them
	 * @param array<int, string> $languages
	 *
	 * @return string
	 */
	private static function guess(array $bytes, int $pairs, array $languages): string {
		$total = max(1, array_sum($bytes));
		$codes = array_map(static fn (string $code): string => strtolower(explode('-', $code)[0]), $languages);
		$spoken = array_keys(array_filter(self::LANGUAGES, static fn (array $list): bool => (bool)array_intersect($list, $codes)));

		if ($pairs / $total > 0.4) {
			// The letters of DOS are lower: windows has hardly any of 80 to 9f in a text
			if (array_sum(array_slice($bytes, 0, 32)) / $total > 0.3) {
				return 'cp737';
			}

			$words = array_values(array_intersect(['windows-1253', 'windows-1251'], $spoken));

			if (count($words) == 1) {
				return $words[0];
			}

			// The most common letter of Russian and Bulgarian after "o" is a rare one in Greek
			return $bytes[0xE0] / $total > 0.02 ? 'windows-1251' : 'windows-1253';
		}

		return array_values(array_intersect(['windows-1250', 'windows-1254'], $spoken))[0] ?? 'windows-1252';
	}

	/**
	 * A copy in UTF-8, with one kind of line end
	 *
	 * @param string $from
	 * @param string $to
	 * @param string $charset
	 *
	 * @return void
	 */
	public static function convert(string $from, string $to, string $charset): void {
		$in = fopen($from, 'rb');
		$out = fopen($to, 'wb');

		if (!$in || !$out) {
			throw new \RuntimeException('write');
		}

		$wide = str_starts_with($charset, 'utf-16');
		$table = isset(self::TABLES[$charset]) ? self::table($charset) : [];
		$first = true;
		$rest = '';
		$lines = null;

		while (!feof($in)) {
			$chunk = fread($in, self::PIECE);

			if ($chunk === false || ($chunk === '' && !feof($in))) {
				throw new \RuntimeException('broken');
			}

			$piece = $rest . $chunk;
			$rest = '';

			if ($wide) {
				$cut = strlen($piece) - strlen($piece) % 2;

				// Half of a letter that needs two
				if (!feof($in) && $cut >= 2 && (ord($piece[$cut - ($charset == 'utf-16le' ? 1 : 2)]) & 0xFC) == 0xD8) {
					$cut -= 2;
				}

				$rest = feof($in) ? '' : substr($piece, $cut);
				$piece = mb_convert_encoding(substr($piece, 0, $cut), 'UTF-8', strtoupper($charset));
			} elseif ($table) {
				$piece = strtr($piece, $table);
			}

			if ($first) {
				$piece = str_starts_with($piece, "\xEF\xBB\xBF") ? substr($piece, 3) : $piece;
				$first = false;
			}

			// Files of an old Mac have only the other half of a line end
			$lines ??= str_contains($piece, "\n") || !str_contains($piece, "\r") ? '' : "\r";

			$piece = $lines ? str_replace("\r", "\n", $piece) : $piece;

			// A disk that is full: half a file would look like one with fewer products
			if (fwrite($out, $piece) !== strlen($piece)) {
				throw new \RuntimeException('write');
			}
		}

		fclose($in);

		if (!fclose($out)) {
			throw new \RuntimeException('write');
		}
	}

	/**
	 * @return array<string, string> byte => the same letter in UTF-8
	 */
	private static function table(string $charset): array {
		$table = [];

		foreach (str_split(self::TABLES[$charset], 4) as $i => $code) {
			$table[chr(128 + $i)] = mb_chr((int)hexdec($code), 'UTF-8');
		}

		return $table;
	}
}
