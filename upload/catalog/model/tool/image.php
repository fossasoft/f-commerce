<?php
namespace Fcommerce\Catalog\Model\Tool;
/**
 * Class Image
 *
 * Can be called using $this->load->model('tool/image');
 *
 * @package Fcommerce\Catalog\Model\Tool
 */
class Image extends \Fcommerce\System\Engine\Model {
	/**
	 * Resize
	 *
	 * @param string $filename
	 * @param int    $width
	 * @param int    $height
	 * @param string $default
	 * @param bool   $webp     false keeps the picture's own format, for programs that read no WebP
	 *
	 * @throws \Exception
	 *
	 * @return string
	 */
	public function resize(string $filename, int $width, int $height, string $default = '', bool $webp = true): string {
		$filename = html_entity_decode($filename, ENT_QUOTES, 'UTF-8');

		if (!is_file(DIR_IMAGE . $filename) || substr(str_replace('\\', '/', realpath(DIR_IMAGE . $filename)), 0, strlen(DIR_IMAGE)) != DIR_IMAGE) {
			return '';
		}

		$extension = pathinfo($filename, PATHINFO_EXTENSION);
		$original = $extension;

		// Design > Storefront: smaller files for the same picture. Animated GIFs stay as they are.
		if ($webp && $this->config->get('storefront_webp') && in_array(strtolower($extension), ['jpg', 'jpeg', 'png']) && function_exists('imagewebp')) {
			$extension .= '.webp';
		}

		$image_old = $filename;
		$image_new = 'cache/' . fc_substr($filename, 0, fc_strrpos($filename, '.')) . '-' . (int)$width . 'x' . (int)$height . '.' . $extension;

		if (!is_file(DIR_IMAGE . $image_new) || (filemtime(DIR_IMAGE . $image_old) > filemtime(DIR_IMAGE . $image_new))) {
			$info = getimagesize(DIR_IMAGE . $image_old);

			if ($info === false) {
				return '';
			}

			[$width_orig, $height_orig, $image_type] = $info;

			// Some servers cannot read WebP: then the picture goes out as it is
			if (!in_array($image_type, [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP]) || ($image_type == IMAGETYPE_WEBP && !function_exists('imagecreatefromwebp'))) {
				return $this->config->get('config_url') . 'image/' . $image_old;
			}

			$path = '';

			$directories = explode('/', dirname($image_new));

			foreach ($directories as $directory) {
				if (!$path) {
					$path = $directory;
				} else {
					$path = $path . '/' . $directory;
				}

				if (!is_dir(DIR_IMAGE . $path)) {
					@mkdir(DIR_IMAGE . $path, 0755);
				}
			}

			if ($width_orig != $width || $height_orig != $height || $extension != $original) {
				$image = new \Fcommerce\System\Library\Image(DIR_IMAGE . $image_old);
				$image->resize($width, $height, $default);
				$image->save(DIR_IMAGE . $image_new);
			} else {
				copy(DIR_IMAGE . $image_old, DIR_IMAGE . $image_new);
			}
		}

		$image_new = str_replace(' ', '%20', $image_new);  // fix bug when attach image on email (gmail.com). it is automatically changing space from " " to +

		// The file's date in the address: when the picture changes, browsers load the new one instead of their old copy
		return $this->config->get('config_url') . 'image/' . $image_new . (is_file(DIR_IMAGE . $image_new) ? '?v=' . filemtime(DIR_IMAGE . $image_new) : '');
	}
}
