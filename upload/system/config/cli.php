<?php
// Command line (php fc): the admin application without session, login or HTML pages.
// The user the commands run as is chosen in system/cli/kernel.php.
$_['session_autostart'] = false;
$_['error_display']     = false;

$_['action_pre_action'] = [
	'startup/setting',
	'startup/language',
	'startup/application',
	'startup/extension',
	'startup/startup',
	'startup/event'
];
