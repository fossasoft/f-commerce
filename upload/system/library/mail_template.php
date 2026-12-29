<?php
namespace Fcommerce\System\Library;
/**
 * Class MailTemplate
 *
 * The texts of Design > Emails. Every email that the shop sends goes through write(): when the merchant has a text of their own for it
 * in this language it is used, and otherwise the template of the theme, as always.
 *
 *   (new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/order_history', $data, $subject, [
 *       'language_id' => $language_id, 'store_id' => $store_id, 'variant' => $order_status_id
 *   ]);
 *
 * The text of the merchant knows only {name}, {if name}, {if not name}, {else} and {/if}. It never runs as Twig. Values are HTML, as
 * they are in the templates. The list of the emails is in system/config/mail.php.
 */
class MailTemplate {
	/**
	 * What is around the emails that were changed
	 */
	public const FRAME = 'catalog/mail/frame';
	/**
	 * What every email knows
	 */
	public const COMMON = ['store', 'store_url', 'store_email', 'store_telephone', 'store_address', 'shop_logo', 'date', 'year'];
	/**
	 * Plain text in every email
	 */
	private const ESCAPE = ['store', 'store_url', 'store_email', 'store_telephone'];

	private \Fcommerce\System\Engine\Registry $registry;
	private object $db;
	private object $config;
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $mails = [];
	/**
	 * @var array<string, array<string, string>>
	 */
	private array $texts = [];
	/**
	 * The store whose theme draws the emails
	 */
	private int $store_id = 0;
	/**
	 * @var array<string, string>
	 */
	private array $sources = [];

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');

		$this->mails = require(DIR_SYSTEM . 'config/mail.php');

