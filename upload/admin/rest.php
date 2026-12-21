<?php
// REST API entry point: https://shop.example/admin/rest.php/v1/products
// Requests are answered by admin/controller/rest/api.php. Keys are made in System > REST API.
define('FC_REST', true);

$_GET['route'] = 'rest/api';

require __DIR__ . '/index.php';
