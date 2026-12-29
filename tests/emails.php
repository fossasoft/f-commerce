<?php
// Design > Emails: every email can have a text of its own, for each status and each language. Runs after eu_sales.php.

echo "\nEmails\n";

/** What arrived last for somebody: the subject and the text */
function letter(string $to, int $after): array {
	for ($try = 0; $try < 50; $try++) {
		foreach (array_reverse(array_slice(mails(0), $after)) as $mail) {
			if (!preg_match('/^To: .*' . preg_quote($to, '/') . '/mi', $mail)) {
				continue;
			}

			[$head] = preg_split('/\r?\n\r?\n/', $mail, 2);
			$subject = preg_match('/^Subject: (.*(?:\r?\n[ \t].*)*)/mi', $head, $match) ? iconv_mime_decode($match[1], 2, 'UTF-8') : '';

			foreach (preg_split('/^--/m', $mail) as $part) {
				if (stripos($part, 'text/html') !== false && preg_match('/\r?\n\r?\n(.*)/s', $part, $match)) {
					// smtp.php took the encoding off
					return ['subject' => $subject, 'html' => $match[1]];
				}
			}
		}

		usleep(100000);
	}

	return ['subject' => '', 'html' => ''];
}

array_map('unlink', glob('/var/www/html/system/storage/cache/*limit*') ?: []);
exec('php ' . escapeshellarg(__DIR__ . '/smtp.php') . ' 2526 ' . escapeshellarg($inbox) . ' > /dev/null 2>&1 & echo $!', $mail_server);
usleep(300000);

$engine = value("SELECT value FROM fc_setting WHERE store_id = 0 AND `key` = 'config_mail_engine'");
$alert = value("SELECT value FROM fc_setting WHERE store_id = 0 AND `key` = 'config_mail_alert'");

foreach (['engine' => 'smtp', 'smtp_hostname' => '127.0.0.1', 'smtp_username' => '', 'smtp_password' => '', 'smtp_port' => '2526', 'smtp_timeout' => '5'] as $key => $row) {
	setting('config_mail_' . $key, $row);
}

setting('shipping_flat_status', '1');
$english = (int)value("SELECT language_id FROM fc_language WHERE code = 'en-gb'");
$post = static fn (string $code, string $subject, string $message, string $variant = '', array $change = []): array => ['code' => $code, 'variant' => $variant, 'language_id' => $english, 'mail' => [$english => $change + ['subject' => $subject, 'message' => $message, 'frame' => 1, 'changed' => 1]]];
$ask = static fn (string $do, array $post): array => json_decode(adminRequest('design/mail.' . $do . $session, $post), true) ?? [];

/** What the page starts with */
$form = static function (string $code, string $variant = '') use ($session, $english): array {
	$page = adminRequest('design/mail.form&code=' . $code . '&variant=' . $variant . $session);

	return [
		preg_match('/name="mail\[' . $english . '\]\[subject\]" value="([^"]*)"/', $page, $match) ? html_entity_decode($match[1], ENT_QUOTES) : '',
		preg_match('/<textarea name="mail\[' . $english . '\]\[message\]"[^>]*>(.*?)<\/textarea>/s', $page, $match) ? html_entity_decode($match[1], ENT_QUOTES) : ''
	];
};

$list = require '/var/www/html/system/config/mail.php';
$codes = array_keys(array_filter($list, static fn (array $mail): bool => !isset($mail['same'])));
$page = adminRequest('design/mail' . $session);
check('the page has every email, with a name', [array_values(array_filter($codes, static fn (string $code): bool => !str_contains($page, 'code=' . urlencode($code) . '"'))), preg_match('/>(catalog|admin)\/mail\//', $page)], [[], 0]);

// A new email in the code has to come here too, except those that nobody may change: the recall has a form fixed by law, and
// newsletters and subscriptions are something else.
$senders = [];

foreach (['catalog', 'admin'] as $side) {
	foreach (glob('/var/www/html/' . $side . '/controller/mail/*.php') as $file) {
		if (basename($file) != 'subscription.php' && str_contains((string)file_get_contents($file), '->setHtml(') && !str_contains((string)file_get_contents($file), 'MailTemplate')) {
			$senders[] = $side . '/' . basename($file);
		}
	}
}

