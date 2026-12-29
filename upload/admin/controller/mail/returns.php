<?php
namespace Fcommerce\Admin\Controller\Mail;
/**
 * Class Returns
 *
 * @package Fcommerce\Admin\Controller\Mail
 */
class Returns extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * admin/model/sale/returns.addHistory/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args, &$output): void {
		if (isset($args[0])) {
			$return_id = $args[0];
		} else {
			$return_id = '';
		}

		if (isset($args[1])) {
			$return_status_id = $args[1];
		} else {
			$return_status_id = '';
		}

		if (isset($args[2])) {
			$comment = $args[2];
		} else {
			$comment = '';
		}

		if (isset($args[3])) {
			$notify = $args[3];
		} else {
			$notify = '';
		}

		if ($notify) {
			$this->load->model('sale/returns');

			$return_info = $this->model_sale_returns->getReturn($return_id);

			if ($return_info) {
				// Order
				$this->load->model('sale/order');

				$order_info = $this->model_sale_order->getOrder($return_info['order_id']);

				if ($order_info) {
					$store_name = html_entity_decode($order_info['store_name'], ENT_QUOTES, 'UTF-8');
					$store_url = $order_info['store_url'];
				} else {
					$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
					$store_url = HTTP_CATALOG;
				}

				// Send the email in the correct language
				$this->load->model('localisation/language');

				$language_info = $this->model_localisation_language->getLanguage((int)$return_info['language_id'] ?: (int)($order_info['language_id'] ?? 0));

				if ($language_info) {
					$language_code = $language_info['code'];
				} else {
					$language_code = $this->config->get('config_language');
				}

				$this->load->language('default', 'mail', $language_code);
				$this->load->language('mail/returns', 'mail', $language_code);

				$subject = sprintf($this->language->get('mail_text_subject'), $store_name, $return_id);

				$data['return_id'] = $return_id;
				$data['date_added'] = date($this->language->get('date_format_short'), strtotime($return_info['date_modified']));
				$data['return_status'] = $return_info['return_status'];

				// Its name in the language of the customer
				if ($language_info) {
					$return_status_query = $this->db->query("SELECT `name` FROM `" . DB_PREFIX . "return_status` WHERE `return_status_id` = '" . (int)$return_status_id . "' AND `language_id` = '" . (int)$language_info['language_id'] . "'");

					if ($return_status_query->num_rows) {
						$data['return_status'] = $return_status_query->row['name'];
					}
				}

				foreach (['firstname', 'lastname', 'email', 'telephone', 'order_id', 'product', 'model', 'quantity', 'return_action'] as $key) {
					$data[$key] = $return_info[$key] ?? '';
				}

				$data['comment'] = nl2br($comment);

				$data['store'] = $store_name;
				$data['store_url'] = $store_url;

				if ($this->config->get('config_mail_engine')) {
					$mail_option = [
						'parameter'     => $this->config->get('config_mail_parameter'),
						'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
						'smtp_username' => html_entity_decode($this->config->get('config_mail_smtp_username'), ENT_QUOTES, 'UTF-8'),
						'smtp_password' => html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
						'smtp_port'     => $this->config->get('config_mail_smtp_port'),
						'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
					];

					$mail = new \Fcommerce\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
					$mail->setTo($return_info['email']);
					$mail->setFrom($this->config->get('config_email'));
					$mail->setSender($store_name);
					(new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/returns', $data, $subject, ['language_id' => (int)($language_info['language_id'] ?? 0), 'store_id' => (int)($order_info['store_id'] ?? 0), 'variant' => $return_status_id]);
					$mail->send();
				}
			}
		}
	}
}
