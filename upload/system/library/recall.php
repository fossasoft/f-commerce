<?php
namespace Fcommerce\System\Library;
/**
 * Class Recall
 *
 * Products that are called back, and safety warnings about products (regulation 2023/988, articles 35 to 37). The notice has the
 * form that regulation 2024/1435 lays down. Catalog > Recalls makes them; the shop shows them and the buyers get an email.
 *
 * The shop and the admin both use it: new \Fcommerce\System\Library\Recall($this->registry)
 */
class Recall {
	public const TYPES = ['recall', 'warning'];
	/**
	 * What a consumer can choose from. The law asks for at least two of them.
	 */
	public const REMEDIES = ['repair', 'replace', 'refund'];
	/**
	 * Emails in one go, and how often one is tried
	 */
	public const BATCH = 20;
	private const TRIES = 3;
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	private \Fcommerce\System\Engine\Registry $registry;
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
		$this->registry = $registry;
		$this->db = $registry->get('db');
	}

	/**
	 * What the shop shows now. Every page asks for it, so it is kept.
	 *
	 * @return array<int, array<int, int>> products and their variants, by recall ID. The newest first.
	 */
	public function open(): array {
		$cache = $this->registry->get('cache');

		$open = $cache->get('recall');

		if (!is_array($open) || !isset($open['recalls'])) {
			$recalls = [];

			foreach (array_column($this->db->query("SELECT `recall_id` FROM `" . DB_PREFIX . "recall` WHERE `status` = '1' ORDER BY `recall_id` DESC")->rows, 'recall_id') as $recall_id) {
				$recalls[(int)$recall_id] = $this->products((int)$recall_id);
			}

			$open = ['recalls' => $recalls];

			$cache->set('recall', $open);
		}

		return $open['recalls'];
	}

	/**
	 * The products of a recall with all their variants
	 *
	 * @param int $recall_id
	 *
	 * @return array<int, int>
	 */
	public function products(int $recall_id): array {
		return array_map('intval', array_column($this->db->query("SELECT DISTINCT `p`.`product_id` FROM `" . DB_PREFIX . "recall_product` `rp` INNER JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `rp`.`product_id` OR (`p`.`master_id` = `rp`.`product_id` AND `rp`.`product_id` > '0')) WHERE `rp`.`recall_id` = '" . (int)$recall_id . "' ORDER BY `p`.`product_id`")->rows, 'product_id'));
	}

	/**
	 * One recall with its words in one language, or in the main language where they are missing
	 *
	 * @param int $recall_id
	 * @param int $language_id
	 *
	 * @return array<string, mixed> empty when there is none
	 */
	public function get(int $recall_id, int $language_id): array {
		$recall = $this->db->query("SELECT * FROM `" . DB_PREFIX . "recall` WHERE `recall_id` = '" . (int)$recall_id . "'")->row;

		if (!$recall) {
			return [];
		}

		$texts = array_column($this->db->query("SELECT * FROM `" . DB_PREFIX . "recall_description` WHERE `recall_id` = '" . (int)$recall_id . "' ORDER BY `language_id`")->rows, null, 'language_id');

		$filled = static fn (array $text, string $field): bool => trim((string)($text[$field] ?? '')) !== '';

		// Another language helps out with one that has the whole notice, so that nobody reads half of it
		$other = array_find($texts, static fn (array $text): bool => $filled($text, 'name') && $filled($text, 'hazard') && $filled($text, 'action')) ?? [];

		foreach (['name', 'hazard', 'action', 'remedy'] as $field) {
			$recall[$field] = trim((string)(array_find([$texts[$language_id] ?? [], $other, ...$texts], static fn (array $text): bool => $filled($text, $field))[$field] ?? ''));
		}

		$recall['remedies'] = array_values(array_intersect(self::REMEDIES, explode(',', $recall['remedies'])));

		return $recall;
	}

	/**
	 * What the notice says, ready for a page or an email. The words of the headings are laid down by law.
	 *
	 * @param array<string, mixed>  $recall   from get()
	 * @param array<string, string> $texts    of the file information/recall
	 * @param string                $company  who calls the products back
	 * @param string                $format   of dates
	 *
	 * @return array<string, mixed> safe HTML by part
	 */
	public static function notice(array $recall, array $texts, string $company, string $format): array {
		$date = static fn (?string $date): string => $date && !str_starts_with($date, '0000') ? date($format, (int)strtotime($date)) : '';

		$from = $date($recall['date_from']);
		$to = $date($recall['date_to']);

		$remedies = array_map(static fn (string $remedy): string => $texts['text_remedy_' . $remedy], $recall['remedies']);

		$contact = [];

		if ($recall['telephone'] !== '') {
			$contact[] = '<a href="tel:' . preg_replace('/[^0-9+]/', '', $recall['telephone']) . '">' . $recall['telephone'] . '</a>';
		}

		if ($recall['email'] !== '') {
			$contact[] = '<a href="mailto:' . $recall['email'] . '">' . $recall['email'] . '</a>';
		}

		if (preg_match('~^https?://~i', $recall['url'])) {
			$contact[] = '<a href="' . $recall['url'] . '" rel="noopener">' . $recall['url'] . '</a>';
		}

		return [
			'type'     => $recall['type'],
			'label'    => $texts['text_label_' . $recall['type']],
			'title'    => sprintf($texts['text_title_' . $recall['type']], $company, $recall['name']),
			'date'     => $date($recall['date_added']),
			'name'     => $recall['name'],
			'batch'    => $recall['batch'],
			'sold'     => $from || $to ? sprintf($texts[$from && $to ? 'text_sold_between' : ($from ? 'text_sold_from' : 'text_sold_to')], ...array_values(array_filter([$from, $to]))) : '',
			'hazard'   => nl2br($recall['hazard'], false),
			'action'   => nl2br($recall['action'], false),
			'remedies' => $remedies,
			'remedy'   => nl2br($recall['remedy'], false),
			'contact'  => $contact
		];
	}

	/**
	 * After a product or a variant was saved or deleted: a new variant of a product that is called back is called back too
	 *
	 * @return void
	 */
	public function follow(): void {
		if ($this->db->query("SELECT `recall_id` FROM `" . DB_PREFIX . "recall` WHERE `status` = '1' LIMIT 1")->num_rows) {
			$this->refresh();
		}
	}

	/**
	 * Products that may not be sold while they are called back. Run after a recall was saved or deleted.
	 *
	 * @return void
	 */
	public function refresh(): void {
		$this->registry->get('cache')->delete('recall');

		$stopped = [];

		foreach ($this->db->query("SELECT `recall_id` FROM `" . DB_PREFIX . "recall` WHERE `status` = '1' AND `stop_sale` = '1' ORDER BY `recall_id`")->rows as $row) {
			foreach ($this->products((int)$row['recall_id']) as $product_id) {
				$stopped[$product_id] = (int)$row['recall_id'];
			}
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `recall_id` = '0' WHERE `recall_id` != '0'" . ($stopped ? " AND `product_id` NOT IN (" . implode(',', array_keys($stopped)) . ")" : ""));

		foreach ($stopped as $product_id => $recall_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `recall_id` = '" . $recall_id . "' WHERE `product_id` = '" . $product_id . "'");
		}

		$this->registry->get('cache')->delete('product');
	}

	/**
	 * Everybody who bought the products in the days of the recall
	 *
	 * @param int $recall_id
	 *
	 * @return array<string, array<string, mixed>> the newest order by address, with the numbers of all
	 */
	private function people(int $recall_id): array {
		$recall = $this->get($recall_id, 0);

		// Also of a product, or of one of its variants, that is not in the shop any more
		$own = $recall ? array_map('intval', array_column($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "recall_product` WHERE `recall_id` = '" . (int)$recall_id . "' AND `product_id` > '0'")->rows, 'product_id')) : [];

		if (!$own) {
			return [];
		}

		$product_ids = implode(',', array_unique([...$this->products($recall_id), ...$own]));

		// An order that was real at some time: also one that was paid back later. One that failed or was refused never was. An
		// order that came with an import has no history.
		$config = $this->registry->get('config');

		$active = implode(',', array_map('intval', array_merge((array)$config->get('config_processing_status'), (array)$config->get('config_complete_status')))) ?: 'NULL';

		$where = "(`op`.`product_id` IN (" . $product_ids . ") OR `op`.`master_id` IN (" . implode(',', $own) . ")) AND `o`.`order_status_id` > '0' AND `o`.`email` != ''";
		$where .= " AND (`o`.`order_status_id` IN (" . $active . ") OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "order_history` `oh` WHERE `oh`.`order_id` = `o`.`order_id` AND `oh`.`order_status_id` IN (" . $active . ")) OR NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "order_history` `oh` WHERE `oh`.`order_id` = `o`.`order_id`))";

		foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $sign) {
			if ($recall[$field] && !str_starts_with($recall[$field], '0000')) {
				$where .= " AND DATE(`o`.`date_added`) " . $sign . " '" . $this->db->escape($recall[$field]) . "'";
			}
		}

		// The newest order of an address says its name, store and language
		$people = [];

		foreach ($this->db->query("SELECT DISTINCT `o`.`order_id`, `o`.`email`, `o`.`firstname`, `o`.`lastname`, `o`.`store_id`, `o`.`language_id` FROM `" . DB_PREFIX . "order_product` `op` INNER JOIN `" . DB_PREFIX . "order` `o` ON (`o`.`order_id` = `op`.`order_id`) WHERE " . $where . " ORDER BY `o`.`order_id` DESC")->rows as $order) {
			$email = fc_strtolower(trim($order['email']));

			$people[$email] ??= $order + ['orders' => []];
			$people[$email]['orders'][] = (int)$order['order_id'];
		}

		return $people;
	}

	/**
	 * Write down everybody who bought the products in the days of the recall. Somebody who is on the list already stays as they
	 * are, so it can run again when an order or a product is added.
	 *
	 * @param int $recall_id
	 *
	 * @return int how many are new
	 */
	public function collect(int $recall_id): int {
		$people = $this->people($recall_id);

		$this->prune($recall_id, $people);

		$before = $this->total($recall_id);

		foreach ($people as $email => $order) {
			$orders = '';

			foreach ($order['orders'] as $order_id) {
				if (strlen($orders) + strlen(', ' . $order_id) > 250) {
					$orders .= ', …';

					break;
				}

				$orders .= ($orders === '' ? '' : ', ') . $order_id;
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "recall_customer` SET `recall_id` = '" . (int)$recall_id . "', `email` = '" . $this->db->escape((string)$email) . "', `name` = '" . $this->db->escape(fc_substr(trim($order['firstname'] . ' ' . $order['lastname']), 0, 128)) . "', `orders` = '" . $this->db->escape($orders) . "', `store_id` = '" . (int)$order['store_id'] . "', `language_id` = '" . (int)$order['language_id'] . "', `date_added` = NOW() ON DUPLICATE KEY UPDATE `orders` = VALUES(`orders`)");
		}

		return $this->total($recall_id) - $before;
	}

	/**
	 * Take those off the list who were not told yet and have nothing to do with the recall any more, because a product or a day
	 * of it changed. Run after a recall was saved.
	 *
	 * @param int                                      $recall_id
	 * @param array<string, array<string, mixed>>|null $people    from people()
	 *
	 * @return void
	 */
	public function prune(int $recall_id, ?array $people = null): void {
		$waiting = $this->db->query("SELECT `recall_customer_id`, `email` FROM `" . DB_PREFIX . "recall_customer` WHERE `recall_id` = '" . (int)$recall_id . "' AND `date_mailed` IS NULL")->rows;

		if (!$waiting) {
			return;
		}

		$people ??= $this->people($recall_id);

		$gone = array_filter($waiting, static fn (array $row): bool => !isset($people[fc_strtolower(trim($row['email']))]));

		foreach (array_chunk(array_column($gone, 'recall_customer_id'), 500) as $ids) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "recall_customer` WHERE `recall_customer_id` IN (" . implode(',', array_map('intval', $ids)) . ") AND `date_mailed` IS NULL");
		}
	}

	/**
	 * @param int    $recall_id
	 * @param string $state     waiting, told or failed, empty for all
	 *
	 * @return int buyers on the list
	 */
	public function total(int $recall_id, string $state = ''): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "recall_customer` WHERE `recall_id` = '" . (int)$recall_id . "'" . self::state($state))->row['total'];
	}

	/**
	 * @param int    $recall_id
	 * @param string $state
	 * @param int    $start
	 * @param int    $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function customers(int $recall_id, string $state = '', int $start = 0, int $limit = 50): array {
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "recall_customer` WHERE `recall_id` = '" . (int)$recall_id . "'" . self::state($state) . " ORDER BY `recall_customer_id` LIMIT " . max(0, $start) . "," . max(1, $limit))->rows;

		foreach ($rows as &$row) {
			$row['state'] = $row['date_mailed'] ? 'told' : ($row['tries'] >= self::TRIES ? 'failed' : 'waiting');
		}

		return $rows;
	}

	/**
	 * Try those again that could not be told
	 *
	 * @param int $recall_id
	 *
	 * @return void
	 */
	public function retry(int $recall_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "recall_customer` SET `tries` = '0' WHERE `recall_id` = '" . (int)$recall_id . "' AND `date_mailed` IS NULL");
	}

	/**
	 * Tell the next buyers. When the program stops between an email and the note that it was sent, that buyer gets it a second
	 * time: twice is better than never.
	 *
	 * @param int $recall_id 0 for all that are open
	 * @param int $limit
	 *
	 * @return int emails sent
	 */
	public function send(int $recall_id = 0, int $limit = self::BATCH): int {
		$config = $this->registry->get('config');

		if (!$config->get('config_mail_engine')) {
			return 0;
		}

		// Somebody at the button and the scheduled task at the same time: nobody gets it twice
		$lock = $this->db->escape(DB_PREFIX . 'recall');

		if (!(int)$this->db->query("SELECT GET_LOCK('" . $lock . "', 5) AS `ok`")->row['ok']) {
			return 0;
		}

		$sent = 0;

		try {
			$rows = $this->db->query("SELECT `rc`.* FROM `" . DB_PREFIX . "recall_customer` `rc` INNER JOIN `" . DB_PREFIX . "recall` `r` ON (`r`.`recall_id` = `rc`.`recall_id` AND `r`.`status` = '1') WHERE " . ($recall_id ? "`rc`.`recall_id` = '" . (int)$recall_id . "'" : "`rc`.`recall_id` > '0'") . " AND `rc`.`date_mailed` IS NULL AND `rc`.`tries` < '" . self::TRIES . "' ORDER BY `rc`.`tries`, `rc`.`recall_customer_id` LIMIT " . max(1, $limit))->rows;

			foreach ($rows as $row) {
				$ok = false;

				// Counted first: an address that stops the server does not come back for ever
				$this->db->query("UPDATE `" . DB_PREFIX . "recall_customer` SET `tries` = `tries` + 1 WHERE `recall_customer_id` = '" . (int)$row['recall_customer_id'] . "'");

				try {
					$ok = $this->mail($row);
				} catch (\Throwable $e) {
					error_log('f-commerce: a recall email was not sent: ' . $e->getMessage());
				}

				if ($ok) {
					$sent++;

					$this->db->query("UPDATE `" . DB_PREFIX . "recall_customer` SET `date_mailed` = NOW() WHERE `recall_customer_id` = '" . (int)$row['recall_customer_id'] . "'");
				}
			}
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
		}

		return $sent;
	}

	/**
	 * Who calls the products back: the name of the company, or of the shop
	 *
	 * @param int $store_id
	 *
	 * @return string
	 */
	public function company(int $store_id): string {
		$legal = new Legal($this->registry);

		return trim((string)$legal->setting('legal_company_name', $store_id)) ?: (string)$legal->setting('config_name', $store_id);
	}

	/**
	 * @param int $store_id
	 *
	 * @return string address of a store, with / at the end
	 */
	private function address(int $store_id): string {
		$store = $store_id ? $this->db->query("SELECT `url` FROM `" . DB_PREFIX . "store` WHERE `store_id` = '" . (int)$store_id . "'")->row : [];

		return $store ? $store['url'] : (defined('HTTP_CATALOG') ? HTTP_CATALOG : HTTP_SERVER);
	}

	/**
	 * @param array<string, mixed> $row of the list of buyers
	 *
	 * @return bool
	 */
	private function mail(array $row): bool {
		$config = $this->registry->get('config');
		$legal = new Legal($this->registry);

		$recall = $this->get((int)$row['recall_id'], (int)$row['language_id']);

		if (!$recall || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
			return false;
		}

		$code = (string)($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "language` WHERE `language_id` = '" . (int)$row['language_id'] . "'")->row['code'] ?? 'en-gb');

		$texts = $legal->texts('information/recall', $code);
		$format = $legal->texts('default', $code)['date_format_short'] ?? 'd/m/Y';

		$notice = self::notice($recall, $texts, $this->company((int)$row['store_id']), $format);

		// A store that does not show recalls has no page for it. The buyer hears it all the same.
		$link = $this->registry->get('feature')->in('recall', (int)$row['store_id']) ? $this->address((int)$row['store_id']) . 'index.php?route=information/recall.info&amp;language=' . $code . '&amp;recall_id=' . (int)$recall['recall_id'] : '';

		$store = (string)$legal->setting('config_name', (int)$row['store_id']);
		$from = (string)$legal->setting('config_email', (int)$row['store_id']) ?: (string)$config->get('config_email');

		$mail = new Mail((string)$config->get('config_mail_engine'), [
			'parameter'     => $config->get('config_mail_parameter'),
			'smtp_hostname' => $config->get('config_mail_smtp_hostname'),
			'smtp_username' => html_entity_decode((string)$config->get('config_mail_smtp_username'), ENT_QUOTES, 'UTF-8'),
			'smtp_password' => html_entity_decode((string)$config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $config->get('config_mail_smtp_timeout')
		]);

		$mail->setTo($row['email']);
		$mail->setFrom($from);
		$mail->setSender(html_entity_decode($store, ENT_QUOTES, 'UTF-8'));
		$mail->setSubject(html_entity_decode($notice['label'] . ': ' . $notice['name'], ENT_QUOTES, 'UTF-8'));
		$mail->setHtml($this->html($notice, $texts, $row, $link));

		return $mail->send();
	}

	/**
	 * The notice as an email. It has the same form in every shop, because the law gives it.
	 *
	 * @param array<string, mixed>  $notice
	 * @param array<string, string> $texts
	 * @param array<string, mixed>  $row
	 * @param string                $link
	 *
	 * @return string
	 */
	private function html(array $notice, array $texts, array $row, string $link): string {
		$heading = static fn (string $text): string => '<h2 style="margin: 0 0 8px; color: #C8102E; font-size: 17px; text-align: center; text-transform: uppercase;">' . $text . '</h2>';
		$part = static fn (string $html): string => '<tr><td style="border: 1px solid #000000; padding: 16px;">' . $html . '</td></tr>';

		$product = '<strong>' . $texts['text_product'] . '</strong> ' . $notice['name'];

		foreach (['batch', 'sold'] as $key) {
			if ($notice[$key] !== '') {
				$product .= '<br>' . ($key == 'batch' ? '<strong>' . $texts['text_batch'] . '</strong> ' : '') . $notice[$key];
			}
		}

		$product .= '<br><strong>' . $texts['text_orders'] . '</strong> ' . $row['orders'];

		$remedies = $notice['remedies'] ? '<ul>' . implode('', array_map(static fn (string $remedy): string => '<li>' . $remedy . '</li>', $notice['remedies'])) . '</ul>' : '';

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $notice['label'] . '</title></head><body style="margin: 0; padding: 16px; background: #FFFFFF; color: #000000; font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 1.5;">'
			. '<div style="max-width: 680px; margin: 0 auto; border: 8px solid #C8102E; padding: 16px;">'
			. '<p style="margin: 0; text-align: right;">' . $notice['date'] . '</p>'
			. '<h1 style="margin: 0 0 16px; color: #C8102E; font-size: 26px; text-align: center;">' . $notice['label'] . '</h1>'
			. '<p>' . sprintf($texts['text_mail_intro'], $row['name']) . '</p>'
			. '<table role="presentation" cellpadding="0" cellspacing="0" style="width: 100%; border-collapse: collapse;">'
			. $part($heading($notice['title']) . '<p style="margin: 0;">' . $product . '</p>')
			. $part($heading($texts['text_hazard']) . '<p style="margin: 0;">' . $notice['hazard'] . '</p>')
			. $part($heading($texts['text_action']) . '<p style="margin: 0;">' . $notice['action'] . '</p>')
			. ($remedies || $notice['remedy'] !== '' ? $part($heading($texts['text_remedies']) . $remedies . ($notice['remedy'] !== '' ? '<p style="margin: 0;">' . $notice['remedy'] . '</p>' : '')) : '')
			. ($notice['contact'] ? $part($heading($texts['text_contact']) . '<p style="margin: 0; text-align: center;">' . implode('<br>', $notice['contact']) . '</p>') : '')
			. '</table>'
			. ($link !== '' ? '<p style="text-align: center;"><a href="' . $link . '">' . $texts['text_mail_link'] . '</a></p>' : '')
			. '<p style="margin: 0; color: #C8102E; font-weight: bold;">' . $texts['text_spread_' . $notice['type']] . '</p>'
			. '</div></body></html>';
	}

	/**
	 * @param string $state
	 *
	 * @return string SQL
	 */
	private static function state(string $state): string {
		return match ($state) {
			'told'    => " AND `date_mailed` IS NOT NULL",
			'failed'  => " AND `date_mailed` IS NULL AND `tries` >= '" . self::TRIES . "'",
			'waiting' => " AND `date_mailed` IS NULL AND `tries` < '" . self::TRIES . "'",
			default   => ''
		};
	}
}
