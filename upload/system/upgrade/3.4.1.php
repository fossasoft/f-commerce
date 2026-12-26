<?php
// A shop updating from 3.4.0 already had the grant, even if somebody deleted the cleanup task.
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$upgrade = require __DIR__ . '/3.4.0.php';
	$upgrade($registry, true);
};
