<?php
namespace Fcommerce\System\Library;
/**
 * Class Legal
 *
 * What the law of the EU wants in writing: who the shop is, and the texts of an order as they were on the day it was placed.
 * System > EU law has the settings.
 *
 * The shop and the admin both use it: new \Fcommerce\System\Library\Legal($this->registry)
 */
class Legal {
	/**
	 * Settings of System > EU law, with the value a new shop starts with. Texts are by language: what is empty has a text of
	 * the shop itself.
	 */
	public const DEFAULTS = [
		'legal_company_name'     => '',
		'legal_company_form'     => '',
		'legal_company_address'  => '',
		'legal_company_register' => '',
		'legal_company_vat'      => '',
		'legal_company_text'     => [],
		'legal_withdrawal_form'  => [],
		'legal_download_text'    => [],
		'legal_delivery_text'    => [],
		'legal_review_text'      => [],
		'legal_cookie_kinds'     => [],
		'legal_cookie_months'    => 24,
		'legal_accessibility_id' => 0
	];
	/**
	 * Where late() puts something
	 */
	public const MARK = '<!--fc:late-->';
	/**
	 * Texts that are kept with an order, in the order they are shown
	 */
	public const ORDER = ['terms', 'returns', 'withdrawal', 'download'];
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	private \Fcommerce\System\Engine\Registry $registry;
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var array<int, array<string, mixed>> settings by store
	 */
	private array $settings = [];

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
	 * A setting of a store: an email about an order comes from the store of the order, whoever sends it
	 *
	 * @param string $key
	 * @param int    $store_id
	 *
	 * @return mixed
	 */
	public function setting(string $key, int $store_id): mixed {
		if (!isset($this->settings[$store_id])) {
			$this->settings[$store_id] = self::DEFAULTS;

			foreach ($this->db->query("SELECT `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` IN (0, '" . (int)$store_id . "') AND (`code` = 'legal' OR `key` IN ('config_name', 'config_owner', 'config_address', 'config_email', 'config_telephone')) ORDER BY `store_id`")->rows as $row) {
				$this->settings[$store_id][$row['key']] = $row['serialized'] ? json_decode($row['value'], true) : $row['value'];
			}
		}

		return $this->settings[$store_id][$key] ?? '';
	}

	/**
	 * A text of System > EU law in one language
	 *
	 * @param string $key
	 * @param int    $store_id
	 * @param int    $language_id
	 *
	 * @return string empty when the shop uses its own
	 */
	public function text(string $key, int $store_id, int $language_id): string {
		$texts = $this->setting($key, $store_id);

		return is_array($texts) ? trim((string)($texts[$language_id] ?? '')) : '';
	}

	/**
	 * Who the shop is: a line for each detail
	 *
	 * @param int                   $store_id
	 * @param int                   $language_id
	 * @param array<string, string> $texts       of the file common/company
	 *
	 * @return array<string, string> safe HTML by kind: name, address, register, vat, email, telephone and text. Empty when the
	 *                               name is not filled in.
	 */
	public function company(int $store_id, int $language_id, array $texts): array {
		$name = trim((string)$this->setting('legal_company_name', $store_id));

		if ($name === '') {
			return [];
		}

		$form = trim((string)$this->setting('legal_company_form', $store_id));
		$address = trim((string)$this->setting('legal_company_address', $store_id)) ?: trim((string)$this->setting('config_address', $store_id));
		$email = trim((string)$this->setting('config_email', $store_id));

		$lines = ['name' => $form === '' ? $name : $name . ', ' . $form];

		if ($address !== '') {
			$lines['address'] = (string)preg_replace('/\s*(?:\r\n|\r|\n)\s*/', ', ', $address);
		}

		foreach (['register', 'vat'] as $type) {
			$value = trim((string)$this->setting('legal_company_' . $type, $store_id));

			if ($value !== '') {
				$lines[$type] = $texts['text_company_' . $type] . ' ' . $value;
			}
		}

		if ($email !== '') {
			$lines['email'] = '<a href="mailto:' . $email . '">' . $email . '</a>';
		}

		$telephone = trim((string)$this->setting('config_telephone', $store_id));

		if ($telephone !== '') {
			$lines['telephone'] = '<a href="tel:' . preg_replace('/[^0-9+]/', '', $telephone) . '">' . $telephone . '</a>';
		}

		$text = $this->text('legal_company_text', $store_id, $language_id);

		if ($text !== '') {
			$lines['text'] = nl2br($text, false);
		}

		return $lines;
	}

	/**
	 * Something new in a page of a theme that does not know it yet: it goes where the page printed the mark
	 *
	 * @param string $output    the page, with MARK in it
	 * @param string $attribute that the block has, such as data-fc-delivery
	 * @param string $block     HTML, empty when there is nothing to add
	 *
	 * @return string
	 */
	public static function late(string $output, string $attribute, string $block): string {
		return str_replace(self::MARK, $block !== '' && !str_contains($output, $attribute) ? $block : '', $output);
	}

	/**
	 * The withdrawal form of the EU (directive 2011/83, annex I B), with the name and address of the shop
	 *
	 * @param int                   $store_id
	 * @param int                   $language_id
	 * @param array<string, string> $texts       of the file account/withdrawal_form
	 *
	 * @return string HTML
	 */
	public function withdrawalForm(int $store_id, int $language_id, array $texts): string {
		$own = $this->text('legal_withdrawal_form', $store_id, $language_id);

		if ($own !== '') {
			return '<p>' . nl2br($own, false) . '</p>';
		}

		$name = trim((string)$this->setting('legal_company_name', $store_id)) ?: (trim((string)$this->setting('config_owner', $store_id)) ?: (string)$this->setting('config_name', $store_id));
		$address = trim((string)$this->setting('legal_company_address', $store_id)) ?: trim((string)$this->setting('config_address', $store_id));

		$shop = implode(', ', array_filter([$name, (string)preg_replace('/\s*(?:\r\n|\r|\n)\s*/', ', ', $address), trim((string)$this->setting('config_email', $store_id))]));

		$html = '<p>' . $texts['text_form_help'] . '</p><ul>';

		foreach (['to', 'goods', 'date', 'name', 'address', 'signature', 'today'] as $line) {
			$html .= '<li>' . ($line == 'to' ? sprintf($texts['text_form_to'], $shop) : $texts['text_form_' . $line]) . '</li>';
		}

		return $html . '</ul><p>' . $texts['text_form_note'] . '</p>';
	}

