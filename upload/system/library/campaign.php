<?php
namespace Fcommerce\System\Library;
/**
 * Class Campaign
 *
 * Sale campaigns: a discount for categories, brands or products between two dates. Each campaign writes its sale prices into
 * product_discount with its campaign_id, so lists, filters, the cart and extensions see normal sale prices.
 */
class Campaign {
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $cache;
	/**
	 * @var ?object
	 */
	private ?object $feature;
	/**
	 * @var PriceHistory
	 */
	private PriceHistory $history;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->cache = $registry->get('cache');
		$this->feature = $registry->get('feature');
		$this->history = new PriceHistory($registry);
	}

	/**
	 * Write the sale prices again: after a campaign or a product changed, and every hour for products that changed another way
	 *
	 * @param int|array<int, int> $product_id one product, a list of them, or 0 for all of them
	 *
	 * @return void
	 */
	public function refresh(int|array $product_id = 0): void {
		if (is_array($product_id)) {
			// Many at a time, but not so many that a shop with large campaigns waits
			foreach (array_chunk(array_filter(array_map('intval', $product_id)), 2000) as $product_ids) {
				$this->write(implode(',', $product_ids), $product_ids);
			}
		} else {
			$this->write($product_id ? (string)$product_id : '', $product_id);
		}
	}

	/**
	 * @param string              $in         ids with commas, or nothing for all products
	 * @param int|array<int, int> $product_id the same for the price history
	 *
	 * @return void
	 */
	private function write(string $in, int|array $product_id): void {
		$campaigns = [];

		// System > Features can switch all campaigns off
		if (!$this->feature || $this->feature->on('campaign')) {
			$campaigns = $this->db->query("SELECT * FROM `" . DB_PREFIX . "campaign` WHERE `status` = '1' AND (`date_end` = '0000-00-00' OR `date_end` >= CURDATE()) ORDER BY `sort_order`, `campaign_id`")->rows;
		}

		$only = $in ? " AND `product_id` IN (" . $in . ")" : "";

		$this->db->query("START TRANSACTION");

		try {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "product_discount` WHERE `campaign_id` != '0'" . $only);

			foreach ($campaigns as $position => $campaign) {
				$this->db->query($this->sql($campaign, $position, $in));
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		// Every price that changed by now, for the lowest price of the last 30 days
		$this->history->record($product_id);

		$this->cache->delete('product');
	}

	/**
	 * How many products have a price from each campaign
	 *
	 * @return array<int, int>
	 */
	public function totals(): array {
		return array_map('intval', array_column($this->db->query("SELECT `campaign_id`, COUNT(DISTINCT `product_id`) AS `total` FROM `" . DB_PREFIX . "product_discount` WHERE `campaign_id` != '0' GROUP BY `campaign_id`")->rows, 'total', 'campaign_id'));
	}

	/**
	 * @param array<string, mixed> $campaign
	 * @param int                  $position
	 * @param string               $in         only these products, or nothing for all of them
	 *
	 * @return string
	 */
	private function sql(array $campaign, int $position, string $in): string {
		$ids = static fn (string $key): string => implode(',', array_map('intval', (array)json_decode((string)$campaign[$key], true)));

		$any = [];

		if ($campaign['everything']) {
			$any[] = "1";
		}

		// With the categories under them
		if ($ids('category')) {
			$any[] = "`p`.`product_id` IN (SELECT `p2c`.`product_id` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `cp`.`path_id` IN (" . $ids('category') . "))";
		}

		if ($ids('manufacturer')) {
			$any[] = "`p`.`manufacturer_id` IN (" . $ids('manufacturer') . ")";
		}

		if ($ids('product')) {
			$any[] = "`p`.`product_id` IN (" . $ids('product') . ")";
		}

		$where = "(" . ($any ? implode(" OR ", $any) : "0") . ") AND `p`.`price` > '0'";

		if ($ids('exclude')) {
			$where .= " AND `p`.`product_id` NOT IN (" . $ids('exclude') . ")";
		}

		if ($ids('customer_group')) {
			$where .= " AND `cg`.`customer_group_id` IN (" . $ids('customer_group') . ")";
		}

		if ($in) {
			$where .= " AND `p`.`product_id` IN (" . $in . ")";
		}

		// An amount that is more than the price would give the product away
		if ($campaign['type'] == 'S') {
			$where .= " AND `p`.`price` > '" . (float)$campaign['value'] . "'";
		}

		$start = $campaign['date_start'] ?: '0000-00-00';

		// The shop compares with the start of the day: the last day counts too
		$end = $campaign['date_end'] && $campaign['date_end'] != '0000-00-00' ? date('Y-m-d', strtotime($campaign['date_end'] . ' +1 day')) : '0000-00-00';

		// Products that keep their own sale price
		if ($campaign['own_sale']) {
			$where .= " AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_discount` `own` WHERE `own`.`product_id` = `p`.`product_id` AND `own`.`customer_group_id` = `cg`.`customer_group_id` AND `own`.`special` = '1' AND `own`.`campaign_id` = '0' AND (`own`.`date_end` = '0000-00-00' OR `own`.`date_end` > CURDATE()))";
		}

		// Before a product's own prices, and in the campaigns' own order
		return "INSERT INTO `" . DB_PREFIX . "product_discount` (`product_id`, `customer_group_id`, `quantity`, `priority`, `price`, `type`, `special`, `date_start`, `date_end`, `campaign_id`) SELECT `p`.`product_id`, `cg`.`customer_group_id`, '1', '" . ($position - 1000) . "', '" . (float)$campaign['value'] . "', '" . ($campaign['type'] == 'S' ? 'S' : 'P') . "', '1', '" . $this->db->escape($start) . "', '" . $this->db->escape($end) . "', '" . (int)$campaign['campaign_id'] . "' FROM `" . DB_PREFIX . "product` `p` CROSS JOIN `" . DB_PREFIX . "customer_group` `cg` WHERE " . $where;
	}
}
