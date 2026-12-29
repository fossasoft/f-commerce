<?php
namespace Fcommerce\Admin\Controller\Mail;

/**
 * Class Import
 *
 * What an automatic import did, or why it waits. For the shop itself.
 *
 * @package Fcommerce\Admin\Controller\Mail
 */
class Import extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param array<string, mixed> $row of import_schedule
	 *
	 * @return bool false when it has to be tried again
	 */
	public function index(array $row = []): bool {
		// A shop without email has nothing to send later either
		if (!$row || !$this->config->get('config_mail_engine')) {
			return true;
		}

		$schedule = new \Fcommerce\System\Library\Import\Schedule($this->registry);
		$text = fn (string $key): string => html_entity_decode((string)$this->config->get($key), ENT_QUOTES, 'UTF-8');
		$words = $schedule->words($row['message']);

		$data = $this->load->texts('mail/import');

		$data['store'] = $text('config_name');
		$data['name'] = $row['name'];
		$data['said'] = $words['text'];
		$data['reasons'] = $words['reasons'];
		$data['problem'] = $schedule->isProblem($row) || !$row['status'];
		$data['code'] = $this->language->get('code');

		$mail = new \Fcommerce\System\Library\Mail($this->config->get('config_mail_engine'), [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $text('config_mail_smtp_username'),
			'smtp_password' => $text('config_mail_smtp_password'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		]);

		$mail->setTo($row['setting']['email'] ?: $text('config_email'));
		$mail->setFrom($text('config_email'));
		$mail->setSender($data['store']);
		(new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/import', $data, sprintf($data[$data['problem'] ? 'text_subject_problem' : 'text_subject_done'], $data['store'], $row['name']), ['variant' => $data['problem'] ? 'problem' : 'done']);

		return $mail->send();
	}
}