check('every sender asks Design > Emails first', $senders, []);

$wrong = [];

foreach ($codes as $code) {
	[$subject, $message] = $form($code);
	$answer = $ask('preview', $post($code, $subject, $message));

	if ($message === '' || !isset($answer['html']) || preg_match('/\{[a-z%{\/#]|%s|(?:text|mail|entry|button)_[a-z]+\b/', $answer['subject'] . strip_tags((string)preg_replace('/<style.*?<\/style>/s', '', $answer['html'])))) {
		$wrong[] = [$code, $answer['error'] ?? 'something is not filled in'];
	}
}

check('the standard text of every email can be edited as it is', $wrong, []);

$history = 'catalog/mail/order_history';
$reset = 'catalog/mail/forgotten';
check('a text without its link, with an unknown value or with half a condition is refused', [
	array_keys($ask('save', $post($reset, 'New password', '<p>Hello</p>'))['error'] ?? []),
	str_contains(json_encode($ask('save', $post($history, 'Hello {nobody}', '<p>Text</p>'))), '{nobody}'),
	array_keys($ask('save', $post($history, 'Hello', '<p>{if comment}Text</p>'))['error'] ?? []),
	array_keys($ask('save', $post($history, '', '<p>Text</p>'))['error'] ?? []),
	array_keys($ask('save', $post('catalog/mail/nothing', 'Hello', '<p>Text</p>'))['error'] ?? []),
	value('SELECT COUNT(*) FROM fc_mail_template')
], [['message-' . $english, 'warning'], true, ['message-' . $english, 'warning'], ['subject-' . $english, 'warning'], ['warning'], '0']);
check('what was not changed is not saved', [$ask('save', $post($history, 'Hello', '<p>Text</p>', '', ['changed' => 0]))['saved'] ?? null, value('SELECT COUNT(*) FROM fc_mail_template')], [[], '0']);

// A real order, first as always and then with texts of its own
$buyer = (new Buyer([], 1))->checkout('cod.cod', ['firstname' => 'Ann <b>B</b>']);
curl_exec($buyer->pay('cod'));
$update = static function (int $status, string $comment = '') use ($buyer, $session): array {
	$after = count(mails(0));
	adminRequest('sale/order.call&call=history_add&language=en-gb&currency=EUR&store_id=0' . $session, ['order_id' => $buyer->order_id, 'order_status_id' => $status, 'comment' => $comment, 'notify' => 1]);

	return letter($buyer->email, $after);
};
$first = letter($buyer->email, 0);
check('without a text of its own the order email is the standard one', [str_contains($first['subject'], 'Order ' . $buyer->order_id), str_contains($first['html'], 'data-fc-legal') || str_contains($first['html'], 'Withdraw')], [true, true]);

$standard = $update(2, "One\nTwo");
[$subject, $message] = $form($history);
$ask('save', $post($history, $subject, $message, '', ['frame' => 0]));
$same = $update(2, "One\nTwo");
check('the standard text, saved, says what the standard email says', [$same['subject'], words((string)preg_replace('/<title>.*?<\/title>/s', '', $same['html']))], [$standard['subject'], words($standard['html'])]);

$ask('save', $post($history, 'Order {order_id}: {order_status}', '<p>For all: {firstname}</p>'));
$ask('save', $post($history, 'On its way, {firstname}', '<p>Dear {firstname}, {if comment}track it: {comment}{else}no number{/if}</p><p>{products_table}</p><p><a href="http://{store_url}">Shop</a> {{ 7 * 7 }}{% if 1 %}</p>', '3'));
$shipped = $update(3, "ABC123\n<script>alert(1)</script>");
$name = words((string)value('SELECT p.name FROM fc_order_product p WHERE p.order_id = ' . $buyer->order_id));
check('a status has a text of its own, with the products and the tracking number', [str_starts_with($shipped['subject'], 'On its way, Ann'), str_contains($shipped['html'], 'track it: ABC123'), str_contains($shipped['html'], 'no number'), str_contains(words($shipped['html']), $name), (bool)preg_match('/<a href="http:\/\/127\.0\.0\.1(:\d+)?\/">Shop/', $shipped['html'])], [true, true, false, true, true]);
check('nothing in it runs: no Twig, no code of the customer', [str_contains($shipped['html'], '49'), str_contains($shipped['html'], '<script'), str_contains($shipped['html'], '<b>B</b>')], [false, false, false]);
check('without a comment it says so', str_contains($update(3)['html'], 'no number'), true);
$other = $update(5);
check('the other statuses have the text for all', [$other['subject'], str_contains($other['html'], 'For all: Ann')], ['Order ' . $buyer->order_id . ': ' . value('SELECT name FROM fc_order_status WHERE order_status_id = 5 AND language_id = ' . $english), true]);

