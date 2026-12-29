<?php
namespace Fcommerce\Admin\Controller\Mail;
/**
 * Class Withdrawal
 *
 * What the shop answers to a withdrawal
 *
 * @package Fcommerce\Admin\Controller\Mail
 */
class Withdrawal extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param int $withdrawal_id
	 *
	 * @return bool sent
	 */
	public function index(int $withdrawal_id = 0): bool {
		$this->load->model('sale/withdrawal');

		$withdrawal_info = $this->model_sale_withdrawal->getWithdrawal($withdrawal_id);

		if (!$withdrawal_info || !$this->config->get('config_mail_engine')) {
			return false;
		}

		// The shop the customer used
		$this->load->model('setting/setting');

		$value = function (string $key) use ($withdrawal_info): string {
			$own = $withdrawal_info['store_id'] ? (string)$this->model_setting_setting->getValue($key, (int)$withdrawal_info['store_id']) : '';

			return html_entity_decode($own !== '' ? $own : (string)$this->config->get($key), ENT_QUOTES, 'UTF-8');
		};

		// And the language
		$this->load->model('localisation/language');

		$language_info = $this->model_localisation_language->getLanguage((int)$withdrawal_info['language_id']);
		$code = $language_info ? $language_info['code'] : (string)$this->config->get('config_language');

		$this->load->language('default', 'mail', $code);
		$this->load->language('mail/withdrawal', 'mail', $code);

		$data = $this->language->all('mail');

		$data['store'] = $value('config_name');
		$data['text_received'] = sprintf($data['text_received'], $withdrawal_info['order_number'], date($data['date_format_short'], strtotime($withdrawal_info['date_added'])));
		$data['date_added'] = date($data['date_format_short'], strtotime($withdrawal_info['date_added']));
		$data['text_status'] = $data['text_status_' . $withdrawal_info['status']] ?? '';
		$data['comment'] = nl2br($withdrawal_info['comment']);

		try {
			$mail = new \Fcommerce\System\Library\Mail($this->config->get('config_mail_engine'), [
				'parameter'     => $this->config->get('config_mail_parameter'),
				'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
				'smtp_username' => html_entity_decode((string)$this->config->get('config_mail_smtp_username'), ENT_QUOTES, 'UTF-8'),
				'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
				'smtp_port'     => $this->config->get('config_mail_smtp_port'),
				'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
			]);

			$mail->setTo($withdrawal_info['email']);
			$mail->setFrom($value('config_email'));
			$mail->setSender($data['store']);
			(new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/withdrawal', $data + $withdrawal_info, sprintf($data['text_subject'], $data['store'], $withdrawal_info['order_number']), ['language_id' => (int)$withdrawal_info['language_id'], 'store_id' => (int)$withdrawal_info['store_id'], 'variant' => $withdrawal_info['status']]);

			return $mail->send();
		} catch (\Throwable $e) {
			$this->log->write('The answer to withdrawal ' . $withdrawal_id . ' was not sent: ' . $e->getMessage());

			return false;
		}
	}
}
