<?php
namespace Fcommerce\System\Library;
/**
 * Class Unsubscribe
 *
 * Every email that advertises has to have a way to stop them: directive 2002/58, article 13. The link needs no login, and mail
 * programs can use it with one click (RFC 8058).
 *
 * Who said stop is remembered as a code that nobody can turn back into the address. So an address stays on the list also when
 * the customer is deleted, and no new list can bring it back.
 *
 *   $unsubscribe = new \Fcommerce\System\Library\Unsubscribe($this->registry);
 *
 *   if (!$unsubscribe->stopped([$email])) {
 *       $link = $unsubscribe->link($email, $store_url, $language_code);
 *
 *       $mail->setHeaders($unsubscribe->headers($link));
 *       $mail->setHtml($html . $unsubscribe->html($link, $language_code));
 *   }
 */
class Unsubscribe {
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	private \Fcommerce\System\Engine\Registry $registry;
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var array<string, array<string, string>>
	 */
	private array $texts = [];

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
	 * The code in a link: only for this address, and only from this shop
	 *
	 * @param string $email
	 *
	 * @return string empty when the shop has no key
	 */
	public function code(string $email): string {
		$key = (string)$this->registry->get('config')->get('config_encryption');

		return $key === '' ? '' : hash_hmac('sha256', 'unsubscribe.' . $this->email($email), $key);
	}

	/**
	 * Whether a link is one that the shop made
	 *
	 * @param string $email
	 * @param string $code
	 *
	 * @return bool
	 */
	public function valid(string $email, string $code): bool {
		$expected = $this->code($email);

		return $expected !== '' && hash_equals($expected, $code);
	}

	/**
	 * The link for one address
	 *
	 * @param string $email
	 * @param string $store_url with a slash at the end
	 * @param string $code      of the language
	 *
	 * @return string empty when the shop has no key
	 */
	public function link(string $email, string $store_url, string $code): string {
		$sign = $this->code($email);

		return $sign === '' ? '' : $store_url . 'index.php?route=account/newsletter.unsubscribe&language=' . urlencode($code) . '&email=' . urlencode($this->email($email)) . '&code=' . $sign;
	}

	/**
	 * Headers that give a mail program a button to stop
	 *
	 * @param string $link
	 *
	 * @return array<string, string>
	 */
	public function headers(string $link): array {
		if ($link === '') {
			return [];
		}

		return ['List-Unsubscribe' => '<' . $link . '>'] + (str_starts_with($link, 'https://') ? ['List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : []);
	}

	/**
	 * The words at the end of the email
	 *
	 * @param string $link
	 * @param string $code of the language
	 *
	 * @return string safe HTML
	 */
	public function html(string $link, string $code): string {
		if ($link === '') {
			return '';
		}

		$this->texts[$code] ??= (new Legal($this->registry))->texts('mail/unsubscribe', $code);

		return '<p style="margin-top: 30px; font-size: 12px; color: #595959;">' . sprintf($this->texts[$code]['text_unsubscribe'], htmlspecialchars($link, ENT_QUOTES, 'UTF-8')) . '</p>';
	}

	/**
	 * No more advertising to this address
	 *
	 * @param string $email
	 *
	 * @return void
	 */
	public function stop(string $email): void {
		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "email_stop` SET `hash` = '" . $this->hash($email) . "', `date_added` = NOW()");

		$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET `newsletter` = '0' WHERE `email` = '" . $this->db->escape($this->email($email)) . "'");
	}

	/**
	 * Somebody asked for the newsletter again
	 *
	 * @param string $email
	 *
	 * @return void
	 */
	public function start(string $email): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "email_stop` WHERE `hash` = '" . $this->hash($email) . "'");
	}

	/**
	 * Which of these addresses said stop
	 *
	 * @param array<int|string, string> $emails
	 *
	 * @return array<int|string, string>
	 */
	public function stopped(array $emails): array {
		if (!$emails) {
			return [];
		}

		$hashes = array_map($this->hash(...), $emails);
		$found = array_column($this->db->query("SELECT `hash` FROM `" . DB_PREFIX . "email_stop` WHERE `hash` IN ('" . implode("','", $hashes) . "')")->rows, 'hash');

		return array_filter($emails, static fn (int|string $key): bool => in_array($hashes[$key], $found, true), ARRAY_FILTER_USE_KEY);
	}

	/**
	 * @param string $email
	 *
	 * @return string
	 */
	private function hash(string $email): string {
		return hash('sha256', $this->email($email));
	}

	/**
	 * @param string $email
	 *
	 * @return string
	 */
	private function email(string $email): string {
		return fc_strtolower(trim($email));
	}
}