$ask('save', $post('catalog/mail/order_add', 'Thank you, {firstname}', '<p>We have it!</p>'));
$after = count(mails(0));
$second = (new Buyer([], 1))->checkout('cod.cod');
curl_exec($second->pay('cod'));
$mail = letter($second->email, $after);
check('the order confirmation has the text of the shop, and what the law asks for', [$mail['subject'], str_contains($mail['html'], 'We have it!'), str_contains($mail['html'], 'data-fc-legal')], ['Thank you, Test', true, str_contains($first['html'], 'data-fc-legal')]);

check('and that is inside the frame', (int)strpos($mail['html'], 'data-fc-legal') < (int)strrpos($mail['html'], '</table>'), true);

// A template of the shop itself: its table is used, and what it does not have comes from the standard one
sql("INSERT INTO fc_theme (store_id, route, code, status, date_added) VALUES (0, 'mail/order_add', '" . $db->real_escape_string(htmlspecialchars('<body>{# edit #}{# block: products_table #}<p>My table: {% for product in products %}{{ product.quantity }}{% endfor %}</p>{# /block #}{# /edit #}</body>')) . "', 1, NOW())");
$answer = $ask('preview', $post('catalog/mail/order_add', 'A', '<p>{products_table}</p><p>{addresses_table}</p>'));
check('a template of the theme gives the email its tables', [str_contains($answer['html'] ?? '', 'My table: 2'), str_contains($answer['html'] ?? '', 'Main Street 1')], [true, true]);
sql("DELETE FROM fc_theme WHERE route = 'mail/order_add'");

// Something in the database that cannot be used
sql("UPDATE fc_mail_template SET subject = '', message = '' WHERE code = '" . $history . "'");
check('an empty text gives the standard email', words($update(2, "One\nTwo")['html']), words($standard['html']));

$after = count(mails(0));
$answer = $ask('test', $post($history, 'A test {order_id}', '<p>{order_table}</p>'));
$user = value('SELECT email FROM fc_user ORDER BY user_id LIMIT 1');
check('"Send me a test" goes to who asks', [isset($answer['success']), letter($user, $after)['subject']], [true, 'A test 1042']);

$ask('reset', ['code' => $history, 'variant' => '3', 'language_id' => $english]);
check('back to the standard text', value("SELECT COUNT(*) FROM fc_mail_template WHERE code = '" . $history . "' AND variant = '3'"), '0');

$group = value('SELECT user_group_id FROM fc_user ORDER BY user_id LIMIT 1');
$rights = value('SELECT permission FROM fc_user_group WHERE user_group_id = ' . $group);
$less = json_decode($rights, true);
$less['modify'] = array_values(array_diff($less['modify'], ['design/mail']));
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string(json_encode($less)) . "' WHERE user_group_id = " . $group);
check('without the right to change nothing is saved or sent', [array_keys($ask('save', $post($history, 'A', '<p>B</p>'))['error'] ?? []), array_keys($ask('test', $post($history, 'A', '<p>B</p>'))['error'] ?? [])], [['warning'], ['warning']]);
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string($rights) . "' WHERE user_group_id = " . $group);

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => str_contains($line, 'Design > Emails') || preg_match('/PHP .*mail/i', $line));
check('no errors about emails in the log', array_slice(array_values($errors), 0, 5), []);

sql('DELETE FROM fc_mail_template');
setting('config_mail_engine', $engine);
posix_kill((int)($mail_server[0] ?? 0), 15);