	/**
	 * Keep a text. One that is there already is not kept twice.
	 *
	 * @param string $title
	 * @param string $text  HTML
	 *
	 * @return int
	 */
	public function keep(string $title, string $text): int {
		$title = fc_substr($title, 0, 255);
		$hash = hash('sha256', $title . "\n" . $text);

		$row = $this->db->query("SELECT `legal_text_id` FROM `" . DB_PREFIX . "legal_text` WHERE `hash` = '" . $hash . "'")->row;

		if ($row) {
			return (int)$row['legal_text_id'];
		}

		// Two orders at the same moment
		$this->db->query("INSERT INTO `" . DB_PREFIX . "legal_text` SET `hash` = '" . $hash . "', `title` = '" . $this->db->escape($title) . "', `text` = '" . $this->db->escape($text) . "', `date_added` = NOW() ON DUPLICATE KEY UPDATE `legal_text_id` = `legal_text_id`");

		return (int)$this->db->query("SELECT `legal_text_id` FROM `" . DB_PREFIX . "legal_text` WHERE `hash` = '" . $hash . "'")->row['legal_text_id'];
	}

	/**
	 * The texts of an order
	 *
	 * @param int $order_id
	 *
	 * @return array<string, array<string, string>> title, text and date_added by kind
	 */
	public function getOrder(int $order_id): array {
		$texts = [];

		foreach ($this->db->query("SELECT `ol`.`code`, `ol`.`date_added`, `lt`.`title`, `lt`.`text` FROM `" . DB_PREFIX . "order_legal` `ol` INNER JOIN `" . DB_PREFIX . "legal_text` `lt` ON (`lt`.`legal_text_id` = `ol`.`legal_text_id`) WHERE `ol`.`order_id` = '" . (int)$order_id . "'")->rows as $row) {
			$texts[$row['code']] = ['title' => $row['title'], 'text' => $row['text'], 'date_added' => $row['date_added']];
		}

		return array_replace(array_intersect_key(array_flip(self::ORDER), $texts), $texts);
	}

	/**
	 * Keep the texts of an order that is not placed yet. Afterwards they stay as they are.
	 *
	 * @param int                                  $order_id
	 * @param array<string, array<string, string>> $texts    title and text by kind
	 *
	 * @return void
	 */
	public function setOrder(int $order_id, array $texts): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_legal` WHERE `order_id` = '" . (int)$order_id . "'");

		foreach ($texts as $code => $text) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "order_legal` SET `order_id` = '" . (int)$order_id . "', `code` = '" . $this->db->escape($code) . "', `legal_text_id` = '" . $this->keep($text['title'], $text['text']) . "', `date_added` = NOW()");
		}
	}

	/**
	 * Forget the texts of an order that is deleted, and those that nobody else has
	 *
	 * @param int $order_id
	 *
	 * @return void
	 */
	public function deleteOrder(int $order_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_legal` WHERE `order_id` = '" . (int)$order_id . "'");

		$this->clean();
	}

	/**
	 * Delete the texts that no order and no cookie answer has any more
	 *
	 * @return void
	 */
	public function clean(): void {
		$this->db->query("DELETE `lt` FROM `" . DB_PREFIX . "legal_text` `lt` LEFT JOIN `" . DB_PREFIX . "order_legal` `ol` ON (`ol`.`legal_text_id` = `lt`.`legal_text_id`) LEFT JOIN `" . DB_PREFIX . "cookie_consent` `cc` ON (`cc`.`legal_text_id` = `lt`.`legal_text_id`) WHERE `ol`.`order_id` IS NULL AND `cc`.`cookie_consent_id` IS NULL AND `lt`.`date_added` < DATE_SUB(NOW(), INTERVAL 1 DAY)");
	}

	/**
	 * Texts of the shop in any language, from the shop and from the admin. What a language pack does not have yet is in English.
	 *
	 * @param string $route such as mail/recall
	 * @param string $code  such as de-de
	 *
	 * @return array<string, string>
	 */
	public function texts(string $route, string $code): array {
		$directory = defined('DIR_CATALOG') ? DIR_CATALOG : DIR_APPLICATION;
		$files = [$directory . 'language/en-gb/' . $route . '.php'];

		$language = $this->db->query("SELECT `code`, `extension` FROM `" . DB_PREFIX . "language` WHERE `code` = '" . $this->db->escape($code) . "'")->row;

		if ($language && preg_match('/^[a-z0-9_-]+$/iD', $language['code'])) {
			$files[] = $directory . 'language/' . $language['code'] . '/' . $route . '.php';

			if (preg_match('/^[a-z0-9_]+$/iD', (string)$language['extension'])) {
				$files[] = DIR_EXTENSION . $language['extension'] . '/catalog/language/' . $language['code'] . '/' . $route . '.php';
			}
		}

		$texts = [];

		foreach ($files as $file) {
			if (is_file($file)) {
				$texts = (static function (string $file): array {
					$_ = [];

					require($file);

					return $_;
				})($file) + $texts;
			}
		}

		return $texts;
	}
}