		foreach ($this->db->query("SELECT DISTINCT `extension` FROM `" . DB_PREFIX . "extension`")->rows as $row) {
			$file = DIR_EXTENSION . $row['extension'] . '/system/config/mail.php';

			if (preg_match('/^[a-z0-9_]+$/D', $row['extension']) && is_file($file)) {
				foreach ((array)require($file) as $code => $mail) {
					// Only its own templates
					if (is_array($mail) && preg_match('#^(catalog|admin)/extension/' . $row['extension'] . '/[a-z0-9_/]+$#D', (string)$code)) {
						$this->mails[$code] = ['package' => $row['extension']] + $mail;
					}
				}
			}
		}
	}

	/**
	 * The emails that can be changed
	 *
	 * @return array<string, array<string, mixed>> by code
	 */
	public function all(): array {
		return array_filter($this->mails, static fn (array $mail): bool => !isset($mail['same']));
	}

	/**
	 * @param string $code
	 *
	 * @return array<string, mixed> empty when there is no such email
	 */
	public function info(string $code): array {
		return isset($this->mails[$code]) && !isset($this->mails[$code]['same']) ? $this->mails[$code] : [];
	}

	/**
	 * Give an email its subject and its text
	 *
	 * @param \Fcommerce\System\Library\Mail $mail
	 * @param string                         $view    the template, such as mail/order_add
	 * @param array<string, mixed>           $data    for the template
	 * @param string                         $subject when the merchant has none
	 * @param array<string, mixed>           $option  language_id, store_id and variant
	 *
	 * @return void
	 */
	public function write(\Fcommerce\System\Library\Mail $mail, string $view, array $data, string $subject, array $option = []): void {
		$own = $this->get($view, $data, $option);

		$mail->setSubject($own ? $own['subject'] : $subject);
		$mail->setHtml($own ? $own['html'] : $this->registry->get('load')->view($view, $data));
	}

	/**
	 * The text of the merchant for an email, ready to send
	 *
	 * @param string               $view
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $option language_id, store_id and variant
	 *
	 * @return array{subject: string, html: string}|array{} empty when the standard one is right
	 */
	public function get(string $view, array $data, array $option = []): array {
		try {
			$code = ($this->config->get('application') == 'Admin' ? 'admin/' : 'catalog/') . $view;
			$code = $this->mails[$code]['same'] ?? $code;

			if (!isset($this->mails[$code])) {
				return [];
			}

			$languages = [(int)($option['language_id'] ?? 0) ?: (int)$this->config->get('config_language_id')];

			// The shop reads its own emails in the language of the admin, whatever the customer speaks
			if (($this->mails[$code]['to'] ?? '') == 'shop' && empty($option['language_id'])) {
				array_unshift($languages, (int)($this->db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language` WHERE `code` = '" . $this->db->escape((string)$this->config->get('config_language_admin')) . "'")->row['language_id'] ?? 0));
			}

			$saved = [];

			foreach (array_unique(array_filter($languages)) as $language_id) {
				$saved = $this->saved($code, (string)($option['variant'] ?? ''), $language_id) ?: $this->saved($code, '', $language_id);

				if ($saved) {
					break;
				}
			}

			if (!$saved || trim((string)$saved['message']) === '') {
				return [];
			}

			return $this->render($code, $saved['subject'], $saved['message'], $data, ['language_id' => $language_id, 'frame' => (bool)$saved['frame']] + $option);
		} catch (\Throwable $e) {
			// An email that is less beautiful is better than no email
			$this->registry->get('log')->write('The text of Design > Emails for ' . $view . ' could not be used, so the standard one was sent: ' . $e->getMessage());

			return [];
		}
	}

	/**
	 * What the merchant saved for one email, one variant and one language
	 *
	 * @param string $code
	 * @param string $variant
	 * @param int    $language_id
	 *
	 * @return array<string, mixed>
	 */
	public function saved(string $code, string $variant, int $language_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "mail_template` WHERE `code` = '" . $this->db->escape($code) . "' AND `variant` = '" . $this->db->escape($variant) . "' AND `language_id` = '" . (int)$language_id . "'")->row;
	}

	/**
	 * Fill in a subject and a message
	 *
	 * @param string               $code
	 * @param string               $subject
	 * @param string               $message
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $option  language_id, store_id, and frame: with what is around it
	 *
	 * @return array{subject: string, html: string}
	 */
	public function render(string $code, string $subject, string $message, array $data, array $option = []): array {
		$mail = $this->mails[$code] ?? [];
		$language = $this->language((int)($option['language_id'] ?? 0));
		$this->store_id = (int)($option['store_id'] ?? $this->config->get('config_store_id'));

		foreach ($mail['alias'] ?? [] as $name => $key) {
			$data[$name] ??= $data[$key] ?? '';
		}

		$data = $this->common($data, $this->store_id, $language) + $data;
		$framed = !empty($option['frame']) && $code != self::FRAME;

		// The logo is in the frame
		$logo = $data['shop_logo'];

		if ($framed) {
			$data['shop_logo'] = '';
		}

		$escape = array_merge(self::ESCAPE, $mail['escape'] ?? []);
		$used = $this->names($message);
		$blocks = [];

		foreach (array_intersect_key($this->blocks($code), array_flip($used)) as $name => $from) {
			$blocks[$name] = $this->block($from, $name, $data, $language, $from != $code);
		}

		$html = $this->fill($message, $blocks + $data, $escape);

		if ($framed) {
			// What the law asks for with an order belongs to the email, not under its frame
			if (str_contains((string)($data['legal'] ?? ''), 'data-fc-legal')) {
				$html .= "\n" . $data['legal'];
			}

			$frame = $this->saved(self::FRAME, '', (int)$language['language_id'])['message'] ?? $this->starter(self::FRAME, '', (int)$language['language_id'])['message'];

			$html = $this->fill($frame, ['content' => $html, 'shop_logo' => $logo] + $data, self::ESCAPE);
		}

		$subject = $this->subject($subject, $data);
		$html = $this->links($html, (string)$data['store_url']);

		// The frame has the space around the email
		$style = 'margin: 0; padding: ' . ($framed || $code == self::FRAME ? '0' : '16px') . '; font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 1.5; color: #18181b;';

		return [
			'subject' => $subject,
			'html'    => '<!DOCTYPE html>' . "\n" . '<html lang="' . htmlspecialchars($language['code'], ENT_QUOTES, 'UTF-8') . '">' . "\n" . '<head>' . "\n" . '<meta charset="utf-8">' . "\n" . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n" . '<title>' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</title>' . "\n" . '</head>' . "\n" . '<body style="' . $style . '">' . "\n" . $html . "\n" . '</body>' . "\n" . '</html>'
		];
	}

	/**
	 * The standard text, as the merchant starts from it
	 *
	 * @param string $code
	 * @param string $variant
	 * @param int    $language_id
	 *
	 * @return array{subject: string, message: string}
	 */
	public function starter(string $code, string $variant, int $language_id): array {
		$mail = $this->mails[$code];
		$language = $this->language($language_id);
		$texts = $this->texts($code, $language);

		// Subject
		$subject = '';

		if (isset($mail['subject'])) {
			[$key, $values, $around] = ($mail['subjects'][$variant] ?? $mail['subject']) + [2 => '%s'];

			$subject = str_replace('%s', $this->words((string)($texts[$key] ?? ''), $values), $around);
		}

		// Message: the part of the template that is for the merchant
		$source = $this->source($code);

		if (preg_match_all('/\{# edit #\}(.*?)\{# \/edit #\}/s', $source, $match)) {
			$source = implode("\n", $match[1]);
		} elseif (preg_match('/<body[^>]*>(.*)<\/body>/is', $source, $match)) {
			$source = $match[1];
		}

		$alias = array_flip($mail['alias'] ?? []);

		$source = (string)preg_replace('/\{# block: ([a-z_]+) #\}.*?\{# \/block #\}/s', '{$1}', $source);
		$source = (string)preg_replace('/\{#.*?#\}/s', '', $source);
		$source = (string)preg_replace(['/\{% if not (\w+) %\}/', '/\{% if (\w+) %\}/', '/\{% else %\}/', '/\{% endif %\}/'], ['{if not $1}', '{if $1}', '{else}', '{/if}'], $source);

		$source = (string)preg_replace_callback('/\{\{ (\w+)(?:\|format\(([\w, ]+)\))?(?:\|e)? \}\}/', function (array $match) use ($mail, $texts, $alias): string {
			$name = $match[1];

			if (isset($alias[$name])) {
				return '{' . $alias[$name] . '}';
			}

			if (!isset($texts[$name]) || in_array($name, $mail['values'] ?? [], true)) {
				return '{' . ($name == 'store_name' ? 'store' : $name) . '}';
			}

			return $this->words($texts[$name], isset($match[2]) ? array_map('trim', explode(',', $match[2])) : ($mail['texts'][$name] ?? null));
		}, $source);

		// Without the spaces of the template
		$source = trim((string)preg_replace(['/^[ \t]+/m', '/\n{2,}/'], ['', "\n"], str_replace("\r", '', $source)));

		return ['subject' => $subject, 'message' => $source];
	}

	/**
	 * What the text of an email can use
	 *
	 * @param string $code
	 *
	 * @return array<int, string>
	 */
	public function values(string $code): array {
		$mail = $this->mails[$code];
		$starter = $this->starter($code, '', (int)$this->config->get('config_language_id'));

		$names = array_merge($this->names($starter['subject'] . $starter['message']), $mail['values'] ?? [], $mail['required'] ?? [], array_keys($this->blocks($code)), self::COMMON);

		if ($code == self::FRAME) {
			$names = array_merge(['content'], self::COMMON);
		}

		return array_values(array_unique($names));
	}

	/**
	 * What is wrong with a text before it is saved
	 *
	 * @param string $code
	 * @param string $subject
	 * @param string $message
	 *
	 * @return array<int, array{0: string, 1: string}> key of the text that says it, and what it is about
	 */
	public function problems(string $code, string $subject, string $message): array {
		$problems = [];

		$unknown = array_diff($this->names($subject . ' ' . $message), $this->values($code));

		if ($unknown) {
			$problems[] = ['unknown', '{' . implode('}, {', $unknown) . '}'];
		}

		$missing = array_diff($this->mails[$code]['required'] ?? [], $this->names($message));

		if ($missing) {
			$problems[] = ['missing', '{' . implode('}, {', $missing) . '}'];
		}

		foreach ([$subject, $message] as $text) {
			if (preg_match('/\{(?:if\b[^{}]*|else|\/if)\}/', $this->conditions($this->controls($text), []))) {
				$problems[] = ['condition', ''];

				break;
			}
		}

		return $problems;
	}

	/**
	 * Values to look at an email with
	 *
	 * @param string $code
	 * @param string $variant
	 * @param int    $language_id
	 *
	 * @return array<string, mixed>
	 */
	public function sample(string $code, string $variant, int $language_id): array {
		$language = $this->language($language_id);
		$texts = $this->texts($code, $language);
		$url = $this->shop(0)['store_url'];
		$date = date($this->texts('', $language)['date_format_short'] ?? 'd/m/Y');
		$currency = (string)$this->config->get('config_currency');
		$money = fn (float $amount): string => $this->registry->has('currency') ? $this->registry->get('currency')->format($amount, $currency) : number_format($amount, 2);
		$product = $this->db->query("SELECT `pd`.`name`, `p`.`model` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id`) WHERE `pd`.`language_id` = '" . (int)$language['language_id'] . "' AND `p`.`status` = '1' ORDER BY `p`.`product_id` LIMIT 1")->row + ['name' => 'Product', 'model' => 'ABC-1'];

		$address = 'Maria Jones<br/>Main Street 1<br/>10431 Athens';

		$data = [
			'firstname' => 'Maria', 'lastname' => 'Jones', 'customer' => 'Maria', 'name' => 'Maria Jones', 'username' => 'maria', 'email' => 'maria@example.com', 'telephone' => '2100000000', 'ip' => '203.0.113.7', 'customer_id' => 1,
			'company' => 'Example Ltd', 'website' => 'https://www.example.com', 'customer_group' => 'Default',
			'order_id' => 1042, 'order_number' => '1042', 'return_id' => 15, 'withdrawal_id' => 7, 'date_added' => $date, 'date_mailed' => $date,
			'payment_method' => 'Cash On Delivery', 'shipping_method' => 'Courier', 'order_total' => $money(49.9), 'payment_address' => $address, 'shipping_address' => $address,
			'comment' => 'ABC 123', 'instruction' => 'ABC 123', 'products' => [['name' => $product['name'], 'model' => $product['model'], 'quantity' => 2, 'price' => $money(22.45), 'total' => $money(44.9), 'option' => [], 'subscription' => '', 'text' => '']],
			'totals' => [['title' => $texts['text_total'] ?? 'Total', 'text' => $money(49.9), 'value' => $money(49.9)]], 'business' => [], 'text_business' => '',
			'product' => $product['name'], 'model' => $product['model'], 'quantity' => 1, 'return_action' => '', 'reviewer' => 'Maria', 'rating' => 5, 'text' => 'ABC', 'enquiry' => 'ABC',
			'link' => $url . 'index.php?route=account/order.info&amp;order_id=1042', 'download' => '', 'withdrawal' => $url . 'index.php?route=account/withdrawal', 'withdrawal_days' => (int)$this->config->get('config_withdrawal_days') ?: 14,
			'login' => $url . 'index.php?route=account/login', 'contact' => $url . 'index.php?route=information/contact', 'confirm' => $url . 'index.php?route=information/gdpr', 'reset' => $url . 'index.php?route=account/forgotten', 'code' => '123456', 'approval' => 0,
			'amount' => $money(10), 'total' => $money(25), 'points' => 100, 'description' => 'ABC', 'days' => (int)$this->config->get('config_gdpr_limit') ?: 180,
			'request' => $texts['text_export'] ?? '', 'button' => $texts['button_export'] ?? '', 'addresses' => [], 'ips' => [], 'said' => 'ABC', 'reasons' => ['ABC'], 'store_owner' => (string)$this->config->get('config_owner')
		];

		if ($code == 'admin/mail/reward') {
			$data['total'] = 250;
		}

		if ($code == 'admin/mail/import') {
			$data['name'] = 'ABC';
		}

		if ($code == self::FRAME) {
			$data['content'] = '<h1 style="margin: 0 0 12px; font-size: 20px;">Lorem ipsum</h1><p style="margin: 0;">Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.</p>';
		}

		// The name of the status in the language of the email
		$variants = $this->variants($this->mails[$code]['variant'] ?? '', $language_id);

		foreach (['order_status', 'return_status', 'withdrawal_status'] as $type) {
			$names = ($this->mails[$code]['variant'] ?? '') == $type ? $variants : $this->variants($type, $language_id);

			$data[$type] = $names[$variant] ?? reset($names) ?: '';
		}

		return $data;
	}

	/**
	 * What an email can have texts of its own for
	 *
	 * @param string $type
	 * @param int    $language_id
	 *
	 * @return array<int|string, string> name by variant
	 */
	public function variants(string $type, int $language_id): array {
		$language = $this->language($language_id);

		switch ($type) {
			case 'order_status':
			case 'return_status':
				return array_column($this->db->query("SELECT `" . $type . "_id` AS `id`, `name` FROM `" . DB_PREFIX . $type . "` WHERE `language_id` = '" . (int)$language['language_id'] . "' ORDER BY `" . $type . "_id`")->rows, 'name', 'id');
			case 'withdrawal_status':
				$texts = $this->texts('admin/mail/withdrawal', $language);
				$variants = [];

				foreach (['new', 'accepted', 'done', 'refused'] as $status) {
					$variants[$status] = $texts['text_status_' . $status] ?? $status;
				}

				return $variants;
			case 'import':
				return ['done' => 'done', 'problem' => 'problem'];
		}

		return [];
	}

	/**
	 * What every email knows
	 *
	 * @param array<string, mixed> $data
	 * @param int                  $store_id
	 * @param array<string, mixed> $language
	 *
	 * @return array<string, string>
	 */
	private function common(array $data, int $store_id, array $language): array {
		$shop = $this->shop($store_id);
		$common = [];

		foreach (['store' => $data['store'] ?? $data['store_name'] ?? '', 'store_url' => strip_tags((string)($data['store_url'] ?? ''))] as $key => $value) {
			$common[$key] = (string)$value !== '' ? (string)$value : $shop[$key];
		}

		$name = htmlspecialchars($common['store'], ENT_QUOTES, 'UTF-8');

		$common['shop_logo'] = '<a href="' . htmlspecialchars($common['store_url'], ENT_QUOTES, 'UTF-8') . '" style="font-size: 20px; font-weight: bold; color: #18181b; text-decoration: none;">' . ($shop['logo'] !== '' ? '<img src="' . htmlspecialchars($shop['logo'], ENT_QUOTES, 'UTF-8') . '" alt="' . $name . '" style="max-width: 220px; max-height: 80px; border: 0;"/>' : $name) . '</a>';
		$common['store_email'] = $shop['store_email'];
		$common['store_telephone'] = $shop['store_telephone'];
		$common['store_address'] = nl2br(htmlspecialchars($shop['store_address'], ENT_QUOTES, 'UTF-8'));
		$common['date'] = date($this->texts('', $language)['date_format_short'] ?? 'd/m/Y');
		$common['year'] = date('Y');

		return $common;
	}

	/**
	 * The details of a store, as plain text
	 *
	 * @param int $store_id
	 *
	 * @return array<string, string>
	 */
	private function shop(int $store_id): array {
		$keys = ['config_name', 'config_email', 'config_telephone', 'config_address', 'config_logo', 'config_url'];
		$values = [];

		foreach ($this->db->query("SELECT `key`, `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` IN ('0', '" . (int)$store_id . "') AND `key` IN ('" . implode("', '", $keys) . "') ORDER BY `store_id`")->rows as $row) {
			if ((string)$row['value'] !== '') {
				$values[$row['key']] = html_entity_decode($row['value'], ENT_QUOTES, 'UTF-8');
			}
		}

		$url = defined('HTTP_CATALOG') ? HTTP_CATALOG : (defined('HTTP_SERVER') ? HTTP_SERVER : (string)$this->config->get('config_url'));

		if ($store_id) {
			$url = (string)($this->db->query("SELECT `url` FROM `" . DB_PREFIX . "store` WHERE `store_id` = '" . (int)$store_id . "'")->row['url'] ?? '') ?: $url;
		}

		$logo = $values['config_logo'] ?? '';

		return [
			'store'           => $values['config_name'] ?? '',
			'store_url'       => $url,
			'store_email'     => $values['config_email'] ?? '',
			'store_telephone' => $values['config_telephone'] ?? '',
			'store_address'   => $values['config_address'] ?? '',
			'logo'            => $logo !== '' && is_file(DIR_IMAGE . $logo) ? $url . 'image/' . implode('/', array_map('rawurlencode', explode('/', $logo))) : ''
		];
	}

	/**
	 * Names between brackets
	 *
	 * @param string $text
	 *
	 * @return array<int, string>
	 */
	private function names(string $text): array {
		preg_match_all('/\{(?:if (?:not )?)?([a-z][a-z0-9_]*)\}/', $text, $match);

		return array_values(array_diff(array_unique($match[1]), ['else', 'if']));
	}

	/**
	 * An editor puts {if ...}, {else} and {/if} in a paragraph of its own. That paragraph is not part of the email.
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private function controls(string $text): string {
		$text = (string)preg_replace_callback('/\{(if|else|\/if)((?:[^{}<>]|&nbsp;)*)\}/', static fn (array $match): string => '{' . $match[1] . rtrim(' ' . trim((string)preg_replace('/(?:\s|&nbsp;|\x{a0})+/u', ' ', $match[2]))) . '}', $text);

		return (string)preg_replace('/<(p|div)[^>]*>\s*(\{(?:if [^{}]*|else|\/if)\})\s*(?:<br\s*\/?>\s*)?<\/\1>/i', '$2', $text);
	}

	/**
	 * @param string               $text
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function conditions(string $text, array $data): string {
		do {
			// The innermost first
			$text = (string)preg_replace_callback('/\{if (not )?([a-z][a-z0-9_]*)\}((?:(?!\{if ).)*?)\{\/if\}/s', static function (array $match) use ($data): string {
				$parts = explode('{else}', $match[3], 2);

				return !empty($data[$match[2]]) !== ($match[1] !== '') ? $parts[0] : $parts[1] ?? '';
			}, $text, -1, $count);
		} while ($count);

		return $text;
	}

	/**
	 * Put the values in a message
	 *
	 * @param string               $message
	 * @param array<string, mixed> $data
	 * @param array<int, string>   $escape
	 *
	 * @return string
	 */
	private function fill(string $message, array $data, array $escape): string {
		$message = $this->conditions($this->controls($message), $data);

		// All in one go, so what is in a value stays as it is. First come the values inside a tag: they cannot end it.
		return (string)preg_replace_callback('/<[a-z][^<>]*>|\{([a-z][a-z0-9_]*)\}/i', function (array $match) use ($data, $escape): string {
			if (isset($match[1])) {
				$value = $this->value($data, $match[1]);

				return in_array($match[1], $escape, true) ? htmlspecialchars($value, ENT_QUOTES, 'UTF-8') : $value;
			}

			// The window for links of the editor puts http:// before {link}
			return (string)preg_replace_callback('/(https?:\/\/)?\{([a-z][a-z0-9_]*)\}/', function (array $match) use ($data): string {
				$value = trim(html_entity_decode(strip_tags($this->value($data, $match[2])), ENT_QUOTES, 'UTF-8'));

				return htmlspecialchars((preg_match('/^https?:\/\//', $value) ? '' : $match[1]) . $value, ENT_QUOTES, 'UTF-8');
			}, $match[0]);
		}, $message);
	}

	/**
	 * @param string               $subject
	 * @param array<string, mixed> $data
	 *
	 * @return string plain text
	 */
	private function subject(string $subject, array $data): string {
		$subject = $this->conditions($subject, $data);
		$subject = (string)preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn (array $match): string => html_entity_decode(strip_tags($this->value($data, $match[1])), ENT_QUOTES, 'UTF-8'), $subject);

		return trim((string)preg_replace('/\s+/u', ' ', $subject));
	}

	/**
	 * @param array<string, mixed> $data
	 * @param string               $name
	 *
	 * @return string
	 */
	private function value(array $data, string $name): string {
		return isset($data[$name]) && is_scalar($data[$name]) ? (string)$data[$name] : '';
	}

	/**
	 * Pictures and links of the shop need its address in an email
	 *
	 * @param string $html
	 * @param string $url
	 *
	 * @return string
	 */
	private function links(string $html, string $url): string {
		return (string)preg_replace('/(<[a-z][^<>]*\s(?:src|href)=["\'])(?![a-z][a-z0-9+.-]*:|\/\/|#|["\'])(?:\.\.\/|\/)*/i', '${1}' . addcslashes(htmlspecialchars($url, ENT_QUOTES, 'UTF-8'), '\\$'), $html);
	}

	/**
	 * The tables that an email can use
	 *
	 * @param string $code
	 *
	 * @return array<string, string> the email with the table, by name
	 */
	private function blocks(string $code): array {
		preg_match_all('/\{# block: ([a-z_]+) #\}/', $this->source($code) . $this->standard($code), $match);

		return array_fill_keys($match[1], $code) + ($this->mails[$code]['blocks'] ?? []);
	}

	/**
	 * One table, made with the part of the template it comes from
	 *
	 * @param string               $code
	 * @param string               $name
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $language
	 * @param bool                 $other    it comes from another email
	 *
	 * @return string
	 */
	private function block(string $code, string $name, array $data, array $language, bool $other): string {
		$pattern = '/\{# block: ' . $name . ' #\}(.*?)\{# \/block #\}/s';

		// A theme can have only some of them
		if (!preg_match($pattern, $this->source($code), $match) && !preg_match($pattern, $this->standard($code), $match)) {
			return '';
		}

		$texts = $this->texts($code, $language);

		// What has a value in it is ready in the data
		$texts = array_diff_key($texts, $this->mails[$code]['texts'] ?? []);

		$html = trim($this->registry->get('template')->render(substr($code, strpos($code, '/') + 1), $texts + $data, $match[1]));

		return str_starts_with($html, '<tr') ? '<table style="width: 100%; border: 0;"><tbody>' . $html . '</tbody></table>' : $html;
	}

	/**
	 * A text with the names of its values
	 *
	 * @param string                  $text
	 * @param array<int, string>|null $values null: it has none
	 *
	 * @return string
	 */
	private function words(string $text, ?array $values): string {
		return $values ? vsprintf($text, array_map(static fn (string $value): string => '{' . $value . '}', $values)) : $text;
	}

	/**
	 * The template of an email as the store sends it: edited in Design > Theme Editor, from its theme, or the standard one
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	private function source(string $code): string {
		$key = $this->store_id . ':' . $code;

		if (isset($this->sources[$key])) {
			return $this->sources[$key];
		}

		$standard = $this->standard($code);
		$own = str_starts_with($code, 'catalog/') ? $this->own(substr($code, 8)) : '';

		// A copy from before 3.6.0 does not say which part can be edited
		if ($own !== '' && str_contains($standard, '{# edit #}') && !str_contains($own, '{# edit #}')) {
			$own = '';
		}

		return $this->sources[$key] = $own !== '' ? $own : $standard;
	}

	/**
	 * The same places, in the same order, as catalog/controller/event/theme.php. The admin needs them too.
	 *
	 * @param string $route
	 *
	 * @return string empty when the store has no copy of its own
	 */
	private function own(string $route): string {
		$edited = $this->db->query("SELECT `code` FROM `" . DB_PREFIX . "theme` WHERE `store_id` = '" . $this->store_id . "' AND `route` = '" . $this->db->escape($route) . "' AND `status` = '1'")->row;

		if ($edited) {
			return html_entity_decode((string)$edited['code'], ENT_QUOTES, 'UTF-8');
		}

		$theme = (string)($this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` IN ('0', '" . $this->store_id . "') AND `key` = 'config_theme' ORDER BY `store_id` DESC LIMIT 1")->row['value'] ?? '');

		if ($theme === '' || $theme === 'basic' || !preg_match('/^[a-z0-9_]+$/D', $theme)) {
			return '';
		}

		$package = (string)($this->db->query("SELECT `extension` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'theme' AND `code` = '" . $this->db->escape($theme) . "'")->row['extension'] ?? '');
		$file = DIR_EXTENSION . $package . '/catalog/view/theme/' . $theme . '/template/' . $route . '.twig';

		return $package !== '' && is_file($file) ? (string)file_get_contents($file) : '';
	}

	/**
	 * The template of f-commerce or of the extension
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	private function standard(string $code): string {
		[$side, $route] = explode('/', $code, 2);

		$file = $this->directory($side, $route, 'view/template/') . '.twig';

		return is_file($file) ? (string)file_get_contents($file) : '';
	}


	/**
	 * Where a file of the shop, the admin or an extension is
	 *
	 * @param string $side
	 * @param string $route
	 * @param string $folder
	 *
	 * @return string
	 */
	private function directory(string $side, string $route, string $folder): string {
		if (preg_match('#^extension/([a-z0-9_]+)/(.+)$#D', $route, $match)) {
			return DIR_EXTENSION . $match[1] . '/' . $side . '/' . $folder . $match[2];
		}

		return ($side == 'catalog' && defined('DIR_CATALOG') ? DIR_CATALOG : DIR_APPLICATION) . $folder . $route;
	}

	/**
	 * The texts of an email. What a language pack does not have yet is in English.
	 *
	 * @param string               $code     empty for the general ones
	 * @param array<string, mixed> $language
	 *
	 * @return array<string, string>
	 */
	private function texts(string $code, array $language): array {
		$key = $code . '.' . $language['code'];

		if (isset($this->texts[$key])) {
			return $this->texts[$key];
		}

		[$side, $route] = $code === '' ? ['catalog', 'default'] : explode('/', $code, 2);

		$route = $this->mails[$code]['language'] ?? $route;
		$files = [];

		if (preg_match('/^[a-z0-9_-]+$/iD', $language['code'])) {
			if (preg_match('/^[a-z0-9_]+$/iD', (string)$language['extension'])) {
				$files[] = DIR_EXTENSION . $language['extension'] . '/' . $side . '/language/' . $language['code'] . '/' . $route . '.php';
			}

			$files[] = $this->directory($side, $route, 'language/' . $language['code'] . '/') . '.php';
		}

		$files[] = $this->directory($side, $route, 'language/en-gb/') . '.php';

		$texts = [];

		// Design > Language Editor
		if ($side == 'catalog') {
			foreach ($this->db->query("SELECT `key`, `value` FROM `" . DB_PREFIX . "translation` WHERE `store_id` = '0' AND `language_id` = '" . (int)$language['language_id'] . "' AND `route` = '" . $this->db->escape($route) . "'")->rows as $row) {
				$texts[$row['key']] = html_entity_decode($row['value'], ENT_QUOTES, 'UTF-8');
			}
		}

		foreach ($files as $file) {
			if (is_file($file)) {
				$texts += (static function (string $file): array {
					$_ = [];

					require($file);

					return $_;
				})($file);
			}
		}

		return $this->texts[$key] = $texts;
	}

	/**
	 * @param int $language_id
	 *
	 * @return array<string, mixed>
	 */
	private function language(int $language_id): array {
		static $languages = [];

		return $languages[$language_id] ??= $this->db->query("SELECT `language_id`, `code`, `extension` FROM `" . DB_PREFIX . "language` WHERE `language_id` = '" . ($language_id ?: (int)$this->config->get('config_language_id')) . "'")->row ?: ['language_id' => $language_id, 'code' => 'en-gb', 'extension' => ''];
	}
}
