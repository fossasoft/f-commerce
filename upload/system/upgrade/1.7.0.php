<?php
/**
 * Upgrade to 1.7.0 (English only, language packs)
 *
 * Releases no longer ship Greek and French: they come as language packs. Updaters before 1.7.0 remove the
 * language files a release no longer has, so a shop that runs in Greek or French would fall back to English.
 * This puts those files back from the backup the update made, for every language the shop still has without a
 * pack. Installing the language pack later takes over its texts.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$db = $registry->get('db');

	$codes = array_column($db->query("SELECT `code` FROM `" . DB_PREFIX . "language` WHERE `code` != 'en-gb' AND (`extension` = '' OR `extension` IS NULL)")->rows, 'code');

	if (!$codes || !class_exists('ZipArchive')) {
		return;
	}

	$pattern = '#(^|/)language/(' . implode('|', array_map(fn (string $code): string => preg_quote($code, '#'), $codes)) . ')/#';

	// The newest backup of an update to this version
	$backups = glob(DIR_STORAGE . 'update/backup/f-commerce-*.zip') ?: [];

	usort($backups, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

	foreach ($backups as $backup) {
		$zip = new \ZipArchive();

		if ($zip->open($backup) !== true) {
			continue;
		}

		$info = json_decode((string)$zip->getFromName('backup.json'), true);

		if (!is_array($info) || ($info['to'] ?? '') !== VERSION) {
			$zip->close();

			continue;
		}

		foreach ((array)($info['targets'] ?? []) as $path => $target) {
			$path = (string)$path;
			$target = (string)$target;

			if (!preg_match($pattern, $path) || is_file($target) || !str_starts_with($target, DIR_FCOMMERCE)) {
				continue;
			}

			$data = $zip->getFromName('files/' . $path);

			if ($data !== false) {
				if (!is_dir(dirname($target))) {
					@mkdir(dirname($target), 0755, true);
				}

				@file_put_contents($target, $data);
			}
		}

		$zip->close();

		break;
	}
};
