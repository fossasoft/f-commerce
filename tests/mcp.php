<?php
// Runs in the disposable shop with the REST API enabled.
function mcp(string $key, string $method, array $params = [], array $headers = [], bool $notify = false): array {
	$curl = curl_init('http://127.0.0.1/admin/rest.php/mcp');
	$request = ['jsonrpc' => '2.0', 'method' => $method, 'params' => (object)$params];

	if (!$notify) {
		$request['id'] = 0;
	}

	curl_setopt_array($curl, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json', ...$headers],
		CURLOPT_POSTFIELDS => json_encode($request)
	]);

	$body = curl_exec($curl);
	if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 && !str_starts_with((string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE), "application/json")) {
		throw new RuntimeException("MCP response must be JSON");
	}

	return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), json_decode($body, true)];
}

echo "\nMCP\n";
$reader = apiKey(['products' => 'read']);
check('MCP requires a valid key', mcp('wrong', 'initialize')[0], 401);
check('reject foreign origins', mcp($reader, 'ping', [], ['Origin: https://other.example'])[0], 403);
[$http, $init] = mcp($reader, 'initialize', ['protocolVersion' => '2025-06-18']);
check('negotiate and echo id', [$http, $init['id'], $init['result']['protocolVersion']], [200, 0, '2025-06-18']);
check('notifications have no reply', mcp($reader, 'notifications/initialized', [], [], true), [202, null]);
$names = array_column(mcp($reader, 'tools/list')[1]['result']['tools'], 'name');
check('only permitted tools', $names, ['get_products', 'get_products_id', 'get_products_id_variants', 'get_stock']);
$all = apiKey(array_fill_keys(['store','products','stock','options','images','categories','manufacturers','customers','orders'], 'write'));
$tools = mcp($all, 'tools/list')[1]['result']['tools'];
$paths = api('GET', '/openapi.json')[1]['paths'];
check('one independent tool per operation', [count(array_unique(array_column($tools, 'name'))), str_contains(json_encode($tools), '$ref')], [array_sum(array_map('count', $paths)), false]);
check('cannot force a write', mcp($reader, 'tools/call', ['name' => 'delete_products_id', 'arguments' => ['id' => 1]])[1]['error']['code'], -32602);
check('can read products', mcp($reader, 'tools/call', ['name' => 'get_products', 'arguments' => ['limit' => 1]])[1]['result']['isError'], false);
$create = ['name' => 'post_manufacturers', 'arguments' => ['body' => ['name' => 'MCP test'], 'idempotency_key' => 'mcp-create']];
$created = mcp($all, 'tools/call', $create)[1]['result'];
$mid = json_decode($created['content'][0]['text'], true)['data']['id'] ?? 0;
check('create manufacturer', $mid > 0, true);
check('retry returns the same manufacturer', mcp($all, 'tools/call', $create)[1]['result'], $created);
check('delete manufacturer', mcp($all, 'tools/call', ['name' => 'delete_manufacturers_id', 'arguments' => ['id' => $mid]])[1]['result']['isError'], false);
check('missing manufacturer is a tool error', mcp($all, 'tools/call', ['name' => 'get_manufacturers_id', 'arguments' => ['id' => $mid]])[1]['result']['isError'], true);

$stdio = proc_open([PHP_BINARY, 'system/cli/mcp.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
foreach ([
	['method' => 'initialize'],
	['method' => 'tools/call', 'params' => ['name' => 'fc', 'arguments' => ['args' => ['core', 'version']]]]
] as $i => $request) {
	fwrite($pipes[0], json_encode(['jsonrpc' => '2.0', 'id' => $i] + $request) . "\n");
	$reply = json_decode(fgets($pipes[1]), true);
	check('stdio version ' . $i, $i ? trim($reply['result']['content'][0]['text']) : $reply['result']['serverInfo']['version'], $i ? "Exit 0\n" . $init['result']['serverInfo']['version'] : $init['result']['serverInfo']['version']);
}
fclose($pipes[0]);
fclose($pipes[1]);
check('stdio ends at EOF', proc_close($stdio), 0);
