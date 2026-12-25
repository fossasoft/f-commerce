<?php
/**
 * @package		f-commerce
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 */
namespace Fcommerce\System\Library;
/**
 * Class Mail
 */
class Mail {
	/**
	 * @var string
	 */
	private string $class;
	/**
	 * @var array<string, mixed>
	 */
	private array $option = [];

	/**
	 * Constructor
	 *
	 * @param string               $adaptor
	 * @param array<string, mixed> $option
	 */
	public function __construct(string $adaptor = 'mail', array $option = []) {
		$class = 'Fcommerce\System\Library\Mail\\' . $adaptor;

		if (class_exists($class)) {
			$this->class = $class;
			$this->option = $option;
		} else {
			throw new \Exception('Error: Could not load mail adaptor ' . $adaptor . '!');
		}
	}

	/**
	 * Strip CRLF
	 *
	 * Defense-in-depth against email header injection via user-controlled
	 * single-line header values (From, To, Sender, Reply-To, Subject).
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function stripCrlf(string $value): string {
		return str_replace(["\r", "\n", "\0"], '', $value);
	}

	/**
	 * Set To
	 *
	 * @param array<string>|string $to
	 *
	 * @return void
	 */
	public function setTo($to): void {
		if (is_array($to)) {
			$this->option['to'] = array_map([$this, 'stripCrlf'], $to);
		} else {
			$this->option['to'] = $this->stripCrlf($to);
		}
	}

	/**
	 * Set From
	 *
	 * @param string $from
	 *
	 * @return void
	 */
	public function setFrom(string $from): void {
		$this->option['from'] = $this->stripCrlf($from);
	}

	/**
	 * Set Sender
	 *
	 * @param string $sender
	 *
	 * @return void
	 */
	public function setSender(string $sender): void {
		$this->option['sender'] = $this->stripCrlf($sender);
	}

	/**
	 * Set Reply To
	 *
	 * @param string $reply_to
	 *
	 * @return void
	 */
	public function setReplyTo(string $reply_to): void {
		$this->option['reply_to'] = $this->stripCrlf($reply_to);
	}

	/**
	 * Set Subject
	 *
	 * @param string $subject
	 *
	 * @return void
	 */
	public function setSubject(string $subject): void {
		$this->option['subject'] = $this->stripCrlf($subject);
	}

	/**
	 * Set Headers
	 *
	 * More headers, such as List-Unsubscribe. Those of the message itself cannot be changed with it.
	 *
	 * @param array<string, string> $headers by name
	 *
	 * @return void
	 */
	public function setHeaders(array $headers): void {
		$this->option['headers'] = [];

		foreach ($headers as $name => $value) {
			// Nothing that decides who gets the message, who sends it or what is in it
			if (preg_match('/^(?:List|X|Auto|Precedence|Feedback)[A-Za-z-]*$/D', (string)$name) && preg_match('/^[\x20-\x7e]+$/D', $this->stripCrlf($value))) {
				$this->option['headers'][$name] = $this->stripCrlf($value);
			}
		}
	}

	/**
	 * Set Text
	 *
	 * @param string $text
	 *
	 * @return void
	 */
	public function setText(string $text): void {
		$this->option['text'] = $text;
	}

	/**
	 * Set Html
	 *
	 * @param string $html
	 *
	 * @return void
	 */
	public function setHtml(string $html): void {
		$this->option['html'] = $html;
	}

	/**
	 * Add Attachment
	 *
	 * @param string $filename
	 *
	 * @return void
	 */
	public function addAttachment(string $filename): void {
		$this->option['attachments'][] = $filename;
	}

	/**
	 * Send
	 *
	 * @return bool
	 */
	public function send(): bool {
		if (empty($this->option['to'])) {
			throw new \Exception('Error: E-Mail to required!');
		}

		if (empty($this->option['from'])) {
			throw new \Exception('Error: E-Mail from required!');
		}

		if (empty($this->option['sender'])) {
			throw new \Exception('Error: E-Mail sender required!');
		}

		if (empty($this->option['subject'])) {
			throw new \Exception('Error: E-Mail subject required!');
		}

		if (empty($this->option['text']) && empty($this->option['html'])) {
			throw new \Exception('Error: E-Mail message required!');
		}

		$mail = new $this->class($this->option);

		return $mail->send();
	}

	/**
	 * Send Later
	 *
	 * Sends the message after the page is ready, so nobody waits for the mail server. A problem goes to the error log.
	 *
	 * @param ?callable(bool): void $report
	 *
	 * @return void
	 */
	public function sendLater(?callable $report = null): void {
		$mail = clone $this;

		fc_defer(static function () use ($mail, $report): void {
			$sent = false;

			try {
				$sent = $mail->send();

				if (!$sent) {
					throw new \RuntimeException('The mail server of this computer did not take the message');
				}
			} finally {
				if ($report) {
					$report($sent);
				}
			}
		});
	}
}
