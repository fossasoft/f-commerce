<?php
namespace Fcommerce\System\Library;
/**
 * Class Price History
 *
 * What each product really cost, for each customer group, and since when. EU shops may only call a price reduced against the
 * lowest price of the 30 days before (directive 98/6/EC, article 6a). Old prices cannot be found again later, so the shop
 * writes them down: when a product or a campaign is saved, and every hour for sales that start or end and for imports.
 *
 * Prices are without tax, in the shop's own currency. Only prices that customers could buy at count: a product that is off,
 * or not available yet, has none.
 *
 * In the table, special is 0 for a normal price, 1 for a sale, and 2 for a sale whose price is not lower than in the 30 days
 * before. The shop does not show the last kind as a sale.
 */
class PriceHistory {
	/**
	 * The days before a sale that count
	 */
	public const DAYS = 30;
	/**
	 * How long old prices are kept, in years
	 */
	private const KEEP = 2;
	/**
	 * A price that was there for less than this many seconds does not count: a product that is just being saved, or a slip
	 */
	private const SHORT = 60;
	/**
	 * How many products are done at once. A product that is saved meanwhile waits only for these.
	 */
	private const CHUNK = 5000;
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
	 * Write down the prices that changed since the last time
	 *
	 * @param int|array<int, int> $product_id one product, a list of them, or 0 for all of them
	 *
	 * @return void
	 */
	public function record(int|array $product_id = 0): void {
		if (is_array($product_id)) {
			foreach (array_chunk(array_filter(array_map('intval', $product_id)), self::CHUNK) as $product_ids) {
				$this->recordSome("IN (" . implode(',', $product_ids) . ")");
			}

			return;
		}

		if ($product_id) {
			$this->recordSome("= '" . (int)$product_id . "'");

			return;
		}

		$from = 0;

		do {
			$to = (int)$this->db->query("SELECT MAX(`product_id`) AS `product_id` FROM (SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` > '" . $from . "' ORDER BY `product_id` LIMIT " . self::CHUNK . ") `x`")->row['product_id'];

			// After the last product there may be history of products that are gone
			$this->recordSome($to ? "BETWEEN '" . ($from + 1) . "' AND '" . $to . "'" : "> '" . $from . "'");

			$from = $to;
		} while ($to);

		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_price_history` WHERE `date_end` < DATE_SUB(NOW(), INTERVAL " . self::KEEP . " YEAR)");
	}

	/**
	 * @param string $which SQL that comes after the product ID
	 *
	 * @return void
	 */
	private function recordSome(string $which): void {
		$lock = $this->db->escape(DB_PREFIX . 'price_history');

		// Two at once would write the same change twice. The next hour writes what is missed here.
		if (!(int)($this->db->query("SELECT GET_LOCK('" . $lock . "', 10) AS `ok`")->row['ok'] ?? 0)) {
			return;
		}

		try {
			$now = $this->db->escape((string)$this->db->query("SELECT NOW() AS `now`")->row['now']);

			$prices = "SELECT `p`.`product_id`, `cg`.`customer_group_id`, " . $this->priceSql() . " AS `price`, " . $this->discountSql('1') . " IS NOT NULL AS `special` FROM `" . DB_PREFIX . "product` `p` CROSS JOIN `" . DB_PREFIX . "customer_group` `cg` WHERE `p`.`status` = '1' AND `p`.`date_available` <= '" . $now . "' AND `p`.`product_id` " . $which;

			$this->db->query("UPDATE `" . DB_PREFIX . "product_price_history` `h` LEFT JOIN (" . $prices . ") `x` ON (`x`.`product_id` = `h`.`product_id` AND `x`.`customer_group_id` = `h`.`customer_group_id`) SET `h`.`date_end` = '" . $now . "' WHERE `h`.`date_end` IS NULL AND `h`.`product_id` " . $which . " AND (`x`.`price` IS NULL OR `x`.`price` <> `h`.`price` OR `x`.`special` <> (`h`.`special` > 0))");

			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_price_history` (`product_id`, `customer_group_id`, `price`, `special`, `date_start`) SELECT `x`.`product_id`, `x`.`customer_group_id`, `x`.`price`, `x`.`special`, '" . $now . "' FROM (" . $prices . ") `x` LEFT JOIN `" . DB_PREFIX . "product_price_history` `h` ON (`h`.`product_id` = `x`.`product_id` AND `h`.`customer_group_id` = `x`.`customer_group_id` AND `h`.`date_end` IS NULL) WHERE `h`.`product_id` IS NULL");

			$this->compareNew($now, $which);
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
		}
	}

	/**
	 * Mark the sales that began now with a price that is not lower than before
	 *
	 * @param string $now
	 * @param string $which SQL that comes after the product ID
	 *
	 * @return void
	 */
	private function compareNew(string $now, string $which): void {
		$groups = [];

		foreach ($this->db->query("SELECT `product_price_history_id`, `product_id`, `customer_group_id`, `price` FROM `" . DB_PREFIX . "product_price_history` WHERE `date_start` = '" . $now . "' AND `date_end` IS NULL AND `special` = '1' AND `product_id` " . $which)->rows as $row) {
			$groups[(int)$row['customer_group_id']][(int)$row['product_id']] = $row;
		}

		foreach ($groups as $customer_group_id => $rows) {
			foreach (array_chunk($rows, 500, true) as $chunk) {
				$sale = array_map(static fn (array $row): float => (float)$row['price'], $chunk);
				$same = [];

				foreach ($this->lowest($sale, $customer_group_id) as $id => $lowest) {
					if (self::compare($lowest, $sale[$id], $lowest)['sale'] === null) {
						$same[] = (int)$chunk[$id]['product_price_history_id'];
					}
				}

				if ($same) {
					$this->db->query("UPDATE `" . DB_PREFIX . "product_price_history` SET `special` = '2' WHERE `product_price_history_id` IN (" . implode(',', $same) . ")");
				}
			}
		}
	}

	/**
	 * For a WHERE: products that are not called a sale, because they cost as little in the 30 days before
	 *
	 * @param int $customer_group_id
	 *
	 * @return string SQL, with the product table as p
	 */
	public static function notReducedSql(int $customer_group_id): string {
		return "EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_price_history` `pph` WHERE `pph`.`product_id` = `p`.`product_id` AND `pph`.`customer_group_id` = '" . $customer_group_id . "' AND `pph`.`date_end` IS NULL AND `pph`.`special` = '2')";
	}

	/**
	 * The lowest price of the 30 days before a sale
	 *
	 * @param array<int, float> $sale              the sale price of each product now, by product ID
	 * @param int               $customer_group_id
	 *
	 * @return array<int, float> by product ID, without the products whose earlier price is not known
	 */
	public function lowest(array $sale, int $customer_group_id): array {
		if (!$sale) {
			return [];
		}

		$rows = [];

		foreach ($this->db->query("SELECT `product_id`, `price`, `special`, `date_start`, `date_end` FROM `" . DB_PREFIX . "product_price_history` WHERE `product_id` IN (" . implode(',', array_map('intval', array_keys($sale))) . ") AND `customer_group_id` = '" . (int)$customer_group_id . "' ORDER BY `product_id`, `date_start` DESC, `product_price_history_id` DESC")->rows as $row) {
			$rows[(int)$row['product_id']][] = $row;
		}

		$lowest = [];

		foreach ($rows as $product_id => $history) {
			$price = self::before($history, (float)$sale[$product_id], time());

			if ($price !== null) {
				$lowest[$product_id] = $price;
			}
		}

		return $lowest;
	}

	/**
	 * The lowest price of the 30 days before the sale of now began
	 *
	 * @param array<int, array{price: string|float, special: string|int, date_start: string, date_end: string|null}> $history newest first
	 * @param float                                                                                                    $price   of the sale now
	 * @param int                                                                                                      $now
	 *
	 * @return float|null null when nothing is known from before
	 */
	public static function before(array $history, float $price, int $now): ?float {
		$history = array_values(array_filter($history, static fn (array $row): bool => (float)$row['price'] > 0 && (!$row['date_end'] || strtotime($row['date_end']) - strtotime($row['date_start']) >= self::SHORT)));
		$since = $now;
		$key = 0;

		// The sale itself, also when the product was off for some days in between
		while (isset($history[$key]) && $history[$key]['special'] && abs((float)$history[$key]['price'] - $price) < 0.0001) {
			$since = (int)strtotime($history[$key]['date_start']);
			$key++;
		}

		$from = (int)strtotime('-' . self::DAYS . ' days', $since);
		$lowest = null;
		$last = null;

		for (; isset($history[$key]); $key++) {
			$row = $history[$key];
			$end = $row['date_end'] ? (int)strtotime($row['date_end']) : $now;

			$last ??= (float)$row['price'];

			if ($end <= $from) {
				break;
			}

			$lowest = min($lowest ?? INF, (float)$row['price']);
		}

		// It was not on sale at any price in those days: then the last price it had
		return $lowest ?? $last;
	}

	/**
	 * What to show for a product on sale
	 *
	 * @param float      $price  the normal price
	 * @param float      $sale   the sale price
	 * @param float|null $lowest from lowest()
	 *
	 * @return array{price: float, sale: float|null, lowest: bool} the crossed-out price, the sale price or null when it is not lower than before, and whether the crossed-out price is the lowest of the 30 days: always, when the shop knows it
	 */
	public static function compare(float $price, float $sale, ?float $lowest): array {
		if ($lowest === null) {
			return ['price' => $price, 'sale' => $sale, 'lowest' => false];
		}

		// It already cost as little in the 30 days before, so it may not be called a sale
		if ($lowest - $sale < 0.0001) {
			return ['price' => $sale, 'sale' => null, 'lowest' => false];
		}

		return ['price' => $lowest, 'sale' => $sale, 'lowest' => true];
	}

	/**
	 * The latest prices of a product, newest first
	 *
	 * @param int $product_id
	 * @param int $customer_group_id
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getHistory(int $product_id, int $customer_group_id, int $limit = 20): array {
		return $this->db->query("SELECT `price`, `date_start`, `date_end` FROM `" . DB_PREFIX . "product_price_history` WHERE `product_id` = '" . (int)$product_id . "' AND `customer_group_id` = '" . (int)$customer_group_id . "' AND (`date_end` IS NULL OR `date_end` > `date_start`) ORDER BY `date_start` DESC, `product_price_history_id` DESC LIMIT " . max(1, $limit))->rows;
	}

	/**
	 * What a product costs now: its normal price, and its sale price when it has one
	 *
	 * @param int $product_id
	 * @param int $customer_group_id
	 *
	 * @return array{price: float, special: float|null}|array{}
	 */
	public function getPrice(int $product_id, int $customer_group_id): array {
		$row = $this->db->query("SELECT COALESCE(" . $this->discountSql('0') . ", `p`.`price`) AS `price`, " . $this->discountSql('1') . " AS `special` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "customer_group` `cg` ON (`cg`.`customer_group_id` = '" . (int)$customer_group_id . "') WHERE `p`.`product_id` = '" . (int)$product_id . "'")->row;

		return $row ? ['price' => (float)$row['price'], 'special' => $row['special'] === null ? null : (float)$row['special']] : [];
	}

	/**
	 * Forget a product that was deleted
	 *
	 * @param int $product_id
	 *
	 * @return void
	 */
	public function delete(int $product_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_price_history` WHERE `product_id` = '" . (int)$product_id . "'");
	}

	/**
	 * What one costs: the sale price, the price of the customer group, or the normal price. The same as in the shop's product model.
	 *
	 * @return string SQL
	 */
	private function priceSql(): string {
		return "ROUND(COALESCE(" . $this->discountSql('1') . ", " . $this->discountSql('0') . ", `p`.`price`), 4)";
	}

	/**
	 * @param string $special 1 for the sale price, 0 for the price of the customer group
	 *
	 * @return string SQL
	 */
	private function discountSql(string $special): string {
		return "(SELECT (CASE WHEN `pd`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`pd`.`price` / 100))) WHEN `pd`.`type` = 'S' THEN (`p`.`price` - `pd`.`price`) ELSE `pd`.`price` END) FROM `" . DB_PREFIX . "product_discount` `pd` WHERE `pd`.`product_id` = `p`.`product_id` AND `pd`.`customer_group_id` = `cg`.`customer_group_id` AND `pd`.`quantity` = '1' AND `pd`.`special` = '" . $special . "' AND ((`pd`.`date_start` = '0000-00-00' OR `pd`.`date_start` < NOW()) AND (`pd`.`date_end` = '0000-00-00' OR `pd`.`date_end` > NOW())) ORDER BY `pd`.`priority` ASC, `pd`.`price` ASC LIMIT 1)";
	}
}
