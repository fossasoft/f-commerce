<?php
// REST API: the admin application without session, login or HTML pages.
// The API key check happens in admin/controller/rest/api.php.
$_['session_autostart'] = false;
$_['error_display']     = false;

$_['action_pre_action'] = [
	'startup/setting',
	'rest/api.prepare',
	'startup/language',
	'startup/application',
	'startup/extension',
	'startup/startup',
	'startup/error',
	'startup/event'
];

$_['action_default'] = 'rest/api';
$_['action_error']   = 'rest/api.notFound';
