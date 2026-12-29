<?php
namespace Fcommerce\Catalog\Controller\Mail;
/**
 * Class Withdrawal
 *
 * The confirmation that EU law asks for when a customer withdraws from an order: what they wrote, with the date and time
 *
 * @package Fcommerce\Catalog\Controller\Mail
 */
class Withdrawal extends \Fcommerce\System\Engine\Controller {
	/**
	 * To the customer, at once. A confirmation that cannot be sent is tried again every hour, see cron/withdrawal.
	 *
	 * @param int $withdrawal_id
	 *
	 * @return bool sent
	 */
	public function index(int $withdrawal_id = 0): bool {
		$this->load->model('account/withdrawal');

		$withdrawal_info = $this->model_account_withdrawal->getWithdrawal($withdrawal_id);

		if (!$withdrawal_info || $withdrawal_info['date_mailed'] || !$this->config->get('config_mail_engine') || !$this->model_account_withdrawal->isMailAllowed($withdrawal_info['email'])) {
			return false;
		}

		// In the language the customer used
		$this->load->model('localisation/language');

		$language_info = $this->model_localisation_language->getLanguage((int)$withdrawal_info['language_id']);

		$data = $this->data($withdrawal_info, $language_info ? $language_info['code'] : (string)$this->config->get('config_language'));

		try {
			$mail = $this->mail($data['store']);
			$mail->setTo($withdrawal_info['email']);
			$mail->setFrom($data['store_email']);
			(new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/withdrawal', $data, sprintf($data['text_subject'], $data['store'], $data['order_number']), ['language_id' => (int)$withdrawal_info['language_id'], 'store_id' => (int)$withdrawal_info['store_id']]);

			if (!$mail->send()) {
				throw new \RuntimeException('The mail server of this computer did not take the message');
			}
		} catch (\Throwable $e) {
			$this->log->write('The confirmation of withdrawal ' . $withdrawal_id . ' was not sent: ' . $e->getMessage());

			return false;
		}

		$this->model_account_withdrawal->editMailed($withdrawal_id);

		return true;
	}

	/**
	 * To the shop
	 *
	 * @param int $withdrawal_id
	 *
	 * @return void
	 */
	public function alert(int $withdrawal_id = 0): void {
		$this->load->model('account/withdrawal');

		$withdrawal_info = $this->model_account_withdrawal->getWithdrawal($withdrawal_id);

		if (!$withdrawal_info) {
			return;
		}

		$data = $this->data($withdrawal_info, (string)$this->config->get('config_language_admin') ?: (string)$this->config->get('config_language'));

		$title = sprintf($data['text_alert'], $withdrawal_info['order_id'] ?: $data['order_number']);

		// The bell in the admin
		$this->db->query("INSERT INTO `" . DB_PREFIX . "notification` SET `title` = '" . $this->db->escape(fc_substr($title, 0, 64)) . "', `text` = '" . $this->db->escape($withdrawal_info['name'] . '. ' . $data['text_alert_todo']) . "', `status` = '0', `date_added` = NOW()");

		if (!$this->config->get('config_mail_engine')) {
			return;
		}

		$emails = array_merge([$data['store_email']], array_map('trim', explode(',', (string)$this->config->get('config_mail_alert_email'))));

		foreach (array_unique($emails) as $email) {
			if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
				continue;
			}

			try {
				$mail = $this->mail($data['store']);
				$mail->setTo($email);
				$mail->setFrom($data['store_email']);
				$mail->setReplyTo($withdrawal_info['email']);
				(new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/withdrawal_alert', $data, $data['store'] . ': ' . $title, ['store_id' => (int)$withdrawal_info['store_id']]);
				$mail->sendLater();
			} catch (\Throwable $e) {
				$this->log->write('The shop was not told about withdrawal ' . $withdrawal_id . ': ' . $e->getMessage());
			}
		}
	}

	/**
	 * What both emails say
	 *
	 * @param array<string, mixed> $withdrawal_info
	 * @param string               $code            of the language
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $withdrawal_info, string $code): array {
		$this->load->language('default', 'mail', $code);
		$this->load->language('mail/withdrawal', 'mail', $code);

		$data = $this->language->all('mail');

		$store_id = (int)$withdrawal_info['store_id'];

		$this->load->model('setting/setting');

		// The hourly task runs in the main shop
		$value = function (string $key) use ($store_id): string {
			$own = $store_id === (int)$this->config->get('config_store_id') ? '' : (string)$this->model_setting_setting->getValue($key, $store_id);

			return html_entity_decode($own !== '' ? $own : (string)$this->config->get($key), ENT_QUOTES, 'UTF-8');
		};

		$data['store'] = $value('config_name');
		$data['store_owner'] = $value('config_owner');
		$data['store_address'] = nl2br(htmlspecialchars($value('config_address'), ENT_QUOTES, 'UTF-8'));
		$data['store_email'] = $value('config_email');
		$data['store_telephone'] = $value('config_telephone');

		$data['date_added'] = date($this->language->get('mail_datetime_format') . ' (\U\T\CP)', strtotime($withdrawal_info['date_added']));

		return $data + $withdrawal_info;
	}

	/**
	 * @param string $sender
	 *
	 * @return \Fcommerce\System\Library\Mail
	 */
	private function mail(string $sender): \Fcommerce\System\Library\Mail {
		$mail = new \Fcommerce\System\Library\Mail($this->config->get('config_mail_engine'), [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => html_entity_decode((string)$this->config->get('config_mail_smtp_username'), ENT_QUOTES, 'UTF-8'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		]);

		$mail->setSender($sender);

		return $mail;
	}
}
