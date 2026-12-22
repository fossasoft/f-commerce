<?php
/**
 * Front controller of docs.f-commerce.io, as in the Fossasoft starter kit: the web server sends every address that
 * is not a file here (nginx: try_files $uri $uri/ /index.php?$args; Apache: the .htaccess next to this file).
 *
 *   /                     pages/index.html
 *   /languages            pages/languages.html
 *   /releases/v1.8.0      pages/releases/v1.8.0.html
 *
 * Old addresses (/languages.html, /index.html) and addresses with a trailing slash move to the clean one.
 */
$uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path = rawurldecode((string)parse_url($uri, PHP_URL_PATH));
$query = (string)parse_url($uri, PHP_URL_QUERY);

function moved(string $to, string $query): void {
	header('Location: ' . $to . ($query !== '' ? '?' . $query : ''), true, 301);
	exit;
}

if (preg_match('#^/(index\.php|index\.html|index)$#', $path)) {
	moved('/', $query);
}

if (preg_match('#^/(.+)\.html$#', $path, $match)) {
	moved('/' . $match[1], $query);
}

if ($path !== '/' && str_ends_with($path, '/')) {
	moved(rtrim($path, '/'), $query);
}

$name = $path === '/' ? 'index' : substr($path, 1);
$file = __DIR__ . '/pages/' . $name . '.html';

if (!preg_match('#^[a-z0-9-]+(/[a-z0-9.-]+)?$#', $name) || str_contains($name, '..') || $name === '404' || !is_file($file)) {
	http_response_code(404);

	$file = __DIR__ . '/pages/404.html';
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=300');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
	readfile($file);
}
