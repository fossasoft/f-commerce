<?php
// Site
$_['site_url']          = HTTP_SERVER;

// Database
$_['db_autostart']      = true;
$_['db_engine']         = DB_DRIVER; // mysqli, pdo or pgsql
$_['db_hostname']       = DB_HOSTNAME;
$_['db_username']       = DB_USERNAME;
$_['db_password']       = DB_PASSWORD;
$_['db_database']       = DB_DATABASE;
$_['db_port']           = DB_PORT;
$_['db_ssl_key']        = defined('DB_SSL_KEY') ? DB_SSL_KEY : '';
$_['db_ssl_cert']       = defined('DB_SSL_CERT') ? DB_SSL_CERT : '';
$_['db_ssl_ca']         = defined('DB_SSL_CA') ? DB_SSL_CA : '';

// Session
$_['session_autostart'] = false;
$_['session_engine']    = 'db'; // db or file

// Error
$_['error_display']     = false;

// Actions
$_['action_pre_action'] = [
	'startup/setting',
	'startup/session',
	'startup/language',
	'startup/application',
	'startup/extension',
	'startup/startup',
	'startup/error',
	'startup/event',
	'startup/login',
	'startup/authorize',
	'startup/permission'
];

// Actions
$_['action_default']     = 'common/dashboard';

// Action Events
$_['action_event']       = [
	'controller/*/before' => [
		0 => 'event/modification.controller',
		1 => 'event/language.before'
	],
	// Fills in empty page addresses before the form is checked
	'controller/catalog/*.save/before' => [
		0 => 'event/seo.before'
	],
	'controller/cms/*.save/before' => [
		0 => 'event/seo.before'
	],
	// Tells search engines about new and changed pages
	'model/catalog/*/after' => [
		0 => 'event/seo.after'
	],
	'model/cms/*/after' => [
		0 => 'event/seo.after'
	],
	'product/change' => [
		0 => 'event/seo.change'
	],
	'controller/*/after' => [
		0 => 'event/language.after'
	],
	'model/*/before' => [
		0 => 'event/modification.model'
		//1 => 'event/debug.before'
	],
	//'model/*/after' => [
	//	0 => 'event/debug.after'
	//],
	'library/*/before' => [
		0 => 'event/modification.library',
		//2 => 'event/debug.before'
	],
	'view/*/before' => [
		0   => 'event/modification.view',
		999 => 'event/language'
	],
	'language/*/before' => [
		0 => 'event/modification.language'
	],
	'language/*/after' => [
		0 => 'startup/language.after'
	]
];
