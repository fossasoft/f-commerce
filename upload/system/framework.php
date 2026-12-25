<?php
// Autoloader
$autoloader = new \Fcommerce\System\Engine\Autoloader();
$autoloader->register('Fcommerce\\' . APPLICATION, DIR_APPLICATION);
$autoloader->register('Fcommerce\Extension', DIR_EXTENSION);
$autoloader->register('Fcommerce\System', DIR_SYSTEM);

//require_once(DIR_SYSTEM . 'helper/vendor.php');
//fc_generate_vendor();

// use additional 3rd-party vendor autoloaders
if (defined('DIR_STORAGE') && is_file(DIR_STORAGE . 'vendor/autoload.php')) {
	require_once(DIR_STORAGE . 'vendor/autoload.php');
}

// Registry
$registry = new \Fcommerce\System\Engine\Registry();
$registry->set('autoloader', $autoloader);

// Config
$config = new \Fcommerce\System\Engine\Config();
$config->addPath(DIR_CONFIG);
// Load the default config
$config->load('default');
$config->load(strtolower(APPLICATION));

// The REST API (admin/rest.php) runs the admin without a session or login
if (defined('FC_REST')) {
	$config->load('rest');
}

// The command line (php fc) runs the admin without a session, login or pages, see system/cli/
if (defined('FC_CLI')) {
	$config->load('cli');
}
$registry->set('config', $config);

// define('FC_DEBUG', true); in config.php shows errors while developing
if (defined('FC_DEBUG') && FC_DEBUG) {
	$config->set('error_display', true);
}

// Set the default application
$config->set('application', APPLICATION);

// Set the default time zone
date_default_timezone_set($config->get('date_timezone'));

// Logging
$log = new \Fcommerce\System\Library\Log($config->get('error_filename'));
$registry->set('log', $log);

// The command line reports errors itself (system/cli/kernel.php)
if (!defined('FC_CLI')) {
	// Error Handler
	set_error_handler(function(int $code, string $message, string $file, int $line) use ($log, $config) {
		// PHP 8 compatible check for the @ suppression operator
		if (!(error_reporting() & $code)) {
			// Return false to let the standard PHP internal error handler take over (or do nothing)
			return false;
		}

		switch ($code) {
			case E_NOTICE:
			case E_USER_NOTICE:
				$error = 'Notice';
				break;
			case E_WARNING:
			case E_USER_WARNING:
				$error = 'Warning';
				break;
			case E_ERROR:
			case E_USER_ERROR:
				$error = 'Fatal Error';
				break;
			case E_DEPRECATED:
			case E_USER_DEPRECATED:
				$error = 'Deprecated';
				break;
			default:
				$error = 'Unknown';
				break;
		}

		if ($config->get('error_log')) {
			$log->write('PHP ' . $error . ':  ' . $message . ' in ' . $file . ' on line ' . $line);
		}

		if ($config->get('error_display')) {
			echo '<b>' . $error . '</b>: ' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . ' in <b>' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '</b> on line <b>' . $line . '</b>';
		} elseif ($error === 'Fatal Error' || $error === 'Unknown') {
			if (!headers_sent()) {
				header('Location: ' . (defined('HTTP_CATALOG') ? HTTP_CATALOG : (defined('HTTP_SERVER') ? HTTP_SERVER : '')) . $config->get('error_page'));
			}
			exit();
		}

		return true;
	});

	// Exception Handler
	set_exception_handler(function(\Throwable $e) use ($log, $config): void {
		$output  = 'Error: ' . $e->getMessage() . "\n";
		$output .= 'File: ' . $e->getFile() . "\n";
		$output .= 'Line: ' . $e->getLine() . "\n\n";

		foreach ($e->getTrace() as $key => $trace) {
			$output .= 'Backtrace: ' . $key . "\n";
			$output .= 'File: ' . ($trace['file'] ?? 'unknown') . "\n";
			$output .= 'Line: ' . ($trace['line'] ?? 'unknown') . "\n";

			if (isset($trace['class'])) {
				$output .= 'Class: ' . $trace['class'] . "\n";
			}

			$output .= 'Function: ' . $trace['function'] . "\n\n";
		}

		if ($config->get('error_log')) {
			$log->write(trim($output));
		}

		if ($config->get('error_display')) {
			echo '<pre>' . htmlspecialchars($output, ENT_QUOTES, 'UTF-8') . '</pre>';
		} else {
			header('Location: ' . (defined('HTTP_CATALOG') ? HTTP_CATALOG : (defined('HTTP_SERVER') ? HTTP_SERVER : '')) . $config->get('error_page'));
			exit();
		}
	});
}

// Event
$event = new \Fcommerce\System\Engine\Event($registry);
$registry->set('event', $event);

// Event Register
if ($config->has('action_event')) {
	foreach ($config->get('action_event') as $key => $value) {
		foreach ($value as $priority => $action) {
			$event->register($key, new \Fcommerce\System\Engine\Action($action), $priority);
		}
	}
}

// Factory
$registry->set('factory', new \Fcommerce\System\Engine\Factory($registry));

// Loader
$loader = new \Fcommerce\System\Engine\Loader($registry);
$registry->set('load', $loader);

// Request
$request = new \Fcommerce\System\Library\Request();
$registry->set('request', $request);

// Route: one spelling only, so the startup checks and the router read the same text.
// Folders and files are lower case; the method after the dot may use capitals. Anything else is "not found".
if (isset($request->get['route'])) {
	$route = is_string($request->get['route']) ? str_replace('|', '.', $request->get['route']) : '';

	if (!preg_match('#^[a-z0-9_]+(/[a-z0-9_]+)*(\.[a-zA-Z][a-zA-Z0-9_]*)?$#D', $route)) {
		$route = (string)$config->get('action_error');
	}

	$request->get['route'] = $route;
}

