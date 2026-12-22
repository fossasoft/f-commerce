<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Cache
 *
 * php fc cache flush [--images]
 *
 * @package Fcommerce\System\Cli\Command
 */
class Cache extends \Fcommerce\System\Cli\Command {
	public static function describe(): array {
		return [
			'summary'  => 'Empty the caches.',
			'commands' => [
				'flush' => ['Empty the data cache and the compiled templates, like the developer settings in the admin.', '', ['--images' => 'Also delete the resized images in image/cache (they are made again when needed).']]
			]
		];
	}

	public function flush(): void {
		$kernel = $this->kernel();

		$kernel->controller('common/developer.cache');

		$kernel->controller('common/developer.theme');

		$this->out()->success('Data cache and compiled templates emptied.');

		if ($this->flag('images')) {
			$deleted = 0;

			if (is_dir(DIR_IMAGE . 'cache/')) {
				$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(DIR_IMAGE . 'cache/', \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

				foreach ($iterator as $item) {
					// Links are removed, never followed
					if ($item->isLink() || $item->isFile()) {
						if (basename($item->getPathname()) != 'index.html' && unlink($item->getPathname())) {
							$deleted++;
						}
					} elseif ($item->isDir()) {
						@rmdir($item->getPathname());
					}
				}
			}

			$this->out()->success($deleted . ' resized images deleted.');
		}
	}
}
