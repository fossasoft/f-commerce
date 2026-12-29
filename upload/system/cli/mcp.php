<?php
// Trusted operators only. Never expose the command line over HTTP.
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require __DIR__ . '/kernel.php';
require __DIR__ . '/../library/rest/mcp.php';
$root = dirname(__DIR__, 2) . '/';
define('VERSION', Fcommerce\System\Cli\Kernel::version($root));

function commands(): array {
	return [[
		'name' => 'fc',
		'description' => 'Run an f-commerce CLI command as the shop operator. Start with ["help"], then ["help","product"]. Confirm all changes before execution. Use --yes only with explicit approval.',
		'inputSchema' => [
			'type' => 'object',
			'properties' => ['args' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string']]],
			'required' => ['args'], 'additionalProperties' => false
		],
		'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true]
	]];
}

function executeCommand(string $root, Fcommerce\System\Library\Rest\Mcp $rpc): array {
	$args = $rpc->arguments['args'] ?? null;

	if ($rpc->name !== 'fc' || !is_array($args) || !$args || count($rpc->arguments) !== 1) {
		return $rpc->error(-32602, 'Expected fc with an args array');
	}

	foreach ($args as $arg) {
		if (!is_string($arg) || str_contains($arg, "\0") || str_starts_with($arg, '--path=')) {
			return $rpc->error(-32602, 'Use string arguments for this shop only');
		}
	}

	// An argument vector avoids shell interpretation. Never let a prompt consume another MCP request.
	$output = tmpfile();
	$process = proc_open([PHP_BINARY, $root . 'fc', '--no-color', ...$args], [0 => ['pipe', 'r'], 1 => $output, 2 => $output], $pipes, $root);

	if (!$process) {
		return $rpc->result('Cannot start fc', true);
	}

	fclose($pipes[0]);
	$status = proc_close($process);
	rewind($output);
	$text = stream_get_contents($output, 1048576);

	if (!feof($output)) {
		$text .= "\nOutput truncated. Use filters or export to a file.";
	}

	fclose($output);

	return $rpc->result("Exit $status\n" . $text, $status !== 0);
}

while (($line = fgets(STDIN)) !== false) {
	$rpc = new Fcommerce\System\Library\Rest\Mcp();

	try {
		$message = $rpc->receive($line, 'commands') ?? executeCommand($root, $rpc);
	} catch (Throwable $e) {
		$message = $rpc->error(-32603, 'Could not run command');
	}

	if ($message) {
		echo json_encode($message, JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
	}
}