// Do not tell the world which PHP version runs here
header_remove('X-Powered-By');

// Response
$response = new \Fcommerce\System\Library\Response();
$registry->set('response', $response);

foreach ($config->get('response_header') as $header) {
	$response->addHeader($header);
}

// No CORS headers: other websites may not read the shop's pages. The REST API sends its own, for the origins in its settings.

// Security headers for every page
if (!defined('FC_REST')) {
	$response->addHeader('X-Content-Type-Options: nosniff');
	$response->addHeader('X-Frame-Options: SAMEORIGIN');
	$response->addHeader('Referrer-Policy: ' . (APPLICATION == 'Admin' ? 'same-origin' : 'strict-origin-when-cross-origin'));
	$response->addHeader('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(self)');
	$response->addHeader("Content-Security-Policy: object-src 'none'; base-uri 'self'; frame-ancestors 'self'");

	if (!empty($request->server['HTTPS'])) {
		$response->addHeader('Strict-Transport-Security: max-age=31536000');
	}
}
header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');
header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
header('Pragma: no-cache');
$response->setCompression((int)$config->get('response_compression'));

// Database
if ($config->get('db_autostart')) {
	$db = new \Fcommerce\System\Library\DB($config->get('db_engine'), $config->get('db_hostname'), $config->get('db_username'), $config->get('db_password'), $config->get('db_database'), $config->get('db_port'), $config->get('db_ssl_key'), $config->get('db_ssl_cert'), $config->get('db_ssl_ca'));
	$registry->set('db', $db);
}

// Session
if ($config->get('session_autostart')) {
	$session = new \Fcommerce\System\Library\Session($config->get('session_engine'), $registry);
	$registry->set('session', $session);

	if (isset($request->cookie[$config->get('session_name')])) {
		$session_id = $request->cookie[$config->get('session_name')];
	} else {
		$session_id = '';
	}

	// Require higher security for session cookies
	$option = [
		'expires'  => 0,
		'path'     => $config->get('session_path'),
		'domain'   => $config->get('session_domain'),
		'secure'   => $request->server['HTTPS'],
		'httponly' => true,
		'samesite' => $config->get('session_samesite')
	];

	$session->startFromCookie($session_id, $config->get('session_name'), $option);

	setcookie($config->get('session_name'), $session->getId(), $option);
}

// Cache
$registry->set('cache', new \Fcommerce\System\Library\Cache($config->get('cache_engine'), $config->get('cache_expire')));

// Template
$template = new \Fcommerce\System\Library\Template($config->get('template_engine'));
$template->addPath(DIR_TEMPLATE);
$registry->set('template', $template);

// Language
$language = new \Fcommerce\System\Library\Language($config->get('language_code'));
$language->addPath(DIR_LANGUAGE);
$language->load('default');
$registry->set('language', $language);

// Url
$registry->set('url', new \Fcommerce\System\Library\Url($config->get('site_url')));

// Document
$registry->set('document', new \Fcommerce\System\Library\Document());

$action = '';
$args = [];

// The command line keeps its session in memory: nothing is saved between commands
if (defined('FC_CLI')) {
	$registry->set('session', new \Fcommerce\System\Cli\Session());
}

// Action error object to execute if any other actions cannot be executed.
$error = new \Fcommerce\System\Engine\Action($config->get('action_error'));

// Pre Actions
foreach ($config->get('action_pre_action') as $pre_action) {
	$pre_action = new \Fcommerce\System\Engine\Action($pre_action);

	$result = $pre_action->execute($registry, $args);

	if ($result instanceof \Fcommerce\System\Engine\Action) {
		$action = $result;

		break;
	}

	// If action cannot be executed, we return an action error object.
	if ($result instanceof \Exception) {
		$action = $error;

		// In case there is an error we only want to execute once.
		$error = '';

		break;
	}
}

// The command line only needs the application started: it calls controllers and models itself
if (defined('FC_CLI')) {
	return $registry;
}

// Route
if (isset($request->get['route'])) {
	$route = (string)$request->get['route'];
} else {
	$route = (string)$config->get('action_default');
}

// To block calls to controller methods we want to keep from being accessed directly
if (str_contains($route, '._')) {
	$action = new \Fcommerce\System\Engine\Action($config->get('action_error'));
}

if ($action) {
	$route = $action->getId();
}

// Keep the original trigger
$trigger = $route;

$args = [];

// Trigger the pre events
$event->trigger('controller/' . $trigger . '/before', [&$route, &$args]);

// Action to execute
if (!$action) {
	$action = new \Fcommerce\System\Engine\Action($route);
}

// Dispatch
while ($action) {
	// Execute action
	$output = $action->execute($registry, $args);

	// Make action a non-object so it's not infinitely looping
	$action = '';

	// Action object returned then we keep the loop going
	if ($output instanceof \Fcommerce\System\Engine\Action) {
		$action = $output;
	}

	// If action cannot be executed, we return the action error object.
	if ($output instanceof \Exception) {
		$action = $error;

		// In case there is an error we don't want to infinitely keep calling the action error object.
		$error = '';
	}
}

// Trigger the post events
$event->trigger('controller/' . $trigger . '/after', [&$route, &$args, &$output]);

// A theme may still have links to features that are switched off
if (APPLICATION == 'Catalog' && $registry->has('feature')) {
	$response->setOutput($registry->get('feature')->clean($response->getOutput()));
}

// Output
$response->output();
