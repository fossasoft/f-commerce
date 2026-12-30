<?php
// The order placed in emails.php, with its local SMTP settings and signed-in administrator.
echo "\nOrders and stock\n";

(function () use ($session, $buyer, $inbox, $log): void {
	$id = (int)$buyer->order_id;
	$line = (int)value("SELECT order_product_id FROM fc_order_product WHERE order_id = $id LIMIT 1");
	$route = $session . '&order_id=' . $id;
	$old = stock();
	$prefix = is_file($log) ? filesize($log) : 0;
	$list = adminRequest('sale/order' . $session);
	check('orders have the original columns and a layout editor', [str_contains($list, 'id="order-columns"'), str_contains($list, 'sort=o.order_id'), str_contains($list, 'data-order-status=')], [true, true, false]);
	adminRequest('sale/order.customise' . $session, ['columns' => ['removed', 'products', 'quantity', 'payment', 'shipping', 'invoice', 'city', 'customer_group', 'language', 'country', 'comment', 'shipments', 'refunded', 'status'], 'badges' => 1, 'tabs' => [5], 'colors' => [5 => '#ffffff'], 'limit' => 1, 'compact' => 1]);
	$list = adminRequest('sale/order.list' . $session . '&filter_order_id=' . $id);
	check('saved columns, compact layout and quick counts', [str_contains($list, 'table-sm'), str_contains($list, 'Shipments and tracking'), str_contains($list, 'data-order-status="5"'), str_contains($list, 'removed')], [true, true, true, false]);
	adminRequest('sale/order.customise' . $session, ['reset' => 1]);
	$page = adminRequest('sale/order.info' . $route);
	check('both panels load', [str_contains($page, 'id="shipments"'), str_contains($page, 'This records a refund only')], [true, true]);

	check('the page says at the top how the order is, with its products in pictures', [(bool)preg_match('~id="output-status"[^>]*>[^<]+<~', $page), str_contains($page, 'fc-order-thumb'), str_contains($page, 'mailto:' . $buyer->email), str_contains($page, 'Everything in this order has been sent')], [true, true, true, false]);

	// Confirm, with what the page itself would send
	sql("UPDATE fc_order SET comment = 'Ring twice.\n&lt;Thanks&gt;' WHERE order_id = $id");
	$status = value("SELECT order_status_id FROM fc_order WHERE order_id = $id");
	$figures = sql("SELECT code, value FROM fc_statistics WHERE code IN ('order_sale', 'order_processing', 'order_complete')");
	$histories = (int)value("SELECT COUNT(*) FROM fc_order_history WHERE order_id = $id AND notify = 1");
	$document = new DOMDocument();
	$page = adminRequest('sale/order.info' . $route);
	@$document->loadHTML('<?xml encoding="utf-8"?>' . $page);
	$xpath = new DOMXPath($document);
	$fields = [];

	foreach ($xpath->query('//*[self::input or self::select or self::textarea][@name][ancestor::form[@id="form-customer" or @id="form-cart" or @id="form-shipping-address" or @id="form-shipping-method" or @id="form-payment-address" or @id="form-payment-method" or @id="form-comment"] or ancestor::*[@id="collapse-order"] or @id="input-order-id"]') as $field) {
		if (in_array($field->getAttribute('type'), ['checkbox', 'radio']) && !$field->hasAttribute('checked')) {
			continue;
		}

		$selected = $field->nodeName == 'select' ? ($xpath->query('.//option[@selected]', $field)[0] ?? $xpath->query('.//option', $field)[0] ?? null) : null;
		$fields[] = urlencode($field->getAttribute('name')) . '=' . urlencode($field->nodeName == 'textarea' ? $field->textContent : ($selected ?? $field)->getAttribute('value'));
	}

	parse_str(implode('&', $fields), $fields);
	// DOMDocument reads tags in a text box, a browser does not
	$fields['comment'] = html_entity_decode(preg_match('#id="input-comment"[^>]*>(.*?)</textarea>#s', $page, $match) ? $match[1] : '');
	$answer = json_decode(adminRequest('sale/order.call' . $session . '&call=confirm&store_id=0&language=en-gb&currency=EUR', $fields), true);
	check('confirm saves the order', [isset($answer['success']), $answer['error'] ?? null], [true, null]);
	check('with the same status, stock and comment', [value("SELECT order_status_id FROM fc_order WHERE order_id = $id"), stock(), value("SELECT comment FROM fc_order WHERE order_id = $id")], [$status, $old, "Ring twice.\n&lt;Thanks&gt;"]);
	check('the sale is counted once, and nothing says that the buyer was told of a cancellation', [sql("SELECT code, value FROM fc_statistics WHERE code IN ('order_sale', 'order_processing', 'order_complete')"), (int)value("SELECT COUNT(*) FROM fc_order_history WHERE order_id = $id AND notify = 1")], [$figures, $histories]);
	$line = (int)value("SELECT order_product_id FROM fc_order_product WHERE order_id = $id LIMIT 1");

	$save = static fn(string $kind, array $post): bool => json_decode(adminRequest('sale/' . $kind . '.save' . $route, $post), true) === [];
	$shipment = ['courier' => 'Parcel', 'tracking' => 'ABC', 'lines' => [$line => 1]];
	check('tracking URL cannot contain script', $save('shipment', $shipment + ['tracking_url' => 'javascript:alert(1)']), false);
	check('ship the line', $save('shipment', $shipment), true);
	$shipment_id = value("SELECT shipment_id FROM fc_order_shipment WHERE order_id = $id");
	$page = adminRequest('sale/order.info' . $route);
	check('the panel shows the parcel, and that nothing is left to send', [str_contains($page, 'ABC'), str_contains($page, 'Everything in this order has been sent')], [true, true]);
	check('same line cannot ship twice', $save('shipment', $shipment), false);
	check('edit counts the original quantity back', $save('shipment', $shipment + ['id' => $shipment_id, 'status' => 'Sent']), true);
	check('delete shipment', $save('shipment', ['id' => $shipment_id, 'remove' => 1]), true);
	check('over-refund refused', $save('refund', ['amount' => '999999999.00']), false);
	check('fraction of a cent refused', $save('refund', ['amount' => '0.001']), false);
	check('refund with restock', $save('refund', ['amount' => '0.01', 'restock' => 1, 'lines' => [$line => 1]]), true);
	check('one returned unit', stock(), $old + 1);
	shop('order', 'status', (string)$id, (string)CANCELLED);
	check('cancelling does not restock a returned unit twice', stock(), $old + 1);
	shop('order', 'status', (string)$id, '5');
	check('reactivating leaves the returned unit alone', stock(), $old + 1);
	shop('order', 'status', (string)$id, (string)CANCELLED);
	stock(0);
	shop('order', 'status', (string)$id, '5');
	check('and does not ask for it in stock', value("SELECT order_status_id FROM fc_order WHERE order_id = $id"), '5');
	stock($old + 1);
	$other = (int)value("SELECT MIN(order_id) FROM fc_order WHERE order_id <> $id");
	check('an order with a refund stays, and so do the others of the same request', [isset(json_decode(adminRequest('sale/order.delete' . $session, ['selected' => [$other, $id]]), true)['error']), value("SELECT COUNT(*) FROM fc_order WHERE order_id IN ($other, $id)")], [true, '2']);
	$undo = ['id' => value("SELECT refund_id FROM fc_order_refund WHERE order_id = $id"), 'remove' => 1];
	check('undo only once', [$save('refund', $undo), $save('refund', $undo), stock()], [true, false, $old]);

	// Independent database connections compete for the last unit and the full order amount.
	$worker = <<<'WORKER'
require_once '/var/www/html/system/cli/kernel.php';
$registry = \Fcommerce\System\Cli\Kernel::boot('/var/www/html/', [])->registry;
$records = new \Fcommerce\System\Library\OrderRecords($registry);
try {
	$records->{$argv[1]}((int)$argv[2], json_decode($argv[3], true));
} catch (\InvalidArgumentException $e) {
	exit(2);
}
WORKER;
	// A parcel is saved while a deletion of the same order waits
	$lock = 'fc-checkout-' . substr(hash('sha256', value('SELECT DATABASE()') . '.fc_'), 0, 32);
	sql("SELECT GET_LOCK('$lock', 5)");
	$delete = proc_open(['php', '-r', str_replace('$records->{$argv[1]}((int)$argv[2], json_decode($argv[3], true));', 'exit($records->deleteOrders([(int)$argv[2]], static fn() => null) ? 0 : 3);', $worker), 'delete', (string)$id], [1 => ['file', '/dev/null', 'w']], $pipes, '/var/www/html');
	$waits = static fn(): bool => (bool)value("SELECT COUNT(*) FROM information_schema.processlist WHERE state = 'User lock' AND info LIKE '%$lock%'");

	for ($i = 0; $i < 100 && !$waits(); $i++) {
		usleep(100000);
	}

	check('the deletion waits for the lock', $waits(), true);
	sql("INSERT INTO fc_order_shipment SET order_id = $id, source = 'admin', courier = 'Late', tracking = '', tracking_url = '', comment = '', status = '', user_id = 0, date_added = NOW()");
	sql("SELECT RELEASE_LOCK('$lock')");
	check('a deletion sees a parcel that was saved while it waited', proc_close($delete), 3);
	sql("DELETE FROM fc_order_shipment WHERE order_id = $id");

	$full = value("SELECT ROUND(total * currency_value, 2) FROM fc_order WHERE order_id = $id");

	foreach (['shipment' => $shipment, 'refund' => ['amount' => $full]] as $kind => $data) {
		$workers = [];

		foreach (range(1, 3) as $number) {
			$workers[] = proc_open(['php', '-r', $worker, $kind, (string)$id, json_encode($data)], [1 => ['file', '/dev/null', 'w']], $pipes, '/var/www/html');
		}

		$results = array_map('proc_close', $workers);
		sort($results);
		check('only one concurrent ' . $kind . ' fits', $results, [0, 2, 2]);
		$record = value("SELECT {$kind}_id FROM fc_order_{$kind} WHERE order_id = $id");
		check('remove the winning ' . $kind, $save($kind, ['id' => $record, 'remove' => 1]), true);
	}

	stock(0);
	$signup = ['product_id' => PRODUCT, 'email' => 'stock-alert@example.com'];
	$join = static fn(array $post): bool => isset(json_decode(visit('product/stock.save&language=en-gb', '', $post)[1], true)['success']);
	check('stock signup off at first', $join($signup), false);
	shop('feature', 'on', 'back_stock', 'low_stock');
	check('waiting form on a sold out product', str_contains(visit('product/product&language=en-gb&product_id=' . PRODUCT)[1], 'product/stock.save'), true);
	check('honeypot refused', $join($signup + ['website' => 'spam']), false);
	check('one request per address', [$join($signup), $join($signup), value('SELECT COUNT(*) FROM fc_stock_wait')], [true, true, '1']);
	check('stock alerts page', str_contains(adminRequest('sale/stock' . $session), 'name="threshold"'), true);

	$server = [];
	exec('php ' . escapeshellarg(__DIR__ . '/smtp.php') . ' 2527 ' . escapeshellarg($inbox) . ' > /dev/null 2>&1 & echo $!', $server);
	usleep(300000);
	setting('config_mail_engine', 'smtp');
	setting('config_mail_smtp_port', '2527');
	$run = static function (): void {
		exec('cd /var/www/html && php cron.php --task=stock 2>&1', $out, $status);
		check('stock cron completes', $status, 0);
	};
	$start = count(mails(0));
	check('one shipment with a status change', $save('shipment', $shipment + ['notify' => 1, 'order_status_id' => 5]), true);
	check('only the shipment email goes out', count(mails(0)) - $start, 1);
	$letter = letter($buyer->email, $start);
	check('it has the order, what is in the parcel and the tracking number', [str_contains($letter['html'], '#' . $id), str_contains($letter['html'], '1 × '), str_contains($letter['html'], 'ABC')], [true, true, true]);
	$save('shipment', ['remove' => 1, 'id' => value("SELECT shipment_id FROM fc_order_shipment WHERE order_id = $id")]);
	$before = count(mails(0));
	$run();
	$run();
	check('one digest until recovery', count(mails(0)) - $before, 1);
	// An earlier run was cut short after it took the request
	sql("UPDATE fc_stock_wait SET claimed = NOW() - INTERVAL 1 HOUR");
	stock(100);
	$run();
	check('one notification and no address left', [count(mails(0)) - $before, value('SELECT COUNT(*) FROM fc_stock_wait')], [2, '0']);
	stock(0);
	$run();
	check('low again after recovery', count(mails(0)) - $before, 3);
	// 51 that failed before, and a new one
	sql('INSERT INTO fc_stock_wait (store_id, product_id, language_id, email, token, date_added, claimed) VALUES ' . implode(', ', array_map(static fn(int $n): string => '(0, ' . PRODUCT . ", 1, 'old$n@example.com', 'old$n', NOW(), NOW() - INTERVAL 1 HOUR)", range(1, 51))));
	$join($signup);
	stock(100);
	$run();
	check('failed ones do not keep a new one waiting', [value("SELECT COUNT(*) FROM fc_stock_wait WHERE email = 'stock-alert@example.com'"), value('SELECT COUNT(*) FROM fc_stock_wait')], ['0', '2']);
	sql('DELETE FROM fc_stock_wait');
	stock($old);
	shop('feature', 'off', 'back_stock', 'low_stock');
	setting('config_mail_engine', '');
	posix_kill((int)$server[0], 15);
	check('no errors in order and stock pages', array_slice(array_filter(explode("\n", substr((string)@file_get_contents($log), $prefix)), static fn(string $s): bool => (bool)preg_match('/PHP |Error:|Exception/', $s)), 0, 3), []);
})();
