<?php
// A mail server for the tests: takes every message and writes it to a file. php smtp.php <port> <file>
$server = stream_socket_server('tcp://127.0.0.1:' . (int)$argv[1]);

while ($client = stream_socket_accept($server, -1)) {
	fwrite($client, "220 test\r\n");

	while (($line = fgets($client)) !== false) {
		$word = strtoupper(substr($line, 0, 4));

		if ($word === 'DATA') {
			fwrite($client, "354 go on\r\n");

			for ($message = ''; ($line = fgets($client)) !== false && rtrim($line) !== '.';) {
				$message .= $line;
			}

			// The text without its encoding, so that a test can look for words
			$message = preg_replace_callback('/\r\n\r\n([A-Za-z0-9+\/=\r\n]{40,}?)(?=\r\n--|\s*$)/', static fn (array $part): string => "\r\n\r\n" . (base64_decode($part[1], true) ?: $part[1]), $message);

			file_put_contents($argv[2], $message . "\n=====\n", FILE_APPEND);
			fwrite($client, "250 ok\r\n");
		} elseif ($word === 'QUIT') {
			fwrite($client, "221 bye\r\n");
			break;
		} else {
			fwrite($client, "250 ok\r\n");
		}
	}

	fclose($client);
}
