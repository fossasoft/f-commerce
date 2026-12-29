<?php
namespace Fcommerce\Admin\Controller\Design;

use Fcommerce\System\Library\MailTemplate;

/**
 * Class Mail
 *
 * Design > Emails: the subject and the text of every email that the shop sends.
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class Mail extends \Fcommerce\System\Engine\Controller {
	/**
	 * How the groups follow each other
	 */
	private const GROUPS = ['order', 'customer', 'affiliate', 'privacy', 'shop', 'user', 'frame'];

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/mail');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = $this->breadcrumbs();

		$templates = new MailTemplate($this->registry);

		$this->load->model('design/mail');
		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		// Which ones the merchant changed, and in which languages
		$own = [];

		foreach ($this->model_design_mail->getTemplates() as $row) {
			foreach ($languages as $language) {
				if ($language['language_id'] == $row['language_id']) {
					$own[$row['code']][$row['variant']][] = $language['name'];
				}
			}
		}

		$groups = [];

		foreach ($templates->all() as $code => $mail) {
			$link = $this->url->link('design/mail.form', $token . '&code=' . urlencode($code));
			$variants = [];

			foreach ($this->variants($templates, $mail) as $variant => $name) {
				$variants[] = [
					'name' => $name,
					'own'  => implode(', ', $own[$code][$variant] ?? []),
					'edit' => $link . '&variant=' . urlencode((string)$variant)
				];
			}

			$group = in_array($mail['group'] ?? '', self::GROUPS, true) ? $mail['group'] : 'shop';

			$groups[$group][] = $this->words($code, $mail) + [
				'to'       => !empty($mail['to']) ? $this->language->get('text_to_' . $mail['to']) : '',
				'own'      => implode(', ', $own[$code][''] ?? []),
				'edit'     => $link,
				'variants' => $variants,
				'open'     => (bool)array_filter(array_column($variants, 'own'))
			];
		}

		$data['groups'] = [];

		foreach (self::GROUPS as $group) {
			if (!empty($groups[$group])) {
				$data['groups'][] = ['code' => $group, 'name' => $this->language->get('text_group_' . $group), 'mails' => $groups[$group]];
			}
		}

		// Without a mail server nothing goes out
		$data['off'] = !$this->config->get('config_mail_engine');
		$data['setting'] = $this->user->hasPermission('access', 'setting/setting') ? $this->url->link('setting/setting', $token . '#tab-mail') : '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/mail', $data));
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('design/mail');

		$token = 'user_token=' . $this->session->data['user_token'];
		$templates = new MailTemplate($this->registry);

		$code = (string)($this->request->get['code'] ?? '');
		$mail = $templates->info($code);
		$variants = $mail ? $this->variants($templates, $mail) : [];
		$variant = (string)($this->request->get['variant'] ?? '');

		if (!$mail || ($variant !== '' && !isset($variants[$variant]))) {
			$this->response->redirect($this->url->link('design/mail', $token, true));

			return;
		}

		$words = $this->words($code, $mail);

		$this->document->setTitle($words['name']);

		$this->document->addScript('view/javascript/ckeditor/ckeditor.js');
		$this->document->addScript('view/javascript/ckeditor/adapters/jquery.js');

		$link = 'design/mail.form';
		$query = $token . '&code=' . urlencode($code);

		$data['breadcrumbs'] = $this->breadcrumbs();
		$data['breadcrumbs'][] = ['text' => $words['name'], 'href' => $this->url->link($link, $query . '&variant=' . urlencode($variant))];

		$data['name'] = $words['name'];
		$data['help'] = $words['help'];
		$data['to'] = !empty($mail['to']) ? $this->language->get('text_to_' . $mail['to']) : '';
		$data['is_shop'] = ($mail['to'] ?? '') == 'shop';
		$data['code'] = $code;
		$data['variant'] = $variant;
		$data['is_frame'] = $code == MailTemplate::FRAME;
		$data['has_subject'] = isset($mail['subject']);

		// For which status
		$this->load->model('design/mail');

		$own = [];

		foreach ($this->model_design_mail->getTemplates() as $row) {
			if ($row['code'] == $code) {
				$own[$row['variant']] = true;
			}
		}

		$data['variants'] = [];

		if ($variants) {
			$data['variants'][] = ['name' => $this->language->get('text_all'), 'own' => isset($own['']), 'selected' => $variant === '', 'href' => $this->url->link($link, $query)];

			foreach ($variants as $key => $name) {
				$data['variants'][] = ['name' => $name, 'own' => isset($own[$key]), 'selected' => $variant === (string)$key, 'href' => $this->url->link($link, $query . '&variant=' . urlencode((string)$key))];
			}
		}

		// The text in each language: its own, the one for all statuses, or the standard one
		$this->load->model('localisation/language');

		$data['languages'] = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$language_id = (int)$language['language_id'];
			$saved = $templates->saved($code, $variant, $language_id);
			$general = $saved || $variant === '' ? [] : $templates->saved($code, '', $language_id);
			$standard = $templates->starter($code, $variant, $language_id);

			$text = $saved ?: $general ?: $standard + ['frame' => 1];

			$data['languages'][] = [
				'language_id'      => $language_id,
				'name'             => $language['name'],
				'code'             => $language['code'],
				'image'            => $language['image'],
				'subject'          => $text['subject'],
				'message'          => $text['message'],
				'frame'            => (int)$text['frame'],
				'own'              => (bool)$saved,
				'general'          => (bool)$general,
				'standard_subject' => $standard['subject'],
				'standard_message' => $standard['message']
			];
		}

		// What can be used in the text, with an example
		$sample = $templates->sample($code, $variant, (int)$this->config->get('config_language_id'));

		$data['values'] = [];
		$data['tables'] = [];

		foreach ($templates->values($code) as $name) {
			$help = $this->language->get('value_' . $name);
			$help = $help == 'value_' . $name ? '' : $help;

			if (preg_match('/_(table|list|details|data)$/', $name) || in_array($name, ['shop_logo', 'content'])) {
				$data['tables'][] = ['name' => $name, 'help' => $help];
			} else {
				$example = isset($sample[$name]) && is_scalar($sample[$name]) ? trim((string)preg_replace('/\s+/', ' ', strip_tags(str_replace('<br/>', ', ', (string)$sample[$name])))) : '';

				$data['values'][] = ['name' => $name, 'help' => $help, 'example' => htmlspecialchars(html_entity_decode(fc_strlen($example) > 40 ? fc_substr($example, 0, 40) . '…' : $example, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8')];
			}
		}

		$data['required'] = array_map(static fn (string $name): string => '{' . $name . '}', $mail['required'] ?? []);

		$data['save'] = $this->url->link('design/mail.save', $token);
		$data['reset'] = $this->url->link('design/mail.reset', $token);
		$data['preview'] = $this->url->link('design/mail.preview', $token);
		$data['test'] = $this->url->link('design/mail.test', $token);
		$data['back'] = $this->url->link('design/mail', $token);
		$data['frame_link'] = $this->url->link($link, $token . '&code=' . urlencode(MailTemplate::FRAME));
		$data['test_email'] = $this->user->getEmail();
		$data['text_test_confirm'] = sprintf($this->language->get('text_test_confirm'), $this->user->getEmail());

		$data['ckeditor'] = $this->language->get('ckeditor');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/mail_form', $data));
	}

	/**
	 * Save: only the languages that were changed
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('design/mail');

		$json = $this->check();

		if (!$json) {
			[$templates, $code, $variant] = $this->target();

			$this->load->model('design/mail');
			$this->load->model('localisation/language');

			$rows = [];

			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$language_id = (int)$language['language_id'];
				$row = $this->request->post['mail'][$language_id] ?? [];

				if (!is_array($row) || empty($row['changed'])) {
					continue;
				}

				$rows[$language_id] = $row = $this->row($row);

				$json = array_replace_recursive($json, $this->problems($templates, $code, $row, $language_id));
			}

			if ($json) {
				$json['error']['warning'] = $this->language->get('error_warning');
			} else {
				foreach ($rows as $language_id => $row) {
					$this->model_design_mail->editTemplate($code, $variant, $language_id, $row['subject'], $row['message'], $row['frame']);
				}

				$json['success'] = $this->language->get($rows ? 'text_success' : 'text_unchanged');
				$json['saved'] = array_keys($rows);
			}
		}

		$this->answer($json);
	}

	/**
	 * Back to the standard text
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->load->language('design/mail');

		$json = $this->check();

		if (!$json) {
			[, $code, $variant] = $this->target();

			$this->load->model('design/mail');

			$this->model_design_mail->deleteTemplate($code, $variant, (int)($this->request->post['language_id'] ?? 0));

			$json['success'] = $this->language->get('text_reset_success');
		}

		$this->answer($json);
	}

	/**
	 * What an email looks like, with example values
	 *
	 * @return void
	 */
	public function preview(): void {
		$this->load->language('design/mail');

		$json = $this->check('access');

		if (!$json) {
			$json = $this->example();
		}

		$this->answer($json);
	}

	/**
	 * Send an email with example values to the user who asks
	 *
	 * @return void
	 */
	public function test(): void {
		$this->load->language('design/mail');

		$json = $this->check();

		if (!$json && !$this->config->get('config_mail_engine')) {
			$json['error']['warning'] = $this->language->get('error_engine');
		}

		if (!$json) {
			$json = $this->example();
		}

		if (!isset($json['error'])) {
			try {
				$mail = new \Fcommerce\System\Library\Mail($this->config->get('config_mail_engine'), [
					'parameter'     => $this->config->get('config_mail_parameter'),
					'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
					'smtp_username' => html_entity_decode((string)$this->config->get('config_mail_smtp_username'), ENT_QUOTES, 'UTF-8'),
					'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
					'smtp_port'     => $this->config->get('config_mail_smtp_port'),
					'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
				]);

				$mail->setTo($this->user->getEmail());
				$mail->setFrom($this->config->get('config_email'));
				$mail->setSender(html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
				$mail->setSubject($json['subject'] ?: $this->language->get('heading_title'));
				$mail->setHtml($json['html']);

				if (!$mail->send()) {
					throw new \RuntimeException('The mail server of this computer did not take the message');
				}

				$json = ['success' => sprintf($this->language->get('text_test_success'), $this->user->getEmail())];
			} catch (\Throwable $e) {
				$this->log->write('Design > Emails, test: ' . $e->getMessage());

				$json = ['error' => ['warning' => $this->language->get('error_test')]];
			}
		}

		$this->answer($json);
	}

	/**
	 * The text of the form with example values
	 *
	 * @return array<string, mixed>
	 */
	private function example(): array {
		[$templates, $code, $variant] = $this->target();

		$language_id = (int)($this->request->post['language_id'] ?? 0);
		$row = $this->row((array)($this->request->post['mail'][$language_id] ?? []));

		$json = $this->problems($templates, $code, $row, $language_id);

		if ($json) {
			$json['error']['warning'] = implode(' ', $json['error']);

			return $json;
		}

		try {
			return $templates->render($code, $row['subject'], $row['message'], $templates->sample($code, $variant, $language_id), ['language_id' => $language_id, 'store_id' => 0, 'frame' => $row['frame']]);
		} catch (\Throwable $e) {
			$this->log->write('Design > Emails, ' . $code . ': ' . $e->getMessage());

			return ['error' => ['warning' => $this->language->get('error_preview')]];
		}
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return array{subject: string, message: string, frame: bool}
	 */
	private function row(array $row): array {
		// Requests come in escaped
		$text = static fn (mixed $value): string => is_string($value) ? trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')) : '';

		return [
			'subject' => (string)preg_replace('/\s+/u', ' ', $text($row['subject'] ?? '')),
			'message' => $text($row['message'] ?? ''),
			'frame'   => !empty($row['frame'])
		];
	}

	/**
	 * @param \Fcommerce\System\Library\MailTemplate                 $templates
	 * @param string                                                 $code
	 * @param array{subject: string, message: string, frame: bool}   $row
	 * @param int                                                    $language_id
	 *
	 * @return array<string, array<string, string>>
	 */
	private function problems(MailTemplate $templates, string $code, array $row, int $language_id): array {
		$json = [];

		if (isset($templates->info($code)['subject']) && !fc_validate_length($row['subject'], 1, 255)) {
			$json['error']['subject-' . $language_id] = $this->language->get('error_subject');
		}

		if (trim(strip_tags($row['message'], '<img>')) === '') {
			$json['error']['message-' . $language_id] = $this->language->get('error_message');
		} else {
			$errors = [];

			foreach ($templates->problems($code, $row['subject'], $row['message']) as [$problem, $what]) {
				$errors[] = sprintf($this->language->get('error_' . $problem), htmlspecialchars($what, ENT_QUOTES, 'UTF-8'));
			}

			if ($errors) {
				$json['error']['message-' . $language_id] = implode(' ', $errors);
			}
		}

		return $json;
	}

	/**
	 * Which email the request is about. After check(), so it is there.
	 *
	 * @return array{0: \Fcommerce\System\Library\MailTemplate, 1: string, 2: string}
	 */
	private function target(): array {
		return [new MailTemplate($this->registry), (string)($this->request->post['code'] ?? ''), (string)($this->request->post['variant'] ?? '')];
	}

	/**
	 * @param string $type
	 *
	 * @return array<string, mixed> empty when the request is right
	 */
	private function check(string $type = 'modify'): array {
		if (!$this->user->hasPermission($type, 'design/mail')) {
			return ['error' => ['warning' => $this->language->get('error_permission')]];
		}

		[$templates, $code, $variant] = $this->target();

		$mail = $templates->info($code);

		if (!$mail || ($variant !== '' && !isset($this->variants($templates, $mail)[$variant]))) {
			return ['error' => ['warning' => $this->language->get('error_mail')]];
		}

		return [];
	}

	/**
	 * Statuses in the language of the admin
	 *
	 * @param \Fcommerce\System\Library\MailTemplate $templates
	 * @param array<string, mixed>                   $mail
	 *
	 * @return array<int|string, string>
	 */
	private function variants(MailTemplate $templates, array $mail): array {
		$variants = $templates->variants($mail['variant'] ?? '', (int)$this->config->get('config_language_id'));

		foreach (($mail['variant'] ?? '') == 'import' ? $variants : [] as $variant => $name) {
			$variants[$variant] = $this->language->get('text_import_' . $variant);
		}

		return $variants;
	}

	/**
	 * The name of an email and when it goes out
	 *
	 * @param string               $code
	 * @param array<string, mixed> $mail
	 *
	 * @return array{name: string, help: string}
	 */
	private function words(string $code, array $mail): array {
		if (isset($mail['package'])) {
			// extension/<code>/admin/language/en-gb/mail.php has the names of its emails
			$texts = $this->load->texts('extension/' . $mail['package'] . '/mail');
			$key = basename($code);
		} else {
			$texts = $this->language->all();
			$key = str_replace('/', '_', str_replace('/mail/', '/', $code));
		}

		return ['name' => $texts['mail_' . $key] ?? $code, 'help' => $texts['help_' . $key] ?? ''];
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function breadcrumbs(): array {
		$token = 'user_token=' . $this->session->data['user_token'];

		return [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('design/mail', $token)]
		];
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return void
	 */
	private function answer(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}
}
