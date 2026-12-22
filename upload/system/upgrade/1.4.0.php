<?php
/**
 * Upgrade to 1.4.0 (command line)
 *
 * The updater of 1.3.x copies only root files that end in .php or .html, so it leaves out the new command line
 * file "fc". This runs on the new code before the unpacked update is cleaned up, and copies fc from it.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$target = DIR_FCOMMERCE . 'fc';
	$source = DIR_STORAGE . 'update/package/f-commerce/fc';

	if (!is_file($target) && is_file($source)) {
		@copy($source, $target);
	}
};
