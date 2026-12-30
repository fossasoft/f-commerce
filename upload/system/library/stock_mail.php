<?php
namespace Fcommerce\System\Library;

/** Editable delivery and availability messages. Values are escaped for both Twig and the email editor. */
class StockMail extends \Fcommerce\System\Engine\Model {
	public function send(string $view, string $to, array $values, array $context = []): bool {
		$engine = $this->config->get('config_mail_engine');

		if (!$engine) {
			return false;
		}

		$options = [];

		foreach (['parameter', 'smtp_hostname', 'smtp_username', 'smtp_password', 'smtp_port', 'smtp_timeout'] as $name) {
			$options[$name] = html_entity_decode((string)$this->config->get('config_mail_' . $name), ENT_QUOTES, 'UTF-8');
		}

		$mail = new Mail($engine, $options);
		$store = $context['store_name'] ?? $this->config->get('config_name');
		$mail->setTo($to);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender($store);
		$texts = $this->load->language($view, '', $context['language_code'] ?? '') + $this->load->language($view, '', 'en-gb');
		$data = ['store' => $store] + $texts;

		foreach ($values as $key => $value) {
			$data[$key] = nl2br(htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'));
		}

		(new MailTemplate($this->registry))->write($mail, $view, $data, sprintf($texts['text_subject'], $store), $context);

		return $mail->send();
	}
}
