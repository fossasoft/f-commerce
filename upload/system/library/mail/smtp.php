<?php
/**
 * Basic SMTP mail class
 */
namespace Fcommerce\System\Library\Mail;
/**
 * Class Smtp
 *
 * The code of an exception says which part failed, so a settings page can explain it
 */
class Smtp {
	public const ERROR_CONNECT = 1;
	public const ERROR_SECURITY = 2;
	public const ERROR_LOGIN = 3;
	public const ERROR_SENDER = 4;
	public const ERROR_RECIPIENT = 5;
	public const ERROR_MESSAGE = 6;

	/**
	 * @var array<string, mixed>
	 */
	protected array $option = [];
	/**
	 * @var array<string, false|int>
	 */
	protected array $default = [
		'smtp_port'    => 25,
		'smtp_timeout' => 5,
		'max_attempts' => 3,
		'verp'         => false
	];

	/**
	 * Constructor
	 *
	 * @param array<string, mixed> $option
	 */
	public function __construct(array $option = []) {
		foreach ($this->default as $key => $value) {
			if (empty($option[$key])) {
				$option[$key] = $value;
			}
		}

		$this->option = $option;
	}

	/**
	 * Send
	 *
	 * @return bool
	 */
	public function send(): bool {
		if (empty($this->option['smtp_hostname'])) {
			throw new \Exception('Error: SMTP hostname required!');
		}

		// A mail server on the same computer or network can take mail without a login
		if (!empty($this->option['smtp_username']) && empty($this->option['smtp_password'])) {
			throw new \Exception('Error: SMTP password required!', self::ERROR_LOGIN);
		}

		if (empty($this->option['smtp_port'])) {
			throw new \Exception('Error: SMTP port required!');
		}

		if (empty($this->option['smtp_timeout'])) {
			throw new \Exception('Error: SMTP timeout required!');
		}

		if (is_array($this->option['to'])) {
			$to = implode(',', $this->option['to']);
		} else {
			$to = $this->option['to'];
		}

		$boundary = '----=_NextPart_' . md5((string)time());

		$header = 'MIME-Version: 1.0' . PHP_EOL;
		$header .= 'To: <' . $to . '>' . PHP_EOL;
		$header .= 'Subject: =?UTF-8?B?' . base64_encode($this->option['subject']) . '?=' . PHP_EOL;
		$header .= 'Date: ' . date('D, d M Y H:i:s O') . PHP_EOL;
		$header .= 'From: =?UTF-8?B?' . base64_encode($this->option['sender']) . '?= <' . $this->option['from'] . '>' . PHP_EOL;

		if (empty($this->option['reply_to'])) {
			$header .= 'Reply-To: =?UTF-8?B?' . base64_encode($this->option['sender']) . '?= <' . $this->option['from'] . '>' . PHP_EOL;
		} else {
			$header .= 'Reply-To: =?UTF-8?B?' . base64_encode($this->option['reply_to']) . '?= <' . $this->option['reply_to'] . '>' . PHP_EOL;
		}

		$header .= 'Message-ID: <' . base_convert(str_replace(['.', ' '], '', microtime()), 10, 36) . '.' . base_convert(bin2hex(openssl_random_pseudo_bytes(8)), 16, 36) . substr($this->option['from'], strrpos($this->option['from'], '@')) . '>' . PHP_EOL;
		$header .= 'Return-Path: ' . $this->option['from'] . PHP_EOL;
		$header .= 'X-Mailer: f-commerce' . PHP_EOL;

		foreach ($this->option['headers'] ?? [] as $name => $value) {
			$header .= $name . ': ' . $value . PHP_EOL;
		}

		$header .= 'Content-Type: multipart/mixed; boundary="' . $boundary . '"' . PHP_EOL . PHP_EOL;

		$message = '--' . $boundary . PHP_EOL;

		if (empty($this->option['html'])) {
			$message .= 'Content-Type: text/plain; charset="utf-8"' . PHP_EOL;
			$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL . PHP_EOL;
			$message .= chunk_split(base64_encode($this->option['text'])) . PHP_EOL;
		} else {
			$message .= 'Content-Type: multipart/alternative; boundary="' . $boundary . '_alt"' . PHP_EOL . PHP_EOL;
			$message .= '--' . $boundary . '_alt' . PHP_EOL;
			$message .= 'Content-Type: text/plain; charset="utf-8"' . PHP_EOL;
			$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL . PHP_EOL;

			if (!empty($this->option['text'])) {
				$message .= chunk_split(base64_encode($this->option['text'])) . PHP_EOL;
			} else {
				$message .= chunk_split(base64_encode(strip_tags($this->option['html']))) . PHP_EOL;
			}

			$message .= '--' . $boundary . '_alt' . PHP_EOL;
			$message .= 'Content-Type: text/html; charset="utf-8"' . PHP_EOL;
			$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL . PHP_EOL;
			$message .= chunk_split(base64_encode($this->option['html'])) . PHP_EOL;
			$message .= '--' . $boundary . '_alt--' . PHP_EOL;
		}

		if (!empty($this->option['attachments'])) {
			foreach ($this->option['attachments'] as $attachment) {
				if (is_file($attachment)) {
					$size = filesize($attachment);

					if ($size === false || $size === 0) {
						continue;
					}

					$handle = fopen($attachment, 'r');

					if (!$handle) {
						continue;
					}

					$content = fread($handle, $size);

					fclose($handle);

					$message .= '--' . $boundary . PHP_EOL;
					$message .= 'Content-Type: application/octet-stream; name="' . basename($attachment) . '"' . PHP_EOL;
					$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL;
					$message .= 'Content-Disposition: attachment; filename="' . basename($attachment) . '"' . PHP_EOL;
					$message .= 'Content-ID: <' . urlencode(basename($attachment)) . '>' . PHP_EOL;
					$message .= 'X-Attachment-Id: ' . urlencode(basename($attachment)) . PHP_EOL . PHP_EOL;
					$message .= chunk_split(base64_encode($content));
				}
			}
		}

		$message .= '--' . $boundary . '--' . PHP_EOL;

		$tls = str_starts_with($this->option['smtp_hostname'], 'tls://');
		$hostname = $tls ? substr($this->option['smtp_hostname'], 6) : $this->option['smtp_hostname'];
		$name = $this->name();

		$handle = @fsockopen($hostname, (int)$this->option['smtp_port'], $errno, $errstr, (float)$this->option['smtp_timeout']);

		if ($handle) {
			if (substr(PHP_OS, 0, 3) != 'WIN') {
				stream_set_timeout($handle, $this->option['smtp_timeout'], 0);
			}

			while ($line = fgets($handle, 515)) {
				if (substr($line, 3, 1) == ' ') {
					break;
				}
			}

			fwrite($handle, 'EHLO ' . $name . "\r\n");

			$reply = '';

			while ($line = fgets($handle, 515)) {
				$reply .= $line;

				//some SMTP servers respond with 220 code before responding with 250. hence, we need to ignore 220 response string
				if (substr($reply, 0, 3) == 220 && substr($line, 3, 1) == ' ') {
					$reply = '';

					continue;
				} elseif (substr($line, 3, 1) == ' ') {
					break;
				}
			}

			if (substr($reply, 0, 3) != 250) {
				throw new \Exception('Error: EHLO not accepted from server!', self::ERROR_CONNECT);
			}

			if ($tls) {
				fwrite($handle, 'STARTTLS' . "\r\n");

				$this->handleReply($handle, 220, 'Error: STARTTLS not accepted from server!', self::ERROR_SECURITY);

				if (@stream_socket_enable_crypto($handle, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
					throw new \Exception('Error: TLS could not be established!', self::ERROR_SECURITY);
				}

				fwrite($handle, 'EHLO ' . $name . "\r\n");

				$this->handleReply($handle, 250, 'Error: EHLO not accepted from server!', self::ERROR_SECURITY);
			}

			if (!empty($this->option['smtp_username'])) {
				fwrite($handle, 'AUTH LOGIN' . "\r\n");

				$this->handleReply($handle, 334, 'Error: AUTH LOGIN not accepted from server!', self::ERROR_LOGIN);

				fwrite($handle, base64_encode($this->option['smtp_username']) . "\r\n");

				$this->handleReply($handle, 334, 'Error: Username not accepted from server!', self::ERROR_LOGIN);

				fwrite($handle, base64_encode($this->option['smtp_password']) . "\r\n");

				$this->handleReply($handle, 235, 'Error: Password not accepted from server!', self::ERROR_LOGIN);
			}

			if ($this->option['verp']) {
				fwrite($handle, 'MAIL FROM: <' . $this->option['from'] . '>XVERP' . "\r\n");
			} else {
				fwrite($handle, 'MAIL FROM: <' . $this->option['from'] . '>' . "\r\n");
			}

			$this->handleReply($handle, 250, 'Error: MAIL FROM not accepted from server!', self::ERROR_SENDER);

			if (!is_array($this->option['to'])) {
				fwrite($handle, 'RCPT TO: <' . $this->option['to'] . '>' . "\r\n");

				$reply = $this->handleReply($handle, false, 'RCPT TO [!array]');

				if ((substr($reply, 0, 3) != 250) && (substr($reply, 0, 3) != 251)) {
					throw new \Exception('Error: RCPT TO not accepted from server!', self::ERROR_RECIPIENT);
				}
			} else {
				foreach ($this->option['to'] as $recipient) {
					fwrite($handle, 'RCPT TO: <' . $recipient . '>' . "\r\n");

					$reply = $this->handleReply($handle, false, 'RCPT TO [array]');

					if ((substr($reply, 0, 3) != 250) && (substr($reply, 0, 3) != 251)) {
						throw new \Exception('Error: RCPT TO not accepted from server!', self::ERROR_RECIPIENT);
					}
				}
			}

			fwrite($handle, 'DATA' . "\r\n");

			$this->handleReply($handle, 354, 'Error: DATA not accepted from server!', self::ERROR_MESSAGE);

			// According to rfc 821 we should not send more than 1000 including the CRLF
			$message = str_replace("\r\n", "\n", $header . $message);
			$message = str_replace("\r", "\n", $message);

			$lines = explode("\n", $message);

			foreach ($lines as $line) {
				// see https://php.watch/versions/8.2/str_split-empty-string-empty-array
				$results = ($line === '') ? [''] : str_split($line, 998);

				foreach ($results as $result) {
					fwrite($handle, $result . "\r\n");
				}
			}

			fwrite($handle, '.' . "\r\n");

			$this->handleReply($handle, 250, 'Error: DATA not accepted from server!', self::ERROR_MESSAGE);

			@fwrite($handle, 'QUIT' . "\r\n");

			fclose($handle);

			return true;
		} else {
			// The server answered, but its certificate or encryption is not good: PHP gives no error text for that
			$secure = !$errno && !$errstr && str_starts_with($hostname, 'ssl://');

			throw new \Exception('Error: ' . ($errstr ?: (error_get_last()['message'] ?? 'No connection to ' . $hostname)) . ' (' . $errno . ')', $secure ? self::ERROR_SECURITY : self::ERROR_CONNECT);
		}
	}

	/**
	 * The name this computer gives to the mail server. Many servers refuse an empty one, and the command line and the
	 * scheduled tasks have no SERVER_NAME.
	 *
	 * @return string
	 */
	private function name(): string {
		foreach ([getenv('SERVER_NAME'), $_SERVER['SERVER_NAME'] ?? '', substr((string)strrchr((string)$this->option['from'], '@'), 1), gethostname()] as $name) {
			if (is_string($name) && preg_match('/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/iD', $name)) {
				return $name;
			}
		}

		return 'localhost';
	}

	/**
	 * @param resource     $handle
	 * @param false|int    $status_code
	 * @param false|string $error_text
	 * @param int          $error_code
	 * @param int          $counter
	 *
	 * @return string
	 */
	private function handleReply($handle, $status_code = false, $error_text = false, int $error_code = 0, int $counter = 0): string {
		$reply = '';

		while (($line = fgets($handle, 515)) !== false) {
			$reply .= $line;

			if (substr($line, 3, 1) == ' ') {
				break;
			}
		}

		// Handle slowish server responses (generally due to policy servers)
		if (!$line && empty($reply) && $counter < $this->option['max_attempts']) {
			sleep(1);

			$counter++;

			return $this->handleReply($handle, $status_code, $error_text, $error_code, $counter);
		}

		if ($status_code) {
			if (substr($reply, 0, 3) != $status_code) {
				throw new \Exception(rtrim((string)$error_text . ' ' . trim(substr($reply, 0, 200))), $error_code);
			}
		}

		return $reply;
	}
}
