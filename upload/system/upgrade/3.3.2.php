<?php
/**
 * Upgrade to 3.3.2 (English only)
 *
 * The notice about the legal guarantee and the words of the text editor in other languages are not in a release any more: a
 * language pack brings them for its own language. An update takes the old files away, so this gives them to the languages
 * that the shop has, in the folder where a new pack has them. A pack that is updated later brings its own.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	$languages = $registry->get('db')->query("SELECT `code`, `extension` FROM `" . DB_PREFIX . "language` WHERE `code` NOT LIKE 'en%'")->rows;

	if (!$languages) {
		return;
	}

	// The newest backup of an update to this version. After a copy by hand there is none: the old files are then still here.
	$backup = null;

	if (class_exists('ZipArchive')) {
		$files = glob(DIR_STORAGE . 'update/backup/f-commerce-*.zip') ?: [];

		usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

		foreach ($files as $file) {
			$zip = new \ZipArchive();

			if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
				continue;
			}

			$info = json_decode((string)$zip->getFromName('backup.json'), true);

			if (is_array($info) && ($info['to'] ?? '') === VERSION) {
				$backup = $zip;

				break;
			}

			$zip->close();
		}
	}

	$copy = static function (string $path, string $target) use ($backup): void {
		if (is_file($target)) {
			return;
		}

		$old = str_starts_with($path, 'admin/') ? DIR_APPLICATION . substr($path, 6) : DIR_CATALOG . substr($path, 8);

		$data = is_file($old) ? file_get_contents($old) : ($backup ? $backup->getFromName('files/' . $path) : false);

		if ($data !== false && (is_dir(dirname($target)) || @mkdir(dirname($target), 0755, true))) {
			@file_put_contents($target, $data);
		}
	};

	foreach ($languages as $language) {
		$code = (string)$language['code'];
		$extension = (string)$language['extension'];

		if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/D', $code) || !preg_match('/^\w*$/D', $extension)) {
			continue;
		}

		$catalog = ($extension ? DIR_EXTENSION . $extension . '/catalog/' : DIR_CATALOG) . 'language/' . $code . '/';
		$admin = ($extension ? DIR_EXTENSION . $extension . '/admin/' : DIR_APPLICATION) . 'language/' . $code . '/';

		if (is_dir($catalog)) {
			$copy('catalog/view/image/guarantee/notice-' . substr($code, 0, 2) . '.webp', $catalog . 'guarantee.webp');
		}

		// The language of the editor, as the texts of the admin say it
		if (is_file($admin . 'default.php') && preg_match("/^\\\$_\['ckeditor'\]\s*=\s*'([a-z]{2,3}(?:-[a-z]+)?)'/m", (string)file_get_contents($admin . 'default.php'), $match) && !str_starts_with($match[1], 'en')) {
			foreach (['', 'plugins/a11yhelp/dialogs/', 'plugins/specialchar/dialogs/', 'plugins/codemirror/', 'plugins/youtube/'] as $folder) {
				$file = $folder . 'lang/' . $match[1] . '.js';

				$copy('admin/view/javascript/ckeditor/' . $file, $admin . 'ckeditor/' . $file);
			}
		}
	}

	if ($backup) {
		$backup->close();
	}
};
